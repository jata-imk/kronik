<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\OriginacionPoliticaService;
use App\Services\SolicitudService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\BulletScenario;

final class E2eExpedienteTemaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_FRESH_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_RECORRIDO_SOLICITUD'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('El expediente visual requiere el lanzador E2E del repositorio.');
        }

        $connection = DB::connection();
        $database = $connection->getDriverName() === 'sqlite' ? realpath((string) $connection->getDatabaseName()) : false;
        if ($database === false || dirname($database) !== realpath(base_path('storage/framework/testing'))
            || ! preg_match('/^kronik-e2e-[0-9a-f-]{36}\.sqlite$/D', basename($database))) {
            throw new RuntimeException('El expediente visual requiere una base SQLite E2E aislada.');
        }

        $actor = User::where('email', 'operador.recorrido@example.test')->firstOrFail();
        setPermissionsTeamId($actor->current_team_id);
        auth()->setUser($actor);

        $version = BulletScenario::producto($actor, 'periodicos');
        app(OriginacionPoliticaService::class)->crear($version, [
            'version_anterior' => 1,
            'modalidad' => 'individual',
            'sic' => 'manual_permitido',
            'monto_maximo' => '50000.00',
            'vigencia_dias' => 15,
            'documentos' => ['ine', 'comprobante_domicilio'],
            'confirmacion' => true,
            'criterio_capacidad' => 'Revisar ingresos y egresos sintéticos.',
        ], $actor);

        $solicitud = BulletScenario::solicitud($actor, $version);
        $solicitud = app(SolicitudService::class)->enviar($solicitud, $solicitud->lock_version, $actor);
        // Dos recepciones heredadas para la revisión excepcional.
        $cliente = $solicitud->cliente;
        $base = $cliente->documentos()->where('tipo', 'ine')->firstOrFail();
        foreach (['Ingresos anteriores', 'Identificación anterior'] as $nombre) {
            $cliente->documentos()->create(['tipo' => 'adicional', 'estado' => 'recibido', 'es_actual' => true, 'nombre' => $nombre, 'version' => 1] + $base->only(['path', 'disk', 'mime_type', 'nombre_original', 'tamano_bytes', 'recibido_en']));
        }
        $this->command->line('EXPEDIENTE_TEMA_SOLICITUD='.$solicitud->id);
    }
}
