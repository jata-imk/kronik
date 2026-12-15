<?php

use App\Models\Cliente;
use App\Models\MenubarItem;
use App\Models\MenubarItemModule;
use App\Models\Module;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\MenubarItemService;
use Database\Seeders\ModulesAndPermissionsSeeder;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(ModulesAndPermissionsSeeder::class);
    $this->actor = actingAsSuperAdmin();
    $this->actingAs($this->actor);
    $this->module = Module::where('name', 'clientes')->sole();
    $this->cliente = Cliente::factory()->create(['sucursal_id' => $this->actor->current_sucursal_id]);
});

function pantallaItem(Module $module, array $routes, array $extra = []): MenubarItem
{
    $item = MenubarItem::create([...['label' => 'Acción compartida', 'type' => 'route:name', 'value' => 'clientes.index'], ...$extra]);
    if ($routes !== []) {
        MenubarItemModule::create(['menubar_item_id' => $item->id, 'module_id' => $module->id, 'routes' => $routes]);
    }

    return $item;
}

function labelsEn(\Illuminate\Testing\TestResponse $response): array
{
    $labels = [];
    $collect = function (array $items) use (&$collect, &$labels) {
        foreach ($items as $item) {
            if (($item['kind'] ?? null) !== 'system') {
                $labels[] = $item['label'];
            }
            $collect($item['items'] ?? []);
        }
    };
    $collect($response->viewData('page')['props']['menubarItems']);

    return $labels;
}

function quitar(MenubarItem $item, ?string $screen = 'clientes.index', ?string $from = null)
{
    return test()->from($from ?? route('clientes.index'))
        ->delete(route('admin.menubar-items.quitar-pantalla', $item), $screen === null ? [] : ['screen' => $screen]);
}

test('quita solo la pantalla actual y conserva la otra para todos los usuarios', function () {
    $item = pantallaItem($this->module, ['clientes.index', 'clientes.show']);

    quitar($item)->assertRedirect(route('clientes.index'))->assertSessionHas('flash.menubarPantalla.message',
        '«Acción compartida» se quitó de esta pantalla para todos los usuarios.');

    expect(MenubarItemModule::where('menubar_item_id', $item->id)->sole()->routes)->toBe(['clientes.show']);
    $otro = actingAsSuperAdmin();
    expect(labelsEn($this->actingAs($otro)->get(route('clientes.index'))))->not->toContain('Acción compartida')
        ->and(labelsEn($this->get(route('clientes.show', $this->cliente))))->toContain('Acción compartida');
});

test('la última asociación deja el elemento sin asignación sin borrarlo', function () {
    $item = pantallaItem($this->module, ['clientes.index']);
    $otra = MenubarItemModule::create(['menubar_item_id' => $item->id, 'module_id' => Module::where('name', '!=', 'clientes')->first()->id, 'routes' => ['clientes.index']]);

    quitar($item)->assertRedirect();

    expect(MenubarItem::find($item->id))->not->toBeNull()
        ->and(MenubarItemModule::where('menubar_item_id', $item->id)->count())->toBe(0)
        ->and(labelsEn($this->get(route('clientes.index'))))->not->toContain('Acción compartida');
});

test('un grupo visible por un descendiente asignado explica el motivo sin cambios ni auditoría', function (bool $activacionPropia) {
    $grupo = pantallaItem($this->module, $activacionPropia ? ['clientes.index', 'clientes.show'] : ['clientes.show'],
        ['label' => 'Grupo compartido', 'type' => 'menu', 'value' => null]);
    $subgrupo = pantallaItem($this->module, [], ['label' => 'Subgrupo', 'type' => 'menu', 'value' => null, 'parent_id' => $grupo->id]);
    pantallaItem($this->module, ['clientes.index'], ['label' => 'Acción hija', 'parent_id' => $subgrupo->id]);
    $routes = MenubarItemModule::where('menubar_item_id', $grupo->id)->sole()->routes;
    $before = Activity::count();

    quitar($grupo)->assertSessionHasErrors(['screen' => '«Grupo compartido» es un grupo: aparece en esta pantalla mientras contenga elementos asignados aquí («Acción hija»). Quítalos para ocultarlo.']);

    expect(MenubarItemModule::where('menubar_item_id', $grupo->id)->sole()->routes)->toBe($routes)
        ->and(Activity::count())->toBe($before)
        ->and(labelsEn($this->get(route('clientes.index'))))->toContain('Grupo compartido', 'Acción hija');
})->with(['con activación propia' => true, 'solo por descendientes' => false]);

test('quitar la acción descendiente oculta el grupo sin tocar su configuración', function () {
    $grupo = pantallaItem($this->module, [], ['label' => 'Grupo compartido', 'type' => 'menu', 'value' => null]);
    $hija = pantallaItem($this->module, ['clientes.index', 'clientes.show'], ['label' => 'Acción hija', 'parent_id' => $grupo->id]);

    quitar($hija)->assertRedirect();

    expect(labelsEn($this->get(route('clientes.index'))))->not->toContain('Grupo compartido')
        ->and(labelsEn($this->get(route('clientes.show', $this->cliente))))->toContain('Grupo compartido', 'Acción hija')
        ->and(MenubarItem::find($grupo->id))->not->toBeNull();
});

test('un elemento que ya no está en la pantalla responde en español sin auditar', function () {
    $item = pantallaItem($this->module, ['clientes.show']);
    $before = Activity::count();

    quitar($item)->assertSessionHasErrors(['screen' => '«Acción compartida» ya no aparece en esta pantalla. Actualiza el menú para ver la configuración vigente.']);
    $response = $this->from(route('clientes.index'))->deleteJson(route('admin.menubar-items.quitar-pantalla', $item))->assertUnprocessable();
    expect($response->json('errors.screen.0'))->toBe('El campo pantalla actual es obligatorio.')
        ->and(json_encode($response->json()))->not->toContain('validation.')
        ->and(Activity::count())->toBe($before);
});

test('una activación histórica bajo otro módulo también se retira', function () {
    $legado = Module::where('name', '!=', 'clientes')->first();
    $item = pantallaItem($legado, ['clientes.index', 'admin.users.index']);

    quitar($item)->assertRedirect();

    expect(MenubarItemModule::where('menubar_item_id', $item->id)->sole()->only(['module_id', 'routes']))
        ->toBe(['module_id' => $legado->id, 'routes' => ['admin.users.index']]);
});

test('lectura del menú no ofrece ni ejecuta la acción', function () {
    $item = pantallaItem($this->module, ['clientes.index']);
    $reader = User::factory()->withPersonalTeam()->create();
    $reader->forceFill(['current_team_id' => $reader->ownedTeams()->first()->id])->save();
    grantTeamPermissions($reader, $reader->currentTeam, ['read clientes', 'read menubar-items']);
    $before = Activity::count();

    $this->actingAs($reader)->get(route('clientes.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('menubarAdmin.canRead', true)->where('menubarAdmin.canUpdate', false));
    quitar($item)->assertForbidden();

    expect(MenubarItemModule::where('menubar_item_id', $item->id)->sole()->routes)->toBe(['clientes.index'])
        ->and(Activity::count())->toBe($before);
});

test('actualizar permite quitar de la pantalla pero el borrado global exige su permiso', function () {
    $item = pantallaItem($this->module, ['clientes.index', 'clientes.show']);
    $editor = User::factory()->withPersonalTeam()->create();
    $editor->forceFill(['current_team_id' => $editor->ownedTeams()->first()->id])->save();
    grantTeamPermissions($editor, $editor->currentTeam, ['read clientes', 'update menubar-items']);

    $this->actingAs($editor)->get(route('clientes.index'))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('menubarAdmin.canUpdate', true)->where('menubarAdmin.canRead', false)->where('menubarAdmin.currentRouteName', 'clientes.index'));
    quitar($item)->assertRedirect();
    $this->delete(route('admin.menubar-items.destroy', $item))->assertForbidden();

    expect(MenubarItem::find($item->id))->not->toBeNull()
        ->and(MenubarItemModule::where('menubar_item_id', $item->id)->sole()->routes)->toBe(['clientes.show']);
});

test('audita una modificación con actor, sujeto y campos cambiados sin datos de la configuración', function () {
    $item = pantallaItem($this->module, ['clientes.index', 'clientes.show']);
    setPermissionsTeamId(987654);

    $this->withSession(['flash' => ['banner' => 'Aviso previo']]);
    quitar($item)->assertRedirect()->assertSessionHas('flash.banner', 'Aviso previo');

    $activity = Activity::where('event', 'menubar_item.updated')->sole();
    expect($activity->causer_id)->toBe($this->actor->id)
        ->and($activity->subject_type)->toBe(MenubarItem::class)->and($activity->subject_id)->toBe($item->id)
        ->and($activity->properties['changed_fields'])->toBe(['modules'])
        ->and($activity->properties['result'])->toBe('applied')
        ->and(json_encode($activity->properties))->not->toContain('clientes.')->not->toContain('Acción compartida')
        ->and(Activity::count())->toBe(1);
});

test('el servicio revierte la retirada si falla la auditoría y restaura el contexto de equipo', function () {
    $item = pantallaItem($this->module, ['clientes.index']);
    $this->mock(ActivityLogService::class)->shouldReceive('log')->andThrow(new RuntimeException('fallo sintético'));
    setPermissionsTeamId(555555);

    expect(fn () => app(MenubarItemService::class)->quitarDePantalla($item, 'clientes.index', $this->actor))->toThrow(RuntimeException::class);

    expect(MenubarItemModule::where('menubar_item_id', $item->id)->sole()->routes)->toBe(['clientes.index'])
        ->and(getPermissionsTeamId())->toBe(555555);
});
