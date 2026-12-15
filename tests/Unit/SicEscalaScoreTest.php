<?php

use App\Services\SICs\SicEscalaScore;

test('SicEscalaScore habilita medidor semicircular solo para modelos FICO con escala documentada 300-850 sin bandas inventadas', function (string $modelo, int $valor, float $porcentaje) {
    $escala = (new SicEscalaScore)->resolver($modelo, $valor);

    expect($escala['documentada'])->toBeTrue()
        ->and($escala['medidor'])->toBeTrue()
        ->and($escala['minimo'])->toBe(300)
        ->and($escala['maximo'])->toBe(850)
        ->and($escala['bandas'])->toBe([])
        ->and($escala['porcentaje'])->toBe($porcentaje);
})->with([
    ['FICO', 300, 0.0],
    ['FICO Score', 575, 50.0],
    ['FICO Score v2', 680, 69.09],
    ['FICO® Score 4', 850, 100.0],
    ['FICOSCORE', 720, 76.36],
]);

test('SicEscalaScore rechaza medidor cuando el modelo tiene escala desconocida o valor fuera de rango', function (string $modelo, mixed $valor, string $motivo) {
    $escala = (new SicEscalaScore)->resolver($modelo, $valor);

    expect($escala['medidor'])->toBeFalse()
        ->and($escala['motivo'])->toBe($motivo)
        ->and($escala['bandas'])->toBe([]);
})->with([
    ['Fintech', 404, 'escala_desconocida'],
    ['Fintech Score', 970, 'escala_desconocida'],
    ['Modelo sintético QA', 680, 'escala_desconocida'],
    ['Modelo no informado', 620, 'escala_desconocida'],
    ['Valor heredado sin modelo acreditado', 615, 'escala_desconocida'],
    ['FICO', 250, 'fuera_de_escala'],
    ['FICO Score', 890, 'fuera_de_escala'],
    ['FICO', 0, 'sin_score_positivo'],
    ['FICO', null, 'sin_score_positivo'],
]);

test('SicEscalaScore nunca habilita medidor cuando el estado del resultado es bloqueado o sin_score', function (string $estado, string $motivo) {
    $scores = (new SicEscalaScore)->enriquecer([
        ['modelo' => 'FICO', 'valor' => '680', 'razones' => $estado === 'bloqueado' ? ['E2'] : ['E1']],
    ], $estado);

    expect($scores)->toHaveCount(1)
        ->and($scores[0]['escala']['medidor'])->toBeFalse()
        ->and($scores[0]['escala']['motivo'])->toBe($motivo);
})->with([
    ['bloqueado', 'bloqueado'],
    ['sin_score', 'sin_score_positivo'],
]);

test('SicEscalaScore deshabilita el medidor para registros históricos con procedencia no verificada aunque digan FICO', function () {
    $scores = (new SicEscalaScore)->enriquecer([
        ['modelo' => 'FICO', 'valor' => '790', 'razones' => ['A1']],
    ], 'con_score', false);

    expect($scores)->toHaveCount(1)
        ->and($scores[0]['escala']['documentada'])->toBeFalse()
        ->and($scores[0]['escala']['medidor'])->toBeFalse()
        ->and($scores[0]['escala']['motivo'])->toBe('procedencia_no_verificada')
        ->and($scores[0]['escala']['minimo'])->toBeNull()
        ->and($scores[0]['escala']['maximo'])->toBeNull()
        ->and($scores[0]['escala']['porcentaje'])->toBeNull();
});
