<?php

namespace App\Services;

use App\Enums\ActivityEvent as Event;
use App\Models\Oferta;
use App\Models\OriginacionPolitica;
use App\Models\Persona;
use App\Models\ProductoCrediticio;
use App\Models\ProductoVersion;
use App\Models\Propuesta;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\Credito\EvidenciaFinanciera;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class OfertaService
{
    public function __construct(private FechaEmpresa $fecha, private EvidenciaFinanciera $fin) {}

    public function exigir(bool $ok, string $mensaje): void
    {
        if (! $ok) {
            throw ValidationException::withMessages(['oferta' => $mensaje]);
        }
    }

    public function qa(): void
    {
        abort_unless(config('originacion.qa_habilitado') && ! app()->isProduction(), 403);
    }

    public function registrar(Event $e, $model, User $u, ?int $oficina, array $meta = []): void
    {
        app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
        $this->exigir((bool) app(ActivityLogService::class)->log($e, $e->label(), $model, $meta, $u, teamId: $u->current_team_id, sucursalId: $oficina, inheritActorContext: false), 'No se pudo registrar la operación.');
    }

    public function excede(Propuesta $p): bool
    {
        return bccomp($p->snapshot['entrada']['monto'], OriginacionPolitica::findOrFail($p->politica_id)->condiciones['monto_maximo'], 4) > 0;
    }

    public function suspendida(ProductoVersion $v, bool $lock = false): bool
    {
        if ($lock) {
            ProductoCrediticio::lockForUpdate()->findOrFail($v->producto_crediticio_id);
        }

        return DB::table('producto_suspensiones')->where('producto_id', $v->producto_crediticio_id)->whereNull('reanudo_id')->where(fn ($q) => $q->whereNull('version_id')->orWhere('version_id', $v->id))->when($lock, fn ($q) => $q->lockForUpdate())->first() !== null;
    }

    public function disponible(ProductoVersion $v): ProductoVersion
    {
        $this->exigir(! $this->suspendida($v, true), 'La originación está suspendida. Consulta al responsable de productos.');

        return $v;
    }

    public function suspension(User $u, int $producto, ?int $version, string $motivo, bool $reanudar): void
    {
        $this->qa();
        Gate::forUser($u)->authorize('suspend productos-crediticios');
        DB::transaction(function () use ($producto, $version, $motivo, $reanudar, $u) {
            $m = ProductoCrediticio::lockForUpdate()->findOrFail($producto);
            if ($version !== null) {
                $m = ProductoVersion::where('producto_crediticio_id', $producto)->lockForUpdate()->findOrFail($version);
            }
            $q = DB::table('producto_suspensiones')->where('producto_id', $producto)->where('version_id', $version)->whereNull('reanudo_id');
            $id = $q->lockForUpdate()->value('id');
            $this->exigir((bool) $id === $reanudar, 'El estado cambió. Actualiza la página.');
            if ($reanudar) {
                $q->update(['reanudo_id' => $u->id, 'motivo_reanudacion' => $motivo, 'updated_at' => now()]);
            } else {
                $id = DB::table('producto_suspensiones')->insertGetId(['producto_id' => $producto, 'version_id' => $version, 'motivo' => $motivo, 'actor_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->registrar($reanudar ? Event::OfferResumed : Event::OfferSuspended, $m, $u, null, ['related' => ['type' => 'suspension', 'id' => $id]]);
        }, 5);
    }

    public function ejecutar(User $u, int $id, string $accion, array $datos)
    {
        $this->qa();

        return DB::transaction(function () use ($u, $id, $accion, $datos) {
            $actor = User::lockForUpdate()->findOrFail($u->id);
            $p = Propuesta::visibles($u)->lockForUpdate()->findOrFail($id);
            $s = $p->sucursal_id;
            abort_unless($actor->current_team_id == $u->current_team_id && $actor->current_sucursal_id == $s && $u->current_sucursal_id == $s && $actor->operaEnSucursal($s) && $u->can('read cotizaciones') && $datos['contexto'] == [$actor->current_team_id, $s], 403);
            $this->exigir($p->snapshot_hash === $datos['huella'] && $this->fin->hash($p->snapshot) === $p->snapshot_hash && $p->persona_id == $p->snapshot['persona_id'] && $p->politica_id == $p->snapshot['politica_id'], 'La propuesta cambió. Actualiza la página.');
            $o = Oferta::where('propuesta_id', $id)->lockForUpdate()->first();
            if ($o) {
                $this->exigir($o->huella === $p->snapshot_hash, 'La autorización corresponde a otra revisión.');
            }
            if ($accion === 'solicitud') {
                $this->exigir((bool) $o?->cotizacion_id, 'Primero emite la oferta.');

                return $this->vincular($o, $u, $datos);
            }
            Gate::forUser($u)->authorize($accion === 'autorizar' ? 'authorize cotizaciones' : 'issue cotizaciones');
            if ($o && ($accion === 'autorizar' || $o->cotizacion_id)) {
                return $o;
            }
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Documentar, $u);
            $v = $this->disponible(app(CotizacionService::class)->productoDisponible($p->producto_version_id, true));
            $pol = OriginacionPolitica::where('producto_version_id', $v->id)->latest('numero')->lockForUpdate()->first();
            $this->exigir($pol?->id == $p->politica_id && $pol->snapshot_hash === $p->snapshot['politica_hash'] && ! empty($pol->condiciones['reserva_dias']), 'Cambió la política. Prepara y autoriza otra propuesta.');
            $persona = Persona::lockForUpdate()->findOrFail($p->persona_id);
            $this->exigir($persona->tipo_persona === ($p->snapshot['vista']['tipo_persona'] ?? 'fisica'), 'Cambió la identidad destinataria.');
            if ($persona->tipo_persona === 'moral') {
                $this->exigir(app(RequisitosOperacionService::class)->habilitada($pol->condiciones)
                    && $persona->nombre === $p->snapshot['vista']['nombre'], 'Revisa la razón social y la política manual de la empresa.');
                $datos['mostrar_nombre_pdf'] = true;
            }
            $m = $p->snapshot['entrada']['monto'];
            $this->exigir(bccomp($m, bcadd($m, '0', 2), 4) === 0, 'Prepara otra propuesta con el monto en centavos.');
            $f = $p->snapshot['financiera'];
            $this->exigir($this->fin->crear($v, $f['comparacion'], $f['opcionales']) === $f, 'Las condiciones cambiaron.');
            $this->fin->validarFiscalidad($f['producto_efectivo']);
            if ($accion === 'autorizar') {
                $o = Oferta::create(['propuesta_id' => $id, 'huella' => $p->snapshot_hash, 'autorizador_id' => $u->id, 'team_id' => $u->current_team_id]);
                $this->registrar(Event::OfferAuthorized, $o, $u, $s);
            } else {
                $this->exigir((bool) $o, 'Autoriza primero esta revisión.');
                $c = app(CotizacionService::class)->emitir($datos, $u, $o);
                $o->update(['cotizacion_id' => $c->id, 'vence' => $c->escenario_snapshot['oferta']['vence']]);
            }

            return $o;
        }, 15);
    }

    public function verificar(Oferta $o, ?Solicitud $s = null): void
    {
        $this->qa();
        $c = $o->documento;
        $p = $o->propuesta;
        $this->exigir(! $o->cierre && $c && $this->fin->hash($p->snapshot) === $o->huella && $this->fin->hash($c->escenario_snapshot) === $c->escenario_hash && $c->escenario_snapshot['oferta']['huella'] === $o->huella && $c->escenario_snapshot['oferta']['id'] === $o->id && $c->escenario_snapshot['oferta']['vence'] === $o->vence && $c->persona_id == $p->persona_id && $c->sucursal_id == $p->sucursal_id && (! $s || ($s->persona_id == $c->persona_id && $s->sucursal_id == $c->sucursal_id)), 'La oferta está cerrada o su evidencia no corresponde a esta solicitud.');
        $this->exigir(($o->aprobacion_hasta ?? $o->reserva_hasta ?? $o->vence) >= $this->fecha->hoy()->toDateString(), 'Venció el plazo. Sustituye la oferta antes de continuar.');
    }

    public function campos(Oferta $o): array
    {
        $d = $o->propuesta->snapshot['entrada'];

        return \Illuminate\Support\Arr::only($d, ['producto_version_id', 'monto', 'plazo', 'periodicidad', 'metodo']) + ['fecha_estimada' => $d['fecha'], 'comisiones_opcionales' => $o->propuesta->snapshot['financiera']['opcionales']];
    }

    private function vincular(Oferta $o, User $u, array $datos): Solicitud
    {
        if ($o->solicitud_id) {
            $s = Solicitud::findOrFail($o->solicitud_id);
            Gate::forUser($u)->authorize('view', $s);
            $this->exigir(empty($datos['solicitud_id']) || $datos['solicitud_id'] == $s->id, 'Esta oferta ya se utilizó en otra solicitud.');

            return $s;
        }
        $this->verificar($o);
        $this->disponible(ProductoVersion::lockForUpdate()->findOrFail($o->propuesta->producto_version_id));
        $campos = $this->campos($o);
        if (isset($datos['solicitud_id'])) {
            $s = Solicitud::lockForUpdate()->findOrFail($datos['solicitud_id']);
            Gate::forUser($u)->authorize('update', $s);
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Capturar, $u, $s);
            $this->verificar($o, $s);
            $a = Oferta::where('solicitud_id', $s->id)->latest('id')->lockForUpdate()->first();
            $this->exigir($s->estado->editable() && $a && ! $a->cierre && $a->id < $o->id && $s->lock_version == ($datos['lock_version'] ?? -1), 'Selecciona un borrador o devolución con oferta anterior y actualiza la página.');
            $a->update(['cierre' => 'sustituida']);
            $o->anterior_id = $a->id;
            $s->update($campos + ['lock_version' => $s->lock_version + 1]);
            $s->eventos()->create(['tipo' => 'oferta_sustituida', 'actor_id' => $u->id, 'datos' => ['oferta_id' => $o->id]]);
            $this->registrar(Event::OfferReplaced, $a, $u, $s->sucursal_id, ['related' => ['type' => 'oferta', 'id' => $o->id]]);
        } else {
            $p = $o->propuesta;
            $captura = DB::table('persona_sucursal')->where('persona_id', $p->persona_id)->where('sucursal_id', $p->sucursal_id)->value('primera_captura_id');
            $d = $captura ? ['captura_id' => $captura] : ['cliente_id' => \App\Models\Cliente::where('persona_id', $p->persona_id)->where('sucursal_id', $p->sucursal_id)->firstOrFail()->id];
            $s = app(SolicitudService::class)->crear($campos + $d + ['clave_creacion' => (string) \Illuminate\Support\Str::uuid()], $u, $o);
            $this->verificar($o, $s);
        }
        $o->solicitud_id = $s->id;
        $o->save();
        $this->registrar(Event::OfferLinked, $o, $u, $s->sucursal_id, ['related' => ['type' => 'solicitud', 'id' => $s->id]]);

        return $s;
    }

    public function resumen(Solicitud $s, User $actor): ?array
    {
        $o = Oferta::actual($s);
        if (! $o) {
            return null;
        }
        $p = $o->propuesta;
        $dias = $p->snapshot['vista']['reserva_dias'];
        $hoy = $this->fecha->hoy();
        $limite = $o->aprobacion_hasta ?? $o->reserva_hasta ?? $o->vence;
        $vista = ['id' => $o->id, 'folio' => $o->documento->folio, 'vence' => $o->vence, 'reserva' => $o->reserva_hasta, 'aprobacion' => $o->aprobacion_hasta, 'cierre' => $o->cierre, 'dias' => $dias, 'estimada' => $hoy->addDays($dias - 1)->toDateString(), 'propuesta' => $actor->can('view', $o->documento) ? $p->id : null];
        if (! $s->estado->editable()) {
            return $vista;
        }
        if ($this->suspendida(ProductoVersion::findOrFail($p->producto_version_id))) {
            $vista['aviso'] = 'La originación está suspendida.';
        } elseif ($limite < $hoy->toDateString()) {
            $vista['aviso'] = 'Plazo vencido. Sustituye la oferta para continuar.';
        } elseif (! $o->ejercida_en && ! $o->documento->documentoGenerado?->archivo_hash) {
            $vista['aviso'] = 'Revisa la generación del PDF original antes de enviar.';
        }
        if ($s->fecha_estimada && $s->fecha_estimada->toDateString() !== $p->snapshot['entrada']['fecha']) {
            try {
                $actual = $this->recalcular($o, $s->fecha_estimada);
                $original = $p->snapshot['resultado'];
                $vista['cambio'] = ['antes' => $original['total_pagar'], 'despues' => $actual['total_pagar'], 'filas' => collect($actual['tabla'])->map(fn ($fila, $i) => ['antes' => $original['tabla'][$i]['fecha'], 'fecha' => $fila['fecha'], 'pago' => $fila['pago_total'] ?? null])->all()];
            } catch (ValidationException $e) {
                $vista['aviso'] = $e->getMessage();
            }
        }

        return $vista;
    }

    public function recalcular(Oferta $o, $fecha): array
    {
        $p = $o->propuesta;
        $d = $p->snapshot['entrada'];
        $v = ProductoVersion::findOrFail($p->producto_version_id);
        $problema = app(FechaOriginacion::class)->problema($fecha->toDateString(), $v);
        if ($problema) {
            $this->exigir(false, $problema);
        }
        try {
            return app(\App\Services\Credito\SimuladorCreditoSimple::class)->simular($v, $d['monto'], \App\Enums\PeriodicidadCredito::from($d['periodicidad']), $d['plazo'], \App\Enums\MetodoAmortizacion::from($d['metodo']), \Carbon\CarbonImmutable::parse($fecha->toDateString(), $this->fecha->zonaHoraria()), $d['comisiones_opcionales'] ?? [], incluirImpuestos: true, personalizadas: $d['condiciones_personalizadas'] ?? null, permitirCatIndisponible: true, calendarioOferta: $p->snapshot['resultado']['calendario_crediticio'] ?? null);
        } catch (ValidationException $e) {
            if (isset($e->errors()['calendario'])) {
                throw ValidationException::withMessages(['oferta' => 'La fecha queda fuera del calendario de la oferta. Elige otra fecha o renueva la oferta.']);
            }
            throw $e;
        }
    }

    public function ejercer(Oferta $o, Solicitud $s, User $u, ?int $confirmada): array
    {
        $this->verificar($o, $s);
        foreach ($this->campos($o) as $k => $v) {
            if ($k === 'fecha_estimada') {
                continue;
            }
            $this->exigir($k === 'monto' ? bccomp($s->monto, $v, 4) === 0 : ($k === 'comisiones_opcionales' ? ($s->$k ?? []) === $v : $v == $s->$k), 'Las condiciones difieren de la oferta.');
        }
        $tabla = $this->recalcular($o, $s->fecha_estimada);
        if ($s->fecha_estimada->toDateString() === $o->propuesta->snapshot['entrada']['fecha']) {
            $this->exigir($tabla['tabla'] === $o->documento->escenario_snapshot['resultado']['tabla'], 'La tabla difiere del original. Revisa la evidencia de la oferta.');
        }
        if (! $o->ejercida_en) {
            $this->exigir($confirmada === $o->id, 'Confirma la aceptación de la oferta.');
            $d = $o->documento->documentoGenerado;
            $this->exigir($d?->archivo_hash && hash_equals($d->archivo_hash, hash('sha256', Storage::disk($d->disk)->get($d->path) ?? '')), 'Se necesita el PDF original íntegro. Revisa la emisión.');
            $instante = now($this->fecha->zonaHoraria());
            $hoy = $instante->toImmutable()->startOfDay();
            $this->exigir($o->vence >= $hoy->toDateString(), 'La oferta venció. Solicita una renovación.');
            $o->update(['aceptacion_por' => $u->id, 'ejercida_en' => $instante->setTimezone(config('app.timezone')), 'reserva_hasta' => $hoy->addDays($o->propuesta->snapshot['vista']['reserva_dias'] - 1)->toDateString()]);
            $this->registrar(Event::OfferExercised, $o, $u, $s->sucursal_id);
        }

        return $o->documento->escenario_snapshot['oferta'] + ['folio' => $o->documento->folio, 'reserva_hasta' => $o->reserva_hasta, 'pdf_hash' => $o->documento->documentoGenerado->archivo_hash];
    }
}
