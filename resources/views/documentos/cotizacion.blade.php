@php
    $empresa = $snapshot['empresa'] ?? [];
    $sucursal = $snapshot['sucursal'] ?? [];
    $dest = $snapshot['destinatario'] ?? [];
    $prod = $snapshot['producto'] ?? [];
    $res = $snapshot['resultado'] ?? [];
    $esc = $res['escenario'] ?? [];
    $tot = $res['totales'] ?? [];
    $cond = $snapshot['condiciones'] ?? [];
    $tasas = $cond['tasas'] ?? [];
    $comisiones = $cond['comisiones'] ?? [];
    $fiscEstado = $snapshot['fiscalidad_estado'] ?? 'no_calculada';
    $conImpuestos = $fiscEstado === 'proyeccion';
    $fiscUso = $res['fiscalidad']['uso'] ?? null;
    $catDisponible = (bool) ($snapshot['cat_disponible'] ?? false);
    $catValor = $snapshot['cat_visible'] ?? null;
    $catEtiqueta = $snapshot['cat_etiqueta'] ?? 'CAT informativo';
    $catLeyenda = $snapshot['cat_leyenda'] ?? '';
    $reglas = $prod['reglas'] ?? [];
    $esBullet = ($res['metodo'] ?? '') === 'bullet';
    $periodLabels = ['semanal' => 'Semanal', 'quincenal' => 'Quincenal', 'mensual' => 'Mensual'];
    $metodoLabels = ['cuota_nivelada' => 'Cuota nivelada', 'capital_fijo' => 'Capital fijo', 'bullet' => 'Bullet (capital al vencimiento)'];
    $modalidadLabels = [
        'financiada' => 'Financiada en el crédito',
        'descuento_desembolso' => 'Retenida del desembolso',
        'pago_separado' => 'Pago inicial separado',
        'cada_pago' => 'En cada pago',
    ];
    $eventoLabels = [
        'mora' => 'Mora o pago tardío',
        'incumplimiento' => 'Incumplimiento',
        'prepago' => 'Anticipo parcial',
        'liquidacion' => 'Liquidación anticipada',
        'evento' => 'Por evento',
    ];
    $tratLabels = ['gravado' => 'Gravado', 'exento' => 'Exento', 'no_causa' => 'No causa impuesto'];
    $moneda = $prod['moneda'] ?? ($empresa['moneda'] ?? 'MXN');
    $fmtMoney = fn ($v) => '$'.number_format((float) $v, 2, '.', ',').' '.$moneda;
    $fmtRate = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.').'%';
    $aplicadas = array_values(array_filter($comisiones, fn ($c) => ! empty($c['aplicada'])));
    $contingentes = array_values(array_filter($comisiones, fn ($c) => ! empty($c['contingente'])));
    $mostrarNombre = ! empty($dest['mostrar_nombre_pdf']) && filled($dest['nombre_visible_pdf'] ?? null);

    // Concise fiscal breakdown by concept when projection is active.
    $resumenFiscal = [];
    if ($conImpuestos) {
        foreach ($res['tabla'] ?? [] as $fila) {
            foreach ($fila['impuestos_detalle'] ?? [] as $det) {
                $key = ($det['concepto'] ?? 'Concepto').'|'.($det['tratamiento'] ?? '').'|'.($det['tasa'] ?? '');
                if (! isset($resumenFiscal[$key])) {
                    $resumenFiscal[$key] = [
                        'concepto' => $det['concepto'] ?? 'Concepto',
                        'tratamiento' => $det['tratamiento'] ?? '',
                        'tasa' => $det['tasa'] ?? null,
                        'base' => '0.00',
                        'impuesto' => '0.00',
                    ];
                }
                $resumenFiscal[$key]['base'] = \App\Support\Decimal::add($resumenFiscal[$key]['base'], (string) ($det['importe_concepto'] ?? '0'));
                $resumenFiscal[$key]['impuesto'] = \App\Support\Decimal::add($resumenFiscal[$key]['impuesto'], (string) ($det['impuesto'] ?? '0'));
            }
        }
    }
@endphp

<style>
    .cot-wrap { font-size: 9pt; line-height: 1.4; color: #172033; }
    .cot-banner { border: 1px solid #cbd5e1; background: #f8fafc; border-left: 3.5px solid #1e3a5f; padding: 7pt 9pt; margin: 0 0 10pt; font-size: 8.3pt; }
    .cot-banner-qa { border: 1px solid #f59e0b; background: #fffbeb; color: #78350f; padding: 5pt 8pt; margin: 0 0 9pt; font-size: 8pt; }
    .cot-banner-warn { border: 1px solid #d97706; background: #fffbeb; border-left: 3.5px solid #d97706; padding: 6pt 9pt; margin: 0 0 10pt; font-size: 8.3pt; color: #78350f; }
    .cot-grid { width: 100%; border-collapse: collapse; margin: 0 0 10pt; }
    .cot-grid td { vertical-align: top; padding: 4pt 6pt; border: 1px solid #e2e8f0; }
    .cot-label { display: block; font-size: 7.4pt; text-transform: uppercase; letter-spacing: 0.03em; color: #475569; margin-bottom: 1.5pt; }
    .cot-val { font-size: 9.2pt; font-weight: 700; color: #0f172a; }
    .cot-val-sm { font-size: 8.5pt; font-weight: 400; color: #1e293b; }
    .cot-sec { font-size: 10.5pt; font-weight: 700; color: #0f172a; border-bottom: 1px solid #cbd5e1; padding-bottom: 3pt; margin: 11pt 0 6pt; break-after: avoid; page-break-after: avoid; }
    .cot-table { width: 100%; border-collapse: collapse; font-size: 7.7pt; margin: 4pt 0 8pt; }
    .cot-table thead { display: table-header-group; }
    .cot-table tfoot { display: table-row-group; }
    .cot-table tr { break-inside: avoid; page-break-inside: avoid; }
    .cot-table th { background: #1e3a5f; color: #ffffff; font-weight: 700; text-align: left; padding: 4.5pt 4pt; border: 1px solid #1e3a5f; }
    .cot-table th.num, .cot-table td.num { text-align: right; font-family: "Document Mono", monospace; white-space: nowrap; }
    .cot-table td { padding: 3.8pt 4pt; border: 1px solid #e2e8f0; vertical-align: top; }
    .cot-table tbody tr:nth-child(even) td { background: #f8fafc; }
    .cot-table tfoot td { background: #eef2f7; font-weight: 700; border-top: 1.5px solid #1e3a5f; }
    .cot-box { border: 1px solid #cbd5e1; padding: 6pt 8pt; margin: 0 0 8pt; background: #ffffff; break-inside: avoid; page-break-inside: avoid; }
    .cot-muted { color: #475569; font-size: 8pt; }
    .cot-cat-val { font-size: 13pt; font-weight: 700; color: #0f172a; font-family: "Document Mono", monospace; }
</style>

<section class="cot-wrap">
    @if (! empty($snapshot['entorno_prueba']))
        <div class="cot-banner-qa">
            <strong>Entorno de prueba:</strong> documento de muestra generado en entorno no productivo, sin validez operativa.
        </div>
    @endif

    <div class="cot-banner">
        @if($oferta = $snapshot['oferta'] ?? null)
<strong>Oferta vinculante de prueba. Vigente hasta el {{ $oferta['vence'] }} inclusive.</strong>
La oferta vincula las condiciones indicadas si la solicitud se envía válidamente a revisión dentro de su vigencia. El otorgamiento está sujeto a evaluación y aprobación.
La reserva dura {{ $oferta['reserva_dias'] }} días naturales desde ese envío, incluido ese día. La devolución o suspensión expresa no amplía los plazos. Una suspensión impide continuar hasta su levantamiento. Cambiar la disposición puede modificar fechas, cuotas e impuestos y requiere una nueva firma si ya se firmó.
@if($oferta['excede'])<strong>El monto excede el límite actual de aprobación.</strong>@endif
@else
<strong>Cotización estrictamente informativa.</strong>
        Esta cotización no constituye oferta vinculante, autorización de crédito, reserva de condiciones ni compromiso de otorgamiento.
        Las cifras, fechas e importes son referenciales a la fecha de emisión ({{ $snapshot['fecha_emision'] }}) y pueden variar hasta la evaluación y formalización contractual.
@endif
    </div>

    <table class="cot-grid">
        <tr>
            <td style="width: 34%">
                <span class="cot-label">Folio de cotización</span>
                <span class="cot-val">{{ $snapshot['folio'] }}</span>
                @if (filled($snapshot['antecedente_folio'] ?? null))
                    <div class="cot-muted" style="margin-top: 2pt">Referencia previa: {{ $snapshot['antecedente_folio'] }}</div>
                @endif
            </td>
            <td style="width: 33%">
                <span class="cot-label">Fecha de emisión</span>
                <span class="cot-val">{{ $snapshot['fecha_emision'] }}</span>
                <div class="cot-muted" style="margin-top: 2pt">Zona: {{ $snapshot['zona_horaria'] ?? 'UTC' }}</div>
            </td>
            <td style="width: 33%">
                <span class="cot-label">Sucursal emisora</span>
                <span class="cot-val">{{ $sucursal['nombre'] ?? 'Sucursal' }}</span>
                @if (filled($sucursal['telefono'] ?? null))
                    <div class="cot-muted" style="margin-top: 2pt">Tel.: {{ $sucursal['telefono'] }}</div>
                @endif
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="cot-label">Destinatario</span>
                @if ($mostrarNombre)
                    <span class="cot-val">{{ $dest['nombre_visible_pdf'] }}</span>
                    @if (filled($dest['atendio_visible_pdf'] ?? null))
                        <div class="cot-val-sm" style="margin-top: 2pt">Atención a: {{ $dest['atendio_visible_pdf'] }}</div>
                    @endif
                @else
                    <span class="cot-val-sm">Sin destinatario nominal</span>
                @endif
            </td>
            <td>
                <span class="cot-label">Producto y versión</span>
                <span class="cot-val">{{ $prod['producto_nombre'] ?? 'Producto' }}</span>
                <div class="cot-muted" style="margin-top: 2pt">Versión {{ $prod['version_numero'] ?? '' }} · Moneda {{ $moneda }}</div>
            </td>
        </tr>
    </table>

    <div class="cot-sec">Resumen de condiciones efectivas cotizadas</div>
    <table class="cot-grid">
        <tr>
            <td style="width: 25%">
                <span class="cot-label">Monto solicitado</span>
                <span class="cot-val">{{ $fmtMoney($esc['monto_solicitado'] ?? $res['monto'] ?? 0) }}</span>
            </td>
            <td style="width: 25%">
                <span class="cot-label">Saldo financiado</span>
                <span class="cot-val">{{ $fmtMoney($esc['saldo_financiado'] ?? 0) }}</span>
            </td>
            <td style="width: 25%">
                <span class="cot-label">Efectivo entregado</span>
                <span class="cot-val">{{ $fmtMoney($esc['efectivo_entregado'] ?? 0) }}</span>
            </td>
            <td style="width: 25%">
                <span class="cot-label">Flujo neto inicial</span>
                <span class="cot-val">{{ $fmtMoney($esc['flujo_neto_inicial'] ?? 0) }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="cot-label">Plazo y periodicidad</span>
                <span class="cot-val">{{ $res['plazo'] ?? '' }} periodos · {{ $periodLabels[$res['periodicidad'] ?? ''] ?? ($res['periodicidad'] ?? '') }}</span>
            </td>
            <td>
                <span class="cot-label">Método de amortización</span>
                <span class="cot-val">{{ $metodoLabels[$res['metodo'] ?? ''] ?? ($res['metodo'] ?? '') }}</span>
                @if ($esBullet && filled($res['politica_interes_bullet'] ?? null))
                    <div class="cot-muted" style="margin-top: 2pt">
                        {{ $res['politica_interes_bullet'] === 'al_vencimiento' ? 'Intereses al vencimiento final, sin capitalización' : 'Intereses exigibles por periodo' }}
                    </div>
                @endif
            </td>
            <td>
                <span class="cot-label">Disposición estimada</span>
                <span class="cot-val">{{ $esc['fecha_disposicion'] ?? '' }}</span>
                <div class="cot-muted" style="margin-top: 2pt">Fecha estimada, no movimiento realizado</div>
            </td>
            <td>
                <span class="cot-label">Tasas anuales cotizadas</span>
                <div class="cot-val">Ordinaria: {{ $fmtRate($tasas['tasa_ordinaria_anual']['efectiva'] ?? 0) }}</div>
                <div class="cot-val-sm">Moratoria: {{ $fmtRate($tasas['tasa_moratoria_anual']['efectiva'] ?? 0) }}</div>
            </td>
        </tr>
        <tr>
            <td>
                <span class="cot-label">Total de intereses</span>
                <span class="cot-val">{{ $fmtMoney($tot['intereses'] ?? $res['total_intereses'] ?? 0) }}</span>
            </td>
            <td>
                <span class="cot-label">Total de comisiones</span>
                <span class="cot-val">{{ $fmtMoney($tot['comisiones'] ?? $res['total_comisiones'] ?? 0) }}</span>
            </td>
            <td>
                <span class="cot-label">{{ $conImpuestos ? 'Impuestos proyectados' : 'Impuestos' }}</span>
                @if ($conImpuestos)
                    <span class="cot-val">{{ $fmtMoney($tot['impuestos'] ?? $res['total_impuestos'] ?? 0) }}</span>
                @else
                    <span class="cot-val-sm">No incluidos (sin determinar / anterior a impuestos)</span>
                @endif
            </td>
            <td>
                <span class="cot-label">Total de obligaciones {{ $conImpuestos ? '(con impuestos)' : '(sin impuestos)' }}</span>
                <span class="cot-val">{{ $fmtMoney($tot['obligaciones'] ?? $res['total_pagar'] ?? 0) }}</span>
            </td>
        </tr>
    </table>

    <p class="cot-muted" style="margin: 0 0 8pt">
        Convención de interés: {{ $res['convencion_interes'] ?? 'act_360' }} (días reales / 360) · Días de gracia de mora: {{ $prod['dias_gracia_mora'] ?? 0 }}.
        @if (! empty($res['calendario_crediticio']['version_id']))
            Calendario crediticio versión {{ $res['calendario_crediticio']['version_id'] }}: cuando una fecha cae en día inhábil, el vencimiento y el cierre del periodo se trasladan al siguiente día hábil.
        @endif
    </p>

    <div class="cot-box">
        <span class="cot-label">Costo Anual Total (CAT) informativo</span>
        @if ($catDisponible && $catValor !== null)
            <div class="cot-cat-val">{{ $catValor }}% <span style="font-size: 8.5pt; font-family: 'Document Sans', sans-serif; font-weight: 400">sin IVA · {{ $catEtiqueta }}</span></div>
            <p class="cot-muted" style="margin: 3pt 0 0">
                {{ $catLeyenda }}
                @if (! empty($res['comisiones_opcionales_seleccionadas']))
                    La tabla incluye {{ count($res['comisiones_opcionales_seleccionadas']) }} comisión(es) opcional(es) que quedan fuera del cálculo del CAT.
                @endif
            </p>
        @else
            <div class="cot-val">CAT no disponible</div>
            <p class="cot-muted" style="margin: 3pt 0 0">{{ $catLeyenda ?: 'CAT no disponible para este producto o escenario.' }}</p>
        @endif
    </div>

    @if ($conImpuestos)
        <div class="cot-box">
            <span class="cot-label">Proyección fiscal incluida</span>
            <p style="margin: 0 0 4pt; font-size: 8.3pt">
                {{ $fiscUso === 'prueba' ? 'Configuración fiscal de prueba / QA.' : 'Configuración fiscal declarada por la institución; no certificada por el sistema.' }}
                {{ $res['fiscalidad']['leyenda'] ?? '' }}
            </p>
            <p class="cot-muted" style="margin: 0 0 5pt">
                Impuestos iniciales — pago separado: {{ $fmtMoney($tot['impuestos_pago_separado'] ?? 0) }} ·
                retenidos del desembolso: {{ $fmtMoney($tot['impuestos_retenidos'] ?? 0) }} ·
                financiados: {{ $fmtMoney($tot['impuestos_financiados'] ?? 0) }}.
                Los impuestos financiados se recuperan dentro del capital y no se vuelven a sumar a cada cuota.
            </p>
            @if (! empty($resumenFiscal))
                <table class="cot-table" style="margin-bottom: 0">
                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th>Tratamiento</th>
                            <th class="num">Tasa</th>
                            <th class="num">Base acumulada</th>
                            <th class="num">Impuesto proyectado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resumenFiscal as $item)
                            <tr>
                                <td>{{ $item['concepto'] }}</td>
                                <td>{{ $tratLabels[$item['tratamiento']] ?? $item['tratamiento'] }}</td>
                                <td class="num">{{ $item['tasa'] !== null ? $fmtRate($item['tasa']) : '—' }}</td>
                                <td class="num">{{ $fmtMoney($item['base']) }}</td>
                                <td class="num">{{ $fmtMoney($item['impuesto']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @else
        <div class="cot-banner-warn">
            @if ($fiscEstado === 'sin_determinar')
                <strong>Fiscalidad sin determinar en la versión del producto.</strong>
                Los importes mostrados en esta cotización son anteriores a impuestos; esto <strong>no significa exención ni tasa cero</strong> ni representa el total definitivo con impuestos.
            @else
                <strong>Escenario anterior a impuestos.</strong>
                Esta cotización se emitió sin proyección fiscal; esto <strong>no significa exención ni tasa cero</strong> ni representa el total definitivo con impuestos.
            @endif
        </div>
    @endif

    @if (! empty($aplicadas) || ! empty($contingentes))
        <div class="cot-sec">Comisiones del escenario</div>
        @if (! empty($aplicadas))
            <table class="cot-table">
                <thead>
                    <tr>
                        <th>Concepto aplicado</th>
                        <th>Naturaleza</th>
                        <th>Aplicación</th>
                        <th class="num">Valor cotizado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($aplicadas as $cargo)
                        <tr>
                            <td>{{ $cargo['concepto'] ?? 'Comisión' }}</td>
                            <td>{{ ! empty($cargo['obligatoria']) ? 'Obligatoria' : 'Opcional seleccionada' }}</td>
                            <td>{{ $modalidadLabels[$cargo['modalidad_cobro'] ?? $cargo['momento_cobro'] ?? ''] ?? ($cargo['momento_cobro'] ?? '') }}</td>
                            <td class="num">
                                {{ ($cargo['tipo_importe'] ?? '') === 'porcentaje' ? $fmtRate($cargo['efectiva'] ?? 0) : $fmtMoney($cargo['efectiva'] ?? 0) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if (! empty($contingentes))
            <div class="cot-box" style="margin-top: 6pt">
                <span class="cot-label">Comisiones contingentes / por evento (informativas)</span>
                <p class="cot-muted" style="margin: 0 0 4pt">
                    Solo aplican si ocurre el evento correspondiente; no están sumadas en la tabla de amortización de curso normal.
                </p>
                <table class="cot-table" style="margin-bottom: 0">
                    <thead>
                        <tr>
                            <th>Concepto</th>
                            <th>Evento aplicable</th>
                            <th class="num">Valor cotizado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($contingentes as $cargo)
                            <tr>
                                <td>{{ $cargo['concepto'] ?? 'Comisión' }}</td>
                                <td>{{ $eventoLabels[$cargo['evento_cobro'] ?? $cargo['momento_cobro'] ?? ''] ?? ($cargo['evento_cobro'] ?? $cargo['momento_cobro'] ?? 'Por evento') }}</td>
                                <td class="num">
                                    {{ ($cargo['tipo_importe'] ?? '') === 'porcentaje' ? $fmtRate($cargo['efectiva'] ?? 0) : $fmtMoney($cargo['efectiva'] ?? 0) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    <div class="cot-sec">Tabla completa de amortización proyectada</div>
    <table class="cot-table">
        <thead>
            <tr>
                <th>#</th>
                <th>Fecha</th>
                <th class="num">Días</th>
                <th class="num">Saldo inicial</th>
                <th class="num">Capital</th>
                <th class="num">Interés</th>
                <th class="num">Comisiones</th>
                @if ($conImpuestos)
                    <th class="num">Impuestos</th>
                @endif
                <th class="num">Pago total</th>
                <th class="num">Saldo final</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($res['tabla'] ?? [] as $fila)
                <tr>
                    <td>{{ ($fila['numero'] ?? 0) === 0 ? 'Disposición' : $fila['numero'] }}</td>
                    <td>
                        {{ $fila['fecha'] ?? '' }}
                        @if (! empty($fila['fecha_original']) && $fila['fecha_original'] !== ($fila['fecha'] ?? ''))
                            <br><span class="cot-muted">Orig.: {{ $fila['fecha_original'] }}</span>
                        @endif
                    </td>
                    <td class="num">{{ $fila['dias'] ?? 0 }}</td>
                    <td class="num">${{ number_format((float) ($fila['saldo_inicial'] ?? 0), 2, '.', ',') }}</td>
                    <td class="num">${{ number_format((float) ($fila['capital'] ?? 0), 2, '.', ',') }}</td>
                    <td class="num">${{ number_format((float) ($fila['interes'] ?? 0), 2, '.', ',') }}</td>
                    <td class="num">${{ number_format((float) ($fila['comisiones'] ?? 0), 2, '.', ',') }}</td>
                    @if ($conImpuestos)
                        <td class="num">${{ number_format((float) ($fila['impuestos'] ?? 0), 2, '.', ',') }}</td>
                    @endif
                    <td class="num"><strong>${{ number_format((float) ($fila['pago_total'] ?? 0), 2, '.', ',') }}</strong></td>
                    <td class="num">${{ number_format((float) ($fila['saldo_final'] ?? 0), 2, '.', ',') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">Totales proyectados ({{ $moneda }})</td>
                <td class="num">${{ number_format((float) ($tot['capital_financiado'] ?? 0), 2, '.', ',') }}</td>
                <td class="num">${{ number_format((float) ($tot['intereses'] ?? $res['total_intereses'] ?? 0), 2, '.', ',') }}</td>
                <td class="num">${{ number_format((float) ($tot['comisiones'] ?? $res['total_comisiones'] ?? 0), 2, '.', ',') }}</td>
                @if ($conImpuestos)
                    <td class="num">${{ number_format((float) ($tot['impuestos'] ?? $res['total_impuestos'] ?? 0), 2, '.', ',') }}</td>
                @endif
                <td class="num">${{ number_format((float) ($tot['obligaciones'] ?? $res['total_pagar'] ?? 0), 2, '.', ',') }}</td>
                <td class="num">$0.00</td>
            </tr>
        </tfoot>
    </table>

    <p class="cot-muted" style="margin: 4pt 0 0">
        La fila de disposición puede reflejar comisiones iniciales retenidas del desembolso o financiadas que no representan pagos iniciales separados.
        Esta tabla proyecta curso normal sin atraso y no constituye un estado de cuenta.
    </p>
</section>
