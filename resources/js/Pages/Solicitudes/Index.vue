<script setup>
import ConsultaSucursalFilter from "@/Components/ConsultaSucursalFilter.vue";
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import PageHeader from "@/Components/PageHeader.vue";
import { computed, reactive, ref, watch } from "vue";
import { solicitudEstados } from "@/Utils/solicitudEstados";
import "../../../css/originacion.css";

const props = defineProps({ solicitudes: Object, sucursales: Array, filters: Object, miTrabajo: Boolean, puedeCrear: Boolean, bandeja: String, rutaBandeja: String, cliente: { type: Object, default: null } });
function filtrosServidor(value) {
    return {
        scope: "current", buscar: "", estado: null, orden: "recientes", ...value,
        sucursal_id: value.sucursal_id ? Number(value.sucursal_id) : null,
        por_pagina: Number(value.por_pagina ?? 25),
    };
}
const filters = reactive(filtrosServidor(props.filters));
watch(() => props.filters, value => Object.assign(filters, filtrosServidor(value)));
const loading = ref(false);
const estados = [{ label: "Todos", value: null }, ...Object.entries(solicitudEstados).map(([value, { label }]) => ({ label, value }))];
const titulo = computed(() => props.bandeja ?? (props.cliente ? `Solicitudes de ${props.cliente.nombre}` : props.miTrabajo ? "Mi trabajo" : "Solicitudes"));
// Without an active branch the server does not search; never present that as an empty client.
const vacio = computed(() => {
    if (props.cliente && filters.requiereSucursal && filters.scope === "current") {
        return { titulo: "Selecciona una sucursal activa", detalle: "Elige una sucursal autorizada para consultar las solicitudes de este cliente." };
    }
    return props.cliente
        ? { titulo: "Este cliente no tiene solicitudes con estos filtros", detalle: "Prueba otro estado o elige otra sucursal." }
        : { titulo: "Sin solicitudes con estos filtros", detalle: "Prueba otro estado o crea una nueva solicitud." };
});
const descripcion = computed(() => props.cliente ? `Solo solicitudes del cliente #${props.cliente.id}, dentro del alcance de sucursal consultado.` : props.miTrabajo ? "Solicitudes bajo tu responsabilidad." : "Seguimiento desde la captura hasta la formalización.");
// The client-scoped tray keeps its exact ID in the route on every filter, sort and page change.
function buscar(page = 1) {
    router.get(route(props.rutaBandeja ?? (props.miTrabajo ? "solicitudes.trabajo" : "solicitudes.index"), props.cliente ? { cliente: props.cliente.id } : undefined), { ...filters, page }, {
        preserveState: true, preserveScroll: true,
        onStart: () => { loading.value = true; }, onFinish: () => { loading.value = false; },
    });
}
</script>

<template>
    <AppLayout :title="titulo">
        <template #card-header>
            <PageHeader eyebrow="Operación · Originación" :title="titulo" :description="descripcion">
                <template #actions>
                    <template v-if="cliente">
                        <Link :href="route('clientes.show', cliente.id)" class="text-primary underline">Volver al cliente</Link>
                        <Link :href="route('solicitudes.index')" class="text-primary underline">Todas las solicitudes</Link>
                    </template>
                    <Link v-else :href="route(miTrabajo ? 'solicitudes.index' : 'solicitudes.trabajo')" class="text-primary underline">{{ miTrabajo ? "Todas las solicitudes" : "Mis pendientes" }}</Link>
                    <Link v-if="puedeCrear" :href="cliente ? route('solicitudes.create', { cliente_id: cliente.id }) : route('solicitudes.create')" class="k-action-link"><i class="pi pi-plus" aria-hidden="true" />Nueva solicitud</Link>
                </template>
            </PageHeader>
        </template>
        <template #card-content>
            <div class="originacion-content space-y-5 p-4 md:p-6">
                <Message v-if="bandeja" severity="info" :closable="false">Abre la solicitud para registrar tu dictamen sobre la revisión actual. Esta bandeja no sustituye la política de aprobación ni acredita cumplimiento legal por sí sola.</Message>
                <p v-if="cliente">Las búsquedas, el orden y la paginación conservan este cliente. Selecciona una sucursal para consultar sus solicitudes.</p>
                <p v-else>{{ miTrabajo ? "Pendientes bajo tu responsabilidad. Las solicitudes cerradas se consultan con el filtro de estado." : "Captura, revisión, devoluciones y resolución. Aprobar exige políticas y habilitación explícitas; no permite desembolsar." }}</p>
                <div v-if="cliente" class="flex flex-col gap-1">
                    <label for="consulta-sucursal">Sucursal consultada</label>
                    <Select input-id="consulta-sucursal" v-model="filters.sucursal_id" :options="sucursales"
                        option-label="nombre" option-value="id" placeholder="Selecciona una sucursal"
                        @change="filters.scope = 'all'" />
                </div>
                <ConsultaSucursalFilter v-else :model-value="filters" :sucursales="sucursales" />
                <form class="flex flex-wrap items-end gap-3" @submit.prevent="buscar()">
                    <div class="flex flex-col gap-1"><label for="buscar">Cliente</label><InputText id="buscar" v-model="filters.buscar" maxlength="100" /></div>
                    <div class="flex flex-col gap-1"><label for="estado">Estado</label><Select input-id="estado" aria-label="Estado" v-model="filters.estado" :options="estados" option-label="label" option-value="value" /></div>
                    <div class="flex flex-col gap-1"><label for="orden">Orden</label><Select input-id="orden" aria-label="Orden" v-model="filters.orden" :options="[{ label: 'Más recientes', value: 'recientes' }, { label: 'Más antiguas', value: 'antiguas' }]" option-label="label" option-value="value" /></div>
                    <Button type="submit" label="Buscar" :loading="loading" />
                </form>
                <div class="k-mobile-records" aria-label="Solicitudes">
                    <div v-if="!solicitudes.data.length" class="k-empty k-surface"><i class="pi pi-folder-open" aria-hidden="true" /><strong>{{ vacio.titulo }}</strong><span>{{ vacio.detalle }}</span></div>
                    <article v-for="solicitud in solicitudes.data" :key="solicitud.id" class="k-surface k-record-card"><div><p class="k-eyebrow">{{ solicitud.folio ?? `SOL-${solicitud.id}` }}</p><h2 class="font-semibold">{{ solicitud.cliente?.razon_social || solicitud.persona?.nombre || [solicitud.cliente?.primer_nombre, solicitud.cliente?.apellido_paterno].filter(Boolean).join(" ") }}</h2></div><p class="text-sm">{{ solicitudEstados[solicitud.estado]?.label }} · {{ solicitud.sucursal?.nombre ?? 'Sin sucursal' }}</p><p class="text-sm text-surface-500">{{ solicitudEstados[solicitud.estado]?.siguiente }}</p><Link :href="route('solicitudes.show', solicitud.id)" class="k-action-link">Abrir solicitud <i class="pi pi-arrow-right" aria-hidden="true" /></Link></article>
                </div>
                <DataTable class="k-desktop-records" :value="solicitudes.data" :loading="loading" striped-rows scrollable data-key="id">
                    <template #empty>{{ cliente ? `${vacio.titulo}. ${vacio.detalle}` : "No hay solicitudes con estos filtros. Puedes crear una o consultar todas las solicitudes." }}</template>
                    <Column header="Solicitud"><template #body="{ data }"><Link :href="route('solicitudes.show', data.id)" class="text-primary underline">{{ data.folio ?? `SOL-${data.id}` }}</Link></template></Column>
                    <Column header="Cliente"><template #body="{ data }">{{ data.cliente?.razon_social || data.persona?.nombre || [data.cliente?.primer_nombre, data.cliente?.apellido_paterno].filter(Boolean).join(" ") }}</template></Column>
                    <Column header="Estado"><template #body="{ data }">{{ solicitudEstados[data.estado]?.label }}</template></Column>
                    <Column field="responsable.name" header="Responsable" />
                    <Column field="sucursal.nombre" header="Sucursal" />
                    <Column header="Siguiente paso"><template #body="{ data }">{{ solicitudEstados[data.estado]?.siguiente }}</template></Column>
                </DataTable>
                <Paginator :first="(solicitudes.current_page - 1) * solicitudes.per_page" :rows="solicitudes.per_page" :total-records="solicitudes.total" :rows-per-page-options="[10, 25, 50]" @page="(event) => { filters.por_pagina = event.rows; buscar(event.page + 1); }" />
            </div>
        </template>
    </AppLayout>
</template>
