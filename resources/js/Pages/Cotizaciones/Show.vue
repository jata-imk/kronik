<script setup>
import PrivateDocumentViewer from "@/Components/Documents/PrivateDocumentViewer.vue";
import EmpresaOperacionBanner from "@/Components/EmpresaOperacionBanner.vue";
import PageHeader from "@/Components/PageHeader.vue";
import { useAsyncPolling } from "@/Composables/useAsyncPolling";
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import axios from "axios";
import { computed, ref, watch } from "vue";

const props = defineProps({
    cotizacion: { type: Object, required: true },
});

const documentoEstado = ref(
    props.cotizacion.documento ? { ...props.cotizacion.documento } : null,
);
const viewerVisible = ref(false);
const retrying = ref(false);

const enProceso = computed(() =>
    ["pendiente", "procesando"].includes(documentoEstado.value?.estado ?? ""),
);

const polling = useAsyncPolling(
    async () => {
        const expectedId = props.cotizacion.id;
        const { data } = await axios.get(
            route("cotizaciones.status", expectedId),
        );
        if (
            expectedId !== props.cotizacion.id ||
            (data?.id !== undefined &&
                Number(data.id) !== Number(props.cotizacion.id))
        ) {
            return false;
        }
        if (!documentoEstado.value) documentoEstado.value = {};
        documentoEstado.value = {
            ...documentoEstado.value,
            estado: data.estado,
            error_mensaje: data.error_mensaje,
            generado_en: data.generado_en,
            view_url: data.view_url,
            download_url: data.download_url,
        };
        if (["generado", "fallido"].includes(data.estado)) {
            router.reload({ only: ["cotizacion"], preserveScroll: true });
            return false;
        }
        return true;
    },
    { intervalMs: 2500, timeoutMs: 90000 },
);

watch(
    () => [props.cotizacion.id, props.cotizacion.documento?.estado],
    () => {
        documentoEstado.value = props.cotizacion.documento
            ? { ...props.cotizacion.documento }
            : null;
        if (enProceso.value) {
            polling.start({ immediate: false, restart: true });
        } else {
            polling.stop();
        }
    },
    { immediate: true },
);

const estadoMeta = computed(
    () =>
        ({
            pendiente: { label: "Pendiente", severity: "secondary" },
            procesando: { label: "Generando PDF…", severity: "info" },
            generado: { label: "PDF original listo", severity: "success" },
            fallido: { label: "Generación fallida", severity: "danger" },
        })[documentoEstado.value?.estado] ?? {
            label: "Sin PDF",
            severity: "secondary",
        },
);

const money = (v) =>
    new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: props.cotizacion.producto?.moneda || "MXN",
    }).format(Number(v || 0));

const decimal = (v) => {
    if (v === null || v === undefined || v === "") return "—";
    const num = Number(v);
    if (Number.isNaN(num)) return String(v);
    return new Intl.NumberFormat("es-MX", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 4,
    }).format(num);
};

const conImpuestos = computed(
    () => props.cotizacion.fiscalidad_estado === "proyeccion",
);

const reintentar = () => {
    if (!props.cotizacion.capacidades?.puede_reintentar || retrying.value)
        return;
    retrying.value = true;
    router.post(
        route("cotizaciones.retry", props.cotizacion.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                retrying.value = false;
            },
        },
    );
};
</script>

<template>
    <AppLayout :title="`${cotizacion.oferta ? 'Oferta' : 'Cotización'} ${cotizacion.folio}`">
        <template #card-header>
            <PageHeader
                eyebrow="Operación · Cotizaciones"
                :title="`${cotizacion.oferta ? 'Oferta' : 'Cotización'} ${cotizacion.folio}`"
                description="Consulta histórica inmutable del escenario conservado y su PDF original."
            >
                <template #actions>
                    <div class="flex flex-wrap gap-2">
                        <Link :href="route('cotizaciones.index')">
                            <Button label="Listado" icon="pi pi-arrow-left" severity="secondary" />
                        </Link>
                        <Button
                            v-if="documentoEstado?.view_url"
                            label="Ver PDF"
                            icon="pi pi-eye"
                            @click="viewerVisible = true"
                        />
                        <Button
                            v-if="documentoEstado?.download_url"
                            as="a"
                            :href="documentoEstado.download_url"
                            label="Descargar PDF"
                            icon="pi pi-download"
                            severity="success"
                        />
                        <Button
                            v-if="cotizacion.capacidades?.puede_reintentar"
                            v-empresa-operacion="'documentar'"
                            label="Reintentar PDF"
                            icon="pi pi-refresh"
                            severity="warn"
                            :loading="retrying"
                            @click="reintentar"
                        />
                        <Link
                            v-if="cotizacion.capacidades?.puede_crear_derivada"
                            :href="route('cotizaciones.create', { antecedente_id: cotizacion.id })"
                        >
                            <Button label="Nueva basada en esta" icon="pi pi-copy" severity="secondary" />
                        </Link>
                    </div>
                </template>
            </PageHeader>
        </template>

        <template #card-content>
            <div class="space-y-6">
                <EmpresaOperacionBanner v-if="cotizacion.capacidades?.puede_reintentar" operacion="documentar" />

                <Message v-if="cotizacion.oferta" severity="info">
                    Oferta vinculante de prueba · Vence el {{ cotizacion.oferta.vence }} · Reserva de {{ cotizacion.oferta.reserva_dias }} días desde el primer envío válido.
                    <Link class="underline" :href="route('propuestas.show', cotizacion.oferta.propuesta_id)">Consultar ejercicio y solicitud</Link>
                </Message>
                <Message v-else severity="info" :closable="false">
                    Documento estrictamente informativo. Esta cotización no constituye oferta vinculante, autorización ni reserva de condiciones.
                </Message>

                <Message v-if="documentoEstado?.estado === 'fallido'" severity="error" :closable="false">
                    {{ documentoEstado.error_mensaje || "No fue posible generar el PDF original. Puedes volver a intentarlo." }}
                </Message>

                <section class="grid gap-4 rounded-xl border border-surface-200 p-4 dark:border-surface-700 md:grid-cols-4">
                    <div>
                        <p class="text-xs text-surface-500">Folio y estado del PDF</p>
                        <p class="mt-1 font-bold">{{ cotizacion.folio }}</p>
                        <Tag class="mt-1" :value="estadoMeta.label" :severity="estadoMeta.severity" />
                    </div>
                    <div>
                        <p class="text-xs text-surface-500">Emisión y sucursal</p>
                        <p class="mt-1 font-medium">{{ cotizacion.fecha_emision }}</p>
                        <p class="text-xs text-surface-500">{{ cotizacion.sucursal?.nombre }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-surface-500">Destinatario conservado</p>
                        <p class="mt-1 font-medium">
                            {{ cotizacion.destinatario?.nombre_visible_pdf || "Sin destinatario nominal" }}
                        </p>
                        <p v-if="cotizacion.destinatario?.atendio_visible_pdf" class="text-xs text-surface-500">
                            Atención a: {{ cotizacion.destinatario.atendio_visible_pdf }}
                        </p>
                        <p class="text-xs text-surface-500">
                            {{ cotizacion.destinatario?.mostrar_nombre_pdf ? "Visible en el PDF" : "Oculto en el PDF" }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-surface-500">Producto y plantilla</p>
                        <p class="mt-1 font-medium">
                            {{ cotizacion.producto?.producto_nombre }} · v{{ cotizacion.producto?.version_numero }}
                        </p>
                        <p class="text-xs text-surface-500">
                            {{ cotizacion.plantilla ? `${cotizacion.plantilla.plantilla_nombre} v${cotizacion.plantilla.numero}` : "Formato institucional Kronik" }}
                        </p>
                    </div>
                </section>

                <section v-if="cotizacion.antecedente || cotizacion.derivadas?.length" class="flex flex-wrap gap-4 rounded-xl border border-surface-200 p-4 text-sm dark:border-surface-700">
                    <div v-if="cotizacion.antecedente">
                        <span class="text-surface-500">Antecedente:</span>
                        <Link
                            v-if="cotizacion.antecedente.autorizado && cotizacion.antecedente.id"
                            :href="route('cotizaciones.show', cotizacion.antecedente.id)"
                            class="ml-1 font-medium text-primary hover:underline"
                        >
                            {{ cotizacion.antecedente.folio }}
                        </Link>
                        <span v-else class="ml-1 font-medium">
                            {{ cotizacion.antecedente.folio }}
                        </span>
                    </div>
                    <div v-if="cotizacion.derivadas?.length">
                        <span class="text-surface-500">Cotizaciones derivadas:</span>
                        <Link
                            v-for="item in cotizacion.derivadas"
                            :key="item.id"
                            :href="route('cotizaciones.show', item.id)"
                            class="ml-2 font-medium text-primary hover:underline"
                        >
                            {{ item.folio }}
                        </Link>
                    </div>
                </section>

                <section class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    <div class="rounded-xl border border-surface-200 p-3 dark:border-surface-700">
                        <p class="text-xs text-surface-500">Monto solicitado</p>
                        <p class="mt-1 font-bold">{{ money(cotizacion.resultado?.escenario?.monto_solicitado) }}</p>
                    </div>
                    <div class="rounded-xl border border-surface-200 p-3 dark:border-surface-700">
                        <p class="text-xs text-surface-500">Saldo financiado</p>
                        <p class="mt-1 font-bold">{{ money(cotizacion.resultado?.escenario?.saldo_financiado) }}</p>
                    </div>
                    <div class="rounded-xl border border-surface-200 p-3 dark:border-surface-700">
                        <p class="text-xs text-surface-500">Efectivo entregado</p>
                        <p class="mt-1 font-bold">{{ money(cotizacion.resultado?.escenario?.efectivo_entregado) }}</p>
                    </div>
                    <div class="rounded-xl border border-surface-200 p-3 dark:border-surface-700">
                        <p class="text-xs text-surface-500">Total de obligaciones</p>
                        <p class="mt-1 font-bold">{{ money(cotizacion.resultado?.total_pagar) }}</p>
                    </div>
                    <div class="rounded-xl bg-primary p-3 text-primary-contrast">
                        <p class="text-xs opacity-80">{{ cotizacion.cat_etiqueta }}</p>
                        <p class="mt-1 text-lg font-bold">
                            {{ cotizacion.cat_disponible && cotizacion.cat_visible !== null ? `${cotizacion.cat_visible}%` : "CAT no disponible" }}
                        </p>
                    </div>
                </section>

                <Message :severity="cotizacion.cat_disponible ? 'secondary' : 'warn'" :closable="false">
                    {{ cotizacion.cat_leyenda }}
                </Message>

                <Message :severity="conImpuestos ? 'info' : 'warn'" :closable="false">
                    <template v-if="conImpuestos">
                        Proyección fiscal incluida ({{ cotizacion.resultado?.fiscalidad?.uso === "prueba" ? "configuración de prueba / QA" : "configuración declarada por la institución" }}):
                        impuestos proyectados {{ money(cotizacion.resultado?.total_impuestos) }}.
                    </template>
                    <template v-else-if="cotizacion.fiscalidad_estado === 'sin_determinar'">
                        Fiscalidad sin determinar en la versión del producto. Importes anteriores a impuestos; no implica exención ni tasa cero.
                    </template>
                    <template v-else>
                        Escenario anterior a impuestos. No implica exención ni tasa cero.
                    </template>
                </Message>

                <section class="space-y-3 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
                    <h2 class="text-base font-semibold">Comparación interna · Condiciones base vs efectivas</h2>
                    <p class="text-xs text-surface-500">
                        Esta comparación se conserva únicamente para consulta interna en Kronik; el PDF muestra solo las condiciones efectivas cotizadas.
                    </p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-surface-200 dark:border-surface-700">
                                    <th class="py-2 pr-3">Concepto</th>
                                    <th class="py-2 pr-3">Tipo / aplicación</th>
                                    <th class="py-2 pr-3 text-right">Valor base</th>
                                    <th class="py-2 text-right">Valor efectivo</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-surface-200 dark:divide-surface-700">
                                <tr>
                                    <td class="py-2 pr-3 font-medium">Tasa ordinaria anual</td>
                                    <td class="py-2 pr-3 text-surface-500">Curso normal</td>
                                    <td class="py-2 pr-3 text-right">{{ decimal(cotizacion.condiciones?.tasas?.tasa_ordinaria_anual?.base) }}%</td>
                                    <td class="py-2 text-right font-semibold">{{ decimal(cotizacion.condiciones?.tasas?.tasa_ordinaria_anual?.efectiva) }}%</td>
                                </tr>
                                <tr>
                                    <td class="py-2 pr-3 font-medium">Tasa moratoria anual</td>
                                    <td class="py-2 pr-3 text-surface-500">Informativa (mora)</td>
                                    <td class="py-2 pr-3 text-right">{{ decimal(cotizacion.condiciones?.tasas?.tasa_moratoria_anual?.base) }}%</td>
                                    <td class="py-2 text-right font-semibold">{{ decimal(cotizacion.condiciones?.tasas?.tasa_moratoria_anual?.efectiva) }}%</td>
                                </tr>
                                <tr v-for="cargo in cotizacion.condiciones?.comisiones ?? []" :key="cargo.id">
                                    <td class="py-2 pr-3 font-medium">{{ cargo.concepto }}</td>
                                    <td class="py-2 pr-3 text-surface-500">
                                        {{ cargo.contingente ? "Contingente / por evento" : cargo.aplicada ? "Aplicada" : "Opcional no seleccionada" }}
                                    </td>
                                    <td class="py-2 pr-3 text-right">{{ decimal(cargo.base) }} {{ cargo.tipo_importe === "porcentaje" ? "%" : cotizacion.producto?.moneda }}</td>
                                    <td class="py-2 text-right font-semibold">{{ decimal(cargo.efectiva) }} {{ cargo.tipo_importe === "porcentaje" ? "%" : cotizacion.producto?.moneda }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="space-y-3 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
                    <h2 class="text-base font-semibold">Tabla completa de amortización conservada</h2>
                    <DataTable :value="cotizacion.resultado?.tabla ?? []" size="small" paginator :rows="12" scrollable striped-rows>
                        <Column header="#">
                            <template #body="{ data }">{{ data.numero === 0 ? "Disposición" : data.numero }}</template>
                        </Column>
                        <Column field="fecha" header="Fecha" />
                        <Column field="dias" header="Días" />
                        <Column header="Saldo inicial"><template #body="{ data }">{{ money(data.saldo_inicial) }}</template></Column>
                        <Column header="Capital"><template #body="{ data }">{{ money(data.capital) }}</template></Column>
                        <Column header="Interés"><template #body="{ data }">{{ money(data.interes) }}</template></Column>
                        <Column header="Comisiones"><template #body="{ data }">{{ money(data.comisiones) }}</template></Column>
                        <Column v-if="conImpuestos" header="Impuestos"><template #body="{ data }">{{ money(data.impuestos) }}</template></Column>
                        <Column header="Pago total"><template #body="{ data }"><strong>{{ money(data.pago_total) }}</strong></template></Column>
                        <Column header="Saldo final"><template #body="{ data }">{{ money(data.saldo_final) }}</template></Column>
                    </DataTable>
                </section>

                <section class="rounded-xl border border-surface-200 p-4 text-xs text-surface-600 dark:border-surface-700 dark:text-surface-300">
                    <h2 class="mb-2 text-sm font-semibold text-surface-900 dark:text-surface-0">Evidencia y huellas criptográficas (SHA-256)</h2>
                    <dl class="grid gap-2 md:grid-cols-2">
                        <div>
                            <dt class="font-medium">Huella de condiciones</dt>
                            <dd class="break-all font-mono">{{ cotizacion.huellas?.condiciones_hash }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Huella del escenario</dt>
                            <dd class="break-all font-mono">{{ cotizacion.huellas?.escenario_hash }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Huella del PDF original</dt>
                            <dd class="break-all font-mono">{{ cotizacion.huellas?.archivo_hash || "Pendiente de generación" }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Huella de versión de producto</dt>
                            <dd class="break-all font-mono">{{ cotizacion.huellas?.producto_snapshot_hash || "Sin snapshot previo" }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <PrivateDocumentViewer
                v-model:visible="viewerVisible"
                :url="documentoEstado?.view_url ?? ''"
                :download-url="documentoEstado?.download_url ?? ''"
                :name="`${cotizacion.folio} · ${cotizacion.oferta ? 'Oferta vinculante' : 'Cotización informativa'}`"
            />
        </template>
    </AppLayout>
</template>
