<?php

use App\Enums\SolicitudEstado;
use App\Models\Cliente;
use App\Models\MenubarItem;
use App\Models\MenubarItemModule;
use App\Models\Module;
use App\Models\Solicitud;
use App\Models\Sucursal;
use App\Models\User;
use Database\Seeders\ClienteAccesosMenubarSeeder;
use Database\Seeders\ModulesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
});

/** Operator with two branches; the first one is active. */
function operadorBandejaCliente(array $permissions = ['read clientes', 'read solicitudes']): array
{
    $actor = User::factory()->withPersonalTeam()->create();
    $branches = Sucursal::factory()->count(2)->create(['activa' => true]);
    $team = $actor->ownedTeams()->firstOrFail();
    $actor->forceFill(['current_team_id' => $team->id, 'current_sucursal_id' => $branches[0]->id])->save();
    $actor->sucursales()->attach($branches->modelKeys());
    grantTeamPermissions($actor, $team, $permissions);

    return [$actor, $branches, $team];
}

function solicitudesDe(Cliente $cliente, int $count, User $actor, array $attributes = []): array
{
    return collect(range(1, $count))->map(fn () => Solicitud::create([
        'cliente_id' => $cliente->id, 'sucursal_id' => $cliente->sucursal_id,
        'creada_por' => $actor->id, 'responsable_id' => $actor->id,
        'clave_creacion' => (string) str()->uuid(), 'creacion_hash' => str_repeat('0', 64), ...$attributes,
    ])->id)->all();
}

/** Two clients with the same full name in the active branch. */
function homonimos(Sucursal $branch): array
{
    $datos = ['primer_nombre' => 'María', 'segundo_nombre' => null, 'apellido_paterno' => 'López', 'apellido_materno' => 'García', 'sucursal_id' => $branch->id];

    return [Cliente::factory()->create($datos), Cliente::factory()->create($datos)];
}

test('clientes homónimos ven solo sus solicitudes en todas las páginas', function () {
    [$actor, $branches] = operadorBandejaCliente();
    [$ana, $homonima] = homonimos($branches[0]);
    $deAna = solicitudesDe($ana, 23, $actor);
    $deHomonima = solicitudesDe($homonima, 4, $actor);

    $vistos = [];
    foreach ([1, 2, 3] as $page) {
        $this->actingAs($actor)->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'por_pagina' => 10, 'page' => $page]))
            ->assertOk()->assertInertia(function (Assert $inertia) use ($ana, $page, &$vistos) {
                $inertia->component('Solicitudes/Index')
                    ->where('cliente.id', $ana->id)->where('cliente.nombre', 'María López García')
                    ->where('rutaBandeja', 'clientes.solicitudes.index')
                    ->where('solicitudes.total', 23)->where('solicitudes.current_page', $page)
                    ->where('solicitudes.data', function ($rows) use ($ana, &$vistos) {
                        $vistos = [...$vistos, ...collect($rows)->pluck('id')->all()];

                        return collect($rows)->every(fn ($row) => $row['cliente_id'] === $ana->id);
                    })
                    ->where('solicitudes.next_page_url', fn ($url) => $url === null
                        || (str_contains($url, '/clientes/'.$ana->id.'/solicitudes') && str_contains($url, 'por_pagina=10')));
            });
    }
    expect($vistos)->toEqualCanonicalizing($deAna)->and(array_intersect($vistos, $deHomonima))->toBe([]);

    $this->get(route('clientes.solicitudes.index', $homonima))->assertInertia(fn (Assert $inertia) => $inertia
        ->where('cliente.id', $homonima->id)->where('solicitudes.total', 4)
        ->where('solicitudes.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($deHomonima)->sort()->values()->all()));

    // A name search can never widen the exact client filter to the homonym.
    $this->get(route('clientes.solicitudes.index', ['cliente' => $homonima->id, 'buscar' => 'María']))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('solicitudes.total', 4));
});

test('estado y orden se combinan con el cliente exacto', function () {
    [$actor, $branches] = operadorBandejaCliente();
    [$ana, $homonima] = homonimos($branches[0]);
    $borradores = solicitudesDe($ana, 2, $actor);
    $enRevision = solicitudesDe($ana, 3, $actor, ['estado' => SolicitudEstado::EnRevision->value]);
    solicitudesDe($homonima, 2, $actor, ['estado' => SolicitudEstado::EnRevision->value]);

    $this->actingAs($actor)->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'estado' => 'en_revision', 'orden' => 'antiguas']))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('filters.estado', 'en_revision')->where('filters.orden', 'antiguas')
            ->where('solicitudes.data', fn ($rows) => collect($rows)->pluck('id')->all() === $enRevision));
    $this->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'orden' => 'recientes']))
        ->assertInertia(fn (Assert $inertia) => $inertia
            ->where('solicitudes.data', fn ($rows) => collect($rows)->pluck('id')->all() === array_reverse([...$borradores, ...$enRevision])));
    $this->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'orden' => 'inexistente']))
        ->assertSessionHasErrors(['orden' => 'El valor seleccionado para orden no es válido.']);
});

test('un cliente sin solicitudes muestra la bandeja vacía identificada', function () {
    [$actor, $branches] = operadorBandejaCliente();
    [$ana, $homonima] = homonimos($branches[0]);
    solicitudesDe($homonima, 3, $actor);

    $this->actingAs($actor)->get(route('clientes.solicitudes.index', $ana))->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->where('cliente.id', $ana->id)
            ->where('solicitudes.total', 0)->where('solicitudes.data', [])->where('puedeCrear', false));
});

test('el acceso directo exige consultar solicitudes y clientes', function (array $permissions) {
    [$actor, $branches] = operadorBandejaCliente($permissions);
    [$ana] = homonimos($branches[0]);
    solicitudesDe($ana, 2, $actor);

    $this->actingAs($actor)->get(route('clientes.solicitudes.index', $ana))->assertForbidden();
})->with([
    'sin permisos' => [[]],
    'solo clientes' => [['read clientes']],
    'solo solicitudes' => [['read solicitudes']],
]);

test('cliente inexistente o identificador no numérico responde no encontrado', function () {
    [$actor] = operadorBandejaCliente();

    $this->actingAs($actor)->get('/clientes/999999/solicitudes')->assertNotFound();
    $this->get('/clientes/abc/solicitudes')->assertNotFound();
});

test('la bandeja del cliente respeta el alcance de sucursal', function () {
    [$actor, $branches] = operadorBandejaCliente();
    [$ana] = homonimos($branches[0]);
    $activa = solicitudesDe($ana, 2, $actor);
    $otra = collect(range(1, 3))->map(fn () => Solicitud::create([
        'cliente_id' => $ana->id, 'sucursal_id' => $branches[1]->id, 'creada_por' => $actor->id, 'responsable_id' => $actor->id,
        'clave_creacion' => (string) str()->uuid(), 'creacion_hash' => str_repeat('0', 64),
    ])->id)->all();
    $ids = fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all();

    $this->actingAs($actor)->get(route('clientes.solicitudes.index', $ana))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('filters.scope', 'current')
            ->where('solicitudes.data', fn ($rows) => $ids($rows) === $activa));
    $this->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'scope' => 'all']))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('filters.scope', 'current')->where('solicitudes.total', 2));
    $this->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'scope' => 'all', 'sucursal_id' => $branches[1]->id]))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('solicitudes.data', fn ($rows) => $ids($rows) === $otra));

    $actor->forceFill(['current_sucursal_id' => null])->save();
    $this->actingAs($actor->fresh())->get(route('clientes.solicitudes.index', $ana))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('filters.requiereSucursal', true)->where('solicitudes.total', 0));
});

test('nueva solicitud del cliente solo se ofrece cuando se opera en su sucursal', function () {
    [$actor, $branches, $team] = operadorBandejaCliente(['read clientes', 'read solicitudes', 'create solicitudes']);
    [$ana] = homonimos($branches[0]);
    $foraneo = Cliente::factory()->create(['sucursal_id' => $branches[1]->id]);

    $this->actingAs($actor)->get(route('clientes.solicitudes.index', $ana))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('puedeCrear', true));
    $this->get(route('clientes.solicitudes.index', $foraneo))
        ->assertInertia(fn (Assert $inertia) => $inertia->where('cliente.id', $foraneo->id)->where('puedeCrear', false));
});

test('las bandejas generales siguen listando todos los clientes sin filtro de cliente', function () {
    [$actor, $branches, $team] = operadorBandejaCliente(['read clientes', 'read solicitudes', 'read evaluacion-solicitudes', 'read cumplimiento']);
    [$ana, $homonima] = homonimos($branches[0]);
    solicitudesDe($ana, 2, $actor, ['estado' => SolicitudEstado::EnRevision->value]);
    solicitudesDe($homonima, 1, $actor, ['estado' => SolicitudEstado::EnRevision->value]);

    foreach (['solicitudes.index', 'solicitudes.trabajo', 'evaluacion-solicitudes.index', 'cumplimiento.index'] as $name) {
        $this->actingAs($actor)->get(route($name, ['cliente' => $ana->id, 'cliente_id' => $ana->id]))->assertOk()
            ->assertInertia(fn (Assert $inertia) => $inertia->where('cliente', null)->where('solicitudes.total', 3)->where('rutaBandeja', $name));
    }
});

test('el menú contextual enlaza la bandeja con el ID exacto de cada cliente', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $this->seed(ClienteAccesosMenubarSeeder::class);
    [$actor, $branches] = operadorBandejaCliente();
    [$ana, $homonima] = homonimos($branches[0]);
    $acceso = fn ($items) => collect($items)->firstWhere('label', 'Solicitudes del cliente');

    foreach ([$ana, $homonima] as $cliente) {
        // clientes.edit is also seeded but requires update permission; this profile only reads.
        foreach (['clientes.show', 'clientes.expediente.show'] as $pantalla) {
            $this->actingAs($actor)->get(route($pantalla, $cliente))->assertOk()
                ->assertInertia(fn (Assert $inertia) => $inertia->where('menubarItems', fn ($items) => ($acceso($items)['url'] ?? null) === route('clientes.solicitudes.index', $cliente)));
        }
    }

    // Inside the client tray the system action returns to the client, also after
    // paging (the listing itself is the referer) and on a direct visit (no referer).
    $regresar = route('clientes.show', $ana);
    foreach ([
        ['referer' => route('clientes.expediente.show', $ana)],
        ['referer' => route('clientes.solicitudes.index', ['cliente' => $ana->id, 'page' => 1])],
        [],
    ] as $headers) {
        $esperado = ($headers['referer'] ?? null) === route('clientes.expediente.show', $ana) ? $headers['referer'] : $regresar;
        $this->get(route('clientes.solicitudes.index', ['cliente' => $ana->id, 'page' => 2]), $headers)
            ->assertInertia(fn (Assert $inertia) => $inertia->where('menubarItems.0.label', 'Regresar')
                ->where('menubarItems.0.url', $esperado));
    }
});

test('el menú contextual oculta el acceso sin permiso de solicitudes', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $this->seed(ClienteAccesosMenubarSeeder::class);
    [$actor, $branches] = operadorBandejaCliente(['read clientes']);
    [$ana] = homonimos($branches[0]);

    $this->actingAs($actor)->get(route('clientes.show', $ana))->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->where('menubarItems', fn ($items) => ! collect($items)->contains('label', 'Solicitudes del cliente')));
});

test('el acceso sin cliente identificado se explica sin inventar un ID', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $this->seed(ClienteAccesosMenubarSeeder::class);
    [$actor] = operadorBandejaCliente();
    $item = MenubarItem::where('value', 'clientes.solicitudes.index')->sole();
    MenubarItemModule::where('menubar_item_id', $item->id)->update(['routes' => json_encode(['clientes.index'])]);

    $this->actingAs($actor)->get(route('clientes.index'))->assertOk()
        ->assertInertia(fn (Assert $inertia) => $inertia->where('menubarItems', function ($items) {
            $acceso = collect($items)->firstWhere('label', 'Solicitudes del cliente');

            return $acceso !== null && ($acceso['disabled'] ?? false) === true && ! isset($acceso['url'])
                && $acceso['reason'] === 'Abre el registro correspondiente para usar esta acción.';
        }));
});

test('la migración instala solo el nuevo acceso y conserva personalizaciones previas', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    // Build the pre-upgrade menu explicitly; the full migration chain already installs the catalogue.
    MenubarItemModule::query()->delete();
    MenubarItem::query()->delete();
    $module = Module::where('name', 'clientes')->firstOrFail();
    $seeder = new ClienteAccesosMenubarSeeder;
    $seeder->instalar(['clientes.expediente.show']);
    $expediente = MenubarItem::where('value', 'clientes.expediente.show')->sole();
    // An administrator removed the shortcut from the edit screen.
    MenubarItemModule::where('menubar_item_id', $expediente->id)->update(['routes' => json_encode(['clientes.show'])]);

    $migration = require database_path('migrations/2026_11_29_000000_add_cliente_solicitudes_menubar_shortcut.php');
    $migration->up();
    $migration->up();

    $nuevo = MenubarItem::where('value', 'clientes.solicitudes.index')->sole();
    expect($nuevo->label)->toBe('Solicitudes del cliente')
        ->and($nuevo->params)->toBe(['cliente' => '{cliente}'])
        ->and(MenubarItemModule::where('menubar_item_id', $nuevo->id)->where('module_id', $module->id)->sole()->routes)
        ->toBe(['clientes.show', 'clientes.edit', 'clientes.expediente.show'])
        ->and(MenubarItemModule::where('menubar_item_id', $expediente->id)->sole()->routes)->toBe(['clientes.show'])
        ->and(MenubarItem::where('value', 'solicitudes.create')->exists())->toBeFalse();
});
