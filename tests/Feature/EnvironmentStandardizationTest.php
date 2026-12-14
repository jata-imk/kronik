<?php

use App\Models\CommunicationChannel;
use App\Services\Communications\CommunicationOrchestrator;
use App\Services\Communications\LabsMobileConfiguration;
use App\Services\Communications\SmsTestDataCleanup;
use App\Services\SICs\CirculoSandboxGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function evaluateConfigWithEnv(string $file, array $overrides): array
{
    $keys = array_unique([
        'APP_ENV',
        'ORIGINACION_APROBACIONES_HABILITADAS',
        'COMMUNICATIONS_SEND_ENABLED',
        'E2E_SIC_FIXTURES',
        'E2E_SIC_RESUMEN',
        ...array_keys($overrides),
    ]);

    $previous = [];
    foreach ($keys as $key) {
        $previous[$key] = [
            'getenv' => getenv($key),
            'env' => array_key_exists($key, $_ENV) ? $_ENV[$key] : null,
            'has_env' => array_key_exists($key, $_ENV),
            'server' => array_key_exists($key, $_SERVER) ? $_SERVER[$key] : null,
            'has_server' => array_key_exists($key, $_SERVER),
        ];
    }

    try {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $overrides) || $overrides[$key] === null) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                $value = (string) $overrides[$key];
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }

        return require base_path("config/{$file}.php");
    } finally {
        foreach ($previous as $key => $state) {
            if ($state['getenv'] === false) {
                putenv($key);
            } else {
                putenv("{$key}={$state['getenv']}");
            }
            if ($state['has_env']) {
                $_ENV[$key] = $state['env'];
            } else {
                unset($_ENV[$key]);
            }
            if ($state['has_server']) {
                $_SERVER[$key] = $state['server'];
            } else {
                unset($_SERVER[$key]);
            }
        }
    }
}

test('config derive correctamente la matriz de 2 capas según APP_ENV y falla cerrado en valores desconocidos', function (
    ?string $appEnv,
    array $extra,
    bool $expectedOrigQa,
    bool $expectedApprovals,
    bool $expectedSicQa,
    bool $expectedControlledTests,
    bool $expectedSendEnabled,
) {
    $vars = ['APP_ENV' => $appEnv, ...$extra];
    $originacion = evaluateConfigWithEnv('originacion', $vars);
    $sic = evaluateConfigWithEnv('sic', $vars);
    $comunicaciones = evaluateConfigWithEnv('comunicaciones', $vars);

    expect($originacion['qa_habilitado'])->toBe($expectedOrigQa)
        ->and($originacion['aprobaciones_habilitadas'])->toBe($expectedApprovals)
        ->and($sic['qa_habilitado'])->toBe($expectedSicQa)
        ->and($sic['sandbox'])->toBeTrue()
        ->and($comunicaciones['controlled_tests_enabled'])->toBe($expectedControlledTests)
        ->and($comunicaciones['send_enabled'])->toBe($expectedSendEnabled)
        ->and(array_key_exists('sms_send_enabled', $comunicaciones))->toBeFalse()
        ->and(array_key_exists('enabled', $comunicaciones['sms_test']))->toBeFalse()
        ->and(array_key_exists('paquetes_qa_habilitados', $originacion))->toBeFalse()
        ->and(array_key_exists('escenarios_qa_habilitados', $sic))->toBeFalse()
        ->and(array_key_exists('aprobacion_sintetica_habilitada', $sic))->toBeFalse();
})->with([
    'local por defecto' => ['local', [], true, true, true, true, false],
    'qa por defecto' => ['qa', [], true, true, true, true, false],
    'qa con tráfico automático encendido' => ['qa', ['COMMUNICATIONS_SEND_ENABLED' => 'true'], true, true, true, true, true],
    'testing aislado por defecto' => ['testing', [], false, false, false, false, false],
    'e2e sin fixtures SIC' => ['e2e', [], true, true, false, false, false],
    'e2e con E2E_SIC_FIXTURES' => ['e2e', ['E2E_SIC_FIXTURES' => 'true'], true, true, true, false, false],
    'e2e con E2E_SIC_RESUMEN' => ['e2e', ['E2E_SIC_RESUMEN' => 'true'], true, true, true, false, false],
    'production por defecto' => ['production', [], false, false, false, false, false],
    'production con Capa 2 explícita' => [
        'production',
        ['ORIGINACION_APROBACIONES_HABILITADAS' => 'true', 'COMMUNICATIONS_SEND_ENABLED' => 'true'],
        false,
        true,
        false,
        false,
        true,
    ],
    'APP_ENV ausente falla cerrado' => [null, ['ORIGINACION_APROBACIONES_HABILITADAS' => 'true'], false, true, false, false, false],
    'APP_ENV desconocido falla cerrado' => ['staging', ['ORIGINACION_APROBACIONES_HABILITADAS' => 'true'], false, false, false, false, false],
]);

test('en production los atajos QA, SIC QA, pruebas controladas y comandos destructivos quedan bloqueados aunque se fuerce config', function () {
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();

    [$actor, $cliente, $sicData] = sicQaFixture();
    [$creditoActor, $credito] = creditoPagableQa($this);

    config([
        'originacion.qa_habilitado' => true,
        'sic.qa_habilitado' => true,
        'sic.sandbox' => true,
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.test_recipient' => 'qa@example.test',
        'comunicaciones.sms_test.recipients' => '+525512345678',
        'comunicaciones.sms.username' => 'user',
        'comunicaciones.sms.token' => 'token',
        'comunicaciones.sms.sender' => 'KronikQA',
        'comunicaciones.sms.rate_cache_store' => 'array',
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@example.test',
    ]);

    CommunicationChannel::create([
        'team_id' => $actor->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'sender' => 'avisos@example.test',
        'eligibility' => 'approved',
        'enabled' => true,
    ]);
    CommunicationChannel::create([
        'team_id' => $actor->current_team_id,
        'channel' => 'sms',
        'provider' => 'labsmobile',
        'eligibility' => 'testing',
        'enabled' => false,
    ]);

    $recipients = app(LabsMobileConfiguration::class)->authorizedTestRecipients();

    app()->detectEnvironment(fn () => 'production');

    expect(fn () => CirculoSandboxGateway::habilitado())->toThrow(ValidationException::class)
        ->and(app(LabsMobileConfiguration::class)->testModeEnabled())->toBeFalse();

    $this->actingAs($actor)->get(route('circulo-credito.create', $cliente))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('habilitado', false)
            ->where('escenariosQa', []));

    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $sicData)
        ->assertSessionHasErrors('sic');

    $this->actingAs($creditoActor)->get(route('creditos.pagos.create', $credito))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('habilitado', false));

    $this->actingAs($creditoActor)->get(route('creditos.anticipos.create', $credito))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('habilitado', false));

    $this->actingAs($actor)->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('controlledTestsEnabled', false)
            ->where('testRecipient', null));

    $this->actingAs($actor)->post(route('comunicaciones.test'), [
        'channel' => 'email',
        'recipient' => 'qa@example.test',
    ])->assertSessionHasErrors(['recipient' => 'Las pruebas de correo están desactivadas en el sistema.']);

    $this->actingAs($actor)->post(route('comunicaciones.test.sms'), [
        'team_id' => $actor->current_team_id,
        'mode' => 'real',
        'recipient_key' => $recipients[0]['key'],
    ])->assertSessionHasErrors('mode');

    $maintenance = Mockery::mock(Illuminate\Contracts\Foundation\MaintenanceMode::class);
    $maintenance->shouldReceive('active')->andReturn(true);
    app()->instance(Illuminate\Contracts\Foundation\MaintenanceMode::class, $maintenance);

    $this->artisan('dev:reset-data', ['--minimal' => true, '--admin-email' => $actor->email, '--confirm-qa' => true])
        ->assertFailed();
    $this->artisan('comunicaciones:limpiar-sms-prueba', ['--apply' => true, '--confirm-qa' => true])
        ->assertFailed();
    expect(fn () => app(SmsTestDataCleanup::class)->run(true))->toThrow(RuntimeException::class);

    Mail::assertNothingSent();
    Http::assertNothingSent();
});

test('en qa las pruebas controladas de Correo y SMS funcionan con tráfico automático cerrado', function () {
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    Http::preventStrayRequests();
    Http::fake(fn ($request) => Http::response(['code' => '0', 'subid' => $request['subid']], 200));
    Mail::fake();
    Cache::store('database')->flush();

    $admin = actingAsSuperAdmin();
    config([
        'comunicaciones.send_enabled' => false,
        'comunicaciones.controlled_tests_enabled' => true,
        'comunicaciones.test_recipient' => 'qa@example.test',
        'comunicaciones.sms_test.recipients' => '+525512345678',
        'comunicaciones.sms.username' => 'qa-user',
        'comunicaciones.sms.token' => 'qa-token',
        'comunicaciones.sms.sender' => '22435',
        'comunicaciones.sms.rate_cache_store' => 'database',
        'mail.default' => 'smtp',
        'mail.from.address' => 'avisos@example.test',
    ]);

    CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'email',
        'provider' => 'smtp',
        'sender' => 'avisos@example.test',
        'eligibility' => 'approved',
        'enabled' => true,
    ]);
    CommunicationChannel::create([
        'team_id' => $admin->current_team_id,
        'channel' => 'sms',
        'provider' => 'labsmobile',
        'eligibility' => 'testing',
        'enabled' => false,
    ]);

    app()->detectEnvironment(fn () => 'qa');

    $recipients = app(LabsMobileConfiguration::class)->authorizedTestRecipients();

    $this->actingAs($admin)->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sendingEnabled', false)
            ->where('controlledTestsEnabled', true)
            ->where('smsTest.real_mode_enabled', true)
            ->where('smsTest.can_send_real', true));

    $this->actingAs($admin)->post(route('comunicaciones.test'), [
        'channel' => 'email',
        'recipient' => 'qa@example.test',
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('comunicaciones.test.sms'), [
        'team_id' => $admin->current_team_id,
        'mode' => 'real',
        'recipient_key' => $recipients[0]['key'],
    ])->assertSessionHasNoErrors();

    Mail::assertSentCount(1);
    Http::assertSentCount(1);
    expect(app(CommunicationOrchestrator::class)->process())->toBe(0);
});

test('limpiar-sms-prueba permite --apply en qa solo con mantenimiento activo y barrera cerrada', function () {
    $this->withoutVite();
    config(['comunicaciones.send_enabled' => false]);
    app()->detectEnvironment(fn () => 'qa');

    $maintenance = Mockery::mock(Illuminate\Contracts\Foundation\MaintenanceMode::class);
    $maintenance->shouldReceive('active')->andReturn(false, true);
    app()->instance(Illuminate\Contracts\Foundation\MaintenanceMode::class, $maintenance);

    $this->artisan('comunicaciones:limpiar-sms-prueba', ['--apply' => true, '--confirm-qa' => true])
        ->assertFailed();
    $this->artisan('comunicaciones:limpiar-sms-prueba', ['--apply' => true, '--confirm-qa' => true])
        ->assertSuccessful();
});
