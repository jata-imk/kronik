<?php

use App\Models\Activity;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Communications\CommunicationChannelStatusService;
use App\Services\NavigationService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Http::preventStrayRequests();
    Mail::fake();
});

test('la lectura explica todos los requisitos pendientes sin crear canales ni consultar proveedores', function () {
    $actor = actingAsSuperAdmin();
    $before = Activity::count();
    $this->actingAs($actor)->get(route('comunicaciones.index'))->assertInertia(fn (Assert $page) => $page
        ->has('channelStates', 3)
        ->where('channelStates.1.channel', 'sms')
        ->where('channelStates.1.configured', false)
        ->where('channelStates.1.environment_enabled', false)
        ->where('channelStates.1.team_enabled', false)
        ->where('channelStates.1.approved', false)
        ->where('channelStates.1.ready', false)
        ->where('channelStates.1.current_step', 'connection')
        ->where('channelStates.1.status', 'Conexión pendiente')
        ->has('channelStates.1.steps', 4)
        ->where('channelStates.1.steps.0.key', 'connection')
        ->where('channelStates.1.steps.0.status', 'blocked')
        ->where('channelStates.1.steps.0.current', true)
        ->where('channelStates.1.steps.1.current', false)
        ->has('channelStates.1.blockers', 5)
        ->where('channelStates.1.blockers.0', 'Falta conectar el servicio de mensajes SMS.')
        ->where('channelStates.1.blockers.1', 'Falta configurar un remitente válido para los mensajes SMS.'));
    expect(CommunicationChannel::count())->toBe(0)->and(Activity::count())->toBe($before);
    Http::assertNothingSent();
    Mail::assertNothingSent();
});

test('una conexión previa y el canal habilitado no abren la barrera SMS ni acreditan entrega', function () {
    $actor = actingAsSuperAdmin();
    config(['comunicaciones.send_enabled' => true, 'comunicaciones.sms_send_enabled' => false,
        'comunicaciones.sms.username' => 'synthetic-user', 'comunicaciones.sms.token' => 'synthetic-secret',
        'comunicaciones.sms.sender' => 'Kronik']);
    CommunicationChannel::create(['team_id' => $actor->current_team_id, 'channel' => 'sms', 'provider' => 'labsmobile',
        'enabled' => true, 'eligibility' => 'approved', 'checked_at' => now()->subDay()]);
    $status = app(CommunicationChannelStatusService::class)->forTeam($actor->current_team_id)[1];
    expect($status['configured'])->toBeTrue()->and($status['team_enabled'])->toBeTrue()
        ->and($status['environment_enabled'])->toBeFalse()->and($status['blockers'])->toHaveCount(1)
        ->and($status['checked_at'])->not->toBeNull()->and($status['status'])->toBe('Envíos desactivados')
        ->and($status['ready'])->toBeFalse()->and($status['current_step'])->toBe('delivery')
        ->and($status['steps'][0]['status'])->toBe('completed')
        ->and($status['steps'][1]['status'])->toBe('completed')
        ->and($status['steps'][2]['status'])->toBe('completed')
        ->and($status['steps'][3]['status'])->toBe('blocked')
        ->and($status['steps'][3]['current'])->toBeTrue();
    expect(json_encode($status))->not->toContain('synthetic-user', 'synthetic-secret', 'delivered', 'entregado', 'entorno', 'responsable');
    Http::assertNothingSent();
});

test('la entrada unificada abre el destino de lectura permitido sin ampliar permisos', function (bool $communications, bool $templates) {
    $admin = actingAsSuperAdmin();
    $actor = User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    grantTeamPermissions($actor, $actor->currentTeam, array_filter([
        $communications ? 'read comunicaciones' : null, $templates ? 'read plantillas-notificaciones' : null,
    ]));
    setPermissionsTeamId($actor->current_team_id);
    $items = collect(app(NavigationService::class)->forUser($actor))->flatMap(fn ($group) => $group['items']);
    expect($items->where('label', 'Comunicaciones'))->toHaveCount((int) ($communications || $templates))
        ->and($items->where('label', 'Notificaciones'))->toHaveCount(0);
    if ($communications || $templates) {
        expect($items->firstWhere('label', 'Comunicaciones')['to'])->toBe($communications ? 'comunicaciones.index' : 'notificaciones.index');
    }
    $this->actingAs($actor)->get(route('comunicaciones.index'))->assertStatus($communications ? 200 : 403);
    $this->get(route('notificaciones.index'))->assertStatus($templates ? 200 : 403);
})->with([[true, true], [true, false], [false, true], [false, false]]);

test('los estados del canal no recuperan configuración de otro equipo', function () {
    $actor = actingAsSuperAdmin();
    $other = $actor->ownedTeams()->create(['name' => 'Otro contexto', 'personal_team' => false]);
    CommunicationChannel::create(['team_id' => $other->id, 'channel' => 'whatsapp', 'provider' => 'meta_cloud',
        'enabled' => true, 'eligibility' => 'approved', 'sender' => '1234', 'secret' => 'synthetic-meta-secret']);
    $status = app(CommunicationChannelStatusService::class)->forTeam($actor->current_team_id)[2];
    expect($status['configured'])->toBeFalse()->and($status['team_enabled'])->toBeFalse()
        ->and($status['approved'])->toBeFalse();
    $this->actingAs($actor)->get(route('comunicaciones.index', ['tab' => 'tests']))
        ->assertInertia(fn (Assert $page) => $page->where('activeTab', 'tests')->has('channels', 0));
});

test('un secreto SMS anterior bloquea la preparación aunque el entorno sea válido', function () {
    $actor = actingAsSuperAdmin();
    config([
        'comunicaciones.sms.username' => 'qa@example.test',
        'comunicaciones.sms.token' => 'sintetico',
        'comunicaciones.sms.sender' => 'Kronik',
    ]);
    CommunicationChannel::create([
        'team_id' => $actor->current_team_id, 'channel' => 'sms', 'provider' => 'labsmobile',
        'eligibility' => 'approved', 'eligibility_reference' => 'qa',
        'secret' => 'credencial-anterior', 'enabled' => false,
    ]);
    $this->actingAs($actor)->get(route('comunicaciones.index'))
        ->assertInertia(fn (Assert $page) => $page->where('channelStates.1.configured', false)
            ->where('channelStates.1.blockers.0', 'Hay una configuración SMS anterior que debe retirarse antes de continuar.'));
});

test('el estado SMS distingue conexión y remitente inválido', function () {
    $actor = actingAsSuperAdmin();
    config([
        'comunicaciones.sms.username' => 'qa@example.test',
        'comunicaciones.sms.token' => 'sintetico',
        'comunicaciones.sms.sender' => 'remitente-invalido',
    ]);
    $this->actingAs($actor)->get(route('comunicaciones.index'))
        ->assertInertia(fn (Assert $page) => $page->where('channelStates.1.configured', false)
            ->where('channelStates.1.blockers.0', 'Falta configurar un remitente válido para los mensajes SMS.'));

    config(['comunicaciones.sms.token' => null, 'comunicaciones.sms.sender' => 'Kronik']);
    $this->get(route('comunicaciones.index'))
        ->assertInertia(fn (Assert $page) => $page->where('channelStates.1.configured', false)
            ->where('channelStates.1.blockers.0', 'Falta conectar el servicio de mensajes SMS.'));
});

test('el stepper de canales calcula una sola etapa actual y textos no técnicos para todos los estados', function () {
    $actor = actingAsSuperAdmin();
    config([
        'mail.default' => 'smtp',
        'comunicaciones.send_enabled' => true,
        'comunicaciones.sms_send_enabled' => true,
        'comunicaciones.sms.username' => 'qa@example.test',
        'comunicaciones.sms.token' => 'sintetico',
        'comunicaciones.sms.sender' => 'Kronik',
    ]);
    CommunicationChannel::create([
        'team_id' => $actor->current_team_id, 'channel' => 'email', 'provider' => 'smtp',
        'sender' => 'avisos@example.test', 'eligibility' => 'approved', 'enabled' => true,
    ]);
    CommunicationChannel::create([
        'team_id' => $actor->current_team_id, 'channel' => 'sms', 'provider' => 'labsmobile',
        'eligibility' => 'rejected', 'enabled' => false,
    ]);
    $states = app(CommunicationChannelStatusService::class)->forTeam($actor->current_team_id);

    expect($states[0]['ready'])->toBeTrue()
        ->and($states[0]['status'])->toBe('Listo para usar')
        ->and(collect($states[0]['steps'])->every(fn ($step) => $step['status'] === 'completed'))->toBeTrue()
        ->and(collect($states[0]['steps'])->where('current', true)->count())->toBe(1);

    expect($states[1]['ready'])->toBeFalse()
        ->and($states[1]['current_step'])->toBe('approval')
        ->and($states[1]['status'])->toBe('Uso rechazado')
        ->and($states[1]['steps'][0]['status'])->toBe('completed')
        ->and($states[1]['steps'][1]['status'])->toBe('blocked')
        ->and($states[1]['steps'][1]['current'])->toBeTrue();

    expect(mb_strtolower(json_encode($states, JSON_UNESCAPED_UNICODE)))
        ->not->toContain('responsable', 'entorno', 'técnic', 'labsmobile', 'smtp', 'graph');
});

test('la búsqueda de consentimientos devuelve solo nombre e identificador de clientes gestionables en la sucursal', function () {
    $actor = actingAsSuperAdmin();
    $local = Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id, 'primer_nombre' => 'María', 'apellido_paterno' => 'Prueba']);
    $otherBranch = Sucursal::create(['nombre' => 'Otra sucursal', 'clave' => 'OTRA-COM', 'activa' => true]);
    Cliente::factory()->create(['sucursal_id' => $otherBranch->id, 'primer_nombre' => 'María', 'apellido_paterno' => 'Reservada']);
    $before = Activity::count();
    $response = $this->actingAs($actor)->getJson(route('comunicaciones.consents.clients', ['buscar' => 'María']))
        ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $local->id)
        ->assertJsonStructure([['id', 'label']])->assertHeader('Cache-Control');
    expect(array_keys($response->json('0')))->toBe(['id', 'label']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store', 'private');
    $this->get(route('comunicaciones.index', ['tab' => 'consents', 'cliente_id' => $local->id]))
        ->assertInertia(fn (Assert $page) => $page->where('consentClient.id', $local->id)->missing('consentClient.email')->missing('consentClient.telefono'));
    expect(Activity::count())->toBe($before);
});

test('leer comunicaciones no concede búsqueda de clientes ni gestión de sus consentimientos', function () {
    $admin = actingAsSuperAdmin();
    $actor = User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $admin->current_sucursal_id]);
    grantTeamPermissions($actor, $actor->currentTeam, ['read comunicaciones']);
    $this->actingAs($actor)->getJson(route('comunicaciones.consents.clients', ['buscar' => 'cliente']))->assertForbidden();
    grantTeamPermissions($actor, $actor->currentTeam, ['manage comunicaciones']);
    Cliente::factory()->create(['sucursal_id' => $admin->current_sucursal_id]);
    $this->getJson(route('comunicaciones.consents.clients'))->assertOk()->assertExactJson([]);
    $this->get(route('comunicaciones.index', ['tab' => 'consents']))
        ->assertInertia(fn (Assert $page) => $page->where('canGrantConsent', false));
});

test('distingue nombres idénticos por número y la búsqueda exacta respeta la sucursal', function () {
    $actor = actingAsSuperAdmin();
    $identity = [
        'primer_nombre' => 'Elisa',
        'segundo_nombre' => null,
        'apellido_paterno' => 'Prueba',
        'apellido_materno' => null,
    ];
    [$first, $second] = Cliente::factory()->count(2)
        ->create($identity + ['sucursal_id' => $actor->current_sucursal_id]);
    $otherBranch = Sucursal::create(['nombre' => 'Otra sucursal', 'clave' => 'OTRA-ID', 'activa' => true]);
    $outside = Cliente::factory()->create($identity + ['sucursal_id' => $otherBranch->id]);
    $option = fn (Cliente $client) => ['id' => $client->id, 'label' => "#{$client->id} · Elisa Prueba"];

    $this->actingAs($actor);
    $this->getJson(route('comunicaciones.consents.clients', ['buscar' => 'Elisa Prueba']))
        ->assertOk()->assertExactJson([$option($first), $option($second)]);
    $this->getJson(route('comunicaciones.consents.clients', ['buscar' => "#{$second->id}"]))
        ->assertOk()->assertExactJson([$option($second)]);
    $this->getJson(route('comunicaciones.consents.clients', ['buscar' => $outside->id]))
        ->assertOk()->assertExactJson([]);
});

test('la búsqueda de clientes valida en español sin mostrar claves internas', function () {
    $this->actingAs(actingAsSuperAdmin())->getJson(route('comunicaciones.consents.clients', ['buscar' => str_repeat('a', 101)]))
        ->assertUnprocessable()->assertJsonValidationErrors('buscar')->assertDontSee('validation.')
        ->assertJsonPath('errors.buscar.0', 'El campo búsqueda de cliente no debe exceder 100 caracteres.');
});

test('una recarga parcial conserva capacidades actuales y el contexto del conjunto leído', function () {
    $actor = actingAsSuperAdmin();
    config(['comunicaciones.test_recipient' => 'permitido@example.test']);
    $initial = $this->actingAs($actor)->get(route('comunicaciones.index'));
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Communications/Index', 'X-Inertia-Partial-Data' => 'channelStates'];
    if ($version = $initial->viewData('page')['version']) {
        $headers['X-Inertia-Version'] = $version;
    }
    $this->get(route('comunicaciones.index'), $headers)
        ->assertOk()->assertJsonPath('props.canManage', true)->assertJsonPath('props.canTest', true)
        ->assertJsonPath('props.testRecipient', 'permitido@example.test')
        ->assertJsonPath('props.canReadNotifications', true)->assertJsonCount(3, 'props.channelStates');
    $actor->forceFill(['is_super_admin' => false])->save();
    grantTeamPermissions($actor, $actor->currentTeam, ['read comunicaciones']);
    $this->get(route('comunicaciones.index'), $headers)
        ->assertOk()->assertJsonPath('props.canTest', false)->assertJsonPath('props.testRecipient', null);
});
