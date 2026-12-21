<?php

$env = strtolower(trim((string) env('APP_ENV', 'production')));
$e2eFixtures = $env === 'e2e' && filter_var(env('E2E_SIC_FIXTURES', false), FILTER_VALIDATE_BOOLEAN);
$e2eSic = $e2eFixtures || ($env === 'e2e' && filter_var(env('E2E_SIC_RESUMEN', false), FILTER_VALIDATE_BOOLEAN));

return [
    // Consultas SIC QA, escenarios sintéticos y aprobación sintética se derivan exclusivamente de APP_ENV.
    'qa_habilitado' => in_array($env, ['local', 'qa'], true) || $e2eSic,
    'e2e_fixtures' => $e2eFixtures,
    // Sandbox obligatorio: SIC productivo permanece cerrado hasta validación formal del proveedor y cumplimiento.
    'sandbox' => true,
    'host' => env('CIRCULO_CREDITO_HOST', 'https://services.circulodecredito.com.mx'),
    'api_key' => env('CIRCULO_CREDITO_API_KEY'),
    'ca_bundle' => env('SIC_CA_BUNDLE'),
    'connect_timeout' => 10,
    'timeout' => 30,
    'servicios' => [
        'rcc_pm_v2' => ['nombre' => 'RCC PM v2', 'ruta' => '/sandbox/reporte-pm/v2/rcc-pm'],
        'fico_score_v2' => ['nombre' => 'FICO Score v2', 'ruta' => '/sandbox/v2/ficoscore'],
        'fintech' => ['nombre' => 'Fintech Score', 'ruta' => '/sandbox/v1/fintechscore/', 'folio_sandbox' => '20210304'],
        'rc_fico_score' => ['nombre' => 'Reporte de Crédito + FICO', 'ruta' => '/sandbox/v1/rcficoscore'],
    ],
];
