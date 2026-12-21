<?php

use App\Services\SICs\RccPm;


test('RCC separa disponibilidad, ausencia y cobertura empresarial', function (string $caso, string $estado) {
    $resultado = RccPm::simular($caso)['resultado'];
    expect($resultado['estado'])->toBe($estado)->and($resultado['scores'])->toBe([]);
})->with([
    ['historial','historial'],['parcial','historial'],['ambiguo','historial'],['sin_historial','sin_historial'],
    ['no_encontrada','no_encontrada'],['incompleta','insuficiente'],['fallo','error']
]);

test('RCC separa monedas, ceros y saldos parciales y protege identificadores', function () {
    $body = RccPm::simular('historial')['respuesta'];
    $body['credito']['cuentasComerciales']=[];
    $body['credito']['cuentasFinancieras'] = [['moneda'=>'MXN','saldoTotal'=>0],['moneda'=>'USD','saldoTotal'=>100]];
    $r = RccPm::presentar(RccPm::interpretar(200,$body,[]));
    expect((float)$r['monedas']['MXN']['saldoTotal'])->toBe(0.0)
        ->and((float)$r['monedas']['USD']['saldoTotal'])->toBe(100.0)
        ->and($r['monedas']['USD']['vencido'])->toBeNull()
        ->and(json_encode($r))->not->toContain($body['persona']['RFC']);
    $ajeno=RccPm::interpretar(200,$body,['persona'=>['RFC'=>'OTRA']]);
    expect($ajeno['estado'])->toBe('insuficiente')->and($ajeno['secciones'])->toBeEmpty()->and($ajeno)->not->toHaveKey('consultasInstitucionales');
    $body['credito']['cuentasFinancieras']=[['moneda'=>'???','saldoTotal'=>100]];
    expect(RccPm::interpretar(200,$body,[])['estado'])->toBe('insuficiente');
    expect(RccPm::interpretar(204,null,[])['estado'])->toBe('insuficiente');
});
