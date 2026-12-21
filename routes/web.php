<?php

use App\Http\Controllers\Admin\EmpresaConfiguracionController;
use App\Http\Controllers\Admin\MenubarItemController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SucursalController;
use App\Http\Controllers\Admin\TeamController as AdminTeamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\CirculoCreditoController;
use App\Http\Controllers\ClienteConsentimientoSicController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ClienteDocumentoController;
use App\Http\Controllers\ClienteExpedienteController;
use App\Http\Controllers\ClienteGarantiaController;
use App\Http\Controllers\ClienteReferenciaController;
use App\Http\Controllers\ClienteVinculoController;
use App\Http\Controllers\CodigoPostalController;
use App\Http\Controllers\ConceptoComisionController;
use App\Http\Controllers\CotizacionController;
use App\Http\Controllers\CurrentSucursalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentoGeneradoController;
use App\Http\Controllers\DocumentoPlantillaController;
use App\Http\Controllers\GeocodingController;
use App\Http\Controllers\HistorialCrediticioController;
use App\Http\Controllers\ProductoCrediticioController;
use App\Http\Controllers\TeamController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('invitaciones/{token}', [\App\Http\Controllers\UserInvitationController::class, 'show'])->name('invitations.show');
    Route::post('invitaciones', [\App\Http\Controllers\UserInvitationController::class, 'store'])->name('invitations.accept');
});

// Explicit tombstones prevent the package's historical invitation flow from accepting links.
Route::get('team-invitations/{invitation}', fn () => abort(404))->name('team-invitations.accept');
Route::delete('team-invitations/{invitation}', fn () => abort(404))->name('team-invitations.destroy');

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
    'active',
])->group(function () {
    Route::post('creditos/{credito}/captura-historica/completar', [\App\Http\Controllers\CreditoCapturaHistoricaController::class, 'store'])->name('creditos.captura-historica.completar');
    Route::get('contexto-operativo', fn (\Illuminate\Http\Request $request) => response()->json([
        'team_id' => $request->user()->current_team_id,
        'sucursal_id' => $request->user()->current_sucursal_id,
    ])->header('Cache-Control', 'private, no-store, max-age=0'))->name('contexto-operativo.show');

    Route::get('notificaciones', [\App\Http\Controllers\OperatorNotificationController::class, 'index'])->name('notifications.index');
    Route::get('notificaciones/resumen', [\App\Http\Controllers\OperatorNotificationController::class, 'summary'])->name('notifications.summary');
    Route::patch('notificaciones/{notification}/leer', [\App\Http\Controllers\OperatorNotificationController::class, 'markRead'])->whereNumber('notification')->name('notifications.read');

    Route::get('comunicaciones', [\App\Http\Controllers\CommunicationController::class, 'index'])->name('comunicaciones.index');
    Route::get('comunicaciones/clientes-autorizados', [\App\Http\Controllers\CommunicationController::class, 'consentClients'])->name('comunicaciones.consents.clients');
    Route::put('comunicaciones/canales', [\App\Http\Controllers\CommunicationController::class, 'configureChannel'])->name('comunicaciones.channels.update');
    Route::patch('comunicaciones/canales', [\App\Http\Controllers\CommunicationController::class, 'setChannelEnabled'])->name('comunicaciones.channels.enabled');
    Route::put('comunicaciones/reglas', [\App\Http\Controllers\CommunicationController::class, 'configureRule'])->name('comunicaciones.rules.update');
    Route::patch('comunicaciones/reglas', [\App\Http\Controllers\CommunicationController::class, 'setRuleEnabled'])->name('comunicaciones.rules.enabled');
    Route::post('comunicaciones/prueba', [\App\Http\Controllers\CommunicationController::class, 'sendTest'])->middleware('throttle:communication-outbound-test')->name('comunicaciones.test');
    Route::post('comunicaciones/prueba/previsualizar', [\App\Http\Controllers\CommunicationController::class, 'previewTest'])->middleware('throttle:document-preview')->name('comunicaciones.test.preview');
    Route::post('comunicaciones/prueba-sms', [\App\Http\Controllers\CommunicationController::class, 'sendSmsTest'])->name('comunicaciones.test.sms');
    Route::post('comunicaciones/comprobar-conexion', [\App\Http\Controllers\CommunicationController::class, 'checkConnection'])->middleware('throttle:communication-outbound-test')->name('comunicaciones.connection.check');
    Route::post('clientes/{cliente}/comunicaciones/consentimientos', [\App\Http\Controllers\CommunicationController::class, 'grantConsent'])->name('comunicaciones.consents.store');
    Route::patch('clientes/{cliente}/comunicaciones/consentimientos/{consent}/revocar', [\App\Http\Controllers\CommunicationController::class, 'revokeConsent'])->name('comunicaciones.consents.revoke');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('mi-trabajo', [\App\Http\Controllers\SolicitudController::class, 'index'])->name('solicitudes.trabajo');
    Route::get('creditos', [\App\Http\Controllers\CreditoController::class, 'index'])->name('creditos.index');
    Route::get('creditos/{credito}', [\App\Http\Controllers\CreditoController::class, 'show'])->name('creditos.show');
    Route::get('creditos/{credito}/pagos/create', [\App\Http\Controllers\CreditoPagoController::class, 'create'])->name('creditos.pagos.create');
    Route::get('creditos/{credito}/anticipos', [\App\Http\Controllers\CreditoPagoController::class, 'anticipo'])->name('creditos.anticipos.create');
    Route::post('creditos/{credito}/anticipos/preview', [\App\Http\Controllers\CreditoPagoController::class, 'preview'])->name('creditos.anticipos.preview');
    Route::post('creditos/{credito}/anticipos', [\App\Http\Controllers\CreditoPagoController::class, 'store'])->name('creditos.anticipos.store');
    Route::post('creditos/{credito}/pagos/preview', [\App\Http\Controllers\CreditoPagoController::class, 'preview'])->name('creditos.pagos.preview');
    Route::post('creditos/{credito}/pagos', [\App\Http\Controllers\CreditoPagoController::class, 'store'])->name('creditos.pagos.store');
    Route::get('creditos/{credito}/pagos/{pago}', [\App\Http\Controllers\CreditoPagoController::class, 'show'])->name('creditos.pagos.show');
    Route::post('creditos/{credito}/pagos/{pago}/reverso', [\App\Http\Controllers\CreditoPagoController::class, 'reverse'])->name('creditos.pagos.reverse');
    Route::get('solicitudes/{solicitud}/desembolso', [\App\Http\Controllers\CreditoController::class, 'preparar'])->name('solicitudes.desembolso.create');
    Route::post('solicitudes/{solicitud}/desembolso', [\App\Http\Controllers\CreditoController::class, 'store'])->name('solicitudes.desembolso.store');
    Route::get('evaluacion-solicitudes', [\App\Http\Controllers\SolicitudController::class, 'index'])->name('evaluacion-solicitudes.index');
    Route::get('cumplimiento', [\App\Http\Controllers\SolicitudController::class, 'index'])->name('cumplimiento.index');
    Route::post('solicitudes/{solicitud}/participantes/{participante}/documentos/{documento}', [\App\Http\Controllers\ParticipanteController::class,'confirmar'])->whereNumber(['participante','documento'])->name('solicitudes.participantes.confirmar');
    Route::get('solicitudes/clientes', [\App\Http\Controllers\SolicitudController::class, 'clientes'])->name('solicitudes.clientes');
    Route::get('solicitudes/{solicitud}/participantes', [\App\Http\Controllers\ParticipanteController::class, 'opciones'])->name('participantes.opciones');
    Route::post('solicitudes/{solicitud}/participantes/{participante?}', [\App\Http\Controllers\ParticipanteController::class, 'guardar'])->whereNumber('participante')->name('participantes.guardar');
    Route::delete('solicitudes/{solicitud}/participantes/{participante}', [\App\Http\Controllers\ParticipanteController::class, 'guardar'])->whereNumber('participante')->name('participantes.retirar');
    Route::get('solicitudes/{solicitud}/revisiones/{revision}/participantes', [\App\Http\Controllers\ParticipanteController::class, 'revision'])->whereNumber('revision')->name('participantes.revision');
    Route::get('solicitudes/{solicitud}/responsables', [\App\Http\Controllers\SolicitudController::class, 'responsables'])->name('solicitudes.responsables.index');
    Route::get('solicitudes/{solicitud}/revisiones/{revision}/clientes/{cliente}/documentos/{tipo}/{documento?}', [ClienteExpedienteController::class, 'documentoSolicitud'])->name('solicitudes.documentos.show');
    Route::post('solicitudes/{solicitud}/revisiones/{revision}/clientes/{cliente}/documentos/{tipo}/{documento?}', [ClienteDocumentoController::class, 'storeParaSolicitud'])->name('solicitudes.documentos.store');
    Route::patch('solicitudes/{solicitud}/revisiones/{revision}/clientes/{cliente}/documentos/{tipo}/{documento}', [ClienteDocumentoController::class, 'updateStatusParaSolicitud'])->name('solicitudes.documentos.estado.update');
    Route::get('solicitudes/{solicitud}/paquete', [\App\Http\Controllers\SolicitudPaqueteController::class, 'show'])->name('solicitudes.paquete.show');
    Route::post('solicitudes/{solicitud}/paquete', [\App\Http\Controllers\SolicitudPaqueteController::class, 'store'])->name('solicitudes.paquete.store');
    Route::post('solicitudes/{solicitud}/paquetes/{paquete}/reintentar', [\App\Http\Controllers\SolicitudPaqueteController::class, 'retry'])->name('solicitudes.paquete.retry');
    Route::post('solicitudes/{solicitud}/paquetes/{paquete}/firmas', [\App\Http\Controllers\SolicitudFirmaController::class, 'store'])->name('solicitudes.firmas.store');
    Route::post('solicitudes/{solicitud}/firmas/{firma}/revisar', [\App\Http\Controllers\SolicitudFirmaController::class, 'review'])->name('solicitudes.firmas.review');
    Route::get('solicitudes/{solicitud}/firmas/{firma}/archivo', [\App\Http\Controllers\SolicitudFirmaController::class, 'file'])->name('solicitudes.firmas.view');
    Route::get('solicitudes/{solicitud}/firmas/{firma}/descargar', [\App\Http\Controllers\SolicitudFirmaController::class, 'file'])->name('solicitudes.firmas.download');
    Route::post('solicitudes/{solicitud}/expediente', [\App\Http\Controllers\SolicitudController::class, 'vincular'])->name('solicitudes.vincular');
    Route::post('solicitudes/{solicitud}/enviar', [\App\Http\Controllers\SolicitudController::class, 'enviar'])->name('solicitudes.enviar');
    Route::post('solicitudes/{solicitud}/resolver', [\App\Http\Controllers\SolicitudController::class, 'resolver'])->name('solicitudes.resolver');
    Route::post('solicitudes/{solicitud}/dictaminar', [\App\Http\Controllers\SolicitudController::class, 'dictaminar'])->name('solicitudes.dictaminar');
    Route::post('solicitudes/{solicitud}/aprobar', [\App\Http\Controllers\SolicitudController::class, 'aprobar'])->name('solicitudes.aprobar');
    Route::get('producto-versiones/{version}/politica-originacion', [\App\Http\Controllers\OriginacionPoliticaController::class, 'show'])->name('originacion-politicas.show');
    Route::post('producto-versiones/{version}/politica-originacion', [\App\Http\Controllers\OriginacionPoliticaController::class, 'store'])->name('originacion-politicas.store');
    Route::patch('solicitudes/{solicitud}/responsable', [\App\Http\Controllers\SolicitudController::class, 'asignar'])->name('solicitudes.asignar');
    Route::resource('solicitudes', \App\Http\Controllers\SolicitudController::class)->except('destroy')->parameters(['solicitudes' => 'solicitud']);

    Route::get('clientes/expedientes', [ClienteController::class, 'index'])->name('clientes.expedientes.index');
    Route::get('prospectos', [\App\Http\Controllers\CapturaComercialController::class, 'index'])->name('prospectos.index');
    Route::post('prospectos/coincidencias', [\App\Http\Controllers\CapturaComercialController::class, 'buscar'])->middleware('throttle:30,1')->name('prospectos.buscar');
    Route::post('prospectos', [\App\Http\Controllers\CapturaComercialController::class, 'store'])->name('prospectos.store');
    Route::patch('prospectos/{captura}/vinculacion', [\App\Http\Controllers\CapturaComercialController::class, 'resolver'])->whereNumber('captura')->name('prospectos.resolver');
    // Importante: Las rutas de clientes.historial-crediticio deben ir antes de la ruta de clientes
    Route::get('clientes/historial-crediticio', [HistorialCrediticioController::class, 'index'])->name('clientes.historial-crediticio.index');
    Route::get('clientes/{cliente}/historial-crediticio', [HistorialCrediticioController::class, 'show'])->name('clientes.historial-crediticio.show');

    // Optional parameters must be trailing: the legacy optional middle segment
    // silently produced 404s for the global entry point.
    Route::get('consultas-sic/nueva/{cliente?}', [CirculoCreditoController::class, 'create'])->whereNumber('cliente')->name('circulo-credito.create');
    Route::get('consultas-sic/clientes', [CirculoCreditoController::class, 'clientes'])->name('consultas-sic.clientes');
    Route::get('consultas-sic/{consulta}', [HistorialCrediticioController::class, 'detalle'])->whereNumber('consulta')->name('consultas-sic.show');
    Route::post('consultas-sic/{consulta}/conciliar', [HistorialCrediticioController::class, 'conciliar'])->whereNumber('consulta')->name('consultas-sic.conciliar');
    Route::get('consultas-sic', [CirculoCreditoController::class, 'create'])->name('circulo-credito.index');
    Route::post('consultas-sic/{cliente?}', [CirculoCreditoController::class, 'store'])->whereNumber('cliente')->name('circulo-credito.store');
    Route::get('clientes/{cliente}/circulo-credito/create', [CirculoCreditoController::class, 'create'])->whereNumber('cliente');
    Route::post('clientes/{cliente}/circulo-credito', [CirculoCreditoController::class, 'store'])->whereNumber('cliente');

    Route::get('clientes/{cliente}/expediente/clientes', [ClienteExpedienteController::class, 'clientes'])->name('clientes.expediente.clientes');
    Route::get('clientes/{cliente}/expediente', [ClienteExpedienteController::class, 'show'])->name('clientes.expediente.show');
    Route::get('clientes/{cliente}/solicitudes', [\App\Http\Controllers\SolicitudController::class, 'index'])->whereNumber('cliente')->name('clientes.solicitudes.index');
    Route::post('clientes/{cliente}/expediente/moral/{accion}', \App\Http\Controllers\ClienteMoralController::class)
        ->whereIn('accion', ['constitucion', 'buscar', 'participacion', 'poder', 'finalizar-participacion', 'finalizar-poder'])
        ->name('clientes.moral');

    Route::patch('clientes/{cliente}/expediente/perfil', [ClienteExpedienteController::class, 'updateProfile'])->name('clientes.expediente.perfil.update');

    Route::post('clientes/{cliente}/documentos', [ClienteDocumentoController::class, 'store'])->name('clientes.documentos.store');
    Route::patch('clientes/{cliente}/documentos/{documento}/estado', [ClienteDocumentoController::class, 'updateStatus'])->name('clientes.documentos.estado.update');
    Route::get('clientes/{cliente}/documentos/{documento}/descargar', [ClienteDocumentoController::class, 'download'])->name('clientes.documentos.download');
    Route::get('clientes/{cliente}/documentos/{documento}/ver', [ClienteDocumentoController::class, 'view'])->name('clientes.documentos.view');

    Route::post('clientes/{cliente}/referencias', [ClienteReferenciaController::class, 'store'])->name('clientes.referencias.store');
    Route::put('clientes/{cliente}/referencias/{referencia}', [ClienteReferenciaController::class, 'update'])->name('clientes.referencias.update');
    Route::delete('clientes/{cliente}/referencias/{referencia}', [ClienteReferenciaController::class, 'destroy'])->name('clientes.referencias.destroy');

    Route::post('clientes/{cliente}/vinculos', [ClienteVinculoController::class, 'store'])->name('clientes.vinculos.store');
    Route::delete('clientes/{cliente}/vinculos/{vinculo}', [ClienteVinculoController::class, 'destroy'])->name('clientes.vinculos.destroy');

    Route::post('clientes/{cliente}/garantias', [ClienteGarantiaController::class, 'store'])->name('clientes.garantias.store');
    Route::put('clientes/{cliente}/garantias/{garantia}', [ClienteGarantiaController::class, 'update'])->name('clientes.garantias.update');
    Route::delete('clientes/{cliente}/garantias/{garantia}', [ClienteGarantiaController::class, 'destroy'])->name('clientes.garantias.destroy');

    Route::post('clientes/{cliente}/consentimientos-sic', [ClienteConsentimientoSicController::class, 'store'])->name('clientes.consentimientos-sic.store');
    Route::patch('clientes/{cliente}/consentimientos-sic/{consentimiento}/revocar', [ClienteConsentimientoSicController::class, 'revoke'])->name('clientes.consentimientos-sic.revoke');
    Route::get('clientes/{cliente}/consentimientos-sic/{consentimiento}/evidencia', [ClienteConsentimientoSicController::class, 'download'])->name('clientes.consentimientos-sic.download');
    Route::get('clientes/{cliente}/consentimientos-sic/{consentimiento}/evidencia/ver', [ClienteConsentimientoSicController::class, 'view'])->name('clientes.consentimientos-sic.view');
    Route::patch('clientes/{cliente}/sucursal', [ClienteController::class, 'transfer'])->name('clientes.sucursal.transfer');

    Route::resource('clientes', ClienteController::class)->names('clientes');

    Route::prefix('productos-crediticios/calendario')->name('productos-crediticios.calendario.')
        ->controller(\App\Http\Controllers\CalendarioCrediticioController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{versionCalendario}', 'show')->whereNumber('versionCalendario')->name('show');
            Route::post('/', 'store')->name('store');
            Route::put('/{versionCalendario}', 'update')->whereNumber('versionCalendario')->name('update');
            Route::post('/{versionCalendario}/previa', 'previa')->whereNumber('versionCalendario')->name('previa');
            Route::post('/{versionCalendario}/publicar', 'publicar')->whereNumber('versionCalendario')->name('publicar');
        });

    Route::get('productos-crediticios', [ProductoCrediticioController::class, 'index'])->name('productos-crediticios.index');
    Route::post('productos-crediticios', [ProductoCrediticioController::class, 'store'])->name('productos-crediticios.store');
    Route::put('productos-crediticios/{producto}/versiones/{version}', [ProductoCrediticioController::class, 'update'])->name('productos-crediticios.update');
    Route::post('productos-crediticios/{producto}/versiones/{version}/duplicar', [ProductoCrediticioController::class, 'versionar'])->name('productos-crediticios.versionar');
    Route::post('producto-versiones/{version}/activar', [ProductoCrediticioController::class, 'activar'])->name('productos-crediticios.activar');
    Route::post('producto-versiones/{version}/retirar', [ProductoCrediticioController::class, 'retirar'])->name('productos-crediticios.retirar');
    Route::post('producto-versiones/{version}/simular', [ProductoCrediticioController::class, 'simular'])->name('productos-crediticios.simular');

    Route::post('productos-crediticios/{producto}/suspension', [\App\Http\Controllers\ProductoCrediticioController::class,'suspension'])->name('productos.suspension');
    Route::post('cotizaciones/propuestas/{id}/{accion}', [\App\Http\Controllers\PropuestaController::class,'accion'])->whereNumber('id')->whereIn('accion',['autorizar','emitir','solicitud'])->name('propuestas.accion');
    Route::prefix('cotizaciones/propuestas')->name('propuestas.')->controller(\App\Http\Controllers\PropuestaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/previa', 'previa')->name('previa');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
    });

    Route::prefix('cotizaciones')->name('cotizaciones.')->controller(CotizacionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::get('/personas', 'personas')->name('personas');
        Route::post('/simular', 'simular')->name('simular');
        Route::post('/', 'store')->name('store');
        Route::get('/{cotizacion}', 'show')->whereNumber('cotizacion')->name('show');
        Route::get('/{cotizacion}/estado', 'status')->whereNumber('cotizacion')->name('status');
        Route::post('/{cotizacion}/reintentar', 'retry')->whereNumber('cotizacion')->name('retry');
        Route::get('/{cotizacion}/pdf/ver', 'viewPdf')->whereNumber('cotizacion')->name('pdf.view');
        Route::get('/{cotizacion}/pdf/descargar', 'downloadPdf')->whereNumber('cotizacion')->name('pdf.download');
    });
    Route::post('conceptos-comision', [ConceptoComisionController::class, 'store'])->name('conceptos-comision.store');
    Route::put('conceptos-comision/{concepto}', [ConceptoComisionController::class, 'update'])->name('conceptos-comision.update');
    Route::delete('conceptos-comision/{concepto}', [ConceptoComisionController::class, 'destroy'])->name('conceptos-comision.destroy');

    Route::get('plantillas-documentos', [DocumentoPlantillaController::class, 'index'])->name('plantillas-documentos.index');
    Route::get('documento-recursos', [\App\Http\Controllers\DocumentoRecursoController::class, 'index'])->name('documento-recursos.index');
    Route::post('documento-recursos', [\App\Http\Controllers\DocumentoRecursoController::class, 'store'])->middleware('throttle:document-resources')->name('documento-recursos.store');
    Route::get('documento-recursos/{recurso}', [\App\Http\Controllers\DocumentoRecursoController::class, 'show'])->name('documento-recursos.show');
    Route::get('plantilla-documento-versiones/{version}/previsualizar-pdf', [\App\Http\Controllers\DocumentoPreviewController::class, 'show'])->middleware('throttle:document-preview')->name('plantillas-documentos.preview-pdf');
    Route::post('plantillas-documentos/previsualizar-pdf', [\App\Http\Controllers\DocumentoPreviewController::class, 'store'])->middleware('throttle:document-preview')->name('plantillas-documentos.preview-draft');
    Route::post('plantillas-documentos', [DocumentoPlantillaController::class, 'store'])->name('plantillas-documentos.store');
    Route::put('plantillas-documentos/{plantilla}/versiones/{version}', [DocumentoPlantillaController::class, 'update'])->name('plantillas-documentos.update');
    Route::post('plantillas-documentos/{plantilla}/versiones/{version}/duplicar', [DocumentoPlantillaController::class, 'versionar'])->name('plantillas-documentos.versionar');
    Route::post('plantilla-documento-versiones/{version}/activar', [DocumentoPlantillaController::class, 'activar'])->name('plantillas-documentos.activar');
    Route::post('plantilla-documento-versiones/{version}/retirar', [DocumentoPlantillaController::class, 'retirar'])->name('plantillas-documentos.retirar');
    Route::get('comunicaciones/notificaciones', [\App\Http\Controllers\NotificationTemplateController::class, 'index'])->name('notificaciones.index');
    Route::post('comunicaciones/notificaciones', [\App\Http\Controllers\NotificationTemplateController::class, 'store'])->name('notificaciones.store');
    Route::put('comunicaciones/notificaciones/{template}/versiones/{version}', [\App\Http\Controllers\NotificationTemplateController::class, 'update'])->name('notificaciones.update');
    Route::post('comunicaciones/notificaciones/{template}/versiones/{version}/duplicar', [\App\Http\Controllers\NotificationTemplateController::class, 'duplicate'])->name('notificaciones.duplicate');
    Route::post('comunicaciones/notificaciones/versiones/{version}/activar', [\App\Http\Controllers\NotificationTemplateController::class, 'activate'])->name('notificaciones.activate');
    Route::post('comunicaciones/notificaciones/versiones/{version}/retirar', [\App\Http\Controllers\NotificationTemplateController::class, 'retire'])->name('notificaciones.retire');
    Route::get('comunicaciones/notificaciones/versiones/{version}/previsualizar', [\App\Http\Controllers\NotificationTemplateController::class, 'preview'])->middleware('throttle:document-preview')->name('notificaciones.preview');
    Route::post('comunicaciones/notificaciones/previsualizar', [\App\Http\Controllers\NotificationTemplateController::class, 'previewDraft'])->middleware('throttle:document-preview')->name('notificaciones.preview-draft');
    Route::get('comunicaciones/notificaciones/sistema/{key}/previsualizar', [\App\Http\Controllers\NotificationTemplateController::class, 'previewSystemMail'])->middleware('throttle:document-preview')->name('notificaciones.system.preview');
    Route::post('plantillas-documentos/previsualizar-html', [DocumentoPlantillaController::class, 'previewDraft'])->middleware('throttle:document-preview')->name('plantillas-documentos.preview-html-draft');
    Route::get('plantilla-documento-versiones/{version}/previsualizar', [DocumentoPlantillaController::class, 'preview'])->name('plantillas-documentos.preview');

    Route::post('clientes/{cliente}/documentos-generados', [DocumentoGeneradoController::class, 'store'])->name('documentos-generados.store');
    Route::get('clientes/{cliente}/documentos-generados/existente', [DocumentoGeneradoController::class, 'existing'])->name('documentos-generados.existing');
    Route::get('documentos-generados/{documento}/estado', [DocumentoGeneradoController::class, 'status'])->name('documentos-generados.status');
    Route::get('documentos-generados/{documento}/ver', [DocumentoGeneradoController::class, 'view'])->name('documentos-generados.view');
    Route::get('documentos-generados/{documento}/descargar', [DocumentoGeneradoController::class, 'download'])->name('documentos-generados.download');

    Route::get('/codigos-postales/sugerencias', [CodigoPostalController::class, 'sugerencias'])->name('codigos-postales.sugerencias');
    Route::get('/codigos-postales/buscar', [CodigoPostalController::class, 'buscar'])->name('codigos-postales.buscar');
    Route::get('/geocoding/search', [GeocodingController::class, 'search'])->name('geocoding.search');

    Route::get('/sakai', function () {
        return Inertia::render('Sakai');
    })->name('sakai');

    Route::get('/componentes', function () {
        return Inertia::render('Componentes');
    })->name('componentes');

    Route::get('/teams/{team}/responsables', [TeamController::class, 'responsables'])->name('teams.responsables.index');
    Route::get('/teams/{team}', [TeamController::class, 'show'])->name('teams.show');
    Route::put('/teams/{team}/responsible', [\App\Http\Controllers\TeamResponsibleController::class, 'update'])->name('teams.responsible.update');
    Route::post('/teams', [TeamController::class, 'store'])->name('teams.store');
    Route::put('/current-sucursal', [CurrentSucursalController::class, 'update'])->name('current-sucursal.update');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('/', function () {
            return Inertia::render('Admin/Dashboard');
        })->middleware('permission:access admin')->name('dashboard');

        Route::get('users/opciones', [UserController::class, 'options'])->name('users.options');
        Route::get('users/activity', [UserController::class, 'usersActivity'])->name('users.activity');
        Route::get('users/activity/export', [UserController::class, 'exportActivity'])->name('users.activity.export');
        Route::post('users/{user}/invitation', [UserController::class, 'resendInvitation'])->name('users.invitation.resend');
        Route::resource('users', UserController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('configuracion-empresa', [EmpresaConfiguracionController::class, 'index'])->name('configuracion-empresa.index');
        Route::post('configuracion-empresa/expediente', [EmpresaConfiguracionController::class, 'publicar'])->name('configuracion-empresa.expediente');
        Route::put('configuracion-empresa', [EmpresaConfiguracionController::class, 'update'])->name('configuracion-empresa.update');
        Route::resource('sucursales', SucursalController::class)
            ->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['sucursales' => 'sucursal']);
        Route::put('sucursales/{sucursal}/folios', [\App\Http\Controllers\Admin\SucursalFolioController::class, 'update'])->name('sucursales.folios.update');
        Route::resource('teams', AdminTeamController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::get('menubar-items/catalogo', [MenubarItemController::class, 'catalogo'])->name('menubar-items.catalogo');
        Route::post('menubar-items/previsualizacion', [MenubarItemController::class, 'previsualizacion'])->name('menubar-items.previsualizacion');
        Route::get('menubar-items/routes', [MenubarItemController::class, 'availableRoutes'])->name('menubar-items.available-routes');
        Route::delete('menubar-items/{menubar_item}/pantalla', [MenubarItemController::class, 'quitarPantalla'])->name('menubar-items.quitar-pantalla');
        Route::resource('menubar-items', MenubarItemController::class);
        Route::resource('roles', RoleController::class);
    });
});
