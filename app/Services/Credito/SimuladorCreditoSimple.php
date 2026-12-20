<?php

namespace App\Services\Credito;

use App\Enums\ConvencionInteres;
use App\Enums\MetodoAmortizacion;
use App\Enums\PeriodicidadCredito;
use App\Enums\PoliticaInteresBullet;
use App\Enums\VersionMotorCredito;
use App\Models\ProductoVersion;
use App\Services\Credito\Convenciones\DiasReales360;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class SimuladorCreditoSimple
{
    public function __construct(
        private readonly CatInformativoService $catService,
        private readonly CalendarioCreditoSimple $calendario,
        private readonly TablaAmortizacionCreditoSimple $amortizacion,
        private readonly ResolverComisionesCreditoSimple $resolverComisiones,
        private readonly ImpuestoConceptoService $impuestos,
        private readonly CalendarioCrediticioService $calendarioCrediticio,
    ) {}

    /** @return array<string, mixed> */
    public function simular(ProductoVersion $version, string $monto, PeriodicidadCredito $periodicidad, int $plazo, MetodoAmortizacion $metodo, CarbonImmutable $fecha, array $comisionesOpcionales = [], bool $incluirFormula = false, bool $incluirImpuestos = false, ?array $calendarioCongelado = null, bool $reproducir = false, bool $calcularCat = true, ?array $personalizadas = null, bool $permitirCatIndisponible = false, ?array $calendarioOferta = null): array
    {
        $version->loadMissing(['periodicidades', 'reglas', 'comisiones.concepto']);
        $base = $version;
        $condiciones = null;
        if ($personalizadas !== null) {
            $condiciones = CondicionesSimulacion::resolver($base, $personalizadas, $comisionesOpcionales);
            $version = $condiciones->aplicar($base);
        }
        $resolucion = $this->resolverComisiones->resolver($version, $comisionesOpcionales);
        $comisiones = $resolucion['aplicadas'];
        if ($incluirImpuestos) {
            if (! in_array($version->fiscalidad['uso'] ?? null, ['prueba', 'institucional'], true)) {
                throw ValidationException::withMessages(['fiscalidad' => 'Define el uso de la configuración fiscal en la versión del producto antes de calcular impuestos.']);
            }
            $this->impuestos->calcular($version->fiscalidad['ordinario'] ?? null, '0', 'Interés ordinario');
            // Validate all applicable fees before calculating financing or presenting totals.
            $this->detalle($comisiones, $monto, true);
        }
        $iniciales = $comisiones->filter->esInicial();
        $financiadas = $this->totalPorModalidad($iniciales, $monto, 'financiada', $incluirImpuestos);
        $saldoFinanciado = Decimal::round(Decimal::add($monto, $financiadas));

        $this->validar($version, $saldoFinanciado, $periodicidad, $plazo, $metodo);

        $fechas = $this->calendario->fechas($fecha, $periodicidad, $plazo);
        $motor = $this->versionMotor($version);
        $ajuste = CapacidadesProducto::condiciones($version)['reglas']['ajuste_dia_inhabil'] ?? CalendarioCrediticioService::CONSERVAR;
        $evidencia = null;
        if ($ajuste !== CalendarioCrediticioService::CONSERVAR) {
            if ($ajuste !== CalendarioCrediticioService::AJUSTAR || $motor !== VersionMotorCredito::Act360Racional) {
                throw ValidationException::withMessages(['calendario' => 'La política de calendario no es compatible con esta versión de cálculo.']);
            }
            $evidencia = $calendarioCongelado;
            if (! $reproducir) {
                $publicada = $calendarioOferta ? \App\Models\CalendarioCrediticioVersion::whereNotNull('publicada_en')->where('huella', $calendarioOferta['huella'])->find($calendarioOferta['version_id']) : $this->calendarioCrediticio->vigente();
                if (! $publicada) {
                    throw ValidationException::withMessages(['calendario' => 'Publica un calendario con cobertura revisada antes de aplicar el ajuste.']);
                }
                $evidencia = $this->calendarioCrediticio->ajustar($publicada, $fechas);
            }
            if (empty($evidencia['version_id']) || empty($evidencia['huella'])
                || array_column($evidencia['fechas'] ?? [], 'fecha_original') !== array_map(fn ($dia) => $dia->toDateString(), $fechas)
                || count(array_column($evidencia['fechas'], 'fecha')) !== count($fechas)) {
                throw ValidationException::withMessages(['calendario' => 'Falta la evidencia del calendario ajustado de esta solicitud.']);
            }
            $fechas = array_map(fn ($dia) => CarbonImmutable::parse($dia['fecha'], $fecha->getTimezone()), $evidencia['fechas']);
        }
        $convencion = $this->convencion($version);
        $politica = $this->politicaBullet($version, $metodo);
        $resultado = $this->amortizacion->calcular($saldoFinanciado, (string) $version->tasa_ordinaria_anual, $fecha, $fechas, $metodo, $motor, $convencion, $politica);
        $tabla = $resultado['tabla'];
        $cadaPago = $comisiones->where('momento_cobro', 'cada_pago');
        $acumulados = ['capital' => '0.00', 'interes' => '0.00', 'comisiones' => '0.00', 'pagado' => '0.00'];
        $impuestosAcumulados = '0.00';

        $pagoSeparado = $this->totalPorModalidad($iniciales, $monto, 'pago_separado', $incluirImpuestos);
        $retenidas = $this->totalPorModalidad($iniciales, $monto, 'descuento_desembolso', $incluirImpuestos);
        $detalleInicial = $this->detalle($iniciales, $monto, $incluirImpuestos);
        $comisionesIniciales = $incluirImpuestos ? $this->sumar($detalleInicial, 'importe') : Decimal::round(Decimal::add(Decimal::add($pagoSeparado, $retenidas), $financiadas));
        $flujoNetoInicial = Decimal::round(Decimal::sub(Decimal::sub($monto, $pagoSeparado), $retenidas));
        $efectivoEntregado = Decimal::round(Decimal::sub($monto, $retenidas));
        $pagoInicial = $pagoSeparado;
        $acumulados['comisiones'] = $comisionesIniciales;
        $acumulados['pagado'] = $pagoSeparado;

        $filaCero = [
            'numero' => 0,
            'tipo' => 'disposicion',
            'fecha' => $fecha->toDateString(),
            'dias' => 0,
            'saldo_inicial' => '0.00',
            'disposicion' => $saldoFinanciado,
            'capital' => '0.00',
            'interes' => '0.00',
            'comisiones' => $comisionesIniciales,
            'comisiones_detalle' => $detalleInicial,
            'pago_total' => $pagoInicial,
            'saldo_final' => $saldoFinanciado,
            'saldo' => $saldoFinanciado,
            'efectivo_entregado' => $efectivoEntregado,
            'flujo_neto_cliente' => $flujoNetoInicial,
            ...$this->camposAcumulados($acumulados),
        ];
        if ($incluirImpuestos) {
            $impuestosAcumulados = $this->sumar($detalleInicial, 'impuesto');
            $filaCero += ['impuestos' => $impuestosAcumulados, 'impuestos_acumulados' => $impuestosAcumulados,
                'impuestos_detalle' => array_column($detalleInicial, 'fiscalidad')];
        }

        foreach ($tabla as $indice => &$fila) {
            if ($evidencia !== null) {
                $fila['fecha_original'] = $evidencia['fechas'][$indice]['fecha_original'];
            }
            $detalle = $this->detalle($cadaPago, $monto, $incluirImpuestos);
            $totalComisiones = array_reduce($detalle, fn (string $total, array $item) => Decimal::add($total, $item['importe']), '0');
            $totalCat = array_reduce($detalle, fn (string $total, array $item) => $item['incluye_cat'] ? Decimal::add($total, $item['importe']) : $total, '0');
            $fila['comisiones'] = Decimal::round($totalComisiones);
            $fila['comisiones_detalle'] = $detalle;
            $fila['pago_total'] = Decimal::round(Decimal::add($fila['pago_total'], $totalComisiones));
            $fila['pago_cat'] = Decimal::round(Decimal::add($fila['pago_cat'], $totalCat));
            if ($incluirImpuestos) {
                $interesFiscal = $this->impuestos->calcular($version->fiscalidad['ordinario'], $fila['interes'], 'Interés ordinario');
                $fila['impuestos_detalle'] = [$interesFiscal, ...array_column($detalle, 'fiscalidad')];
                $fila['impuestos'] = Decimal::round(Decimal::add($interesFiscal['impuesto'], $this->sumar($detalle, 'impuesto')));
                $fila['pago_total'] = Decimal::round(Decimal::add($fila['pago_total'], $fila['impuestos']));
                $impuestosAcumulados = Decimal::round(Decimal::add($impuestosAcumulados, $fila['impuestos']));
                $fila['impuestos_acumulados'] = $impuestosAcumulados;
            }

            foreach (['capital', 'interes', 'comisiones'] as $campo) {
                $acumulados[$campo] = Decimal::round(Decimal::add($acumulados[$campo], $fila[$campo]));
            }
            $acumulados['pagado'] = Decimal::round(Decimal::add($acumulados['pagado'], $fila['pago_total']));
            $fila += $this->camposAcumulados($acumulados);
        }
        unset($fila);

        [$montoRecibidoCat, $pagosCat] = $this->flujosCatBase($version, $monto, $metodo, $fecha, $resolucion['obligatorias'], $fechas);
        $usaDiasRealesCat = $motor === VersionMotorCredito::Act360Racional && (! $reproducir || $evidencia !== null);
        if ($condiciones && Decimal::compare($flujoNetoInicial, '0') <= 0) {
            throw ValidationException::withMessages(['comisiones' => 'Los cargos iniciales deben dejar un flujo neto positivo.']);
        }
        $catIndisponibleMotivo = null;
        $cat = $calcularCat && $version->cat_aplica
            ? $this->catInformativo($montoRecibidoCat, $pagosCat, $periodicidad,
                $usaDiasRealesCat ? (new DiasReales360)->dias($fecha, end($fechas)) : null,
                $permitirCatIndisponible, $catIndisponibleMotivo)
            : null;

        $totalIntereses = $this->sumar($tabla, 'interes');
        $totalPagosPeriodicos = $this->sumar($tabla, 'pago_total');
        $totalPagar = Decimal::round(Decimal::add($totalPagosPeriodicos, $pagoInicial));
        $totalComisiones = Decimal::round(Decimal::add($comisionesIniciales, $this->sumar($tabla, 'comisiones')));

        $respuesta = [
            'motor_calculo_version' => $motor->value,
            'convencion_interes' => $convencion->value,
            'monto' => Decimal::round($monto),
            'monto_recibido_cat' => $montoRecibidoCat,
            'comisiones_iniciales' => $comisionesIniciales,
            'periodicidad' => $periodicidad->value,
            'plazo' => $plazo,
            'metodo' => $metodo->value,
            'cat' => $cat,
            'cat_contexto' => 'base_obligatorio',
            'cat_leyenda' => $cat === null ? ($catIndisponibleMotivo ?? $version->cat_no_aplica_motivo) : 'CAT base informativo del producto. Incluye únicamente cargos obligatorios del curso normal, sin IVA.',
            'total_intereses' => $totalIntereses,
            'total_comisiones' => $totalComisiones,
            'total_pagar' => $totalPagar,
            'escenario' => [
                'fecha_disposicion' => $fecha->toDateString(),
                'monto_solicitado' => Decimal::round($monto),
                'saldo_financiado' => $saldoFinanciado,
                'efectivo_entregado' => $efectivoEntregado,
                'flujo_neto_inicial' => $flujoNetoInicial,
            ],
            'totales' => [
                'capital_financiado' => $saldoFinanciado,
                'intereses' => $totalIntereses,
                'comisiones' => $totalComisiones,
                'pagos_periodicos' => $totalPagosPeriodicos,
                'pago_separado_inicial' => $pagoSeparado,
                'retenido_desembolso' => $retenidas,
                'financiado_comisiones' => $financiadas,
                'obligaciones' => $totalPagar,
            ],
            'comisiones_opcionales_seleccionadas' => $resolucion['opcionalesSeleccionadas']->map(fn ($item) => [
                'id' => $item->id,
                'concepto' => $item->concepto?->nombre,
                'momento' => $item->esInicial() ? 'inicio' : $item->momento_cobro,
                'importe' => Decimal::round($item->calcular($monto)),
            ])->values()->all(),
            'comisiones_excluidas' => $resolucion['excluidas'],
            'tabla' => [$filaCero, ...array_map(fn (array $fila) => collect($fila)->except('pago_cat')->all(), $tabla)],
        ];

        if ($evidencia !== null) {
            $evidencia['fechas'] = array_map(
                fn (array $dia) => ['fecha_original' => $dia['fecha_original'], 'fecha' => $dia['fecha']],
                $evidencia['fechas'],
            );
            $respuesta['calendario_crediticio'] = ['politica' => $ajuste, ...$evidencia];
        }

        $respuesta['fiscalidad'] = [
            'estado' => $incluirImpuestos ? 'proyeccion' : 'no_calculada',
            'uso' => $version->fiscalidad['uso'] ?? null,
            'leyenda' => $incluirImpuestos
                ? 'Proyección según configuración del producto, no determinación fiscal ni autorización de operación. Sin mora ni eventos extraordinarios. La cuota base no incluye impuestos; el pago total puede variar.'
                : 'Escenario anterior a impuestos. No significa exención ni tasa cero; no representa el total con impuestos.',
        ];
        if ($politica !== null) {
            $respuesta['politica_interes_bullet'] = $politica->value;
        }
        if ($incluirImpuestos) {
            $respuesta['total_impuestos'] = $impuestosAcumulados;
            $respuesta['totales']['impuestos'] = $impuestosAcumulados;
            $respuesta['totales']['impuestos_financiados'] = $this->impuestosPorModalidad($detalleInicial, 'financiada');
            $respuesta['totales']['impuestos_retenidos'] = $this->impuestosPorModalidad($detalleInicial, 'descuento_desembolso');
            $respuesta['totales']['impuestos_pago_separado'] = $this->impuestosPorModalidad($detalleInicial, 'pago_separado');
            $respuesta['totales']['financiado_comisiones'] = Decimal::round(Decimal::sub($financiadas, $respuesta['totales']['impuestos_financiados']));
        }

        if ($incluirFormula) {
            $respuesta['formula_debug'] = $this->formula($version, $saldoFinanciado, $resultado, $tabla, $evidencia !== null);
        }

        if ($condiciones !== null) {
            $respuesta['condiciones'] = $condiciones->comparacion;
            $respuesta['cat_efectivo'] = $cat;
            if ($cat === null && $catIndisponibleMotivo !== null) {
                $respuesta['cat_efectivo_indisponible_motivo'] = $catIndisponibleMotivo;
            }
            $obligatorias = $this->resolverComisiones->resolver($base, $comisionesOpcionales)['obligatorias'];
            [$recibido, $pagos] = $this->flujosCatBase($base, $monto, $metodo, $fecha, $obligatorias, $fechas);
            $respuesta['monto_recibido_cat'] = $recibido;
            $catBaseIndisponible = null;
            $respuesta['cat'] = $calcularCat && $base->cat_aplica
                ? $this->catInformativo($recibido, $pagos, $periodicidad, $usaDiasRealesCat ? (new DiasReales360)->dias($fecha, end($fechas)) : null, $permitirCatIndisponible, $catBaseIndisponible)
                : null;
            $respuesta['cat_leyenda'] = $respuesta['cat'] === null
                ? ($catBaseIndisponible ?? $base->cat_no_aplica_motivo)
                : 'CAT base informativo del producto. Incluye únicamente cargos obligatorios del curso normal, sin IVA.';
        }

        return $respuesta;
    }

    private function catInformativo(string $recibido, array $pagos, PeriodicidadCredito $periodicidad, ?int $dias, bool $permitirIndisponible = false, ?string &$motivoIndisponible = null): ?string
    {
        try {
            return $this->catService->calcular($recibido, $pagos, $periodicidad, $dias);
        } catch (\InvalidArgumentException|\RuntimeException $error) {
            if ($permitirIndisponible) {
                $motivoIndisponible = 'No fue posible determinar el CAT informativo con las condiciones y flujos de este escenario.';

                return null;
            }
            throw ValidationException::withMessages(['cat' => 'No se puede calcular el CAT con estos flujos. Revisa las comisiones y la tasa.']);
        }
    }

    private function validar(ProductoVersion $version, string $saldoFinanciado, PeriodicidadCredito $periodicidad, int $plazo, MetodoAmortizacion $metodo): void
    {
        $condiciones = CapacidadesProducto::condiciones($version);
        CapacidadesProducto::validar($condiciones, $this->versionMotor($version));
        $config = collect($condiciones['periodicidades'])->firstWhere('periodicidad', $periodicidad->value);
        $errores = [];
        if (Decimal::compare($saldoFinanciado, (string) $version->monto_minimo) < 0 || Decimal::compare($saldoFinanciado, (string) $version->monto_maximo) > 0) {
            $errores['monto'] = 'El saldo total financiado, incluidas las comisiones y los impuestos financiados del escenario, debe estar dentro del rango del producto.';
        }
        if (! $config || $plazo < $config['plazo_minimo'] || $plazo > $config['plazo_maximo']) {
            $errores['plazo'] = 'El plazo no está permitido para la periodicidad seleccionada.';
        }
        if (! in_array($metodo->value, $condiciones['reglas']['metodos_amortizacion'] ?? [], true)) {
            $errores['metodo'] = 'El método de amortización no está habilitado para esta versión.';
        }
        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }

    private function totalPorModalidad(Collection $comisiones, string $monto, string $modalidad, bool $incluirImpuestos = false): string
    {
        if ($incluirImpuestos) {
            $detalle = $this->detalle($comisiones->filter(fn ($item) => $item->modalidadInicial() === $modalidad), $monto, true);

            return Decimal::round(Decimal::add($this->sumar($detalle, 'importe'), $this->sumar($detalle, 'impuesto')));
        }

        return Decimal::round($comisiones->reduce(
            fn (string $total, $comision) => $comision->modalidadInicial() === $modalidad ? Decimal::add($total, $comision->calcular($monto)) : $total,
            '0',
        ));
    }

    private function impuestosPorModalidad(array $detalle, string $modalidad): string
    {
        return $this->sumar(array_filter($detalle, fn ($item) => $item['modalidad'] === $modalidad), 'impuesto');
    }

    private function detalle(Collection $comisiones, string $monto, bool $incluirImpuestos = false): array
    {
        return $comisiones->map(function ($comision) use ($monto, $incluirImpuestos): array {
            $detalle = [
                'id' => $comision->id,
                'concepto' => $comision->concepto?->nombre ?? 'Comisión',
                'clave' => $comision->concepto?->clave,
                'importe' => Decimal::round($comision->calcular($monto)),
                'momento' => $comision->esInicial() ? 'inicio' : $comision->momento_cobro,
                'modalidad' => $comision->modalidadInicial(),
                'incluye_cat' => (bool) $comision->incluye_cat,
                'obligatoria' => (bool) $comision->obligatoria,
            ];
            if ($incluirImpuestos) {
                $detalle['fiscalidad'] = $this->impuestos->calcular($comision->fiscalidad, $detalle['importe'], $detalle['concepto']);
                $detalle['impuesto'] = $detalle['fiscalidad']['impuesto'];
            }

            return $detalle;
        })->values()->all();
    }

    /** @return array{0: string, 1: array<int, string>} */
    private function flujosCatBase(ProductoVersion $version, string $monto, MetodoAmortizacion $metodo, CarbonImmutable $fecha, Collection $comisiones, array $fechas): array
    {
        $iniciales = $comisiones->filter->esInicial();
        $financiadas = $this->totalPorModalidad($iniciales, $monto, 'financiada');
        $saldo = Decimal::round(Decimal::add($monto, $financiadas));
        $resultado = $this->amortizacion->calcular($saldo, (string) $version->tasa_ordinaria_anual, $fecha, $fechas, $metodo, $this->versionMotor($version), $this->convencion($version), $this->politicaBullet($version, $metodo));
        $cadaPago = $comisiones->where('momento_cobro', 'cada_pago');
        $pagos = array_map(function (array $fila) use ($cadaPago, $monto): string {
            $comisionesCat = $cadaPago->reduce(
                fn (string $total, $comision) => $comision->incluye_cat ? Decimal::add($total, $comision->calcular($monto)) : $total,
                '0',
            );

            return Decimal::round(Decimal::add($fila['pago_cat'], $comisionesCat));
        }, $resultado['tabla']);
        $inicialCat = $iniciales->reduce(
            fn (string $total, $comision) => $comision->incluye_cat ? Decimal::add($total, $comision->calcular($monto)) : $total,
            '0',
        );

        return [Decimal::round(Decimal::sub($saldo, $inicialCat)), $pagos];
    }

    private function politicaBullet(ProductoVersion $version, MetodoAmortizacion $metodo): ?PoliticaInteresBullet
    {
        return $metodo === MetodoAmortizacion::Bullet
            ? PoliticaInteresBullet::from(CapacidadesProducto::condiciones($version)['reglas']['politica_interes_bullet'])
            : null;
    }

    private function versionMotor(ProductoVersion $version): VersionMotorCredito
    {
        return $version->snapshot === null ? VersionMotorCredito::actual() : VersionMotorCredito::desdeSnapshot($version->snapshot);
    }

    private function convencion(ProductoVersion $version): ConvencionInteres
    {
        return ConvencionInteres::desdeProducto($version->snapshot ?? ['reglas' => $version->reglas?->toArray() ?? []]);
    }

    private function sumar(array $filas, string $campo): string
    {
        return Decimal::round(array_reduce($filas, fn (string $total, array $fila) => Decimal::add($total, $fila[$campo]), '0'));
    }

    private function camposAcumulados(array $acumulados): array
    {
        return [
            'capital_acumulado' => $acumulados['capital'],
            'interes_acumulado' => $acumulados['interes'],
            'comisiones_acumuladas' => $acumulados['comisiones'],
            'pagado_acumulado' => $acumulados['pagado'],
        ];
    }

    private function formula(ProductoVersion $version, string $saldoFinanciado, array $resultado, array $tabla, bool $usaCalendarioCrediticio): array
    {
        $politica = CapacidadesProducto::condiciones($version)['reglas']['politica_interes_bullet'] ?? null;
        $calendario = 'Las fechas nominales se obtienen sumando 7 días por semana o 15 por quincena. En periodos mensuales se conserva el día de la disposición o el fin de mes si la disposición se hizo al cierre del mes. Un día inexistente se ajusta solo para ese mes.';
        if ($usaCalendarioCrediticio) {
            $calendario .= ' Con la política Siguiente día hábil, la fecha resultante determina el vencimiento y el cierre del periodo de interés ordinario. Las fechas nominales siguientes conservan su ancla.';
        }

        return [
            'convencion' => 'días reales / 360',
            'calendario' => $calendario,
            'metodo' => 'El interés de cada periodo usa el saldo inicial y sus días reales; la última cuota liquida el residuo.',
            'interes' => 'Iₖ = Sₖ₋₁ × (tasa anual / 100) × (díasₖ / 360)',
            'cuota_nivelada' => 'C = P ÷ Σ[1 ÷ Π(1 + iⱼ)]',
            'capital_fijo' => 'A = P ÷ n; la última amortización toma el saldo restante.',
            'bullet' => 'El principal vence al final. La política del producto determina si el interés es exigible por periodo o se acumula sin capitalizar hasta el vencimiento.',
            'saldo_financiado' => $saldoFinanciado,
            'tasa_anual' => (string) $version->tasa_ordinaria_anual,
            'cuota_exacta' => $resultado['cuota_exacta'],
            'cuota_redondeada' => $resultado['cuota_redondeada'],
            'redondeo' => $politica === 'al_vencimiento'
                ? 'Interés acumulado por numeradores; half-up a centavos al vencimiento final. Comisiones e impuestos conservan su regla por concepto.'
                : 'Half-up a centavos en interés, capital, comisión, pago y saldo de cada fila.',
            'simbolos' => [
                ['simbolo' => 'Iₖ', 'significado' => 'Interés ordinario generado durante el periodo k.'],
                ['simbolo' => 'Sₖ₋₁', 'significado' => 'Saldo insoluto al inicio del periodo k.'],
                ['simbolo' => 'dₖ', 'significado' => 'Días naturales transcurridos durante el periodo k.'],
                ['simbolo' => 'P', 'significado' => 'Principal o saldo total financiado al inicio.'],
                ['simbolo' => 'C', 'significado' => 'Cuota base nivelada, antes de sumar comisiones e impuestos.'],
                ['simbolo' => 'A', 'significado' => 'Amortización fija de capital por periodo.'],
                ['simbolo' => 'n', 'significado' => 'Número total de pagos.'],
                ['simbolo' => 'iⱼ', 'significado' => 'Factor de interés del periodo j: tasa anual × días del periodo ÷ 360.'],
                ['simbolo' => 'Σ', 'significado' => 'Suma de todos los factores indicados.'],
                ['simbolo' => 'Π', 'significado' => 'Producto acumulado de los factores indicados.'],
            ],
            'periodos' => array_map(fn (array $fila) => [
                'numero' => $fila['numero'],
                'dias' => $fila['dias'],
                'sustitucion_interes' => $politica === 'al_vencimiento'
                    ? "Interés exigible: {$fila['interes']}. El devengo de cada intervalo se acumula hasta el vencimiento final, antes de redondear."
                    : "{$fila['saldo_inicial']} × ".(string) $version->tasa_ordinaria_anual."% × {$fila['dias']}/360 = {$fila['interes']}",
            ], $tabla),
        ];
    }
}
