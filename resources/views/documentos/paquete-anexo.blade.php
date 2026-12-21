@php($producto = $snapshot['financiera']['producto_efectivo'] ?? $snapshot['producto'])
<section style="page-break-before: always; font-size: 9pt">
    <h1>Anexo informativo · Solicitud {{ $snapshot['solicitud_folio'] ?? 'SOL-'.$snapshot['solicitud_id'] }}</h1>
    @if (isset($snapshot['oferta']))
        <p>Oferta {{ $snapshot['oferta']['folio'] }} · Revisión comercial {{ $snapshot['oferta']['propuesta_id'] }}</p>
        @if (isset($snapshot['tabla']['cat_efectivo']))
            <p>CAT efectivo informativo {{ $snapshot['tabla']['cat_efectivo'] }}%</p>
        @else
            <p>CAT no disponible. {{ $snapshot['tabla']['cat_efectivo_indisponible_motivo'] ?? $snapshot['tabla']['cat_leyenda'] }}</p>
        @endif
    @endif
    @if (isset($snapshot['contrato_folio']))
        <p><strong>Contrato {{ $snapshot['contrato_folio'] }}</strong></p>
    @endif
    <p><strong>Documento de prueba QA — sin validez contractual.</strong></p>
    @php($conImpuestos = ($snapshot['fiscalidad'] ?? null) === 'proyeccion')
    @if ($conImpuestos)
        <p>Proyección fiscal QA congelada. {{ $snapshot['tabla']['fiscalidad']['leyenda'] }} No autoriza firma, desembolso ni cobro.</p>
        <p>{{ $snapshot['tabla']['fiscalidad']['uso'] === 'prueba' ? 'Configuración fiscal de prueba / QA.' : 'Configuración declarada por la institución; no certificada por el sistema.' }}</p>
    @else
        <p>Fiscalidad no definida. Los importes siguientes son anteriores a impuestos; esto no significa exención ni tasa cero. No autoriza firma, desembolso ni cobro.</p>
    @endif
    <p>Condiciones y simulación conservadas de la revisión {{ $snapshot['revision_id'] }}. La disposición indicada es una fecha estimada, no un movimiento realizado.</p>
    @if (isset($snapshot['tabla']['calendario_crediticio']['version_id']))
        <p>Calendario crediticio, versión {{ $snapshot['tabla']['calendario_crediticio']['version_id'] }}. Cuando la fecha original es inhábil, el vencimiento y el cierre del periodo se trasladan al siguiente día hábil.</p>
    @endif
    @isset($snapshot['participantes'])
        <h2>Participantes de la operación</h2>
        <p>Acreditada · {{ $snapshot['acreditada']['nombre'] }}</p>
        @foreach ($snapshot['participantes'] as $parte)
            <p>{{ $parte['nombre'] }} · {{ str_replace('_', ' ', $parte['rol']) }}
                · Participación #{{ $parte['id'] }} · Evidencia #{{ $parte['documento_id'] }} v{{ $parte['version'] }}
                @if ($parte['rol'] === 'aportante')
                    · {{ ($parte['bien'] ?? $parte['nueva'])['descripcion'] }} · Sin obligación personal por la aportación.
                @elseif ($parte['rol'] === 'representante')
                    · Firma en representación, sin obligación personal.
                    @isset($snapshot['firmantes'])
                        Instrumento #{{ $parte['poder_id'] }}.
                    @endisset
                @endif
            </p>
        @endforeach
    @endisset
    @isset($snapshot['firmantes'])
        <h2>Firmas de la operación · {{ $snapshot['acreditada']['nombre'] }}</h2>
        @foreach ($snapshot['firmantes'] as $firmante)
            <div style="page-break-inside: avoid; padding-top: 44pt;">
                __________________________________________<br>
                {{ $firmante['nombre'] }} · {{ $firmante['funcion'] }}
            </div>
        @endforeach
    @endisset
    <p>Monto: ${{ number_format((float) $snapshot['tabla']['monto'], 2) }} MXN · {{ $snapshot['tabla']['plazo'] }} periodos · {{ $snapshot['tabla']['periodicidad'] }} · {{ $snapshot['tabla']['metodo'] }}</p>
    @if (filled($snapshot['condiciones']['destino'] ?? null))
        <p>Destino: {{ $snapshot['condiciones']['destino'] }}</p>
    @endif
    <p>Producto versión {{ $producto['numero'] }} · Tasa ordinaria anual: {{ $producto['tasa_ordinaria_anual'] }}% · Tasa moratoria anual: {{ $producto['tasa_moratoria_anual'] }}% · Días de gracia configurados: {{ $producto['dias_gracia_mora'] }}.</p>
    <p>Convención: {{ $producto['reglas']['convencion_interes'] }}. Esta tabla proyecta curso normal, sin atraso.</p>
    @php($reglasAnticipo = $producto['reglas'])
    @php($esBullet = ($reglasAnticipo['metodos_amortizacion'] ?? []) === ['bullet'])
    @if ($esBullet)
        <p>Bullet: capital al vencimiento. {{ ['periodicos' => 'Intereses exigibles en cada vencimiento del calendario.', 'al_vencimiento' => 'Intereses exigibles junto con el capital al vencimiento final, sin capitalización.'][$reglasAnticipo['politica_interes_bullet']] }}</p>
        <p>Base ordinaria: saldo insoluto. Base moratoria: {{ ['saldo_insoluto' => 'saldo insoluto', 'capital_inicial' => 'capital inicial', 'obligacion_vencida' => 'remanente de obligación vencida impagada'][$reglasAnticipo['base_moratoria']] }}. La mora se activa por obligación de capital o interés vencida con remanente, incluso con capital aún no vencido; no se duplica una base global por varias obligaciones.</p>
        <p>El anticipo cubre exigibles y cargos aplicables y reduce principal conservando el vencimiento. El interés devengado aún no exigible conserva su importe y fecha, sin cobro obligatorio ni capitalización. El saldo reducido genera interés desde el día siguiente al abono.</p>
    @endif
    <h2>Anticipos y liquidación: condiciones conservadas</h2>
    <p>Anticipo parcial: {{ ($reglasAnticipo['permite_prepago_parcial'] ?? false) ? 'permitido' : 'no permitido' }}.
        Capital anticipado mínimo: ${{ number_format((float) ($reglasAnticipo['monto_minimo_prepago'] ?? 0), 2) }} MXN.
        Aplicación: {{ ['reducir_plazo' => 'reducir plazo', 'reducir_pago' => 'reducir pago', 'conservar_fecha' => 'conservar vencimiento'][$reglasAnticipo['aplicacion_prepago'] ?? ''] ?? 'sin definir en esta versión histórica' }}.
        Liquidación anticipada: {{ ($reglasAnticipo['permite_liquidacion_anticipada'] ?? false) ? 'permitida' : 'no permitida' }}.</p>
    @foreach ($snapshot['financiera']['comparacion']['comisiones'] ?? [] as $cargo)
        @if ($cargo['aplicada'])
            <p>{{ $cargo['concepto'] }} · {{ $cargo['efectiva'] }} {{ $cargo['tipo_importe'] === 'porcentaje' ? '%' : 'MXN' }} ·
                {{ $cargo['obligatoria'] ? 'Obligatoria' : 'Opcional seleccionada' }} ·
                {{ ['financiada' => 'Financiada', 'pago_separado' => 'Pago separado', 'descuento_desembolso' => 'Descuento al desembolso'][$cargo['modalidad_cobro']] ?? match ($cargo['momento_cobro']) { 'cada_pago' => 'En cada pago', 'desembolso_descuento' => 'Descuento al desembolso', default => 'Pago separado' } }}.</p>
        @endif
    @endforeach
    @foreach ($producto['comisiones'] ?? [] as $comision)
        @if (in_array($comision['momento_cobro'], ['evento', 'liquidacion'], true))
            <p>{{ $comision['concepto']['nombre'] }}:
                {{ ['prepago' => 'Anticipo parcial', 'liquidacion_anticipada' => 'Liquidación anticipada', 'liquidacion_ordinaria' => 'Liquidación ordinaria'][$comision['evento_cobro'] ?? ''] ?? 'Evento no definido en esta versión histórica' }}.
                {{ $comision['tipo_importe'] === 'porcentaje' ? $comision['importe'].'%' : '$'.number_format((float) $comision['importe'], 2).' MXN' }};
                base: {{ ['monto_credito' => 'monto original solicitado', 'capital_anticipado' => 'capital anticipado', 'capital_insoluto' => 'capital insoluto antes de la operación', 'no_aplica' => 'importe fijo'][$comision['base_calculo']] ?? 'no definida' }};
                {{ $comision['obligatoria'] ? 'obligatoria' : 'opcional' }}.
                Fiscalidad: {{ ['gravado' => 'gravado', 'exento' => 'exento', 'no_causa' => 'no causa impuesto'][$comision['fiscalidad']['tratamiento'] ?? ''] ?? 'sin definir' }}
                @if (($comision['fiscalidad']['tratamiento'] ?? null) === 'gravado')
                    — {{ $comision['fiscalidad']['tasa'] }}% sobre el importe del concepto.
                @endif
            </p>
        @endif
    @endforeach
    @if (!empty($producto['politica_mora']))
        @php($mora = $producto['politica_mora'])
        @if ($esBullet)
        <p>Política de atraso conservada: {{ $mora['gracia'] === 'efectiva' ? 'A: los días de gracia no generan mora; comienza el día siguiente a terminar la gracia.' : 'B: si supera la gracia con obligación vencida impagada, la mora se calcula desde el día posterior al vencimiento.' }}</p>
        <p>{{ $mora['intereses'] === 'ambos' ? 'Durante la mora se generan ordinario y moratorio sobre sus respectivas bases.' : 'El moratorio sustituye al ordinario conforme a la gracia y base moratoria conservadas; con B la sustitución es retroactiva al superar la gracia. No se cobran ambos por los mismos días y base afectados.' }}</p>
        @else
        <p>Política de atraso conservada: {{ $mora['gracia'] === 'efectiva' ? 'A: los días de gracia no generan mora; comienza el día siguiente a terminar la gracia.' : 'B: si supera la gracia con capital vencido pendiente, la mora se calcula desde el día posterior al vencimiento.' }}</p>
        <p>{{ $mora['intereses'] === 'ambos' ? 'Durante la mora se generan ordinario y moratorio sobre sus respectivas bases.' : 'El moratorio sustituye al ordinario solo sobre el capital vencido sujeto a mora. Con A, el ordinario continúa durante la gracia; con B, la sustitución es retroactiva al superarla, sin cobrar ambos por los mismos días sobre ese capital.' }}</p>
        @endif
    @else
        <p>Modalidades de gracia y coexistencia de intereses sin definir en estas condiciones históricas; no se asignan reglas nuevas automáticamente.</p>
    @endif
    <p>Saldo financiado: ${{ number_format((float) $snapshot['tabla']['escenario']['saldo_financiado'], 2) }} · Efectivo estimado al cliente: ${{ number_format((float) $snapshot['tabla']['escenario']['efectivo_entregado'], 2) }} MXN.</p>
    <table style="width:100%; border-collapse:collapse; font-size:8pt">
        <thead style="display:table-header-group"><tr>
            @foreach (['Pago', 'Fecha estimada', 'Capital', 'Interés', 'Comisiones', ...($conImpuestos ? ['Impuestos', 'Total con impuestos'] : ['Total sin impuestos']), 'Saldo'] as $titulo)
                <th style="border:1px solid #ccc; padding:5px">{{ $titulo }}</th>
            @endforeach
        </tr></thead>
        <tbody>
        @foreach ($snapshot['tabla']['tabla'] as $fila)
            <tr style="page-break-inside:avoid">
                <td style="padding:5px; border-bottom:1px solid #ddd">{{ $fila['numero'] === 0 ? 'Disposición estimada' : $fila['numero'] }}</td>
                <td>
                    {{ $fila['fecha'] }}
                    @if (isset($fila['fecha_original']) && $fila['fecha_original'] !== $fila['fecha'])
                        <br><small>Original: {{ $fila['fecha_original'] }}</small>
                    @endif
                </td>
                @foreach (['capital', 'interes', 'comisiones', ...($conImpuestos ? ['impuestos'] : []), 'pago_total', 'saldo_final'] as $campo)
                    <td style="text-align:right">${{ number_format((float) $fila[$campo], 2) }}</td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    <p>Intereses: ${{ number_format((float) $snapshot['tabla']['total_intereses'], 2) }} · Comisiones: ${{ number_format((float) $snapshot['tabla']['total_comisiones'], 2) }} · Obligaciones {{ $conImpuestos ? 'con impuestos' : 'sin impuestos' }}: ${{ number_format((float) $snapshot['tabla']['total_pagar'], 2) }} MXN.</p>
    @if ($conImpuestos)
        <p>Impuestos proyectados: ${{ number_format((float) $snapshot['tabla']['total_impuestos'], 2) }} MXN. Los impuestos financiados se recuperan dentro del capital, no se suman otra vez a cada cuota. El CAT base conserva su escenario anterior a impuestos.</p>
        <p>Impuestos iniciales: pago separado ${{ number_format((float) $snapshot['tabla']['totales']['impuestos_pago_separado'], 2) }} · retenidos del desembolso ${{ number_format((float) $snapshot['tabla']['totales']['impuestos_retenidos'], 2) }} · financiados ${{ number_format((float) $snapshot['tabla']['totales']['impuestos_financiados'], 2) }} MXN.</p>
        <h2>Desglose fiscal por periodo y concepto</h2>
        @foreach ($snapshot['tabla']['tabla'] as $fila)
            @foreach ($fila['impuestos_detalle'] as $detalle)
                <p style="page-break-inside:avoid">{{ $fila['numero'] === 0 ? 'Disposición' : 'Pago '.$fila['numero'] }} · {{ $detalle['concepto'] }} · {{ ['gravado' => 'Gravado', 'exento' => 'Exento', 'no_causa' => 'No causa impuesto'][$detalle['tratamiento']] }}
                    @if ($detalle['tratamiento'] === 'gravado')
                        · Base: importe del concepto ${{ number_format((float) $detalle['importe_concepto'], 2) }} × {{ $detalle['tasa'] }}%
                    @endif
                    · Impuesto: ${{ number_format((float) $detalle['impuesto'], 2) }} MXN.</p>
            @endforeach
        @endforeach
    @endif
    <p>La fila de disposición puede incluir comisiones iniciales retenidas o financiadas que no representan pagos separados. Este anexo no es un estado de cuenta.</p>
    <p>Huella de la revisión: {{ $snapshot['revision_hash'] }}</p>
</section>
