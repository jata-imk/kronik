<?php

use App\Enums\SolicitudEstado;
use App\Models\Cliente;
use App\Models\Solicitud;
use App\Models\SolicitudRevision;
use App\Models\Sucursal;
use App\Services\FechaEmpresa;
use App\Services\ProductoVersionService;
use Database\Seeders\ModulesAndPermissionsSeeder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    activarEmpresaPrueba();
});

test('desembolso QA crea un crédito calendario y movimiento inmutables sin duplicados', function () {
    [$user, $solicitud, $paquete, , $data] = prepararDesembolsoQa($this);
    $route = route('solicitudes.desembolso.store', $solicitud);
    $this->get(route('solicitudes.desembolso.create', $solicitud))->assertInertia(fn (Assert $page) => $page->where('preparacion.permitido', true));
    $this->post($route, $data)->assertSessionHasNoErrors();
    $this->post($route, $data)->assertSessionHasNoErrors();
    $credito = \App\Models\Credito::firstOrFail();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Desembolsada)
        ->and($credito->cronogramas()->first()->snapshot)->toBe($paquete->snapshot['tabla'])
        ->and($credito->capital_inicial)->toBe($paquete->snapshot['tabla']['escenario']['saldo_financiado']);
    foreach (['creditos', 'credito_desembolsos', 'credito_cronogramas', 'credito_movimientos'] as $table) {
        $this->assertDatabaseCount($table, 1);
    }
    $this->post($route, [...$data, 'importe' => '9999'])->assertSessionHasErrors('desembolso');
    $this->post($route, [...$data, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasErrors('desembolso');
    foreach ([$credito, $credito->desembolso, $credito->cronogramas()->first(), $credito->movimientos()->first()] as $registro) {
        expect(fn () => $registro->delete())->toThrow(ValidationException::class);
        expect(fn () => $registro->update(['created_at' => now()->subDay()]))->toThrow(ValidationException::class);
    }
    expect(\Illuminate\Support\Facades\DB::table('credito_desembolsos')->value('referencia'))->not->toContain($data['referencia']);
    $this->get(route('creditos.show', $credito))->assertInertia(fn (Assert $page) => $page
        ->component('Creditos/Show')->missing('credito.condiciones')->missing('desembolso.payload_hash')->where('desembolso.referencia', $data['referencia']));
    $this->get(route('creditos.index'))->assertInertia(fn (Assert $page) => $page->where('creditos.total', 1));
    $this->get(route('solicitudes.desembolso.create', $solicitud))->assertRedirect(route('creditos.show', $credito));
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'cancelar', 'lock_version' => 8, 'motivo' => 'Intento inválido posterior al desembolso.'])->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => 8, 'motivo' => 'Intento inválido posterior al desembolso.', 'responsable_id' => $user->id])->assertSessionHasErrors('solicitud');
});

test('desembolso bloquea condiciones inválidas sin efectos parciales', function (string $caso) {
    [$user, $solicitud, , $firma, $data] = prepararDesembolsoQa($this);
    match ($caso) {
        'gate' => config(['originacion.desembolsos_qa_habilitados' => false]),
        'importe' => $data['importe'] = '1.00',
        'fecha' => $data['fecha_desembolso'] = app(FechaEmpresa::class)->hoy()->subDay()->toDateString(),
        'lock' => $data['lock_version'] = 0,
        'futuro' => $this->travelBack(),
        'pasado' => $this->travel(1)->days(),
        'expediente' => $solicitud->cliente->update(['ocupacion' => 'Cambio material']),
        'firma' => \Illuminate\Support\Facades\Storage::disk($firma->disk)->put($firma->path, 'archivo alterado'),
        'sucursal' => $user->forceFill(['current_sucursal_id' => null])->save(),
    };
    $this->post(route('solicitudes.desembolso.store', $solicitud), $data)->assertSessionHasErrors('desembolso');
    foreach (['creditos', 'credito_desembolsos', 'credito_cronogramas', 'credito_movimientos'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Formalizada);
})->with(['gate', 'importe', 'fecha', 'lock', 'futuro', 'pasado', 'expediente', 'firma', 'sucursal']);

test('desembolso exige permisos independientes y valida en español', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    [$user, $solicitud, , , $data] = prepararDesembolsoQa($this);
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo(['read clientes', 'read solicitudes', 'read documentos']);
    $this->get(route('creditos.index'))->assertForbidden();
    $this->get(route('solicitudes.desembolso.create', $solicitud))->assertForbidden();
    $user->givePermissionTo('read creditos');
    $this->get(route('solicitudes.desembolso.create', $solicitud))->assertOk();
    $this->post(route('solicitudes.desembolso.store', $solicitud), $data)->assertForbidden();
    $user->givePermissionTo('disburse creditos');
    $this->post(route('solicitudes.desembolso.store', $solicitud), [])->assertSessionHasErrors(['importe', 'fecha_desembolso', 'referencia', 'confirmacion_qa']);
    foreach (session('errors')->all() as $error) {
        expect($error)->not->toContain('validation.');
    }
    $this->post(route('solicitudes.desembolso.store', $solicitud), [...$data, 'importe' => '10000.001'])->assertSessionHasErrors('importe');
    $this->post(route('solicitudes.desembolso.store', $solicitud), $data)->assertSessionHasNoErrors();
    $credito = \App\Models\Credito::firstOrFail();
    $user->revokePermissionTo('read creditos');
    $this->get(route('creditos.show', $credito))->assertForbidden();
    expect(collect(app(\App\Services\NavigationService::class)->forUser($user))->pluck('items')->flatten(1)->pluck('label'))->not->toContain('Créditos');
});

test('recibe firma privada y la aceptación formaliza QA una sola vez conservando condiciones', function () {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $data = datosFirma();
    $route = route('solicitudes.firmas.store', [$solicitud, $paquete]);
    $this->post($route, $data)->assertSessionHasNoErrors();
    $this->post($route, $data)->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->assertDatabaseCount('solicitud_firmas', 1);
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Aprobada);
    $this->get(route('solicitudes.firmas.view', [$solicitud, $firma]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('firmas.data.0.estado', 'recibida')->missing('firmas.data.0.path')->missing('firmas.data.0.disk'));
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Formalizada)
        ->and($paquete->fresh()->snapshot_hash)->toBe($paquete->snapshot_hash)
        ->and($solicitud->eventos()->where('tipo', 'formalizada_qa')->count())->toBe(1);
    $this->assertDatabaseCount('solicitud_formalizaciones', 1);
    $formalizacion = \App\Models\SolicitudFormalizacion::firstOrFail();
    expect($formalizacion->snapshot['firma_hash'])->toBe($firma->archivo_hash);
    expect(fn () => $formalizacion->update(['modo' => 'real']))->toThrow(ValidationException::class);
    expect(fn () => $firma->fresh()->update(['fecha_firma' => '2000-01-01']))->toThrow(ValidationException::class);
});

test('firma rechazada conserva motivo cifrado y permite una copia corregida', function () {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), [...datosFirma(), 'lock_version' => 6])->assertSessionHasErrors('firma');
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma('rechazada'))->assertSessionHasNoErrors();
    expect(\Illuminate\Support\Facades\DB::table('solicitud_firmas')->value('motivo'))->not->toContain('Falta la firma');
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), [...datosFirma(), 'lock_version' => 7])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('solicitud_firmas', 2);
    $this->assertDatabaseCount('solicitud_formalizaciones', 0);
    expect($firma->fresh()->estado)->toBe('rechazada');
});

test('firma bloquea cambios de evidencia aprobación obsoleta archivos alterados y gate cerrado', function (string $caso) {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    match ($caso) {
        'expediente' => $solicitud->cliente->update(['ocupacion' => 'Otra actividad']),
        'vencida' => $this->travel(16)->days(),
        'original' => \Illuminate\Support\Facades\Storage::disk('local')->put('qa/original.pdf', 'alterado'),
        'copia' => \Illuminate\Support\Facades\Storage::disk($firma->disk)->put($firma->path, 'alterado'),
        'gate' => config(['originacion.firmas_qa_habilitadas' => false]),
    };
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasErrors('firma');
    $this->assertDatabaseCount('solicitud_formalizaciones', 0);
    expect($firma->fresh()->estado)->toBe('recibida')->and($solicitud->fresh()->estado)->toBe(SolicitudEstado::Aprobada);
})->with(['expediente', 'vencida', 'original', 'copia', 'gate']);

test('firma valida PDF fecha confirmaciones y motivo en español', function () {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $route = route('solicitudes.firmas.store', [$solicitud, $paquete]);
    $this->post($route, [])->assertSessionHasErrors(['archivo', 'fecha_firma', 'confirmacion_qa', 'idempotency_key', 'lock_version']);
    foreach (session('errors')->all() as $error) {
        expect($error)->not->toContain('validation.');
    }
    $this->post($route, [...datosFirma(), 'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('falso.pdf', '<script>alert(1)</script>')])->assertSessionHasErrors('archivo');
    $this->post($route, [...datosFirma(), 'fecha_firma' => '2000-01-01'])->assertSessionHasErrors('fecha_firma');
    $this->post($route, [...datosFirma(), 'fecha_firma' => '2099-01-01'])->assertSessionHasErrors('fecha_firma');
    $this->post($route, datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), [...datosRevisionFirma(), 'confirmacion_revision' => false])->assertSessionHasErrors('confirmacion_revision');
    expect(session('errors')->first('confirmacion_revision'))->toContain('comparaste')->not->toContain('validation.');
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), [...datosRevisionFirma('rechazada'), 'motivo' => '   '])->assertSessionHasErrors('motivo');
});

test('firma separa permisos de recepción revisión consulta y descarga', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    [$user, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo(['read clientes', 'read solicitudes', 'read documentos']);
    $route = route('solicitudes.firmas.store', [$solicitud, $paquete]);
    $this->post($route, datosFirma())->assertForbidden();
    $user->givePermissionTo('receive signature solicitudes');
    $this->post($route, datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertForbidden();
    $this->get(route('solicitudes.firmas.view', [$solicitud, $firma]))->assertOk();
    $this->get(route('solicitudes.firmas.download', [$solicitud, $firma]))->assertForbidden();
    $user->givePermissionTo('review signature solicitudes');
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();
    $user->revokePermissionTo('read solicitudes');
    $this->get(route('solicitudes.firmas.view', [$solicitud, $firma]))->assertForbidden();
});

test('firma no admite el original como firmado ni idempotencia con otros datos', function () {
    [$user, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $route = route('solicitudes.firmas.store', [$solicitud, $paquete]);
    $original = \Illuminate\Support\Facades\Storage::disk('local')->get('qa/original.pdf');
    $this->post($route, [...datosFirma(), 'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('original.pdf', $original)])->assertSessionHasErrors('archivo');
    $data = datosFirma();
    $this->post($route, $data)->assertSessionHasNoErrors();
    $this->post($route, [...$data, 'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('otra.pdf', "%PDF-1.4\nOtra copia\n%%EOF")])->assertSessionHasErrors('firma');
    $this->assertDatabaseCount('solicitud_firmas', 1);
    $user->update(['current_sucursal_id' => Sucursal::factory()->create()->id]);
    $this->post($route, $data)->assertSessionHasErrors('firma');
});

test('devolver una formalización QA conserva firma y registro histórico', function () {
    [$user, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => 7,
        'motivo' => 'Cambiar fecha y renovar las condiciones firmadas.', 'responsable_id' => $user->id])->assertSessionHasNoErrors();
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('actual', null)->where('formalizacion', null)->where('firmas.data.0.actual', false)->where('firmas.data.0.estado', 'aceptada'));
    $this->assertDatabaseCount('solicitud_formalizaciones', 1);
    expect($firma->fresh()->estado)->toBe('aceptada');
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), [...datosFirma(), 'lock_version' => 8])->assertSessionHasErrors('firma');
});

test('firma rechaza evidencia de otra solicitud y una versión de captura obsoleta', function () {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $route = route('solicitudes.firmas.store', [$solicitud, $paquete]);
    $this->post($route, [...datosFirma(), 'lock_version' => 0])->assertSessionHasErrors('firma');
    expect(\Illuminate\Support\Facades\Storage::disk('local')->allFiles('solicitudes'))->toBeEmpty();
    $this->post($route, datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->post(route('solicitudes.store'), ['cliente_id' => $solicitud->cliente_id, 'clave_creacion' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $otra = Solicitud::latest('id')->firstOrFail();
    $this->get(route('solicitudes.firmas.view', [$otra, $firma]))->assertNotFound();
    $this->get(route('solicitudes.firmas.download', [$otra, $firma]))->assertNotFound();
    $this->post(route('solicitudes.firmas.review', [$otra, $firma]), datosRevisionFirma())->assertNotFound();
    $this->post(route('solicitudes.firmas.store', [$otra, $paquete]), datosFirma())->assertNotFound();
    $this->assertDatabaseCount('solicitud_formalizaciones', 0);
});

test('firma permite rechazar evidencia aunque haya vencido la aprobación', function () {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::firstOrFail();
    $this->travel(16)->days();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma('rechazada'))->assertSessionHasNoErrors();
    expect($firma->fresh()->estado)->toBe('rechazada');
    $this->assertDatabaseCount('solicitud_formalizaciones', 0);
});

test('firma no convierte contratos históricos sin proyección fiscal', function () {
    [, $solicitud, $paquete] = prepararContratoParaFirma($this);
    // Fixture histórica únicamente: no existe una operación pública de edición del snapshot.
    $snapshot = $paquete->snapshot;
    unset($snapshot['formato']);
    $snapshot['fiscalidad'] = 'no_definida';
    $paquete->snapshot = $snapshot;
    \Illuminate\Support\Facades\DB::table('solicitud_paquetes')->where('id', $paquete->id)->update([
        'snapshot' => $paquete->getAttributes()['snapshot'],
        'snapshot_hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
    ]);
    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasErrors('firma');
    expect(session('errors')->first('firma'))->toContain('proyección fiscal');
    $this->assertDatabaseCount('solicitud_firmas', 0);
    expect($paquete->fresh()->snapshot)->toBe($snapshot);
});

test('paquete QA congela aprobación contrato y tabla con idempotencia y sin formalizar', function () {
    [$user, $solicitud, $cliente, , , $version, $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.paquete.store', $solicitud), [...$data, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('solicitud_paquetes', 1);
    $this->assertDatabaseCount('documentos_generados', 1);
    \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\GenerarDocumentoPdf::class, 1);
    $paquete = \App\Models\SolicitudPaquete::firstOrFail();
    expect($paquete->snapshot['fiscalidad'])->toBe('proyeccion')
        ->and($paquete->snapshot['tabla']['total_impuestos'])->not->toBe('0.00')
        ->and($solicitud->revisiones()->first()->snapshot['simulacion_informativa']['fiscalidad']['estado'])->toBe('no_calculada')
        ->and($paquete->snapshot['tabla']['tabla'])->toHaveCount(13)
        ->and($solicitud->fresh()->estado)->toBe(SolicitudEstado::Aprobada)
        ->and($solicitud->fresh()->lock_version)->toBe(5);
    expect(fn () => $paquete->update(['snapshot_hash' => 'alterada']))->toThrow(ValidationException::class);
    $stored = \Illuminate\Support\Facades\DB::table('solicitud_paquetes')->value('snapshot');
    expect($stored)->not->toContain('Contrato para');
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->component('Solicitudes/Paquete')->where('actual.id', $paquete->id)->missing('actual.snapshot')->has('paquetes.data', 1));
    $version->plantilla->update(['nombre' => 'Otro nombre posterior']);
    expect($paquete->fresh()->snapshot['plantilla']['nombre'])->toBe('Contrato de prueba');
    $this->get(route('clientes.expediente.show', $cliente))->assertInertia(fn (Assert $page) => $page->where('documentosGenerados.total', 0));
});

test('tabla fiscal del paquete conserva fechas importes y configuración de la versión aprobada', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-01-01 12:00:00', app(FechaEmpresa::class)->zonaHoraria()));
    [$user, $solicitud, , $producto, , , $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $paquete = \App\Models\SolicitudPaquete::firstOrFail();
    $snapshot = $paquete->snapshot;
    expect($snapshot['tabla']['tabla'][1]['fecha'])->toBe('2026-02-08')
        ->and($snapshot['tabla']['tabla'][1]['interes'])->toBe('310.00')
        ->and($snapshot['tabla']['tabla'][1]['impuestos'])->toBe('49.60')
        ->and($snapshot['tabla']['fiscalidad']['uso'])->toBe('prueba');
    $productos = app(ProductoVersionService::class);
    $nueva = $productos->nuevaVersion($producto->producto, $producto, $user->id)->refresh();
    $nueva->update(['fiscalidad' => ['uso' => 'prueba', 'ordinario' => ['tratamiento' => 'exento']]]);
    $this->travel(1)->days();
    $productos->activar($nueva, app(FechaEmpresa::class)->hoy()->toDateString());
    expect($paquete->fresh()->snapshot)->toBe($snapshot);
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('actual.tabla.tabla.1.impuestos', '49.60'));
});

test('nuevo paquete bloquea fiscalidad ausente sin crear documento y orienta al operador', function () {
    [, $solicitud, , , , , $data] = prepararSolicitudConContrato($this, false);
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('preparacion.puede_preparar', false));
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasErrors('paquete');
    expect(session('errors')->first('paquete'))->toContain('nueva versión con fiscalidad definida')->not->toContain('validation.');
    $this->assertDatabaseCount('solicitud_paquetes', 0);
    $this->assertDatabaseCount('documentos_generados', 0);
    expect($solicitud->fresh()->lock_version)->toBe(4);
});

test('paquete anterior a impuestos conserva snapshot y reintenta sin promover su fiscalidad', function () {
    [, $solicitud, , , , , $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $paquete = \App\Models\SolicitudPaquete::firstOrFail();
    // Reproduce a persisted P4a record, bypassing immutable model only in this fixture.
    $snapshot = $paquete->snapshot;
    unset($snapshot['formato']);
    $snapshot['fiscalidad'] = 'no_definida';
    $snapshot['tabla'] = $solicitud->revisiones()->first()->snapshot['simulacion_informativa'];
    $paquete->snapshot = $snapshot;
    $hash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    \Illuminate\Support\Facades\DB::table('solicitud_paquetes')->where('id', $paquete->id)->update([
        'snapshot' => $paquete->getAttributes()['snapshot'], 'snapshot_hash' => $hash]);
    $paquete->documento->update(['estado' => 'fallido']);
    $this->post(route('solicitudes.paquete.retry', [$solicitud, $paquete]))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    expect($paquete->fresh()->snapshot_hash)->toBe($hash)
        ->and($paquete->fresh()->snapshot)->toBe($snapshot);
    $html = view('documentos.paquete-anexo', ['snapshot' => $snapshot])->render();
    expect($html)->toContain('Fiscalidad no definida', 'Total sin impuestos')->not->toContain('Total con impuestos');
    $this->assertDatabaseCount('solicitud_paquetes', 1);
});

test('paquete revalida aprobación evidencia sucursal y habilitación en servidor', function (string $caso) {
    [$user, $solicitud, $cliente, $producto, $doc, , $data] = prepararSolicitudConContrato($this);
    match ($caso) {
        'qa' => config(['originacion.paquetes_qa_habilitados' => false]),
        'sucursal' => $user->update(['current_sucursal_id' => null]),
        'vencida' => $this->travel(16)->days(),
        'identidad' => $cliente->update(['primer_nombre' => 'Nombre cambiado']),
        'documento' => $doc->update(['estado' => 'rechazado']),
        'producto' => app(ProductoVersionService::class)->retirar($producto),
    };
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasErrors('paquete');
    $this->assertDatabaseCount('solicitud_paquetes', 0);
})->with(['qa', 'sucursal', 'vencida', 'identidad', 'documento', 'producto']);

test('paquete valida campos en español y rechaza versión retirada y lock obsoleto', function () {
    [, $solicitud, , , , $version, $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), [])->assertSessionHasErrors(['version_id', 'idempotency_key', 'lock_version', 'confirmacion_qa']);
    foreach (session('errors')->all() as $error) {
        expect($error)->not->toContain('validation.');
    }
    $this->post(route('solicitudes.paquete.store', $solicitud), [...$data, 'confirmacion_qa' => false])
        ->assertSessionHasErrors(['confirmacion_qa' => 'Confirma que el paquete es de prueba y no tiene validez contractual.']);
    $this->post(route('solicitudes.paquete.store', $solicitud), [...$data, 'lock_version' => 0])->assertSessionHasErrors('paquete');
    app(\App\Services\Documentos\DocumentoPlantillaVersionService::class)->retire($version);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasErrors('version_id');
});

test('paquete protege pantalla estado y archivo por permisos de solicitud y documentos', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    [$user, $solicitud, , , , , $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $documento = \App\Models\SolicitudPaquete::firstOrFail()->documento;
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo(['read clientes', 'read documentos', 'download documentos']);
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertForbidden();
    $this->get(route('documentos-generados.status', $documento))->assertForbidden();
    $this->get(route('documentos-generados.download', $documento))->assertForbidden();
    $user->givePermissionTo('read solicitudes');
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertOk();
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertForbidden();
    $user->givePermissionTo(['prepare package solicitudes', 'generate documentos']);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
});

test('paquete genera anexo marcado usando snapshot y no regenera el original', function () {
    [, $solicitud, $cliente, , , $version, $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $paquete = \App\Models\SolicitudPaquete::firstOrFail();
    $renderer = new class implements \App\Contracts\DocumentoPdfRenderer
    {
        public array $captured = [];

        public function render(string $bodyHtml, ?string $headerHtml = null, ?string $footerHtml = null, array $options = []): string
        {
            $this->captured = compact('bodyHtml', 'headerHtml', 'options');

            return '%PDF-original-qa';
        }
    };
    $this->instance(\App\Contracts\DocumentoPdfRenderer::class, $renderer);
    $cliente->update(['primer_nombre' => 'Cambió después']);
    $job = new \App\Jobs\GenerarDocumentoPdf($paquete->documento->id);
    $job->handle(app(\App\Services\Documentos\DocumentoRenderService::class), app(\App\Services\ActivityLogService::class));
    expect($renderer->captured['bodyHtml'])->toContain('Proyección fiscal QA congelada', 'Total con impuestos', 'Desglose fiscal por periodo y concepto', 'Destino: Compra de herramienta.')->not->toContain('Cambió después')
        ->and($renderer->captured['headerHtml'])->toContain('sin validez contractual')
        ->and($renderer->captured['options']['marca_agua'])->toBe('QA — SIN VALIDEZ CONTRACTUAL');
    $documento = $paquete->documento->fresh();
    $this->get(route('documentos-generados.download', $documento))->assertOk();
    \Illuminate\Support\Facades\Storage::disk($documento->disk)->delete($documento->path);
    $job->handle(app(\App\Services\Documentos\DocumentoRenderService::class), app(\App\Services\ActivityLogService::class));
    \Illuminate\Support\Facades\Storage::disk($documento->disk)->assertMissing($documento->path);
    expect($documento->fresh()->archivo_hash)->toBe(hash('sha256', '%PDF-original-qa'));
});

test('paquete reintenta el mismo snapshot fallido y rechaza paquetes ajenos', function () {
    [$user, $solicitud, $cliente, , , , $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $paquete = \App\Models\SolicitudPaquete::firstOrFail();
    $paquete->documento->update(['estado' => 'fallido', 'error_mensaje' => 'Prueba de recuperación']);
    $this->post(route('solicitudes.paquete.retry', [$solicitud, $paquete]))->assertSessionHasNoErrors();
    expect($paquete->documento->fresh()->estado->value)->toBe('pendiente');
    $this->post(route('solicitudes.paquete.retry', [$solicitud, $paquete]))->assertSessionHasErrors('paquete');
    $this->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $otra = Solicitud::latest('id')->firstOrFail();
    $this->post(route('solicitudes.paquete.retry', [$otra, $paquete]))->assertNotFound();
    $this->assertDatabaseCount('solicitud_paquetes', 1);
});

test('paquete histórico se conserva y una nueva aprobación permite otra versión', function () {
    [$user, $solicitud, , , , $version, $data] = prepararSolicitudConContrato($this);
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $anterior = \App\Models\SolicitudPaquete::firstOrFail();
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => 5,
        'motivo' => 'Revisar el paquete con otra versión contractual.', 'responsable_id' => $user->id])->assertSessionHasNoErrors();
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('actual', null)->where('paquetes.data.0.actual', false));
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 6])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(7))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos(8, 'pld'), 'resultado' => 'sin_observaciones', 'nivel_riesgo' => 'bajo'])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.aprobar', $solicitud), ['lock_version' => 9, 'motivo' => 'Aprobación renovada con evidencia actual.'])->assertSessionHasNoErrors();
    $service = app(\App\Services\Documentos\DocumentoPlantillaVersionService::class);
    $nueva = $service->activate($service->duplicate($version->plantilla, $version, $user->id));
    $this->post(route('solicitudes.paquete.store', $solicitud), [...$data, 'version_id' => $nueva->id, 'lock_version' => 10, 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('solicitud_paquetes', 2);
    expect($anterior->fresh()->snapshot_hash)->toBe($anterior->snapshot_hash)
        ->and($anterior->fresh()->snapshot['plantilla']['numero'])->toBe(1);
});

test('accesos del cliente precargan solicitud y respetan permiso y sucursal', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->get(route('clientes.show', $cliente))->assertOk();
    $this->get(route('clientes.edit', $cliente))->assertOk();
    $this->get(route('solicitudes.create', ['cliente_id' => $cliente->id]))->assertInertia(fn (Assert $page) => $page->where('clienteInicial.id', $cliente->id));
    $user->forceFill(['current_sucursal_id' => null])->save();
    $this->get(route('solicitudes.create', ['cliente_id' => $cliente->id]))->assertForbidden();
    $user->forceFill(['is_super_admin' => false, 'current_sucursal_id' => $cliente->sucursal_id])->save();
    $user->givePermissionTo('read clientes');
    $this->get(route('clientes.show', $cliente))->assertOk();
    $this->get(route('solicitudes.create', ['cliente_id' => $cliente->id]))->assertForbidden();
});

test('aprobación individual conserva evidencia política y vigencia sin duplicarse', function () {
    [$user, $solicitud] = prepararSolicitudAprobable($this);
    $requisitos = app(\App\Services\SolicitudRequisitosService::class)->evaluar($solicitud, $user);
    expect(collect($requisitos['requisitos'])->where('cumplido', false)->all())->toBe([]);
    $data = ['lock_version' => 3, 'motivo' => 'Aprobación fundamentada de prueba.'];
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Aprobada);
    $resolucion = $solicitud->resoluciones()->firstOrFail();
    expect($resolucion->evidencia['politica']['condiciones']['modalidad'])->toBe('individual')
        ->and($resolucion->evidencia['documentos'])->toHaveCount(1)
        ->and($resolucion->vigente_hasta->toDateString())->toBe(app(FechaEmpresa::class)->hoy()->addDays(14)->toDateString());
    $this->travel(16)->days();
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page->where('recorrido.etapas.2.estado', 'vencida')->where('recorrido.actual.aviso.tipo', 'vencida'));
    $this->travelBack();
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.aprobar', $solicitud), [...$data, 'lock_version' => 4])->assertSessionHasErrors('aprobacion');
    $this->assertDatabaseCount('solicitud_resoluciones', 1);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 4, 'monto' => '11000.00'])->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.resolver', $solicitud), ['lock_version' => 4, 'accion' => 'devolver', 'motivo' => 'Actualizar condiciones para nueva revisión.', 'responsable_id' => $user->id])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Devuelta);
    $this->assertDatabaseCount('solicitud_resoluciones', 2);
});

test('dual impide autoaprobación incluso superadmin y admite otro aprobador', function () {
    [$capturista, $solicitud] = prepararSolicitudAprobable($this, 'dual');
    $data = ['lock_version' => 3, 'motivo' => 'Resolución dual de prueba documentada.'];
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    $aprobador = actingAsSuperAdmin();
    $aprobador->sucursales()->attach($capturista->current_sucursal_id);
    $aprobador->update(['current_sucursal_id' => $capturista->current_sucursal_id]);
    $this->actingAs($aprobador)->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Aprobada);
});

test('bloqueos de habilitación SIC documentos y dictámenes no pueden saltarse por URL', function () {
    [$user, $solicitud, $cliente, $version, $doc] = prepararSolicitudAprobable($this, 'individual', 'requerido');
    $data = ['lock_version' => 3, 'motivo' => 'Intento de aprobación bloqueada.'];
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('SIC de la revisión vigente');
    $this->assertDatabaseCount('solicitud_resoluciones', 0);
    $this->assertDatabaseCount('sic_queries', 0);
});

test('expediente cambiado exige renovar dictamen y política nueva exige reenviar', function () {
    [$user, $solicitud, $cliente, $version, $doc] = prepararSolicitudAprobable($this);
    $data = ['lock_version' => 3, 'motivo' => 'Intento de aprobación con expediente cambiado.'];
    config(['originacion.aprobaciones_habilitadas' => false]);
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    config(['originacion.aprobaciones_habilitadas' => true]);
    $doc->update(['vence_en' => app(FechaEmpresa::class)->hoy()->subDay()]);
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('El expediente cambió después del dictamen')->toContain('incluida su validación')->toContain('Evaluación debe revisar')->toContain('Cumplimiento debe revisar')->toContain('Documento requerido');
    app(\App\Services\OriginacionPoliticaService::class)->crear($version, [...politicaSolicitudDatos(), 'version_anterior' => 1], $user);
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('La política cambió');
    $this->assertDatabaseCount('solicitud_resoluciones', 0);
});

test('política requiere permisos confirmación datos explícitos y preserva historia', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $user = actingAsSuperAdmin();
    $version = solicitudProducto($user->id);
    $this->actingAs($user)->post(route('originacion-politicas.store', $version), [])->assertSessionHasErrors(['modalidad', 'sic', 'vigencia_dias', 'monto_maximo', 'documentos', 'confirmacion'])->assertSessionDoesntHaveErrors(['referencia_validacion', 'criterio_capacidad']);
    expect(session('errors')->first('modalidad'))->toBe('El campo modalidad de aprobación es obligatorio.');
    $this->post(route('originacion-politicas.store', $version), politicaSolicitudDatos())->assertSessionHasNoErrors();
    $politica = \App\Models\OriginacionPolitica::firstOrFail();
    expect(fn () => $politica->delete())->toThrow(ValidationException::class);
    $this->post(route('originacion-politicas.store', $version), politicaSolicitudDatos())->assertSessionHasErrors('politica');
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo('read productos-crediticios');
    $this->get(route('originacion-politicas.show', $version))->assertOk();
    $this->post(route('originacion-politicas.store', $version), [...politicaSolicitudDatos(), 'version_anterior' => 1])->assertForbidden();
});

test('aprobar exige permiso explícito y sucursal incluso cuando los requisitos están completos', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    [$user, $solicitud] = prepararSolicitudAprobable($this);
    $data = ['lock_version' => 3, 'motivo' => 'Comprobación de autorización de aprobación.'];
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo(['read clientes', 'read solicitudes', 'review solicitudes']);
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertForbidden();
    $user->forceFill(['is_super_admin' => true, 'current_sucursal_id' => null])->save();
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('sucursal');
    $this->assertDatabaseCount('solicitud_resoluciones', 0);
});

test('último dictamen prevalece y cambios de cliente o pérdida del archivo bloquean', function () {
    [$user, $solicitud, $cliente] = prepararSolicitudAprobable($this);
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos(3), 'resultado' => 'desfavorable'])->assertSessionHasNoErrors();
    $data = ['lock_version' => 4, 'motivo' => 'Intento con último dictamen desfavorable.'];
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('Falta evaluación favorable');
    $cliente->update(['origen_recursos' => 'Cambió el origen declarado']);
    \Illuminate\Support\Facades\Storage::disk('local')->delete('prueba/ine.pdf');
    $this->post(route('solicitudes.aprobar', $solicitud), $data)->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('Los datos evaluados del cliente cambiaron')->toContain('Documento requerido');
    $this->assertDatabaseCount('solicitud_resoluciones', 0);
});

test('RFC genérico no agrega bloqueos a aprobación QA y corregirlo conserva la revisión original', function (string $rfc) {
    [$user, $solicitud, $cliente] = prepararSolicitudAprobable($this, prepararCliente: fn ($cliente) => $cliente->datosFiscales()->update(['rfc' => $rfc]));
    $revision = $solicitud->revisiones()->sole();
    $snapshot = $revision->snapshot;
    $hash = $revision->snapshot_hash;
    expect(app(\App\Services\SolicitudRequisitosService::class)->evaluar($solicitud, $user)['puede_aprobar'])->toBeTrue();
    $this->patchJson(route('api.clientes.update', $cliente), ['datos_fiscales' => ['rfc' => 'GALA910418AB8']])->assertOk();
    $this->post(route('solicitudes.aprobar', $solicitud), ['lock_version' => 3, 'motivo' => 'Reevaluación por cambio de identidad fiscal.'])
        ->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('Los datos evaluados del cliente cambiaron');
    expect($revision->fresh()->snapshot)->toBe($snapshot)->and($revision->fresh()->snapshot_hash)->toBe($hash);
})->with(\App\Rules\Rfc::genericos());

test('cambiar identidad fiscal invalida revisión y no permite aprobar persona moral', function () {
    [$user, $solicitud, $cliente] = prepararSolicitudAprobable($this);
    $cliente->datosFiscales()->update(['tipo_persona' => 'moral']);
    $this->post(route('solicitudes.aprobar', $solicitud), ['lock_version' => 3, 'motivo' => 'Intento con cambio de identidad fiscal.'])->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('solo permite aprobar personas físicas')->toContain('Los datos evaluados del cliente cambiaron');
    $this->assertDatabaseCount('solicitud_resoluciones', 0);
});

test('dictámenes son inmutables cifrados y ligados a revisión sin aprobación implícita', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, solicitudProducto($user->id)));
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(0))->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0]);
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(1))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(1))->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(2, 'pld'))->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::EnRevision);
    $dictamen = $solicitud->dictamenes()->firstOrFail();
    expect($dictamen->getRawOriginal('contenido'))->not->toContain('Dictamen reservado')
        ->and($dictamen->toArray())->not->toHaveKey('contenido');
    expect(fn () => $dictamen->delete())->toThrow(ValidationException::class);
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('dictamenes.evaluacion.0.revision_actual', true)->where('dictamenes.pld.0.resultado', 'bloqueada'));
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => 3, 'responsable_id' => $user->id, 'motivo' => 'Corregir datos antes de nueva revisión.'])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 4])->assertSessionHasNoErrors();
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('dictamenes.evaluacion.0.revision_actual', false)->where('dictamenes.pld.0.revision_actual', false));
    $this->assertDatabaseCount('solicitud_dictamenes', 2);
    $this->assertDatabaseCount('sic_queries', 0);
    expect(json_encode($solicitud->eventos()->get()->toArray()))->not->toContain('Dictamen reservado');
});

test('notas reservadas y bandejas requieren permisos específicos independientes', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, solicitudProducto($user->id)));
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0]);
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(1, 'pld'))->assertSessionHasNoErrors();
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo(['read clientes', 'read solicitudes', 'update solicitudes']);
    $operativa = $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('dictamenes.pld', null)->where('dictamenes.evaluacion', null));
    // Operational props (requirements, timeline, resolutions) never carry the reserved comment.
    expect(json_encode($operativa->viewData('page')['props']))->not->toContain('Dictamen reservado');
    $this->get(route('cumplimiento.index'))->assertForbidden();
    $this->get(route('evaluacion-solicitudes.index'))->assertForbidden();
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(2, 'pld'))->assertForbidden();
    $user->givePermissionTo('read cumplimiento');
    $this->get(route('cumplimiento.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('bandeja', 'Cumplimiento')->where('filters.estado', 'en_revision')->where('solicitudes.total', 1));
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('dictamenes.pld.0.contenido.fundamento', solicitudDictamenDatos(1)['fundamento'])->where('dictamenes.evaluacion', null));
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(2, 'pld'))->assertForbidden();
    $user->givePermissionTo('create cumplimiento');
    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos(2, 'pld'))->assertSessionHasNoErrors();
});

function solicitudEnRevisionParaDictamen($test): Solicitud
{
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $test->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, solicitudProducto($user->id)));
    $solicitud = Solicitud::firstOrFail();
    $test->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();

    return $solicitud->fresh();
}

test('dictamen exige resultado y riesgo determinado para concluir sin observaciones', function () {
    $solicitud = solicitudEnRevisionParaDictamen($this);
    $this->post(route('solicitudes.dictaminar', $solicitud), ['lock_version' => 1, 'tipo_dictamen' => 'evaluacion'])
        ->assertSessionHasErrors(['resultado' => 'El campo resultado de revisión es obligatorio.'])->assertSessionDoesntHaveErrors('fundamento');
    $this->post(route('solicitudes.dictaminar', $solicitud), ['lock_version' => 1, 'tipo_dictamen' => 'pld', 'resultado' => 'sin_observaciones', 'nivel_riesgo' => 'sin_determinar'])
        ->assertSessionHasErrors(['nivel_riesgo' => 'Determina el nivel de riesgo antes de concluir sin observaciones.']);
    $this->post(route('solicitudes.dictaminar', $solicitud), ['lock_version' => 1, 'tipo_dictamen' => 'pld', 'resultado' => 'pendiente'])
        ->assertSessionHasErrors(['nivel_riesgo' => 'El campo riesgo es obligatorio.']);
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos(1), 'nivel_riesgo' => 'alto'])
        ->assertSessionHasErrors(['nivel_riesgo' => 'El nivel de riesgo se registra únicamente en la revisión PLD.']);
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos(1), 'fundamento' => str_repeat('a', 4001)])
        ->assertSessionHasErrors(['fundamento' => 'El campo comentario no debe exceder 4000 caracteres.']);
    $this->assertDatabaseCount('solicitud_dictamenes', 0);
});

test('captura breve guarda resultados ordinarios sin comentario', function (string $tipo, string $resultado, ?string $riesgo) {
    $solicitud = solicitudEnRevisionParaDictamen($this);
    $this->post(route('solicitudes.dictaminar', $solicitud), [
        'lock_version' => 1, 'tipo_dictamen' => $tipo, 'resultado' => $resultado, 'fundamento' => '',
        ...($riesgo ? ['nivel_riesgo' => $riesgo] : []),
    ])->assertSessionHasNoErrors();
    $dictamen = $solicitud->dictamenes()->sole();
    expect($dictamen->resultado)->toBe($resultado)
        ->and($dictamen->contenido['fundamento'] ?? null)->toBeNull()
        ->and($dictamen->contenido['nivel_riesgo'] ?? null)->toBe($riesgo)
        ->and($dictamen->contenido['expediente_hash'])->not->toBeEmpty()
        ->and($dictamen->contenido)->not->toHaveKeys(['fuentes', 'metodologia']);
})->with([
    'evaluación favorable' => ['evaluacion', 'favorable', null],
    'evaluación pendiente' => ['evaluacion', 'pendiente', null],
    'PLD sin observaciones con riesgo determinado' => ['pld', 'sin_observaciones', 'bajo'],
    'PLD pendiente' => ['pld', 'pendiente', 'sin_determinar'],
]);

test('captura breve exige un comentario no vacío para desfavorable y bloqueada', function (string $tipo, string $resultado, string $mensaje) {
    $solicitud = solicitudEnRevisionParaDictamen($this);
    $datos = ['lock_version' => 1, 'tipo_dictamen' => $tipo, 'resultado' => $resultado, ...($tipo === 'pld' ? ['nivel_riesgo' => 'alto'] : [])];
    foreach ([[], ['fundamento' => ''], ['fundamento' => "   \n\t "], ['fundamento' => "\u{00A0}\u{2003} \u{00A0}"]] as $comentario) {
        $this->post(route('solicitudes.dictaminar', $solicitud), [...$datos, ...$comentario])->assertSessionHasErrors(['fundamento' => $mensaje]);
    }
    $this->assertDatabaseCount('solicitud_dictamenes', 0);
    // Direct service calls (imports, fixtures) must not bypass the trimmed requirement.
    expect(fn () => app(\App\Services\SolicitudService::class)->dictaminar($solicitud, [...$datos, 'fundamento' => '    '], auth()->user()))
        ->toThrow(ValidationException::class);
    $this->post(route('solicitudes.dictaminar', $solicitud), [...$datos, 'fundamento' => '  No acredita ingresos.  '])->assertSessionHasNoErrors();
    expect($solicitud->dictamenes()->sole()->contenido['fundamento'])->toBe('No acredita ingresos.');
})->with([
    'evaluación desfavorable' => ['evaluacion', 'desfavorable', 'Escribe un comentario que explique por qué la evaluación es Desfavorable.'],
    'PLD bloqueada' => ['pld', 'bloqueada', 'Escribe un comentario que explique por qué la revisión PLD queda Bloqueada.'],
]);

test('captura breve ignora metodología y fuentes y conserva el contenido de dictámenes históricos', function () {
    $solicitud = solicitudEnRevisionParaDictamen($this);
    $revision = $solicitud->revisiones()->latest('numero')->firstOrFail();
    $historico = $solicitud->dictamenes()->create([
        'solicitud_revision_id' => $revision->id, 'actor_id' => auth()->id(), 'tipo' => 'evaluacion', 'resultado' => 'favorable',
        'contenido' => ['fundamento' => 'Fundamento histórico reservado.', 'fuentes' => 'Fuente histórica reservada.',
            'metodologia' => 'Metodología histórica v1', 'expediente_hash' => 'huella-anterior'],
    ]);
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos(1), 'fundamento' => '',
        'fuentes' => 'No debe guardarse.', 'metodologia' => 'Tampoco debe guardarse.'])->assertSessionHasNoErrors();
    $nuevo = $solicitud->dictamenes()->latest('id')->firstOrFail();
    expect($nuevo->contenido)->not->toHaveKeys(['fuentes', 'metodologia'])
        ->and($historico->fresh()->contenido)->toBe($historico->contenido);
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('dictamenes.evaluacion.0.id', $nuevo->id)->where('dictamenes.evaluacion.0.resultado', 'favorable')
        ->where('dictamenes.evaluacion.1.contenido.metodologia', 'Metodología histórica v1')
        ->where('dictamenes.evaluacion.1.contenido.fuentes', 'Fuente histórica reservada.')
        ->where('dictamenes.evaluacion.1.contenido.fundamento', 'Fundamento histórico reservado.'));
    expect(json_encode(\Spatie\Activitylog\Models\Activity::all()->toArray()).json_encode($solicitud->eventos()->get()->toArray()))
        ->not->toContain('No debe guardarse')->not->toContain('histórica reservada')->not->toContain('Fundamento histórico');
});

test('devolver corregir y reenviar conserva ambas revisiones y cifra el motivo', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, solicitudProducto($user->id)))->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();
    $original = SolicitudRevision::firstOrFail();
    $payload = ['accion' => 'devolver', 'lock_version' => 1, 'responsable_id' => $user->id, 'motivo' => 'Corregir el destino de los recursos.'];
    $this->post(route('solicitudes.resolver', $solicitud), $payload)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.resolver', $solicitud), $payload)->assertSessionHasErrors('solicitud');
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Devuelta);
    $decision = $solicitud->resoluciones()->firstOrFail();
    expect($decision->motivo)->toBe($payload['motivo'])
        ->and($decision->getRawOriginal('motivo'))->not->toContain($payload['motivo'])
        ->and($decision->toArray())->not->toHaveKey('motivo');
    expect(fn () => $decision->update(['motivo' => 'Alterado']))->toThrow(ValidationException::class);
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $page) => $page
        ->where('resoluciones.0.motivo', $payload['motivo']));
    $this->get(route('solicitudes.edit', $solicitud))->assertOk();
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 2, 'destino' => 'Nuevo destino documentado.'])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 3])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::EnRevision)
        ->and($original->fresh()->snapshot['condiciones']['destino'])->toBe('Compra de herramienta.')
        ->and($solicitud->revisiones()->where('numero', 2)->firstOrFail()->snapshot['condiciones']['destino'])->toBe('Nuevo destino documentado.');
    $this->assertDatabaseCount('solicitud_resoluciones', 1);
    assertDomainAudit(['solicitud.created', 'solicitud.updated', 'solicitud.submitted', 'solicitud.returned'], $user, $solicitud->sucursal_id, [$payload['motivo']]);
    $this->assertDatabaseCount('producto_version_usos', 2);
    expect(json_encode($solicitud->eventos()->get()->toArray()))->not->toContain($payload['motivo']);
});

function solicitudDatosSinDestino(Cliente $cliente, \App\Models\ProductoVersion $producto): array
{
    $datos = solicitudDatos($cliente, $producto);
    unset($datos['destino']);

    return $datos;
}

function devolverSolicitudPrueba($test, Solicitud $solicitud, int $lockVersion, int $responsableId): void
{
    $test->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => $lockVersion,
        'responsable_id' => $responsableId, 'motivo' => 'Ajustar las condiciones capturadas.'])->assertSessionHasNoErrors();
}

test('recorrido sin destino crea edita envía devuelve y reenvía con destino nulo en cada revisión', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), [...solicitudDatosSinDestino($cliente, solicitudProducto($user->id)), 'plazo' => 6])
        ->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'plazo' => 12, 'destino' => ''])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->destino)->toBeNull();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 1])->assertSessionHasNoErrors();
    devolverSolicitudPrueba($this, $solicitud, 2, $user->id);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 3, 'plazo' => 18, 'destino' => '   '])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 4])->assertSessionHasNoErrors();

    $revisiones = $solicitud->revisiones()->orderBy('numero')->get();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::EnRevision)
        ->and($revisiones->pluck('numero')->all())->toBe([1, 2])
        ->and($revisiones->map(fn ($revision) => $revision->snapshot['condiciones']['plazo'])->all())->toEqual([12, 18]);
    foreach ($revisiones as $revision) {
        expect($revision->snapshot['condiciones'])->toHaveKey('destino')
            ->and($revision->snapshot['condiciones']['destino'])->toBeNull();
    }
    $this->assertDatabaseCount('producto_version_usos', 2);
    expect($solicitud->eventos()->orderBy('id')->pluck('tipo')->all())
        ->toBe(['creada', 'borrador_actualizado', 'enviada', 'devuelta', 'borrador_actualizado', 'enviada']);
    assertDomainAudit(['solicitud.created', 'solicitud.updated', 'solicitud.submitted', 'solicitud.returned'], $user, $solicitud->sucursal_id);
    expect(\App\Models\Activity::where('event', 'solicitud.submitted')->count())->toBe(2);
    $this->get(route('solicitudes.show', $solicitud))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('solicitud.destino', null)->where('revision.numero', 2));
});

test('destino capturado tras una devolución conserva el valor de cada revisión y admite quitarlo', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatosSinDestino($cliente, solicitudProducto($user->id)))->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();
    $primera = $solicitud->revisiones()->firstOrFail()->snapshot;
    devolverSolicitudPrueba($this, $solicitud, 1, $user->id);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 2, 'destino' => 'Compra de herramienta para el taller.'])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 3])->assertSessionHasNoErrors();
    $segunda = $solicitud->revisiones()->where('numero', 2)->firstOrFail()->snapshot;
    devolverSolicitudPrueba($this, $solicitud, 4, $user->id);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 5, 'destino' => ''])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 6])->assertSessionHasNoErrors();

    $revisiones = $solicitud->revisiones()->orderBy('numero')->get();
    expect($revisiones->map(fn ($revision) => $revision->snapshot['condiciones']['destino'])->all())
        ->toBe([null, 'Compra de herramienta para el taller.', null])
        ->and($revisiones[0]->snapshot)->toBe($primera)
        ->and($revisiones[1]->snapshot)->toBe($segunda)
        ->and($solicitud->fresh()->destino)->toBeNull();
    $this->assertDatabaseCount('producto_version_usos', 3);
});

test('destino conserva su límite de longitud con mensaje en español', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $mensaje = 'El campo destino del crédito no debe exceder 2000 caracteres.';
    $this->actingAs($user)->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid(), 'destino' => str_repeat('a', 2001)])
        ->assertSessionHasErrors(['destino' => $mensaje]);
    expect(session('errors')->first('destino'))->not->toContain('validation.');
    $this->assertDatabaseCount('solicitudes', 0);
    $this->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid(), 'destino' => str_repeat('ñ', 2000)])
        ->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'destino' => str_repeat('b', 2001)])
        ->assertSessionHasErrors(['destino' => $mensaje]);
    expect($solicitud->fresh()->destino)->toBe(str_repeat('ñ', 2000))
        ->and($solicitud->fresh()->lock_version)->toBe(0);
});

test('envío sin destino todavía exige los demás datos requeridos', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $datos = solicitudDatosSinDestino($cliente, solicitudProducto($user->id));
    $fecha = $datos['fecha_estimada'];
    unset($datos['fecha_estimada']);
    $this->actingAs($user)->post(route('solicitudes.store'), $datos)->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])
        ->assertSessionHasErrors(['fecha_estimada' => 'Completa este dato antes de enviar la solicitud a revisión.'])
        ->assertSessionDoesntHaveErrors('destino');
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Borrador);
    $this->assertDatabaseCount('solicitud_revisiones', 0);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'fecha_estimada' => $fecha])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 1])->assertSessionHasNoErrors();
    expect($solicitud->revisiones()->firstOrFail()->snapshot['condiciones']['destino'])->toBeNull();
});

test('aprobación y anexo contractual avanzan sin destino y omiten la línea vacía', function () {
    [, $solicitud, , , , , $data] = prepararSolicitudConContrato($this, datos: ['destino' => null]);
    expect($solicitud->estado)->toBe(SolicitudEstado::Aprobada)
        ->and($solicitud->revisiones()->firstOrFail()->snapshot['condiciones']['destino'])->toBeNull();
    $this->post(route('solicitudes.paquete.store', $solicitud), $data)->assertSessionHasNoErrors();
    $paquete = \App\Models\SolicitudPaquete::firstOrFail();
    $renderer = new class implements \App\Contracts\DocumentoPdfRenderer
    {
        public string $body = '';

        public function render(string $bodyHtml, ?string $headerHtml = null, ?string $footerHtml = null, array $options = []): string
        {
            $this->body = $bodyHtml;

            return '%PDF-sin-destino';
        }
    };
    $this->instance(\App\Contracts\DocumentoPdfRenderer::class, $renderer);
    (new \App\Jobs\GenerarDocumentoPdf($paquete->documento->id))
        ->handle(app(\App\Services\Documentos\DocumentoRenderService::class), app(\App\Services\ActivityLogService::class));
    expect($renderer->body)->toContain('Condiciones y simulación conservadas')->not->toContain('Destino:');
});

test('cancelación es terminal y sale de pendientes sin borrar evidencia', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()]);
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'cancelar', 'lock_version' => 0, 'motivo' => 'El cliente desistió de la solicitud.'])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Cancelada);
    assertDomainAudit(['solicitud.cancelled'], $user, $solicitud->sucursal_id, ['El cliente desistió']);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 1, 'destino' => 'Otro'])->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 1])->assertSessionHasErrors('solicitud');
    $this->patch(route('solicitudes.asignar', $solicitud), ['lock_version' => 1, 'responsable_id' => $user->id])->assertSessionHasErrors('solicitud');
    $this->get(route('solicitudes.trabajo'))->assertInertia(fn (Assert $page) => $page->where('solicitudes.total', 0));
    $this->get(route('solicitudes.trabajo', ['estado' => 'cancelada']))->assertInertia(fn (Assert $page) => $page->where('solicitudes.total', 1));
    $this->assertDatabaseCount('solicitudes', 1);
});

test('rechazo solo procede en revisión y exige permiso separado de captura', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, solicitudProducto($user->id)));
    $solicitud = Solicitud::firstOrFail();
    $data = ['accion' => 'rechazar', 'lock_version' => 0, 'motivo' => 'No cumple condiciones de originación.'];
    $this->post(route('solicitudes.resolver', $solicitud), $data)->assertSessionHasErrors('solicitud');
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo(['read clientes', 'read solicitudes', 'update solicitudes']);
    $data['lock_version'] = 1;
    $this->post(route('solicitudes.resolver', $solicitud), $data)->assertForbidden();
    $user->givePermissionTo('review solicitudes');
    $this->post(route('solicitudes.resolver', $solicitud), $data)->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::Rechazada);
    assertDomainAudit(['solicitud.rejected'], $user, $solicitud->sucursal_id, [$data['motivo']]);
    $this->post(route('solicitudes.resolver', $solicitud), [...$data, 'accion' => 'cancelar', 'lock_version' => 2])->assertForbidden();
});

test('resolución valida motivo responsable y sucursal en español', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, solicitudProducto($user->id)));
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0]);
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => 1])
        ->assertSessionHasErrors(['motivo' => 'El campo motivo operativo es obligatorio.', 'responsable_id']);
    $data = ['accion' => 'devolver', 'lock_version' => 1, 'motivo' => 'Completar información de destino.', 'responsable_id' => $user->id];
    $recipient = \App\Models\User::factory()->create(['status' => 'inactive']);
    $this->post(route('solicitudes.resolver', $solicitud), [...$data, 'responsable_id' => $recipient->id])->assertSessionHasErrors('responsable_id');
    $user->update(['current_sucursal_id' => null]);
    $this->post(route('solicitudes.resolver', $solicitud), $data)->assertSessionHasErrors('sucursal');
    $this->assertDatabaseCount('solicitud_resoluciones', 0);
});

test('crea un borrador mínimo reanudable sin aprobar ni consultar SIC', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $data = ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()];
    $this->actingAs($user)->post(route('solicitudes.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
    $solicitud = Solicitud::firstOrFail();
    expect($solicitud->estado)->toBe(SolicitudEstado::Borrador)
        ->and($solicitud->responsable_id)->toBe($user->id);
    $this->get(route('solicitudes.edit', $solicitud))->assertOk();
    $this->get(route('solicitudes.show', $solicitud))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Solicitudes/Show')->where('revision', null)->has('solicitud.eventos', 1));
    $this->get(route('solicitudes.trabajo'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('solicitudes.total', 1));
    $this->assertDatabaseCount('sic_queries', 0);
    $this->assertDatabaseCount('solicitud_revisiones', 0);
});

test('crear es idempotente y no reutiliza clave con otro payload', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $data = ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()];
    $this->actingAs($user)->post(route('solicitudes.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.store'), [...$data, 'destino' => 'Otro'])->assertSessionHasErrors('clave_creacion');
    $this->assertDatabaseCount('solicitudes', 1);
    $this->assertDatabaseCount('solicitud_eventos', 1);
});

test('guardar rechaza edición concurrente y conserva cliente y sucursal originales', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()]);
    $solicitud = Solicitud::firstOrFail();
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'destino' => 'Equipo'])
        ->assertSessionHasNoErrors();
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'destino' => 'Sobrescribir'])
        ->assertSessionHasErrors(['solicitud' => 'La solicitud cambió. Actualiza la página antes de continuar.']);
    expect($solicitud->fresh()->destino)->toBe('Equipo');
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 1, 'cliente_id' => $cliente->id])
        ->assertSessionHasErrors('cliente_id');
    $otra = Sucursal::create(['nombre' => 'Otra', 'clave' => 'OTRA', 'activa' => true]);
    $cliente->update(['sucursal_id' => $otra->id]);
    expect($solicitud->fresh()->sucursal_id)->toBe($user->current_sucursal_id);
});

test('enviar valida producto y congela revisión y uso sin duplicación', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $version = solicitudProducto($user->id);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, $version))->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudEstado::EnRevision);
    $revision = SolicitudRevision::firstOrFail();
    expect($revision->snapshot['condiciones']['monto'])->toBe('10000.00')
        ->and($revision->snapshot['simulacion_informativa']['tabla'])->toHaveCount(13);
    $this->assertDatabaseHas('producto_version_usos', ['usable_type' => 'solicitud_revisiones', 'usable_id' => $revision->id]);
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasErrors('solicitud');
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 1, 'monto' => '20000'])
        ->assertSessionHasErrors('solicitud');
    $this->assertDatabaseCount('solicitud_revisiones', 1);
    expect(fn () => $revision->update(['snapshot_hash' => 'alterada']))->toThrow(ValidationException::class);
    $this->get(route('solicitudes.show', $solicitud))->assertOk();
});

test('producto retirado datos incompletos y condiciones fuera de rango impiden envío', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $version = solicitudProducto($user->id);
    $data = solicitudDatos($cliente, $version);
    $data['monto'] = '1.00';
    $this->actingAs($user)->post(route('solicitudes.store'), $data)->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasErrors();
    app(ProductoVersionService::class)->retirar($version);
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasErrors('producto_version_id');
    $this->assertDatabaseCount('solicitud_revisiones', 0);
    $this->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()]);
    $this->post(route('solicitudes.enviar', Solicitud::latest('id')->first()), ['lock_version' => 0])
        ->assertSessionHasErrors('producto_version_id');
});

test('permisos de solicitudes y sucursal se verifican también en servidor', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $data = ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()];
    $user->forceFill(['is_super_admin' => false])->save();
    $user->givePermissionTo('read clientes');
    $this->actingAs($user)->post(route('solicitudes.store'), $data)->assertForbidden();
    $this->get(route('solicitudes.index'))->assertForbidden();
    $this->get(route('solicitudes.clientes', ['buscar' => 'Ma']))->assertForbidden();
    $user->givePermissionTo(['read solicitudes', 'create solicitudes']);
    $this->post(route('solicitudes.store'), $data)->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertForbidden();
    $this->patch(route('solicitudes.asignar', $solicitud), ['lock_version' => 0, 'responsable_id' => $user->id])->assertForbidden();
    $user->forceFill(['is_super_admin' => true, 'current_sucursal_id' => null])->save();
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'destino' => 'Cambio'])->assertSessionHasErrors('sucursal');
});

test('asignación genera tarea visible al responsable y rechaza usuarios inactivos', function () {
    $actor = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id]);
    $this->actingAs($actor)->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()]);
    $solicitud = Solicitud::firstOrFail();
    $recipient = actingAsSuperAdmin();
    $recipient->sucursales()->attach($actor->current_sucursal_id);
    $this->actingAs($actor)->patch(route('solicitudes.asignar', $solicitud), ['lock_version' => 0, 'responsable_id' => $recipient->id])->assertSessionHasNoErrors();
    assertDomainAudit(['solicitud.assigned'], $actor, $solicitud->sucursal_id);
    $this->actingAs($recipient)->get(route('solicitudes.trabajo', ['scope' => 'all']))->assertInertia(fn (Assert $page) => $page->where('solicitudes.total', 1));
    $this->actingAs($actor)->get(route('solicitudes.trabajo'))->assertInertia(fn (Assert $page) => $page->where('solicitudes.total', 0));
    $recipient->update(['status' => 'inactive']);
    $this->patch(route('solicitudes.asignar', $solicitud), ['lock_version' => 1, 'responsable_id' => $recipient->id])->assertSessionHasErrors('responsable_id');
});

test('la asignación notifica una sola vez al responsable del mismo equipo y sucursal', function () {
    $actor = actingAsSuperAdmin();
    $team = $actor->ownedTeams()->firstOrFail();
    $recipient = \App\Models\User::factory()->create();
    $team->users()->attach($recipient);
    $recipient->sucursales()->attach($actor->current_sucursal_id);
    $recipient->forceFill([
        'current_team_id' => $team->id,
        'current_sucursal_id' => $actor->current_sucursal_id,
    ])->save();
    grantTeamPermissions($recipient, $team, ['read solicitudes', 'read clientes']);
    $cliente = Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id]);
    $this->actingAs($actor)->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()]);
    $solicitud = Solicitud::firstOrFail();

    $this->patch(route('solicitudes.asignar', $solicitud), ['lock_version' => 0, 'responsable_id' => $recipient->id])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('operator_notifications', [
        'user_id' => $recipient->id,
        'team_id' => $team->id,
        'sucursal_id' => $actor->current_sucursal_id,
        'event' => 'solicitud.asignada',
    ]);
    $this->patch(route('solicitudes.asignar', $solicitud), ['lock_version' => 1, 'responsable_id' => $recipient->id])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('operator_notifications', 1);
});

test('solicitud impide eliminar el expediente del cliente', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $this->actingAs($user)->post(route('solicitudes.store'), ['cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid()]);
    $this->delete(route('clientes.destroy', $cliente))->assertSessionHasErrors('cliente');
    $this->assertDatabaseHas('clientes', ['id' => $cliente->id]);
});

test('validaciones de captura se presentan en español', function () {
    $this->actingAs(actingAsSuperAdmin())->post(route('solicitudes.store'), ['monto' => '1.123'])
        ->assertSessionHasErrors(['monto' => 'Escribe un monto positivo con máximo dos decimales.'])
        ->assertSessionHasErrors('cliente_id');
    expect(session('errors')->first('cliente_id'))->not->toContain('validation.');
});

test('un borrador permite quitar un producto retirado para recuperarse', function () {
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $version = solicitudProducto($user->id);
    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, $version))->assertSessionHasNoErrors();
    $solicitud = Solicitud::firstOrFail();
    app(ProductoVersionService::class)->retirar($version);
    $this->put(route('solicitudes.update', $solicitud), ['lock_version' => 0, 'producto_version_id' => null])
        ->assertSessionHasNoErrors();
    expect($solicitud->fresh()->producto_version_id)->toBeNull();
});

test('la fecha estimada de hoy se interpreta como fecha empresarial no como instante UTC', function () {
    config(['app.timezone' => 'America/Mexico_City']);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $version = solicitudProducto($user->id);
    $data = solicitudDatos($cliente, $version);
    $data['fecha_estimada'] = app(FechaEmpresa::class)->hoy()->toDateString();
    $this->actingAs($user)->post(route('solicitudes.store'), $data)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', Solicitud::firstOrFail()), ['lock_version' => 0])->assertSessionHasNoErrors();
    expect(SolicitudRevision::firstOrFail()->snapshot['simulacion_informativa']['escenario']['fecha_disposicion'])
        ->toBe($data['fecha_estimada']);
});

test('solicitud nueva propone hoy según FechaEmpresa alrededor de medianoche y no propone al editar', function () {
    config(['app.timezone' => 'UTC']);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);

    // 03:30 UTC es 21:30 del día anterior en America/Mexico_City (antes de medianoche empresarial).
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-29 03:30:00', 'UTC'));
    $actividadesAntes = \App\Models\Activity::count();
    $this->actingAs($user)->get(route('solicitudes.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Solicitudes/Form')
            ->where('solicitud', null)
            ->where('fechaEstimadaInicial', '2026-11-28'));
    expect(\App\Models\Activity::count())->toBe($actividadesAntes);

    // 06:30 UTC es 00:30 en America/Mexico_City (después de medianoche empresarial, aún día 28 en zonas UTC-8).
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-29 06:30:00', 'UTC'));
    $this->actingAs($user)->get(route('solicitudes.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Solicitudes/Form')
            ->where('fechaEstimadaInicial', '2026-11-29'));

    // Error de validación al crear conserva la fecha elegida en sesión y nunca muestra claves validation.*.
    $this->actingAs($user)->post(route('solicitudes.store'), [
        'cliente_id' => $cliente->id,
        'clave_creacion' => (string) Str::uuid(),
        'monto' => '1.123',
        'fecha_estimada' => '2026-11-10',
    ])->assertSessionHasErrors('monto')->assertSessionHasInput('fecha_estimada', '2026-11-10');

    // Al editar un borrador con fecha elegida, se conserva esa fecha y no se propone hoy.
    $this->actingAs($user)->post(route('solicitudes.store'), [
        'cliente_id' => $cliente->id,
        'clave_creacion' => (string) Str::uuid(),
        'fecha_estimada' => '2026-11-10',
    ])->assertSessionHasNoErrors();
    $conFecha = Solicitud::latest('id')->firstOrFail();

    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-30 12:00:00', 'America/Mexico_City'));
    $this->actingAs($user)->get(route('solicitudes.edit', $conFecha))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Solicitudes/Form')
            ->where('solicitud.fecha_estimada', '2026-11-10')
            ->missing('fechaEstimadaInicial'));

    // Al editar un borrador guardado sin fecha, permanece vacío (no propone hoy).
    $this->actingAs($user)->post(route('solicitudes.store'), [
        'cliente_id' => $cliente->id,
        'clave_creacion' => (string) Str::uuid(),
        'fecha_estimada' => null,
    ])->assertSessionHasNoErrors();
    $sinFecha = Solicitud::latest('id')->firstOrFail();
    $this->actingAs($user)->get(route('solicitudes.edit', $sinFecha))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Solicitudes/Form')
            ->where('solicitud.fecha_estimada', null)
            ->missing('fechaEstimadaInicial'));

    // Error de validación de fecha al editar se devuelve en español junto al campo sin sobrescribir lo guardado.
    $this->actingAs($user)->put(route('solicitudes.update', $conFecha), [
        'lock_version' => 0,
        'fecha_estimada' => '10/11/2026',
    ])->assertSessionHasErrors('fecha_estimada');
    expect(session('errors')->first('fecha_estimada'))->not->toContain('validation.')
        ->and($conFecha->fresh()->fecha_estimada?->toDateString())->toBe('2026-11-10');
});

test('firma admite fecha anterior a hoy dentro del rango conserva recepción real y devuelve errores por campo', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-12 10:00:00', 'America/Mexico_City'));
    [$user, $solicitud, $paquete] = prepararContratoParaFirma($this);

    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-15 14:30:00', 'America/Mexico_City'));
    $this->actingAs($user)->get(route('solicitudes.paquete.show', $solicitud))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Solicitudes/Paquete')
            ->where('fechaFirmaMin', '2026-11-12')
            ->where('fechaFirmaMax', '2026-11-15'));

    $route = route('solicitudes.firmas.store', [$solicitud, $paquete]);
    $this->post($route, [...datosFirma(), 'fecha_firma' => '2026-11-11'])
        ->assertSessionHasErrors('fecha_firma');
    expect(session('errors')->first('fecha_firma'))->not->toContain('validation.');

    $this->post($route, [...datosFirma(), 'fecha_firma' => '2026-11-16'])
        ->assertSessionHasErrors('fecha_firma');
    expect(session('errors')->first('fecha_firma'))->not->toContain('validation.');

    $original = \Illuminate\Support\Facades\Storage::disk('local')->get('qa/original.pdf');
    $this->post($route, [...datosFirma(), 'fecha_firma' => '2026-11-13', 'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('original.pdf', $original)])
        ->assertSessionHasErrors('archivo');
    expect(session('errors')->first('archivo'))->not->toContain('validation.');

    $this->post($route, [...datosFirma(), 'fecha_firma' => '2026-11-13'])
        ->assertSessionHasNoErrors();

    $firma = \App\Models\SolicitudFirma::firstOrFail();
    expect($firma->fecha_firma->toDateString())->toBe('2026-11-13')
        ->and($firma->created_at->timezone('America/Mexico_City')->toDateString())->toBe('2026-11-15');

    $actividad = \App\Models\Activity::where('event', \App\Enums\ActivityEvent::ApplicationSignatureReceived->value)->sole();
    expect($actividad->causer_id)->toBe($user->id)
        ->and($actividad->sucursal_id)->toBe($solicitud->sucursal_id)
        ->and($actividad->created_at->timezone('America/Mexico_City')->toDateString())->toBe('2026-11-15')
        ->and(json_encode($actividad->properties))->not->toContain('2026-11-13')
        ->and(json_encode($actividad->properties))->not->toContain('firmado.pdf');
});

test('desembolso de tabla firmada día 10 registrado el día 15 conserva fecha efectiva confirmación histórica registro real y auditoría', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-10 10:00:00', 'America/Mexico_City'));
    [$user, $solicitud, , , , , $paqueteData] = prepararSolicitudConContrato($this, pagos: true, datos: ['fecha_estimada' => '2026-11-10']);
    config(['originacion.firmas_qa_habilitadas' => true, 'originacion.desembolsos_qa_habilitados' => true, 'documentos.disk' => 'local']);
    $this->actingAs($user)->post(route('solicitudes.paquete.store', $solicitud), $paqueteData)->assertSessionHasNoErrors();
    $paquete = \App\Models\SolicitudPaquete::latest('id')->firstOrFail();
    $original = "%PDF-1.4\nOriginal día 10 QA\n%%EOF";
    \Illuminate\Support\Facades\Storage::disk('local')->put('qa/original-10.pdf', $original);
    $paquete->documento->update([
        'estado' => 'generado', 'disk' => 'local', 'path' => 'qa/original-10.pdf',
        'archivo_hash' => hash('sha256', $original), 'generado_en' => now(), 'nombre_archivo' => 'original-10.pdf',
    ]);
    expect($paquete->snapshot['tabla']['escenario']['fecha_disposicion'])->toBe('2026-11-10');

    $this->post(route('solicitudes.firmas.store', [$solicitud, $paquete]), datosFirma())->assertSessionHasNoErrors();
    $firma = \App\Models\SolicitudFirma::latest('id')->firstOrFail();
    $this->post(route('solicitudes.firmas.review', [$solicitud, $firma]), datosRevisionFirma())->assertSessionHasNoErrors();

    // Avanzar el reloj real al día 15 de noviembre.
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-15 16:45:00', 'America/Mexico_City'));
    $this->actingAs($user)->get(route('solicitudes.desembolso.create', $solicitud))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Creditos/Desembolso')
            ->where('preparacion.permitido', true)
            ->where('preparacion.resumen.fecha', '2026-11-10')
            ->where('preparacion.resumen.historica', true));

    $referencia = 'QA-DIA10-REG15-001';
    $payload = [
        'fecha_desembolso' => '2026-11-10',
        'importe' => $paquete->snapshot['tabla']['escenario']['efectivo_entregado'],
        'referencia' => $referencia,
        'idempotency_key' => (string) Str::uuid(),
        'lock_version' => 7,
        'confirmacion_qa' => true,
    ];

    // Sin confirmación histórica, rechaza sin efectos parciales.
    $this->post(route('solicitudes.desembolso.store', $solicitud), $payload)
        ->assertSessionHasErrors('desembolso');
    $this->assertDatabaseCount('creditos', 0);

    // Con fecha del día 15 en lugar de la tabla firmada (día 10), rechaza.
    $this->post(route('solicitudes.desembolso.store', $solicitud), [
        ...$payload, 'fecha_desembolso' => '2026-11-15', 'confirmacion_historica' => true,
    ])->assertSessionHasErrors('desembolso');
    $this->assertDatabaseCount('creditos', 0);

    // Con día 10 y confirmación histórica explícita, registra preservando día 10 y timestamps reales del día 15.
    $this->post(route('solicitudes.desembolso.store', $solicitud), [
        ...$payload, 'confirmacion_historica' => true,
    ])->assertSessionHasNoErrors();

    $credito = \App\Models\Credito::sole();
    $desembolso = $credito->desembolso;
    $captura = $credito->capturaHistorica()->sole();
    expect($credito->fecha_desembolso->toDateString())->toBe('2026-11-10')
        ->and($credito->created_at->timezone('America/Mexico_City')->toDateString())->toBe('2026-11-15')
        ->and($desembolso->fecha_efectiva->toDateString())->toBe('2026-11-10')
        ->and($desembolso->created_at->timezone('America/Mexico_City')->toDateString())->toBe('2026-11-15')
        ->and($credito->movimientos()->sole()->fecha_efectiva->toDateString())->toBe('2026-11-10')
        ->and($captura->completada_en)->toBeNull()
        ->and($captura->created_at->timezone('America/Mexico_City')->toDateString())->toBe('2026-11-15')
        ->and(\App\Models\CreditoLectura::where('credito_id', $credito->id)->exists())->toBeTrue();

    $actividad = \App\Models\Activity::where('event', \App\Enums\ActivityEvent::CreditDisbursed->value)->sole();
    expect($actividad->causer_id)->toBe($user->id)
        ->and($actividad->sucursal_id)->toBe($solicitud->sucursal_id)
        ->and($actividad->created_at->timezone('America/Mexico_City')->toDateString())->toBe('2026-11-15')
        ->and($actividad->properties['state'] ?? null)->toBe('captura_historica_pendiente')
        ->and($actividad->properties['related'] ?? null)->toBe(['type' => 'credito', 'id' => $credito->id])
        ->and(json_encode($actividad->properties))->not->toContain($referencia)
        ->and(json_encode($actividad->properties))->not->toContain('2026-11-10');
});
