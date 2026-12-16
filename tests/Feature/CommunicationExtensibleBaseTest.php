<?php

use App\Enums\CommunicationConsentPurpose;
use App\Enums\CommunicationEventType;
use App\Mail\CommunicationMail;
use App\Models\Activity;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationConsent;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationEvent;
use App\Models\CommunicationRule;
use App\Models\CreditoPago;
use App\Models\NotificationTemplate;
use App\Services\Communications\ChannelRegistry;
use App\Services\Communications\CommunicationEventCatalog;
use App\Services\Communications\CommunicationOrchestrator;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
});

test('ChannelRegistry registra los 3 drivers canónicos y delega checkConnection de Meta sin HTTP directo en el controlador', function () {
    $registry = app(ChannelRegistry::class);

    expect($registry->keys())->toBe(['email', 'sms', 'whatsapp'])
        ->and($registry->templateChannelKeys())->toBe(['email', 'sms'])
        ->and($registry->checkableChannelKeys())->toBe(['sms', 'whatsapp'])
        ->and(array_keys($registry->capabilities()))->toBe(['email', 'sms', 'whatsapp']);

    $controllerSource = file_get_contents(app_path('Http/Controllers/CommunicationController.php'));
    expect($controllerSource)->not->toContain('Http::');

    $admin = actingAsSuperAdmin();
    $whatsapp = CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'whatsapp',
        'provider' => 'meta_cloud',
        'sender' => '123456',
        'eligibility' => 'approved',
        'eligibility_reference' => 'META-OK',
        'enabled' => false,
        'secret' => json_encode([
            'token' => 'token-qa',
            'api_version' => 'v27.0',
            'waba_id' => '654321',
            'phone_number_id' => '123456',
            'app_secret' => 'app-qa',
            'verify_token' => 'verify-qa',
        ]),
    ]);

    Http::fakeSequence()
        ->push(['data' => [['name' => 'pago_qa']]], 200)
        ->push(['error' => ['message' => 'fallo']], 500);

    $this->actingAs($admin)
        ->post(route('comunicaciones.connection.check'), ['channel' => 'whatsapp'])
        ->assertSessionHas('communication_notice_severity', 'success');

    $checkedAt = $whatsapp->fresh()->checked_at;
    expect($checkedAt)->not->toBeNull();

    // En WhatsApp, un fallo posterior conserva checked_at previo (contrato Meta intacto).
    $this->actingAs($admin)
        ->post(route('comunicaciones.connection.check'), ['channel' => 'whatsapp'])
        ->assertSessionHas('communication_notice_severity', 'error');

    expect($whatsapp->fresh()->checked_at?->toIso8601String())->toBe($checkedAt->toIso8601String());
    expect(Activity::where('event', 'communication.test_sent')->count())->toBe(2);
});

test('CommunicationEventCatalog alimenta props de Inertia en Comunicaciones, Plantillas y Ficha de cliente', function () {
    $admin = actingAsSuperAdmin();
    $client = Cliente::factory()->create([
        'sucursal_id' => $admin->current_sucursal_id,
        'email' => 'cliente.catalogo@example.test',
    ]);

    $this->actingAs($admin)
        ->get(route('comunicaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('communicationCatalog.channels.0.value', 'email')
            ->where('communicationCatalog.channels.1.value', 'sms')
            ->where('communicationCatalog.channels.2.value', 'whatsapp')
            ->has('communicationCatalog.events', 4)
            ->where('communicationCatalog.events.0.value', CommunicationEventType::PaymentReceived->value)
            ->where('communicationCatalog.events.1.value', CommunicationEventType::UpcomingDue->value)
            ->where('communicationCatalog.events.1.supports_lead_days', true)
            ->where('communicationCatalog.events.2.value', CommunicationEventType::CreditDisbursed->value)
            ->where('communicationCatalog.events.3.value', CommunicationEventType::CreditSettled->value)
            ->has('communicationCatalog.purposes', 4)
            ->where('communicationCatalog.purposes.0.value', CommunicationConsentPurpose::Operational->value)
            ->where('communicationCatalog.purposes.1.value', CommunicationConsentPurpose::Preventive->value)
            ->where('communicationCatalog.purposes.2.value', CommunicationConsentPurpose::Security->value)
            ->where('communicationCatalog.purposes.3.value', CommunicationConsentPurpose::ServiceUpdates->value));

    $this->actingAs($admin)
        ->get(route('notificaciones.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('templateCatalog.channels', 2)
            ->has('templateCatalog.events', 4)
            ->where('templateCatalog.events.0.value', 'payment_received')
            ->has('templateCatalog.events.0.variables_by_channel.email', 4)
            ->has('templateCatalog.events.0.variables_by_channel.sms', 4)
            ->has('templateCatalog.events.1.variables_by_channel.email', 3)
            ->has('templateCatalog.events.1.variables_by_channel.sms', 3)
            ->has('templateCatalog.events.2.variables_by_channel.sms', 4)
            ->has('templateCatalog.events.3.variables_by_channel.sms', 4)
            ->where('templateCatalog.events.0.variables_by_channel.sms.3.clave', 'monto')
            ->where('templateCatalog.events.0.variables_by_channel.sms.3.consumo_aproximado', '~8–14 caracteres'));

    $this->actingAs($admin)
        ->get(route('clientes.show', $client))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('communicationCatalog.purposes.security', CommunicationConsentPurpose::Security->label())
            ->where('communicationCatalog.purposes.service_updates', CommunicationConsentPurpose::ServiceUpdates->label()));
});

test('la política uniforme de variables permite monto en todos los canales para eventos transaccionales y lo bloquea en upcoming_due', function () {
    $admin = actingAsSuperAdmin();

    // 1. payment_received + email permite {nombre}, {fecha_pago}, {folio_credito} y {monto}
    $this->actingAs($admin)->postJson(route('notificaciones.store'), [
        'key' => 'pago-email-monto',
        'name' => 'Confirmación de pago con monto',
        'event_type' => 'payment_received',
        'channel' => 'email',
        'format' => 'text',
        'subject' => 'Pago confirmado del crédito {folio_credito}',
        'body' => 'Hola {nombre}, recibimos tu pago de {monto} el {fecha_pago} para el crédito {folio_credito}.',
    ])->assertRedirect();

    expect(NotificationTemplate::where('key', 'pago-email-monto')->exists())->toBeTrue();

    // 2. payment_received + sms también permite {monto}
    $this->actingAs($admin)->postJson(route('notificaciones.store'), [
        'key' => 'pago-sms-monto',
        'name' => 'SMS con monto permitido',
        'event_type' => 'payment_received',
        'channel' => 'sms',
        'format' => 'text',
        'body' => 'Hola {nombre}, recibimos {monto} el {fecha_pago} ({folio_credito}).',
    ])->assertRedirect();

    expect(NotificationTemplate::where('key', 'pago-sms-monto')->exists())->toBeTrue();

    // 3. upcoming_due rechaza {monto} en todos los canales
    $dueMonto = $this->actingAs($admin)->postJson(route('notificaciones.store'), [
        'key' => 'due-email-monto',
        'name' => 'Vencimiento con monto',
        'event_type' => 'upcoming_due',
        'channel' => 'email',
        'format' => 'text',
        'subject' => 'Vencimiento {folio_credito}',
        'body' => 'Hola {nombre}, vence {monto} el {fecha_vencimiento}.',
    ])->assertUnprocessable()->assertJsonValidationErrors('body');

    expect($dueMonto->json('errors.body.0'))->toContain('{monto}')
        ->not->toContain('validation.');

    // 4. WhatsApp permite {monto}, {folio_credito} y {fecha_pago} en payment_received y rechaza {monto} en upcoming_due
    $waDueMonto = $this->actingAs($admin)->putJson(route('comunicaciones.rules.update'), [
        'event_type' => 'upcoming_due',
        'channel' => 'whatsapp',
        'lead_days' => 3,
        'timezone' => 'America/Mexico_City',
        'window_start' => '09:00',
        'window_end' => '20:00',
        'daily_limit' => 1,
        'body' => 'Hola {nombre}, vence {monto} el {fecha_vencimiento}.',
        'external_template_name' => 'due_wa_monto',
        'external_template_locale' => 'es_MX',
        'external_template_status' => 'draft',
    ])->assertUnprocessable()->assertJsonValidationErrors('body');

    expect($waDueMonto->json('errors.body.0'))->toContain('{monto}')
        ->not->toContain('validation.');

    $this->actingAs($admin)->putJson(route('comunicaciones.rules.update'), [
        'event_type' => 'payment_received',
        'channel' => 'whatsapp',
        'timezone' => 'America/Mexico_City',
        'window_start' => '09:00',
        'window_end' => '20:00',
        'daily_limit' => 1,
        'body' => 'Hola {nombre}, confirmamos tu pago de {monto} del {fecha_pago} en el crédito {folio_credito}.',
        'external_template_name' => 'pago_wa_ok',
        'external_template_locale' => 'es_MX',
        'external_template_status' => 'draft',
    ])->assertRedirect();

    expect(CommunicationRule::where('channel', 'whatsapp')->where('event_type', 'payment_received')->exists())->toBeTrue();
});

test('el envío real de pago por Correo resuelve fecha_pago, folio_credito y monto sin registrar datos sensibles en auditoría', function () {
    [$actor, $credit, $event] = communicationReadyPayment($this);
    $this->actingAs($actor);

    $template = notificationTemplateQa([
        'channel' => 'email',
        'event_type' => 'payment_received',
        'format' => 'text',
        'subject' => 'Pago del crédito {folio_credito}',
        'body' => 'Hola {nombre}, recibimos {monto} el {fecha_pago} para {folio_credito}.',
    ]);
    CommunicationRule::sole()->update(['notification_template_id' => $template->id]);

    $orchestrator = app(CommunicationOrchestrator::class);
    $orchestrator->grantConsent($credit->cliente, $credit->team_id, [
        'channel' => 'email',
        'purpose' => 'operational',
        'source' => 'documento firmado',
        'evidence_reference' => 'EXP-1',
    ], $actor);

    config(['comunicaciones.send_enabled' => true]);
    expect($orchestrator->prepare())->toBe(1)
        ->and($orchestrator->process())->toBe(1);

    $delivery = CommunicationDelivery::sole();
    expect($orchestrator->send($delivery->id))->toBeTrue();

    $pago = CreditoPago::findOrFail($event->source_pago_id);
    $expectedAmount = '$'.number_format((float) $pago->importe, 2, '.', ',');
    $expectedDate = $pago->fecha_efectiva->format('d/m/Y');

    Mail::assertSent(CommunicationMail::class, function (CommunicationMail $mail) use ($credit, $expectedAmount, $expectedDate): bool {
        return str_contains($mail->messageSubject, (string) $credit->folio)
            && str_contains($mail->messageBody, $expectedAmount)
            && str_contains($mail->messageBody, $expectedDate)
            && str_contains($mail->messageBody, (string) $credit->folio);
    });

    $auditDump = Activity::where('event', 'like', 'communication.%')->get()->pluck('properties')->toJson();
    expect($auditDump)->not->toContain($expectedAmount, (string) $credit->folio, 'acreditada@example.test');
});

test('consentimientos soporta 4 finalidades independientes y revokeConsent cancela pendientes consultando CommunicationEventCatalog', function () {
    [$actor, $credit, $paymentEvent] = communicationReadyPayment($this);
    $this->actingAs($actor);
    $client = $credit->cliente;

    // Registrar las 4 finalidades independientes por vía HTTP
    foreach (CommunicationConsentPurpose::values() as $purpose) {
        $this->post(route('comunicaciones.consents.store', $client), [
            'channel' => 'email',
            'purpose' => $purpose,
            'source' => 'documento firmado',
            'evidence_reference' => 'EVID-'.strtoupper($purpose),
        ])->assertSessionHasNoErrors();
    }

    expect(CommunicationConsent::where('cliente_id', $client->id)->whereNull('revoked_at')->count())->toBe(4);

    // Crear también un evento upcoming_due + entregas preparadas para ambos eventos
    $dueEvent = CommunicationEvent::create([
        'event_key' => 'due:'.$credit->id.':2026-12-20',
        'event_type' => 'upcoming_due',
        'team_id' => $credit->team_id,
        'credito_id' => $credit->id,
        'cliente_id' => $client->id,
        'sucursal_id' => $credit->sucursal_id,
        'due_date' => '2026-12-20',
    ]);

    $paymentDelivery = CommunicationDelivery::create([
        'team_id' => $credit->team_id,
        'communication_event_id' => $paymentEvent->id,
        'cliente_id' => $client->id,
        'credito_id' => $credit->id,
        'channel' => 'email',
        'recipient_hash' => hash('sha256', 'test'),
        'template_version' => 1,
        'status' => 'prepared',
        'provider' => 'smtp',
    ]);
    $dueDelivery = CommunicationDelivery::create([
        'team_id' => $credit->team_id,
        'communication_event_id' => $dueEvent->id,
        'cliente_id' => $client->id,
        'credito_id' => $credit->id,
        'channel' => 'email',
        'recipient_hash' => hash('sha256', 'test'),
        'template_version' => 1,
        'status' => 'queued',
        'provider' => 'smtp',
    ]);

    $catalog = app(CommunicationEventCatalog::class);
    expect($catalog->eventTypesForPurpose('security'))->toBe([])
        ->and($catalog->eventTypesForPurpose('service_updates'))->toBe([])
        ->and($catalog->eventTypesForPurpose('operational'))->toBe(['payment_received', 'credit_disbursed', 'credit_settled'])
        ->and($catalog->eventTypesForPurpose('preventive'))->toBe(['upcoming_due']);

    // 1. Revocar security y service_updates (sin eventos mapeados hoy) no toca entregas de operational ni preventive
    $securityConsent = CommunicationConsent::where('cliente_id', $client->id)->where('purpose', 'security')->sole();
    $updatesConsent = CommunicationConsent::where('cliente_id', $client->id)->where('purpose', 'service_updates')->sole();

    $this->patch(route('comunicaciones.consents.revoke', [$client, $securityConsent]))->assertSessionHasNoErrors();
    $this->patch(route('comunicaciones.consents.revoke', [$client, $updatesConsent]))->assertSessionHasNoErrors();

    expect($securityConsent->fresh()->revoked_at)->not->toBeNull()
        ->and($updatesConsent->fresh()->revoked_at)->not->toBeNull()
        ->and($paymentDelivery->fresh()->status)->toBe('prepared')
        ->and($dueDelivery->fresh()->status)->toBe('queued');

    // 2. Revocar operational cancela solo payment_received y deja intacto upcoming_due
    $operationalConsent = CommunicationConsent::where('cliente_id', $client->id)->where('purpose', 'operational')->sole();
    $this->patch(route('comunicaciones.consents.revoke', [$client, $operationalConsent]))->assertSessionHasNoErrors();

    expect($paymentDelivery->fresh()->status)->toBe('cancelled')
        ->and($paymentDelivery->fresh()->reason)->toBe('consent_revoked')
        ->and($dueDelivery->fresh()->status)->toBe('queued');

    // 3. Revocar preventive cancela upcoming_due
    $preventiveConsent = CommunicationConsent::where('cliente_id', $client->id)->where('purpose', 'preventive')->sole();
    $this->patch(route('comunicaciones.consents.revoke', [$client, $preventiveConsent]))->assertSessionHasNoErrors();

    expect($dueDelivery->fresh()->status)->toBe('cancelled')
        ->and($dueDelivery->fresh()->reason)->toBe('consent_revoked')
        ->and(Activity::where('event', 'communication.consent_revoked')->count())->toBe(4);
});

test('rechaza finalidad inválida con error claro en español', function () {
    $admin = actingAsSuperAdmin();
    $client = Cliente::factory()->create([
        'sucursal_id' => $admin->current_sucursal_id,
        'email' => 'cliente.invalido@example.test',
    ]);

    $response = $this->actingAs($admin)->postJson(route('comunicaciones.consents.store', $client), [
        'channel' => 'email',
        'purpose' => 'marketing_invalido',
        'source' => 'documento firmado',
        'evidence_reference' => 'EVID-BAD',
    ])->assertUnprocessable()->assertJsonValidationErrors('purpose');

    expect($response->json('errors.purpose.0'))->not->toContain('validation.');
});

test('regresiones de revisión: SMS resuelve monto sin filtrarlo en auditoría, versiones heredadas inválidas se cancelan, llaves malformadas se rechazan y JSON no escalar de Meta devuelve 422', function () {
    [$actor, $credit, $event] = communicationReadyPayment($this);
    $this->actingAs($actor);

    // 1. Envío SMS de payment_received resuelve {monto} en el mensaje cifrado sin filtrarlo en auditoría
    $credit->cliente->update(['telefono_codigo_pais' => '52', 'telefono' => '5512345678']);
    config([
        'comunicaciones.send_enabled' => true,
        'comunicaciones.sms.username' => 'qa@labsmobile.test',
        'comunicaciones.sms.token' => 'token-qa',
        'comunicaciones.sms.sender' => '22435',
        'comunicaciones.sms.rate_cache_store' => 'array',
    ]);
    CommunicationChannel::create([
        'team_id' => $credit->team_id,
        'channel' => 'sms',
        'provider' => 'labsmobile',
        'eligibility' => 'approved',
        'eligibility_reference' => 'SMS-OK',
        'enabled' => true,
    ]);
    $smsTemplate = notificationTemplateQa([
        'channel' => 'sms',
        'event_type' => 'payment_received',
        'format' => 'text',
        'body' => 'Hola {nombre}, pago de {monto} del {fecha_pago} en {folio_credito}.',
    ]);
    CommunicationRule::create([
        'team_id' => $credit->team_id,
        'event_type' => 'payment_received',
        'channel' => 'sms',
        'enabled' => true,
        'timezone' => 'America/Mexico_City',
        'window_start' => '09:00:00',
        'window_end' => '20:00:00',
        'daily_limit' => 5,
        'body' => '',
        'template_version' => 1,
        'notification_template_id' => $smsTemplate->id,
    ]);
    $orchestrator = app(CommunicationOrchestrator::class);
    $orchestrator->grantConsent($credit->cliente, $credit->team_id, [
        'channel' => 'sms',
        'purpose' => 'operational',
        'source' => 'documento firmado',
        'evidence_reference' => 'EXP-SMS',
    ], $actor);

    Http::fake([
        'https://api.labsmobile.com/json/send' => fn ($req) => Http::response([
            'code' => '0',
            'subid' => $req['subid'],
        ], 200),
    ]);

    expect($orchestrator->prepare())->toBeGreaterThanOrEqual(1);
    $smsDelivery = CommunicationDelivery::where('channel', 'sms')->sole();
    $smsDelivery->update(['status' => 'queued', 'queued_at' => now()]);
    expect($orchestrator->send($smsDelivery->id))->toBeTrue();

    $snapshot = $smsDelivery->fresh()->message_snapshot;
    expect($snapshot['variables'])->toHaveKey('monto')
        ->and($snapshot['body'])->toContain('$');
    $auditDump = Activity::where('event', 'like', 'communication.%')->get()->pluck('properties')->toJson();
    expect($auditDump)->not->toContain('$', '5512345678');

    // 2. Plantilla heredada con {fecha_vencimiento} en payment_received se cancela al enviar (notification_content_invalid)
    $emailRule = CommunicationRule::where('channel', 'email')->sole();
    $emailRule->update(['daily_limit' => 5]);
    $legacyEmailVersion = $emailRule->notificationTemplate->activeVersion;
    Illuminate\Support\Facades\DB::table('notification_template_versions')
        ->where('id', $legacyEmailVersion->id)
        ->update(['body' => 'Hola {nombre}, fecha {fecha_vencimiento}.']);

    $orchestrator->grantConsent($credit->cliente, $credit->team_id, [
        'channel' => 'email',
        'purpose' => 'operational',
        'source' => 'documento firmado',
        'evidence_reference' => 'EXP-EMAIL',
    ], $actor);
    $orchestrator->prepare();
    $emailDelivery = CommunicationDelivery::where('channel', 'email')->sole();
    $emailDelivery->update(['status' => 'queued', 'queued_at' => now()]);
    expect($orchestrator->send($emailDelivery->id))->toBeFalse()
        ->and($emailDelivery->fresh()->status)->toBe('cancelled')
        ->and($emailDelivery->fresh()->reason)->toBe('notification_content_invalid');

    // 3. Variable inválida en subject atribuye el error a subject (no a body)
    $this->postJson(route('notificaciones.store'), [
        'key' => 'asunto-invalido',
        'name' => 'Asunto inválido',
        'event_type' => 'upcoming_due',
        'channel' => 'email',
        'format' => 'text',
        'subject' => 'Vencimiento por {monto}',
        'body' => 'Hola {nombre}, vence el {fecha_vencimiento}.',
    ])->assertUnprocessable()->assertJsonValidationErrors('subject');

    // 4. Regla local (WhatsApp) rechaza doble llave y variables no permitidas conservando `{}` histórico
    foreach (['Hola {{nombre}}', 'Hola {fecha_vencimiento}'] as $badBody) {
        $this->putJson(route('comunicaciones.rules.update'), [
            'event_type' => 'payment_received',
            'channel' => 'whatsapp',
            'timezone' => 'America/Mexico_City',
            'window_start' => '09:00',
            'window_end' => '20:00',
            'daily_limit' => 1,
            'body' => $badBody,
            'external_template_name' => 'pago_malformado',
            'external_template_locale' => 'es_MX',
            'external_template_status' => 'draft',
        ])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    // 5. JSON de credenciales Meta con valores array devuelve 422 limpio (no HTTP 500)
    $this->putJson(route('comunicaciones.channels.update'), [
        'channel' => 'whatsapp',
        'sender' => '123456',
        'eligibility' => 'testing',
        'secret' => json_encode([
            'token' => ['no-string'],
            'api_version' => 'v27.0',
            'phone_number_id' => ['123456'],
            'waba_id' => ['654321'],
            'app_secret' => 'app-qa',
            'verify_token' => 'verify-qa',
        ]),
    ])->assertUnprocessable()->assertJsonValidationErrors('secret');

    // 6. isAmountRestrictedFor falla cerrado cuando event_type es null
    $catalog = app(CommunicationEventCatalog::class);
    expect($catalog->isAmountRestrictedFor(null, 'email'))->toBeTrue()
        ->and($catalog->allowedVariableKeys(null, 'email'))->toBe(['nombre', 'folio_credito']);
});
