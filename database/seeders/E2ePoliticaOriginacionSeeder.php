<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\OriginacionPolitica;
use App\Models\ProductoVersion;
use App\Models\User;
use App\Services\FechaEmpresa;
use App\Services\OriginacionPoliticaService;
use App\Services\ProductoVersionService;
use App\Services\SolicitudService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/** Isolated browser fixture for the product origination policy (Entrega 4). */
class E2ePoliticaOriginacionSeeder extends Seeder
{
    public const FIXTURE = 'storage/framework/testing/politica-originacion-e2e.json';

    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_POLITICA_ORIGINACION'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('La política de originación E2E requiere el entorno aislado.');
        }

        $admin = User::where('email', 'test@example.com')->firstOrFail();
        setPermissionsTeamId($admin->current_team_id);
        $lector = User::factory()->create([
            'email' => 'lector.politica@example.test', 'password' => bcrypt('password'),
            'current_team_id' => $admin->current_team_id, 'current_sucursal_id' => $admin->current_sucursal_id,
            'sucursal_principal_id' => $admin->current_sucursal_id,
        ]);
        $admin->currentTeam->users()->attach($lector);
        $lector->sucursales()->attach($admin->current_sucursal_id);
        $lector->givePermissionTo(['read productos-crediticios']);

        $versiones = app(ProductoVersionService::class);
        $hoy = app(FechaEmpresa::class)->hoy()->toDateString();
        $heredado = $this->producto('POL-HEREDADA', 'Crédito política heredada', $admin);
        // Historical policy stored before ADR 0049, with its internal reference.
        $condiciones = ['modalidad' => 'individual', 'sic' => 'manual_permitido', 'monto_maximo' => '50000.00', 'vigencia_dias' => 15,
            'documentos' => ['ine'], 'referencia_validacion' => 'Acta sintética QA-01', 'criterio_capacidad' => 'Revisar ingresos sintéticos.'];
        OriginacionPolitica::create(['producto_version_id' => $heredado->id, 'numero' => 1, 'creada_por' => $admin->id,
            'condiciones' => $condiciones, 'snapshot_hash' => hash('sha256', json_encode($condiciones))]);
        app(OriginacionPoliticaService::class)->crear($heredado, ['version_anterior' => 1, 'modalidad' => 'individual',
            'sic' => 'manual_permitido', 'monto_maximo' => '50000.00', 'vigencia_dias' => 20,
            'documentos' => ['ine', 'comprobante_domicilio'], 'criterio_capacidad' => '', 'confirmacion' => true], $admin);
        $v2 = $versiones->nuevaVersion($heredado->producto, $heredado, $admin->id);
        $v2->forceFill(['monto_maximo' => '30000.00'])->save();

        $nuevo = $this->producto('POL-NUEVA', 'Crédito política nueva', $admin);
        $cliente = Cliente::factory()->create(['primer_nombre' => 'Caso', 'apellido_paterno' => 'Politica',
            'sucursal_id' => $admin->current_sucursal_id]);
        $solicitud = app(SolicitudService::class)->crear([
            'cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid(), 'producto_version_id' => $nuevo->id,
            'monto' => '10000.00', 'plazo' => 12, 'periodicidad' => 'mensual', 'metodo' => 'cuota_nivelada',
            'fecha_estimada' => $hoy,
        ], $admin);

        file_put_contents(base_path(self::FIXTURE), json_encode([
            'heredado_v1' => $heredado->id, 'heredado_v2' => $v2->id, 'nuevo_v1' => $nuevo->id,
            'heredado_producto' => $heredado->producto_crediticio_id, 'nuevo_producto' => $nuevo->producto_crediticio_id,
            'solicitud' => $solicitud->id,
        ], JSON_THROW_ON_ERROR));
    }

    private function producto(string $clave, string $nombre, User $admin): ProductoVersion
    {
        $servicio = app(ProductoVersionService::class);
        $producto = $servicio->crear(['clave' => $clave, 'nombre' => $nombre, 'version' => [
            'monto_minimo' => '5000.00', 'monto_maximo' => '100000.00', 'tasa_ordinaria_anual' => '36.00', 'tasa_moratoria_anual' => '72.00',
            'dias_gracia_mora' => 3, 'cat_aplica' => true, 'politica_mora' => null, 'fiscalidad' => null,
            'periodicidades' => [['periodicidad' => 'mensual', 'plazo_minimo' => 3, 'plazo_maximo' => 24, 'plazo_predeterminado' => 12]],
            'reglas' => ['metodos_amortizacion' => ['cuota_nivelada'], 'permite_prepago_parcial' => true,
                'permite_liquidacion_anticipada' => true, 'monto_minimo_prepago' => '500.00', 'aplicacion_prepago' => 'reducir_plazo'],
            'comisiones' => [],
        ]], $admin->id);

        return $servicio->activar($producto->versiones()->first(), app(FechaEmpresa::class)->hoy()->toDateString());
    }
}
