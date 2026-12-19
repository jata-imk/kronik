<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Models\Cliente;
use App\Models\Persona;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ClienteMoralService
{
    public function __construct(
        private ActivityLogService $log,
        private FechaEmpresa $fecha,
        private CapturaComercialService $comercial,
    ) {}

    public function buscar(Cliente $cliente, array $datos): array
    {
        $actor = auth()->user();
        $visibles = SucursalesPersona::visibles(Cliente::query(), $actor)->select('clientes.id');
        $previas = DB::table('cliente_participaciones')->whereIn('cliente_id', $visibles);
        $contactos = array_column($this->comercial->buscar($actor, $datos)['candidatos'], 'id');
        $candidatos = Persona::query()->where('tipo_persona', $datos['tipo_persona'])
            ->when($cliente->persona_id, fn ($q, $id) => $q->whereKeyNot($id))
            ->where(function ($q) use ($datos, $visibles, $previas, $contactos, $actor) {
                $q->whereIn('id', $contactos)
                    ->orWhere(function ($n) use ($datos, $visibles, $previas, $actor) {
                        $n->where('nombre', $datos['nombre'])->where(function ($v) use ($visibles, $previas, $actor) {
                            $v->whereIn('cliente_origen_id', $visibles)
                                ->orWhereIn('id', (clone $previas)->select('persona_id'))
                                ->orWhereIn('id', DB::table('persona_sucursal')->where('sucursal_id', $actor->current_sucursal_id)->select('persona_id'));
                        });
                    });
                if (filled($datos['rfc'] ?? null)) {
                    $q->orWhereIn('id', (clone $previas)->where('rfc', $datos['rfc'])->select('persona_id'))
                        ->orWhereIn('cliente_origen_id', DB::table('clientes_datos_fiscales')->whereIn('cliente_id', $visibles)
                            ->where('rfc', $datos['rfc'])->select('cliente_id'));
                }
                if (filled($datos['email'] ?? null)) {
                    $q->orWhereIn('id', (clone $previas)->whereRaw('lower(email) = ?', [mb_strtolower($datos['email'])])->select('persona_id'));
                }
                if (filled($datos['telefono'] ?? null)) {
                    $q->orWhereIn('id', (clone $previas)->where('codigo_pais', '+'.ltrim($datos['codigo_pais'], '+'))
                        ->where('telefono', $datos['telefono'])->select('persona_id'));
                }
            })->orderBy('id')->get(['id', 'nombre', 'tipo_persona']);

        $revision = hash_hmac('sha256', json_encode([$actor->id, $actor->current_team_id, $actor->current_sucursal_id,
            $cliente->id, $datos['nombre'], $datos['tipo_persona'], $datos['rfc'] ?? null, $this->comercial->claves($datos), $candidatos], JSON_THROW_ON_ERROR), config('app.key'));

        return compact('candidatos', 'revision');
    }

    public function guardar(Cliente $cliente, string $accion, array $datos): void
    {
        DB::transaction(function () use ($cliente, $accion, $datos) {
            ContactoComercial::bloquear();
            $empresa = Cliente::lockForUpdate()->findOrFail($cliente->id);
            Gate::authorize('update', $empresa);
            abort_unless($empresa->esMoral(), 403);
            if ($empresa->datosFiscales()->count() !== 1) {
                $this->error('empresa', 'Concilia los registros fiscales antes de modificar los datos societarios.');
            }
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            $hoy = $this->fecha->hoy()->toDateString();
            match ($accion) {
                'constitucion' => $this->constitucion($empresa, $datos),
                'participacion' => $this->participacion($empresa, $datos, $hoy),
                'poder' => $this->poder($empresa, $datos, $hoy),
                'finalizar-participacion','finalizar-poder' => $this->finalizar($empresa, $datos['id'], $accion === 'finalizar-poder', $hoy),
            };
        }, 3);
    }

    private function constitucion(Cliente $empresa, array $datos): void
    {
        $query = DB::table('cliente_constituciones')->where('cliente_id', $empresa->id);
        $anterior = $query->first();
        $campos = ['fecha', 'lugar', 'sin_socios'];
        $original = json_decode($anterior->datos ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $valores = array_filter(array_replace($original, Arr::except($datos, $campos)), fn ($valor) => $valor !== null);
        $original = array_filter($original, fn ($valor) => $valor !== null);
        ksort($original);
        ksort($valores);
        $fila = array_replace(['fecha' => null, 'lugar' => null, 'sin_socios' => false], Arr::only((array) $anterior, $campos), Arr::only($datos, $campos));
        if ($fila['sin_socios'] && $this->activos($empresa)->where('rol', 'accionista')->exists()) {
            $this->error('sin_socios', 'Hay socios registrados. Finaliza su participación antes de indicar que no aplica.');
        }
        if ($fila['fecha'] && ($valores['fecha_inscripcion'] ?? null) && $valores['fecha_inscripcion'] < $fila['fecha']) {
            $this->error('fecha_inscripcion', 'La inscripción no puede preceder a la constitución.');
        }
        $fila['sin_socios'] = (int) $fila['sin_socios'];
        if ($anterior && $original === $valores && ! array_diff_assoc($fila, (array) $anterior)) {
            return;
        }
        $fila['datos'] = json_encode($valores, JSON_THROW_ON_ERROR);
        $query->updateOrInsert(['cliente_id' => $empresa->id], $fila + ['created_at' => $anterior->created_at ?? now(), 'updated_at' => now()]);
        $this->auditar($empresa, ActivityEvent::ConstitucionActualizada, 'cliente_constitucion', DB::table('cliente_constituciones')->where('cliente_id', $empresa->id)->value('id'));
    }

    private function activos(Cliente $empresa)
    {
        return DB::table('cliente_participaciones')->where('cliente_id', $empresa->id)->whereNull('hasta');
    }

    private function participacion(Cliente $empresa, array $datos, string $hoy): void
    {
        if (! config('identidad-clientes.escritura_habilitada')) {
            $this->error('persona_id', 'La escritura de identidad está desactivada. Solicita su activación antes de incorporar participantes.');
        }
        if ($datos['rol'] === 'representante' && $datos['tipo_persona'] !== 'fisica') {
            $this->error('tipo_persona', 'Selecciona una persona física para la representación.');
        }
        $busqueda = $this->buscar($empresa, $datos);
        if (! hash_equals($busqueda['revision'], $datos['revision'])) {
            $this->error('revision', 'Las coincidencias cambiaron. Busca nuevamente.');
        }
        $id = $datos['persona_id'] ?? null;
        if ($id && ! $busqueda['candidatos']->contains('id', $id)) {
            $this->error('persona_id', 'Selecciona una identidad de la búsqueda actual.');
        }
        if (! $id && $busqueda['candidatos']->isNotEmpty() && empty($datos['distinta'])) {
            $this->error('persona_id', 'Selecciona una identidad o confirma que es otra persona.');
        }
        $persona = $id ? $busqueda['candidatos']->firstWhere('id', $id) : Persona::create(Arr::only($datos, ['tipo_persona', 'nombre']));
        if ($this->activos($empresa)->where('rol', $datos['rol'])->where('persona_id', $persona->id)->exists()) {
            $this->error('persona_id', 'La persona ya tiene ese rol activo en esta empresa.');
        }
        if ($datos['rol'] === 'accionista') {
            $this->restablecerComposicion($empresa);
        }
        $id = DB::table('cliente_participaciones')->insertGetId([
            ...Arr::only($datos, ['rol', 'tipo_persona', 'rfc', 'email', 'telefono', 'porcentaje']),
            'codigo_pais' => filled($datos['telefono'] ?? null) ? '+'.ltrim($datos['codigo_pais'], '+') : null,
            'nombre' => $persona->nombre ?: $datos['nombre'], 'desde' => $datos['desde'] ?? $hoy,
            'cliente_id' => $empresa->id, 'persona_id' => $persona->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->auditar($empresa, ActivityEvent::ParticipacionCreada, 'cliente_participacion', $id);
    }

    private function restablecerComposicion(Cliente $empresa): void
    {
        if (DB::table('cliente_constituciones')->where('cliente_id', $empresa->id)->where('sin_socios', true)->exists()) {
            $this->constitucion($empresa, ['sin_socios' => false]);
        }
    }

    private function poder(Cliente $empresa, array $datos, string $hoy): void
    {
        $rol = $this->activos($empresa)->where('rol', 'representante')->where('id', $datos['participacion_id'])->first();
        if (! $rol) {
            $this->error('participacion_id', 'Selecciona un representante activo de esta empresa.');
        }
        $doc = $empresa->documentos()->whereKey($datos['documento_id'])->where('es_actual', true)->whereIn('clase_pm', ['acta', 'poder'])->lockForUpdate()->first();
        if (! $doc || ($doc->participacion_id && $doc->participacion_id != $rol->id)) {
            $this->error('documento_id', 'Selecciona un acta o poder actual que corresponda a esta representación.');
        }
        $query = DB::table('cliente_poderes')->where('participacion_id', $rol->id)->where('documento_id', $doc->id);
        if ($query->whereNull('finalizado_en')->where(fn ($q) => $q->whereNull('hasta')->orWhere('hasta', '>=', $hoy))->exists()) {
            $this->error('documento_id', 'Ya existe un poder vigente para este instrumento y representante.');
        }
        $campos = ['participacion_id', 'documento_id', 'facultades', 'desde', 'hasta'];
        $id = DB::table('cliente_poderes')->insertGetId(Arr::only($datos, $campos) + [
            'datos' => json_encode(Arr::except($datos, $campos), JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->auditar($empresa, ActivityEvent::PoderCreado, 'cliente_poder', $id);
    }

    private function finalizar(Cliente $empresa, int $id, bool $poder, string $hoy): void
    {
        $query = $poder ? DB::table('cliente_poderes')->whereIn('participacion_id', $this->activos($empresa)->select('id'))->whereNull('finalizado_en')
            : $this->activos($empresa);
        $cambio = $query->where('id', $id)->update([($poder ? 'finalizado_en' : 'hasta') => $hoy, 'updated_at' => now()]);
        if (! $cambio) {
            $this->error('id', 'La relación no está activa en esta empresa. Actualiza el expediente.');
        }
        $this->auditar($empresa, $poder ? ActivityEvent::PoderFinalizado : ActivityEvent::ParticipacionFinalizada, $poder ? 'cliente_poder' : 'cliente_participacion', $id);
    }

    private function auditar(Cliente $empresa, ActivityEvent $evento, string $tipo, int $id): void
    {
        $actor = auth()->user();
        if (! $this->log->log($evento, $evento->label(), $empresa, ['related' => ['type' => $tipo, 'id' => $id]], $actor, $actor->current_team_id, $empresa->sucursal_id, false)) {
            throw new \App\Exceptions\AuditoriaIdentidadNoDisponible;
        }
    }

    private function error(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
