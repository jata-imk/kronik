<?php

require_once __DIR__.'/Support/SolicitudFixtures.php';
require_once __DIR__.'/Support/ProductoFixtures.php';
require_once __DIR__.'/Support/ClienteFixtures.php';
require_once __DIR__.'/Support/AuditAssertions.php';
require_once __DIR__.'/Support/NotificationFixtures.php';
require_once __DIR__.'/Support/SicFixtures.php';

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function activarEmpresaPrueba(): App\Models\EmpresaConfiguracion
{
    return App\Models\EmpresaConfiguracion::updateOrCreate(['singleton_key' => 'default'], [
        'estatus' => 'activa', 'tipo_persona' => 'fisica', 'razon_social' => 'Financiera de prueba',
        'rfc' => 'GODE561231GR8', 'email' => 'operacion@example.test', 'zona_horaria' => 'America/Mexico_City',
    ]);
}

function actingAsSuperAdmin(): App\Models\User
{
    $user = App\Models\User::factory()->withPersonalTeam()->create();
    $team = $user->ownedTeams()->first();
    $sucursal = App\Models\Sucursal::create([
        'nombre' => 'Matriz de prueba',
        'clave' => 'TEST-'.str()->random(8),
        'activa' => true,
    ]);

    $user->forceFill([
        'current_team_id' => $team->id,
        'sucursal_principal_id' => $sucursal->id,
        'current_sucursal_id' => $sucursal->id,
        'is_super_admin' => true,
    ])->save();
    $user->sucursales()->attach($sucursal);

    if (function_exists('setPermissionsTeamId')) {
        setPermissionsTeamId($team->id);
    }

    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    return $user;
}

function grantTeamPermissions(App\Models\User $user, App\Models\Team $team, array $permissions): void
{
    $previous = getPermissionsTeamId();
    try {
        setPermissionsTeamId($team->id);
        foreach ($permissions as $name) {
            $user->givePermissionTo(App\Models\Permission::findOrCreate($name, 'web'));
        }
    } finally {
        setPermissionsTeamId($previous);
        $user->unsetRelation('roles')->unsetRelation('permissions');
    }
}
