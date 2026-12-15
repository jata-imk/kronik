<?php

namespace Database\Seeders;

use App\Models\MenubarItem;
use App\Models\MenubarItemModule;
use App\Models\Module;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Additive upgrade: never reapply the general menu seed over a customized menu. */
class ClienteAccesosMenubarSeeder extends Seeder
{
    /** Shortcut => [label, icon, params, screens where it appears]. */
    private const ACCESOS = [
        'clientes.expediente.show' => ['Abrir expediente', 'pi pi-folder-open', ['cliente' => '{cliente}'], ['clientes.show', 'clientes.edit']],
        'solicitudes.create' => ['Nueva solicitud', 'pi pi-file-edit', null, ['clientes.show', 'clientes.edit']],
        'clientes.solicitudes.index' => ['Solicitudes del cliente', 'pi pi-list', ['cliente' => '{cliente}'], ['clientes.show', 'clientes.edit', 'clientes.expediente.show']],
    ];

    public function run(): void
    {
        $this->instalar(array_keys(self::ACCESOS));
    }

    /** Installs only the given shortcuts so later upgrades do not reapply earlier ones. */
    public function instalar(array $routes): void
    {
        DB::transaction(function () use ($routes) {
            $module = Module::where('name', 'clientes')->first();
            if (! $module) {
                return;
            }

            foreach (array_intersect_key(self::ACCESOS, array_flip($routes)) as $route => [$label, $icon, $params, $screens]) {
                $item = MenubarItem::where('type', 'route:name')->where('value', $route)
                    ->whereHas('menubarItemModules', fn ($q) => $q->where('module_id', $module->id))
                    ->orderBy('id')->first();
                if (! $item) {
                    $item = MenubarItem::create([
                        'label' => $label, 'icon' => $icon, 'type' => 'route:name',
                        'value' => $route, 'params' => $params, 'parent_id' => null,
                        'sort_order' => (int) MenubarItem::max('sort_order') + 1,
                    ]);
                } elseif ($item->parent_id !== null) {
                    // These actions now belong in the top strip, not the client dropdown.
                    $item->update(['parent_id' => null]);
                }

                $link = MenubarItemModule::firstOrNew(['menubar_item_id' => $item->id, 'module_id' => $module->id]);
                $link->routes = array_values(array_unique([...($link->routes ?? []), ...$screens]));
                $link->save();
            }
        });
    }
}
