<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Solicitud;
use App\Models\Sucursal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Homonymous clients with several pages of solicitudes for the client-scoped tray E2E. */
final class E2eSolicitudesClienteSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_FRESH_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_SOLICITUDES_CLIENTE'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('Las solicitudes del cliente requieren el lanzador E2E del repositorio.');
        }

        $connection = DB::connection();
        $database = $connection->getDriverName() === 'sqlite' ? realpath((string) $connection->getDatabaseName()) : false;
        if ($database === false || dirname($database) !== realpath(base_path('storage/framework/testing'))
            || ! preg_match('/^kronik-e2e-[0-9a-f-]{36}\.sqlite$/D', basename($database))) {
            throw new RuntimeException('Las solicitudes del cliente requieren una base SQLite E2E aislada.');
        }

        $admin = User::where('email', 'test@example.com')->firstOrFail();
        $norte = Sucursal::where('clave', 'NORTE')->firstOrFail();
        $datos = ['primer_nombre' => 'Homónima', 'segundo_nombre' => null, 'apellido_paterno' => 'Prueba',
            'apellido_materno' => 'Contextual', 'sucursal_id' => $admin->current_sucursal_id];

        DB::transaction(function () use ($admin, $norte, $datos) {
            $primera = Cliente::factory()->create($datos);
            $segunda = Cliente::factory()->create($datos);
            $sinSolicitudes = Cliente::factory()->create([...$datos, 'primer_nombre' => 'Sin', 'apellido_paterno' => 'Solicitudes']);
            $crear = fn (Cliente $cliente, int $sucursalId) => Solicitud::create([
                'cliente_id' => $cliente->id, 'sucursal_id' => $sucursalId,
                'creada_por' => $admin->id, 'responsable_id' => $admin->id,
                'clave_creacion' => (string) str()->uuid(), 'creacion_hash' => str_repeat('0', 64),
            ]);
            foreach (range(1, 12) as $ignored) {
                $crear($primera, $admin->current_sucursal_id);
            }
            foreach (range(1, 2) as $ignored) {
                $crear($primera, $norte->id);
            }
            foreach (range(1, 3) as $ignored) {
                $crear($segunda, $admin->current_sucursal_id);
            }

            $this->command->line('SOLICITUDES_CLIENTE_PRIMERA='.$primera->id);
            $this->command->line('SOLICITUDES_CLIENTE_SEGUNDA='.$segunda->id);
            $this->command->line('SOLICITUDES_CLIENTE_SIN='.$sinSolicitudes->id);
        });
    }
}
