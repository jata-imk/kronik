<?php

use App\Jobs\SendCommunicationDelivery;
use App\Models\Activity;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationConsent;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationEvent;
use App\Models\CommunicationRule;
use App\Models\Credito;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Communications\CommunicationOrchestrator;
use App\Services\Communications\LabsMobileConfiguration;
use App\Services\Communications\LabsMobileSmsTransport;
use App\Services\Communications\SmsTestService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    config([
        'comunicaciones.send_enabled' => false,
        'comunicaciones.sms_send_enabled' => false,
        'comunicaciones.sms_test.enabled' => false,
        'comunicaciones.sms_test.recipients' => '',
        'comunicaciones.sms_test.max_attempts' => 5,
        'comunicaciones.sms_test.window_minutes' => 60,
        'comunicaciones.sms.username' => 'PRIVATE-SMS-USER',
        'comunicaciones.sms.token' => 'PRIVATE-SMS-TOKEN',
        'comunicaciones.sms.sender' => 'KronikQA',
        'comunicaciones.sms.rate_cache_store' => 'array',
    ]);
    Cache::store('array')->flush();
    Http::preventStrayRequests();
    Http::fake(fn () => null);
    Queue::fake();
});

function createSmsChannelFor(User $user, array $overrides = []): CommunicationChannel
{
    return CommunicationChannel::create([
        'team_id' => $user->current_team_id,
        'channel' => 'sms',
        'provider' => 'labsmobile',
        'eligibility' => 'testing',
        'enabled' => false,
        ...$overrides,
    ]);
}

test('sin permiso send test comunicaciones se rechaza la prueba SMS y no se exponen teléfonos ni enmascarados', function () {
    $admin = actingAsSuperAdmin();
    createSmsChannelFor($admin);
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678, +525598765432',
    ]);

    $reader = User::factory()->create([
        'current_team_id' => $admin->current_team_id,
        'current_sucursal_id' => $admin->current_sucursal_id,
    ]);
    grantTeamPermissions($reader, $admin->currentTeam, ['read comunicaciones']);

    $response = $this->actingAs($reader)->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canTest', false)
            ->where('smsTest.authorized_recipients', [])
            ->where('smsTest.segments', 1));

    expect($response->getContent())->not->toContain('5512345678', '5598765432', '5678', '5432', 'PRIVATE-SMS-TOKEN', 'PRIVATE-SMS-USER');

    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $reader->current_team_id,
        'mode' => 'simulated',
    ])->assertForbidden();

    Http::assertNothingSent();
    expect(Activity::where('event', 'communication.sms_test_executed')->count())->toBe(0);
});

test('simular SMS funciona con barreras cerradas y sin credenciales, sin HTTP ni consumo de cuota real', function () {
    $admin = actingAsSuperAdmin();
    $channel = createSmsChannelFor($admin, ['eligibility' => 'unverified']);
    config([
        'comunicaciones.sms.username' => null,
        'comunicaciones.sms.token' => null,
        'comunicaciones.sms.sender' => null,
        'comunicaciones.sms_test.enabled' => false,
        'comunicaciones.sms_test.recipients' => '',
    ]);

    $response = $this->actingAs($admin)->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'simulated',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertSessionHas('communication_notice_severity', 'info');

    $flash = session('communication_sms_test_result');
    expect($flash)->toBeArray()
        ->and($flash['mode'])->toBe('simulated')
        ->and($flash['status'])->toBe('simulated')
        ->and($flash['segments'])->toBe(1)
        ->and($flash['team_id'])->toBe($admin->current_team_id)
        ->and($flash['correlation_id'])->toMatch('/\A[a-f0-9]{20}\z/');

    Http::assertNothingSent();

    $audit = Activity::where('event', 'communication.sms_test_executed')->sole();
    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->subject_id)->toBe($channel->id)
        ->and($audit->team_id)->toBe($admin->current_team_id)
        ->and($audit->sucursal_id)->toBe($admin->current_sucursal_id)
        ->and($audit->properties->get('state'))->toBe('simulated')
        ->and($audit->properties->get('provider'))->toBe('labsmobile')
        ->and($audit->properties->get('result'))->toBe('simulated')
        ->and($audit->properties->get('related'))->toBe(['type' => 'sms_test', 'id' => $flash['correlation_id']]);

    expect($audit->toJson())->not->toContain(SmsTestService::TEST_MESSAGE, 'Kronik: mensaje de prueba');

    $state = app(SmsTestService::class)->stateForTeam($admin->current_team_id, true);
    expect($state['real_attempts_used'])->toBe(0)
        ->and($state['real_attempts_remaining'])->toBe(5);
});

test('el modo de prueba SMS real permanece aislado y nunca abre reglas automáticas ni genera datos de clientes', function () {
    [$actor, $credit, $data] = creditoPagableQa($this);
    $data['previa_hash'] = $this->postJson(route('creditos.pagos.preview', $credit), $data)->assertOk()->json('previa_hash');
    $this->post(route('creditos.pagos.store', $credit), $data)->assertSessionHasNoErrors();
    $credit->cliente->update(['telefono_codigo_pais' => '52', 'telefono' => '5512345678']);
    $channel = createSmsChannelFor($actor, ['team_id' => $credit->team_id, 'eligibility' => 'approved', 'enabled' => true]);
    communicationRuleQa([
        'team_id' => $credit->team_id,
        'event_type' => 'payment_received',
        'channel' => 'sms',
        'enabled' => true,
        'timezone' => 'America/Mexico_City',
        'window_start' => '00:00:00',
        'window_end' => '23:59:59',
        'daily_limit' => 5,
        'body' => 'Hola {nombre}, registramos tu pago.',
    ]);
    $orchestrator = app(CommunicationOrchestrator::class);
    $orchestrator->grantConsent(
        $credit->cliente,
        $credit->team_id,
        ['channel' => 'sms', 'purpose' => 'operational', 'source' => 'QA', 'evidence_reference' => 'SYNTHETIC-EVIDENCE'],
        $actor,
    );
    expect($orchestrator->prepare())->toBe(1);
    $delivery = CommunicationDelivery::sole();

    config([
        'comunicaciones.send_enabled' => false,
        'comunicaciones.sms_send_enabled' => false,
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+52 55 1234-5678',
    ]);

    expect($orchestrator->process())->toBe(0);
    $delivery->update(['status' => 'queued']);
    (new SendCommunicationDelivery($delivery->id))->handle($orchestrator);
    expect($delivery->fresh()->status)->toBe('queued')
        ->and($delivery->fresh()->attempted_at)->toBeNull();

    expect(app(LabsMobileSmsTransport::class)->send(
        $channel,
        new CommunicationRule,
        '+525512345678',
        '',
        'Aviso automático bloqueado.',
        [],
        str_repeat('b', 20),
    )['status'])->toBe('failed');
    Http::assertNothingSent();

    $recipients = app(LabsMobileConfiguration::class)->authorizedTestRecipients();
    expect($recipients)->toHaveCount(1)
        ->and($recipients[0]['e164'])->toBe('+525512345678')
        ->and($recipients[0]['mask'])->toBe('•••• 5678');

    $clientsBefore = Cliente::count();
    $creditsBefore = Credito::count();
    $eventsBefore = CommunicationEvent::count();
    $deliveriesBefore = CommunicationDelivery::count();
    $consentsBefore = CommunicationConsent::count();

    Http::fake(fn ($request) => Http::response(['code' => '0', 'subid' => $request['subid']], 200));

    $this->actingAs($actor)->post(route('comunicaciones.test.sms'), [
        'team_id' => $actor->current_team_id,
        'mode' => 'real',
        'recipient_key' => $recipients[0]['key'],
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_notice_severity', 'success');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->url() === 'https://api.labsmobile.com/json/send'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('PRIVATE-SMS-USER:PRIVATE-SMS-TOKEN'))
        && $request['recipient'] === [['msisdn' => '525512345678']]
        && $request['tpoa'] === 'KronikQA'
        && $request['message'] === SmsTestService::TEST_MESSAGE
        && $request['long'] === 0
        && $request['ucs2'] === 0
        && ! isset($request['ackurl']));

    expect(Cliente::count())->toBe($clientsBefore)
        ->and(Credito::count())->toBe($creditsBefore)
        ->and(CommunicationEvent::count())->toBe($eventsBefore)
        ->and(CommunicationDelivery::count())->toBe($deliveriesBefore)
        ->and(CommunicationConsent::count())->toBe($consentsBefore)
        ->and($delivery->fresh()->status)->toBe('queued');
});

test('el envío real funciona con canal en preparación para pruebas sin activarlo y protege datos sensibles', function () {
    $admin = actingAsSuperAdmin();
    $channel = createSmsChannelFor($admin, ['eligibility' => 'testing', 'enabled' => false]);
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678, invalid-phone, 5512345678, +525512345678',
    ]);

    $recipients = app(LabsMobileConfiguration::class)->authorizedTestRecipients();
    expect($recipients)->toHaveCount(1);

    $index = $this->actingAs($admin)->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('smsTest.can_send_real', true)
            ->where('smsTest.real_attempts_remaining', 5)
            ->has('smsTest.authorized_recipients', 1)
            ->where('smsTest.authorized_recipients.0.label', '•••• 5678')
            ->missing('smsTest.authorized_recipients.0.e164'));

    expect($index->getContent())->not->toContain('+525512345678', '525512345678', '5512345678', 'PRIVATE-SMS-TOKEN', 'PRIVATE-SMS-USER', 'KronikQA');

    Http::fake(fn ($request) => Http::response(['code' => 0, 'subid' => $request['subid']], 200));

    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $recipients[0]['key'],
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_notice_severity', 'success');

    $flash = session('communication_sms_test_result');
    expect($flash['status'])->toBe('accepted')
        ->and($flash['recipient_mask'])->toBe('•••• 5678')
        ->and(session('success'))->toContain('aceptó', 'Revisa el teléfono');

    expect($channel->fresh()->enabled)->toBeFalse();

    $audit = Activity::where('event', 'communication.sms_test_executed')->sole();
    expect($audit->causer_id)->toBe($admin->id)
        ->and($audit->team_id)->toBe($admin->current_team_id)
        ->and($audit->sucursal_id)->toBe($admin->current_sucursal_id)
        ->and($audit->subject_id)->toBe($channel->id)
        ->and($audit->properties->get('state'))->toBe('real')
        ->and($audit->properties->get('provider'))->toBe('labsmobile')
        ->and($audit->properties->get('result'))->toBe('accepted')
        ->and($audit->properties->get('related'))->toBe(['type' => 'sms_test', 'id' => $flash['correlation_id']]);

    expect($audit->toJson())->not->toContain(
        '+525512345678',
        '525512345678',
        '5512345678',
        'PRIVATE-SMS-TOKEN',
        'PRIVATE-SMS-USER',
        'KronikQA',
        SmsTestService::TEST_MESSAGE,
    );
});

test('bloquea envío real ante requisitos faltantes, destinatario manipulado o equipo desactualizado sin HTTP', function (callable $setup, array $payloadOverrides, string $errorField) {
    $admin = actingAsSuperAdmin();
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678',
    ]);
    $setup($admin);
    $recipients = app(LabsMobileConfiguration::class)->authorizedTestRecipients();

    $payload = [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $recipients[0]['key'] ?? 'aaaaaaaaaaaaaaaa',
        ...$payloadOverrides,
    ];

    $this->actingAs($admin)->post(route('comunicaciones.test.sms'), $payload)
        ->assertSessionHasErrors($errorField);

    Http::assertNothingSent();
    expect(Activity::where('event', 'communication.sms_test_executed')->count())->toBe(0);
})->with([
    'modo prueba desactivado' => [
        fn (User $u) => [createSmsChannelFor($u), config(['comunicaciones.sms_test.enabled' => false])],
        [],
        'mode',
    ],
    'sin teléfonos autorizados' => [
        fn (User $u) => [createSmsChannelFor($u), config(['comunicaciones.sms_test.recipients' => ''])],
        ['recipient_key' => null],
        'recipient_key',
    ],
    'destinatario manipulado' => [
        fn (User $u) => createSmsChannelFor($u),
        ['recipient_key' => 'deadbeefdeadbeef'],
        'recipient_key',
    ],
    'teléfono crudo inyectado' => [
        fn (User $u) => createSmsChannelFor($u),
        ['recipient_key' => '+525599999999'],
        'recipient_key',
    ],
    'canal sin guardar' => [
        fn (User $u) => null,
        [],
        'channel',
    ],
    'canal no verificado' => [
        fn (User $u) => createSmsChannelFor($u, ['eligibility' => 'unverified']),
        [],
        'channel',
    ],
    'canal rechazado' => [
        fn (User $u) => createSmsChannelFor($u, ['eligibility' => 'rejected']),
        [],
        'channel',
    ],
    'configuración heredada infobip' => [
        fn (User $u) => createSmsChannelFor($u, ['provider' => 'infobip']),
        [],
        'channel',
    ],
    'secreto SMS heredado en BD' => [
        fn (User $u) => createSmsChannelFor($u, ['secret' => 'legacy-secret']),
        [],
        'channel',
    ],
    'credenciales ausentes' => [
        fn (User $u) => [createSmsChannelFor($u), config(['comunicaciones.sms.token' => null])],
        [],
        'channel',
    ],
    'remitente inválido' => [
        fn (User $u) => [createSmsChannelFor($u), config(['comunicaciones.sms.sender' => 'remitente-invalido-largo'])],
        [],
        'channel',
    ],
    'equipo desactualizado' => [
        fn (User $u) => createSmsChannelFor($u),
        ['team_id' => 999999],
        'team_id',
    ],
]);

test('diferencia aceptación, rechazo y resultado incierto sin reintento automático', function (mixed $body, int $httpStatus, string $expectedStatus, string $expectedSeverity) {
    $admin = actingAsSuperAdmin();
    createSmsChannelFor($admin);
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678',
    ]);
    $key = app(LabsMobileConfiguration::class)->authorizedTestRecipients()[0]['key'];

    $attempts = 0;
    if ($body === 'THROW_TIMEOUT') {
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('synthetic-timeout');
        });
    } else {
        Http::fake(function () use (&$attempts, $body, $httpStatus) {
            $attempts++;

            return Http::response($body, $httpStatus);
        });
    }

    $this->actingAs($admin)->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $key,
    ])->assertSessionHasNoErrors()
        ->assertSessionHas('communication_notice_severity', $expectedSeverity);

    expect(session('communication_sms_test_result.status'))->toBe($expectedStatus)
        ->and($attempts)->toBe(1);

    $audit = Activity::where('event', 'communication.sms_test_executed')->sole();
    expect($audit->properties->get('result'))->toBe($expectedStatus);
})->with([
    'rechazo sin saldo' => [['code' => '35', 'subid' => 'ignored'], 200, 'failed', 'error'],
    'credencial rechazada 401' => [[], 401, 'failed', 'error'],
    'error servidor 500' => [[], 500, 'uncertain', 'warn'],
    'límite remoto 429' => [[], 429, 'uncertain', 'warn'],
    'subid distinto' => [['code' => 0, 'subid' => 'otro'], 200, 'uncertain', 'warn'],
    'timeout de red' => ['THROW_TIMEOUT', 200, 'uncertain', 'warn'],
]);

test('respeta el límite de intentos reales y la exclusión compartida de LabsMobileRequestLimiter', function () {
    $admin = actingAsSuperAdmin();
    createSmsChannelFor($admin);
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678',
        'comunicaciones.sms_test.max_attempts' => 2,
        'comunicaciones.sms_test.window_minutes' => 60,
    ]);
    $key = app(LabsMobileConfiguration::class)->authorizedTestRecipients()[0]['key'];

    // Contención con comprobación de conexión: bloquea antes de HTTP sin quemar cuota real del equipo.
    Http::fake([
        'api.labsmobile.com/json/balance' => Http::response(['code' => '0', 'credits' => '10'], 200),
        'api.labsmobile.com/json/send' => fn ($request) => Http::response(['code' => '0', 'subid' => $request['subid']], 200),
    ]);
    $this->actingAs($admin)->post(route('comunicaciones.connection.check'), ['channel' => 'sms'])->assertSessionHasNoErrors();

    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $key,
    ])->assertSessionHasErrors('mode');

    Http::assertSentCount(1);
    expect(Activity::where('event', 'communication.sms_test_executed')->sole()->properties->get('result'))->toBe('rate_limited');
    expect(app(SmsTestService::class)->stateForTeam($admin->current_team_id, true)['real_attempts_remaining'])->toBe(2);

    // Tras liberar el intervalo RPS, permite exactamente 2 intentos y bloquea el tercero.
    $this->travel(1)->seconds();

    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $key,
    ])->assertSessionHasNoErrors();

    $this->travel(1)->seconds();
    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $key,
    ])->assertSessionHasNoErrors();

    $this->travel(1)->seconds();
    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $key,
    ])->assertSessionHasErrors('mode');

    Http::assertSentCount(3); // 1 balance + 2 real SMS tests, third blocked before HTTP
    expect(Activity::where('event', 'communication.sms_test_executed')->where('properties->result', 'rate_limited')->count())->toBe(2);
});

test('un fallo de auditoría en simulación revierte sin reportar éxito ni descontar cuota', function () {
    $admin = actingAsSuperAdmin();
    createSmsChannelFor($admin);

    $this->mock(ActivityLogService::class)
        ->shouldReceive('log')
        ->once()
        ->andThrow(new RuntimeException('synthetic-audit-failure'));

    $this->withoutExceptionHandling();
    try {
        $this->actingAs($admin)->post(route('comunicaciones.test.sms'), [
            'team_id' => $admin->current_team_id,
            'mode' => 'simulated',
        ]);
        $this->fail('Se esperaba excepción por fallo de auditoría.');
    } catch (RuntimeException) {
        expect(session('communication_sms_test_result'))->toBeNull()
            ->and(Activity::where('event', 'communication.sms_test_executed')->count())->toBe(0);
    }
});

test('sendTest exige lista blanca en transporte y un APP_KEY vacío falla cerrado', function () {
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678',
    ]);

    expect(app(LabsMobileSmsTransport::class)->sendTest(
        '+525599999999',
        SmsTestService::TEST_MESSAGE,
        str_repeat('c', 20),
    )['status'])->toBe('failed');

    config(['app.key' => '']);
    expect(app(LabsMobileConfiguration::class)->authorizedTestRecipients())->toBe([]);

    Http::assertNothingSent();
});

test('un almacén de caché sin LockProvider falla cerrado para real y simulación sin HTTP', function () {
    $admin = actingAsSuperAdmin();
    createSmsChannelFor($admin);
    config([
        'comunicaciones.sms_test.enabled' => true,
        'comunicaciones.sms_test.recipients' => '+525512345678',
        'comunicaciones.sms.rate_cache_store' => 'null',
        'cache.stores.null' => ['driver' => 'null'],
    ]);
    $key = app(LabsMobileConfiguration::class)->authorizedTestRecipients()[0]['key'];

    $state = app(SmsTestService::class)->stateForTeam($admin->current_team_id, true);
    expect($state['can_send_real'])->toBeFalse()
        ->and($state['real_blockers'])->toContain('El control compartido de intentos de prueba SMS no está disponible en este momento.');

    $this->actingAs($admin)->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $key,
    ])->assertSessionHasErrors('mode');

    $this->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'simulated',
    ])->assertSessionHasErrors('mode');

    Http::assertNothingSent();
    expect(Activity::where('event', 'communication.sms_test_executed')->where('properties->result', 'rate_limited')->count())->toBe(2);
});

test('smsTestResult no se expone sin permiso send test comunicaciones ni a otro equipo', function () {
    $admin = actingAsSuperAdmin();
    $reader = User::factory()->create([
        'current_team_id' => $admin->current_team_id,
        'current_sucursal_id' => $admin->current_sucursal_id,
    ]);
    grantTeamPermissions($reader, $admin->currentTeam, ['read comunicaciones']);

    $flash = [
        'mode' => 'real',
        'status' => 'accepted',
        'correlation_id' => str_repeat('a', 20),
        'recipient_mask' => '•••• 5678',
        'recipient_last4' => '5678',
        'segments' => 1,
        'tested_at' => now()->toIso8601String(),
        'team_id' => $admin->current_team_id,
    ];

    $this->actingAs($reader)
        ->withSession(['communication_sms_test_result' => $flash])
        ->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('smsTestResult', null));

    $this->actingAs($admin)
        ->withSession(['communication_sms_test_result' => [...$flash, 'team_id' => $admin->current_team_id + 1]])
        ->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('smsTestResult', null));
});
