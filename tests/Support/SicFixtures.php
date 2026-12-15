<?php

use App\Models\Cliente;
use App\Models\CodigoPostal;
use App\Models\DivisionAdministrativa;
use App\Models\Pais;
use App\Models\Sic;
use App\Models\SicApi;
use App\Models\SicQuery;
use App\Models\User;
use Database\Seeders\SicsSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

function sicQaFixture(?Cliente $cliente = null, ?User $actor = null): array
{
    activarEmpresaPrueba();
    $actor ??= actingAsSuperAdmin();
    $nuevoCliente = $cliente === null;
    $cliente ??= Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id, 'primer_nombre' => 'JUAN', 'apellido_paterno' => 'PRUEBA', 'fecha_nacimiento' => '1990-01-01']);
    $pais = Pais::create(['nombre_es' => 'México', 'nombre_us' => 'Mexico', 'codigo_iso' => 'MX', 'codigo_iso3' => 'MEX']);
    $estado = DivisionAdministrativa::create(['pais_id' => $pais->id, 'nombre' => 'Ciudad de México', 'nivel' => 1]);
    $cp = CodigoPostal::create(['codigo' => '01000', 'pais_id' => $pais->id, 'division_admin_id' => $estado->id,
        'datos_adicionales' => ['nombre_ciudad' => 'Ciudad de México']]);
    $municipio = DivisionAdministrativa::create(['pais_id' => $pais->id, 'nombre' => 'Álvaro Obregón', 'nivel' => 2, 'division_padre_id' => $estado->id]);
    $colonia = DivisionAdministrativa::create(['pais_id' => $pais->id, 'nombre' => 'Centro (Área 1)', 'nivel' => 3, 'division_padre_id' => $municipio->id]);
    $cliente->direcciones()->create(['tipo' => 'personal', 'pais_id' => $pais->id, 'codigo_postal_id' => $cp->id, 'division_admin_uno_id' => $estado->id,
        'division_admin_dos_id' => $municipio->id, 'division_admin_tres_id' => $colonia->id, 'linea_uno' => 'AV PRUEBA 1', 'coordenadas' => ['lat' => 19.35, 'lng' => -99.19]]);
    if ($nuevoCliente) {
        Storage::fake('local');
    }
    Storage::disk('local')->put('consentimiento.pdf', 'Autorización sintética');
    $c = $cliente->consentimientosSic()->create(['registrado_por' => $actor->id, 'medio' => 'firma_autografa', 'otorgado_en' => now()->subDay(),
        'evidencia_disk' => 'local', 'evidencia_path' => 'consentimiento.pdf', 'evidencia_nombre_original' => 'consentimiento.pdf', 'evidencia_mime_type' => 'application/pdf', 'evidencia_tamano_bytes' => 10]);
    config(['sic.qa_habilitado' => true, 'sic.sandbox' => true, 'sic.api_key' => 'QA-FAKE', 'sic.host' => 'https://services.circulodecredito.com.mx']);
    Queue::fake();
    test()->seed(SicsSeeder::class);

    return [$actor, $cliente, ['api' => 'fico_score_v2', 'consentimiento_id' => $c->id, 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true], $c];
}

function historicalSicQuery(Cliente $cliente, array $attributes = []): SicQuery
{
    return SicQuery::create(array_merge([
        'cliente_id' => $cliente->id,
        'sic_id' => Sic::where('clave', 'circulo-credito')->firstOrFail()->id,
        'sic_api_id' => SicApi::where('clave', 'fico_score_v2')->firstOrFail()->id,
        'fecha_consulta' => now(),
        'status' => 'success',
        'response_data' => ['secreto' => 'NO_EXPONER_RESPUESTA'],
        'mensaje_error' => 'NO_EXPONER_ERROR',
    ], $attributes));
}
