<?php

use App\Models\Cliente;
use App\Models\ClienteConsentimientoSic;
use App\Models\Solicitud;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\OriginacionPoliticaService;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->withoutVite();
    activarEmpresaPrueba();
});

function recorridoDe($test, string $url): array
{
    return $test->get($url)->assertOk()->viewData('page')['props']['recorrido'];
}

/** @return array<string, array> stages keyed by clave */
function etapasRecorrido(array $recorrido): array
{
    return collect($recorrido['etapas'])->keyBy('clave')->all();
}

function estadosRecorrido(array $recorrido): array
{
    return collect($recorrido['etapas'])->mapWithKeys(fn ($e) => [$e['clave'] => $e['estado']])->all();
}

function pistaRecorrido(array $recorrido, string $clave): array
{
    return collect($recorrido['revision']['pistas'])->firstWhere('clave', $clave);
}

/** Request submitted to review with the INE validated and no dictámenes yet. */
function solicitudEnviadaRecorrido($test, bool $conPolitica = true): array
{
    \Illuminate\Support\Facades\Storage::fake('local');
    config(['originacion.aprobaciones_habilitadas' => true]);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $regimen = \App\Models\RegimenFiscal::create(['clave' => '612', 'descripcion' => 'Régimen sintético', 'fisica' => true,
        'moral' => false, 'fecha_inicio_vigencia' => '2020-01-01', 'fecha_fin_vigencia' => '2099-12-31']);
    $cliente->datosFiscales()->create(['tipo_persona' => 'fisica', 'regimen_fiscal_id' => $regimen->id,
        'curp' => 'GODE561231HDFRRN09', 'rfc' => 'GODE561231GR8', 'razon_social' => 'Persona sintética']);
    $version = solicitudProducto($user->id);
    if ($conPolitica) {
        app(OriginacionPoliticaService::class)->crear($version, politicaSolicitudDatos(), $user);
    }
    $cliente->documentos()->create(['tipo' => 'ine', 'version' => 1, 'estado' => 'validado', 'es_actual' => true,
        'disk' => 'local', 'path' => 'prueba/ine.pdf', 'mime_type' => 'application/pdf', 'nombre_original' => 'ine.pdf',
        'tamano_bytes' => 10, 'revisado_en' => now(), 'revisado_por' => $user->id]);
    \Illuminate\Support\Facades\Storage::disk('local')->put('prueba/ine.pdf', 'fixture');
    $test->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, $version))->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $test->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();

    return [$user, $solicitud->fresh(), $cliente, $version];
}

function usuarioRecorrido(User $admin, array $permisos, ?int $sucursalId = null): User
{
    $sucursalId ??= $admin->current_sucursal_id;
    $usuario = User::factory()->create([
        'current_team_id' => $admin->current_team_id,
        'current_sucursal_id' => $sucursalId,
        'sucursal_principal_id' => $sucursalId,
    ]);
    $admin->currentTeam->users()->attach($usuario);
    $usuario->sucursales()->attach($sucursalId);
    grantTeamPermissions($usuario, $admin->currentTeam, $permisos);

    return $usuario;
}

test('la captura nueva y el borrador marcan Solicitud como etapa actual sin destinos pendientes', function () {
    $user = actingAsSuperAdmin();
    $this->actingAs($user);
    $recorrido = recorridoDe($this, route('solicitudes.create'));
    expect(estadosRecorrido($recorrido))->toBe(['solicitud' => 'en_curso', 'revision' => 'pendiente', 'aprobacion' => 'pendiente',
        'formalizacion' => 'pendiente', 'desembolso' => 'pendiente'])
        ->and(collect($recorrido['etapas'])->where('actual', true)->pluck('clave')->all())->toBe(['solicitud'])
        ->and(collect($recorrido['etapas'])->pluck('destino')->filter()->all())->toBe([])
        ->and($recorrido['actual']['estado_label'])->toBe('Nueva solicitud');

    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $version = solicitudProducto($user->id);
    $this->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) str()->uuid()])->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect($recorrido['actual']['accion_principal'])->toBe(['ruta' => 'solicitudes.edit', 'parametros' => ['solicitud' => $solicitud->id], 'etiqueta' => 'Completar captura'])
        ->and(etapasRecorrido($recorrido)['revision']['destino'])->toBeNull();

    $this->put(route('solicitudes.update', $solicitud), [...collect(solicitudDatos($cliente, $version))->except(['cliente_id', 'clave_creacion'])->all(), 'lock_version' => 0])->assertSessionHasNoErrors();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect($recorrido['actual']['accion_principal'])->toBe(['ancla' => 'envio', 'etiqueta' => 'Ir al envío a revisión']);
    $edicion = recorridoDe($this, route('solicitudes.edit', $solicitud));
    expect($edicion['actual']['accion_principal'])->toBeNull()
        ->and(etapasRecorrido($edicion)['solicitud']['destino'])->toBeNull();
});

test('en revisión muestra los frentes paralelos y orienta según el permiso de cada perfil', function () {
    [$admin, $solicitud] = solicitudEnviadaRecorrido($this);
    $detalle = route('solicitudes.show', $solicitud);
    $recorrido = recorridoDe($this, $detalle);
    expect(estadosRecorrido($recorrido))->toMatchArray(['solicitud' => 'completada', 'revision' => 'en_curso', 'aprobacion' => 'pendiente'])
        ->and(etapasRecorrido($recorrido)['revision']['actual'])->toBeTrue()
        ->and(pistaRecorrido($recorrido, 'documentos')['estado'])->toBe('cumplido')
        ->and(pistaRecorrido($recorrido, 'sic')['estado'])->toBe('no_aplica')
        ->and(pistaRecorrido($recorrido, 'evaluacion')['accion'])->toBe(['ancla' => 'evaluacion', 'etiqueta' => 'Registrar evaluación'])
        ->and(pistaRecorrido($recorrido, 'pld')['accion'])->toBe(['ancla' => 'pld', 'etiqueta' => 'Registrar PLD'])
        ->and($recorrido['actual']['accion_principal'])->toBe(['ancla' => 'evaluacion', 'etiqueta' => 'Registrar evaluación'])
        ->and($recorrido['actual']['estado_label'])->toBe('Faltan 2 tareas para aprobar')
        ->and($recorrido['revision'])->not->toHaveKey('numero')
        ->and($recorrido['actual'])->not->toHaveKey('quien_resuelve');

    $lector = usuarioRecorrido($admin, ['read clientes', 'read solicitudes']);
    $this->actingAs($lector);
    $recorrido = recorridoDe($this, $detalle);
    expect($recorrido['actual']['accion_principal'])->toBeNull()
        ->and(collect($recorrido['revision']['pistas'])->every(fn ($p) => ! array_key_exists('quien_resuelve', $p)))->toBeTrue()
        ->and(pistaRecorrido($recorrido, 'evaluacion')['accion'])->toBeNull()
        ->and(etapasRecorrido($recorrido)['revision']['destino'])->toBe(['ancla' => 'requisitos', 'etiqueta' => 'Ver requisitos de la revisión'])
        ->and(etapasRecorrido($recorrido)['aprobacion']['destino'])->toBeNull();

    $consulta = usuarioRecorrido($admin, ['read clientes', 'read solicitudes', 'read evaluacion-solicitudes']);
    $this->actingAs($consulta);
    $recorrido = recorridoDe($this, $detalle);
    expect(pistaRecorrido($recorrido, 'evaluacion')['accion'])->toBe(['ancla' => 'evaluacion', 'etiqueta' => 'Consultar evaluación'])
        ->and(pistaRecorrido($recorrido, 'evaluacion')['tipo_accion'])->toBe('consultar')
        ->and($recorrido['actual']['accion_principal'])->toBeNull();

    $otraSucursal = Sucursal::create(['nombre' => 'Sucursal ajena', 'clave' => 'AJ-'.str()->random(6), 'activa' => true]);
    $ajeno = usuarioRecorrido($admin, ['read clientes', 'read solicitudes', 'read evaluacion-solicitudes', 'create evaluacion-solicitudes'], $otraSucursal->id);
    $this->actingAs($ajeno)->get($detalle)->assertForbidden();
    $ajeno->sucursales()->attach($admin->current_sucursal_id);
    expect(pistaRecorrido(recorridoDe($this, $detalle), 'evaluacion')['tipo_accion'])->toBe('consultar');
});

test('con dictámenes completos la etapa actual es Aprobación y respeta la separación dual', function () {
    [$admin, $solicitud] = prepararSolicitudAprobable($this);
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['revision' => 'completada', 'aprobacion' => 'en_curso'])
        ->and($recorrido['actual']['etapa'])->toBe('aprobacion')
        ->and($recorrido['actual']['accion_principal'])->toBe(['ancla' => 'requisitos', 'etiqueta' => 'Ir a la aprobación']);
});

test('en modalidad dual quien capturó no recibe la acción de aprobar', function () {
    [$admin, $solicitud] = prepararSolicitudAprobable($this, modalidad: 'dual');
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect($recorrido['actual']['accion_principal'])->toBeNull()
        ->and($recorrido['actual']['aviso'])->toBeNull()
        ->and($recorrido['actual']['estado_label'])->toBe('Lista para aprobar');
});

test('la revisión sin política conservada queda bloqueada aunque el producto ya tenga política', function () {
    [$admin, $solicitud, , $version] = solicitudEnviadaRecorrido($this, conPolitica: false);
    app(OriginacionPoliticaService::class)->crear($version, politicaSolicitudDatos(), $admin);
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido)['revision'])->toBe('bloqueada')
        ->and($recorrido['actual']['aviso']['tipo'])->toBe('bloqueo')
        ->and($recorrido['actual']['aviso']['accion']['ruta'])->toBe('originacion-politicas.show')
        ->and($recorrido['actual']['accion_principal'])->toBe(['ancla' => 'resolucion', 'etiqueta' => 'Devolver para corrección'])
        ->and(collect($recorrido['revision']['pistas'])->pluck('estado')->unique()->all())->toBe(['bloqueado']);
});

test('una solicitud aprobada orienta al contrato y la página del contrato no se enlaza a sí misma', function () {
    [$admin, $solicitud] = prepararSolicitudConContrato($this);
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['aprobacion' => 'completada', 'formalizacion' => 'en_curso'])
        ->and($recorrido['actual']['estado_label'])->toBe('Contrato por preparar')
        ->and($recorrido['actual']['accion_principal']['ruta'])->toBe('solicitudes.paquete.show')
        ->and(etapasRecorrido($recorrido)['aprobacion']['detalle'])->toStartWith('Vigente al ');
    $paquete = recorridoDe($this, route('solicitudes.paquete.show', $solicitud));
    expect($paquete['actual']['accion_principal'])->toBeNull()
        ->and(etapasRecorrido($paquete)['formalizacion']['destino'])->toBeNull()
        ->and(etapasRecorrido($paquete)['solicitud']['destino'])->toBe(['ruta' => 'solicitudes.show',
            'parametros' => ['solicitud' => $solicitud->id, 'enfocar' => 'estado'], 'etiqueta' => 'Ver estado de la solicitud']);
});

test('la aprobación vencida bloquea la formalización y se informa una sola vez', function () {
    [$admin, $solicitud] = prepararSolicitudConContrato($this);
    $this->travel(16)->days();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['aprobacion' => 'vencida', 'formalizacion' => 'bloqueada'])
        ->and($recorrido['actual']['aviso']['tipo'])->toBe('vencida')
        ->and($recorrido['actual']['accion_principal'])->toBe(['ancla' => 'resolucion', 'etiqueta' => 'Devolver para nueva revisión']);
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page->missing('aprobacionVencida'));
});

test('la firma recibida y la aceptada distinguen formalización de desembolso', function () {
    [$admin, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect($recorrido['actual']['estado_label'])->toBe('Firma por revisar')
        ->and($recorrido['actual']['accion_principal']['etiqueta'])->toBe('Ir a revisar firma');

    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();
    config(['originacion.qa_habilitado' => true]);
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['formalizacion' => 'completada', 'desembolso' => 'en_curso'])
        ->and(etapasRecorrido($recorrido)['formalizacion']['detalle'])->toBe('Firma aceptada')
        ->and($recorrido['actual']['estado_label'])->toBe('Desembolso pendiente')
        ->and($recorrido['actual']['accion_principal'])->toBe(['ruta' => 'solicitudes.desembolso.create', 'parametros' => ['solicitud' => $solicitud->id], 'etiqueta' => 'Registrar desembolso QA']);
    $desembolso = recorridoDe($this, route('solicitudes.desembolso.create', $solicitud));
    expect($desembolso['actual']['accion_principal'])->toBeNull()
        ->and(etapasRecorrido($desembolso)['desembolso']['destino'])->toBeNull();

    $lector = usuarioRecorrido($admin, ['read clientes', 'read solicitudes']);
    $this->actingAs($lector);
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect($recorrido['actual']['accion_principal'])->toBeNull()
        ->and(etapasRecorrido($recorrido)['formalizacion']['destino'])->toBeNull();
});

test('el desembolso registrado completa el recorrido y enlaza el crédito autorizado', function () {
    [$admin, $solicitud, , , $data] = prepararDesembolsoQa($this);
    $this->post(route('solicitudes.desembolso.store', $solicitud), $data)->assertSessionHasNoErrors();
    $credito = \App\Models\Credito::firstOrFail();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(array_unique(array_values(estadosRecorrido($recorrido))))->toBe(['completada'])
        ->and($recorrido['actual']['estado_label'])->toBe('Desembolso registrado')
        ->and($recorrido['actual']['accion_principal'])->toBe(['ruta' => 'creditos.show', 'parametros' => ['credito' => $credito->id], 'etiqueta' => 'Abrir crédito CR-'.$credito->id]);
});

test('la devolución tras aprobar indica la etapa de origen y el motivo', function () {
    [$admin, $solicitud] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.resolver', $solicitud), ['lock_version' => 4, 'accion' => 'devolver',
        'motivo' => 'Actualizar condiciones para nueva revisión.', 'responsable_id' => $admin->id])->assertSessionHasNoErrors();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido)['solicitud'])->toBe('devuelta')
        ->and($recorrido['actual']['aviso']['tipo'])->toBe('devolucion')
        ->and($recorrido['actual']['aviso']['texto'])->toStartWith('Devuelta desde Aprobación')
        ->and($recorrido['actual']['aviso']['accion'])->toBe(['ancla' => 'resoluciones', 'etiqueta' => 'Consultar motivo'])
        ->and($recorrido['actual']['accion_principal']['etiqueta'])->toBe('Ir a corregir la captura')
        ->and(etapasRecorrido($recorrido)['aprobacion']['detalle'])->toBe('Devuelta desde aquí');
});

test('rechazo y cancelación cierran la etapa en la que se detuvo la solicitud', function () {
    [$admin, $solicitud] = solicitudEnviadaRecorrido($this);
    $this->post(route('solicitudes.resolver', $solicitud), ['lock_version' => 1, 'accion' => 'rechazar',
        'motivo' => 'No cumple con la política sintética.'])->assertSessionHasNoErrors();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['solicitud' => 'completada', 'revision' => 'cerrada', 'aprobacion' => 'pendiente'])
        ->and($recorrido['actual']['aviso']['tipo'])->toBe('cierre')
        ->and($recorrido['actual']['accion_principal'])->toBeNull()
        ->and(etapasRecorrido($recorrido)['revision']['destino']['ancla'])->toBe('resoluciones');
});

test('la cancelación después de aprobar cierra Formalización y firma', function () {
    [$admin, $solicitud] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.resolver', $solicitud), ['lock_version' => 4, 'accion' => 'cancelar',
        'motivo' => 'Cliente desiste de la operación sintética.'])->assertSessionHasNoErrors();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['aprobacion' => 'completada', 'formalizacion' => 'cerrada', 'desembolso' => 'pendiente'])
        ->and($recorrido['actual']['aviso']['texto'])->toStartWith('Cancelada en Formalización y firma');
});

test('el detalle solo acepta secciones conocidas para enfocar y consultar no registra actividad', function () {
    [$admin, $solicitud] = solicitudEnviadaRecorrido($this);
    $antes = Activity::count();
    $this->get(route('solicitudes.show', ['solicitud' => $solicitud, 'enfocar' => 'evaluacion']))
        ->assertInertia(fn (Assert $page) => $page->where('enfocar', 'evaluacion')->has('recorrido.etapas', 5));
    $this->get(route('solicitudes.show', ['solicitud' => $solicitud, 'enfocar' => 'javascript:alert(1)']))
        ->assertInertia(fn (Assert $page) => $page->where('enfocar', null));
    expect(Activity::count())->toBe($antes);
});

test('SIC requerido ofrece consentimiento o consulta de la revisión exacta y preselecciona solo revisiones del cliente', function () {
    [$admin, $solicitud, $cliente, $version] = solicitudEnviadaRecorrido($this, conPolitica: false);
    app(OriginacionPoliticaService::class)->crear($version, politicaSolicitudDatos(sic: 'requerido'), $admin);
    $this->post(route('solicitudes.resolver', $solicitud), ['lock_version' => 1, 'accion' => 'devolver',
        'motivo' => 'Incorporar la política con SIC requerido.', 'responsable_id' => $admin->id])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 2])->assertSessionHasNoErrors();
    $revision = $solicitud->revisiones()->latest('numero')->firstOrFail();
    $detalle = route('solicitudes.show', $solicitud);
    $sic = pistaRecorrido(recorridoDe($this, $detalle), 'sic');
    expect($sic['estado'])->toBe('pendiente')
        ->and($sic['accion'])->toBe(['ruta' => 'clientes.expediente.show',
            'parametros' => ['cliente' => $cliente->id, 'pestana' => 'consentimientos', 'solicitud' => $solicitud->id], 'etiqueta' => 'Registrar consentimiento SIC']);
    $this->get(route($sic['accion']['ruta'], $sic['accion']['parametros']))->assertInertia(fn (Assert $page) => $page
        ->where('pestanaInicial', 'consentimientos')->where('volverSolicitud.url', route('solicitudes.show', ['solicitud' => $solicitud, 'enfocar' => 'requisitos'])));
    $otroCliente = Cliente::factory()->create(['sucursal_id' => $admin->current_sucursal_id]);
    $this->get(route('clientes.expediente.show', ['cliente' => $otroCliente->id, 'pestana' => 'nada', 'solicitud' => $solicitud->id]))
        ->assertInertia(fn (Assert $page) => $page->where('pestanaInicial', null)->where('volverSolicitud', null));

    ClienteConsentimientoSic::create(['cliente_id' => $cliente->id, 'medio' => 'firma_autografa', 'otorgado_en' => now()->subDay(),
        'registrado_por' => $admin->id, 'evidencia_disk' => 'local', 'evidencia_path' => 'qa/consentimiento.pdf',
        'evidencia_nombre_original' => 'consentimiento.pdf', 'evidencia_mime_type' => 'application/pdf', 'evidencia_tamano_bytes' => 10]);
    $sic = pistaRecorrido(recorridoDe($this, $detalle), 'sic');
    expect($sic['accion'])->toBe(['ruta' => 'circulo-credito.create',
        'parametros' => ['cliente' => $cliente->id, 'solicitud_revision_id' => $revision->id], 'etiqueta' => 'Consultar SIC']);
    $this->get(route($sic['accion']['ruta'], $sic['accion']['parametros']))->assertInertia(fn (Assert $page) => $page->where('revisionInicial', $revision->id));
    $anterior = $solicitud->revisiones()->where('numero', 1)->firstOrFail();
    $this->get(route('circulo-credito.create', ['cliente' => $cliente->id, 'solicitud_revision_id' => $anterior->id]))
        ->assertInertia(fn (Assert $page) => $page->where('revisionInicial', null));
});

test('un dictamen adverso bloquea la revisión y orienta a devolver o rechazar en lugar de registrar otro', function () {
    [$admin, $solicitud] = solicitudEnviadaRecorrido($this);
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos(1), 'resultado' => 'desfavorable'])->assertSessionHasNoErrors();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido)['revision'])->toBe('bloqueada')
        ->and(pistaRecorrido($recorrido, 'evaluacion')['estado'])->toBe('bloqueado')
        ->and(pistaRecorrido($recorrido, 'evaluacion')['accion'])->toBe(['ancla' => 'resolucion', 'etiqueta' => 'Devolver o rechazar'])
        ->and(pistaRecorrido($recorrido, 'evaluacion'))->not->toHaveKey('adverso')
        ->and($recorrido['actual']['aviso']['texto'])->toContain('La evaluación fue desfavorable')
        ->and($recorrido['actual']['accion_principal'])->toBe(['ancla' => 'resolucion', 'etiqueta' => 'Devolver o rechazar']);

    $lector = usuarioRecorrido($admin, ['read clientes', 'read solicitudes']);
    $this->actingAs($lector);
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect($recorrido['actual']['accion_principal'])->toBeNull()
        ->and($recorrido['actual'])->not->toHaveKey('quien_resuelve');
});

test('con la aprobación vencida tras formalizar el desembolso queda bloqueado y sin enlace', function () {
    [$admin, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();
    $this->travel(16)->days();
    $recorrido = recorridoDe($this, route('solicitudes.show', $solicitud));
    expect(estadosRecorrido($recorrido))->toMatchArray(['aprobacion' => 'vencida', 'formalizacion' => 'completada', 'desembolso' => 'bloqueada'])
        ->and(etapasRecorrido($recorrido)['desembolso']['destino'])->toBeNull()
        ->and($recorrido['actual']['aviso']['texto'])->toContain('firma aceptada');
});
