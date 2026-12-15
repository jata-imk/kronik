<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\MenubarItem;
use App\Models\MenubarItemModule;
use App\Models\Module;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/** Shared menu items on two client screens for the "Quitar de esta pantalla" E2E. */
final class E2eMenubarPantallaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_FRESH_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_MENUBAR_PANTALLA'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Quitar de esta pantalla requiere el lanzador E2E del repositorio.');
        }

        $connection = DB::connection();
        $database = $connection->getDriverName() === 'sqlite' ? realpath((string) $connection->getDatabaseName()) : false;
        if ($database === false || dirname($database) !== realpath(base_path('storage/framework/testing'))
            || ! preg_match('/^kronik-e2e-[0-9a-f-]{36}\.sqlite$/D', basename($database))) {
            throw new RuntimeException('Quitar de esta pantalla requiere una base SQLite E2E aislada.');
        }

        $admin = User::where('email', 'test@example.com')->firstOrFail();
        $reader = User::where('email', 'consulta.clientes@example.test')->firstOrFail();
        $module = Module::where('name', 'clientes')->firstOrFail();

        DB::transaction(function () use ($admin, $reader, $module) {
            // Idempotent per test: a retry restores the same shared configuration.
            $labels = ['Acción hija E2E', 'Acción compartida E2E', 'Acción única E2E', 'Grupo E2E'];
            $previos = MenubarItem::whereIn('label', $labels)->pluck('id');
            MenubarItemModule::whereIn('menubar_item_id', $previos)->delete();
            MenubarItem::whereIn('id', $previos)->whereNotNull('parent_id')->delete();
            MenubarItem::whereIn('id', $previos)->delete();
            $cliente = Cliente::factory()->create(['sucursal_id' => $admin->current_sucursal_id]);
            $crear = function (string $label, array $routes, array $extra = []) use ($module) {
                $item = MenubarItem::create([...['label' => $label, 'type' => 'route:name', 'value' => 'clientes.index', 'sort_order' => 900], ...$extra]);
                MenubarItemModule::create(['menubar_item_id' => $item->id, 'module_id' => $module->id, 'routes' => $routes]);

                return $item;
            };
            $compartida = $crear('Acción compartida E2E', ['clientes.index', 'clientes.show']);
            $crear('Acción única E2E', ['clientes.show']);
            $grupo = $crear('Grupo E2E', ['clientes.show'], ['type' => 'menu', 'value' => null]);
            $crear('Acción hija E2E', ['clientes.show'], ['parent_id' => $grupo->id]);

            // The client reader can also consult (not change) the menu configuration.
            $previous = getPermissionsTeamId();
            setPermissionsTeamId($reader->current_team_id);
            $reader->givePermissionTo(Permission::findOrCreate('read menubar-items', 'web'));
            setPermissionsTeamId($previous);
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            $this->command->line('MENUBAR_PANTALLA_CLIENTE='.$cliente->id);
            $this->command->line('MENUBAR_PANTALLA_COMPARTIDA='.$compartida->id);
        });
    }
}
