<script setup>
import ConsultaSucursalFilter from "@/Components/ConsultaSucursalFilter.vue";
import PrivateDocumentViewer from "@/Components/Documents/PrivateDocumentViewer.vue";
import EmpresaOperacionBanner from "@/Components/EmpresaOperacionBanner.vue";
import PageHeader from "@/Components/PageHeader.vue";
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { onBeforeUnmount, reactive, ref, watch } from "vue";

const props = defineProps({
    cotizaciones: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    sucursales: { type: Array, default: () => [] },
    contextoCliente: { type: Object, default: null },
    contextoPersona: { type: Object, default: null },
    puedeCrear: { type: Boolean, default: false },
});

const filtro = reactive({
    buscar: props.filters.buscar ?? "",
    estado_pdf: props.filters.estado_pdf ?? null,
    scope: props.filters.scope ?? "current",
    sucursal_id: props.filters.sucursal_id
        ? Number(props.filters.sucursal_id)
        : null,
    requiereSucursal: Boolean(props.filters.requiereSucursal),
    orden: props.filters.orden ?? "recientes",
    por_pagina: Number(props.filters.por_pagina ?? 25),
});
const folioBusqueda = ref("");
const folioError = ref("");
const viewerVisible = ref(false);
const viewer = ref({ url: "", downloadUrl: "", name: "" });
const reintentandoId = ref(null);

watch(
    () => props.filters,
    (next) => {
        filtro.buscar = next?.buscar ?? "";
        filtro.estado_pdf = next?.estado_pdf ?? null;
        filtro.scope = next?.scope ?? "current";
        filtro.sucursal_id = next?.sucursal_id
            ? Number(next.sucursal_id)
            : null;
        filtro.requiereSucursal = Boolean(next?.requiereSucursal);
        filtro.orden = next?.orden ?? "recientes";
        filtro.por_pagina = Number(next?.por_pagina ?? 25);
    },
    { deep: true },
);

const estadosPdf = [
    { label: "Todos los estados", value: null },
    { label: "Pendiente", value: "pendiente" },
    { label: "Procesando", value: "procesando" },
    { label: "PDF generado", value: "generado" },
    { label: "Fallido", value: "fallido" },
];

const estadoMeta = (estado) =>
    ({
        pendiente: { label: "Pendiente", severity: "secondary" },
        procesando: { label: "Procesando", severity: "info" },
        generado: { label: "PDF listo", severity: "success" },
        fallido: { label: "Fallido", severity: "danger" },
    })[estado] ?? { label: estado ?? "Sin PDF", severity: "secondary" };

const money = (v, moneda = "MXN") =>
    new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: moneda || "MXN",
    }).format(Number(v || 0));

const consultar = (page = 1) => {
    const params = {
        scope: filtro.scope,
        orden: filtro.orden,
        por_pagina: filtro.por_pagina,
        page,
    };
    if (filtro.scope === "all" && filtro.sucursal_id) {
        params.sucursal_id = filtro.sucursal_id;
    }
    if (filtro.buscar?.trim()) params.buscar = filtro.buscar.trim();
    if (filtro.estado_pdf) params.estado_pdf = filtro.estado_pdf;
    if (props.contextoCliente?.id) params.cliente_id = props.contextoCliente.id;
    else if (props.contextoPersona?.id)
        params.persona_id = props.contextoPersona.id;
    router.get(route("cotizaciones.index"), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

let offInvalid = null;
const clearInvalidListener = () => {
    if (offInvalid) {
        offInvalid();
        offInvalid = null;
    }
};
onBeforeUnmount(clearInvalidListener);

const recuperarPorFolio = () => {
    folioError.value = "";
    const valor = folioBusqueda.value.trim();
    if (!valor) {
        folioError.value =
            "Escribe un folio exacto para recuperar su cotización.";
        return;
    }
    clearInvalidListener();
    if (typeof router.on === "function") {
        offInvalid = router.on("invalid", (event) => {
            if (event?.detail?.response?.status === 404) {
                event.preventDefault();
                folioError.value =
                    "No se encontró una cotización autorizada con ese folio.";
            }
            clearInvalidListener();
        });
    }
    router.get(
        route("cotizaciones.index"),
        { folio: valor },
        {
            preserveState: true,
            onError: () => {
                folioError.value =
                    "No se encontró una cotización autorizada con ese folio.";
            },
            onFinish: clearInvalidListener,
        },
    );
};

const abrirVisor = (item) => {
    if (!item.documento?.view_url) return;
    viewer.value = {
        url: item.documento.view_url,
        downloadUrl: item.documento.download_url ?? "",
        name: `${item.folio} · ${item.es_oferta ? "Oferta vinculante" : "Cotización informativa"}`,
    };
    viewerVisible.value = true;
};

const reintentar = (item) => {
    if (!item.puede_reintentar || reintentandoId.value) return;
    reintentandoId.value = item.id;
    router.post(
        route("cotizaciones.retry", item.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                reintentandoId.value = null;
            },
        },
    );
};

const nuevaRuta = () => {
    if (props.contextoCliente?.id) {
        return route("cotizaciones.create", {
            cliente_id: props.contextoCliente.id,
        });
    }
    if (props.contextoPersona?.id) {
        return route("cotizaciones.create", {
            persona_id: props.contextoPersona.id,
        });
    }
    return route("cotizaciones.create");
};
</script>

<template>
    <AppLayout title="Cotizaciones">
        <template #card-header>
            <PageHeader
                eyebrow="Operación · Cotizaciones"
                title="Cotizaciones y ofertas"
                description="Consulta escenarios conservados, recupera folios y descarga el PDF original sin alterar su evidencia."
            >
                <template #actions>
                    <Link :href="route('propuestas.index')" class="font-semibold text-primary">Propuestas de oferta</Link>
                    <Link v-if="puedeCrear" :href="nuevaRuta()">
                        <Button label="Nueva cotización" icon="pi pi-plus" />
                    </Link>
                </template>
            </PageHeader>
        </template>

        <template #card-content>
            <div class="space-y-5">
                <EmpresaOperacionBanner operacion="documentar" />

                <Message v-if="contextoCliente || contextoPersona" severity="info" :closable="false">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span>
                            Mostrando cotizaciones vinculadas a
                            <strong>{{ contextoCliente?.nombre ?? contextoPersona?.nombre ?? "Persona seleccionada" }}</strong>.
                        </span>
                        <Link :href="route('cotizaciones.index')" class="text-sm font-medium underline">
                            Ver todas las cotizaciones
                        </Link>
                    </div>
                </Message>

                <section class="grid gap-4 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
                    <ConsultaSucursalFilter v-model="filtro" :sucursales="sucursales" />
                    <form class="grid gap-3 md:grid-cols-12" @submit.prevent="consultar(1)">
                        <div class="md:col-span-4">
                            <label for="cot-buscar" class="mb-1 block text-sm font-medium">Buscar</label>
                            <InputText
                                id="cot-buscar"
                                v-model="filtro.buscar"
                                placeholder="Folio, destinatario o producto"
                                fluid
                            />
                        </div>
                        <div class="md:col-span-3">
                            <label for="cot-estado-pdf" class="mb-1 block text-sm font-medium">Estado del PDF</label>
                            <Select
                                input-id="cot-estado-pdf"
                                v-model="filtro.estado_pdf"
                                :options="estadosPdf"
                                option-label="label"
                                option-value="value"
                                fluid
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label for="cot-orden" class="mb-1 block text-sm font-medium">Orden</label>
                            <Select
                                input-id="cot-orden"
                                v-model="filtro.orden"
                                :options="[{ label: 'Más recientes', value: 'recientes' }, { label: 'Más antiguas', value: 'antiguas' }]"
                                option-label="label"
                                option-value="value"
                                fluid
                            />
                        </div>
                        <div class="md:col-span-1">
                            <label for="cot-por-pagina" class="mb-1 block text-sm font-medium">Filas</label>
                            <Select
                                input-id="cot-por-pagina"
                                v-model="filtro.por_pagina"
                                :options="[10, 25, 50]"
                                fluid
                            />
                        </div>
                        <div class="flex items-end md:col-span-2">
                            <Button type="submit" label="Filtrar" icon="pi pi-search" fluid />
                        </div>
                    </form>

                    <form class="flex flex-wrap items-end gap-2 border-t border-surface-200 pt-3 dark:border-surface-700" @submit.prevent="recuperarPorFolio">
                        <div class="min-w-[14rem] flex-1 sm:max-w-xs">
                            <label for="cot-folio-exacto" class="mb-1 block text-xs font-medium text-surface-600 dark:text-surface-300">
                                Recuperación directa por folio exacto
                            </label>
                            <InputText
                                id="cot-folio-exacto"
                                v-model="folioBusqueda"
                                placeholder="Ej. MTZ-COT-000001"
                                fluid
                            />
                        </div>
                        <Button type="submit" label="Abrir folio" icon="pi pi-arrow-right" severity="secondary" />
                        <Message v-if="folioError" severity="error" size="small" :closable="false">{{ folioError }}</Message>
                    </form>
                </section>

                <div v-if="!cotizaciones.data.length" class="rounded-xl border border-dashed border-surface-300 p-8 text-center text-sm text-surface-500 dark:border-surface-700">
                    No hay cotizaciones registradas para el alcance y los filtros seleccionados.
                </div>

                <div v-else class="overflow-x-auto rounded-xl border border-surface-200 dark:border-surface-700">
                    <DataTable :value="cotizaciones.data" size="small" striped-rows>
                        <Column header="Folio">
                            <template #body="{ data }">
                                <Link :href="route('cotizaciones.show', data.id)" class="font-semibold text-primary hover:underline">
                                    {{ data.folio }}
                                </Link>
                                <div v-if="data.antecedente_folio" class="text-xs text-surface-500">
                                    Ref.: {{ data.antecedente_folio }}
                                </div>
                                <div class="text-xs text-surface-500">{{ data.fecha_emision }} · {{ data.sucursal?.nombre }}</div>
                            </template>
                        </Column>
                        <Column header="Destinatario">
                            <template #body="{ data }">
                                <span v-if="data.nombre_visible_pdf" class="font-medium">{{ data.nombre_visible_pdf }}</span>
                                <span v-else class="text-sm text-surface-500">Sin destinatario nominal</span>
                                <div v-if="!data.mostrar_nombre_pdf && data.nombre_visible_pdf" class="text-xs text-surface-500">
                                    Nombre oculto en PDF
                                </div>
                            </template>
                        </Column>
                        <Column header="Escenario">
                            <template #body="{ data }">
                                <div class="font-medium">{{ data.producto }} · v{{ data.producto_version_numero }}</div>
                                <div class="text-xs text-surface-500">
                                    {{ money(data.monto, data.moneda) }} · {{ data.plazo }} · {{ data.periodicidad }} · {{ data.metodo.replaceAll("_", " ") }}
                                </div>
                                <div class="mt-1 flex flex-wrap gap-1">
                                    <Tag v-if="data.condiciones_personalizadas" value="Condiciones ajustadas" severity="info" />
                                    <Tag
                                        :value="data.fiscalidad_estado === 'proyeccion' ? 'Con impuestos' : 'Anterior a impuestos'"
                                        :severity="data.fiscalidad_estado === 'proyeccion' ? 'success' : 'warn'"
                                    />
                                    <Tag v-if="!data.cat_disponible" value="CAT no disponible" severity="secondary" />
                                </div>
                            </template>
                        </Column>
                        <Column header="PDF original">
                            <template #body="{ data }">
                                <Tag :value="estadoMeta(data.documento?.estado).label" :severity="estadoMeta(data.documento?.estado).severity" />
                                <p v-if="data.documento?.estado === 'fallido' && data.documento?.error_mensaje" class="mt-1 max-w-xs text-xs text-red-600 dark:text-red-400">
                                    {{ data.documento.error_mensaje }}
                                </p>
                            </template>
                        </Column>
                        <Column header="Acciones">
                            <template #body="{ data }">
                                <div class="flex flex-wrap gap-1">
                                    <Link :href="route('cotizaciones.show', data.id)">
                                        <Button label="Consultar" icon="pi pi-eye" size="small" text />
                                    </Link>
                                    <Button
                                        v-if="data.documento?.view_url"
                                        label="Ver PDF"
                                        icon="pi pi-file-pdf"
                                        size="small"
                                        text
                                        @click="abrirVisor(data)"
                                    />
                                    <Button
                                        v-if="data.documento?.download_url"
                                        as="a"
                                        :href="data.documento.download_url"
                                        label="Descargar"
                                        icon="pi pi-download"
                                        size="small"
                                        text
                                    />
                                    <Button
                                        v-if="data.puede_reintentar"
                                        v-empresa-operacion="'documentar'"
                                        label="Reintentar"
                                        icon="pi pi-refresh"
                                        size="small"
                                        severity="warn"
                                        text
                                        :loading="reintentandoId === data.id"
                                        @click="reintentar(data)"
                                    />
                                </div>
                            </template>
                        </Column>
                    </DataTable>
                </div>

                <nav v-if="cotizaciones.last_page > 1" aria-label="Páginas de cotizaciones" class="flex flex-wrap items-center justify-between gap-3 text-sm">
                    <span>Mostrando {{ cotizaciones.from }}–{{ cotizaciones.to }} de {{ cotizaciones.total }}</span>
                    <div class="flex items-center gap-2">
                        <Button
                            label="Anterior"
                            icon="pi pi-chevron-left"
                            size="small"
                            severity="secondary"
                            :disabled="cotizaciones.current_page <= 1"
                            @click="consultar(cotizaciones.current_page - 1)"
                        />
                        <span>Página {{ cotizaciones.current_page }} de {{ cotizaciones.last_page }}</span>
                        <Button
                            label="Siguiente"
                            icon="pi pi-chevron-right"
                            icon-pos="right"
                            size="small"
                            severity="secondary"
                            :disabled="cotizaciones.current_page >= cotizaciones.last_page"
                            @click="consultar(cotizaciones.current_page + 1)"
                        />
                    </div>
                </nav>
            </div>

            <PrivateDocumentViewer
                v-model:visible="viewerVisible"
                :url="viewer.url"
                :download-url="viewer.downloadUrl"
                :name="viewer.name"
            />
        </template>
    </AppLayout>
</template>
