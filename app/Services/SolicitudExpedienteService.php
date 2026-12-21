<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\ClienteDocumento;

class SolicitudExpedienteService
{
    private function empresarial(Cliente $cliente, ?array $revision): bool
    {
        // Sin fotografía se está preparando una nueva revisión. Las ya guardadas conservan su formato.
        return $cliente->esMoral() && ($revision === null || isset($revision['formato_expediente_pm']));
    }

    public function huella(Cliente $cliente, ?array $revision = null): string
    {
        $documentos = ClienteDocumento::where('cliente_id', $cliente->id)->where('es_actual', true)
            ->orderBy('id')->get(['id', 'tipo', 'version', 'estado', 'vence_en', 'revisado_en', 'tamano_bytes']);

        return hash('sha256', json_encode([
            ...($this->empresarial($cliente, $revision) ? [
                'constitucion' => \Illuminate\Support\Facades\DB::table('cliente_constituciones')->where('cliente_id', $cliente->id)->first(),
                'sociedad' => \Illuminate\Support\Facades\DB::table('cliente_participaciones')->where('cliente_id', $cliente->id)->orderBy('id')->get(),
                'titulares' => $cliente->documentos()->where('es_actual', true)->orderBy('id')->get(['id', 'clase_pm', 'participacion_id']),
            ] : []),
            'cliente' => $this->identidad($cliente, $revision), 'documentos' => $documentos->toArray(),
        ], JSON_THROW_ON_ERROR));
    }

    public function datosCliente(Cliente $cliente, ?array $revision = null): array
    {
        if ($this->empresarial($cliente, $revision)) {
            return $cliente->only(['actividad_economica', 'ingresos_mensuales', 'egresos_mensuales', 'origen_recursos']);
        }

        return $cliente->only(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno',
            'fecha_nacimiento', 'ocupacion', 'actividad_economica', 'ingresos_mensuales', 'egresos_mensuales', 'origen_recursos']);
    }

    public function identidad(Cliente $cliente, ?array $revision = null): array
    {
        return [
            'persona' => $this->datosCliente($cliente, $revision),
            'fiscales' => $cliente->datosFiscales()->first()?->only(['tipo_persona', 'regimen_fiscal_id', ...($this->empresarial($cliente, $revision) ? [] : ['curp']), 'rfc', 'razon_social']),
            'domicilios' => $cliente->direcciones()->orderBy('id')->get(['id', 'tipo', 'pais_id', 'codigo_postal_id',
                'linea_uno', 'linea_dos', 'linea_tres', 'division_admin_uno_id', 'division_admin_dos_id', 'division_admin_tres_id'])->toArray(),
        ];
    }
}
