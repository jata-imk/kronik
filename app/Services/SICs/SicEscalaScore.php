<?php

namespace App\Services\SICs;

/**
 * Resolves officially documented score scales without inventing ranges or risk bands.
 *
 * - FICO Score (Círculo de Crédito): documented range 300–850. Universal B2B risk bands
 *   are not published by the provider; approval follows the origination policy.
 * - Fintech Score (Círculo de Crédito): no public numeric scale or risk bands documented;
 *   handled as an unknown scale so the operator sees the reported value and model name.
 */
final class SicEscalaScore
{
    private const ESCALAS = [
        'fico' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
        'fico score' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
        'fico score v2' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
        'fico score 4' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
        'ficoscore' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
        'ficoscore v2' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
        'ficoscore 4' => ['clave' => 'fico_score', 'minimo' => 300, 'maximo' => 850],
    ];

    public function resolver(?string $modelo, string|int|float|null $valor): array
    {
        $claveModelo = $this->normalizarModelo($modelo);
        $definicion = $claveModelo !== '' ? (self::ESCALAS[$claveModelo] ?? null) : null;

        if ($valor === null || ! is_numeric($valor) || (float) $valor <= 0) {
            return [
                'documentada' => $definicion !== null,
                'medidor' => false,
                'motivo' => 'sin_score_positivo',
                'clave' => $definicion['clave'] ?? null,
                'minimo' => $definicion['minimo'] ?? null,
                'maximo' => $definicion['maximo'] ?? null,
                'bandas' => [],
                'porcentaje' => null,
                'etiqueta' => $definicion ? "Escala documentada: {$definicion['minimo']} a {$definicion['maximo']} puntos" : 'Escala no documentada',
                'nota' => 'No hay un score positivo utilizable para mostrar en el medidor.',
            ];
        }

        $numerico = (float) $valor;

        if ($definicion === null) {
            return [
                'documentada' => false,
                'medidor' => false,
                'motivo' => 'escala_desconocida',
                'clave' => null,
                'minimo' => null,
                'maximo' => null,
                'bandas' => [],
                'porcentaje' => null,
                'etiqueta' => 'Escala no documentada',
                'nota' => 'Este modelo no tiene una escala pública documentada en Kronik. Se muestra el valor informado y su modelo sin medidor ni bandas inventadas.',
            ];
        }

        if ($numerico < $definicion['minimo'] || $numerico > $definicion['maximo']) {
            return [
                'documentada' => false,
                'medidor' => false,
                'motivo' => 'fuera_de_escala',
                'clave' => $definicion['clave'],
                'minimo' => $definicion['minimo'],
                'maximo' => $definicion['maximo'],
                'bandas' => [],
                'porcentaje' => null,
                'etiqueta' => "Fuera de escala documentada ({$definicion['minimo']} a {$definicion['maximo']})",
                'nota' => "El valor informado queda fuera del rango documentado ({$definicion['minimo']} a {$definicion['maximo']}). Se muestra sin medidor semicircular.",
            ];
        }

        $rango = $definicion['maximo'] - $definicion['minimo'];
        $porcentaje = round((($numerico - $definicion['minimo']) / $rango) * 100, 2);

        return [
            'documentada' => true,
            'medidor' => true,
            'motivo' => null,
            'clave' => $definicion['clave'],
            'minimo' => $definicion['minimo'],
            'maximo' => $definicion['maximo'],
            'bandas' => [],
            'porcentaje' => $porcentaje,
            'etiqueta' => "Escala documentada: {$definicion['minimo']} a {$definicion['maximo']} puntos",
            'nota' => "Escala FICO Score documentada por Círculo de Crédito ({$definicion['minimo']} a {$definicion['maximo']} puntos). Sin bandas automáticas de riesgo; la aprobación sigue la política de originación.",
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $scores
     * @return array<int, array<string, mixed>>
     */
    public function enriquecer(array $scores, ?string $estadoResultado = null, bool $procedenciaVerificada = true): array
    {
        $bloqueado = $estadoResultado === 'bloqueado';
        $sinScore = $estadoResultado === 'sin_score';

        return array_values(array_map(function ($score) use ($bloqueado, $sinScore, $procedenciaVerificada): array {
            $modelo = is_string($score['modelo'] ?? null) ? $score['modelo'] : 'Modelo no informado';
            $valor = $score['valor'] ?? null;
            $razones = is_array($score['razones'] ?? null) ? array_values($score['razones']) : [];
            $escala = $this->resolver($modelo, $valor);

            if ($bloqueado) {
                $escala['medidor'] = false;
                $escala['motivo'] = 'bloqueado';
                $escala['porcentaje'] = null;
                $escala['nota'] = 'La respuesta contiene una razón bloqueante y requiere revisión; no se presenta como score acreditable.';
            } elseif ($sinScore) {
                $escala['medidor'] = false;
                $escala['motivo'] = 'sin_score_positivo';
                $escala['porcentaje'] = null;
            } elseif (! $procedenciaVerificada) {
                $escala['documentada'] = false;
                $escala['medidor'] = false;
                $escala['motivo'] = 'procedencia_no_verificada';
                $escala['minimo'] = null;
                $escala['maximo'] = null;
                $escala['porcentaje'] = null;
                $escala['etiqueta'] = 'Procedencia histórica no verificada';
                $escala['nota'] = 'Este registro histórico no tiene procedencia verificada. Se muestra el valor y el modelo conservados sin medidor ni acreditación.';
            }

            return [
                'modelo' => $modelo,
                'valor' => $valor !== null ? (string) $valor : null,
                'razones' => $razones,
                'escala' => $escala,
            ];
        }, array_filter($scores, 'is_array')));
    }

    private function normalizarModelo(?string $modelo): string
    {
        if (! is_string($modelo)) {
            return '';
        }

        $limpio = str_replace(['®', '™', '_', '-'], ['', '', ' ', ' '], $modelo);
        $limpio = preg_replace('/\s+/', ' ', trim($limpio)) ?? '';

        return mb_strtolower($limpio, 'UTF-8');
    }
}
