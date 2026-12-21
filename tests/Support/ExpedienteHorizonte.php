<?php

namespace Tests\Support;

use App\Models\Cliente;
use App\Services\ConfiguracionExpedienteService;
use App\Services\PendientesExpedienteService;
use App\Services\RenovacionEconomicaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

final class ExpedienteHorizonte
{
    public static function preparar($test, Cliente $cliente): void
    {
        $rol = $cliente->esMoral() ? 'moral' : 'fisica';
        $config = app(ConfiguracionExpedienteService::class);
        $plazo = ['unidad' => 'meses', 'cantidad' => 6];
        $test->post(route('admin.configuracion-empresa.expediente'), ['numero' => 0, 'confirmacion' => true, 'aviso' => 7, 'documental' => 'envio', 'economico' => 'aprobacion',
            'fisica' => $rol === 'fisica' ? $plazo : null, 'moral' => $rol === 'moral' ? $plazo : null, 'nuevos' => ['Soporte de actividad'], 'retirados' => [],
            'requisitos' => [['tipo' => 'nuevo_0', 'titular' => $rol, 'obligatorio' => true, 'modo' => 'plazo', 'plazo' => $plazo]]])->assertSessionHasNoErrors();
        $tipo = $config->leer()['requisitos'][0]['tipo'];
        $url = route('clientes.documentos.store', $cliente);
        $subir = function ($anterior = null) use ($test, $cliente, $tipo, $url) {
            $test->post($url, ['tipo' => 'adicional', 'tipo_institucional' => $tipo, 'nombre' => 'Soporte de actividad', 'reemplaza_documento_id' => $anterior,
                'operacion' => (string) Str::uuid(), 'archivo' => UploadedFile::fake()->createWithContent('soporte.pdf', "%PDF-1.4\n% Soporte QA\n%%EOF")])->assertSessionHasNoErrors();

            return $cliente->documentos()->where('tipo_institucional', $tipo)->where('es_actual', true)->sole();
        };
        $doc = $subir();
        $nuevo = $subir($doc->id);
        expect($nuevo->version)->toBe(2)->and($doc->fresh()->es_actual)->toBeFalse();
        $svc = app(RenovacionEconomicaService::class);
        foreach ([1, 2] as $intento) {
            $cliente->refresh();
            $test->patch(route('clientes.expediente.perfil.update', $cliente), ['actividad_economica' => 'Servicios de prueba',
                'confirmar' => 1, 'configuracion' => 1, 'version_perfil' => $svc->version($cliente), 'operacion' => (string) Str::uuid()] + $svc->datos($cliente))->assertSessionHasNoErrors();
        }
        expect($svc->historial($cliente))->toHaveCount(2);
        $items = app(PendientesExpedienteService::class)->evaluar($cliente, ['expediente_version' => 1]);
        expect(array_column($items, 'ok'))->toBe([true, true]);
    }
}
