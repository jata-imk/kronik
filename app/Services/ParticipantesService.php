<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\OperacionEmpresa;
use App\Models\Cliente;
use App\Models\Persona;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ParticipantesService
{
    private function exigir(bool $ok): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['participantes' => 'La selección cambió o no corresponde a la operación. Revisa persona, garantía, instrumento y documento vigente.']);
        }
    }

    private function activos(Solicitud $s)
    {
        return DB::table('solicitud_participantes')->where('solicitud_id', $s->id)->whereNull('retirado_en')->orderBy('id');
    }

    private function personas(Solicitud $s)
    {
        return Persona::whereIn('id', DB::table('persona_sucursal')->where('sucursal_id', $s->sucursal_id)->select('persona_id'))->whereIn('tipo_persona', ['fisica', 'moral']);
    }

    public function opciones(Solicitud $s, string $q): array
    {
        $c = Cliente::findOrFail($s->cliente_id);
        Gate::authorize('view', $c);
        $hoy = app(FechaEmpresa::class)->hoy()->toDateString();
        $docs = app(ClienteDocumentoService::class);
        $documentos = $c->documentos()->where(fn ($q) => $q->whereNull('clase_pm')->orWhereNotIn('clase_pm', ['acta', 'poder']))->where('es_actual', true)->where('estado', 'validado')->get()->filter(fn ($d) => $docs->vigente($d, $hoy) && $docs->archivoDisponible($d))->values()->map->only(['id', 'nombre', 'tipo', 'version']);
        $personas = mb_strlen($q) >= 2 ? $this->personas($s)->where('nombre', 'like', '%'.addcslashes($q, '_%').'%')->limit(25)->get(['id', 'nombre', 'tipo_persona']) : [];
        $garantias = $c->garantias()->with('propietario:id,persona_id')->get()->map(fn ($g) => ['id' => $g->id, 'descripcion' => $g->descripcion, 'persona_id' => $g->propietario_cliente_id ? $g->propietario?->persona_id : $c->persona_id]);
        $poderes = [];
        if ($c->esMoral()) {
            $m = app(IntegracionMoralService::class)->leer($c, $hoy);
            foreach ($m['poderes'] as $p) {
                $r = $m['participantes']->firstWhere('id', $p->participacion_id);
                if ($p->acreditado && $r->rol === 'representante') {
                    $poderes[] = ['id' => $p->id, 'desde' => $p->desde, 'hasta' => $p->hasta, 'facultades' => $p->facultades, 'nombre' => $r->nombre, 'persona_id' => $r->persona_id, 'documento_id' => $p->documento_id];
                }
            }
        }

        return compact('personas', 'garantias', 'documentos', 'poderes') + ['titular' => $c->persona_id];
    }

    private function resolver(Solicitud $s, Cliente $c, array $data, bool $lock): array
    {
        $rol = $data['rol'];
        $id = (int) $data['persona_id'];
        $p = Persona::whereKey($id)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $this->exigir($p && filled($p->nombre) && $c->persona_id && (! $s->persona_id || $c->persona_id == $s->persona_id));
        $d = $c->documentos()->whereKey($data['documento_id'])->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $docs = app(ClienteDocumentoService::class);
        $hoy = app(FechaEmpresa::class)->hoy()->toDateString();
        $this->exigir($d && $d->es_actual && $d->estado->value === 'validado' && $docs->vigente($d, $hoy) && $docs->archivoDisponible($d));
        $a = ['persona_id' => $id, 'nombre' => $p->nombre, 'rol' => $rol, 'documento_id' => $d->id, 'version' => $d->version, 'vence' => $d->vence_en?->toDateString()];
        if ($d->titular_persona_id) {
            $this->exigir($d->titular_persona_id == $id && $d->rol_titular === $rol);
        }
        if ($d->participacion_id) {
            $this->exigir(DB::table('cliente_participaciones')->where(['cliente_id' => $c->id, 'persona_id' => $id, 'id' => $d->participacion_id])->exists());
        }
        $this->exigir($rol === 'aportante' || (empty($data['nueva']) && empty($data['garantia_id'])));
        if ($rol === 'representante') {
            $this->exigir($c->esMoral());
            $m = app(IntegracionMoralService::class)->leer($c, $hoy);
            $poder = $m['poderes']->firstWhere('id', $data['poder_id']);
            $r = $m['participantes']->firstWhere('id', $poder?->participacion_id);
            $this->exigir($poder && $poder->acreditado && $poder->documento_id == $d->id && $r && $r->persona_id == $id && $r->rol === 'representante');
            $a['nombre'] = $r->nombre;

            return $a + ['poder_id' => $poder->id, 'participacion_id' => $r->id, 'hasta' => $poder->hasta];
        }
        $this->exigir(empty($data['poder_id']) && ! in_array($d->clase_pm, ['acta', 'poder'], true));
        if ($rol !== 'aportante') {
            $this->exigir($p->tipo_persona === 'fisica' && $id != $c->persona_id && $this->personas($s)->whereKey($id)->exists());

            return $a;
        }
        if (! empty($data['garantia_id'])) {
            $g = $c->garantias()->whereKey($data['garantia_id'])->when($lock, fn ($q) => $q->lockForUpdate())->first();
            $this->exigir($g && empty($data['nueva']) && ($g->propietario_cliente_id ? $g->propietario?->persona_id : $c->persona_id) == $id);

            return $a + ['garantia_id' => $g->id, 'bien' => ['tipo' => $g->tipo->value] + $g->only(['descripcion', 'valor_estimado', 'moneda', 'propietario_cliente_id'])];
        }
        $this->exigir(! empty($data['nueva']) && ($id == $c->persona_id || $this->personas($s)->whereKey($id)->exists()));

        return $a + ['nueva' => collect($data['nueva'])->except('notas')->all()];
    }

    public function cambiar(Solicitud $s, User $actor, array $data, ?int $anterior, bool $retiro): void
    {
        DB::transaction(function () use ($s, $actor, $data, $anterior, $retiro) {
            ContactoComercial::bloquear();
            $s = Solicitud::lockForUpdate()->findOrFail($s->id);
            Gate::forUser($actor)->authorize('update', $s);
            app(EmpresaOperacionService::class)->exigir(OperacionEmpresa::Capturar, $actor, $s);
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            $this->exigir($s->estado->editable() && $actor->operaEnSucursal($s->sucursal_id) && $s->lock_version == (int) $data['lock_version']);
            $c = Cliente::lockForUpdate()->findOrFail($s->cliente_id);
            Gate::forUser($actor)->authorize('view', $c);
            if ($anterior !== null) {
                $this->exigir($this->activos($s)->where('id', $anterior)->update(['retirado_en' => now()]) === 1);
            }
            $id = $anterior;
            if (! $retiro) {
                $a = $this->resolver($s, $c, $data, true);
                foreach ($this->lista($s) as $otro) {
                    if ($a['rol'] === 'aportante') {
                        $this->exigir(! isset($a['garantia_id']) || $a['garantia_id'] !== ($otro['garantia_id'] ?? null));
                    } else {
                        $this->exigir($otro['rol'] !== $a['rol'] || $otro['persona_id'] !== $a['persona_id']);
                    }
                }
                $id = DB::table('solicitud_participantes')->insertGetId(['solicitud_id' => $s->id, 'persona_id' => $a['persona_id'], 'rol' => $a['rol'], 'actor_id' => $actor->id, 'anterior_id' => $anterior, 'seleccion' => json_encode($a, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);
                if ($a['rol'] === 'aportante') {
                    DB::table('solicitud_garantias')->insert(['participante_id' => $id, 'origen_id' => $a['garantia_id'] ?? null, 'datos' => json_encode($a['bien'] ?? $data['nueva'], JSON_THROW_ON_ERROR)]);
                }
            }
            $event = $retiro ? ActivityEvent::ParticipantRemoved : ($anterior ? ActivityEvent::ParticipantReplaced : ActivityEvent::ParticipantAdded);
            $s->increment('lock_version');
            $s->eventos()->create(['actor_id' => $actor->id, 'tipo' => substr($event->value, 10), 'datos' => ['participante_id' => $id, 'anterior_id' => $anterior]]);
            $this->exigir((bool) app(ActivityLogService::class)->log($event, $event->label(), $s, ['related' => ['type' => 'solicitud_participante', 'id' => $id], 'result' => 'success'], $actor, $actor->current_team_id, $s->sucursal_id, false));
        }, 5);
    }

    public function lista(Solicitud $s): array
    {
        return $this->activos($s)->get()->map(fn ($r) => ['id' => $r->id] + json_decode($r->seleccion, true, 512, JSON_THROW_ON_ERROR))->all();
    }

    public function validar(Solicitud $s, Cliente $c, array $lista, bool $lock): void
    {
        foreach ($lista as $a) {
            $this->exigir($a == ['id' => $a['id']] + $this->resolver($s, $c, $a, $lock));
        }
    }
}
