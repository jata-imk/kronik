<?php

$env = strtolower(trim((string) env('APP_ENV', 'production')));
$qa = in_array($env, ['local', 'qa', 'e2e'], true);

return [
    // Flujos sintéticos QA (paquetes, firmas, desembolsos, fechas históricas, pagos y anticipos).
    // Se derivan exclusivamente de APP_ENV y permanecen bloqueados en production.
    'qa_habilitado' => $qa,

    // En local/qa/e2e queda activo por APP_ENV; en production permanece cerrado hasta validar políticas.
    'aprobaciones_habilitadas' => $qa
        ? true
        : ($env === 'production' && filter_var(env('ORIGINACION_APROBACIONES_HABILITADAS', false), FILTER_VALIDATE_BOOLEAN)),
];
