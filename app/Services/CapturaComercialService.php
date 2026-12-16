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
        $this->contexto($actor);
        $claves = $this->claves($datos);
        $todos = $this->coincidencias($claves);

        return [
            'candidatos' => $todos->filter(fn ($p) => ! $p->tipo_persona || $p->tipo_persona === $datos['tipo_persona'])
                ->map(fn ($p) => ['id' => $p->id, 'nombre' => $p->nombre, 'tipo_persona' => $p->tipo_persona])->values()->all(),
            'hay_coincidencias' => $todos->isNotEmpty(),
            'revision' => $this->revision($actor, $datos, $todos),
        ];
    }

    private function revision(User $actor, array $datos, Collection $todos): string
    {
        return hash_hmac('sha256', json_encode([$actor->id, $actor->current_team_id, $actor->current_sucursal_id,
            $datos['nombre'], $datos['tipo_persona'], $this->claves($datos), $todos], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function validarDecision(User $actor, array $datos, Collection $todos, ?string $revision): void
    {
        if (! hash_equals($this->revision($actor, $datos, $todos), $revision ?? '')) {
            throw ValidationException::withMessages(['nombre' => 'Las coincidencias cambiaron. Vuelve a consultarlas antes de confirmar.']);
        }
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
            $todos = $this->coincidencias($claves);
            $seleccion = $datos['persona_id'] ?? null;
            $distinta = ! empty($datos['confirmar_distinta']);
            $pendiente = ! empty($datos['pendiente']);
            if ((int) $distinta + (int) $pendiente + (int) ($seleccion !== null) > 1) {
                throw ValidationException::withMessages(['nombre' => 'Elige una sola opción de identidad.']);
            }
            if (! $pendiente && ($todos->isNotEmpty() || $distinta || $seleccion !== null)) {
                $this->validarDecision($actor, $datos, $todos, $datos['revision'] ?? null);
                if (! $distinta && ! $seleccion) {
                    throw ValidationException::withMessages(['nombre' => 'Confirma la identidad o guarda la ficha para después.']);
                }
            }
            $persona = $pendiente ? null : ($seleccion
                ? $this->seleccionar($todos, $seleccion, $datos['tipo_persona'])
                : $this->crearPersona($datos, $claves));
            unset($datos['persona_id'],$datos['confirmar_distinta'],$datos['revision'],$datos['pendiente']);
            $captura = CapturaComercial::create([
                ...$datos, ...$claves, ...$contexto, 'persona_id' => $persona?->id,
                'estado' => $pendiente ? 'pendiente' : ($seleccion ? 'vinculada' : 'registrada'),
            ]);
            $this->auditar(ActivityEvent::CommercialCaptured, $captura, $actor, $sucursal);
            if ($persona) {
                $this->confirmar($captura, $actor, $distinta);
            }

            return $captura;
        }, 3);
    }

    private function confirmar(CapturaComercial $captura, User $actor, bool $distinta): void
    {
        $nueva = SucursalesPersona::vincular($captura->persona_id, $captura->sucursal_id, $captura->id);
        if ($nueva && $captura->estado === 'vinculada') {
            $this->auditar(ActivityEvent::CommercialLinked, $captura, $actor, $captura->sucursal_id);
        }
        if ($distinta) {
            $this->auditar(ActivityEvent::CommercialDistinct, $captura, $actor, $captura->sucursal_id);
        }
    }

    public function autorizarRevision(User $actor, CapturaComercial $captura): void
    {
        abort_unless($actor->can('create', \App\Models\Cliente::class)
            && $this->contexto($actor) == $captura->sucursal_id
            && ($actor->can('read clientes') || $actor->id == $captura->capturista_id), 404);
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
            $candidatos = $this->coincidencias($this->claves($captura->getAttributes()));
            $this->validarDecision($actor, $captura->getAttributes(), $candidatos, $datos['revision'] ?? null);
            $persona = $datos['accion'] === 'vincular'
                ? $this->seleccionar($candidatos, $datos['persona_id'], $captura->tipo_persona)
                : $this->crearPersona($captura->getAttributes(), $captura->only(['clave_email', 'clave_telefono']));
            $sucursal = $this->contexto($actor);
            $captura->update([
                'persona_id' => $persona->id, 'estado' => $datos['accion'] === 'vincular' ? 'vinculada' : 'registrada',
                'resolutor_id' => $actor->id, 'resuelta_at' => now(), 'team_resolucion_id' => $actor->current_team_id,
                'sucursal_resolucion_id' => $sucursal,
            ]);
            $this->confirmar($captura, $actor, $datos['accion'] === 'distinta');
            $this->auditar(ActivityEvent::CommercialLinkResolved, $captura, $actor, $sucursal);
        }, 3);
    }

    private function coincidencias(array $claves): Collection
    {
        $valores = array_values(array_filter($claves));

        return Persona::query()->select('id', 'nombre', 'tipo_persona')
            ->whereHas('contactos', fn ($q) => $q->whereIn('clave_busqueda', $valores))
            ->orWhereIn('id', CapturaComercial::select('persona_id')->whereNotNull('persona_id')
                ->where(fn ($q) => $q->whereIn('clave_email', $valores)->orWhereIn('clave_telefono', $valores)))
            ->orderBy('id')->get();
    }

    private function seleccionar(Collection $opciones, int $id, string $tipo): Persona
    {
        $match = $opciones->first(fn ($fila) => (int) $fila->id === $id &&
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
        if (! $this->activity->log($evento, $evento->label(), $captura, ['state' => $captura->estado, 'related' => $captura->persona_id ? ['type' => 'persona', 'id' => $captura->persona_id] : null],
            $actor, $actor->current_team_id, $sucursal, false)) {
            throw new AuditoriaIdentidadNoDisponible;
        }
    }
}
