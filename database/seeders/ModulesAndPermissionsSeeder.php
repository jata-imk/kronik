<?php

namespace Database\Seeders;

use App\Models\Module;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class ModulesAndPermissionsSeeder extends Seeder
{
    public function run()
    {
        $dashboard = Module::updateOrCreate(
            ['name' => 'dashboard'],
            [
                'icon' => 'pi-home',
                'route_name' => 'dashboard',
                'parent_id' => null,
            ],
        );

        $admin = Module::updateOrCreate(
            ['name' => 'admin'],
            [
                'icon' => 'pi-shield',
                'route_name' => 'admin.dashboard',
                'parent_id' => null,
            ],
        );

        $users = Module::updateOrCreate(
            ['name' => 'users'],
            [
                'icon' => 'pi-user',
                'route_name' => 'admin.users',
                'parent_id' => $admin->id,
            ],
        );

        $roles = Module::updateOrCreate(
            ['name' => 'roles'],
            [
                'icon' => 'pi-key',
                'route_name' => 'admin.roles',
                'parent_id' => $admin->id,
            ],
        );

        $menubarItems = Module::updateOrCreate(
            ['name' => 'menubar-items'],
            [
                'icon' => 'pi-bars',
                'route_name' => 'admin.menubar-items',
                'parent_id' => $admin->id,
            ],
        );

        $activityLog = Module::updateOrCreate(
            ['name' => 'activity-log'],
            [
                'icon' => 'pi-history',
                'route_name' => 'admin.users.activity',
                'parent_id' => $admin->id,
            ],
        );

        $configuracionEmpresa = Module::updateOrCreate(
            ['name' => 'configuracion-empresa'],
            [
                'icon' => 'pi-building',
                'route_name' => 'admin.configuracion-empresa',
                'parent_id' => $admin->id,
            ],
        );

        $sucursales = Module::updateOrCreate(
            ['name' => 'sucursales'],
            [
                'icon' => 'pi-map-marker',
                'route_name' => 'admin.sucursales',
                'parent_id' => $configuracionEmpresa->id,
            ],
        );

        $clientes = Module::updateOrCreate(
            ['name' => 'clientes'],
            [
                'icon' => 'pi-users',
                'route_name' => 'clientes',
                'parent_id' => null,
            ],
        );

        $productosCrediticios = Module::updateOrCreate(
            ['name' => 'productos-crediticios'],
            [
                'icon' => 'pi-wallet',
                'route_name' => 'productos-crediticios.index',
                'parent_id' => null,
            ],
        );

        $plantillasDocumentos = Module::updateOrCreate(
            ['name' => 'plantillas-documentos'],
            [
                'icon' => 'pi-file-edit',
                'route_name' => 'plantillas-documentos.index',
                'parent_id' => null,
            ],
        );

        $documentos = Module::updateOrCreate(
            ['name' => 'documentos'],
            [
                'icon' => 'pi-file-pdf',
                'route_name' => 'plantillas-documentos.index',
                'parent_id' => $plantillasDocumentos->id,
            ],
        );

        $historial = Module::updateOrCreate(
            ['name' => 'historial-crediticio'],
            [
                'icon' => 'pi-list',
                'route_name' => 'historial-crediticio',
                'parent_id' => $clientes->id,
            ],
        );

        $circuloCredito = Module::updateOrCreate(
            ['name' => 'circulo-credito'],
            [
                'icon' => 'pi-list',
                'route_name' => 'circulo-credito',
                'parent_id' => $historial->id,
            ],
        );

        $teams = Module::updateOrCreate(
            ['name' => 'teams'],
            [
                'icon' => 'pi-sitemap',
                'route_name' => 'teams',
                'parent_id' => null,
            ],
        );

        $actionsPerModule = [
            'cotizaciones' => ['authorize', 'issue', 'read', 'create', 'download'],
            'creditos' => ['read', 'disburse', 'pay', 'reverse payments', 'prepay', 'settle'],
            'comunicaciones' => ['read', 'manage', 'send test'],
            'plantillas-notificaciones' => ['read', 'create', 'update', 'version', 'activate', 'retire'],
            'solicitudes' => ['create', 'read', 'update', 'assign', 'review', 'cancel', 'approve', 'prepare package', 'receive signature', 'review signature'],
            'evaluacion-solicitudes' => ['create', 'read'],
            'cumplimiento' => ['create', 'read'],
            'dashboard' => ['read'],
            'admin' => ['access'],
            'users' => ['create', 'read', 'update', 'delete'],
            'roles' => ['create', 'read', 'update', 'delete'],
            'menubar-items' => ['create', 'read', 'update', 'delete'],
            'activity-log' => ['read'],
            'configuracion-empresa' => ['read', 'update'],
            'sucursales' => ['create', 'read', 'update', 'delete'],
            'clientes' => ['create', 'read', 'update', 'delete', 'transfer'],
            'productos-crediticios' => ['create', 'read', 'update', 'activate', 'retire', 'version', 'simulate', 'manage commissions', 'manage origination', 'read calendar', 'manage calendar', 'suspend'],
            'plantillas-documentos' => ['create', 'read', 'update', 'activate', 'retire', 'version'],
            'documentos' => ['read', 'generate', 'download'],
            'historial-crediticio' => ['read'],
            'circulo-credito' => ['create', 'read', 'reconcile'],
            'teams' => ['read', 'add members', 'delete', 'remove members', 'update', 'update members', 'create'],
        ];

        foreach ([
            Module::updateOrCreate(['name' => 'cotizaciones'], ['icon' => 'pi-calculator', 'route_name' => 'cotizaciones.index', 'parent_id' => null]),
            Module::updateOrCreate(['name' => 'creditos'], ['icon' => 'pi-wallet', 'route_name' => 'creditos', 'parent_id' => null]),
            Module::updateOrCreate(['name' => 'comunicaciones'], ['icon' => 'pi-envelope', 'route_name' => 'comunicaciones.index', 'parent_id' => null]),
            Module::updateOrCreate(['name' => 'solicitudes'], ['icon' => 'pi-folder-open', 'route_name' => 'solicitudes', 'parent_id' => null]),
            Module::updateOrCreate(['name' => 'evaluacion-solicitudes'], ['icon' => 'pi-chart-bar', 'route_name' => 'evaluacion-solicitudes', 'parent_id' => null]),
            Module::updateOrCreate(['name' => 'cumplimiento'], ['icon' => 'pi-shield', 'route_name' => 'cumplimiento', 'parent_id' => null]),
            Module::updateOrCreate(['name' => 'plantillas-notificaciones'], ['icon' => 'pi-comment', 'route_name' => 'notificaciones.index', 'parent_id' => null]),
            $dashboard,
            $admin,
            $users,
            $roles,
            $menubarItems,
            $activityLog,
            $configuracionEmpresa,
            $sucursales,
            $clientes,
            $productosCrediticios,
            $plantillasDocumentos,
            $documentos,
            $historial,
            $circuloCredito,
            $teams,
        ] as $module) {
            foreach ($actionsPerModule[$module->name] as $action) {
                Permission::updateOrCreate(
                    [
                        'name' => "{$action} {$module->name}",
                        'guard_name' => 'web',
                    ],
                    [
                        'module_id' => $module->id,
                    ],
                );
            }
        }
    }
}
