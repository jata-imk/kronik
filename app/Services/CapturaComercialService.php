<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\OperacionEmpresa;
use App\Exceptions\AuditoriaIdentidadNoDisponible;
use App\Models\CapturaComercial;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CapturaComercialService
{
    public function __construct(
        private readonly ClienteIdentidadService $identidad,
        private readonly ActivityLogService $activity,
    ) {}

    public function contexto(User $actor): int
    {
        $sucursal = $actor->currentSucursal;
        abort_unless($actor->currentTeam?->activo && $sucursal?->activa
            && ($actor->is_super_admin || $actor->belongsToTeam($actor->currentTeam))
            && $actor->belongsToSucursal($sucursal), 403, 'Selecciona un equipo y una sucursal activos y autorizados.');

        return $sucursal->id;
    }

    public function claves(array $datos): array
    {
        return [
            'clave_email' => ContactoComercial::clave('email', $datos['email'] ?? null),
            'clave_telefono' => ContactoComercial::clave('telefono', $datos['telefono'] ?? null, $datos['codigo_pais'] ?? null),
        ];
    }

    public function buscar(User $actor, array $datos): array
    {
        $sucursal = $this->contexto($actor);
        [$locales, $externas] = $this->separar($this->coincidencias($this->claves($datos)), $sucursal);

        return [
            'locales' => $actor->can('reuse prospectos') ? $this->opciones($locales, $datos['nombre'], $datos['tipo_persona'], $actor->can('viewAny', \App\Models\Solicitud::class)) : [],
            'requiere_confirmar_distinta' => $locales->isNotEmpty(),
            'aviso_externo' => $externas->isNotEmpty(),
            'revision_local' => $locales->isEmpty() ? null : $this->revisionLocal($actor, $locales),
        ];
    }

    public function crear(User $actor, array $datos): CapturaComercial
    {
        $sucursal = $this->contexto($actor);

        return DB::transaction(function () use ($actor, $datos, $sucursal) {
            ContactoComercial::bloquear();
            $contexto = ['capturista_id' => $actor->id, 'team_id' => $actor->current_team_id, 'sucursal_id' => $sucursal];
            $previa = CapturaComercial::where($contexto)->where('operacion', $datos['operacion'])->first();
            if ($previa) {
                return $previa;
            }

            $this->exigirEscritura($actor);
            $claves = $this->claves($datos);
            [$locales, $externas] = $this->separar($this->coincidencias($claves), $sucursal);
            $seleccion = $datos['persona_id'] ?? null;
            $persona = null;
            if ($seleccion !== null) {
                abort_unless($actor->can('reuse prospectos'), 403);
                $persona = $this->seleccionar($locales, $seleccion, $datos['tipo_persona']);
            }
            $pendiente = $persona === null && $externas->isNotEmpty();
            if ($persona === null && $locales->isNotEmpty() && (empty($datos['confirmar_distinta'])
                || ! hash_equals($this->revisionLocal($actor, $locales), $datos['revision_local'] ?? ''))) {
                throw ValidationException::withMessages(['nombre' => 'Vuelve a buscar las coincidencias y confirma que se trata de otra persona.']);
            }

            unset($datos['persona_id'], $datos['confirmar_distinta'], $datos['revision_local']);
            $captura = CapturaComercial::create([
                ...$datos, ...$claves, ...$contexto,
                'persona_id' => $pendiente ? null : ($persona ?? $this->crearPersona($datos, $claves))->id,
                'estado' => $pendiente ? 'pendiente' : ($persona ? 'vinculada' : 'registrada'),
                'confirmacion_local' => $pendiente ? $this->huellaLocal($locales) : null,
                'sucursal_revision_id' => $pendiente ? $this->origenUnico($externas) : null,
            ]);
            $this->auditar(ActivityEvent::CommercialCaptured, $captura, $actor, $sucursal);
            if ($pendiente) {
                $this->auditar(ActivityEvent::CommercialLinkRequested, $captura, $actor, $sucursal);
            }

            return $captura;
        }, 3);
    }

    public function candidatosRevision(User $actor, CapturaComercial $captura): Collection
    {
        $this->autorizarRevision($actor, $captura);
        [$locales, $externas] = $this->separar($this->coincidencias($captura->only(['clave_email', 'clave_telefono'])), $captura->sucursal_id);

        return $actor->can('resolve institutional prospectos')
            ? $externas->concat($locales)
            : $externas->where('sucursal_id', $this->contexto($actor));
    }

    public function autorizarRevision(User $actor, CapturaComercial $captura): void
    {
        $sucursal = $this->contexto($actor);
        abort_unless($actor->can('resolve institutional prospectos')
            || ($actor->can('resolve prospectos') && $captura->sucursal_revision_id === $sucursal), 404);
    }

    public function resolver(User $actor, int $id, array $datos): void
    {
        DB::transaction(function () use ($actor, $id, $datos) {
            ContactoComercial::bloquear();
            $captura = CapturaComercial::lockForUpdate()->findOrFail($id);
            $this->autorizarRevision($actor, $captura);
            if ($captura->estado !== 'pendiente') {
                $mismoResultado = $datos['accion'] === 'distinta'
                    ? $captura->estado === 'registrada'
                    : ($captura->estado === 'vinculada' && $captura->persona_id === (int) $datos['persona_id']);
                if (! $mismoResultado) {
                    throw ValidationException::withMessages([
                        'resolucion' => $captura->estado === 'vinculada'
                            ? 'Otra persona ya confirmó una vinculación para esta captura.'
                            : 'Otra persona ya autorizó una identidad distinta para esta captura.',
                    ]);
                }

                return;
            }
            $this->exigirEscritura($actor);
            $candidatos = $this->candidatosRevision($actor, $captura);
            [$locales, $externas] = $this->separar($this->coincidencias($captura->only(['clave_email', 'clave_telefono'])), $captura->sucursal_id);
            if (! $actor->can('resolve institutional prospectos')) {
                if ($this->origenUnico($externas) !== $captura->sucursal_revision_id) {
                    throw ValidationException::withMessages(['resolucion' => 'La coincidencia cambió. Solicita la revisión institucional.']);
                }
            }
            if ($datos['accion'] === 'distinta' && $this->huellaLocal($locales) !== $captura->confirmacion_local &&
                ! $actor->can('resolve institutional prospectos')) {
                throw ValidationException::withMessages(['resolucion' => 'Las coincidencias locales cambiaron. Solicita la revisión institucional.']);
            }
            $persona = $datos['accion'] === 'vincular'
                ? $this->seleccionar($candidatos, $datos['persona_id'], $captura->tipo_persona)
                : $this->crearPersona($captura->getAttributes(), $captura->only(['clave_email', 'clave_telefono']));
            $sucursal = $this->contexto($actor);
            $captura->update([
                'persona_id' => $persona->id, 'estado' => $datos['accion'] === 'vincular' ? 'vinculada' : 'registrada',
                'resolutor_id' => $actor->id, 'resuelta_at' => now(), 'team_resolucion_id' => $actor->current_team_id,
                'sucursal_resolucion_id' => $sucursal,
            ]);
            $this->auditar(ActivityEvent::CommercialLinkResolved, $captura, $actor, $sucursal);
        }, 3);
    }

    public function opciones(Collection $coincidencias, string $nombre, string $tipo, bool $puedeLeerSolicitudes): array
    {
        return $coincidencias->filter(fn ($fila) => $fila->tipo_persona === null || $fila->tipo_persona === $tipo)
            ->sortBy(fn ($fila) => mb_strtolower($fila->nombre ?? '') !== mb_strtolower($nombre))
            ->unique('persona_id')->take(25)->values()->map(fn ($fila) => [
                'id' => $fila->persona_id,
                'nombre' => $fila->nombre,
                'tipo_persona' => $fila->tipo_persona,
                'categoria' => match (true) {
                    $puedeLeerSolicitudes && (bool) $fila->es_cliente => 'Cliente',
                    (bool) $fila->comercial => 'Prospecto',
                    (bool) $fila->es_vinculado => 'Vinculado',
                    default => 'Identidad existente',
                },
            ])->all();
    }

    private function coincidencias(array $claves): Collection
    {
        $valores = array_values(array_filter($claves));
        $legadas = DB::table('persona_contactos as pc')
            ->join('personas as p', 'p.id', '=', 'pc.persona_id')
            ->join('clientes as c', 'c.persona_id', '=', 'p.id')
            ->where('pc.origen', 'expediente_cliente')->whereIn('pc.clave_busqueda', $valores)
            ->select('p.id as persona_id', 'p.nombre', 'p.tipo_persona', 'c.sucursal_id')
            ->selectRaw('0 as comercial, exists (select 1 from solicitudes where solicitudes.cliente_id = c.id and solicitudes.sucursal_id = c.sucursal_id) as es_cliente')
            ->selectRaw('exists (select 1 from cliente_vinculos as v join clientes as otro on otro.sucursal_id = c.sucursal_id and ((v.cliente_id = c.id and v.cliente_vinculado_id = otro.id) or (v.cliente_vinculado_id = c.id and v.cliente_id = otro.id))) as es_vinculado')
            ->distinct()->get();

        return DB::table('capturas_comerciales as cc')->whereNotNull('cc.persona_id')
            ->where(fn ($query) => $query->whereIn('cc.clave_email', $valores)->orWhereIn('cc.clave_telefono', $valores))
            ->select('cc.persona_id', 'cc.nombre', 'cc.tipo_persona', 'cc.sucursal_id')
            ->selectRaw('1 as comercial, exists (select 1 from solicitudes join clientes on clientes.id = solicitudes.cliente_id where clientes.persona_id = cc.persona_id and solicitudes.sucursal_id = cc.sucursal_id) as es_cliente')
            ->selectRaw('0 as es_vinculado')
            ->distinct()->get()->concat($legadas);
    }

    private function separar(Collection $coincidencias, int $sucursal): array
    {
        $locales = $coincidencias->where('sucursal_id', $sucursal);
        $externas = $coincidencias->where('sucursal_id', '!=', $sucursal)->whereNotIn('persona_id', $locales->pluck('persona_id'));

        return [$locales, $externas];
    }

    private function origenUnico(Collection $externas): ?int
    {
        $sucursales = $externas->pluck('sucursal_id')->unique();

        return $sucursales->count() === 1 ? $sucursales->first() : null;
    }

    private function huellaLocal(Collection $locales): ?string
    {
        return $locales->isEmpty() ? null : hash('sha256', $locales->pluck('persona_id')->unique()->sort()->implode(','));
    }

    private function revisionLocal(User $actor, Collection $locales): string
    {
        $contexto = [$actor->id, $actor->current_team_id, $actor->current_sucursal_id, $this->huellaLocal($locales)];

        return hash_hmac('sha256', implode(':', $contexto), config('app.key'));
    }

    private function seleccionar(Collection $opciones, int $id, string $tipo): Persona
    {
        $match = $opciones->first(fn ($fila) => (int) $fila->persona_id === $id &&
            ($fila->tipo_persona === null || $fila->tipo_persona === $tipo));
        if (! $match) {
            throw ValidationException::withMessages(['persona_id' => 'La identidad elegida ya no está disponible para esta captura.']);
        }

        return Persona::findOrFail($id);
    }

    private function crearPersona(array $datos, array $claves): Persona
    {
        $persona = Persona::create(['nombre' => $datos['nombre'], 'tipo_persona' => $datos['tipo_persona']]);
        foreach (['email', 'telefono'] as $tipo) {
            if (filled($datos[$tipo] ?? null)) {
                $persona->contactos()->create([
                    'origen' => 'captura_comercial', 'tipo' => $tipo, 'valor' => $datos[$tipo],
                    'codigo_pais' => $tipo === 'telefono' ? ($datos['codigo_pais'] ?? null) : null,
                    'clave_busqueda' => $claves['clave_'.$tipo],
                ]);
            }
        }

        return $persona;
    }

    private function exigirEscritura(User $actor): void
    {
        abort_unless(config('identidad-clientes.escritura_habilitada'), 409, 'La escritura de identidad debe estar activa para operar Prospectos.');
        app(EmpresaOperacionService::class)->exigir(OperacionEmpresa::Capturar, $actor);
        $this->identidad->exigirAuditoriaTransaccional();
    }

    private function auditar(ActivityEvent $evento, CapturaComercial $captura, User $actor, int $sucursal): void
    {
        if (! $this->activity->log($evento, $evento->label(), $captura, ['state' => $captura->estado],
            $actor, $actor->current_team_id, $sucursal, false)) {
            throw new AuditoriaIdentidadNoDisponible;
        }
    }
}
