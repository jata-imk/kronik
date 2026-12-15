<script setup>
import axios from "axios";
import { computed, onBeforeUnmount, ref, watch } from "vue";
import {
    DEFAULT_CHANNELS,
    DEFAULT_PURPOSES,
    findCatalogItem,
    labelFromCatalog,
    resolveCatalogList,
} from "./communicationCatalogDefaults";
const props = defineProps({
    catalog: { type: Object, default: null },
    consents: Array,
    form: Object,
    canManage: Boolean,
    canGrant: Boolean,
    creating: Boolean,
    filterClientId: [Number, String],
    filterClient: Object,
});
defineEmits(["create", "cancel", "save", "revoke", "clear-filter"]);
const suggestions = ref([]);
const searching = ref(false);
const lookupError = ref("");
let request;
let revision = 0;
function cancelLookup() {
    revision++;
    request?.abort();
    request = null;
    searching.value = false;
    suggestions.value = [];
    lookupError.value = "";
}
async function searchClients(event) {
    cancelLookup();
    if (!props.canManage || !props.canGrant || !props.creating) return;
    const query = event.query.trim();
    if (
        typeof props.form.client !== "string" ||
        props.form.client.trim() !== query
    )
        return;
    if (query.length < 2 && !/^\d$/.test(query)) return;
    const current = revision;
    request = new AbortController();
    searching.value = true;
    try {
        const { data } = await axios.get(
            route("comunicaciones.consents.clients"),
            { params: { buscar: query }, signal: request.signal },
        );
        if (current === revision) suggestions.value = data;
    } catch (error) {
        if (current === revision && !axios.isCancel(error))
            lookupError.value =
                "No fue posible buscar clientes. Intenta de nuevo.";
    } finally {
        if (current === revision) searching.value = false;
    }
}
function updateClient(value) {
    cancelLookup();
    props.form.client = value;
}
watch(() => [props.creating, props.canManage, props.canGrant], cancelLookup);
onBeforeUnmount(cancelLookup);
const channels = computed(() =>
    resolveCatalogList(props.catalog?.channels, DEFAULT_CHANNELS),
);
const purposes = computed(() =>
    resolveCatalogList(props.catalog?.purposes, DEFAULT_PURPOSES),
);
const selectedPurposeDescription = computed(
    () =>
        findCatalogItem(purposes.value, props.form.purpose)?.description || "",
);
const states = {
    revoked: "Revocado",
    current: "Vigente",
    contact_changed: "Contacto cambiado; requiere nueva autorización",
};
const label = (options, value) => labelFromCatalog(options, value);
const date = (value) =>
    value ? new Date(value).toLocaleString("es-MX") : "Sin fecha registrada";
</script>

<template>
    <section class="space-y-5" aria-labelledby="consents-title">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="consents-title" class="text-lg font-semibold">
                    Autorizaciones de los clientes
                </h2>
                <p
                    class="mt-1 max-w-2xl text-sm text-surface-500 dark:text-surface-400"
                >
                    Tener un correo o un teléfono no significa que el cliente
                    haya autorizado los avisos.
                </p>
                <div v-if="filterClientId" class="mt-2 flex flex-wrap items-center gap-2">
                    <p class="text-sm">
                        Cliente filtrado: {{ filterClient?.label || `#${filterClientId}` }}
                    </p>
                    <Button
                        label="Ver todos los clientes de la sucursal"
                        size="small"
                        text
                        @click="$emit('clear-filter')"
                    />
                </div>
                <p v-else class="mt-2 text-sm">Mostrando la sucursal actual.</p>
            </div>
            <Button
                v-if="canGrant && !creating"
                label="Registrar consentimiento"
                icon="pi pi-plus"
                @click="$emit('create')"
            />
        </div>
        <form
            v-if="canGrant && creating"
            class="space-y-4 rounded-lg border border-surface-200 p-4 dark:border-surface-700"
            @submit.prevent="$emit('save')"
        >
            <h3 class="font-semibold">Registrar una autorización</h3>
            <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                <div class="grid min-w-0 gap-2">
                    <label for="consent-client">Cliente</label
                    ><AutoComplete
                        inputId="consent-client"
                        :modelValue="form.client"
                        @update:modelValue="updateClient"
                        :suggestions="suggestions"
                        optionLabel="label"
                        :minLength="1"
                        :loading="searching"
                        :invalid="!!form.errors.cliente_id"
                        @complete="searchClients"
                        placeholder="Nombre o número"
                    /><small
                        >Selecciona un resultado de la sucursal actual.</small
                    ><Message
                        v-if="lookupError"
                        severity="error"
                        :closable="false"
                        >{{ lookupError }}</Message
                    >
                </div>
                <div class="grid gap-2">
                    <label for="consent-channel">Canal autorizado</label
                    ><Select
                        inputId="consent-channel"
                        aria-label="Canal autorizado"
                        v-model="form.channel"
                        :options="channels"
                        optionLabel="label"
                        optionValue="value"
                        :invalid="!!form.errors.channel"
                    />
                </div>
                <div class="grid gap-2">
                    <label for="consent-purpose">Tipo de avisos</label
                    ><Select
                        inputId="consent-purpose"
                        aria-label="Tipo de avisos"
                        v-model="form.purpose"
                        :options="purposes"
                        optionLabel="label"
                        optionValue="value"
                        :invalid="!!form.errors.purpose"
                    /><small
                        v-if="selectedPurposeDescription"
                        class="text-surface-500 dark:text-surface-400"
                        >{{ selectedPurposeDescription }}</small
                    >
                </div>
                <div class="grid gap-2">
                    <label for="consent-source"
                        >Dónde se obtuvo la autorización</label
                    ><InputText
                        id="consent-source"
                        v-model="form.source"
                        :invalid="!!form.errors.source"
                        placeholder="Por ejemplo: documento firmado"
                    />
                </div>
                <div class="grid gap-2 sm:col-span-2">
                    <label for="consent-evidence"
                        >Referencia del comprobante</label
                    ><InputText
                        id="consent-evidence"
                        v-model="form.evidence_reference"
                        :invalid="!!form.errors.evidence_reference"
                    /><small
                        >Indica dónde consultar la evidencia protegida. No
                        pegues su contenido.</small
                    >
                </div>
            </div>
            <Message
                v-if="Object.keys(form.errors).length"
                severity="error"
                :closable="false"
                >{{ Object.values(form.errors).join(" ") }}</Message
            >
            <div class="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    label="Guardar consentimiento"
                    :loading="form.processing"
                /><Button
                    label="Cancelar"
                    type="button"
                    severity="secondary"
                    text
                    :disabled="form.processing"
                    @click="$emit('cancel')"
                />
            </div>
        </form>
        <DataTable
            :value="consents"
            size="small"
            class="hidden md:block"
            scrollable
            tableStyle="min-width: 40rem"
        >
            <template #empty
                >Aún no hay consentimientos en esta sucursal.</template
            >
            <Column field="cliente_id" header="Cliente" />
            <Column header="Canal"
                ><template #body="{ data }">{{
                    label(channels, data.channel)
                }}</template></Column
            >
            <Column header="Avisos"
                ><template #body="{ data }">{{
                    label(purposes, data.purpose)
                }}</template></Column
            >
            <Column header="Fecha"
                ><template #body="{ data }">{{
                    date(data.granted_at)
                }}</template></Column
            >
            <Column header="Estado"
                ><template #body="{ data }"
                    ><Tag
                        :value="
                            states[data.effective_status] ||
                            'Estado no disponible'
                        "
                        :severity="
                            data.effective_status === 'current'
                                ? 'success'
                                : 'secondary'
                        " /></template
            ></Column>
            <Column v-if="canManage && canGrant" header="Acción"
                ><template #body="{ data }"
                    ><Button
                        v-if="!data.revoked_at && data.can_revoke"
                        label="Revocar"
                        severity="danger"
                        text
                        size="small"
                        @click="$emit('revoke', data)" /></template
            ></Column>
        </DataTable>
        <ul
            class="divide-y divide-surface-200 dark:divide-surface-700 md:hidden"
            aria-label="Consentimientos de la sucursal"
        >
            <li v-for="item in consents" :key="item.id" class="space-y-2 py-4">
                <div class="flex flex-wrap justify-between gap-2">
                    <strong>Cliente {{ item.cliente_id }}</strong
                    ><Tag
                        :value="
                            states[item.effective_status] ||
                            'Estado no disponible'
                        "
                        :severity="
                            item.effective_status === 'current'
                                ? 'success'
                                : 'secondary'
                        "
                    />
                </div>
                <p class="text-sm">
                    {{ label(channels, item.channel) }} ·
                    {{ label(purposes, item.purpose) }}
                </p>
                <p class="text-xs text-surface-500">
                    {{ date(item.granted_at) }}
                </p>
                <Button
                    v-if="canManage && canGrant && item.can_revoke && !item.revoked_at"
                    label="Revocar"
                    severity="danger"
                    text
                    size="small"
                    @click="$emit('revoke', item)"
                />
            </li>
            <li v-if="!consents.length" class="py-5 text-sm text-surface-500">
                Aún no hay consentimientos en esta sucursal.
            </li>
        </ul>
    </section>
</template>
