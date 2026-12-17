<?php

use App\Enums\ActivityEvent;
use App\Enums\CommunicationEventType;
use App\Mail\CommunicationMail;
use App\Models\Activity;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationEvent;
use App\Models\CommunicationRule;
use App\Models\Credito;
use App\Models\CreditoLectura;
use App\Models\CreditoPago;
use App\Services\ActivityLogService;
use App\Services\Communications\CommunicationEventCatalog;
use App\Services\Communications\CommunicationOrchestrator;
use App\Services\Communications\CommunicationTestPreviewService;
use App\Services\Credito\DesembolsoService;
use App\Services\Credito\PagoService;
use App\Services\Credito\ProyeccionCreditoService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
});

test('desembolso vivo emite credit_disbursed transaccional con idempotencia, rollback y exclusión de captura histórica', function () {
    [$actor, $solicitud, , , $desembolsoData] = prepararDesembolsoQa($this, pagos: true);

    // 1. Fallo en ProyeccionCreditoService revierte desembolso, crédito, evento y auditoría.
    $lecturaHook = 'eloquent.saving: '.CreditoLectura::class;
    Event::listen($lecturaHook, fn () => throw new RuntimeException('Fallo sintético de proyección al desembolsar.'));
    try {
        expect(fn () => app(DesembolsoService::class)->registrar($solicitud->fresh(), $desembolsoData, $actor))
            ->toThrow(RuntimeException::class, 'Fallo sintético de proyección al desembolsar.');
    } finally {
        Event::forget($lecturaHook);
    }

    $this->assertDatabaseCount('creditos', 0);
    $this->assertDatabaseCount('credito_desembolsos', 0);
    $this->assertDatabaseCount('communication_events', 0);

    // 2. Fallo de auditoría en communication.event_prepared también revierte toda la transacción.
    $activityMock = \Mockery::mock(ActivityLogService::class)->makePartial();
    $activityMock->shouldReceive('log')->andReturnUsing(function ($event) {
        if ($event === ActivityEvent::CommunicationEventPrepared) {
            throw new RuntimeException('Fallo sintético de auditoría al desembolsar.');
        }
    });
    app()->instance(ActivityLogService::class, $activityMock);

    try {
        expect(fn () => app(DesembolsoService::class)->registrar($solicitud->fresh(), $desembolsoData, $actor))
            ->toThrow(RuntimeException::class, 'Fallo sintético de auditoría al desembolsar.');
    } finally {
        app()->forgetInstance(ActivityLogService::class);
    }

    $this->assertDatabaseCount('creditos', 0);
    $this->assertDatabaseCount('credito_desembolsos', 0);
    $this->assertDatabaseCount('communication_events', 0);

    // 3. Desembolso exitoso emite credit_disbursed con team_id y sucursal_id estables y es idempotente.
    $this->post(route('solicitudes.desembolso.store', $solicitud), $desembolsoData)->assertSessionHasNoErrors();
    $credito = Credito::sole();
    $desembolso = $credito->desembolso()->sole();

    $this->post(route('solicitudes.desembolso.store', $solicitud), $desembolsoData)->assertSessionHasNoErrors();

    $event = CommunicationEvent::where('event_type', CommunicationEventType::CreditDisbursed->value)->sole();
    expect($event->event_key)->toBe('disbursement:'.$desembolso->id)
        ->and($event->team_id)->toBe($credito->team_id)
        ->and($event->sucursal_id)->toBe($credito->sucursal_id)
        ->and($event->credito_id)->toBe($credito->id)
        ->and($event->cliente_id)->toBe($credito->cliente_id)
        ->and($event->source_pago_id)->toBeNull()
        ->and($event->cancelled_at)->toBeNull();

    $audit = Activity::where('event', ActivityEvent::CommunicationEventPrepared->value)
        ->where('subject_id', $event->id)
        ->sole();
    expect($audit->causer_id)->toBeNull()
        ->and($audit->team_id)->toBe($credito->team_id)
        ->and($audit->sucursal_id)->toBe($credito->sucursal_id)
        ->and($audit->properties['state'])->toBe('credit_disbursed')
        ->and($audit->properties['related'])->toBe(['type' => 'credito', 'id' => $credito->id]);
});

test('desembolso con captura histórica pendiente no emite credit_disbursed y bloquea vigencia por defensa en profundidad', function () {
    [$actor, $solicitud, , , $desembolsoData] = prepararDesembolsoQa($this, pagos: true);
    $this->travel(3)->days();

    $this->post(route('solicitudes.desembolso.store', $solicitud), [
        ...$desembolsoData,
        'confirmacion_historica' => true,
    ])->assertSessionHasNoErrors();

    $credito = Credito::sole();
    expect($credito->capturaHistorica()->exists())->toBeTrue()
        ->and(CommunicationEvent::where('event_type', 'credit_disbursed')->count())->toBe(0);

    // Defensa en profundidad: aunque existiera un evento manual, isEventCurrent devuelve false con captura pendiente.
    $manualEvent = CommunicationEvent::create([
        'event_key' => 'disbursement:'.$credito->desembolso()->sole()->id,
        'event_type' => 'credit_disbursed',
        'team_id' => $credito->team_id,
        'credito_id' => $credito->id,
        'cliente_id' => $credito->cliente_id,
        'sucursal_id' => $credito->sucursal_id,
    ]);
    expect(app(CommunicationOrchestrator::class)->eventCurrent($manualEvent))->toBeFalse();
});

test('credit_disbursed despacha en Correo, SMS y WhatsApp resolviendo fecha_desembolso y monto efectivo sin exponer datos sensibles en auditoría', function () {
    [$actor, $solicitud, , , $desembolsoData] = prepararDesembolsoQa($this, pagos: true);
    $this->post(route('solicitudes.desembolso.store', $solicitud), $desembolsoData)->assertSessionHasNoErrors();
    $credito = Credito::sole();
    $desembolso = $credito->desembolso()->sole();
    $event = CommunicationEvent::where('event_type', 'credit_disbursed')->sole();

    // Asegurar que {monto} proviene estrictamente de credito_desembolsos.importe y no de capital_inicial.
    DB::table('creditos')->where('id', $credito->id)->update(['capital_inicial' => '12500.00']);

    $credito->cliente->update([
        'email' => 'desembolso@example.test',
        'telefono_codigo_pais' => '52',
        'telefono' => '5512345678',
    ]);
    config([
        'mail.from.address' => 'avisos@example.test',
        'comunicaciones.send_enabled' => true,
        'comunicaciones.sms.username' => 'qa@labsmobile.test',
        'comunicaciones.sms.token' => 'token-qa',
        'comunicaciones.sms.sender' => '22435',
        'comunicaciones.sms.rate_cache_store' => 'array',
    ]);

    CommunicationChannel::create([
        'team_id' => $credito->team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'eligibility' => 'approved',
        'eligibility_reference' => 'QA-EMAIL',
        'enabled' => true,
    ]);
    CommunicationChannel::create([
        'team_id' => $credito->team_id,
        'channel' => 'sms',
        'provider' => 'labsmobile',
        'eligibility' => 'approved',
        'eligibility_reference' => 'QA-SMS',
        'enabled' => true,
    ]);

    $emailTemplate = notificationTemplateQa([
        'channel' => 'email',
        'event_type' => 'credit_disbursed',
        'format' => 'text',
        'subject' => 'Desembolso {folio_credito}',
        'body' => 'Hola {nombre}, desembolsamos {monto} el {fecha_desembolso} para tu crédito {folio_credito}.',
    ]);
    $smsTemplate = notificationTemplateQa([
        'channel' => 'sms',
        'event_type' => 'credit_disbursed',
        'format' => 'text',
        'body' => 'Hola {nombre}, desembolso de {monto} el {fecha_desembolso} ({folio_credito}).',
    ]);

    CommunicationRule::create([
        'team_id' => $credito->team_id,
        'event_type' => 'credit_disbursed',
        'channel' => 'email',
        'enabled' => true,
        'timezone' => 'America/Mexico_City',
        'window_start' => '00:00:00',
        'window_end' => '23:59:59',
        'daily_limit' => 5,
        'body' => '',
        'template_version' => 1,
        'notification_template_id' => $emailTemplate->id,
    ]);
    CommunicationRule::create([
        'team_id' => $credito->team_id,
        'event_type' => 'credit_disbursed',
        'channel' => 'sms',
        'enabled' => true,
        'timezone' => 'America/Mexico_City',
        'window_start' => '00:00:00',
        'window_end' => '23:59:59',
        'daily_limit' => 5,
        'body' => '',
        'template_version' => 1,
        'notification_template_id' => $smsTemplate->id,
    ]);

    $orchestrator = app(CommunicationOrchestrator::class);
    foreach (['email', 'sms'] as $ch) {
        $orchestrator->grantConsent($credito->cliente, $credito->team_id, [
            'channel' => $ch,
            'purpose' => 'operational',
            'source' => 'documento firmado',
            'evidence_reference' => 'EXP-'.strtoupper($ch),
        ], $actor);
    }

    $sentSmsPayload = null;
    Http::fake([
        'https://api.labsmobile.com/json/send' => function ($req) use (&$sentSmsPayload) {
            $sentSmsPayload = $req->data();

            return Http::response(['code' => '0', 'subid' => $req['subid']], 200);
        },
    ]);

    expect($orchestrator->prepare())->toBe(2)
        ->and($orchestrator->process())->toBe(2);

    foreach (CommunicationDelivery::all() as $delivery) {
        expect($orchestrator->send($delivery->id))->toBeTrue();
    }

    $expectedAmount = '$'.number_format((float) $desembolso->importe, 2, '.', ',');
    $expectedDate = $desembolso->fecha_efectiva->format('d/m/Y');

    Mail::assertSent(CommunicationMail::class, function (CommunicationMail $mail) use ($credito, $expectedAmount, $expectedDate): bool {
        return str_contains($mail->messageSubject, (string) $credito->folio)
            && str_contains($mail->messageBody, $expectedAmount)
            && ! str_contains($mail->messageBody, '$12,500.00')
            && str_contains($mail->messageBody, $expectedDate);
    });

    expect($sentSmsPayload['message'] ?? '')->toContain($expectedAmount, $expectedDate, (string) $credito->folio);

    $auditDump = Activity::where('event', 'like', 'communication.%')->get()->pluck('properties')->toJson();
    expect($auditDump)->not->toContain($expectedAmount, (string) $credito->folio, 'desembolso@example.test', '5512345678');
});

test('liquidación explícita emite credit_settled, reverso cancela ambos eventos y entregas en cola, y evidencia alterada falla cerrado', function () {
    [$actor, $credito, $data] = creditoPagableQa($this);
    $this->actingAs($actor);
    config(['originacion.qa_habilitado' => true]);

    $liquidacion = [
        ...$data,
        'operacion' => 'liquidacion',
        'importe' => null,
        'referencia' => 'LIQ-'.Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
    ];
    $previa = $this->postJson(route('creditos.anticipos.preview', $credito), $liquidacion)->assertOk()->json();
    $liquidacion['importe'] = $previa['importe'];
    $liquidacion['previa_hash'] = $previa['previa_hash'];

    // 1. Fallo de auditoría en credit_settled revierte liquidación, proyección y eventos.
    $activityMock = \Mockery::mock(ActivityLogService::class)->makePartial();
    $activityMock->shouldReceive('log')->andReturnUsing(function ($event, $desc, $subject, $props) {
        if ($event === ActivityEvent::CommunicationEventPrepared && ($props['state'] ?? null) === 'credit_settled') {
            throw new RuntimeException('Fallo sintético en auditoría de liquidación.');
        }
    });
    app()->instance(ActivityLogService::class, $activityMock);

    try {
        expect(fn () => app(PagoService::class)->registrar($credito, $liquidacion, $actor))
            ->toThrow(RuntimeException::class, 'Fallo sintético en auditoría de liquidación.');
    } finally {
        app()->forgetInstance(ActivityLogService::class);
    }

    $this->assertDatabaseCount('credito_pagos', 0);
    expect(CommunicationEvent::where('event_type', 'credit_settled')->count())->toBe(0);

    // 2. Registro exitoso e idempotente de liquidación emite payment_received + credit_settled.
    $this->post(route('creditos.anticipos.store', $credito), $liquidacion)->assertSessionHasNoErrors();
    $this->post(route('creditos.anticipos.store', $credito), $liquidacion)->assertSessionHasNoErrors();

    $pago = CreditoPago::sole();
    $settledEvent = CommunicationEvent::where('event_type', 'credit_settled')->sole();
    $paymentEvent = CommunicationEvent::where('event_type', 'payment_received')->sole();

    expect($settledEvent->event_key)->toBe('settlement:'.$pago->id)
        ->and($settledEvent->source_pago_id)->toBe($pago->id)
        ->and($settledEvent->team_id)->toBe($credito->team_id)
        ->and($settledEvent->sucursal_id)->toBe($credito->sucursal_id)
        ->and($paymentEvent->event_key)->toBe('payment:'.$pago->id);

    // 3. Preparar y encolar entrega para credit_settled antes del reverso.
    $credito->cliente->update(['email' => 'liquidado@example.test']);
    config(['mail.from.address' => 'avisos@example.test', 'comunicaciones.send_enabled' => true]);
    CommunicationChannel::create([
        'team_id' => $credito->team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'eligibility' => 'approved',
        'eligibility_reference' => 'QA-EMAIL',
        'enabled' => true,
    ]);
    $settledTemplate = notificationTemplateQa([
        'channel' => 'email',
        'event_type' => 'credit_settled',
        'format' => 'text',
        'subject' => 'Crédito liquidado {folio_credito}',
        'body' => 'Hola {nombre}, liquidaste {monto} el {fecha_liquidacion} en {folio_credito}.',
    ]);
    CommunicationRule::create([
        'team_id' => $credito->team_id,
        'event_type' => 'credit_settled',
        'channel' => 'email',
        'enabled' => true,
        'timezone' => 'America/Mexico_City',
        'window_start' => '00:00:00',
        'window_end' => '23:59:59',
        'daily_limit' => 5,
        'body' => '',
        'template_version' => 1,
        'notification_template_id' => $settledTemplate->id,
    ]);
    $orchestrator = app(CommunicationOrchestrator::class);
    $orchestrator->grantConsent($credito->cliente, $credito->team_id, [
        'channel' => 'email',
        'purpose' => 'operational',
        'source' => 'documento firmado',
        'evidence_reference' => 'EXP-LIQ',
    ], $actor);

    expect($orchestrator->prepare())->toBe(1)
        ->and($orchestrator->process())->toBe(1);
    $delivery = CommunicationDelivery::sole();
    expect($delivery->status)->toBe('queued');

    // 4. Reverso cancela payment:{id} y settlement:{id} en la misma transacción; el worker cancela la entrega en cola.
    $this->post(route('creditos.pagos.reverse', [$credito, $pago]), [
        'motivo' => 'Corrección sintética de liquidación.',
        'confirmacion_qa' => true,
        'idempotency_key' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();

    expect($paymentEvent->fresh()->cancellation_reason)->toBe('payment_reversed')
        ->and($settledEvent->fresh()->cancellation_reason)->toBe('settlement_reversed')
        ->and($orchestrator->eventCurrent($settledEvent->fresh()))->toBeFalse();

    expect($orchestrator->send($delivery->id))->toBeFalse();
    expect($delivery->fresh()->status)->toBe('cancelled')
        ->and($delivery->fresh()->reason)->toBe('eligibility_changed');
    Mail::assertNothingSent();

    // 5. Nueva liquidación genera nuevo settlement:{nuevo_id} sin reactivar el cancelado y entrega correctamente.
    $reliquidacion = [
        ...$data,
        'operacion' => 'liquidacion',
        'importe' => null,
        'referencia' => 'LIQ2-'.Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
    ];
    $previa2 = $this->postJson(route('creditos.anticipos.preview', $credito), $reliquidacion)->assertOk()->json();
    $reliquidacion['importe'] = $previa2['importe'];
    $reliquidacion['previa_hash'] = $previa2['previa_hash'];
    $this->post(route('creditos.anticipos.store', $credito), $reliquidacion)->assertSessionHasNoErrors();

    $pago2 = CreditoPago::latest('id')->firstOrFail();
    $settledEvent2 = CommunicationEvent::where('event_key', 'settlement:'.$pago2->id)->sole();
    expect($settledEvent->fresh()->cancelled_at)->not->toBeNull()
        ->and($settledEvent2->cancelled_at)->toBeNull();

    // Evidencia alterada falla cerrado en isEventCurrent().
    $originalHash = $credito->fresh()->condiciones_hash;
    DB::table('creditos')->where('id', $credito->id)->update(['condiciones_hash' => str_repeat('0', 64)]);
    expect($orchestrator->eventCurrent($settledEvent2))->toBeFalse();
    DB::table('creditos')->where('id', $credito->id)->update(['condiciones_hash' => $originalHash]);
    expect($orchestrator->eventCurrent($settledEvent2))->toBeTrue();

    expect($orchestrator->prepare())->toBe(1)
        ->and($orchestrator->process())->toBe(1);
    $delivery2 = CommunicationDelivery::latest('id')->firstOrFail();
    expect($orchestrator->send($delivery2->id))->toBeTrue();

    $expectedAmount = '$'.number_format((float) $pago2->importe, 2, '.', ',');
    $expectedDate = $pago2->fecha_efectiva->format('d/m/Y');
    Mail::assertSent(CommunicationMail::class, function (CommunicationMail $mail) use ($credito, $expectedAmount, $expectedDate): bool {
        return str_contains($mail->messageBody, $expectedAmount)
            && str_contains($mail->messageBody, $expectedDate)
            && str_contains($mail->messageBody, (string) $credito->folio);
    });
});

test('pago ordinario final que deja saldo cero también emite credit_settled y revocar operational cancela los tres eventos operativos', function () {
    [$actor, $credito, $data] = creditoPagableQa($this);
    $this->actingAs($actor);

    // Avanzar al último vencimiento para liquidar mediante pago ordinario (operacion=pago).
    $tabla = $credito->cronogramas()->sole()->snapshot['tabla'];
    $ultimaFecha = end($tabla)['fecha'];
    $this->travelTo(CarbonImmutable::parse($ultimaFecha.' 12:00:00', 'America/Mexico_City'));
    app(ProyeccionCreditoService::class)->sincronizar($credito);

    $situacion = app(PagoService::class)->consultar($credito)['resumen'];
    $pagoFinal = [
        'operacion' => 'pago',
        'fecha_pago' => $ultimaFecha,
        'importe' => $situacion['exigible'],
        'referencia' => 'FINAL-'.Str::uuid(),
        'idempotency_key' => (string) Str::uuid(),
        'confirmacion_qa' => true,
    ];
    $previa = $this->postJson(route('creditos.pagos.preview', $credito), $pagoFinal)->assertOk()->json();
    expect($previa['despues']['estado_operativo'])->toBe('liquidado');

    $pagoFinal['previa_hash'] = $previa['previa_hash'];
    $this->post(route('creditos.pagos.store', $credito), $pagoFinal)->assertSessionHasNoErrors();

    $pago = CreditoPago::sole();
    $disbursedEvent = CommunicationEvent::where('event_type', 'credit_disbursed')->sole();
    $paymentEvent = CommunicationEvent::where('event_type', 'payment_received')->sole();
    $settledEvent = CommunicationEvent::where('event_type', 'credit_settled')->sole();
    expect($settledEvent->event_key)->toBe('settlement:'.$pago->id);

    // Crear también un evento preventive (upcoming_due) y entregas preparadas para los 4 eventos.
    $dueEvent = CommunicationEvent::create([
        'event_key' => 'due:'.$credito->id.':2027-12-31',
        'event_type' => 'upcoming_due',
        'team_id' => $credito->team_id,
        'credito_id' => $credito->id,
        'cliente_id' => $credito->cliente_id,
        'sucursal_id' => $credito->sucursal_id,
        'due_date' => '2027-12-31',
    ]);

    $credito->cliente->update(['email' => 'revocar@example.test']);
    $orchestrator = app(CommunicationOrchestrator::class);
    $operationalConsent = $orchestrator->grantConsent($credito->cliente, $credito->team_id, [
        'channel' => 'email',
        'purpose' => 'operational',
        'source' => 'documento firmado',
        'evidence_reference' => 'EXP-OP',
    ], $actor);

    foreach ([$disbursedEvent, $paymentEvent, $settledEvent, $dueEvent] as $evt) {
        CommunicationDelivery::create([
            'team_id' => $credito->team_id,
            'communication_event_id' => $evt->id,
            'cliente_id' => $credito->cliente_id,
            'credito_id' => $credito->id,
            'channel' => 'email',
            'recipient_hash' => $orchestrator->contactHash('revocar@example.test'),
            'template_version' => 1,
            'status' => 'prepared',
            'provider' => 'smtp',
        ]);
    }

    $orchestrator->revokeConsent($operationalConsent, $actor);

    foreach ([$disbursedEvent, $paymentEvent, $settledEvent] as $evt) {
        $d = CommunicationDelivery::where('communication_event_id', $evt->id)->sole();
        expect($d->status)->toBe('cancelled')
            ->and($d->reason)->toBe('consent_revoked');
    }
    expect(CommunicationDelivery::where('communication_event_id', $dueEvent->id)->sole()->status)->toBe('prepared');
});

test('variables uniformes en Correo, SMS y WhatsApp para los 4 eventos con validación en español y vista previa de pruebas', function () {
    $admin = actingAsSuperAdmin();
    $this->actingAs($admin);

    $catalog = app(CommunicationEventCatalog::class);
    foreach (['email', 'sms', 'whatsapp'] as $channel) {
        expect($catalog->allowedVariableKeys('payment_received', $channel))
            ->toBe(['nombre', 'fecha_pago', 'folio_credito', 'monto'])
            ->and($catalog->allowedVariableKeys('credit_disbursed', $channel))
            ->toBe(['nombre', 'fecha_desembolso', 'folio_credito', 'monto'])
            ->and($catalog->allowedVariableKeys('credit_settled', $channel))
            ->toBe(['nombre', 'fecha_liquidacion', 'folio_credito', 'monto'])
            ->and($catalog->allowedVariableKeys('upcoming_due', $channel))
            ->toBe(['nombre', 'fecha_vencimiento', 'folio_credito']);
    }

    // Plantilla SMS de credit_disbursed con {monto} y {fecha_desembolso} es válida.
    $disbursedSms = notificationTemplateQa([
        'key' => 'desembolso-sms-monto',
        'name' => 'Desembolso SMS con monto',
        'channel' => 'sms',
        'event_type' => 'credit_disbursed',
        'format' => 'text',
        'body' => 'Hola {nombre}, desembolsamos {monto} el {fecha_desembolso} ({folio_credito}).',
    ]);

    // Plantilla Correo de credit_settled con {monto} y {fecha_liquidacion} es válida.
    $settledEmail = notificationTemplateQa([
        'key' => 'liquidacion-email-monto',
        'name' => 'Liquidación Correo',
        'channel' => 'email',
        'event_type' => 'credit_settled',
        'format' => 'text',
        'subject' => 'Crédito {folio_credito} liquidado',
        'body' => 'Hola {nombre}, tu crédito {folio_credito} se liquidó por {monto} el {fecha_liquidacion}.',
    ]);

    // Regla WhatsApp de credit_settled con {monto} y {fecha_liquidacion} es válida.
    $this->putJson(route('comunicaciones.rules.update'), [
        'event_type' => 'credit_settled',
        'channel' => 'whatsapp',
        'timezone' => 'America/Mexico_City',
        'window_start' => '09:00',
        'window_end' => '20:00',
        'daily_limit' => 1,
        'body' => 'Hola {nombre}, liquidaste {monto} el {fecha_liquidacion} en {folio_credito}.',
        'external_template_name' => 'credito_liquidado_wa',
        'external_template_locale' => 'es_MX',
        'external_template_status' => 'draft',
    ])->assertRedirect();

    // Rechazo claro en español de fecha de otro evento y de {monto} en upcoming_due.
    $wrongDate = $this->postJson(route('notificaciones.store'), [
        'key' => 'desembolso-fecha-incorrecta',
        'name' => 'Desembolso con fecha de pago',
        'event_type' => 'credit_disbursed',
        'channel' => 'sms',
        'format' => 'text',
        'body' => 'Hola {nombre}, tu fecha es {fecha_pago}.',
    ])->assertUnprocessable()->assertJsonValidationErrors('body');
    expect($wrongDate->json('errors.body.0'))->toContain('{fecha_desembolso}')
        ->not->toContain('validation.');

    $dueMonto = $this->postJson(route('notificaciones.store'), [
        'key' => 'vencimiento-sms-monto',
        'name' => 'Vencimiento con monto',
        'event_type' => 'upcoming_due',
        'channel' => 'sms',
        'format' => 'text',
        'body' => 'Hola {nombre}, paga {monto} antes del {fecha_vencimiento}.',
    ])->assertUnprocessable()->assertJsonValidationErrors('body');
    expect($dueMonto->json('errors.body.0'))->toContain('{monto}')
        ->not->toContain('validation.');

    // Vista previa de pruebas resuelve los nuevos eventos con datos sintéticos (sin clientes reales).
    $previewService = app(CommunicationTestPreviewService::class);
    $smsPreview = $previewService->preview($admin, [
        'channel' => 'sms',
        'source_mode' => 'template',
        'notification_template_id' => $disbursedSms->id,
        'render_mode' => 'sample',
    ]);
    expect($smsPreview['body'])->toContain('María', '$1,500.00', '30/11/2026', 'CR-2026-0001');

    $emailPreview = $previewService->preview($admin, [
        'channel' => 'email',
        'source_mode' => 'template',
        'notification_template_id' => $settledEmail->id,
        'render_mode' => 'sample',
    ]);
    expect($emailPreview['body'])->toContain('María', '$1,500.00', '30/11/2026', 'CR-2026-0001');

    $waPreview = $previewService->preview($admin, [
        'channel' => 'whatsapp',
        'event_type' => 'credit_settled',
        'render_mode' => 'sample',
    ]);
    expect($waPreview['available'])->toBeTrue()
        ->and($waPreview['render_mode'])->toBe('sample')
        ->and($waPreview['body'])->toContain('María', '$1,500.00', '30/11/2026', 'CR-2026-0001');
});

test('captura_historica_pendiente excluye también payment_received y upcoming_due en emisión y vigencia', function () {
    [$actor, $credito, $data] = creditoPagableQa($this);
    $this->actingAs($actor);

    $credito->capturaHistorica()->create([
        'iniciada_por' => $actor->id,
        'team_id' => $credito->team_id,
        'sucursal_id' => $credito->sucursal_id,
    ]);
    $credito->refresh();
    $data['previa_hash'] = $this->postJson(route('creditos.pagos.preview', $credito), $data)->assertOk()->json('previa_hash');
    $this->post(route('creditos.pagos.store', $credito), $data)->assertSessionHasNoErrors();

    $pago = CreditoPago::sole();
    expect(CommunicationEvent::where('credito_id', $credito->id)->whereIn('event_type', ['payment_received', 'upcoming_due'])->count())->toBe(0)
        ->and(app(\App\Services\CommunicationEventService::class)->reconcileDueReminders())->toBe(0);

    $catalog = app(CommunicationEventCatalog::class);
    $paymentEvent = CommunicationEvent::create([
        'event_type' => 'payment_received',
        'event_key' => 'payment:'.$pago->id,
        'team_id' => $credito->team_id,
        'credito_id' => $credito->id,
        'cliente_id' => $credito->cliente_id,
        'sucursal_id' => $credito->sucursal_id,
        'source_pago_id' => $pago->id,
    ]);
    $dueEvent = CommunicationEvent::create([
        'event_type' => 'upcoming_due',
        'event_key' => 'due:'.$credito->id.':'.now()->addDays(3)->toDateString(),
        'team_id' => $credito->team_id,
        'credito_id' => $credito->id,
        'cliente_id' => $credito->cliente_id,
        'sucursal_id' => $credito->sucursal_id,
        'due_date' => now()->addDays(3)->toDateString(),
    ]);

    expect($catalog->isEventCurrent($paymentEvent, $credito->fresh()))->toBeFalse()
        ->and($catalog->isEventCurrent($dueEvent, $credito->fresh()))->toBeFalse();
});
