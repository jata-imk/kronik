<?php

namespace Tests\Support;

use App\Models\Cliente;

final class DomicilioSolicitud
{
    public static function crear(Cliente $cliente): void
    {
        if (! $cliente->direcciones()->exists()) {
            $pais = \App\Models\Pais::firstOrCreate(['codigo_iso' => 'MX'], ['nombre_es' => 'México', 'nombre_us' => 'Mexico', 'codigo_iso3' => 'MEX']);
            $estado = \App\Models\DivisionAdministrativa::create(['pais_id' => $pais->id, 'nombre' => 'Yucatán', 'nivel' => 1]);
            $municipio = \App\Models\DivisionAdministrativa::create(['pais_id' => $pais->id, 'nombre' => 'Mérida', 'nivel' => 2, 'division_padre_id' => $estado->id]);
            $colonia = \App\Models\DivisionAdministrativa::create(['pais_id' => $pais->id, 'nombre' => 'Centro', 'nivel' => 3, 'division_padre_id' => $municipio->id]);
            $cp = \App\Models\CodigoPostal::firstOrCreate(['codigo' => '97000'], ['pais_id' => $pais->id, 'division_admin_id' => $colonia->id]);
            $cliente->direcciones()->create(['tipo' => 'personal', 'pais_id' => $pais->id, 'codigo_postal_id' => $cp->id,
                'division_admin_uno_id' => $estado->id, 'division_admin_dos_id' => $municipio->id, 'division_admin_tres_id' => $colonia->id,
                'linea_uno' => 'Calle 60', 'coordenadas' => ['lat' => 20, 'lng' => -89]]);
        }
    }
}
