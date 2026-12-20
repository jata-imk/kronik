<?php

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! app()->environment('testing')) {
    fwrite(STDERR, "La comprobación PDF requiere APP_ENV=testing.\n");
    exit(1);
}

// No domain data or database writes; renderer failures retain their actual cause in CI.
try {
    $pdf = app(App\Contracts\DocumentoPdfRenderer::class)->render(
        '<p>Documento sintético aislado.</p>',
        '<p>Encabezado de prueba con fuente local.</p>',
        '<p>Pie de prueba.</p>',
    );
    if (! str_starts_with($pdf, '%PDF-')) {
        throw new RuntimeException('El renderer no produjo un PDF válido.');
    }

    // Verificar también el nuevo origen de cotización informativa multipágina (48 periodos) sin BD.
    $tabla = [[
        'numero' => 0, 'tipo' => 'disposicion', 'fecha' => '2026-01-01', 'dias' => 0,
        'saldo_inicial' => '0.00', 'capital' => '0.00', 'interes' => '0.00',
        'comisiones' => '0.00', 'pago_total' => '0.00', 'saldo_final' => '50000.00',
    ]];
    for ($i = 1; $i <= 48; $i++) {
        $tabla[] = [
            'numero' => $i, 'tipo' => 'pago', 'fecha' => sprintf('2026-%02d-01', (($i - 1) % 12) + 1), 'dias' => 30,
            'saldo_inicial' => number_format(max(0, 50000 - ($i - 1) * 1041.67), 2, '.', ''),
            'capital' => '1041.67', 'interes' => '500.00', 'comisiones' => '0.00',
            'pago_total' => '1541.67', 'saldo_final' => number_format(max(0, 50000 - $i * 1041.67), 2, '.', ''),
        ];
    }
    $snapshot = [
        'formato' => 1, 'folio' => 'MTZ-COT-000001', 'antecedente_folio' => null,
        'fecha_emision' => '2026-12-20', 'zona_horaria' => 'America/Mexico_City', 'entorno_prueba' => true,
        'empresa' => ['razon_social' => 'Financiera de prueba S.A.', 'nombre_comercial' => 'Kronik Demo', 'rfc' => 'GODE561231GR8', 'telefono' => '+52 55 0000 0000', 'email' => 'operacion@example.test', 'sitio_web' => 'https://kronik.example.test', 'moneda' => 'MXN'],
        'sucursal' => ['id' => 1, 'clave' => 'MTZ', 'nombre' => 'Matriz', 'telefono' => '+52 55 0000 0001'],
        'destinatario' => ['mostrar_nombre_pdf' => true, 'nombre_visible_pdf' => 'Persona Sintética Multipágina', 'atendio_visible_pdf' => null],
        'producto' => ['producto_nombre' => 'Crédito Simple', 'version_numero' => 1, 'moneda' => 'MXN', 'dias_gracia_mora' => 3, 'reglas' => []],
        'condiciones' => ['tasas' => ['tasa_ordinaria_anual' => ['base' => '36', 'efectiva' => '24'], 'tasa_moratoria_anual' => ['base' => '72', 'efectiva' => '48']], 'comisiones' => []],
        'fiscalidad_estado' => 'sin_determinar', 'cat_disponible' => false, 'cat_visible' => null,
        'cat_etiqueta' => 'CAT efectivo informativo del escenario', 'cat_leyenda' => 'CAT no disponible en esta muestra sintética.',
        'resultado' => [
            'convencion_interes' => 'dias_reales_360', 'plazo' => 48, 'periodicidad' => 'mensual', 'metodo' => 'cuota_nivelada',
            'monto' => '50000.00', 'total_intereses' => '24000.00', 'total_comisiones' => '0.00', 'total_pagar' => '74000.00',
            'escenario' => ['fecha_disposicion' => '2026-01-01', 'monto_solicitado' => '50000.00', 'saldo_financiado' => '50000.00', 'efectivo_entregado' => '50000.00', 'flujo_neto_inicial' => '50000.00'],
            'totales' => ['capital_financiado' => '50000.00', 'intereses' => '24000.00', 'comisiones' => '0.00', 'obligaciones' => '74000.00'],
            'tabla' => $tabla,
        ],
        'plantilla' => null,
    ];
    $cotPdf = app(App\Services\Documentos\DocumentoRenderService::class)->renderCotizacion($snapshot, hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)));
    $paginas = preg_match_all('/\/Type\s*\/Page\b/', $cotPdf);
    if (! str_starts_with($cotPdf, '%PDF-') || $paginas < 2) {
        throw new RuntimeException("El PDF de cotización multipágina no produjo varias páginas válidas (páginas: {$paginas}).");
    }
    echo 'PDF real aprobado: '.strlen($pdf).' bytes; cotización multipágina: '.strlen($cotPdf)." bytes ({$paginas} páginas).\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.substr($exception->getMessage(), 0, 12000)."\n");
    exit(1);
}
