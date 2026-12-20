<script setup>
defineProps({ historica: Boolean, vista: { type: Object, required: true } });
const decimal = (valor) => String(valor).replace(/(\.\d*?[1-9])0+$|\.0+$/, "$1");
const monto = new Intl.NumberFormat("es-MX", { minimumFractionDigits: 2, maximumFractionDigits: 4 });
</script>

<template>
    <div class="min-w-0 space-y-4">
        <p v-if="historica">Estimaciones originales de la propuesta autorizada</p><Message v-else severity="warn" :closable="false">Propuesta en preparación. No reserva condiciones ni autoriza el crédito.</Message>
        <h3 class="text-lg font-semibold">{{ vista.nombre }} · {{ vista.producto }} v{{ vista.version }}</h3>
        <p>{{ monto.format(vista.monto) }} {{ vista.moneda }} · {{ vista.plazo }} pagos · {{ vista.periodicidad }} · {{ vista.metodo.replaceAll("_", " ") }}</p>
        <div class="grid gap-3 md:grid-cols-2">
            <div class="rounded-lg bg-surface-100 p-3 dark:bg-surface-800">
                <strong>Oferta · {{ vista.oferta_dias }} días</strong>
                <p>Si se emite el {{ vista.fecha }}, vence el {{ vista.fin_oferta }}.</p>
            </div>
            <div class="rounded-lg bg-surface-100 p-3 dark:bg-surface-800">
                <strong>Reserva · {{ vista.reserva_dias }} días</strong>
                <p>Política {{ vista.politica }} · {{ vista.reserva_base }} días de base</p>
                <p>Si se envía por primera vez a revisión el {{ vista.fecha }}, vence el {{ vista.fin_reserva }}.</p>
            </div>
        </div>
        <h3 class="font-semibold">Condiciones particulares</h3>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead><tr><th>Concepto</th><th>Base</th><th>Propuesta</th></tr></thead>
                <tbody>
                    <tr v-for="(tasa, campo) in vista.condiciones.tasas" :key="campo">
                        <td class="py-2 capitalize">{{ campo.replaceAll("_", " ") }}</td><td>{{ decimal(tasa.base) }}%</td><td>{{ decimal(tasa.efectiva) }}%</td>
                    </tr>
                    <tr v-for="c in vista.condiciones.comisiones" :key="c.id">
                        <td class="py-2">{{ c.concepto }} ({{ c.tipo_importe === "porcentaje" ? "%" : vista.moneda }}) · {{ c.contingente ? "Por evento" : c.aplicada ? "Aplicada" : "No seleccionada" }}</td>
                        <td>{{ decimal(c.base) }}</td><td>{{ decimal(c.efectiva) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p><strong>{{ vista.cat_visible == null ? "CAT no disponible" : vista.cat_etiqueta + " " + vista.cat_visible + "%" }}</strong> · {{ vista.cat_leyenda }}</p>
        <h3 class="font-semibold">Tabla con impuestos proyectados ({{ vista.moneda }})</h3>
        <p class="text-xs text-muted-color md:hidden">Desliza la tabla para consultar impuestos, pagos y saldos.</p>
        <Message v-if="vista.fiscalidad" :severity="vista.fiscalidad.uso === 'prueba' ? 'warn' : 'info'" :closable="false">
            <strong>{{ vista.fiscalidad.uso === "prueba" ? "Configuración fiscal de prueba / QA" : "Configuración fiscal declarada por la institución" }}</strong>
            <p>{{ vista.fiscalidad.leyenda }}</p>
        </Message>
        <DataTable :value="vista.tabla" size="small" paginator :rows="12" scrollable striped-rows>
            <Column field="fecha" header="Fecha" body-class="whitespace-nowrap" />
            <Column field="capital" header="Capital" />
            <Column field="interes" header="Interés" />
            <Column field="comisiones" header="Comisiones" />
            <Column field="impuestos" header="Impuestos" />
            <Column field="pago_total" header="Pago total" />
            <Column field="saldo_final" header="Saldo final" />
        </DataTable>
    </div>
</template>
