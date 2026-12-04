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
        ->has('channelStates.1.blockers', 4));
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
        ->and($status['checked_at'])->not->toBeNull()->and($status['status'])->toBe('Bloqueado por el entorno');
    expect(json_encode($status))->not->toContain('synthetic-user', 'synthetic-secret', 'delivered', 'entregado');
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

test('la búsqueda de clientes valida en español sin mostrar claves internas', function () {
    $this->actingAs(actingAsSuperAdmin())->getJson(route('comunicaciones.consents.clients', ['buscar' => str_repeat('a', 101)]))
        ->assertUnprocessable()->assertJsonValidationErrors('buscar')->assertDontSee('validation.')
        ->assertJsonPath('errors.buscar.0', 'El campo búsqueda de cliente no debe exceder 100 caracteres.');
});

test('una recarga parcial conserva capacidades actuales y el contexto del conjunto leído', function () {
    $actor = actingAsSuperAdmin();
    $initial = $this->actingAs($actor)->get(route('comunicaciones.index'));
    $headers = ['X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'Communications/Index', 'X-Inertia-Partial-Data' => 'channelStates'];
    if ($version = $initial->viewData('page')['version']) {
        $headers['X-Inertia-Version'] = $version;
    }
    $this->get(route('comunicaciones.index'), $headers)
        ->assertOk()->assertJsonPath('props.canManage', true)->assertJsonPath('props.canTest', true)->assertJsonPath('props.canReadNotifications', true)->assertJsonCount(3, 'props.channelStates');
});
