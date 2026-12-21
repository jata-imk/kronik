<?php

namespace App\Services;

use App\Enums\ClienteDocumentoEstado;
use App\Enums\SolicitudEstado;
use App\Models\Cliente;
use App\Models\ProductoVersion;
use App\Models\Solicitud;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\Gate;

class SolicitudRequisitosService
{
    public function __construct(
        private readonly FechaEmpresa $fecha,
        private readonly SolicitudExpedienteService $expediente,
        private readonly ClienteDocumentoService $documentos,
        private readonly SolicitudDocumentoService $documentoSolicitud,
    ) {}

    /** Call inside the application/client/product transaction when used for approval. */
    public function evaluar(Solicitud $solicitud, User $actor, bool $paraPaquete = false, string $permisoPaquete = 'preparePackage', ?SolicitudEstado $estadoEsperado = null): array
    {
        $items = [];
        $empresa = app(EmpresaOperacionService::class)->compartir();
        $items[] = ['clave' => 'empresa', 'cumplido' => $empresa['capacidades']['originar'], 'mensaje' => $empresa['motivo'] ?? 'Empresa activa.'];
        $add = function (string $clave, bool $cumplido, string $mensaje, array $orientacion = []) use (&$items): void {
            $items[] = [...compact('clave', 'cumplido', 'mensaje'), ...$orientacion];
        };
        $revision = $solicitud->revisiones()->latest('numero')->first();
        $politica = $revision?->snapshot['politica_originacion'] ?? null;
        $aprobacion = $paraPaquete ? $solicitud->resoluciones()->latest('id')->first() : null;
        $add('habilitacion', config('originacion.aprobaciones_habilitadas') === true, 'La aprobación está desactivada para toda la instalación. No se resuelve modificando documentos o dictámenes. En QA queda activa automáticamente con APP_ENV=qa; en operación real requiere validación del operador y habilitar ORIGINACION_APROBACIONES_HABILITADAS.');
        $add('estado', $solicitud->estado === ($estadoEsperado ?? ($paraPaquete ? SolicitudEstado::Aprobada : SolicitudEstado::EnRevision)) && $revision !== null,
            $paraPaquete ? 'Se necesita una solicitud aprobada. Regresa a la solicitud para completar su revisión.' : 'La solicitud debe estar en revisión.');
        $add('permiso', Gate::forUser($actor)->allows($paraPaquete ? $permisoPaquete : 'approve', $solicitud),
            $paraPaquete ? 'Se requiere permiso para esta acción contractual y la sucursal responsable seleccionada.' : 'Se requiere permiso de aprobación y la sucursal responsable seleccionada.');
        if ($paraPaquete) {
            $add('vigencia_aprobacion', $aprobacion?->accion === 'aprobar' && $aprobacion->vigente_hasta !== null
                && $aprobacion->vigente_hasta->toDateString() >= $this->fecha->hoy()->toDateString(),
                'La aprobación debe estar vigente. Devuelve y reenvía la solicitud para obtener una nueva aprobación.');
        }
        $versionProducto = $solicitud->producto_version_id ? ProductoVersion::with('producto')->find($solicitud->producto_version_id) : null;
        $guia = $versionProducto ? app(OriginacionPoliticaService::class)->resumen($versionProducto, $actor) : null;
        $orientacion = $guia ? ['ubicacion' => $guia['ubicacion'], 'accion' => $guia['accion']] : [];
        $add('politica', $politica !== null, $guia
            ? 'Esta revisión no conserva política de originación. Revisa '.$guia['ubicacion'].'. '.$guia['siguiente'].' Devuelve y envía una nueva revisión para conservar la política.'
            : 'Selecciona un producto activo y vigente; después configura su política y envía una nueva revisión.', $orientacion);
        $evidencia = ['revision_id' => $revision?->id, 'revision_hash' => $revision?->snapshot_hash, 'documentos' => []];
        if ($revision && (($revision->snapshot['formato'] ?? 1) !== 1 || isset($revision->snapshot['financiera']))) {
            $valida = false;
            try {
                if ($versionProducto) {
                    $finanzas = app(\App\Services\Credito\EvidenciaFinanciera::class);
                    $finanzas->verificar($revision, $versionProducto);
                    $evidencia['financiera_hash'] = $finanzas->hash($revision->snapshot['financiera']);
                    $valida = ! $paraPaquete || ($aprobacion?->evidencia['financiera_hash'] ?? null) === $evidencia['financiera_hash'];
                }
            } catch (\Illuminate\Validation\ValidationException) {
                $valida = false;
            }
            $add('financiera', $valida, 'Verifica las condiciones financieras de la revisión y la versión del producto.');
        }
        if (! $politica || ! $revision) {
            return ['requisitos' => $items, 'puede_aprobar' => false, 'evidencia' => $evidencia, 'politica' => null];
        }
        $reglas = $politica['condiciones'];
        $vigente = app(OriginacionPoliticaService::class)->vigente($solicitud->producto_version_id);
        $add('politica_vigente', $vigente?->id === $politica['id'], 'La política cambió. Devuelve y reenvía para aplicar la versión vigente.'.($guia ? ' Consulta '.$guia['ubicacion'].'.' : ''), $orientacion);
        $productoDisponible = ProductoVersion::disponiblesParaOriginacion($this->fecha->hoy())
            ->whereHas('producto', fn ($q) => $q->where('activo', true))->whereKey($solicitud->producto_version_id)->exists();
        $oferta = \App\Models\Oferta::actual($solicitud);
        if ($versionProducto) {
            $svc = app(OfertaService::class);
            $add('suspension', ! $svc->suspendida($versionProducto), 'La originación está suspendida.');
            if ($oferta) {
                $valida = ($revision->snapshot['oferta']['id'] ?? null) === $oferta->id && ($revision->snapshot['financiera'] ?? null) === $oferta->propuesta->snapshot['financiera'];
                try {
                    $svc->verificar($oferta, $solicitud);
                } catch (\Illuminate\Validation\ValidationException $e) {
                    $valida = false;
                }
                $add('oferta', $valida, 'Verifica la oferta y su vigencia. Si venció, devuelve y sustituye la oferta.');
                if ($valida && $versionProducto->estado === \App\Enums\ProductoVersionEstado::Retirada && $versionProducto->producto->activo) {
                    $productoDisponible = true;
                }
                $evidencia['oferta'] = $revision->snapshot['oferta'] ?? null;
            }
        }
        $add('producto', $productoDisponible, 'El producto debe estar activo y vigente para originación.');
        $add('monto', Decimal::compare($solicitud->monto, $reglas['monto_maximo']) <= 0, 'El monto excede el límite de aprobación de la política.');
        $problemaFecha = app(FechaOriginacion::class)->problema($solicitud->fecha_estimada?->toDateString(), $versionProducto);
        $add('fecha', $problemaFecha === null, $problemaFecha ?? 'Fecha efectiva compatible con la vigencia conservada.');
        $capturo = $solicitud->eventos()->where('actor_id', $paraPaquete ? $aprobacion?->actor_id : $actor->id)
            ->whereIn('tipo', ['creada', 'borrador_actualizado', 'enviada', 'oferta_sustituida', 'participante_alta', 'participante_retiro', 'participante_sustitucion'])->exists();
        $add('separacion', $reglas['modalidad'] === 'individual' || ! $capturo, 'En modalidad dual debe aprobar una persona que no haya capturado ni enviado la solicitud.');
        $cliente = Cliente::findOrFail($solicitud->cliente_id);
        $operacion = app(RequisitosOperacionService::class);
        $pm = $cliente->esMoral();
        $sic = app(\App\Services\SICs\SicRequisito::class)->evaluar($revision->id, $cliente, $reglas,
            $paraPaquete ? ($aprobacion?->evidencia['sic'] ?? ['consulta_id' => 0]) : null);
        $add('sic', ($pm ? (($reglas['pm_via'] ?? null) === 'manual' || ! empty($reglas['pm_manual'])) : $reglas['sic'] === 'manual_permitido') || $sic !== null,
            $pm ? 'La política exige una consulta empresarial. La evaluación manual y una consulta personal no cubren este requisito.' : 'La política exige SIC de la revisión vigente. Consulta en QA un servicio permitido, con consentimiento válido, y revisa su resultado. Las políticas antiguas deben definir servicios y tratamiento sin score.');
        if ($sic && ($pm || $reglas['sic'] === 'requerido')) {
            $evidencia['sic'] = $sic;
        }
        if (! empty($revision->snapshot['participantes'])) {
            try {
                app(ParticipantesService::class)->validar($solicitud, $cliente, $revision->snapshot['participantes'], \Illuminate\Support\Facades\DB::transactionLevel() > 0);
                $valido = app(ParticipantesService::class)->lista($solicitud) === $revision->snapshot['participantes'];
            } catch (\Illuminate\Validation\ValidationException) {
                $valido = false;
            }
            $add('participantes', $valido, 'Cambió la participación o su evidencia. Devuelve y envía una nueva revisión.');
        }
        $identidad = $this->expediente->identidad($cliente, $revision->snapshot);
        $partes = $revision->snapshot['participantes'] ?? [];
        $pedidos = $operacion->devoluciones($solicitud);
        foreach ($operacion->faltan(array_unique([...($reglas['respaldos'] ?? []), ...$pedidos]), $partes) as $rol) {
            $add('respaldo_'.$rol, false, 'Falta el respaldo de '.RequisitosOperacionService::RESPALDOS[$rol].'. Devuelve la solicitud para incorporarlo.');
        }
        if ($pm && isset($revision->snapshot['representacion'])) {
            $sociedad = $operacion->sociedad($cliente, $partes);
            $add('politica_pm', $operacion->habilitada($reglas), 'La política debe habilitar la evaluación empresarial en QA.');
            $add('representacion', $sociedad['integrada'] && $sociedad === $revision->snapshot['representacion']['sociedad']
                && $cliente->persona_id === $revision->snapshot['persona_id'],
                'Revisa constitución, representantes y poderes. Devuelve para confirmar las facultades vigentes.');
            $evidencia['representacion_hash'] = hash('sha256', json_encode($revision->snapshot['representacion'], JSON_THROW_ON_ERROR));
            foreach ($operacion->documentos($cliente, $reglas['documentos_pm'] ?? [], $partes) as $item) {
                $orientacionPm = ['etiqueta' => $item['nombre']];
                if (! $item['documento'] && ! $paraPaquete && $solicitud->estado === SolicitudEstado::EnRevision && Gate::forUser($actor)->allows('view', $cliente)) {
                    $orientacionPm['accion'] = [
                        'ruta' => 'clientes.expediente.show', 'etiqueta' => 'Revisar '.$item['nombre'], 'tipo' => 'ver',
                        'parametros' => ['cliente' => $cliente->id, 'pestana' => 'documentos', 'solicitud' => $solicitud->id,
                            'requisito_pm' => $item['clave']],
                    ];
                }
                $add($item['clave'], (bool) $item['documento'], 'Falta validar o renovar '.$item['nombre'].' en Documentos del expediente.', $orientacionPm);
                if ($item['documento']) {
                    $evidencia['documentos'][] = $item['documento'];
                }
            }
        } else {
            $add('persona_fisica', ($identidad['fiscales']['tipo_persona'] ?? null) === 'fisica' && ! isset($revision->snapshot['representacion']),
                'Esta revisión solo permite aprobar personas físicas. Para empresas usa una política empresarial habilitada y reenvía con representantes.');
        }
        $add('cliente', json_encode($identidad, JSON_THROW_ON_ERROR) === json_encode($revision->snapshot['identidad_cliente'] ?? null, JSON_THROW_ON_ERROR),
            'Los datos evaluados del cliente cambiaron. Devuelve y reenvía una nueva revisión.');
        if (isset($revision->snapshot['expediente_version'])) {
            $pendientes = app(PendientesExpedienteService::class);
            $controles = $pendientes->evaluar($cliente, $revision->snapshot);
            $fase = $permisoPaquete === 'disburse' ? 3 : 2;
            foreach ($controles as $i => $control) {
                if ($control['desde'] > $fase) {
                    continue;
                }
                // El checklist anterior conserva sus enlaces y mensajes para los requisitos base.
                if (! $pm && in_array($control['tipo'], $reglas['documentos'] ?? [], true) && $control['titular'] === 'fisica' && $control['estado'] !== 'Vigencia por confirmar') {
                    continue;
                }
                if ($pm && in_array($control['tipo'], $reglas['documentos_pm'] ?? [], true) && in_array($control['titular'], ['moral', 'representante']) && ! in_array($control['estado'], ['Vigencia por confirmar', 'Confirmar para este crédito'])) {
                    continue;
                }
                $orientacion = ['etiqueta' => $control['nombre']];
                if (! $control['ok'] && Gate::forUser($actor)->allows('view', $cliente)) {
                    $orientacion['accion'] = ['ruta' => 'clientes.expediente.show', 'etiqueta' => 'Abrir expediente', 'tipo' => 'ver',
                        'parametros' => ['cliente' => $cliente->id, 'solicitud' => $solicitud->id, 'pestana' => $control['tipo'] === 'perfil' ? 'perfil' : 'documentos', 'pendiente' => $control['tipo']]];
                }
                $add('expediente_'.$i, $control['ok'], $control['mensaje'], $orientacion);
            }
            $evidencia['expediente_documentos'] = $pendientes->evidencia($controles);
            $evidencia['renovacion_id'] = collect($controles)->firstWhere('tipo', 'perfil')['renovacion'] ?? null;
        }
        $huella = $this->expediente->huella($cliente, $revision->snapshot, $controles ?? null);
        foreach (['evaluacion' => 'favorable', 'pld' => 'sin_observaciones'] as $tipo => $resultado) {
            $dictamen = $solicitud->dictamenes()->where('solicitud_revision_id', $revision->id)->where('tipo', $tipo)->latest('id')->first();
            $add($tipo, $dictamen?->resultado === $resultado, $tipo === 'pld' ? 'Cumplimiento debe concluir la revisión aplicable sin bloqueos pendientes.' : 'Falta evaluación favorable de la revisión actual.');
            $equipo = $tipo === 'pld' ? 'Cumplimiento' : 'Evaluación';
            $mensajeVigencia = ! $dictamen
                ? 'Primero registra el dictamen de '.$equipo.' de esta revisión. Todavía no hay una evaluación que comprobar.'
                : (empty($dictamen->contenido['expediente_hash'])
                    ? 'El dictamen anterior no conserva la referencia del expediente evaluado. '.$equipo.' debe revisar la evidencia actual y registrar un nuevo dictamen.'
                    : 'El expediente cambió después del dictamen (datos, domicilio o documentos, incluida su validación). '.$equipo.' debe revisar la evidencia actual y registrar un nuevo dictamen. Recargar la pantalla no lo renueva.');
            $add($tipo.'_vigente', $dictamen !== null && ($dictamen->contenido['expediente_hash'] ?? null) === $huella, $mensajeVigencia);
            if ($tipo === 'evaluacion' && $sic && $dictamen && (! $paraPaquete || array_key_exists('reporte_sic', $dictamen->contenido))) {
                $add('evaluacion_sic', ($dictamen->contenido['reporte_sic'] ?? null) == $sic, 'Revisa el reporte SIC actualizado y registra nuevamente la evaluación.');
            }
            $evidencia[$tipo.'_id'] = $dictamen?->id;
        }
        foreach ($pm ? [] : $reglas['documentos'] as $tipo) {
            $documento = $this->documentos->actual($cliente, $tipo);
            $disponible = $this->documentos->archivoDisponible($documento);
            $valido = $documento?->estado === ClienteDocumentoEstado::Validado
                && $this->documentos->vigente($documento) && $disponible;
            $accion = ! $valido && ! $paraPaquete
                ? $this->documentoSolicitud->accion($solicitud, $revision, $cliente, $tipo, $documento, $disponible, $actor)
                : null;
            $add('documento_'.$tipo, $valido, 'Documento requerido pendiente, vencido o sin archivo: '.str_replace('_', ' ', $tipo).'.',
                $accion ? ['accion' => $accion] : []);
            if ($valido) {
                $evidencia['documentos'][] = $documento->only(['id', 'tipo', 'version', 'revisado_en', 'vence_en']);
            }
        }
        $evidencia['politica'] = $politica;
        $evidencia['expediente_hash'] = $huella;
        if ($paraPaquete) {
            $coincide = $aprobacion?->solicitud_revision_id === $revision->id;
            foreach (['revision_id', 'revision_hash', 'expediente_hash', 'evaluacion_id', 'pld_id'] as $clave) {
                $coincide = $coincide && isset($aprobacion->evidencia[$clave])
                    && $aprobacion->evidencia[$clave] === $evidencia[$clave];
            }
            if ($pm) {
                $coincide = $coincide && ($aprobacion?->evidencia['documentos'] ?? null) === $evidencia['documentos']
                    && ($aprobacion?->evidencia['representacion_hash'] ?? null) === ($evidencia['representacion_hash'] ?? null);
            }
            $add('evidencia_aprobada', $coincide, 'La evidencia ya no coincide con la aprobación. Devuelve y reenvía para renovar los dictámenes y la resolución.');
        }

        return ['requisitos' => $items, 'puede_aprobar' => ! collect($items)->contains('cumplido', false), 'evidencia' => $evidencia, 'politica' => $politica];
    }
}
