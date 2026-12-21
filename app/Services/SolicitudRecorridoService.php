<?php

namespace App\Services;

use App\Enums\DocumentoGeneradoEstado;
use App\Enums\SolicitudEstado;
use App\Models\Cliente;
use App\Models\ClienteConsentimientoSic;
use App\Models\Credito;
use App\Models\Solicitud;
use App\Models\SolicitudPaquete;
use App\Models\SolicitudResolucion;
use App\Models\SolicitudRevision;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Gate;

/**
 * Read-only derivation of the stepper shown from capture to disbursement.
 *
 * Stages come from the persisted SolicitudEstado and domain facts (latest resolution,
 * current package, latest signature, credit). The review stage reuses the result of
 * SolicitudRequisitosService::evaluar(), which reads the policy frozen in the revision;
 * the product policy summary (OriginacionPoliticaService::resumen) is never used to
 * infer the revision's policy. Every destination is filtered by the actor's permissions.
 *
 * Texts stay short on purpose: the stepper already names the stage, and the checklist of
 * each page keeps the detail. No role names are shown because each company names them.
 */
final class SolicitudRecorridoService
{
    public const ETAPAS = [
        'solicitud' => ['Solicitud', 'pi pi-file-edit'],
        'revision' => ['Revisión', 'pi pi-search'],
        'aprobacion' => ['Aprobación', 'pi pi-verified'],
        'formalizacion' => ['Formalización y firma', 'pi pi-pen-to-square'],
        'desembolso' => ['Desembolso', 'pi pi-wallet'],
    ];

    /** In-page anchors accepted by solicitudes.show?enfocar=… */
    public const ENFOQUES = ['estado', 'envio', 'requisitos', 'evaluacion', 'pld', 'resolucion', 'resoluciones', 'revision'];

    /** Requirements that can only be fixed by returning and resubmitting, with their short notice. */
    private const REENVIO = [
        'financiera' => 'Las condiciones financieras cambiaron. Devuelve la solicitud para corregirlas.',
        'politica' => 'La revisión no conserva política de originación. Devuelve y reenvía cuando esté configurada.',
        'politica_vigente' => 'La política cambió. Devuelve y reenvía para aplicar la vigente.',
        'producto' => 'El producto ya no está vigente para originación. Devuelve para elegir otra versión.',
        'cliente' => 'Los datos del cliente cambiaron. Devuelve y reenvía una nueva revisión.',
        'participantes' => 'Cambió la evidencia de participantes. Devuelve para corregir.',
        'persona_fisica' => 'Revisa el tipo de persona. Para empresas, habilita una política PM y vuelve a enviar con representantes.',
        'politica_pm' => 'Se requiere una política de evaluación manual empresarial habilitada en QA.',
        'representacion' => 'Cambió la representación. Devuelve y confirma los instrumentos actuales.',
        'respaldo_aval' => 'Falta un aval. Devuelve para incorporarlo.',
        'respaldo_obligado_solidario' => 'Falta un obligado solidario. Devuelve para incorporarlo.',
        'respaldo_aportante' => 'Falta una garantía. Devuelve para incorporarla.',
        'monto' => 'El monto excede el límite de la política. Devuelve para corregirlo.',
        'fecha' => 'La fecha estimada no es compatible con la versión. Devuelve para corregirla.',
    ];

    /** Installation-wide requirements outside the operator's reach, with their short notice. */
    private const GLOBALES = [
        'empresa' => 'La empresa no puede originar operaciones en este momento.',
        'habilitacion' => 'La aprobación está desactivada en esta instalación.',
    ];

    /** State-changing events used to know where a returned or closed application stopped. */
    private const EVENTOS_ESTADO = ['creada', 'enviada', 'devuelta', 'aprobada', 'formalizada_qa', 'rechazada', 'cancelada', 'desembolso_qa'];

    private const ORDEN = ['solicitud', 'revision', 'aprobacion', 'formalizacion', 'desembolso'];

    public function __construct(
        private readonly FechaEmpresa $fecha,
        private readonly SolicitudRequisitosService $requisitos,
    ) {}

    /** Header for the creation form: nothing persisted yet, no destinations. */
    public function nueva(): array
    {
        return $this->respuesta('solicitud', ['solicitud' => 'en_curso'], ['estado_label' => 'Nueva solicitud'], [], null);
    }

    /**
     * @param  string  $pagina  captura|detalle|paquete|desembolso
     * @param  array|null  $evaluacion  Result of SolicitudRequisitosService::evaluar() when the caller already has it.
     */
    public function construir(Solicitud $solicitud, User $actor, string $pagina, ?array $evaluacion = null): array
    {
        $ctx = new RecorridoContexto($solicitud, $actor, $pagina);

        return match ($solicitud->estado) {
            SolicitudEstado::Borrador => $this->borrador($ctx),
            SolicitudEstado::Devuelta => $this->devuelta($ctx),
            SolicitudEstado::EnRevision => $this->enRevision($ctx, $evaluacion ?? $this->requisitos->evaluar($solicitud, $actor)),
            SolicitudEstado::Aprobada => $this->aprobada($ctx),
            SolicitudEstado::Formalizada => $this->formalizada($ctx),
            SolicitudEstado::Desembolsada => $this->desembolsada($ctx),
            SolicitudEstado::Rechazada, SolicitudEstado::Cancelada => $this->cerrada($ctx),
        };
    }

    private function borrador(RecorridoContexto $ctx): array
    {
        $completa = $this->capturaCompleta($ctx->solicitud);

        return $this->respuesta('solicitud', ['solicitud' => 'en_curso'], [
            'estado_label' => $completa ? 'Captura completa' : 'Faltan datos obligatorios',
            ...$this->accionCaptura($ctx, $completa, false),
        ], $this->destinos($ctx, 'solicitud'), null);
    }

    private function devuelta(RecorridoContexto $ctx): array
    {
        [$previo, $evento] = $this->estadoPrevio($ctx->solicitud);
        $origen = match ($previo) {
            'aprobada' => 'aprobacion',
            'formalizada_qa' => 'formalizacion',
            default => 'revision',
        };
        $fecha = $evento ? ' el '.$this->dia($evento->created_at) : '';
        $efecto = [
            'revision' => '',
            'aprobacion' => ' La aprobación quedó sin efecto.',
            'formalizacion' => ' La aprobación y la firma quedaron sin efecto.',
        ][$origen];
        $etapas = $this->destinos($ctx, 'solicitud');
        $etapas['detalles'][$origen] = 'Devuelta desde aquí';

        return $this->respuesta('solicitud', ['solicitud' => 'devuelta'], [
            'estado_label' => 'Devuelta para corrección',
            'aviso' => ['tipo' => 'devolucion', 'texto' => 'Devuelta desde '.self::ETAPAS[$origen][0].$fecha.'.'.$efecto,
                'accion' => $this->ancla($ctx, 'resoluciones', 'Consultar motivo')],
            ...$this->accionCaptura($ctx, $this->capturaCompleta($ctx->solicitud), true),
        ], $etapas, null);
    }

    private function enRevision(RecorridoContexto $ctx, array $evaluacion): array
    {
        $items = collect($evaluacion['requisitos'])->keyBy('clave');
        $falla = fn (string $clave) => $items->has($clave) && ! $items[$clave]['cumplido'];
        $revision = $ctx->solicitud->revisiones()->latest('numero')->first(['id', 'numero', 'solicitud_id']);
        $reenvio = collect(array_keys(self::REENVIO))->first($falla);
        $global = collect(array_keys(self::GLOBALES))->first($falla);
        $pistas = $this->pistas($ctx, $revision, $evaluacion, $items);
        $pendientes = collect($pistas)->whereIn('estado', ['pendiente', 'bloqueado']);
        $revisionData = ['pistas' => collect($pistas)->map(fn ($p) => collect($p)->except('adverso')->all())->all()];
        $destinos = $this->destinos($ctx, 'revision');
        $avisoGlobal = $global ? ['tipo' => 'bloqueo', 'texto' => self::GLOBALES[$global]] : null;
        $aprobacion = $global ? 'bloqueada' : 'pendiente';
        $devolver = fn (string $etiqueta) => $this->puede($ctx, 'review') ? ['accion_principal' => $this->ancla($ctx, 'resolucion', $etiqueta)] : [];

        if ($reenvio) {
            return $this->respuesta('revision', ['solicitud' => 'completada', 'revision' => 'bloqueada', 'aprobacion' => $aprobacion], [
                'estado_label' => 'Requiere devolución',
                'aviso' => ['tipo' => 'bloqueo', 'texto' => self::REENVIO[$reenvio], 'accion' => $items[$reenvio]['accion'] ?? null],
                ...$devolver('Devolver para corrección'),
            ], $destinos, $revisionData);
        }

        $adversa = collect($pistas)->first(fn ($p) => $p['adverso'] ?? false);
        if ($adversa) {
            return $this->respuesta('revision', ['solicitud' => 'completada', 'revision' => 'bloqueada', 'aprobacion' => $aprobacion], [
                'estado_label' => 'Dictamen adverso',
                'aviso' => ['tipo' => 'bloqueo', 'texto' => ($adversa['clave'] === 'pld' ? 'PLD bloqueó la solicitud.' : 'La evaluación fue desfavorable.')
                    .' Corresponde devolver o rechazar.'],
                ...$devolver('Devolver o rechazar'),
            ], $destinos, $revisionData);
        }

        if ($pendientes->isNotEmpty()) {
            $resoluble = $pendientes->first(fn ($p) => $p['tipo_accion'] === 'resolver');

            return $this->respuesta('revision', ['solicitud' => 'completada', 'revision' => 'en_curso', 'aprobacion' => $aprobacion], [
                'estado_label' => $pendientes->count() === 1 ? 'Falta 1 tarea para aprobar' : 'Faltan '.$pendientes->count().' tareas para aprobar',
                'aviso' => $avisoGlobal,
                ...($resoluble ? ['accion_principal' => $resoluble['accion']] : []),
            ], $destinos, $revisionData);
        }

        return $this->respuesta('aprobacion', ['solicitud' => 'completada', 'revision' => 'completada', 'aprobacion' => $global ? 'bloqueada' : 'en_curso'], [
            'estado_label' => 'Lista para aprobar',
            'aviso' => $avisoGlobal,
            ...(! $global && $this->puede($ctx, 'approve') && ($evaluacion['puede_aprobar'] ?? false)
                ? ['accion_principal' => $this->ancla($ctx, 'requisitos', 'Ir a la aprobación')] : []),
        ], $this->destinos($ctx, 'aprobacion'), $revisionData);
    }

    private function aprobada(RecorridoContexto $ctx): array
    {
        $resolucion = $this->ultimaResolucion($ctx->solicitud);
        $estados = ['solicitud' => 'completada', 'revision' => 'completada', 'aprobacion' => 'completada'];
        $destinos = $this->destinos($ctx, 'formalizacion', $resolucion);
        if ($this->vencida($resolucion)) {
            return $this->vencimiento($ctx, [...$estados, 'aprobacion' => 'vencida', 'formalizacion' => 'bloqueada'], 'formalizacion', $resolucion, $destinos, '');
        }

        $paquete = $resolucion
            ? SolicitudPaquete::where('solicitud_resolucion_id', $resolucion->id)->with('documento:id,documentable_id,documentable_type,estado')->first(['id', 'solicitud_resolucion_id'])
            : null;
        $documento = $paquete?->documento?->estado;
        $firma = $paquete ? $paquete->firmas()->latest('id')->value('estado') : null;
        $accion = function (?string $ability, string $etiqueta) use ($ctx) {
            $permitido = $ability === null || $this->puede($ctx, $ability);

            return $permitido && $ctx->pagina !== 'paquete' && Gate::forUser($ctx->actor)->allows('viewPackage', $ctx->solicitud)
                ? ['accion_principal' => $this->ruta('solicitudes.paquete.show', ['solicitud' => $ctx->solicitud->id], $etiqueta)] : [];
        };

        [$label, $estadoF, $extra] = match (true) {
            $paquete === null => ['Contrato por preparar', 'en_curso', $accion('preparePackage', 'Ir a preparar contrato')],
            in_array($documento, [DocumentoGeneradoEstado::Pendiente, DocumentoGeneradoEstado::Procesando], true) => ['Generando contrato', 'en_curso', $accion(null, 'Ver avance del contrato')],
            $documento === DocumentoGeneradoEstado::Fallido => ['Contrato con error', 'bloqueada', $accion('preparePackage', 'Ir a reintentar contrato')],
            $firma === 'recibida' => ['Firma por revisar', 'en_curso', $accion('reviewSignature', 'Ir a revisar firma')],
            $firma === 'rechazada' => ['Firma rechazada', 'en_curso', $accion('receiveSignature', 'Ir a recibir firma')],
            default => ['Firma pendiente', 'en_curso', $accion('receiveSignature', 'Ir a recibir firma')],
        };
        $aviso = $documento === DocumentoGeneradoEstado::Fallido
            ? ['tipo' => 'bloqueo', 'texto' => 'El PDF del contrato no se generó. Reintenta antes de recibir la firma.'] : null;

        return $this->respuesta('formalizacion', [...$estados, 'formalizacion' => $estadoF], [
            'estado_label' => $label, 'aviso' => $aviso, ...$extra,
        ], $destinos, null);
    }

    private function formalizada(RecorridoContexto $ctx): array
    {
        $resolucion = $this->ultimaResolucion($ctx->solicitud);
        $estados = ['solicitud' => 'completada', 'revision' => 'completada', 'aprobacion' => 'completada', 'formalizacion' => 'completada'];
        $destinos = $this->destinos($ctx, 'desembolso', $resolucion);
        $destinos['detalles']['formalizacion'] = 'Firma aceptada';
        if ($this->vencida($resolucion)) {
            return $this->vencimiento($ctx, [...$estados, 'aprobacion' => 'vencida', 'desembolso' => 'bloqueada'], 'desembolso', $resolucion, $destinos,
                ' Devolver deja sin efecto la firma aceptada.');
        }

        return $this->respuesta('desembolso', [...$estados, 'desembolso' => 'en_curso'], [
            'estado_label' => 'Desembolso pendiente',
            ...($this->puede($ctx, 'disburse') && $ctx->pagina !== 'desembolso'
                ? ['accion_principal' => $this->ruta('solicitudes.desembolso.create', ['solicitud' => $ctx->solicitud->id], 'Registrar desembolso QA')] : []),
        ], $destinos, null);
    }

    private function desembolsada(RecorridoContexto $ctx): array
    {
        $creditoId = Gate::forUser($ctx->actor)->allows('viewAny', Credito::class) ? $ctx->solicitud->credito()->value('id') : null;
        $destinos = $this->destinos($ctx, 'desembolso', null, $creditoId);
        $destinos['detalles']['formalizacion'] = 'Firma aceptada';

        return $this->respuesta('desembolso', array_fill_keys(self::ORDEN, 'completada'), [
            'estado_label' => 'Desembolso registrado',
            ...($creditoId ? ['accion_principal' => $this->ruta('creditos.show', ['credito' => $creditoId], 'Abrir crédito CR-'.$creditoId)] : []),
        ], $destinos, null);
    }

    private function cerrada(RecorridoContexto $ctx): array
    {
        $rechazada = $ctx->solicitud->estado === SolicitudEstado::Rechazada;
        [$previo, $evento] = $this->estadoPrevio($ctx->solicitud);
        $etapa = $rechazada ? 'revision' : match ($previo) {
            'enviada' => 'revision',
            'aprobada' => 'formalizacion',
            'formalizada_qa' => 'desembolso',
            default => 'solicitud',
        };
        $estados = [];
        foreach (self::ORDEN as $clave) {
            if ($clave === $etapa) {
                $estados[$clave] = 'cerrada';
                break;
            }
            $estados[$clave] = 'completada';
        }
        $fecha = $evento ? ' el '.$this->dia($evento->created_at) : '';

        return $this->respuesta($etapa, $estados, [
            'estado_label' => $rechazada ? 'Rechazada' : 'Cancelada',
            'aviso' => ['tipo' => 'cierre', 'texto' => ($rechazada ? 'Rechazada en ' : 'Cancelada en ').self::ETAPAS[$etapa][0].$fecha.'. Solo admite consulta.',
                'accion' => $this->ancla($ctx, 'resoluciones', 'Consultar motivo')],
        ], $this->destinos($ctx, $etapa), null);
    }

    private function vencimiento(RecorridoContexto $ctx, array $estados, string $actual, ?SolicitudResolucion $resolucion, array $destinos, string $consecuencia): array
    {
        $hasta = $resolucion?->vigente_hasta ? ' el '.$resolucion->vigente_hasta->format('d/m/Y') : '';
        $destinos['detalles']['aprobacion'] = 'Venció'.$hasta;
        if ($actual === 'desembolso') {
            // The disbursement page would only report the expired approval.
            $destinos['destinos']['desembolso'] = null;
        }

        return $this->respuesta($actual, $estados, [
            'estado_label' => 'Aprobación vencida',
            'aviso' => ['tipo' => 'vencida', 'texto' => 'La aprobación venció'.$hasta.'. Devuelve y reenvía para continuar.'.$consecuencia],
            ...($this->puede($ctx, 'review') ? ['accion_principal' => $this->ancla($ctx, 'resolucion', 'Devolver para nueva revisión')] : []),
        ], $destinos, null);
    }

    /** Parallel review tracks: documents, SIC, evaluation and AML (PLD). */
    private function pistas(RecorridoContexto $ctx, ?SolicitudRevision $revision, array $evaluacion, $items): array
    {
        $politica = $evaluacion['politica'] ?? null;
        $pista = fn (string $clave, string $titulo, string $estado, string $detalle, ?array $accion = null, ?string $tipo = null) => [
            'clave' => $clave, 'titulo' => $titulo, 'estado' => $estado, 'detalle' => $detalle, 'accion' => $accion, 'tipo_accion' => $accion ? $tipo : null];
        if ($politica === null || $revision === null) {
            return collect(['documentos' => 'Documentos', 'sic' => 'SIC', 'evaluacion' => 'Evaluación', 'pld' => 'PLD'])
                ->map(fn ($titulo, $clave) => $pista($clave, $titulo, 'bloqueado', 'Sin política conservada'))->values()->all();
        }

        $documentos = $items->filter(fn ($item, $clave) => str_starts_with($clave, 'documento_') || str_starts_with($clave, 'expediente_'));
        $faltantes = $documentos->where('cumplido', false);
        $primero = $faltantes->first(fn ($item) => isset($item['accion']));
        $gestiona = $primero && ($primero['accion']['tipo'] ?? 'ver') !== 'ver';
        $pistas = [$pista('documentos', 'Documentos',
            $documentos->isEmpty() ? 'no_aplica' : ($faltantes->isEmpty() ? 'cumplido' : 'pendiente'),
            $documentos->isEmpty() ? 'No se exigen' : ($faltantes->isEmpty() ? 'Validados' : $faltantes->count().' de '.$documentos->count().' pendientes'),
            $primero['accion'] ?? null, $gestiona ? 'resolver' : 'consultar')];

        $pistas[] = $this->pistaSic($ctx, $revision, $politica['condiciones'] ?? [], $items['sic']['cumplido'] ?? false, $evaluacion['evidencia']['sic'] ?? null, $pista);

        // Latest opinion per type of this revision (ordered so the newest wins in pluck).
        $resultados = $ctx->solicitud->dictamenes()->where('solicitud_revision_id', $revision->id)
            ->orderBy('id')->get(['tipo', 'resultado'])->pluck('resultado', 'tipo');
        $revisa = $this->puede($ctx, 'review');
        foreach (['evaluacion' => ['Evaluación', 'evaluate', 'viewEvaluation', 'evaluación', 'desfavorable', 'Desfavorable'],
            'pld' => ['PLD', 'compliance', 'viewCompliance', 'PLD', 'bloqueada', 'Bloqueada']] as $clave => [$titulo, $ability, $consulta, $nombre, $adverso, $textoAdverso]) {
            $resultado = $resultados[$clave] ?? null;
            $cumplido = ($items[$clave]['cumplido'] ?? false) && ($items[$clave.'_vigente']['cumplido'] ?? false);
            $consultar = Gate::forUser($ctx->actor)->allows($consulta, $ctx->solicitud) ? $this->ancla($ctx, $clave, 'Consultar '.$nombre) : null;
            if ($resultado === $adverso) {
                // An adverse opinion is not a missing one: the request must be returned or rejected.
                $pistas[] = [...$revisa
                    ? $pista($clave, $titulo, 'bloqueado', $textoAdverso, $this->ancla($ctx, 'resolucion', 'Devolver o rechazar'), 'resolver')
                    : $pista($clave, $titulo, 'bloqueado', $textoAdverso, $consultar, 'consultar'), 'adverso' => true];

                continue;
            }
            $detalle = $cumplido ? 'Dictamen vigente' : match (true) {
                $resultado === null => 'Falta dictamen',
                $resultado === 'pendiente' => 'En análisis',
                default => 'Renovar dictamen',
            };
            $pistas[] = $cumplido ? $pista($clave, $titulo, 'cumplido', $detalle)
                : ($this->puede($ctx, $ability)
                    ? $pista($clave, $titulo, 'pendiente', $detalle, $this->ancla($ctx, $clave, 'Registrar '.$nombre), 'resolver')
                    : $pista($clave, $titulo, 'pendiente', $detalle, $consultar, 'consultar'));
        }

        return $pistas;
    }

    private function pistaSic(RecorridoContexto $ctx, SolicitudRevision $revision, array $reglas, bool $cumplido, ?array $evidenciaSic, \Closure $pista): array
    {
        $pm = $ctx->solicitud->cliente?->esMoral();
        if ($pm ? ($reglas['pm_via'] ?? null) !== 'sic' : ($reglas['sic'] ?? null) === 'manual_permitido') {
            return $pista('sic', 'SIC', 'no_aplica', 'No requerido');
        }
        $cliente = Cliente::find($ctx->solicitud->cliente_id, ['id', 'sucursal_id']);

        $gate = Gate::forUser($ctx->actor);
        if ($cumplido) {
            $consultaId = $evidenciaSic['consulta_id'] ?? null;
            $accion = $consultaId && $cliente && $gate->allows('read historial-crediticio') && $gate->allows('view', $cliente)
                ? $this->ruta('consultas-sic.show', ['consulta' => $consultaId, 'solicitud' => $ctx->solicitud->id], 'Ver resultado SIC')
                : null;

            $texto = 'Consulta válida';
            if ($accion) {
                $q = \App\Models\SicQuery::with('api', 'solicitudRevision')->find($consultaId);
                if ($q) {
                    $texto .= ' · '.$q->api->nombre.' · '.$q->fecha_consulta->toDateString().' · Revisión '.$q->solicitudRevision->numero;
                    if ($q->id && \App\Models\SicQuery::where('id', '>', $q->id)->where('cliente_id', $cliente->id)->where('sic_api_id', $q->sic_api_id)->whereHas('solicitudRevision', fn ($r) => $r->where('solicitud_id', $ctx->solicitud->id))->whereIn('estado_operacion', ['error', 'incierta', 'conciliada_sin_resultado'])->exists()) {
                        $texto .= ' · El último intento falló o quedó incierto. Se conserva el reporte anterior.';
                    }
                }
            }

            return $pista('sic', 'SIC', 'cumplido', $texto, $accion, 'consultar');
        }
        if (! $pm && (empty($reglas['sic_apis']) || ! isset($reglas['sic_sin_score']))) {
            return $pista('sic', 'SIC', 'bloqueado', 'Política sin servicios SIC');
        }
        // Same checks as CirculoCreditoController::create, so the link never ends in a 403.
        if ($cliente && $gate->allows('create circulo-credito') && $gate->allows('viewAny', Cliente::class) && $gate->allows('update', $cliente)
            && $ctx->actor->operaEnSucursal($cliente->sucursal_id)) {
            $hoy = $this->fecha->hoy()->toDateString();
            $consentimiento = ClienteConsentimientoSic::where('cliente_id', $cliente->id)->when($pm, fn ($q) => $q->whereNotNull('firmantes_pm'))->whereNull('revocado_en')
                ->whereNotNull('otorgado_en')->where('otorgado_en', '<=', now())
                ->where(fn ($q) => $q->whereNull('vence_en')->orWhereDate('vence_en', '>=', $hoy))->exists();

            return $consentimiento
                ? $pista('sic', 'SIC', 'pendiente', 'Falta consulta',
                    $this->ruta('circulo-credito.create', ['cliente' => $cliente->id, 'solicitud_revision_id' => $revision->id], 'Consultar SIC'), 'resolver')
                : $pista('sic', 'SIC', 'pendiente', 'Falta consentimiento',
                    $this->ruta('clientes.expediente.show', ['cliente' => $cliente->id, 'pestana' => 'consentimientos', 'solicitud' => $ctx->solicitud->id], 'Registrar consentimiento SIC'), 'resolver');
        }

        return $pista('sic', 'SIC', 'pendiente', 'Falta consulta', $gate->allows('read historial-crediticio')
            ? $this->ruta('clientes.historial-crediticio.show', ['cliente' => $ctx->solicitud->cliente_id, 'solicitud' => $ctx->solicitud->id], 'Ver historial SIC') : null, 'consultar');
    }

    /**
     * Destinations of every stage that is completed, current or closed. Pending stages are not interactive,
     * and the current page never links to itself.
     */
    private function destinos(RecorridoContexto $ctx, string $actual, ?SolicitudResolucion $resolucion = null, ?int $creditoId = null): array
    {
        $s = $ctx->solicitud;
        $gate = Gate::forUser($ctx->actor);
        $indice = array_search($actual, self::ORDEN, true);
        $alcanzada = fn (string $clave) => array_search($clave, self::ORDEN, true) <= $indice;
        $estado = $s->estado;
        $posterior = in_array($estado, [SolicitudEstado::Aprobada, SolicitudEstado::Formalizada, SolicitudEstado::Desembolsada], true);
        $destinos = [];
        $destinos['solicitud'] = $ctx->pagina === 'captura' ? null
            : $this->ancla($ctx, 'estado', 'Ver estado de la solicitud');
        $destinos['revision'] = ! $alcanzada('revision') ? null : match (true) {
            $estado === SolicitudEstado::EnRevision => $this->ancla($ctx, 'requisitos', 'Ver requisitos de la revisión'),
            $estado === SolicitudEstado::Rechazada => $this->ancla($ctx, 'resoluciones', 'Consultar resolución'),
            default => $this->ancla($ctx, 'revision', 'Ver revisión conservada'),
        };
        $destinos['aprobacion'] = ! $alcanzada('aprobacion') ? null
            : ($estado === SolicitudEstado::EnRevision ? $this->ancla($ctx, 'requisitos', 'Ver requisitos de aprobación')
                : $this->ancla($ctx, 'resoluciones', 'Consultar aprobación'));
        $destinos['formalizacion'] = $alcanzada('formalizacion') && ($posterior || $estado === SolicitudEstado::Cancelada)
            && $ctx->pagina !== 'paquete' && $gate->allows('viewPackage', $s)
            ? $this->ruta('solicitudes.paquete.show', ['solicitud' => $s->id], 'Abrir formalización y firma') : null;
        $destinos['desembolso'] = null;
        if ($creditoId) {
            $destinos['desembolso'] = $this->ruta('creditos.show', ['credito' => $creditoId], 'Abrir crédito CR-'.$creditoId);
        } elseif ($estado === SolicitudEstado::Formalizada && $ctx->pagina !== 'desembolso'
            && $gate->allows('viewAny', Credito::class) && $gate->allows('viewPackage', $s)) {
            $destinos['desembolso'] = $this->ruta('solicitudes.desembolso.create', ['solicitud' => $s->id], 'Abrir desembolso');
        }

        $detalles = [];
        if ($posterior && $resolucion?->vigente_hasta) {
            $detalles['aprobacion'] = 'Vigente al '.$resolucion->vigente_hasta->format('d/m/Y');
        }

        return ['destinos' => $destinos, 'detalles' => $detalles];
    }

    private function respuesta(string $actual, array $estados, array $resumen, array $etapas, ?array $revision): array
    {
        $etapasSalida = [];
        foreach (self::ETAPAS as $clave => [$titulo, $icono]) {
            $estado = $estados[$clave] ?? 'pendiente';
            $esActual = $clave === $actual;
            $interactiva = $esActual || $estado !== 'pendiente';
            $etapasSalida[] = [
                'clave' => $clave, 'titulo' => $titulo, 'icono' => $icono, 'estado' => $estado, 'actual' => $esActual,
                'detalle' => $etapas['detalles'][$clave] ?? null,
                'destino' => $interactiva ? ($etapas['destinos'][$clave] ?? null) : null,
            ];
        }

        return [
            'etapas' => $etapasSalida,
            'actual' => [
                'etapa' => $actual,
                'estado_label' => $resumen['estado_label'],
                'aviso' => $resumen['aviso'] ?? null,
                'accion_principal' => $resumen['accion_principal'] ?? null,
            ],
            'revision' => $revision,
        ];
    }

    private function accionCaptura(RecorridoContexto $ctx, bool $completa, bool $devuelta): array
    {
        if (! $this->puede($ctx, 'update') || $ctx->pagina === 'captura') {
            return [];
        }
        if ($devuelta || ! $completa) {
            return ['accion_principal' => $this->ruta('solicitudes.edit', ['solicitud' => $ctx->solicitud->id], $devuelta ? 'Ir a corregir la captura' : 'Completar captura')];
        }

        return ['accion_principal' => $this->ancla($ctx, 'envio', 'Ir al envío a revisión')];
    }

    private function capturaCompleta(Solicitud $solicitud): bool
    {
        return collect(SolicitudService::REQUERIDOS_ENVIO)->every(fn ($campo) => ! blank($solicitud->{$campo}));
    }

    /** Ability check equivalent to the `can` flags of SolicitudController::show. */
    private function puede(RecorridoContexto $ctx, string $ability): bool
    {
        return $ctx->actor->operaEnSucursal($ctx->solicitud->sucursal_id) && Gate::forUser($ctx->actor)->allows($ability, $ctx->solicitud);
    }

    /** In-page anchor on the detail page; elsewhere, a link to the detail focused on that section. */
    private function ancla(RecorridoContexto $ctx, string $enfoque, string $etiqueta): array
    {
        return $ctx->pagina === 'detalle'
            ? ['ancla' => $enfoque, 'etiqueta' => $etiqueta]
            : $this->ruta('solicitudes.show', ['solicitud' => $ctx->solicitud->id, 'enfocar' => $enfoque], $etiqueta);
    }

    private function ruta(string $ruta, array $parametros, string $etiqueta): array
    {
        return compact('ruta', 'parametros', 'etiqueta');
    }

    private function ultimaResolucion(Solicitud $solicitud): ?SolicitudResolucion
    {
        return $solicitud->resoluciones()->latest('id')->first(['id', 'accion', 'vigente_hasta']);
    }

    private function vencida(?SolicitudResolucion $resolucion): bool
    {
        return $resolucion?->accion === 'aprobar' && $resolucion->vigente_hasta !== null
            && $resolucion->vigente_hasta->toDateString() < $this->fecha->hoy()->toDateString();
    }

    /** @return array{0: ?string, 1: ?object} Previous state-changing event type and the latest one. */
    private function estadoPrevio(Solicitud $solicitud): array
    {
        $eventos = $solicitud->eventos()->whereIn('tipo', self::EVENTOS_ESTADO)->latest('id')->limit(2)->get(['id', 'tipo', 'created_at']);

        return [$eventos->get(1)?->tipo, $eventos->first()];
    }

    private function dia(CarbonInterface $momento): string
    {
        return $momento->copy()->timezone($this->fecha->zonaHoraria())->format('d/m/Y');
    }
}
