<?php

namespace App\Services\SICs;

use App\Models\Cliente;
use App\Models\ClienteConsentimientoSic;
use App\Models\SicQuery;

final class SicRequisito
{
    public function evaluar(int $revisionId, Cliente $cliente, array $reglas, ?array $aprobado = null): ?array
    {
        $pm = $cliente->esMoral();
        if ($pm) {
            if (($reglas['pm_via'] ?? null) !== 'sic') {
                return null;
            }
            $reglas['sic_apis'] = ['rcc_pm_v2'];
            $reglas['sic_sin_score'] = 'bloquear';
        }
        if (empty($reglas['sic_apis']) || ! isset($reglas['sic_sin_score'])) {
            return null; // Old policies must be explicitly versioned before accepting QA SIC.
        }
        $revision = \App\Models\SolicitudRevision::find($revisionId);
        if (! $revision || $revision->solicitud->cliente_id !== $cliente->id) {
            return null;
        }
        $queries = SicQuery::where('cliente_id', $cliente->id)->whereHas('solicitudRevision', fn ($r) => $r->where('solicitud_id', $revision->solicitud_id)->where('numero', '<=', $revision->numero))
            ->with('solicitudRevision')
            ->where('ambiente', 'qa')->where('estado_operacion', 'completada')
            ->whereHas('api', fn ($q) => $q->whereIn('clave', $reglas['sic_apis']))
            ->when($aprobado, fn ($q) => $q->whereKey($aprobado['consulta_id'] ?? 0))->latest('id')->get()->unique('sic_api_id');
        $service = app(SicOperacionService::class);
        foreach ($queries as $q) {
            try {
                $consent = ClienteConsentimientoSic::where('cliente_id', $cliente->id)->findOrFail($q->consentimiento_id);
                $resultado = $service->leer($q, 'resultado');
                $escenario = $q->escenario_clave ? $service->leer($q, 'escenario') : null;
                if ($escenario) {
                    app(SicEscenariosQa::class)->habilitado();
                    if (app()->isProduction()
                        || config('sic.qa_habilitado') !== true
                        || config('originacion.aprobaciones_habilitadas') !== true
                        || $q->procedencia !== $escenario['procedencia'] || $q->escenario_clave !== $escenario['clave']
                        || (int) $q->escenario_version !== $escenario['version']) {
                        continue;
                    }
                }
                if (! $resultado || ($q->escenario_clave && ! $escenario) || (($resultado['demostrativo'] ?? false) && ! $escenario)) {
                    continue;
                }
                $original = $q->solicitudRevision->snapshot['identidad_cliente'] ?? [];
                $actual = app(\App\Services\SolicitudExpedienteService::class)->identidad($cliente);
                if (! hash_equals($q->identidad_hash, $service::hash($original)) ||
                $service::hash($this->identidad($original)) !== $service::hash($this->identidad($actual))
                                    || ! hash_equals($q->consentimiento_hash, $service->consentimientoHash($consent))) {
                    continue;
                }
                $estado = $resultado['estado'] ?? null;
                if ($pm) {
                    if (! $consent->firmantes_pm || ! ($resultado['pm'] ?? false) || ! ($estado === 'historial' || (in_array($estado, ['sin_historial', 'no_encontrada'], true) && ($reglas['pm_sin_historial'] ?? null) === 'evaluacion_manual'))) {
                        continue;
                    }
                } elseif ($estado !== 'con_score' && ! ($estado === 'sin_score' && $reglas['sic_sin_score'] === 'evaluacion_manual')) {
                    continue;
                }
                $evidencia = ['consulta_id' => $q->id, 'resultado_hash' => SicOperacionService::hash($resultado),
                    'consentimiento_hash' => $q->consentimiento_hash, 'ambiente' => 'qa'];
                if ($escenario) {
                    $evidencia += ['uso' => 'qa', 'escenario' => $escenario['clave'], 'version' => $escenario['version'],
                        'procedencia' => $escenario['procedencia'], 'escenario_hash' => SicOperacionService::hash($escenario)];
                }
                if ($q->solicitud_revision_id !== $revisionId) {
                    $evidencia['revision_origen'] = $q->solicitud_revision_id;
                }
                if (! $aprobado || $aprobado === $evidencia) {
                    return $evidencia;
                }
            } catch (\Illuminate\Validation\ValidationException|\Illuminate\Database\Eloquent\ModelNotFoundException) {
                continue;
            }
        }

        return null;
    }

    private function identidad(array $datos): array
    {
        return [collect($datos['persona'] ?? [])->only(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno', 'fecha_nacimiento'])->toArray(), collect($datos['fiscales'] ?? [])->except('regimen_fiscal_id')->all(), $datos['domicilios'][0] ?? null];
    }
}
