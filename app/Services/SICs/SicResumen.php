<?php

namespace App\Services\SICs;

use App\Support\Decimal as D;

/** Read-only summaries of reported facts. Never mixes currencies or invents missing balances. */
final class SicResumen
{
    public function construir(array $resultado, bool $procedenciaVerificada = true): array
    {
        $secciones = $resultado['secciones'] ?? [];
        $monedas = [];
        $tipos = [];
        $atraso = ['Con saldo vencido' => 0, 'Sin saldo vencido' => 0, 'Saldo vencido no informado' => 0];
        foreach ($secciones['creditos'] ?? [] as $i => $c) {
            if (! is_array($c)) {
                continue;
            }
            $tipo = is_string($c['tipoCredito'] ?? null) && trim($c['tipoCredito']) !== ''
                ? trim($c['tipoCredito'])
                : 'Sin tipo informado';
            $tipos[$tipo] = ($tipos[$tipo] ?? 0) + 1;
            $vencido = $this->decimal($c['saldoVencido'] ?? null);
            $atraso[$vencido === null ? 'Saldo vencido no informado' : (D::compare($vencido, '0') > 0 ? 'Con saldo vencido' : 'Sin saldo vencido')]++;
            $moneda = is_string($c['claveUnidadMonetaria'] ?? null) && trim($c['claveUnidadMonetaria']) !== ''
                ? trim($c['claveUnidadMonetaria'])
                : 'Sin moneda informada';
            $actual = $this->decimal($c['saldoActual'] ?? null);
            $monedas[$moneda] ??= ['moneda' => $moneda, 'saldo_actual' => null, 'saldo_vencido' => null,
                'cuentas_con_saldo' => 0, 'cuentas_con_vencido' => 0, 'cuentas' => []];
            foreach (['saldo_actual' => $actual, 'saldo_vencido' => $vencido] as $key => $valor) {
                if ($valor !== null) {
                    $monedas[$moneda][$key] = D::add($monedas[$moneda][$key] ?? '0.00', $valor, 2);
                }
            }
            if ($actual !== null) {
                $monedas[$moneda]['cuentas_con_saldo']++;
            }
            if ($vencido !== null) {
                $monedas[$moneda]['cuentas_con_vencido']++;
            }
            $otorgante = is_string($c['nombreOtorgante'] ?? null) && trim($c['nombreOtorgante']) !== ''
                ? trim($c['nombreOtorgante'])
                : 'Otorgante no informado';
            $monedas[$moneda]['cuentas'][] = ['etiqueta' => 'Cuenta '.($i + 1).' · '.$otorgante, 'actual' => $actual, 'vencido' => $vencido];
        }
        $meses = [];
        $sinFecha = 0;
        foreach ($secciones['consultas'] ?? [] as $c) {
            $fecha = is_array($c) ? ($c['fechaConsulta'] ?? null) : null;
            if (is_string($fecha) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fecha, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                $mes = substr($fecha, 0, 7);
                $meses[$mes] = ($meses[$mes] ?? 0) + 1;
            } else {
                $sinFecha++;
            }
        }
        ksort($meses);
        $filas = fn (array $valores) => array_map(fn ($key, $value) => ['etiqueta' => (string) $key, 'cantidad' => $value], array_keys($valores), $valores);
        $monedasSalida = array_map(function (array $grupo): array {
            $grupo['saldo_actual_cero'] = $grupo['saldo_actual'] !== null && D::compare($grupo['saldo_actual'], '0') === 0;
            $grupo['saldo_vencido_cero'] = $grupo['saldo_vencido'] !== null && D::compare($grupo['saldo_vencido'], '0') === 0;

            return $grupo;
        }, array_values($monedas));

        $seccionesEstado = [];
        foreach (['creditos', 'domicilios', 'consultas', 'empleos', 'mensajes', 'persona', 'declaraciones'] as $clave) {
            $presente = array_key_exists($clave, $secciones) && is_array($secciones[$clave]);
            $cantidad = $presente ? count($secciones[$clave]) : null;
            $seccionesEstado[$clave] = [
                'presente' => $presente,
                'cantidad' => $cantidad,
                'estado' => ! $presente ? 'ausente' : ($cantidad === 0 ? 'cero_registros' : 'con_registros'),
            ];
        }

        return [
            'conteos' => array_map('count', $secciones),
            'secciones_estado' => $seccionesEstado,
            'scores' => app(SicEscalaScore::class)->enriquecer($resultado['scores'] ?? [], $resultado['estado'] ?? null, $procedenciaVerificada),
            'monedas' => $monedasSalida,
            'tipos' => $filas($tipos),
            'atraso' => $tipos ? $filas($atraso) : [],
            'consultas_meses' => $filas($meses),
            'consultas_sin_fecha' => $sinFecha,
        ];
    }

    private function decimal(mixed $valor): ?string
    {
        if (! is_int($valor) && ! is_float($valor) && ! is_string($valor)) {
            return null;
        }
        $text = (string) $valor;

        return preg_match('/^-?\d{1,14}(\.\d{1,8})?$/D', $text) ? D::round($text) : null;
    }
}
