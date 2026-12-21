<script setup>
import TruncatedText from "@/Components/DataTable/TruncatedText.vue";
import { router } from "@inertiajs/vue3";
import { FilterMatchMode } from "@primevue/core/api";
import { useToast } from "primevue/usetoast";
import { computed, ref, watch } from "vue";

// Props para recibir los datos del controlador
const props = defineProps({
    clientes: {
        type: Object,
        default: () => ({ data: [] }),
    },
    can: {
        type: Object,
        default: () => ({}),
    },
    filters: { type: Object, default: () => ({ scope: "current" }) },
    sucursales: { type: Array, default: () => [] },
    view: { type: String, default: "clientes" },
});

const toast = useToast();
const clientes = computed(() => props.clientes.data);
const buscarServidor = ref(props.filters.buscar ?? "");
const pendiente = ref(props.filters.pendiente ?? "");
const inactivos = ref(Number(props.filters.inactivos)===1);
const orden = ref(props.filters.orden ?? "id");
const direccion = ref(props.filters.direccion ?? "asc");
const porPagina = ref(props.clientes.per_page ?? 25);
function consultar(page = 1) {
    router.get(route(props.view === "expedientes" ? "clientes.expedientes.index" : "clientes.index"), { pendiente:pendiente.value||undefined, inactivos:pendiente.value?Number(inactivos.value):undefined, scope: scope.value, sucursal_id: scope.value === "all" ? props.filters.sucursal_id : undefined, buscar: buscarServidor.value, columnas: JSON.stringify(Object.fromEntries(Object.entries(filters.value).map(([key, value]) => [key, value.value]))), orden: orden.value, direccion: direccion.value, page, por_pagina: porPagina.value }, { preserveState: true });
}

const loading = ref(false);
const deleteProcessing = ref(false);
const deleteDialog = ref(false);
const importDialog = ref(false);
const clienteSeleccionado = ref(null);
const transferDialog = ref(false);
const targetSucursalId = ref(null);
const transferProcessing = ref(false);
const scope = ref(props.filters.scope ?? "current");
const expedienteBuscar = ref("");
const mobileBuscar = ref("");
const clientesMobile = clientes;
const expedientesFiltrados = clientes;

watch(
    () => props.filters.scope,
    (value) => {
        scope.value = value ?? "current";
    },
);

// Inicialización de filtros
const filters = ref({
    global: { value: props.filters.buscar ?? null, matchMode: FilterMatchMode.CONTAINS },
    id: { value: null, matchMode: FilterMatchMode.EQUALS },
    nombre_completo: { value: null, matchMode: FilterMatchMode.CONTAINS },
    email: { value: null, matchMode: FilterMatchMode.CONTAINS },
    telefono: { value: null, matchMode: FilterMatchMode.CONTAINS },
    "pais_nacimiento.nombre_es": {
        value: null,
        matchMode: FilterMatchMode.CONTAINS,
    },
    sexo: { value: null, matchMode: FilterMatchMode.EQUALS },
    "datos_fiscales.rfc": { value: null, matchMode: FilterMatchMode.CONTAINS },
    "sucursal.nombre": { value: null, matchMode: FilterMatchMode.CONTAINS },
});

const recibidos = JSON.parse(props.filters.columnas ?? "{}");
for (const [key, value] of Object.entries(recibidos)) {
    if (filters.value[key]) filters.value[key].value = value;
}

watch(() => props.filters, value => {
    pendiente.value = value.pendiente ?? "";
    inactivos.value = Number(value.inactivos) === 1;
    buscarServidor.value = value.buscar ?? "";
    orden.value = value.orden ?? "id";
    direccion.value = value.direccion ?? "asc";
    porPagina.value = props.clientes.per_page ?? 25;
    const columns = JSON.parse(value.columnas ?? "{}");
    for (const key of Object.keys(filters.value)) filters.value[key].value = columns[key] ?? null;
});

/**
 * Copia el texto proporcionado al portapapeles.
 * @param {string} text - El texto que se copiará al portapapeles.
 */
function copyToClipboard(text) {
    if (!navigator.clipboard) {
        toast.add({
            severity: "error",
            summary: "Error",
            detail: "El portapapeles no está disponible en este navegador.",
            life: 3000,
        });
        return;
    }

    navigator.clipboard
        .writeText(text)
        .then(() => {
            toast.add({
                severity: "success",
                summary: "Éxito",
                detail: "Texto copiado al portapapeles",
                life: 3000,
            });
        })
        .catch((err) => {
            toast.add({
                severity: "error",
                summary: "Error",
                detail: `No se pudo copiar el texto: ${err.message}`,
                life: 3000,
            });
        });
}

const loadClientes = async () => {
    loading.value = true;
    try {
        router.reload({
            only: ["clientes"],
        });
    } catch (error) {
        toast.add({
            severity: "error",
            summary: "Error",
            detail: "No se pudieron cargar los clientes",
            life: 3000,
        });
    } finally {
        loading.value = false;
    }
};

const navigateToCreate = () => {
    router.visit(route("clientes.create"));
};

const editCliente = (id) => {
    router.visit(`/clientes/${id}/edit`);
};

const viewCliente = (id) => {
    router.visit(`/clientes/${id}`);
};

const viewExpediente = (id) => {
    router.visit(route("clientes.expediente.show", id));
};

const confirmDelete = (cliente) => {
    clienteSeleccionado.value = cliente;
    deleteDialog.value = true;
};

const changeScope = (nextScope) => {
    if (!nextScope) return;
    const previous = props.filters.scope ?? "current";
    // Refleja la selección de inmediato mientras Inertia actualiza los datos.
    // Si la visita falla, el filtro recibido del servidor vuelve a sincronizarla.
    scope.value = nextScope;
    router.get(
        route(props.view === "expedientes" ? "clientes.expedientes.index" : "clientes.index"),
        { scope: nextScope },
        {
            preserveState: true,
            replace: true,
            onError: () => {
                scope.value = previous;
            },
        },
    );
};

const openTransfer = (cliente) => {
    clienteSeleccionado.value = cliente;
    targetSucursalId.value = null;
    transferDialog.value = true;
};

const transferCliente = () => {
    transferProcessing.value = true;
    router.patch(
        route("clientes.sucursal.transfer", clienteSeleccionado.value.id),
        { sucursal_id: targetSucursalId.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                transferDialog.value = false;
                toast.add({
                    severity: "success",
                    summary: "Cliente trasladado",
                    life: 3000,
                });
            },
            onFinish: () => {
                transferProcessing.value = false;
            },
        },
    );
};

const deleteCliente = () => {
    deleteProcessing.value = true;
    router.delete(route("clientes.destroy", clienteSeleccionado.value.id), {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            toast.add({
                severity: "success",
                summary: "Éxito",
                detail: "Cliente eliminado correctamente",
                life: 3000,
            });
            deleteDialog.value = false;
        },
        onError: (errors) => {
            toast.add({
                severity: "error",
                summary: "No se pudo eliminar el cliente",
                detail: errors.cliente ?? "Verifique sus permisos e intente nuevamente.",
                life: 4000,
            });
        },
        onFinish: () => {
            deleteProcessing.value = false;
        },
    });
};

const showImportDialog = () => {
    importDialog.value = true;
};

const onImportSuccess = () => {
    toast.add({
        severity: "success",
        summary: "Éxito",
        detail: "Clientes importados correctamente",
        life: 3000,
    });
    importDialog.value = false;
    loadClientes();
};

const onImportError = () => {
    toast.add({
        severity: "error",
        summary: "Error",
        detail: "No se pudieron importar los clientes",
        life: 3000,
    });
};

const exportData = async () => {
    try {
        const response = await fetch("/api/clientes/exportar", {
            method: "GET",
        });

        if (response.ok) {
            // Crear un enlace para descargar el archivo
            const blob = await response.blob();
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement("a");
            a.href = url;
            a.download = `clientes-${new Date().toISOString().split("T")[0]}.xlsx`;
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            a.remove();

            toast.add({
                severity: "success",
                summary: "Éxito",
                detail: "Archivo de clientes exportado correctamente",
                life: 3000,
            });
        } else {
            throw new Error("Error al exportar clientes");
        }
    } catch (error) {
        toast.add({
            severity: "error",
            summary: "Error",
            detail: "No se pudieron exportar los clientes",
            life: 3000,
        });
    }
};
</script>

<template>
    <div class="card !p-0">
        <div class="flex flex-wrap items-center gap-3 p-3">
            <label class="grid gap-1 min-w-0">Pendientes del expediente
                <select class="k-surface rounded-lg p-2" v-model="pendiente" @change="consultar()">
                    <option value="">Todos</option><option value="faltante">Documento obligatorio faltante</option><option value="vence">Próximo a vencer</option>
                    <option value="vencido">Documento vencido</option><option value="revision">Pendiente de revisión</option><option value="rechazado">Rechazado</option>
                    <option value="desconocido">Vigencia por confirmar</option><option value="perfil">Revisión económica próxima o pendiente</option>
                </select>
            </label>
            <label v-if="pendiente && props.filters.verOperaciones"><input type="checkbox" v-model="inactivos" @change="consultar()"> Incluir expedientes sin solicitudes abiertas ni créditos activos</label>
        </div>
        <div class="flex flex-wrap gap-4 justify-content-between align-items-center mb-4">
            <div class="w-full flex flex-wrap gap-2">
                <Button v-if="can.create && view !== 'expedientes'" label="Nuevo cliente" icon="pi pi-plus" @click="navigateToCreate" />


                <SelectButton
                    :model-value="scope"
                    :options="[{ label: 'Sucursal actual', value: 'current' }, { label: 'Todas', value: 'all' }]"
                    option-label="label"
                    option-value="value"
                    @update:model-value="changeScope"
                />
            </div>
        </div>

        <form class="mb-4 flex gap-3" @submit.prevent="consultar()"><InputText v-model="buscarServidor" aria-label="Buscar clientes" placeholder="Buscar clientes" /><Button type="submit" label="Buscar" /></form>
        <Paginator :first="(props.clientes.current_page - 1) * props.clientes.per_page" :rows="props.clientes.per_page" :total-records="props.clientes.total" :rows-per-page-options="[10, 25, 50]" @page="e => { porPagina = e.rows; consultar(e.page + 1); }" />
        <section v-if="view === 'expedientes'" aria-label="Expedientes de clientes">
            <label for="expediente-buscar" class="block mb-2 font-semibold">Buscar expediente</label>

            <div v-if="expedientesFiltrados.length" class="k-expediente-list">
                <article v-for="cliente in expedientesFiltrados" :key="cliente.id" class="k-surface k-expediente-row">
                    <span class="k-expediente-avatar" aria-hidden="true">{{ cliente.datos_fiscales?.tipo_persona === "moral" ? cliente.nombre_completo?.slice(0, 2) : (cliente.primer_nombre?.[0] ?? "") + (cliente.apellido_paterno?.[0] ?? "") }}</span>
                    <div class="min-w-0 flex-1"><p class="font-semibold truncate">{{ cliente.nombre_completo }}</p><p class="text-sm text-surface-500">Cliente #{{ cliente.id }} · {{ cliente.sucursal?.nombre ?? 'Sin sucursal' }}</p></div>
                    <Button label="Abrir expediente" icon="pi pi-arrow-right" icon-pos="right" @click="viewExpediente(cliente.id)" />
                </article>
            </div>
            <div v-else class="k-empty k-surface"><i class="pi pi-folder-open" aria-hidden="true" /><strong>Sin expedientes para mostrar</strong><span>Prueba otro término o cambia el filtro de sucursal.</span></div>
        </section>

        <section v-if="view !== 'expedientes'" class="k-mobile-client-list" aria-label="Clientes">
            <label for="clientes-mobile-buscar" class="block mb-2 font-semibold">Buscar cliente</label>

            <div v-if="clientesMobile.length" class="k-expediente-list">
                <article v-for="cliente in clientesMobile" :key="cliente.id" class="k-surface k-client-card">
                    <div class="flex gap-3 items-center min-w-0"><span class="k-expediente-avatar" aria-hidden="true">{{ cliente.datos_fiscales?.tipo_persona === "moral" ? cliente.nombre_completo?.slice(0, 2) : (cliente.primer_nombre?.[0] ?? "") + (cliente.apellido_paterno?.[0] ?? "") }}</span><div class="min-w-0"><p class="font-semibold truncate">{{ cliente.nombre_completo }}</p><p class="text-sm text-surface-500">Cliente #{{ cliente.id }} · {{ cliente.sucursal?.nombre ?? 'Sin sucursal' }}</p></div></div>
                    <p v-if="cliente.email" class="text-sm truncate">{{ cliente.email }}</p>
                    <div class="flex flex-wrap gap-2"><Button label="Expediente" icon="pi pi-folder-open" size="small" @click="viewExpediente(cliente.id)" /><Button label="Ver" icon="pi pi-eye" severity="secondary" outlined size="small" @click="viewCliente(cliente.id)" /><Button v-if="cliente.can_update" label="Editar" icon="pi pi-pencil" severity="secondary" outlined size="small" @click="editCliente(cliente.id)" /></div>
                </article>
            </div>
            <div v-else class="k-empty k-surface"><i class="pi pi-users" aria-hidden="true" /><strong>Sin clientes para mostrar</strong><span>Prueba otro término o cambia el filtro de sucursal.</span></div>
        </section>

        <DataTable v-if="view !== 'expedientes'" class="k-desktop-client-table p-datatable-sm"
            :value="clientes"
            :sort-field="orden" :sort-order="direccion === 'desc' ? -1 : 1"
            lazy @filter="consultar()" @sort="e => { orden = e.sortField; direccion = e.sortOrder === -1 ? 'desc' : 'asc'; consultar(); }"
            v-model:filters="filters"
            filter-display="row"
            :global-filter-fields="[
                'id', 'nombre_completo', 'email', 'telefono',
                'pais_nacimiento.nombre_es', 'sexo', 'datos_fiscales.rfc', 'sucursal.nombre'
            ]"
            :paginator="false"
            :rows="10"
            :loading="loading"
            paginator-template="FirstPageLink PrevPageLink PageLinks NextPageLink LastPageLink CurrentPageReport RowsPerPageDropdown"
            @rows-per-page-options="[10, 25, 50]"
            current-page-report-template="Mostrando {first} a {last} de {totalRecords} clientes"
            responsive-layout="scroll"
            :scrollable="true"
            scroll-height="73vh"
            striped-rows :row-hover="true">
            <template #header>
                <div class="flex justify-end mb-4">
                    <span class="p-input-icon-left">
                        <i class="pi pi-search mr-2" />
                        <InputText v-model="filters['global'].value" placeholder="Buscar en todos los campos" />
                    </span>
                </div>
            </template>

            <Column field="id" header="ID" :show-filter-menu="false" :pt="{
                columnheadercontent: { class: 'justify-center' },
                bodycell: { class: '!text-center' },
                filterElementContainer: { class: '!w-[7vw] !max-w-[100px]' },
            }" sortable>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" @input="filterCallback()" class="p-column-filter w-full" />
                </template>
            </Column>

            <Column field="nombre_completo" header="Nombre" sortable>
                <template #body="{ data }">
                    <div class="flex max-w-80 min-w-0 items-center gap-2 whitespace-nowrap">
                        <TruncatedText class="min-w-0 flex-1" :value="data.nombre_completo" max-width="18rem" />
                        <span
                            v-if="data.relaciones_count"
                            class="relationship-count"
                            :aria-label="`${data.relaciones_count} relación${data.relaciones_count === 1 ? '' : 'es'}`"
                        >
                            <i class="pi pi-link" aria-hidden="true" />
                            <span>{{ data.relaciones_count }}</span>
                        </span>
                    </div>
                </template>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" @input="filterCallback()" class="p-column-filter"
                        placeholder="Buscar por nombre" />
                </template>
            </Column>

            <Column field="email" header="Email" sortable>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" @input="filterCallback()" class="p-column-filter"
                        placeholder="Buscar por email" />
                </template>

                <template #body="{ data }">
                    <Chip class="flex items-center !px-2 !py-1 !bg-primary-100 !text-gray-900 dark:!bg-primary-800 dark:!text-gray-200">
                        <Button icon="pi pi-clipboard" @click="copyToClipboard(data.email)" size="small" rounded />
                        <p class="font-semibold text-sm max-w-[250px] truncate">{{ data.email }}</p>
                    </Chip>
                </template>
            </Column>

            <Column field="telefono" header="Teléfono" sortable>
                <template #body="{ data }">
                    <Tag v-if="data.telefono_codigo_pais" severity="success" rounded class="font-mono" >
                        +{{ String(data.telefono_codigo_pais).replace(/^\+/, "") }}
                    </Tag>
                    <span class="ml-2 font-semibold font-mono">{{ data.telefono.replaceAll(' ', '') }}</span>
                </template>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" @input="filterCallback()" class="p-column-filter"
                        placeholder="Buscar por teléfono" />
                </template>
            </Column>

            <Column field="pais_nacimiento.nombre_es" header="País" sortable>
                <template #body="{ data }">
                    <div class="flex max-w-56 min-w-0 items-center gap-2 whitespace-nowrap">
                        <span v-twemoji class="shrink-0">{{ data.pais_nacimiento?.emoji }}</span>
                        <TruncatedText class="min-w-0" :value="data.pais_nacimiento?.nombre_es" max-width="11rem" />
                    </div>
                </template>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" @input="filterCallback()" class="p-column-filter"
                        placeholder="Buscar por país" />
                </template>
            </Column>

            <Column field="datos_fiscales.rfc" header="RFC" sortable>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" @input="filterCallback()" class="p-column-filter"
                        placeholder="Buscar por RFC" />
                </template>
            </Column>

            <Column field="sucursal.nombre" header="Sucursal" sortable>
                <template #body="{ data }">
                    <Tag
                        :value="data.sucursal?.nombre ?? 'Sin asignar'"
                        severity="secondary"
                        class="max-w-40 whitespace-nowrap"
                        :pt="{ label: { class: 'block truncate' } }"
                    />
                </template>
                <template #filter="{ filterModel, filterCallback }">
                    <InputText v-model="filterModel.value" type="text" class="p-column-filter" placeholder="Buscar por sucursal" @input="filterCallback()" />
                </template>
            </Column>

            <Column field="sexo" header="Sexo" sortable>
                <template #body="{ data }">
                    <Tag :severity="data.sexo === 'masculino' ? 'info' : 'success'">
                        {{ data.sexo === 'masculino' ? 'Masculino' : 'Femenino' }}
                    </Tag>
                </template>
                <template #filter="{ filterModel, filterCallback }">
                    <Select v-model="filterModel.value" @change="filterCallback()"
                        :options="['masculino', 'femenino']" placeholder="Seleccionar sexo" class="p-column-filter"
                        :showClear="true" />
                </template>
            </Column>

            <Column header="Acciones" :exportable="false" :frozen="true" align-frozen="right">
                <template #body="{ data }">
                    <div class="flex gap-2">
                        <Button v-tooltip.top="'Abrir expediente'" :aria-label="`Abrir expediente de ${data.nombre_completo}`" icon="pi pi-folder-open" rounded size="small"
                            @click="viewExpediente(data.id)" />
                        <Button v-tooltip.top="'Ver cliente'" :aria-label="`Ver ${data.nombre_completo}`" icon="pi pi-eye" rounded outlined severity="secondary" size="small"
                            @click="viewCliente(data.id)" />
                        <Button v-if="data.can_update" v-tooltip.top="'Editar cliente'" :aria-label="`Editar ${data.nombre_completo}`" icon="pi pi-pencil" rounded outlined severity="secondary" size="small"
                            @click="editCliente(data.id)" />
                        <Button v-if="data.can_transfer" v-tooltip.top="'Trasladar cliente'" :aria-label="`Trasladar ${data.nombre_completo}`" icon="pi pi-arrow-right-arrow-left" text
                            @click="openTransfer(data)" />
                        <Button v-if="data.can_delete" v-tooltip.top="'Eliminar cliente'" :aria-label="`Eliminar ${data.nombre_completo}`" icon="pi pi-trash" rounded outlined severity="danger" size="small"
                            @click="confirmDelete(data)" />
                    </div>
                </template>
            </Column>
        </DataTable>

        <!-- Diálogo de confirmación para eliminar -->
        <Dialog v-model:visible="deleteDialog" header="Confirmar" :style="{ width: '450px' }" :modal="true">
            <div class="confirmation-content">
                <i class="pi pi-exclamation-triangle mr-3" style="font-size: 2rem" />
                <span v-if="clienteSeleccionado">¿Está seguro que desea eliminar a <b>{{
                        clienteSeleccionado.nombre_completo }}</b>?</span>
            </div>
            <template #footer>
                <Button label="No" icon="pi pi-times" class="p-button-text" @click="deleteDialog = false" />
                <Button label="Sí" icon="pi pi-check" class="p-button-danger" :loading="deleteProcessing" :disabled="deleteProcessing" @click="deleteCliente" />
            </template>
        </Dialog>

        <Dialog v-model:visible="transferDialog" header="Trasladar cliente" :style="{ width: '420px' }" modal>
            <div class="flex flex-col gap-3">
                <p>Selecciona la nueva sucursal responsable de <strong>{{ clienteSeleccionado?.nombre_completo }}</strong>.</p>
                <Select v-model="targetSucursalId" :options="sucursales" option-label="nombre" option-value="id" placeholder="Sucursal de destino" fluid />
            </div>
            <template #footer>
                <Button label="Cancelar" text @click="transferDialog = false" />
                <Button label="Trasladar" :disabled="!targetSucursalId" :loading="transferProcessing" @click="transferCliente" />
            </template>
        </Dialog>

        <!-- Diálogo para importación -->
        <Dialog v-model:visible="importDialog" header="Importar Clientes" :style="{ width: '30vw' }" :modal="true">
            <div class="flex flex-column gap-3">
                <div class="flex align-items-center gap-2">
                    <i class="pi pi-info-circle text-blue-500" style="font-size: 1.5rem"></i>
                    <p>Sube un archivo CSV o Excel con los datos de los clientes.</p>
                </div>
                <FileUpload mode="basic" name="clientes" url="/api/clientes/importar" accept=".csv,.xlsx" :auto="true"
                    choose-label="Seleccionar Archivo" @upload="onImportSuccess" @error="onImportError" />
            </div>
            <template #footer>
                <Button label="Cerrar" icon="pi pi-times" class="p-button-text" @click="importDialog = false" />
                <a href="/api/clientes/plantilla" target="_blank">
                    <Button label="Descargar Plantilla" icon="pi pi-file" class="p-button-info" />
                </a>
            </template>
        </Dialog>
    </div>
</template>

<style scoped>
.relationship-count {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    gap: 0.3rem;
    min-width: 2rem;
    padding: 0.2rem 0.45rem;
    color: var(--p-primary-700);
    font-size: 0.75rem;
    font-weight: 600;
    line-height: 1;
    background: var(--p-primary-50);
    border: 1px solid var(--p-primary-200);
    border-radius: 999px;
}

.relationship-count .pi {
    font-size: 0.7rem;
}

:global(.app-dark) .relationship-count {
    color: var(--p-primary-200);
    background: color-mix(in srgb, var(--p-primary-900) 55%, transparent);
    border-color: var(--p-primary-700);
}
</style>
