<?php

use App\Enums\ActivityEvent;
use App\Models\Activity;
use App\Models\ConceptoComision;
use App\Services\Credito\DesembolsoService;
use App\Services\Credito\PagoService;
use App\Services\FechaEmpresa;
use App\Services\ProductoVersionService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\BulletScenario;

beforeEach(function () {
    $this->withoutVite();
    $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00:00', 'America/Mexico_City'));
    activarEmpresaPrueba();
    Storage::fake('local');
    Queue::fake();
    config(['documentos.disk' => 'local']);
    BulletScenario::habilitar();
    BulletScenario::pdfSintetico();
});

function originarBulletQa($test, string $politica, string $base = 'obligacion_vencida'): array
{
    $actor = actingAsSuperAdmin();
    $test->actingAs($actor);
    $version = BulletScenario::producto($actor, $politica, $base);
    $solicitud = BulletScenario::aprobar(BulletScenario::solicitud($actor, $version), $actor);
    $paquete = BulletScenario::formalizar($solicitud, $actor);
    $data = BulletScenario::desembolso($solicitud, $paquete);
    $credito = app(DesembolsoService::class)->registrar($solicitud->fresh(), $data, $actor);

    return [$actor, $credito, $version, $paquete, $data];
}

function operacionBulletQa($test, $credito, string $tipo, string $importe, string $fecha): array
{
    $data = ['operacion' => $tipo, 'fecha_pago' => $fecha, 'importe' => $importe, 'referencia' => 'BUL-'.Str::uuid(),
        'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true];
    $preview = $test->postJson(route($tipo === 'pago' ? 'creditos.pagos.preview' : 'creditos.anticipos.preview', $credito), $data)
        ->assertOk()->assertJsonMissingPath('snapshot')->json();
    $data['previa_hash'] = $preview['previa_hash'];

    return [$data, $preview];
}

test('el paquete sin ajuste conserva el CAT informado en una revisión histórica', function () {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $version = BulletScenario::producto($actor, 'al_vencimiento');
    $solicitud = BulletScenario::aprobar(BulletScenario::solicitud($actor, $version), $actor, function ($revision) {
        $snapshot = $revision->snapshot;
        $snapshot['simulacion_informativa']['cat'] = '26.0';
        $json = json_encode($snapshot, JSON_THROW_ON_ERROR);
        DB::table('solicitud_revisiones')->where('id', $revision->id)->update([
            'snapshot' => $json, 'snapshot_hash' => hash('sha256', $json),
        ]);
    });

    $paquete = BulletScenario::formalizar($solicitud, $actor);
    expect($paquete->snapshot['tabla']['cat'])->toBe('26.0');
});

test('el paquete reproduce el CAT aprobado que supera el límite de la búsqueda histórica', function () {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $version = BulletScenario::producto($actor, 'al_vencimiento', activar: false);
    $concepto = ConceptoComision::create(['clave' => 'PRUEBA', 'nombre' => 'Comisión sintética', 'activo' => true]);
    $version->comisiones()->create([
        'concepto_comision_id' => $concepto->id, 'tipo_importe' => 'fijo', 'importe' => '11990',
        'base_calculo' => 'no_aplica', 'momento_cobro' => 'desembolso_descuento',
        'obligatoria' => true, 'incluye_cat' => true, 'fiscalidad' => ['tratamiento' => 'no_causa'],
    ]);
    $version = app(ProductoVersionService::class)->activar($version, app(FechaEmpresa::class)->hoy()->toDateString());
    $solicitud = BulletScenario::solicitud($actor, $version);
    $solicitud->update(['plazo' => 1]);
    $solicitud = BulletScenario::aprobar($solicitud->fresh(), $actor);
    $simulacion = $solicitud->revisiones()->sole()->snapshot['simulacion_informativa'];

    $paquete = BulletScenario::formalizar($solicitud, $actor);
    expect($simulacion['monto_recibido_cat'])->toBe('10.00')
        ->and($paquete->snapshot['tabla']['cat'])->toBe($simulacion['cat']);
});

test('ciclo QA conserva política tabla CAT firma crédito anticipos liquidación y auditoría', function (string $politica, string $base) {
    [$actor, $credito, $version, $paquete, $desembolso] = originarBulletQa($this, $politica, $base);
    $tabla = $paquete->snapshot['tabla'];
    expect(array_column(array_slice($tabla['tabla'], 1), 'pago_total'))->toBe($politica === 'periodicos' ? ['248.00', '12224.00'] : ['0.00', '12472.00'])
        ->and($tabla['politica_interes_bullet'])->toBe($politica)
        // Dos pagos con CAT mensual o un solo pago de 12,472 a 59 días.
        ->and($tabla['cat'])->toBe($politica === 'periodicos' ? '26.3' : '26.5')
        ->and($credito->condiciones['producto'])->toBe($paquete->snapshot['producto'])
        ->and($credito->cronogramas()->sole()->snapshot)->toBe($tabla)
        ->and($paquete->formalizacion->snapshot['paquete_hash'])->toBe($paquete->snapshot_hash);
    expect(app(DesembolsoService::class)->registrar($credito->solicitud, $desembolso, $actor)->id)->toBe($credito->id);
    $original = $credito->cronogramas()->sole()->getRawOriginal();
    $hashes = [$credito->condiciones_hash, $paquete->snapshot_hash, $version->snapshot_hash];
    $antes = [Activity::count(), $credito->movimientos()->count()];
    $this->travelTo(CarbonImmutable::parse('2027-01-16 12:00:00', 'America/Mexico_City'));
    $resumen = app(PagoService::class)->consultar($credito)['resumen'];
    expect($resumen)->toMatchArray(['interes_devengado_pendiente' => '120.00', 'interes_no_exigible' => '120.00', 'exigible' => '0.00']);
    [$data, $preview] = operacionBulletQa($this, $credito, 'prepago', '3120.00', '2027-01-16');
    expect($preview['despues'])->toMatchArray(['capital_insoluto' => '8880.00', 'interes_no_exigible' => '120.00'])
        ->and([Activity::count(), $credito->movimientos()->count()])->toBe($antes);
    $this->post(route('creditos.anticipos.store', $credito), $data)->assertSessionHasNoErrors();
    $this->post(route('creditos.anticipos.store', $credito), $data)->assertSessionHasNoErrors();
    expect($credito->pagos()->count())->toBe(1)->and($credito->cronogramas()->count())->toBe(2);
    $nueva = $credito->cronogramas()->where('version', 2)->sole()->snapshot;
    expect(array_column($nueva['tabla'], 'interes'))->toBe($politica === 'periodicos' ? ['214.72', '165.76'] : ['0.00', '380.48'])
        ->and(array_column($nueva['tabla'], 'fecha'))->toBe(['2027-02-01', '2027-03-01']);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 12:00:00', 'America/Mexico_City'));
    [$liquidacion, $previa] = operacionBulletQa($this, $credito, 'liquidacion', '9023.68', '2027-01-20');
    expect($previa['importe'])->toBe('9023.68');
    $this->post(route('creditos.anticipos.store', $credito), $liquidacion)->assertSessionHasNoErrors();
    expect(app(PagoService::class)->consultar($credito)['resumen']['estado_operativo'])->toBe('liquidado');
    $pago = $credito->pagos()->latest('id')->firstOrFail();
    $reverso = ['motivo' => 'Corrección sintética de liquidación Bullet.', 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true];
    $this->post(route('creditos.pagos.reverse', [$credito, $pago]), $reverso)->assertSessionHasNoErrors();
    $this->post(route('creditos.pagos.reverse', [$credito, $pago]), $reverso)->assertSessionHasNoErrors();
    expect(app(PagoService::class)->consultar($credito)['resumen'])->toMatchArray(['estado_operativo' => 'activo', 'capital_insoluto' => '8880.00'])
        ->and($credito->cronogramas()->where('version', 1)->sole()->getRawOriginal())->toBe($original)
        ->and([$credito->fresh()->condiciones_hash, $paquete->fresh()->snapshot_hash, $version->fresh()->snapshot_hash])->toBe($hashes);
    // A later product version cannot reinterpret the signed loan.
    $copia = app(ProductoVersionService::class)->nuevaVersion($version->producto, $version, $actor->id);
    expect($copia->snapshot)->toBeNull()->and($credito->fresh()->condiciones['producto']['reglas']['politica_interes_bullet'])->toBe($politica);
    expect(Activity::where('event', ActivityEvent::CreditPaymentRecorded->value)->count())->toBe(2)
        ->and(Activity::where('event', ActivityEvent::CreditPaymentReversed->value)->count())->toBe(1);
    assertDomainAudit([ActivityEvent::CreditProductCreated->value, ActivityEvent::CreditProductActivated->value,
        ActivityEvent::CreditPaymentRecorded->value, ActivityEvent::CreditPaymentReversed->value], $actor, $credito->sucursal_id,
        ['9023.68', '3120.00', 'Corrección sintética de liquidación Bullet.', $data['referencia']]);
    $html = view('documentos.paquete-anexo', ['snapshot' => $paquete->snapshot])->render();
    expect($html)->toContain('conservar vencimiento', 'Base moratoria:', 'capital al vencimiento')->not->toContain('Aplicación: reducir pago');
})->with(['periodicos', 'al_vencimiento'])->with(['saldo_insoluto', 'capital_inicial', 'obligacion_vencida']);

test('originación real distingue interés vencido capital futuro y vencimiento final', function (string $politica) {
    [$actor, $credito] = originarBulletQa($this, $politica);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 12:00:00', 'America/Mexico_City'));
    if ($politica === 'periodicos') {
        [$data] = operacionBulletQa($this, $credito, 'pago', '100.00', '2027-02-01');
        $this->post(route('creditos.pagos.store', $credito), $data)->assertSessionHasNoErrors();
    } else {
        $this->postJson(route('creditos.pagos.preview', $credito), ['fecha_pago' => '2027-02-01', 'importe' => '100.00',
            'referencia' => 'SIN-EXIGIBLE', 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true])->assertUnprocessable();
    }
    $this->travelTo(CarbonImmutable::parse('2027-02-02 12:00:00', 'America/Mexico_City'));
    $resumen = app(PagoService::class)->consultar($credito)['resumen'];
    expect($resumen['capital_vencido'])->toBe('0.00')->and($resumen['interes_vencido'])->toBe($politica === 'periodicos' ? '148.00' : '0.00')
        ->and($resumen['dias_atraso'])->toBe($politica === 'periodicos' ? 1 : 0);
    $this->travelTo(CarbonImmutable::parse('2027-03-02 12:00:00', 'America/Mexico_City'));
    expect(app(PagoService::class)->consultar($credito)['resumen']['capital_vencido'])->toBe('12000.00');
})->with(['periodicos', 'al_vencimiento']);

test('el ciclo originado permite consulta separada de pago y no expone condiciones cifradas', function () {
    [$actor, $credito] = originarBulletQa($this, 'al_vencimiento');
    $lector = \App\Models\User::factory()->create(['current_team_id' => $actor->current_team_id,
        'current_sucursal_id' => $actor->current_sucursal_id, 'sucursal_principal_id' => $actor->current_sucursal_id]);
    $actor->currentTeam->users()->attach($lector);
    $lector->sucursales()->attach($actor->current_sucursal_id);
    grantTeamPermissions($lector, $actor->currentTeam, ['read clientes', 'read solicitudes', 'read creditos']);
    $counts = [$credito->pagos()->count(), $credito->cronogramas()->count(), Activity::count()];
    $this->actingAs($lector)->get(route('creditos.show', $credito))->assertOk()
        ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->missing('credito.condiciones')->where('puedePagar', false)->where('puedeAnticipar', false));
    $this->get(route('creditos.pagos.create', $credito))->assertForbidden();
    $this->get(route('creditos.anticipos.create', $credito))->assertForbidden();
    expect([$credito->pagos()->count(), $credito->cronogramas()->count(), Activity::count()])->toBe($counts);
});

test('opera la tasa y la opcional firmadas sin modificar la versión base', function () {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $version = BulletScenario::producto($actor, 'al_vencimiento', activar: false);
    $concepto = ConceptoComision::create(['clave' => 'EXTRA', 'nombre' => 'Servicio opcional', 'activo' => true]);
    $cargo = $version->comisiones()->create([
        'concepto_comision_id' => $concepto->id, 'tipo_importe' => 'fijo', 'importe' => '100',
        'base_calculo' => 'no_aplica', 'momento_cobro' => 'cada_pago', 'obligatoria' => false,
        'incluye_cat' => false, 'fiscalidad' => ['tratamiento' => 'no_causa'],
    ]);
    $version = app(ProductoVersionService::class)->activar($version->fresh(), app(FechaEmpresa::class)->hoy()->toDateString());
    $s = BulletScenario::solicitud($actor, $version);
    app(\App\Services\SolicitudService::class)->guardar($s, ['lock_version' => $s->lock_version, 'comisiones_opcionales' => [$cargo->id]], $actor);
    $s = BulletScenario::aprobar($s->fresh(), $actor, personalizadas: [
        'version_id' => $version->id, 'tasa_ordinaria_anual' => '12', 'tasa_moratoria_anual' => '0',
        'comisiones' => [['id' => $cargo->id, 'importe' => '5']],
    ]);
    $p = BulletScenario::formalizar($s, $actor);
    $credito = app(DesembolsoService::class)->registrar($s->fresh(), BulletScenario::desembolso($s, $p), $actor);
    $estado = app(\App\Services\Credito\LecturaCreditoService::class)->estado($credito)->estado;
    // 12000 × 12 % × 59 / 360 = 236, más dos cargos de 5.
    expect($p->snapshot['tabla']['total_pagar'])->toBe('12246.00')
        ->and($estado['producto']['tasa_ordinaria_anual'])->toBe('12')
        ->and($estado['producto']['tasa_moratoria_anual'])->toBe('0')
        ->and($estado['producto']['comisiones'][0]['importe'])->toBe('5')
        ->and($version->fresh()->snapshot)->toBe($credito->condiciones['producto']);
    app(\App\Services\Credito\ProyeccionCreditoService::class)->diagnosticar($credito);
});

test('una comisión opcional de liquidación sin impuesto permite aprobar pero impide preparar el contrato', function () {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $v = BulletScenario::producto($actor, 'al_vencimiento', activar: false);
    $concepto = ConceptoComision::create(['clave' => 'SALIDA', 'nombre' => 'Salida opcional', 'activo' => true]);
    $cargo = $v->comisiones()->create([
        'concepto_comision_id' => $concepto->id, 'tipo_importe' => 'fijo', 'importe' => '100',
        'base_calculo' => 'no_aplica', 'momento_cobro' => 'liquidacion', 'evento_cobro' => 'liquidacion_ordinaria',
        'obligatoria' => false, 'incluye_cat' => false, 'fiscalidad' => null,
    ]);
    $v = app(ProductoVersionService::class)->activar($v->fresh(), app(FechaEmpresa::class)->hoy()->toDateString());
    $s = BulletScenario::solicitud($actor, $v);
    $this->put(route('solicitudes.update', $s), ['lock_version' => $s->lock_version, 'comisiones_opcionales' => [$cargo->id]])
        ->assertSessionHasErrors('comisiones_opcionales');
    $antes = Activity::count();
    foreach ([['comisiones_opcionales' => [1,1]], ['comisiones_opcionales' => ['x']], ['condiciones_personalizadas' => ['version_id' => $v->id]]] as $invalido) {
        $this->put(route('solicitudes.update', $s), ['lock_version' => $s->lock_version, ...$invalido])->assertSessionHasErrors();
        expect(session('errors')->first())->not->toContain('validation.');
    }
    expect(Activity::count())->toBe($antes);
    $s = BulletScenario::aprobar($s->fresh(), $actor);
    expect(fn () => app(\App\Services\SolicitudPaqueteService::class)->tablaFiscal($s))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'Salida opcional');
    expect(\App\Models\SolicitudPaquete::count())->toBe(0);
});

test('liquidación usa la comisión porcentual negociada y el impuesto firmado solo al ocurrir el evento', function (string $porcentaje, string $total) {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $v = BulletScenario::producto($actor, 'periodicos', activar: false);
    $concepto = ConceptoComision::create(['clave' => 'CIERRE', 'nombre' => 'Liquidación anticipada', 'activo' => true]);
    $cargo = $v->comisiones()->create([
        'concepto_comision_id' => $concepto->id, 'tipo_importe' => 'porcentaje', 'importe' => '5',
        'base_calculo' => 'capital_insoluto', 'momento_cobro' => 'liquidacion', 'evento_cobro' => 'liquidacion_anticipada',
        'obligatoria' => true, 'incluye_cat' => false,
        'fiscalidad' => ['tratamiento' => 'gravado', 'base' => 'importe_concepto', 'tasa' => '16'],
    ]);
    $v = app(ProductoVersionService::class)->activar($v->fresh(), app(FechaEmpresa::class)->hoy()->toDateString());
    $s = BulletScenario::aprobar(BulletScenario::solicitud($actor, $v), $actor, personalizadas: [
        'version_id' => $v->id, 'tasa_ordinaria_anual' => '0',
        'comisiones' => [['id' => $cargo->id, 'importe' => $porcentaje]],
    ]);
    $p = BulletScenario::formalizar($s, $actor);
    $credito = app(DesembolsoService::class)->registrar($s->fresh(), BulletScenario::desembolso($s, $p), $actor);
    expect($p->snapshot['tabla']['total_pagar'])->toBe('12000.00');
    $alterado = clone $p;
    $alterado->snapshot = [...$p->snapshot, 'tabla_hash' => 'inconsistente'];
    expect(app(\App\Services\Credito\EvidenciaFinanciera::class)->coincidePaquete($alterado))->toBeFalse();
    $alterado = clone $credito;
    $evidencia = $credito->condiciones;
    $evidencia['financiera']['producto_efectivo']['tasa_ordinaria_anual'] = '99';
    $alterado->condiciones = $evidencia;
    expect(fn () => app(\App\Services\Credito\LecturaCreditoService::class)->estado($alterado))
        ->toThrow(\Illuminate\Validation\ValidationException::class, 'La evidencia del crédito');
    $this->travelTo(CarbonImmutable::parse('2027-01-16 12:00:00', 'America/Mexico_City'));
    [$datos, $previa] = operacionBulletQa($this, $credito, 'liquidacion', $total, '2027-01-16');
    expect($previa['importe'])->toBe($total);
    $this->post(route('creditos.anticipos.store', $credito), $datos)->assertSessionHasNoErrors();
    $this->post(route('creditos.anticipos.store', $credito), $datos)->assertSessionHasNoErrors();
    $pago = $credito->pagos()->sole();
    $this->post(route('creditos.pagos.reverse', [$credito, $pago]), [
        'motivo' => 'Corrección de liquidación sintética', 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true,
    ])->assertSessionHasNoErrors();
    expect(app(PagoService::class)->consultar($credito)['resumen']['capital_insoluto'])->toBe('12000.00');
    app(\App\Services\Credito\ProyeccionCreditoService::class)->diagnosticar($credito);
})->with([['0', '12000.00'], ['2.5', '12348.00']]);

test('la cuota firmada sin intereses se opera al centavo en los métodos amortizables', function (string $metodo) {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $v = solicitudProducto($actor->id, pagos: true);
    app(\App\Services\OriginacionPoliticaService::class)->crear($v, politicaSolicitudDatos('individual', 'manual_permitido'), $actor);
    $s = BulletScenario::solicitud($actor, $v);
    $s->update(['plazo' => 3, 'metodo' => $metodo]);
    $s = BulletScenario::aprobar($s->fresh(), $actor, personalizadas: ['version_id' => $v->id, 'tasa_ordinaria_anual' => '0']);
    $p = BulletScenario::formalizar($s, $actor);
    $credito = app(DesembolsoService::class)->registrar($s->fresh(), BulletScenario::desembolso($s, $p), $actor);
    foreach (array_slice($p->snapshot['tabla']['tabla'], 1) as $fila) {
        expect($fila['pago_total'])->toBe('4000.00');
        $this->travelTo(CarbonImmutable::parse($fila['fecha'].' 12:00:00', 'America/Mexico_City'));
        [$datos] = operacionBulletQa($this, $credito, 'pago', '4000.00', $fila['fecha']);
        $this->post(route('creditos.pagos.store', $credito), $datos)->assertSessionHasNoErrors();
    }
    expect(app(PagoService::class)->consultar($credito)['resumen']['capital_insoluto'])->toBe('0.00');
})->with(['capital_fijo', 'cuota_nivelada']);

test('la selección directa ordenada es idempotente y se limpia al quitar la versión', function () {
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor);
    $v = BulletScenario::producto($actor, 'periodicos', activar: false);
    $ids = [];
    foreach (['UNO', 'DOS'] as $clave) {
        $concepto = ConceptoComision::create(['clave' => $clave, 'nombre' => $clave, 'activo' => true]);
        $ids[] = $v->comisiones()->create([
            'concepto_comision_id' => $concepto->id, 'tipo_importe' => 'fijo', 'importe' => '100',
            'base_calculo' => 'no_aplica', 'momento_cobro' => 'cada_pago', 'obligatoria' => false,
            'incluye_cat' => false, 'fiscalidad' => ['tratamiento' => 'no_causa'],
        ])->id;
    }
    $v = app(ProductoVersionService::class)->activar($v->fresh(), app(FechaEmpresa::class)->hoy()->toDateString());
    $datos = ['cliente_id' => BulletScenario::cliente($actor)->id, 'clave_creacion' => (string) Str::uuid(), 'producto_version_id' => $v->id];
    $service = app(\App\Services\SolicitudService::class);
    $s = $service->crear([...$datos, 'comisiones_opcionales' => array_reverse($ids)], $actor)->fresh();
    $antes = Activity::count();
    expect($service->crear([...$datos, 'comisiones_opcionales' => $ids], $actor)->id)->toBe($s->id);
    expect(fn () => $service->crear($datos, $actor))->toThrow(\Illuminate\Validation\ValidationException::class);
    $service->guardar($s, ['lock_version' => $s->lock_version, 'comisiones_opcionales' => array_reverse($ids)], $actor);
    expect(Activity::count())->toBe($antes);
    $service->guardar($s, ['lock_version' => $s->lock_version, 'producto_version_id' => null], $actor);
    expect($s->fresh()->comisiones_opcionales)->toBeNull();
});
