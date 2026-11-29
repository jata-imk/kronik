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

    /** Requirements that can only be fixed by returning and resubmitting a new revision. */
    private const REENVIO = ['politica', 'politica_vigente', 'producto', 'cliente', 'persona_fisica', 'monto', 'fecha'];

    /** Installation-wide requirements outside the operator's reach. */
    private const GLOBALES = ['empresa', 'habilitacion'];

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
        return $this->respuesta('solicitud', ['solicitud' => 'en_curso'], [
            'estado_label' => 'Nueva solicitud',
            'mensaje' => 'Después de guardar, envía la solicitud a revisión desde su detalle.',
        ], [], null);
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
            'estado_label' => 'Borrador',
            'mensaje' => $ctx->pagina === 'captura'
                ? 'Después de guardar, envía la solicitud a revisión desde su detalle.'
                : ($completa
                    ? 'La captura obligatoria está completa. Envíala a revisión para que comiencen Evaluación y PLD.'
                    : 'Completa los datos obligatorios y envía a revisión. Guardar el borrador no inicia Evaluación ni PLD.'),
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
        $desde = [
            'revision' => 'Revisión',
            'aprobacion' => 'Aprobación; la aprobación anterior quedó sin efecto',
            'formalizacion' => 'Formalización y firma; la aprobación y la firma anteriores quedaron sin efecto',
        ][$origen];
        $fecha = $evento ? ' el '.$this->dia($evento->created_at) : '';
        $etapas = $this->destinos($ctx, 'solicitud');
        $etapas['detalles'][$origen] = 'Se devolvió desde esta etapa'.$fecha.'.';

        return $this->respuesta('solicitud', ['solicitud' => 'devuelta'], [
            'estado_label' => 'Devuelta para corrección',
            'mensaje' => 'Corrige lo indicado en el motivo y vuelve a enviar a revisión. Se creará una nueva revisión con dictámenes nuevos.',
            'aviso' => ['tipo' => 'devolucion', 'texto' => 'Devuelta desde '.$desde.$fecha.'.',
                'accion' => $this->ancla($ctx, 'resoluciones', 'Consultar motivo')],
            ...$this->accionCaptura($ctx, $this->capturaCompleta($ctx->solicitud), true),
        ], $etapas, null);
    }

    private function enRevision(RecorridoContexto $ctx, array $evaluacion): array
    {
        $items = collect($evaluacion['requisitos'])->keyBy('clave');
        $falla = fn (string $clave) => $items->has($clave) && ! $items[$clave]['cumplido'];
        $revision = $ctx->solicitud->revisiones()->latest('numero')->first(['id', 'numero', 'solicitud_id']);
        $reenvio = collect(self::REENVIO)->first($falla);
        $global = collect(self::GLOBALES)->first($falla);
        $pistas = $this->pistas($ctx, $revision, $evaluacion, $items);
        $pendientes = collect($pistas)->whereIn('estado', ['pendiente', 'bloqueado']);
        $revisionData = ['numero' => $revision?->numero, 'pistas' => collect($pistas)->map(fn ($p) => collect($p)->except('adverso')->all())->all()];
        $destinos = $this->destinos($ctx, 'revision');
        $avisoGlobal = $global ? ['tipo' => 'bloqueo', 'texto' => $items[$global]['mensaje']] : null;

        if ($reenvio) {
            $item = $items[$reenvio];

            return $this->respuesta('revision', ['solicitud' => 'completada', 'revision' => 'bloqueada', 'aprobacion' => $global ? 'bloqueada' : 'pendiente'], [
                'estado_label' => 'En revisión · requiere devolución',
                'mensaje' => 'La revisión '.$revision?->numero.' no puede aprobarse con la evidencia conservada. Debe devolverse para corregir y reenviar.',
                'aviso' => ['tipo' => 'bloqueo', 'texto' => $item['mensaje'], 'accion' => $item['accion'] ?? null],
                ...($this->puede($ctx, 'review')
                    ? ['accion_principal' => $this->ancla($ctx, 'resolucion', 'Devolver para corrección')]
                    : ['quien_resuelve' => 'Revisor de solicitudes']),
            ], $destinos, $revisionData);
        }

        $adversa = collect($pistas)->first(fn ($p) => $p['adverso'] ?? false);
        if ($adversa) {
            return $this->respuesta('revision', ['solicitud' => 'completada', 'revision' => 'bloqueada', 'aprobacion' => $global ? 'bloqueada' : 'pendiente'], [
                'estado_label' => 'En revisión · dictamen adverso',
                'mensaje' => 'La revisión '.$revision?->numero.' no puede aprobarse con el dictamen registrado.',
                'aviso' => ['tipo' => 'bloqueo', 'texto' => $adversa['detalle']],
                ...($this->puede($ctx, 'review')
                    ? ['accion_principal' => $this->ancla($ctx, 'resolucion', 'Devolver o rechazar')]
                    : ['quien_resuelve' => 'Revisor de solicitudes']),
            ], $destinos, $revisionData);
        }

        if ($pendientes->isNotEmpty()) {
            $resoluble = $pendientes->first(fn ($p) => $p['tipo_accion'] === 'resolver');
            $quien = $pendientes->pluck('quien_resuelve')->filter()->unique()->implode(', ');

            return $this->respuesta('revision', ['solicitud' => 'completada', 'revision' => 'en_curso', 'aprobacion' => $global ? 'bloqueada' : 'pendiente'], [
                'estado_label' => 'En revisión',
                'mensaje' => 'Revisión '.$revision?->numero.': '.$pendientes->count().' de '.collect($pistas)->where('estado', '!=', 'no_aplica')->count()
                    .' frentes pendientes. Documentos, SIC, Evaluación y PLD pueden avanzar en paralelo.',
                'aviso' => $avisoGlobal,
                ...($resoluble ? ['accion_principal' => $resoluble['accion']] : ['quien_resuelve' => $quien ?: null]),
            ], $destinos, $revisionData);
        }

        $puedeAprobar = $this->puede($ctx, 'approve');
        $separacion = $falla('separacion');
        // Dual separation is already explained in the checklist row; the header only says who resolves it.
        $aviso = $avisoGlobal;

        return $this->respuesta('aprobacion', ['solicitud' => 'completada', 'revision' => 'completada', 'aprobacion' => $global ? 'bloqueada' : 'en_curso'], [
            'estado_label' => 'Lista para aprobación',
            'mensaje' => 'Documentos, SIC y dictámenes de la revisión '.$revision?->numero.' están completos. Falta la resolución de aprobación.',
            'aviso' => $aviso,
            ...($global ? ['quien_resuelve' => $global === 'habilitacion' ? 'Administrador técnico' : 'Administrador de la empresa']
                : ($puedeAprobar && ($evaluacion['puede_aprobar'] ?? false)
                    ? ['accion_principal' => $this->ancla($ctx, 'requisitos', 'Ir a la aprobación')]
                    : ['quien_resuelve' => $separacion && $puedeAprobar ? 'Otra persona con permiso de aprobación' : 'Aprobador con permiso de aprobación'])),
        ], $this->destinos($ctx, 'aprobacion'), $revisionData);
    }

    private function aprobada(RecorridoContexto $ctx): array
    {
        $resolucion = $this->ultimaResolucion($ctx->solicitud);
        $estados = ['solicitud' => 'completada', 'revision' => 'completada', 'aprobacion' => 'completada'];
        $destinos = $this->destinos($ctx, 'formalizacion', $resolucion);
        if ($this->vencida($resolucion)) {
            return $this->vencimiento($ctx, [...$estados, 'aprobacion' => 'vencida', 'formalizacion' => 'bloqueada'], 'formalizacion', $resolucion, $destinos,
                'Prepara el contrato después de una nueva aprobación vigente.');
        }

        $paquete = $resolucion
            ? SolicitudPaquete::where('solicitud_resolucion_id', $resolucion->id)->with('documento:id,documentable_id,documentable_type,estado')->first(['id', 'solicitud_resolucion_id'])
            : null;
        $documento = $paquete?->documento?->estado;
        $firma = $paquete ? $paquete->firmas()->latest('id')->value('estado') : null;
        $enPaquete = $ctx->pagina === 'paquete';
        $paqueteRuta = fn (string $etiqueta) => ! $enPaquete && Gate::forUser($ctx->actor)->allows('viewPackage', $ctx->solicitud)
            ? $this->ruta('solicitudes.paquete.show', ['solicitud' => $ctx->solicitud->id], $etiqueta) : null;
        $accion = function (?string $ability, string $etiqueta, string $quien) use ($ctx, $paqueteRuta) {
            if ($ability !== null && ! $this->puede($ctx, $ability)) {
                return ['quien_resuelve' => $quien];
            }

            return ['accion_principal' => $paqueteRuta($etiqueta)];
        };

        [$label, $mensaje, $estadoF, $extra] = match (true) {
            $paquete === null => ['Aprobada · sin formalizar',
                $enPaquete ? 'Prepara el contrato QA con una plantilla activa. Se conserva un contrato por aprobación.' : 'Prepara el contrato y la tabla de pagos de esta aprobación.',
                'en_curso', $accion('preparePackage', 'Ir a preparar contrato', 'Responsable de contratos')],
            in_array($documento, [DocumentoGeneradoEstado::Pendiente, DocumentoGeneradoEstado::Procesando], true) => ['Aprobada · generando contrato',
                'El PDF del contrato se está generando. Revísalo cuando esté disponible.', 'en_curso', $accion(null, 'Ver avance del contrato', '')],
            $documento === DocumentoGeneradoEstado::Fallido => ['Aprobada · contrato con error',
                'La generación del PDF falló. Reintenta desde la página del contrato.', 'bloqueada', $accion('preparePackage', 'Ir a reintentar contrato', 'Responsable de contratos')],
            $firma === 'recibida' => ['Aprobada · firma por revisar',
                'La copia firmada se recibió y espera revisión contra el original.', 'en_curso', $accion('reviewSignature', 'Ir a revisar firma', 'Revisor de firmas')],
            default => ['Aprobada · firma pendiente',
                ($firma === 'rechazada' ? 'La copia anterior fue rechazada. ' : '').'Recibe la copia firmada completa del contrato.', 'en_curso',
                $accion('receiveSignature', 'Ir a recibir firma', 'Responsable de recibir firmas')],
        };
        if (($extra['accion_principal'] ?? true) === null) {
            unset($extra['accion_principal']);
        }
        $aviso = $documento === DocumentoGeneradoEstado::Fallido ? ['tipo' => 'bloqueo', 'texto' => 'El contrato de esta aprobación no se generó. Reintenta la generación antes de recibir la firma.'] : null;

        return $this->respuesta('formalizacion', [...$estados, 'formalizacion' => $estadoF], [
            'estado_label' => $label, 'mensaje' => $mensaje, 'aviso' => $aviso, ...$extra,
        ], $destinos, null);
    }

    private function formalizada(RecorridoContexto $ctx): array
    {
        $resolucion = $this->ultimaResolucion($ctx->solicitud);
        $estados = ['solicitud' => 'completada', 'revision' => 'completada', 'aprobacion' => 'completada', 'formalizacion' => 'completada'];
        $destinos = $this->destinos($ctx, 'desembolso', $resolucion);
        $destinos['detalles']['formalizacion'] = 'Firma aceptada.';
        if ($this->vencida($resolucion)) {
            return $this->vencimiento($ctx, [...$estados, 'aprobacion' => 'vencida', 'desembolso' => 'bloqueada'], 'desembolso', $resolucion, $destinos,
                'Devolver deja sin efecto la firma aceptada; después se requiere nueva aprobación y firma.');
        }
        $enDesembolso = $ctx->pagina === 'desembolso';
        $extra = $this->puede($ctx, 'disburse')
            ? ($enDesembolso ? [] : ['accion_principal' => $this->ruta('solicitudes.desembolso.create', ['solicitud' => $ctx->solicitud->id], 'Registrar desembolso QA')])
            : ['quien_resuelve' => 'Responsable de desembolsos'];

        return $this->respuesta('desembolso', [...$estados, 'desembolso' => 'en_curso'], [
            'estado_label' => 'Firma aceptada · desembolso pendiente',
            'mensaje' => $enDesembolso
                ? 'Revisa fecha e importe firmados y registra la transferencia sintética de QA.'
                : 'La firma se aceptó. Registra el desembolso QA con la fecha e importe firmados.',
            ...$extra,
        ], $destinos, null);
    }

    private function desembolsada(RecorridoContexto $ctx): array
    {
        $creditoId = Gate::forUser($ctx->actor)->allows('viewAny', Credito::class) ? $ctx->solicitud->credito()->value('id') : null;
        $destinos = $this->destinos($ctx, 'desembolso', null, $creditoId);
        $destinos['detalles']['formalizacion'] = 'Firma aceptada.';
        $destinos['detalles']['desembolso'] = 'Desembolso registrado.';

        return $this->respuesta('desembolso', array_fill_keys(self::ORDEN, 'completada'), [
            'estado_label' => 'Desembolso registrado · QA',
            'mensaje' => 'El recorrido de originación terminó. El seguimiento continúa en el crédito.',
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
            'mensaje' => 'La solicitud está cerrada y solo admite consulta. El expediente y las revisiones se conservan.',
            'aviso' => ['tipo' => 'cierre', 'texto' => ($rechazada ? 'Rechazada en ' : 'Cancelada en ').self::ETAPAS[$etapa][0].$fecha.'.',
                'accion' => $this->ancla($ctx, 'resoluciones', 'Consultar motivo')],
        ], $this->destinos($ctx, $etapa), null);
    }

    private function vencimiento(RecorridoContexto $ctx, array $estados, string $actual, ?SolicitudResolucion $resolucion, array $destinos, string $consecuencia): array
    {
        $hasta = $resolucion?->vigente_hasta ? ' el '.$resolucion->vigente_hasta->format('d/m/Y') : '';
        $destinos['detalles']['aprobacion'] = 'Vigencia terminada'.$hasta.'.';
        if ($actual === 'desembolso') {
            // The disbursement page would only report the expired approval.
            $destinos['destinos']['desembolso'] = null;
        }

        return $this->respuesta($actual, $estados, [
            'estado_label' => 'Aprobación vencida',
            'mensaje' => 'Para continuar se necesita una nueva revisión con dictámenes y aprobación vigentes.',
            'aviso' => ['tipo' => 'vencida', 'texto' => 'La aprobación venció'.$hasta.'. Devuelve y reenvía para obtener nuevos dictámenes y resolución. '.$consecuencia],
            ...($this->puede($ctx, 'review')
                ? ['accion_principal' => $this->ancla($ctx, 'resolucion', 'Devolver para nueva revisión')]
                : ['quien_resuelve' => 'Revisor de solicitudes']),
        ], $destinos, null);
    }

    /** Parallel review tracks: documents, SIC, evaluation and AML (PLD). */
    private function pistas(RecorridoContexto $ctx, ?SolicitudRevision $revision, array $evaluacion, $items): array
    {
        $politica = $evaluacion['politica'] ?? null;
        $sinPolitica = fn (string $clave, string $titulo) => ['clave' => $clave, 'titulo' => $titulo, 'estado' => 'bloqueado',
            'detalle' => 'Se valida con la política conservada en la revisión.', 'accion' => null, 'tipo_accion' => null, 'quien_resuelve' => null];
        if ($politica === null || $revision === null) {
            return [$sinPolitica('documentos', 'Documentos'), $sinPolitica('sic', 'SIC'), $sinPolitica('evaluacion', 'Evaluación'), $sinPolitica('pld', 'PLD')];
        }

        $documentos = $items->filter(fn ($item, $clave) => str_starts_with($clave, 'documento_'));
        $faltantes = $documentos->where('cumplido', false);
        $primero = $faltantes->first(fn ($item) => isset($item['accion']));
        $gestiona = $primero && ($primero['accion']['tipo'] ?? 'ver') !== 'ver';
        $pistas = [[
            'clave' => 'documentos', 'titulo' => 'Documentos',
            'estado' => $documentos->isEmpty() ? 'no_aplica' : ($faltantes->isEmpty() ? 'cumplido' : 'pendiente'),
            'detalle' => $documentos->isEmpty() ? 'La política no exige documentos.'
                : ($faltantes->isEmpty() ? 'Documentos requeridos validados.' : $faltantes->count().' de '.$documentos->count().' pendientes.'),
            'accion' => $primero['accion'] ?? null,
            'tipo_accion' => $primero ? ($gestiona ? 'resolver' : 'consultar') : null,
            'quien_resuelve' => $faltantes->isNotEmpty() && ! $gestiona ? 'Responsable del expediente' : null,
        ]];

        $pistas[] = $this->pistaSic($ctx, $revision, $politica['condiciones'] ?? [], $items['sic']['cumplido'] ?? false);

        // Latest opinion per type of this revision (ordered so the newest wins in pluck).
        $resultados = $ctx->solicitud->dictamenes()->where('solicitud_revision_id', $revision->id)
            ->orderBy('id')->get(['tipo', 'resultado'])->pluck('resultado', 'tipo');
        $revisa = $this->puede($ctx, 'review');
        foreach (['evaluacion' => ['Evaluación', 'evaluate', 'viewEvaluation', 'Analista de evaluación', 'evaluación', 'desfavorable'],
            'pld' => ['PLD', 'compliance', 'viewCompliance', 'Responsable de cumplimiento', 'PLD', 'bloqueada']] as $clave => [$titulo, $ability, $consulta, $rol, $nombre, $adverso]) {
            $resultado = $resultados[$clave] ?? null;
            $cumplido = ($items[$clave]['cumplido'] ?? false) && ($items[$clave.'_vigente']['cumplido'] ?? false);
            $puedeConsultar = Gate::forUser($ctx->actor)->allows($consulta, $ctx->solicitud);
            if ($resultado === $adverso) {
                // An adverse opinion is not a missing one: the request must be returned or rejected.
                $pistas[] = ['clave' => $clave, 'titulo' => $titulo, 'estado' => 'bloqueado', 'adverso' => true,
                    'detalle' => ($clave === 'pld' ? 'PLD bloqueó' : 'Evaluación desfavorable en').' la revisión '.$revision->numero.'. Corresponde devolver o rechazar la solicitud.',
                    'accion' => $revisa ? $this->ancla($ctx, 'resolucion', 'Devolver o rechazar')
                        : ($puedeConsultar ? $this->ancla($ctx, $clave, 'Consultar '.$nombre) : null),
                    'tipo_accion' => $revisa ? 'resolver' : ($puedeConsultar ? 'consultar' : null),
                    'quien_resuelve' => $revisa ? null : 'Revisor de solicitudes'];

                continue;
            }
            $resolver = ! $cumplido && $this->puede($ctx, $ability);
            $consultar = ! $cumplido && ! $resolver && $puedeConsultar;
            $pistas[] = [
                'clave' => $clave, 'titulo' => $titulo,
                'estado' => $cumplido ? 'cumplido' : 'pendiente',
                'detalle' => $cumplido ? 'Dictamen vigente de la revisión '.$revision->numero.'.'
                    : match (true) {
                        $resultado === null => 'Falta dictamen de la revisión '.$revision->numero.'.',
                        $resultado === 'pendiente' => 'Dictamen en análisis; falta su conclusión.',
                        default => 'El expediente cambió después del dictamen; debe renovarse.',
                    },
                'accion' => $resolver ? $this->ancla($ctx, $clave, 'Registrar '.$nombre)
                    : ($consultar ? $this->ancla($ctx, $clave, 'Consultar '.$nombre) : null),
                'tipo_accion' => $resolver ? 'resolver' : ($consultar ? 'consultar' : null),
                'quien_resuelve' => ! $cumplido && ! $resolver ? $rol : null,
            ];
        }

        return $pistas;
    }

    private function pistaSic(RecorridoContexto $ctx, SolicitudRevision $revision, array $reglas, bool $cumplido): array
    {
        $base = ['clave' => 'sic', 'titulo' => 'SIC', 'accion' => null, 'tipo_accion' => null, 'quien_resuelve' => null];
        if (($reglas['sic'] ?? null) === 'manual_permitido') {
            return [...$base, 'estado' => 'no_aplica', 'detalle' => 'La política conservada permite revisión manual sin consulta SIC.'];
        }
        if ($cumplido) {
            return [...$base, 'estado' => 'cumplido', 'detalle' => 'Consulta SIC válida de la revisión '.$revision->numero.'.'];
        }
        if (empty($reglas['sic_apis']) || ! isset($reglas['sic_sin_score'])) {
            return [...$base, 'estado' => 'bloqueado', 'detalle' => 'La política conservada no define servicios SIC. Debe actualizarse y reenviarse.',
                'quien_resuelve' => 'Administrador de productos'];
        }
        $cliente = Cliente::find($ctx->solicitud->cliente_id, ['id', 'sucursal_id']);
        $gate = Gate::forUser($ctx->actor);
        // Same checks as CirculoCreditoController::create, so the link never ends in a 403.
        if ($cliente && $gate->allows('create circulo-credito') && $gate->allows('viewAny', Cliente::class) && $gate->allows('update', $cliente)
            && $ctx->actor->operaEnSucursal($cliente->sucursal_id)) {
            $hoy = $this->fecha->hoy()->toDateString();
            $consentimiento = ClienteConsentimientoSic::where('cliente_id', $cliente->id)->whereNull('revocado_en')
                ->whereNotNull('otorgado_en')->where('otorgado_en', '<=', now())
                ->where(fn ($q) => $q->whereNull('vence_en')->orWhereDate('vence_en', '>=', $hoy))->exists();

            return [...$base, 'estado' => 'pendiente', 'tipo_accion' => 'resolver',
                'detalle' => $consentimiento ? 'Falta una consulta SIC válida de la revisión '.$revision->numero.'.' : 'Falta un consentimiento SIC vigente del cliente.',
                'accion' => $consentimiento
                    ? $this->ruta('circulo-credito.create', ['cliente' => $cliente->id, 'solicitud_revision_id' => $revision->id], 'Consultar SIC de la revisión '.$revision->numero)
                    : $this->ruta('clientes.expediente.show', ['cliente' => $cliente->id, 'pestana' => 'consentimientos', 'solicitud' => $ctx->solicitud->id], 'Registrar consentimiento SIC')];
        }

        return [...$base, 'estado' => 'pendiente', 'detalle' => 'Falta una consulta SIC válida de la revisión '.$revision->numero.'.',
            'quien_resuelve' => 'Responsable de consultas SIC',
            ...($gate->allows('read historial-crediticio')
                ? ['accion' => $this->ruta('clientes.historial-crediticio.show', ['cliente' => $ctx->solicitud->cliente_id], 'Ver historial SIC'), 'tipo_accion' => 'consultar'] : [])];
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
            $detalles['aprobacion'] = 'Vigente hasta el '.$resolucion->vigente_hasta->format('d/m/Y').'.';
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
                'mensaje' => $resumen['mensaje'],
                'aviso' => $resumen['aviso'] ?? null,
                'accion_principal' => $resumen['accion_principal'] ?? null,
                'quien_resuelve' => $resumen['quien_resuelve'] ?? null,
            ],
            'revision' => $revision,
        ];
    }

    private function accionCaptura(RecorridoContexto $ctx, bool $completa, bool $devuelta): array
    {
        if (! $this->puede($ctx, 'update')) {
            return ['quien_resuelve' => $ctx->solicitud->responsable_id
                ? 'Responsable: '.($ctx->solicitud->responsable?->name ?? 'asignado') : 'Responsable de la solicitud'];
        }
        if ($ctx->pagina === 'captura') {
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
