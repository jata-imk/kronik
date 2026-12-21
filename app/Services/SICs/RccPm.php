<?php

namespace App\Services\SICs;

final class RccPm
{
    public const CASOS = ['historial' => 'Reporte completo', 'sin_historial' => 'Sin cuentas', 'no_encontrada' => 'Empresa no encontrada', 'parcial' => 'Fuente indisponible', 'ambiguo' => 'Expediente ambiguo', 'incompleta' => 'Respuesta incompleta', 'fallo' => 'Fallo técnico', 'incierta' => 'Transporte incierto'];

    public const MONTOS = ['saldoTotal', 'vigente', '29dias', '59dias', '89dias', '119dias', '179dias', '180MasDias'];

    public static function interpretar(int $http, mixed $body, array $peticion): array
    {
        $r = ['estado' => 'error', 'scores' => [], 'razones' => [], 'folio' => null, 'secciones' => [], 'pm' => true];
        if ($http === 404 && data_get($body, 'errores.0.codigo') === '404.1') {
            $r['estado'] = 'no_encontrada';

            return $r;
        }
        if ($http !== 200) {
            if ($http === 204) {
                $r['estado'] = 'insuficiente';
            }

            return $r;
        }
        $r['estado'] = 'insuficiente';
        if (! is_array($body)) {
            return $r;
        }
        $a = (string) ($body['claveRetorno'] ?? '');
        $b = (string) ($body['claveRetornoSIC'] ?? '');
        $r['fuentes'] = [$a, $b];
        $r['folio'] = $body['folioConsulta'] ?? null;
        $r['fecha'] = $body['fechaConsulta'] ?? null;
        $esperado = $peticion['persona']['RFC'] ?? null;
        $recibido = $body['persona']['RFC'] ?? null;
        if ($esperado !== null && (!is_string($recibido) || strtoupper($recibido)!==strtoupper($esperado))) {
            if ($recibido===null && $a==='0' && in_array($b,['0','4'],true)) $r['estado']='no_encontrada';
            return $r;
        }
        $r['secciones'] = array_filter([
            'empresa' => isset($body['persona']) ? [$body['persona']] : null,
            ...array_intersect_key($body, array_flip(['accionistas', 'avales', 'clavePrevenciones', 'calificacionCartera', 'declarativas'])),
            'clavesBanxico' => isset($body['clavesBanxico']) ? [$body['clavesBanxico']] : null,
            'consultas' => data_get($body, 'consultasInstitucionales.consultas'),
            'financieras' => data_get($body, 'credito.cuentasFinancieras'),
            'comerciales' => data_get($body, 'credito.cuentasComerciales'),
        ], fn ($v) => is_array($v) && array_is_list($v));
        $r['consultasInstitucionales'] = collect($body['consultasInstitucionales'] ?? [])->only(['financieras', 'comerciales'])->all();
        if ($a === '0' && in_array($b, ['0', '4'], true)) {
            $r['estado'] = 'no_encontrada';

            return $r;
        }
        if (! in_array('1', [$a, $b], true) || empty($body['persona']['RFC'])) {
            return $r;
        }
        $f = $r['secciones']['financieras'] ?? null;
        $c = $r['secciones']['comerciales'] ?? null;
        if ($f === [] && $c === [] && in_array($a, ['0', '1'], true) && in_array($b, ['0', '1', '4'], true)) {
            $r['estado'] = 'sin_historial';
        }
        foreach (array_merge($f ?? [], $c ?? []) as $cuenta) {
            if (! is_array($cuenta)) {
                continue;
            }
            if ((self::monedaValida($cuenta['moneda'] ?? null) && array_filter(array_intersect_key($cuenta, array_flip(self::MONTOS)), 'is_numeric')) ||
                is_numeric($cuenta['atrasoMayor'] ?? null) || is_numeric($cuenta['pagoEfectivo'] ?? null) || filled($cuenta['fechaCierre'] ?? null)) {
                $r['estado'] = 'historial';
            }
        }

        return $r;
    }

    private static function monedaValida(mixed $moneda):bool{
        return is_string($moneda) && preg_match('/^[A-Z]{2,3}$/D',$moneda)===1;
    }

    public static function presentar(array $resultado): array
    {
        $grupos = [];
        $avisos = [];
        foreach (['financieras', 'comerciales'] as $tipo) {
            $cuentas = $resultado['secciones'][$tipo] ?? null;
            if ($cuentas === null) {
                $avisos[] = "Cuentas $tipo sin información.";

                continue;
            }
            foreach ($cuentas as $i => $cuenta) {
                if (! is_array($cuenta)) {
                    continue;
                }
                $etiqueta = ucfirst($tipo).' #'.($i + 1);
                foreach (['fechaCierre' => 'Cierre', 'registroImpugnado' => 'Impugnación', 'quita' => 'Quita', 'quebrantoCastigo' => 'Quebranto', 'atrasoMayor' => 'Días de atraso'] as $k => $titulo) {
                    if (! empty($cuenta[$k]) && ($k !== 'registroImpugnado' || $cuenta[$k] === 'RI')) {
                        $avisos[] = "$etiqueta · $titulo · ".$cuenta[$k];
                    }
                }
                $moneda = $cuenta['moneda'] ?? '';
                if (!self::monedaValida($moneda)) {
                    $avisos[] = "$etiqueta · Moneda no informada";

                    continue;
                }
                $grupos[$moneda][] = [$tipo, $cuenta];
            }
        }
        $monedas = [];
        foreach ($grupos as $moneda => $filas) {
            $g = ['cuentas' => count($filas)];
            foreach ([...self::MONTOS, 'financieras', 'comerciales'] as $campo) {
                $total = null;
                foreach ($filas as [$tipo,$cuenta]) {
                    $categoria = in_array($campo, ['financieras', 'comerciales'], true);
                    if ($categoria && $tipo !== $campo) {
                        continue;
                    }
                    if (! $categoria && $campo !== 'saldoTotal' && ! empty($cuenta['fechaCierre'])) {
                        continue;
                    }
                    $valor = $cuenta[$categoria ? 'saldoTotal' : $campo] ?? null;
                    if (! is_scalar($valor) || ! preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $valor)) {
                        $total = null;
                        break;
                    }
                    $total = \App\Support\Decimal::add($total ?? '0', (string) $valor);
                }
                $g[$campo] = $total;
            }
            $vencido = '0';
            foreach (array_slice(self::MONTOS, 2) as $campo) {
                if ($g[$campo] === null) {
                    $vencido = null;
                    break;
                }
                $vencido = \App\Support\Decimal::add($vencido, $g[$campo]);
            }
            $monedas[$moneda] = $g + ['vencido' => $vencido];
        }
        array_walk_recursive($resultado['secciones'], static function (&$valor, $clave) {
            if (in_array(strtolower((string) $clave), ['rfc', 'curp', 'contrato', 'numerocontrato'], true)) {
                $valor = '••••'.substr((string) $valor, -4);
            }
        });

        return $resultado + compact('monedas', 'avisos');
    }

    public static function simular(string $caso): array
    {
        $http = $caso === 'fallo' ? 503 : 200;
        $body = ['folioConsulta' => 'QA', 'fechaConsulta' => now()->toDateString(), 'persona' => ['nombre' => 'EMPRESA QA', 'RFC' => 'ETS980201AN1'], 'claveRetorno' => '1', 'claveRetornoSIC' => match ($caso) {
            'parcial' => '2','ambiguo' => '3',default => '1'
        },
            'credito' => ['cuentasFinancieras' => [['nombreOtorgante' => 'Banco QA', 'moneda' => 'MXN', 'saldoTotal' => 500000, 'vigente' => 480000, '29dias' => 20000, 'atrasoMayor' => 12], ['fechaCierre' => '2025-02-01', 'quita' => 100]], 'cuentasComerciales' => []],
            'accionistas' => [['nombre' => 'Ana QA', 'porcentaje' => 60]], 'avales' => [['nombre' => 'Juan QA', 'cantidad' => 10000]]];
        if ($caso === 'historial') {
    $cero=array_fill_keys(array_slice(self::MONTOS,2),0);
    $body['credito']['cuentasFinancieras'][0]+=$cero+['historia'=>'111111------'];
    $body['credito']['cuentasFinancieras'][1]+=['nombreOtorgante'=>'Financiera QA','moneda'=>'MXN','saldoTotal'=>0];
    $body['credito']['cuentasComerciales'][]=['nombreOtorgante'=>'Proveedor QA','moneda'=>'MXN','saldoTotal'=>100000,'vigente'=>95000,'59dias'=>5000]+$cero;
    $body['consultasInstitucionales']=['consultas'=>[['nombreOtorgante'=>'Banco QA','fechaConsulta'=>'2026-01-02']],'financieras'=>['ultimos3meses'=>1,'ultimos12meses'=>2]];
}
if ($caso === 'sin_historial') {
            $body['credito']['cuentasFinancieras'] = [];
        }
        if ($caso === 'no_encontrada') {
            $body = ['claveRetorno' => '0', 'claveRetornoSIC' => '0'];
        }
        if (in_array($caso, ['incompleta', 'fallo'])) {
            $body = [];
        }

        return ['http_status' => $http, 'respuesta' => $body, 'resultado' => self::interpretar($http,$body,[])];
    }
}
