<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\MetodoAmortizacion;
use App\Enums\OperatorNotificationEvent;
use App\Enums\PeriodicidadCredito;
use App\Enums\SolicitudEstado;
use App\Enums\UserStatus;
use App\Models\Cliente;
use App\Models\Oferta;
use App\Models\ProductoVersion;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\Credito\SimuladorCreditoSimple;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SolicitudService
{
    private const CAMPOS = ['comisiones_opcionales', 'producto_version_id', 'monto', 'plazo', 'periodicidad', 'metodo', 'destino', 'fecha_estimada'];

    // Destino is complementary: it is stored and frozen in the snapshot, but not required to submit.
    public const REQUERIDOS_ENVIO = ['producto_version_id', 'monto', 'plazo', 'periodicidad', 'metodo', 'fecha_estimada'];

    public function __construct(
        private readonly FechaEmpresa $fecha,
        private readonly ProductoVersionService $productos,
        private readonly SimuladorCreditoSimple $simulador,
        private readonly ActivityLogService $actividad,
        private readonly OperatorNotificationService $notificaciones,
    ) {}

    public function crear(array $data, User $actor, ?Oferta $oferta = null): Solicitud
    {
        Gate::forUser($actor)->authorize('create', Solicitud::class);

        return DB::transaction(function () use ($data, $actor, $oferta) {
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Capturar, $actor);
            ContactoComercial::bloquear();
            $actual = User::query()->lockForUpdate()->findOrFail($actor->id);
            $oficina = $actual->current_sucursal_id;
            abort_unless($actual->current_team_id === $actor->current_team_id && $oficina && $actual->operaEnSucursal($oficina)
                && $actual->belongsToSucursal($actual->currentSucursal), 403);
            $this->sucursal($oficina, $actor);
            if (isset($data['captura_id'])) {
                abort_unless(config('identidad-clientes.escritura_habilitada') && ! isset($data['cliente_id']), 403);
                app(CapturaComercialService::class)->contexto($actual);
                $captura = \App\Models\CapturaComercial::where('sucursal_id', $oficina)->lockForUpdate()->findOrFail($data['captura_id']);
                if (! $captura->persona_id || $captura->estado === 'pendiente') {
                    $this->error('captura_id', 'Confirma la identidad antes de iniciar una solicitud.');
                }
                abort_unless(DB::table('persona_sucursal')->where('persona_id', $captura->persona_id)
                    ->where('sucursal_id', $oficina)->whereNotNull('primera_captura_id')->exists(), 403);
                $persona = \App\Models\Persona::lockForUpdate()->findOrFail($captura->persona_id);
                $cliente = Cliente::where('persona_id', $persona->id)->lockForUpdate()->first();
            } else {
                $cliente = Cliente::query()->lockForUpdate()->findOrFail($data['cliente_id']);
                $this->sucursal($cliente->sucursal_id, $actor);
                $persona = $cliente->persona()->lockForUpdate()->first();
            }
            if ($oferta) {
                $data = array_replace($data, app(OfertaService::class)->campos($oferta));
            } elseif (! empty($data['comisiones_opcionales'])) {
                $data['comisiones_opcionales'] = array_map('intval', $data['comisiones_opcionales']);
                sort($data['comisiones_opcionales']);
            } else {
                unset($data['comisiones_opcionales']);
            }
            $hash = hash('sha256', json_encode(Arr::only($data, ['cliente_id', 'captura_id', ...self::CAMPOS]), JSON_THROW_ON_ERROR));
            $existing = Solicitud::where('creada_por', $actor->id)->where('clave_creacion', $data['clave_creacion'])->first();
            if ($existing) {
                if ((int) $existing->sucursal_id !== (int) $oficina || ! hash_equals($existing->creacion_hash, $hash)) {
                    $this->error('clave_creacion', 'Esta operación ya se registró con otros datos. Abre una nueva solicitud.');
                }

                return $existing;
            }
            if (! $oferta) {
                $this->validarOpcionales($this->productoDisponible($data['producto_version_id'] ?? null), $data['comisiones_opcionales'] ?? []);
            }
            $convertir = $persona && $persona->categoria !== 'cliente';
            if ($convertir) {
                app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            }
            $solicitud = Solicitud::create([
                ...Arr::only($data, self::CAMPOS),
                'cliente_id' => $cliente?->id,
                'persona_id' => $persona?->id,
                'sucursal_id' => $oficina,
                'creada_por' => $actor->id,
                'responsable_id' => $actor->id,
                'clave_creacion' => $data['clave_creacion'],
                'creacion_hash' => $hash,
                'estado' => SolicitudEstado::Borrador,
            ]);
            if ($convertir && ! $this->actividad->log(ActivityEvent::PersonConverted, ActivityEvent::PersonConverted->label(),
                $persona, ['related' => ['type' => 'solicitud', 'id' => $solicitud->id]], $actor,
                teamId: $actor->current_team_id, sucursalId: $oficina, inheritActorContext: false)) {
                $this->error('solicitud', 'No se pudo registrar la conversión.');
            }
            $this->evento($solicitud, $actor, 'creada', ActivityEvent::ApplicationCreated);

            return $solicitud;
        }, attempts: 5);
    }

    public function guardar(Solicitud $solicitud, array $data, User $actor): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $data, $actor) {
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Capturar, $actor, $solicitud);
            $solicitud = $this->bloquear($solicitud, $actor, 'update', $data['lock_version']);
            if (! $solicitud->estado->editable()) {
                $this->error('solicitud', 'La solicitud enviada no admite cambios de condiciones.');
            }
            $oferta = Oferta::actual($solicitud);
            if ($oferta) {
                app(OfertaService::class)->exigir(! array_intersect(array_keys($data), ['comisiones_opcionales', 'producto_version_id', 'monto', 'plazo', 'periodicidad', 'metodo']), 'Para modificar condiciones sustituye la oferta.');
                $data = Arr::only($data, ['fecha_estimada', 'destino']);
                $producto = ProductoVersion::findOrFail($solicitud->producto_version_id);
            } else {
                $producto = $this->productoDisponible(array_key_exists('producto_version_id', $data) ? $data['producto_version_id'] : $solicitud->producto_version_id);
            }
            if (array_key_exists('comisiones_opcionales', $data) || $producto?->id !== $solicitud->producto_version_id) {
                $ids = array_map('intval', $data['comisiones_opcionales'] ?? []);
                sort($ids);
                $this->validarOpcionales($producto, $ids);
                $data['comisiones_opcionales'] = $ids ?: null;
            }
            $solicitud->fill(Arr::only($data, self::CAMPOS));
            if ($oferta && $solicitud->isDirty('fecha_estimada')) {
                app(OfertaService::class)->exigir((bool) $solicitud->fecha_estimada, 'Selecciona la fecha de disposición.');
                app(OfertaService::class)->recalcular($oferta, $solicitud->fecha_estimada);
            }
            if (! $solicitud->isDirty()) {
                return $solicitud;
            }
            $solicitud->lock_version++;
            $solicitud->save();
            $this->evento($solicitud, $actor, 'borrador_actualizado', ActivityEvent::ApplicationUpdated);

            return $solicitud;
        });
    }

    public function vincular(Solicitud $solicitud, int $version, int $clienteId, User $actor): void
    {
        DB::transaction(function () use ($solicitud, $version, $clienteId, $actor) {
            ContactoComercial::bloquear();
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Capturar, $actor, $solicitud);
            $solicitud = $this->bloquear($solicitud, $actor, 'update', $version);
            $cliente = Cliente::lockForUpdate()->findOrFail($clienteId);
            if (! $solicitud->estado->editable() || $solicitud->cliente_id || ! $solicitud->persona_id
                || $cliente->persona_id != $solicitud->persona_id) {
                $this->error('cliente_id', 'El expediente no corresponde a la persona del borrador o ya está vinculado.');
            }
            Gate::forUser($actor)->authorize('view', $cliente);
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            $solicitud->update(['cliente_id' => $clienteId, 'lock_version' => $version + 1]);
            $this->evento($solicitud, $actor, 'expediente_vinculado', ActivityEvent::ApplicationLinked, ['cliente_id' => $clienteId]);
        });
    }

    public function preparacion(Solicitud $solicitud, ?Cliente $cliente): array
    {
        $faltantes = $avisos = [];
        if (! $cliente) {
            $faltantes[] = 'Expediente pendiente. Completa o vincula el expediente antes de enviar.';
        } elseif ($solicitud->persona_id && $cliente->persona_id != $solicitud->persona_id) {
            $faltantes[] = 'El expediente no corresponde a la persona de la solicitud.';
        } elseif ($cliente->datosFiscales()->count() !== 1 || ! in_array($cliente->datosFiscales->tipo_persona, ['fisica', 'moral'], true)) {
            $faltantes[] = 'Revisa la identidad fiscal del cliente.';
        } else {
            $fiscal = $cliente->datosFiscales;
            $moral = $fiscal->tipo_persona === 'moral';
            if ($moral) {
                $integracion = app(IntegracionMoralService::class)->leer($cliente, $this->fecha->hoy()->toDateString());
                $faltantes = $integracion['faltantes'];
                $avisos = $integracion['avisos'];
            } else {
                foreach (['primer_nombre' => 'nombre', 'apellido_paterno' => 'apellido paterno', 'fecha_nacimiento' => 'fecha de nacimiento',
                    'pais_nacimiento_id' => 'país de nacimiento', 'sexo' => 'sexo', 'telefono' => 'teléfono', 'email' => 'correo'] as $campo => $nombre) {
                    if (blank($cliente->$campo)) {
                        $faltantes[] = "Completa el dato de {$nombre}.";
                    }
                }
                if (blank($fiscal->curp)) {
                    $faltantes[] = 'Completa la CURP.';
                }
                if (in_array($fiscal->rfc, \App\Rules\Rfc::genericos(), true)) {
                    $avisos[] = 'RFC genérico: identidad fiscal propia pendiente.';
                }
            }
            if (blank($fiscal->rfc)) {
                $faltantes[] = 'Completa el RFC.';
            }
            if (! $cliente->direcciones->contains(fn ($d) => (! $moral || $d->tipo === 'fiscal') && filled($d->linea_uno)
                && $d->division_admin_uno_id && $d->division_admin_dos_id && $d->division_admin_tres_id)) {
                $faltantes[] = $moral ? 'Completa el domicilio fiscal.' : 'Completa el domicilio.';
            }
        }

        return compact('faltantes', 'avisos');
    }

    public function enviar(Solicitud $solicitud, int $version, User $actor, ?array $personalizadas = null, ?int $aceptacion = null, bool $facultades = false): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $version, $actor, $personalizadas, $aceptacion, $facultades) {
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Originar, $actor, $solicitud);
            $solicitud = $this->bloquear($solicitud, $actor, 'update', $version);
            if (! $solicitud->estado->editable()) {
                $this->error('solicitud', 'Esta solicitud ya fue enviada a revisión.');
            }
            foreach (self::REQUERIDOS_ENVIO as $field) {
                if (blank($solicitud->$field)) {
                    $this->error($field, 'Completa este dato antes de enviar la solicitud a revisión.');
                }
            }
            $cliente = Cliente::query()->lockForUpdate()->find($solicitud->cliente_id);
            $preparacion = $this->preparacion($solicitud, $cliente);
            if ($preparacion['faltantes']) {
                $this->error('expediente', implode(' ', $preparacion['faltantes']));
            }
            $oferta = Oferta::where('solicitud_id', $solicitud->id)->latest('id')->lockForUpdate()->first();
            if ($oferta) {
                $svc = app(OfertaService::class);
                $tipo = $oferta->propuesta->snapshot['vista']['tipo_persona'] ?? 'fisica';
                $svc->exigir($tipo === $cliente->datosFiscales->tipo_persona, 'El tipo de persona no corresponde a la oferta.');
                if ($tipo === 'moral') {
                    $svc->exigir($oferta->propuesta->snapshot['vista']['nombre'] === $cliente->denominacion(), 'La razón social del expediente difiere de la oferta. Revisa la identidad y sustituye la oferta.');
                }
                $producto = $svc->disponible(ProductoVersion::lockForUpdate()->findOrFail($solicitud->producto_version_id));
                $evidenciaOferta = $svc->ejercer($oferta, $solicitud, $actor, $aceptacion);
                $personalizadas = $oferta->propuesta->snapshot['entrada']['condiciones_personalizadas'] ?? null;
            } else {
                $producto = $this->productoDisponible($solicitud->producto_version_id);
            }
            // A contractual date is not a UTC instant. Rebuild it in the
            // lender's zone instead of converting Eloquent's midnight cast.
            $fecha = CarbonImmutable::parse($solicitud->fecha_estimada->toDateString(), $this->fecha->zonaHoraria())->startOfDay();
            if ($problema = app(FechaOriginacion::class)->problema($fecha->toDateString(), $producto)) {
                $this->error('fecha_estimada', $problema);
            }
            $simulacion = $this->simulador->simular($producto, $solicitud->monto,
                PeriodicidadCredito::from($solicitud->periodicidad), $solicitud->plazo,
                MetodoAmortizacion::from($solicitud->metodo), $fecha, $solicitud->comisiones_opcionales ?? [],
                personalizadas: $personalizadas, permitirCatIndisponible: (bool) $oferta, calendarioOferta: $oferta?->propuesta->snapshot['resultado']['calendario_crediticio'] ?? null);
            $comparacion = $simulacion['condiciones'] ?? \App\Services\Credito\CondicionesSimulacion::resolver(
                $producto, ['version_id' => $producto->id], $solicitud->comisiones_opcionales ?? [])->comparacion;
            $financiera = app(\App\Services\Credito\EvidenciaFinanciera::class)->crear($producto, $comparacion, $solicitud->comisiones_opcionales ?? []);
            if ($oferta) {
                $svc->exigir($financiera === $oferta->propuesta->snapshot['financiera'], 'Las condiciones financieras cambiaron.');
            }
            if (! array_key_exists('cat_efectivo', $simulacion)) {
                $simulacion['cat_efectivo'] = $simulacion['cat'];
            }
            $politica = app(OriginacionPoliticaService::class)->vigente($producto->id);
            $participantes = app(ParticipantesService::class)->lista($solicitud);
            if ($participantes) {
                app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            }
            app(ParticipantesService::class)->validar($solicitud, $cliente, $participantes, true);
            $snapshot = [
                ...app(PendientesExpedienteService::class)->envio($solicitud, $cliente, $participantes, $politica?->condiciones ?? []),
                ...app(RequisitosOperacionService::class)->envio($solicitud, $cliente, $politica?->condiciones ?? [], $participantes, $actor, $facultades, (bool) $oferta),
                'participantes' => $participantes,
                'acreditada' => ['persona_id' => $cliente->persona_id, 'cliente_id' => $cliente->id,
                    'nombre' => $cliente->esMoral() ? $cliente->datosFiscales->razon_social : trim(implode(' ', array_filter($cliente->only(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno']))))],
                'formato' => 2, 'financiera' => $financiera,
                'politica_originacion' => $politica?->only(['id', 'numero', 'condiciones', 'snapshot_hash']),
                'persona_id' => $solicitud->persona_id ?? $cliente->persona_id,
                'avisos_expediente' => $preparacion['avisos'],
                ...($cliente->esMoral() ? ['formato_expediente_pm' => 2] : []),
                'identidad_cliente' => app(SolicitudExpedienteService::class)->identidad($cliente),
                'condiciones' => $solicitud->only(self::CAMPOS),
                'cliente_id' => $solicitud->cliente_id,
                'cliente' => app(SolicitudExpedienteService::class)->datosCliente($cliente),
                'sucursal_id' => $solicitud->sucursal_id,
                'producto' => $producto->snapshot,
                'simulacion_informativa' => $simulacion,
            ];
            if ($oferta) {
                $snapshot['oferta'] = $evidenciaOferta;
            }
            $revision = $solicitud->revisiones()->create([
                'numero' => ($solicitud->revisiones()->max('numero') ?? 0) + 1, 'producto_version_id' => $producto->id, 'creada_por' => $actor->id,
                'snapshot' => $snapshot, 'snapshot_hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
            ]);
            $this->productos->registrarUso($producto, 'solicitud_revisiones', $revision->id);
            $solicitud->update(['estado' => SolicitudEstado::EnRevision, 'enviada_en' => now(), 'lock_version' => $solicitud->lock_version + 1]);
            $this->evento($solicitud, $actor, 'enviada', ActivityEvent::ApplicationSubmitted, ['revision' => $revision->numero]);

            return $solicitud;
        });
    }

    public function asignar(Solicitud $solicitud, int $version, int $responsableId, User $actor): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $version, $responsableId, $actor) {
            $solicitud = $this->bloquear($solicitud, $actor, 'assign', $version);
            if (in_array($solicitud->estado, [SolicitudEstado::Rechazada, SolicitudEstado::Cancelada], true)) {
                $this->error('solicitud', 'La solicitud está cerrada y no admite reasignaciones.');
            }
            $responsable = User::findOrFail($responsableId);
            if ($responsable->status !== UserStatus::Active
                || ! $responsable->sucursales()->whereKey($solicitud->sucursal_id)->exists()
                || ! Gate::forUser($responsable)->allows('viewAny', Solicitud::class)) {
                $this->error('responsable_id', 'Selecciona una persona activa con acceso a solicitudes y a esta sucursal en el equipo actual.');
            }
            if ($solicitud->responsable_id === $responsable->id) {
                return $solicitud;
            }
            $solicitud->update(['responsable_id' => $responsable->id, 'lock_version' => $solicitud->lock_version + 1]);
            $this->evento($solicitud, $actor, 'asignada', ActivityEvent::ApplicationAssigned, ['responsable_id' => $responsable->id]);
            $this->notificaciones->publish(
                $responsable,
                $actor->current_team_id,
                $solicitud->sucursal_id,
                OperatorNotificationEvent::ApplicationAssigned,
                "solicitud:{$solicitud->id}:asignada:{$solicitud->lock_version}:{$responsable->id}",
                'Solicitud asignada',
                'Se te asignó una solicitud para seguimiento.',
            );

            return $solicitud;
        });
    }

    public function resolver(Solicitud $solicitud, array $data, User $actor): Solicitud
    {
        Gate::forUser($actor)->authorize(($data['accion'] ?? null) === 'cancelar' ? 'cancel' : 'review', $solicitud);
        if (is_string($data['motivo'] ?? null)) {
            $data['motivo'] = trim($data['motivo']);
        }
        $data = Validator::make($data, [
            'lock_version' => 'required|integer|min:0',
            'respaldos' => 'sometimes|array|max:3',
            'respaldos.*' => ['string', 'distinct', Rule::in(array_keys(RequisitosOperacionService::RESPALDOS))],
            'accion' => ['required', Rule::in(['devolver', 'rechazar', 'cancelar'])],
            'motivo' => ['required', 'string', 'min:10', 'max:2000', 'regex:/\S/u'],
            'responsable_id' => 'required_if:accion,devolver|nullable|integer|exists:users,id',
        ])->validate();

        return DB::transaction(function () use ($solicitud, $data, $actor) {
            $solicitud = $this->bloquear($solicitud, $actor, $data['accion'] === 'cancelar' ? 'cancel' : 'review', $data['lock_version']);
            $permitido = $data['accion'] === 'cancelar'
                ? in_array($solicitud->estado, [SolicitudEstado::Borrador, SolicitudEstado::Devuelta, SolicitudEstado::EnRevision, SolicitudEstado::Aprobada, SolicitudEstado::Formalizada], true)
                : ($solicitud->estado === SolicitudEstado::EnRevision || ($data['accion'] === 'devolver' && in_array($solicitud->estado, [SolicitudEstado::Aprobada, SolicitudEstado::Formalizada], true)));
            if (! $permitido) {
                $this->error('solicitud', 'Esta acción no está disponible en el estado actual de la solicitud. Actualiza la página.');
            }
            $responsableId = $solicitud->responsable_id;
            if ($data['accion'] === 'devolver') {
                $responsable = User::findOrFail($data['responsable_id']);
                if ($responsable->status !== UserStatus::Active
                    || ! $responsable->sucursales()->whereKey($solicitud->sucursal_id)->exists()
                    || ! Gate::forUser($responsable)->allows('viewAny', Solicitud::class)
                    || ! $responsable->can('update solicitudes')) {
                    $this->error('responsable_id', 'Selecciona una persona activa de esta sucursal con acceso para corregir solicitudes.');
                }
                $responsableId = $responsable->id;
            }
            [$estado, $event, $tipo] = match ($data['accion']) {
                'devolver' => [SolicitudEstado::Devuelta, ActivityEvent::ApplicationReturned, 'devuelta'],
                'rechazar' => [SolicitudEstado::Rechazada, ActivityEvent::ApplicationRejected, 'rechazada'],
                'cancelar' => [SolicitudEstado::Cancelada, ActivityEvent::ApplicationCancelled, 'cancelada'],
            };
            $revision = $solicitud->revisiones()->latest('numero')->first();
            $resolucion = $solicitud->resoluciones()->create([
                'solicitud_revision_id' => $revision?->id, 'actor_id' => $actor->id,
                'evidencia' => $data['accion'] === 'devolver' && ! empty($data['respaldos']) ? ['respaldos' => array_values($data['respaldos'])] : null,
                'responsable_id' => $responsableId, 'accion' => $data['accion'], 'motivo' => trim($data['motivo']),
            ]);
            $solicitud->update(['estado' => $estado, 'responsable_id' => $responsableId, 'lock_version' => $solicitud->lock_version + 1]);
            if ($data['accion'] !== 'devolver' && ($oferta = Oferta::actual($solicitud))) {
                $oferta->update(['cierre' => $data['accion']]);
                app(OfertaService::class)->registrar(ActivityEvent::OfferClosed, $oferta, $actor, $solicitud->sucursal_id);
            }
            // Only identifiers in the shared timeline; never copy reasons into technical logs.
            $this->evento($solicitud, $actor, $tipo, $event, ['resolucion_id' => $resolucion->id, 'revision' => $revision?->numero]);
            if ($data['accion'] === 'devolver') {
                $this->notificaciones->publish(
                    $responsable,
                    $actor->current_team_id,
                    $solicitud->sucursal_id,
                    OperatorNotificationEvent::ApplicationReturned,
                    "solicitud:{$solicitud->id}:devuelta:{$resolucion->id}:{$responsable->id}",
                    'Solicitud devuelta',
                    'Una solicitud requiere correcciones.',
                );
            }

            return $solicitud;
        });
    }

    public function dictaminar(Solicitud $solicitud, array $data, User $actor): Solicitud
    {
        $pld = ($data['tipo_dictamen'] ?? null) === 'pld';
        $ability = $pld ? 'compliance' : 'evaluate';
        Gate::forUser($actor)->authorize($ability, $solicitud);
        // La evaluación manual empresarial también exige justificar un resultado favorable.
        // Methodology and sources are no longer captured; historical records keep them untouched.
        $data = Arr::only($data, ['reporte_sic_id', 'lock_version', 'tipo_dictamen', 'resultado', 'fundamento', 'nivel_riesgo']);
        if (is_string($data['fundamento'] ?? null)) {
            // Unicode-aware trim so a non-breaking space cannot pass as an explanation.
            $comentario = preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $data['fundamento']) ?? trim($data['fundamento']);
            $data['fundamento'] = $comentario === '' ? null : $comentario;
        }
        $adverso = $pld ? 'bloqueada' : 'desfavorable';
        $data = Validator::make($data, [
            'lock_version' => 'required|integer|min:0',
            'reporte_sic_id' => ['nullable', 'integer', 'min:1'],
            'tipo_dictamen' => ['required', Rule::in(['evaluacion', 'pld'])],
            'resultado' => ['required', Rule::in($pld ? ['sin_observaciones', 'pendiente', 'bloqueada'] : ['favorable', 'pendiente', 'desfavorable'])],
            'fundamento' => [Rule::requiredIf(($data['resultado'] ?? null) === $adverso), 'nullable', 'string', 'max:4000'],
            'nivel_riesgo' => $pld ? ['required', Rule::in(['bajo', 'medio', 'alto', 'sin_determinar'])] : ['prohibited'],
        ], [
            'fundamento.required' => $pld
                ? 'Escribe un comentario que explique por qué la revisión PLD queda Bloqueada.'
                : 'Escribe un comentario que explique por qué la evaluación es Desfavorable.',
            'nivel_riesgo.prohibited' => 'El nivel de riesgo se registra únicamente en la revisión PLD.',
        ], ['fundamento' => 'comentario', 'nivel_riesgo' => 'riesgo'])->validate();
        if ($pld && $data['resultado'] === 'sin_observaciones' && $data['nivel_riesgo'] === 'sin_determinar') {
            $this->error('nivel_riesgo', 'Determina el nivel de riesgo antes de concluir sin observaciones.');
        }

        return DB::transaction(function () use ($solicitud, $data, $actor, $ability) {
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Originar, $actor, $solicitud);
            $solicitud = $this->bloquear($solicitud, $actor, $ability, $data['lock_version']);
            if ($solicitud->estado !== SolicitudEstado::EnRevision) {
                $this->error('solicitud', 'Solo puedes registrar dictámenes cuando la solicitud está en revisión.');
            }
            $revision = $solicitud->revisiones()->latest('numero')->firstOrFail();
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($solicitud->cliente_id);
            if ($solicitud->producto_version_id) {
                app(OfertaService::class)->disponible(ProductoVersion::findOrFail($solicitud->producto_version_id));
            }
            if (isset($revision->snapshot['representacion']) && $data['resultado'] === 'favorable' && blank($data['fundamento'] ?? null)) {
                $this->error('fundamento', 'Explica el fundamento de la evaluación de la empresa.');
            }
            $pld = $data['tipo_dictamen'] === 'pld';
            $reglasSic = $revision->snapshot['politica_originacion']['condiciones'] ?? [];
            $reporte = $pld ? null : app(\App\Services\SICs\SicRequisito::class)->evaluar($revision->id, $cliente, $reglasSic);
            if ($reporte && $data['resultado'] === 'favorable' && (! Gate::forUser($actor)->allows('read historial-crediticio') || ! Gate::forUser($actor)->allows('view', $cliente))) {
                $this->error('reporte_sic_id', 'Necesitas permiso para consultar el historial crediticio y el expediente del cliente antes de evaluar este reporte.');
            }
            if (! $pld && $data['resultado'] === 'favorable' && (int) ($reporte['consulta_id'] ?? 0) !== (int) ($data['reporte_sic_id'] ?? 0)) {
                $this->error('reporte_sic_id', 'El reporte SIC cambió. Actualiza la solicitud y revisa el resultado antes de dictaminar.');
            }
            $dictamen = $solicitud->dictamenes()->create([
                'solicitud_revision_id' => $revision->id, 'actor_id' => $actor->id,
                'tipo' => $data['tipo_dictamen'], 'resultado' => $data['resultado'],
                'contenido' => [...($pld ? [] : ['reporte_sic' => $reporte]), ...Arr::only($data, ['fundamento', 'nivel_riesgo']),
                    'expediente_hash' => app(SolicitudExpedienteService::class)->huella($cliente, $revision->snapshot)],
            ]);
            $solicitud->update(['lock_version' => $solicitud->lock_version + 1]);
            $this->evento($solicitud, $actor, 'dictamen_registrado', ActivityEvent::ApplicationAssessmentRecorded,
                ['dictamen_id' => $dictamen->id, 'revision' => $revision->numero]);

            return $solicitud;
        });
    }

    public function aprobar(Solicitud $solicitud, int $version, string $motivo, User $actor): Solicitud
    {
        Gate::forUser($actor)->authorize('approve', $solicitud);
        $motivo = trim($motivo);
        Validator::make(['motivo' => $motivo], ['motivo' => 'required|string|min:10|max:2000'])->validate();

        return DB::transaction(function () use ($solicitud, $version, $motivo, $actor) {
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Originar, $actor, $solicitud);
            $solicitud = $this->bloquear($solicitud, $actor, 'approve', $version);
            Cliente::query()->lockForUpdate()->findOrFail($solicitud->cliente_id);
            if ($solicitud->producto_version_id) {
                ProductoVersion::query()->lockForUpdate()->findOrFail($solicitud->producto_version_id);
            }
            if ($solicitud->producto_version_id) {
                app(OfertaService::class)->disponible(ProductoVersion::findOrFail($solicitud->producto_version_id));
            }
            $resultado = app(SolicitudRequisitosService::class)->evaluar($solicitud, $actor);
            if (! $resultado['puede_aprobar']) {
                $this->error('aprobacion', collect($resultado['requisitos'])->where('cumplido', false)->pluck('mensaje')->implode(' '));
            }
            if (isset($resultado['evidencia']['sic']['revision_origen'])) {
                $this->actividad->log(ActivityEvent::SicReportReused, 'Reporte SIC reutilizado al aprobar', $solicitud,
                    ['related' => ['type' => 'sic_query', 'id' => $resultado['evidencia']['sic']['consulta_id']]],
                    $actor, teamId: $actor->current_team_id, sucursalId: $solicitud->sucursal_id);
            }
            $limite = $this->fecha->hoy()->addDays($resultado['politica']['condiciones']['vigencia_dias'] - 1)->toDateString();
            if ($oferta = Oferta::actual($solicitud)) {
                app(OfertaService::class)->verificar($oferta, $solicitud);
                $limite = min($limite, $oferta->aprobacion_hasta ?? $limite);
                $oferta->update(['aprobacion_hasta' => $limite]);
            }
            $resolucion = $solicitud->resoluciones()->create([
                'solicitud_revision_id' => $resultado['evidencia']['revision_id'], 'actor_id' => $actor->id,
                'responsable_id' => $solicitud->responsable_id, 'accion' => 'aprobar', 'motivo' => $motivo,
                'evidencia' => $resultado['evidencia'],
                'vigente_hasta' => $limite,
            ]);
            $solicitud->update(['estado' => SolicitudEstado::Aprobada, 'lock_version' => $solicitud->lock_version + 1]);
            $this->evento($solicitud, $actor, 'aprobada', ActivityEvent::ApplicationApproved, ['resolucion_id' => $resolucion->id]);

            return $solicitud;
        });
    }

    private function bloquear(Solicitud $solicitud, User $actor, string $ability, int $version): Solicitud
    {
        $solicitud = Solicitud::query()->lockForUpdate()->findOrFail($solicitud->id);
        Gate::forUser($actor)->authorize($ability, $solicitud);
        $this->sucursal($solicitud->sucursal_id, $actor);
        if ($solicitud->lock_version !== $version) {
            $this->error('solicitud', 'La solicitud cambió. Actualiza la página antes de continuar.');
        }

        return $solicitud;
    }

    private function sucursal(?int $id, User $actor): void
    {
        if (! $id || (int) $actor->current_sucursal_id !== $id || ! $actor->currentSucursal?->activa) {
            $this->error('sucursal', 'Selecciona la sucursal activa responsable del cliente o de la solicitud.');
        }
    }

    private function validarOpcionales(?ProductoVersion $producto, array $ids): void
    {
        if (! $ids) {
            return;
        }
        if (! $producto || count(array_unique($ids)) !== count($ids)) {
            $this->error('comisiones_opcionales', 'Elige una versión y selecciona sus comisiones sin repetirlas.');
        }
        app(\App\Services\Credito\ResolverComisionesCreditoSimple::class)->resolver($producto, $ids);
    }

    private function productoDisponible(?int $id): ?ProductoVersion
    {
        if (! $id) {
            return null;
        }
        $version = ProductoVersion::disponiblesParaOriginacion($this->fecha->hoy())
            ->whereHas('producto', fn ($q) => $q->where('activo', true))
            ->lockForUpdate()->find($id);
        if (! $version) {
            $this->error('producto_version_id', 'Selecciona una versión de producto activa y vigente para originación.');
        }

        return app(OfertaService::class)->disponible($version);
    }

    private function evento(Solicitud $solicitud, User $actor, string $tipo, ActivityEvent $event, array $datos = []): void
    {
        $solicitud->eventos()->create(['actor_id' => $actor->id, 'tipo' => $tipo, 'datos' => $datos]);
        if (! $this->actividad->log($event, $event->label(), $solicitud, ['state' => $solicitud->estado->value], $actor, sucursalId: $solicitud->sucursal_id)) {
            $this->error('solicitud', 'No se pudo registrar la actividad de la solicitud.');
        }
    }

    private function error(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
