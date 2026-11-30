<?php

use App\Services\SICs\SicResumen;

test('SIC summary separates currencies keeps absent balances unknown and counts only valid dated consultations', function () {
    $r = (new SicResumen)->construir(['secciones' => ['creditos' => [
        ['claveUnidadMonetaria' => 'MX', 'saldoActual' => '100.10', 'saldoVencido' => '10.00', 'tipoCredito' => 'PP'],
        ['claveUnidadMonetaria' => 'US', 'saldoActual' => '50.00', 'saldoVencido' => 0, 'tipoCredito' => 'TC'],
        ['claveUnidadMonetaria' => 'MX', 'saldoActual' => '20.20', 'tipoCredito' => 'PP'],
        ['claveUnidadMonetaria' => 'UD', 'saldoActual' => null, 'saldoVencido' => null],
    ], 'consultas' => [['fechaConsulta' => '2026-02-28'], ['fechaConsulta' => '2026-02-10'], ['fechaConsulta' => '2026-02-30'], []]]]);
    expect($r['monedas'][0]['saldo_actual'])->toBe('120.30')->and($r['monedas'][1]['saldo_actual'])->toBe('50.00')
        ->and($r['monedas'][2]['saldo_actual'])->toBeNull()->and($r['monedas'][0]['cuentas_con_vencido'])->toBe(1)
        ->and($r['monedas'][1]['saldo_vencido'])->toBe('0.00')->and($r['monedas'][1]['saldo_vencido_cero'])->toBeTrue()
        ->and($r['monedas'][2]['saldo_vencido'])->toBeNull()->and($r['monedas'][2]['saldo_vencido_cero'])->toBeFalse()
        ->and($r['atraso'][2]['cantidad'])->toBe(2)->and($r['consultas_meses'])->toBe([['etiqueta' => '2026-02', 'cantidad' => 2]])
        ->and($r['consultas_sin_fecha'])->toBe(2);
});

test('SIC summary distinguishes absent sections, zero records, zero balances, and documented score scales', function () {
    $r = (new SicResumen)->construir([
        'estado' => 'con_score',
        'scores' => [
            ['modelo' => 'FICO Score', 'valor' => '685', 'razones' => ['A1']],
            ['modelo' => 'Fintech Score', 'valor' => '730', 'razones' => ['F2']],
        ],
        'secciones' => [
            'creditos' => [
                ['claveUnidadMonetaria' => 'MX', 'saldoActual' => 0, 'saldoVencido' => 0, 'tipoCredito' => 'PP'],
            ],
            'domicilios' => [],
        ],
    ]);

    expect($r['secciones_estado']['creditos'])->toBe(['presente' => true, 'cantidad' => 1, 'estado' => 'con_registros'])
        ->and($r['secciones_estado']['domicilios'])->toBe(['presente' => true, 'cantidad' => 0, 'estado' => 'cero_registros'])
        ->and($r['secciones_estado']['consultas'])->toBe(['presente' => false, 'cantidad' => null, 'estado' => 'ausente'])
        ->and($r['monedas'][0]['saldo_actual'])->toBe('0.00')
        ->and($r['monedas'][0]['saldo_actual_cero'])->toBeTrue()
        ->and($r['monedas'][0]['saldo_vencido_cero'])->toBeTrue()
        ->and($r['scores'][0]['escala']['medidor'])->toBeTrue()
        ->and($r['scores'][1]['escala']['medidor'])->toBeFalse()
        ->and($r['scores'][1]['escala']['motivo'])->toBe('escala_desconocida');
});

test('SIC summary normalizes blank currency, credit type, and lender strings and disables gauge when provenance is unverified', function () {
    $r = (new SicResumen)->construir([
        'estado' => 'con_score',
        'scores' => [
            ['modelo' => 'FICO', 'valor' => '790', 'razones' => []],
        ],
        'secciones' => [
            'creditos' => [
                ['claveUnidadMonetaria' => '', 'tipoCredito' => '   ', 'nombreOtorgante' => '  ', 'saldoActual' => '10.00'],
                ['claveUnidadMonetaria' => null, 'tipoCredito' => null, 'saldoActual' => '5.00'],
            ],
        ],
    ], false);

    expect($r['monedas'])->toHaveCount(1)
        ->and($r['monedas'][0]['moneda'])->toBe('Sin moneda informada')
        ->and($r['monedas'][0]['saldo_actual'])->toBe('15.00')
        ->and($r['monedas'][0]['cuentas'][0]['etiqueta'])->toBe('Cuenta 1 · Otorgante no informado')
        ->and($r['tipos'])->toBe([['etiqueta' => 'Sin tipo informado', 'cantidad' => 2]])
        ->and($r['scores'][0]['escala']['medidor'])->toBeFalse()
        ->and($r['scores'][0]['escala']['motivo'])->toBe('procedencia_no_verificada');
});
