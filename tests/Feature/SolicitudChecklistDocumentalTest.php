<?php

use App\Enums\ActivityEvent;
use App\Models\Cliente;
use App\Models\RegimenFiscal;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\FechaEmpresa;
use App\Services\OriginacionPoliticaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    config(['app.key' => 'base64:'.base64_encode(str_repeat('c', 32)), 'originacion.aprobaciones_habilitadas' => true]);
    activarEmpresaPrueba();
    Storage::fake('local');
    $admin = actingAsSuperAdmin();
    $this->admin = $admin;
    $this->cliente = Cliente::factory()->create(['sucursal_id' => $admin->current_sucursal_id]);
    $regimen = RegimenFiscal::create(['clave' => '612', 'descripcion' => 'Régimen sintético', 'fisica' => true,
        'moral' => false, 'fecha_inicio_vigencia' => '2020-01-01', 'fecha_fin_vigencia' => '2099-12-31']);
    $this->cliente->datosFiscales()->create(['tipo_persona' => 'fisica', 'regimen_fiscal_id' => $regimen->id,
        'curp' => 'GODE561231HDFRRN09', 'rfc' => 'GODE561231GR8', 'razon_social' => 'Persona sintética']);
    $producto = solicitudProducto($admin->id);
    $this->producto = $producto;
    $this->politica = app(OriginacionPoliticaService::class)->crear($producto, [
        ...politicaSolicitudDatos(), 'documentos' => ['ine', 'comprobante_domicilio', 'adicional'],
    ], $admin);
    $this->actingAs($admin)->post(route('solicitudes.store'), solicitudDatos($this->cliente, $producto))->assertSessionHasNoErrors();
    $this->solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $this->solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();
    $this->revision = $this->solicitud->revisiones()->sole();
    $this->ine = app(\App\Services\ClienteDocumentoService::class)->upload($this->cliente, ['tipo' => 'ine'], pdfChecklist('ine.pdf'));
    foreach (['operador', 'lector', 'sinAcceso'] as $perfil) {
        $usuario = User::factory()->create([
            'current_team_id' => $admin->current_team_id,
            'current_sucursal_id' => $admin->current_sucursal_id,
            'sucursal_principal_id' => $admin->current_sucursal_id,
        ]);
        $admin->currentTeam->users()->attach($usuario);
        $usuario->sucursales()->attach($admin->current_sucursal_id);
        $permisos = match ($perfil) {
            'operador' => ['read clientes', 'read solicitudes', 'update clientes',
                'read evaluacion-solicitudes', 'create evaluacion-solicitudes', 'read cumplimiento', 'create cumplimiento'],
            'lector' => ['read clientes', 'read solicitudes'],
            'sinAcceso' => ['read clientes'],
        };
        grantTeamPermissions($usuario, $admin->currentTeam, $permisos);
        $this->{$perfil} = $usuario;
    }
});

function pdfChecklist(string $nombre): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nombre, "%PDF-1.4\nSintético\n%%EOF");
}

function requisitoChecklist($response, string $clave): array
{
    return collect($response->viewData('page')['props']['aprobacion']['requisitos'])->firstWhere('clave', $clave);
}

function expedienteChecklist($solicitud, $revision, $cliente, string $tipo, $documento = null, bool $cargaPendiente = false): string
{
    return route('clientes.expediente.show', [
        ...\App\Services\SolicitudDocumentoService::parametrosExpediente($solicitud, $revision, $cliente, $tipo, $documento),
        ...($cargaPendiente ? ['carga' => 'pendiente'] : []),
    ]);
}

test('el expediente completo recibe el requisito exacto y muestra vigencias sin registrar una lectura de archivo', function () {
    $hoy = app(FechaEmpresa::class)->hoy();
    $this->ine->update(['vence_en' => $hoy->addMonthsNoOverflow(3)->toDateString()]);
    $otro = app(\App\Services\ClienteDocumentoService::class)->upload($this->cliente,
        ['tipo' => 'comprobante_domicilio', 'vence_en' => $hoy->subDay()->toDateString()], pdfChecklist('domicilio.pdf'));
    $actividades = Activity::count();
    $url = expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine);
    $this->actingAs($this->operador)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Clientes/Expediente')->where('pestanaInicial', 'documentos')
        ->where('documentoSolicitud.documento.id', $this->ine->id)
        ->where('documentoSolicitud.accion', 'revisar')
        ->where('documentoSolicitud.expediente_url', route('clientes.expediente.show', ['cliente' => $this->cliente, 'pestana' => 'documentos', 'solicitud' => $this->solicitud]))
        ->has('cliente.documentos', 2)
        ->where('cliente.documentos', fn ($items) => collect($items)->firstWhere('id', $this->ine->id)['archivo_disponible']
            && ! collect($items)->firstWhere('id', $this->ine->id)['fecha_vencida']
            && collect($items)->firstWhere('id', $otro->id)['fecha_vencida']));
    expect(Activity::count())->toBe($actividades);
    $this->actingAs($this->lector)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('can.update', false)->where('documentoSolicitud.accion', null)
        ->where('documentoSolicitud.carga_url', null)->where('documentoSolicitud.revision_url', null));
    $this->actingAs($this->sinAcceso)->get($url)->assertForbidden();
});

test('los parámetros de navegación inválidos no resuelven otro contexto', function (array $cambios) {
    $parametros = \App\Services\SolicitudDocumentoService::parametrosExpediente(
        $this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine);
    $this->actingAs($this->operador)->get(route('clientes.expediente.show', [...$parametros, ...$cambios]))->assertNotFound();
})->with([
    'revisión inexistente' => [['revision' => 99999]],
    'revisión no escalar' => [['revision' => ['1']]],
    'solicitud inexistente' => [['solicitud' => 99999]],
    'tipo no escalar' => [['tipo' => ['ine']]],
    'tipo no requerido' => [['tipo' => 'constancia_fiscal']],
    'documento de otro tipo' => [['tipo' => 'comprobante_domicilio']],
    'documento inexistente' => [['documento' => 99999]],
]);

test('la ruta del expediente conserva el aislamiento entre cliente solicitud y documento', function () {
    $otro = Cliente::factory()->create(['sucursal_id' => $this->cliente->sucursal_id]);
    $ajeno = $otro->documentos()->create($this->ine->getAttributes());
    $this->actingAs($this->operador)->get(expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'ine', $ajeno))->assertNotFound();
    $this->get(expedienteChecklist($this->solicitud, $this->revision, $otro, 'ine', $ajeno))->assertNotFound();
});

test('el comprobante recibido se revisa y al validarlo con tres meses de vigencia deja de estar pendiente', function (string $perfil) {
    $actor = $perfil === 'superadmin' ? $this->admin : $this->operador;
    $vence = app(\App\Services\FechaEmpresa::class)->hoy()->addMonthsNoOverflow(3)->toDateString();
    $this->actingAs($actor)->post(route('clientes.documentos.store', $this->cliente), [
        'tipo' => 'comprobante_domicilio', 'archivo' => pdfChecklist('comprobante-vigente.pdf'), 'vence_en' => $vence,
    ])->assertSessionHasNoErrors();
    $documento = $this->cliente->documentos()->where('tipo', 'comprobante_domicilio')->where('es_actual', true)->sole();
    $detalle = route('solicitudes.show', $this->solicitud);
    $respuesta = $this->get($detalle)->assertOk();
    expect(requisitoChecklist($respuesta, 'documento_comprobante_domicilio')['accion']['etiqueta'])
        ->toBe('Revisar comprobante de domicilio');
    $accion = requisitoChecklist($respuesta, 'documento_comprobante_domicilio')['accion'];
    $this->get(route($accion['ruta'], $accion['parametros']))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.accion', 'revisar'));
    $this->patch(route('clientes.documentos.estado.update', [$this->cliente, $documento]), ['estado' => 'validado'])
        ->assertSessionHasNoErrors();
    $this->get(route('clientes.documentos.view', [$this->cliente, $documento]))->assertOk();
    $respuesta = $this->get($detalle)->assertOk();
    expect(requisitoChecklist($respuesta, 'documento_comprobante_domicilio'))
        ->toHaveKey('cumplido', true)->not->toHaveKey('accion');
    expect($documento->fresh()->vence_en->toDateString())->toBe($vence);
    $actividades = Activity::where('event', ActivityEvent::ClientDocumentStatusUpdated->value)
        ->where('properties->related->id', $documento->id)->get();
    expect($actividades)->toHaveCount(1)
        ->and($actividades->first()->causer_id)->toBe($actor->id)
        ->and($actividades->first()->properties->get('state'))->toBe('validado');
})->with(['operador', 'superadmin']);

test('carga y revisa distintos requisitos, vuelve al folio y registra ambos dictámenes una vez', function () {
    $detalle = route('solicitudes.show', $this->solicitud);
    $volver = route('solicitudes.show', ['solicitud' => $this->solicitud, 'enfocar' => 'requisitos']);
    $this->actingAs($this->operador);
    $respuesta = $this->get($detalle)->assertOk();
    $accionIne = requisitoChecklist($respuesta, 'documento_ine')['accion'];
    $accionDomicilio = requisitoChecklist($respuesta, 'documento_comprobante_domicilio')['accion'];
    expect($accionIne['etiqueta'])->toBe('Revisar identificación')
        ->and($accionDomicilio['etiqueta'])->toBe('Cargar comprobante de domicilio')
        ->and(requisitoChecklist($respuesta, 'documento_adicional')['accion']['etiqueta'])->toBe('Cargar documento adicional');
    $urlIne = route($accionIne['ruta'], $accionIne['parametros']);
    $urlDomicilio = route($accionDomicilio['ruta'], $accionDomicilio['parametros']);
    $gestionIne = route('solicitudes.documentos.estado.update', [$this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine]);
    $gestionDomicilio = route('solicitudes.documentos.store', [$this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio']);
    $this->get($urlIne)->assertInertia(fn (Assert $page) => $page->component('Clientes/Expediente')
        ->where('documentoSolicitud.documento.id', $this->ine->id)
        ->where('documentoSolicitud.accion', 'revisar')->where('documentoSolicitud.volver_url', $volver));
    $this->get(route('clientes.documentos.view', [$this->cliente, $this->ine]))->assertOk();
    $this->from($urlIne)->patch($gestionIne, [
        'estado' => 'validado',
    ])->assertSessionHasNoErrors()->assertRedirect($urlIne);

    $this->get($urlDomicilio)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento', null)
        ->where('documentoSolicitud.accion', 'cargar'));
    $carga = ['accion_documental' => 'cargar', 'tipo' => 'comprobante_domicilio', 'archivo' => pdfChecklist('domicilio.pdf')];
    $respuesta = $this->from($urlDomicilio)->post($gestionDomicilio, $carga)->assertSessionHasNoErrors();
    $comprobante = $this->cliente->documentos()->where('tipo', 'comprobante_domicilio')->sole();
    $urlVersion = expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $comprobante);
    $respuesta->assertRedirect($urlVersion);
    $this->get($urlDomicilio)->assertRedirect($urlVersion);
    $this->get($urlVersion)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento.id', $comprobante->id)
        ->where('documentoSolicitud.accion', 'revisar'));
    $this->followingRedirects()->from($urlDomicilio)
        ->post($gestionDomicilio, [...$carga, 'archivo' => pdfChecklist('otra-carga.pdf')])
        ->assertInertia(fn (Assert $page) => $page
            ->where('documentoSolicitud.documento.id', $comprobante->id)
            ->where('errors.archivo', 'El requisito documental cambió. Vuelve a la solicitud para consultar el pendiente actualizado.'));
    expect($comprobante->fresh()->es_actual)->toBeTrue();
    $this->from($urlVersion)->patch(route('solicitudes.documentos.estado.update', [$this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $comprobante]), [
        'estado' => 'validado',
    ])->assertSessionHasNoErrors();

    $respuesta = $this->get($volver)->assertInertia(fn (Assert $page) => $page->component('Solicitudes/Show')
        ->where('solicitud.folio', $this->solicitud->folio)->where('enfocar', 'requisitos'));
    foreach (['documento_ine', 'documento_comprobante_domicilio'] as $clave) {
        expect(requisitoChecklist($respuesta, $clave))->toHaveKey('cumplido', true)->not->toHaveKey('accion');
    }
    $this->post(route('solicitudes.dictaminar', $this->solicitud), solicitudDictamenDatos(1))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $this->solicitud), [
        ...solicitudDictamenDatos(2, 'pld'), 'resultado' => 'sin_observaciones', 'nivel_riesgo' => 'bajo',
    ])->assertSessionHasNoErrors();
    $respuesta = $this->get($volver)->assertOk();
    expect(requisitoChecklist($respuesta, 'evaluacion_vigente')['cumplido'])->toBeTrue()
        ->and(requisitoChecklist($respuesta, 'pld_vigente')['cumplido'])->toBeTrue();

    foreach ([[ActivityEvent::ClientDocumentViewed, $this->ine], [ActivityEvent::ClientDocumentStatusUpdated, $this->ine],
        [ActivityEvent::ClientDocumentReceived, $comprobante]] as [$evento, $documento]) {
        $actividad = Activity::where('event', $evento->value)->where('causer_id', $this->operador->id)
            ->where('properties->related->id', $documento->id)->sole();
        expect($actividad->subject_id)->toBe($this->cliente->id)
            ->and($actividad->properties->get('related'))->toBe(['type' => 'cliente_documento', 'id' => $documento->id]);
    }
    $this->post(route('clientes.documentos.store', $this->cliente), [
        'tipo' => 'ine', 'archivo' => pdfChecklist('ine-nueva.pdf'),
    ])->assertSessionHasNoErrors();
    $respuesta = $this->get($volver)->assertOk();
    expect(requisitoChecklist($respuesta, 'evaluacion_vigente')['cumplido'])->toBeFalse()
        ->and(requisitoChecklist($respuesta, 'pld_vigente')['cumplido'])->toBeFalse()
        ->and($this->solicitud->dictamenes()->pluck('tipo')->sort()->values()->all())->toBe(['evaluacion', 'pld']);
    $previos = $this->solicitud->dictamenes()->get()->mapWithKeys(fn ($item) => [$item->id => $item->contenido]);

    // Brief capture renews both assessments over the replaced evidence without retyping methodology or sources.
    $version = $this->solicitud->fresh()->lock_version;
    $this->post(route('solicitudes.dictaminar', $this->solicitud), [
        'lock_version' => $version, 'tipo_dictamen' => 'evaluacion', 'resultado' => 'favorable', 'fundamento' => '',
    ])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $this->solicitud), [
        'lock_version' => $version + 1, 'tipo_dictamen' => 'pld', 'resultado' => 'sin_observaciones', 'nivel_riesgo' => 'bajo',
    ])->assertSessionHasNoErrors();
    $respuesta = $this->get($volver)->assertOk();
    expect(requisitoChecklist($respuesta, 'evaluacion_vigente')['cumplido'])->toBeTrue()
        ->and(requisitoChecklist($respuesta, 'pld_vigente')['cumplido'])->toBeTrue();
    foreach ($previos as $id => $contenido) {
        expect(\App\Models\SolicitudDictamen::findOrFail($id)->contenido)->toBe($contenido)
            ->and($contenido['fundamento'])->toBe(solicitudDictamenDatos(1)['fundamento']);
    }
});

test('el lector solo consulta y los vínculos ajenos no exponen documentos', function () {
    $url = route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine]);
    $respuesta = $this->actingAs($this->lector)->get(route('solicitudes.show', $this->solicitud))->assertOk();
    expect(requisitoChecklist($respuesta, 'documento_ine')['accion']['etiqueta'])->toBe('Ver identificación')
        ->and(requisitoChecklist($respuesta, 'documento_comprobante_domicilio'))->not->toHaveKey('accion');
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento.id', $this->ine->id)
        ->where('documentoSolicitud.accion', null)->where('documentoSolicitud.carga_url', null));
    $this->get(route('clientes.documentos.view', [$this->cliente, $this->ine]))->assertOk();
    $this->patch($url, ['estado' => 'validado'])->assertForbidden();
    $this->post(route('solicitudes.documentos.store', [$this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio']), [
        'tipo' => 'comprobante_domicilio', 'archivo' => pdfChecklist('domicilio.pdf'), 'accion_documental' => 'cargar',
    ])->assertForbidden();
    $this->actingAs($this->sinAcceso)->get($url)->assertForbidden();

    $otro = Cliente::factory()->create(['sucursal_id' => $this->cliente->sucursal_id]);
    $ajeno = $otro->documentos()->create($this->ine->getAttributes());
    $this->actingAs($this->operador)->get(route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'ine', $ajeno]))->assertNotFound();
    $this->get(route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $otro, 'ine', $ajeno]))->assertNotFound();
    $this->get(route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $this->ine]))->assertNotFound();
    $this->get(route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'constancia_fiscal']))->assertNotFound();
});

test('sustituye un rechazo y la revisión concurrente conserva exactamente la versión enlazada', function () {
    $this->actingAs($this->operador);
    $urlAnterior = route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine]);
    $this->get($urlAnterior)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.accion', 'revisar'));
    $this->patch($urlAnterior, ['estado' => 'rechazado', 'motivo_rechazo' => 'La copia sintética no se puede leer.'])->assertSessionHasNoErrors();
    $respuesta = $this->get(route('solicitudes.show', $this->solicitud))->assertOk();
    expect(requisitoChecklist($respuesta, 'documento_ine')['accion']['etiqueta'])->toBe('Sustituir identificación');
    $this->from($urlAnterior)->post($urlAnterior, ['tipo' => 'ine', 'accion_documental' => 'sustituir',
        'archivo' => pdfChecklist('ine-v2.pdf')])->assertSessionHasNoErrors()
        ->assertRedirect(expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'ine',
            $this->cliente->documentos()->where('es_actual', true)->sole()));
    $nueva = $this->cliente->documentos()->where('es_actual', true)->sole();
    $this->from($urlAnterior)->patch($urlAnterior, ['estado' => 'validado'])
        ->assertSessionHasErrors(['estado' => 'Esta versión fue sustituida y solo está disponible para consulta.']);
    $this->get($urlAnterior)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.historico', true)
        ->where('documentoSolicitud.documento.id', $this->ine->id)->where('documentoSolicitud.accion', null));
    expect($this->ine->fresh()->estado->value)->toBe('rechazado')->and($nueva->fresh()->estado->value)->toBe('recibido');
});

test('ofrece sustituir un documento validado cuya fecha de vigencia venció', function () {
    $this->ine->update(['estado' => 'validado', 'vence_en' => '2000-01-01']);
    $respuesta = $this->actingAs($this->operador)->get(route('solicitudes.show', $this->solicitud))->assertOk();
    $requisito = requisitoChecklist($respuesta, 'documento_ine');
    expect($requisito['cumplido'])->toBeFalse()
        ->and($requisito['accion']['etiqueta'])->toBe('Sustituir identificación');
    $this->get(route($requisito['accion']['ruta'], $requisito['accion']['parametros']))
        ->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento.id', $this->ine->id)
            ->where('documentoSolicitud.fecha_vencida', true)->where('documentoSolicitud.accion', 'sustituir'));
});

test('sustituye un vencido con fecha civil o ISO sin perder historia ni duplicar auditoría', function (string $entrada, string $ruta) {
    $this->ine->update(['estado' => 'validado', 'vence_en' => '2000-01-01']);
    $anterior = $this->ine->fresh()->getAttributes();
    $archivos = Storage::disk('local')->allFiles();
    $actividades = Activity::count();
    $url = $ruta === 'expediente' ? route('clientes.documentos.store', $this->cliente)
        : route('solicitudes.documentos.store', [$this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine]);
    $this->actingAs($this->operador)->post($url, [
        'tipo' => 'ine', 'reemplaza_documento_id' => $this->ine->id,
        'accion_documental' => 'sustituir', 'archivo' => pdfChecklist('ine-vigente.pdf'), 'vence_en' => $entrada,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $nuevo = $this->cliente->documentos()->where('es_actual', true)->sole();
    expect($nuevo->getRawOriginal('vence_en'))->toBe('2027-03-01')
        ->and($nuevo->toArray()['vence_en'])->toBe('2027-03-01')
        ->and($nuevo->version)->toBe($this->ine->version + 1)
        ->and($nuevo->reemplaza_documento_id)->toBe($this->ine->id)
        ->and($nuevo->estado->value)->toBe('recibido')
        ->and($this->ine->fresh()->es_actual)->toBeFalse()
        ->and($this->ine->fresh()->getAttributes())->toMatchArray(collect($anterior)->except(['es_actual', 'updated_at'])->all())
        ->and(Storage::disk('local')->allFiles())->toHaveCount(count($archivos) + 1)
        ->and(Activity::count())->toBe($actividades + 1);
    Storage::disk('local')->assertExists($anterior['path']);
    Storage::disk('local')->assertExists($nuevo->path);
    $evento = Activity::latest('id')->first();
    expect($evento->event)->toBe(ActivityEvent::ClientDocumentReceived->value)
        ->and($evento->causer_id)->toBe($this->operador->id)
        ->and($evento->subject_id)->toBe($this->cliente->id)
        ->and($evento->properties->get('related')['id'])->toBe($nuevo->id)
        ->and(json_encode($evento->properties))->not->toContain('2027-03-01', 'ine-vigente.pdf', 'vence_en');
})->with(['2027-03-01', '2027-03-01T06:00:00.000Z'])->with(['expediente', 'solicitud']);

test('una revisión archivada conserva la consulta y bloquea formularios abiertos de carga y validación', function () {
    $pendiente = $this->cliente->documentos()->create([
        'tipo' => 'comprobante_domicilio', 'estado' => 'pendiente', 'es_actual' => true, 'version' => 1,
    ]);
    $urlIne = route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine]);
    $urlCarga = route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio']);
    $urlCargaPendiente = $urlCarga.'/'.$pendiente->id;
    $enlaceFaltante = expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $pendiente, true);
    $this->actingAs($this->operador)->get($urlIne)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.revision_url', $urlIne));
    $respuesta = $this->get(route('solicitudes.show', $this->solicitud))->assertOk();
    $accion = requisitoChecklist($respuesta, 'documento_comprobante_domicilio')['accion'];
    expect(route($accion['ruta'], $accion['parametros']))->toBe($enlaceFaltante);
    $this->get($urlCarga)->assertRedirect($enlaceFaltante);
    $this->get($enlaceFaltante)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.carga_url', $urlCargaPendiente));

    $this->actingAs($this->admin)->post(route('solicitudes.resolver', $this->solicitud), [
        'accion' => 'devolver', 'lock_version' => 1, 'responsable_id' => $this->admin->id,
        'motivo' => 'Configurar una nueva política para el caso sintético.',
    ])->assertSessionHasNoErrors();
    $archivosAntes = Storage::disk('local')->allFiles();
    $this->actingAs($this->operador)->from($urlIne)->patch($urlIne, ['estado' => 'validado'])->assertSessionHasErrors('documento');
    $this->from($enlaceFaltante)->post($urlCargaPendiente, [
        'tipo' => 'comprobante_domicilio', 'accion_documental' => 'cargar', 'archivo' => pdfChecklist('carga-obsoleta.pdf'),
    ])->assertSessionHasErrors('documento');
    expect($this->ine->fresh()->estado->value)->toBe('recibido')
        ->and(Storage::disk('local')->allFiles())->toBe($archivosAntes);

    app(OriginacionPoliticaService::class)->crear($this->producto, [
        ...politicaSolicitudDatos(), 'documentos' => ['comprobante_domicilio'], 'version_anterior' => $this->politica->numero,
    ], $this->admin);
    $this->actingAs($this->admin)->post(route('solicitudes.enviar', $this->solicitud), ['lock_version' => 2])->assertSessionHasNoErrors();
    $this->actingAs($this->operador)->get($urlIne)->assertInertia(fn (Assert $page) => $page
        ->where('documentoSolicitud.revision_vigente', false)->where('documentoSolicitud.revision_url', null)
        ->where('documentoSolicitud.documento.id', $this->ine->id));
    $this->from($urlIne)->patch($urlIne, ['estado' => 'validado'])->assertSessionHasErrors('documento');
    $this->post(route('clientes.documentos.store', $this->cliente), [
        'tipo' => 'comprobante_domicilio', 'archivo' => pdfChecklist('domicilio-otra-revision.pdf'),
    ])->assertSessionHasNoErrors();
    expect($pendiente->fresh()->estado->value)->toBe('recibido');
    foreach ([$enlaceFaltante, $urlCarga] as $enlace) {
        $this->get($enlace)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento', null)
            ->where('documentoSolicitud.archivo_disponible', false));
    }
});

test('un enlace abierto para cargar conserva su versión si otra persona la recibe y la sustituye', function () {
    $pendiente = $this->cliente->documentos()->create([
        'tipo' => 'comprobante_domicilio', 'estado' => 'pendiente', 'es_actual' => true, 'version' => 1,
    ]);
    $urlVersion = route('solicitudes.documentos.show', [$this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $pendiente]);
    $url = $urlVersion.'?carga=pendiente';
    $this->actingAs($this->operador)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('documentoSolicitud.documento.id', $pendiente->id)->where('documentoSolicitud.accion', 'cargar'));
    foreach (['primera-copia.pdf', 'segunda-copia.pdf'] as $nombre) {
        $this->post(route('clientes.documentos.store', $this->cliente), [
            'tipo' => 'comprobante_domicilio', 'archivo' => pdfChecklist($nombre),
        ])->assertSessionHasNoErrors();
    }
    $this->get($url)->assertRedirect(expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $pendiente));
    $this->get($urlVersion)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento.id', $pendiente->id)
        ->where('documentoSolicitud.documento.nombre_original', 'primera-copia.pdf')
        ->where('documentoSolicitud.historico', true)->where('documentoSolicitud.accion', null));
    $this->actingAs($this->admin)->post(route('solicitudes.resolver', $this->solicitud), [
        'accion' => 'devolver', 'lock_version' => 1, 'responsable_id' => $this->admin->id,
        'motivo' => 'Verificar la conservación de la evidencia original.',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->operador)->get($urlVersion)->assertInertia(fn (Assert $page) => $page
        ->where('documentoSolicitud.documento.id', $pendiente->id)->where('documentoSolicitud.revision_vigente', false));
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('documentoSolicitud.documento', null));
});

test('la recarga parcial retira acciones obsoletas y conserva el ID documental original', function (string $cambio) {
    $url = expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine).'&documentos_page=2';
    $this->actingAs($this->operador)->get($url)->assertInertia(fn (Assert $page) => $page
        ->where('documentoSolicitud.accion', 'revisar')->where('can.update', true));

    if ($cambio === 'sustitucion') {
        $this->actingAs($this->admin)->post(route('clientes.documentos.store', $this->cliente), [
            'tipo' => 'ine', 'reemplaza_documento_id' => $this->ine->id, 'archivo' => pdfChecklist('ine-nueva.pdf'),
        ])->assertSessionHasNoErrors();
    } elseif ($cambio === 'devolucion') {
        $this->actingAs($this->admin)->post(route('solicitudes.resolver', $this->solicitud), [
            'accion' => 'devolver', 'lock_version' => 1, 'responsable_id' => $this->admin->id,
            'motivo' => 'Verificar la actualización de una consulta abierta.',
        ])->assertSessionHasNoErrors();
    } else {
        setPermissionsTeamId($this->operador->current_team_id);
        $this->operador->revokePermissionTo('update clientes');
        $this->operador->unsetRelation('permissions')->unsetRelation('roles');
    }
    $actividades = Activity::count();
    $documentosAntes = $this->cliente->documentos()->get()->toArray();
    $this->actingAs($this->operador)->get($url, [
        'X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion(),
        'X-Inertia-Partial-Component' => 'Clientes/Expediente',
        'X-Inertia-Partial-Data' => 'documentosGenerados,cliente,documentoSolicitud,can,resumen,auth',
    ])->assertOk()->assertJsonPath('props.documentoSolicitud.documento.id', $this->ine->id)
        ->assertJsonPath('props.documentoSolicitud.accion', null)
        ->assertJsonPath('props.documentoSolicitud.revision_url', null)
        ->assertJsonPath('props.documentoSolicitud.carga_url', null)
        ->assertJsonPath('props.documentoSolicitud.historico', $cambio === 'sustitucion')
        ->assertJsonPath('props.documentoSolicitud.revision_vigente', $cambio !== 'devolucion')
        ->assertJsonPath('props.can.update', $cambio !== 'permiso')
        ->assertJsonPath('props.documentosGenerados.current_page', 2);
    expect(Activity::count())->toBe($actividades)
        ->and($this->cliente->documentos()->get()->toArray())->toBe($documentosAntes);
})->with(['sustitucion', 'devolucion', 'permiso']);

test('fijar el documento de un enlace al faltante conserva la página de documentos finales', function (bool $conPlaceholder) {
    $pendiente = $conPlaceholder ? $this->cliente->documentos()->create([
        'tipo' => 'comprobante_domicilio', 'estado' => 'pendiente', 'es_actual' => true, 'version' => 1,
    ]) : null;
    $url = expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $pendiente, $conPlaceholder).'&documentos_page=2';
    $this->actingAs($this->admin)->post(route('clientes.documentos.store', $this->cliente), [
        'tipo' => 'comprobante_domicilio', 'archivo' => pdfChecklist('domicilio-recibido.pdf'),
    ])->assertSessionHasNoErrors();
    $documento = $this->cliente->documentos()->where('tipo', 'comprobante_domicilio')->sole();
    $destino = expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'comprobante_domicilio', $documento).'&documentos_page=2';
    $this->actingAs($this->operador)->get($url)->assertRedirect($destino);
    $this->get($destino)->assertInertia(fn (Assert $page) => $page
        ->where('documentoSolicitud.documento.id', $documento->id)->where('documentosGenerados.current_page', 2));
})->with([true, false]);

test('la vigencia se serializa como fecha civil en el requisito y en todos los documentos', function (string $zona, ?string $fecha, bool $vencida) {
    $zonaAnterior = date_default_timezone_get();
    try {
        config(['app.timezone' => $zona]);
        date_default_timezone_set($zona);
        \App\Models\EmpresaConfiguracion::query()->update(['zona_horaria' => $zona]);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-02-28 12:00:00', $zona));
        $this->ine->update(['vence_en' => $fecha]);
        expect($this->ine->fresh()->toArray()['vence_en'])->toBe($fecha);
        $actividades = Activity::count();
        $this->actingAs($this->operador)->get(expedienteChecklist($this->solicitud, $this->revision, $this->cliente, 'ine', $this->ine), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => \Inertia\Inertia::getVersion(),
        ])->assertOk()->assertJsonPath('props.documentoSolicitud.documento.vence_en', $fecha)
            ->assertJsonPath('props.cliente.documentos.0.vence_en', $fecha)
            ->assertJsonPath('props.documentoSolicitud.fecha_vencida', $vencida)
            ->assertJsonPath('props.cliente.documentos.0.fecha_vencida', $vencida);
        expect(Activity::count())->toBe($actividades);
    } finally {
        date_default_timezone_set($zonaAnterior);
        $this->travelBack();
    }
})->with(['UTC', 'Asia/Tokyo', 'America/Mexico_City'])->with([
    'vigente todo el día' => ['2027-02-28', false],
    'vencido' => ['2027-02-27', true],
    'sin vencimiento' => [null, false],
]);
