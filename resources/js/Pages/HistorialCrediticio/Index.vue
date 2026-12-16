<script setup>
import ConsultaSucursalFilter from "@/Components/ConsultaSucursalFilter.vue";
import { router, Link } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import PageHeader from "@/Components/PageHeader.vue";
import { reactive, ref, watch } from "vue";

const props = defineProps({
    cliente: { type: Object, default: null },
    consultas: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    puedeConsultar: Boolean,
    sucursales: Array,
    volverSolicitud: { type: Object, default: null },
});
const filters = reactive({
    scope: props.filters.scope ?? "current", sucursal_id: props.filters.sucursal_id ?? null, requiereSucursal: props.filters.requiereSucursal,
    buscar: props.filters.buscar ?? "",
    estado: props.filters.estado ?? null,
    por_pagina: Number(props.filters.por_pagina ?? 25),
});
watch(() => props.filters, value => Object.assign(filters, { scope: "current", sucursal_id: null, buscar: "", estado: null, por_pagina: 25, ...value }));
const loading = ref(false);
const estados = [
    { label: "Todas", value: null },
    { label: "Registrada como exitosa", value: "success" },
    { label: "Error", value: "error" },
    { label: "Pendiente", value: "pending" },
];
const nombre = (cliente) => [cliente?.primer_nombre, cliente?.apellido_paterno, cliente?.apellido_materno].filter(Boolean).join(" ");
const estado = (value) => estados.find((item) => item.value === value)?.label ?? "Sin clasificar";
const fecha = (value) => value ? new Intl.DateTimeFormat("es-MX", { dateStyle: "medium", timeStyle: "short" }).format(new Date(value)) : "Sin fecha";
function buscar(page = 1) {
    router.get(props.cliente ? route("clientes.historial-crediticio.show", props.cliente.id) : route("clientes.historial-crediticio.index"), {
        ...filters, page, ...(props.volverSolicitud ? { solicitud: props.volverSolicitud.id } : {}),
    }, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => { loading.value = true; },
        onFinish: () => { loading.value = false; },
    });
}
</script>

<template>
    <AppLayout title="Consultas SIC">
        <template #card-header>
            <PageHeader eyebrow="Operación · Clientes" title="Consultas SIC" :description="cliente ? nombre(cliente) : 'Historial de consultas y estado de cada registro.'">
                <template #actions>
                    <Link v-if="volverSolicitud" :href="volverSolicitud.url" class="text-primary underline">Volver a {{ volverSolicitud.folio }}</Link>
                    <Link v-if="cliente" :href="route('clientes.expediente.show', cliente.id)" class="text-primary underline">Volver al expediente</Link>
                    <Link v-if="cliente" :href="route('clientes.historial-crediticio.index')" class="text-primary underline">Todas las consultas</Link>
                    <Link v-if="puedeConsultar" :href="route('circulo-credito.create', cliente ? { cliente: cliente.id } : {})" class="k-action-link">Nueva consulta QA</Link>
                </template>
            </PageHeader>
        </template>
        <template #card-content>
            <div class="space-y-5 p-6">
                <Message severity="info" :closable="false">Las consultas QA se identifican en su detalle. Los registros heredados conservan procedencia no verificada y no acreditan por sí solos un requisito de aprobación.</Message>
                <ConsultaSucursalFilter :model-value="filters" :sucursales="sucursales" />
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="buscar()">
                    <div class="flex flex-col gap-1">
                        <label for="sic-buscar">Buscar cliente</label>
                        <InputText id="sic-buscar" v-model="filters.buscar" maxlength="100" />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="sic-estado">Estado registrado</label>
                        <Select input-id="sic-estado" aria-label="Estado registrado" v-model="filters.estado" :options="estados" option-label="label" option-value="value" />
                    </div>
                    <Button type="submit" label="Buscar" :loading="loading" />
                </form>
                <DataTable :value="consultas.data" :loading="loading" data-key="id" striped-rows scrollable>
                    <template #empty>No hay consultas con estos filtros. Revisa el expediente del cliente para preparar su autorización.</template>
                    <Column field="id" header="Consulta" />
                    <Column header="Resultado"><template #body="{ data }"><Link :href="route('consultas-sic.show', volverSolicitud ? { consulta: data.id, solicitud: volverSolicitud.id } : data.id)" :aria-label="`Ver consulta #${data.id}`" class="k-action-link whitespace-nowrap">Ver</Link></template></Column>
                    <Column header="Cliente">
                        <template #body="{ data }"><Link v-if="data.puede_ver_expediente" :href="route('clientes.historial-crediticio.show', data.cliente_id)" class="text-primary underline">{{ nombre(data.cliente) }}</Link><span v-else>{{ nombre(data.cliente) }}</span></template>
                    </Column>
                    <Column header="Sucursal original"><template #body="{ data }">{{ data.sucursal?.nombre ?? "Sin sucursal histórica" }}</template></Column>
                    <Column header="Proveedor"><template #body="{ data }">{{ data.sic?.nombre ?? "Sin proveedor" }}</template></Column>
                    <Column header="Procedencia"><template #body="{ data }">{{ data.escenario_clave ? (data.procedencia === "simulacion_interna" ? "Simulación interna QA" : "Escenario CDC sandbox") : (data.ambiente === "qa" ? "Sandbox QA" : "Histórico sin verificar") }}</template></Column>
                    <Column header="Servicio"><template #body="{ data }">{{ data.api?.nombre ?? "Sin servicio" }}</template></Column>
                    <Column header="Fecha"><template #body="{ data }">{{ fecha(data.fecha_consulta) }}</template></Column>
                    <Column header="Estado registrado"><template #body="{ data }">{{ estado(data.status) }}</template></Column>
                </DataTable>
                <Paginator :first="(consultas.current_page - 1) * consultas.per_page" :rows="consultas.per_page" :total-records="consultas.total" :rows-per-page-options="[10, 25, 50]" @page="(event) => { filters.por_pagina = event.rows; buscar(event.page + 1); }" />
            </div>
        </template>
    </AppLayout>
</template>
