<script setup>
import { Link, router } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import {
    DEFAULT_CHANNELS,
    DEFAULT_EVENTS,
    labelFromCatalog,
    resolveCatalogList,
} from "./communicationCatalogDefaults";
const props = defineProps({
    catalog: { type: Object, default: null },
    deliveries: Object,
    filters: Object,
    appliedFilters: Object,
    canReadTemplates: Boolean,
});
defineEmits(["filter"]);
const expandedRows = ref({});
watch(
    () => props.deliveries,
    () => {
        expandedRows.value = {};
    },
);
const channels = computed(() => [
    { label: "Todos", value: "" },
    ...resolveCatalogList(props.catalog?.channels, DEFAULT_CHANNELS),
]);
const events = computed(() => [
    { label: "Todos", value: "" },
    ...resolveCatalogList(props.catalog?.events, DEFAULT_EVENTS),
]);
const statuses = {
    prepared: "Preparado",
    queued: "En cola",
    sending: "En proceso",
    accepted: "Aceptado por proveedor",
    delivered: "Entregado",
    read: "Leído",
    failed: "Fallido",
    cancelled: "Cancelado",
    uncertain: "Resultado incierto",
};
const statusOptions = [
    { label: "Todos", value: "" },
    ...Object.entries(statuses).map(([value, label]) => ({ value, label })),
];
const reasons = {
    notification_template_changed:
        "Cancelado por cambio o retiro de plantilla.",
    notification_content_invalid: "Falta un dato requerido por la plantilla.",
    sms_content_invalid: "El texto o el teléfono no cumple los límites SMS.",
    sms_rate_limited: "Esperando disponibilidad del proveedor SMS.",
    sms_provider_replaced:
        "Aviso cancelado al cambiar el servicio de mensajes.",
    eligibility_changed:
        "El aviso dejó de cumplir los requisitos para enviarse.",
    provider_not_ready: "La conexión del canal está incompleta.",
    channel_disabled: "El canal fue desactivado.",
    consent_revoked: "La autorización del cliente fue revocada.",
    payment_reversed: "El pago de origen fue reversado.",
    settlement_reversed: "La liquidación de origen fue reversada.",
    contact_changed: "El contacto autorizado cambió.",
    sending_disabled: "Los envíos a clientes están desactivados en el sistema.",
    timing_changed:
        "El horario o límite de la regla impidió enviarlo en este momento.",
    interrupted:
        "El envío se interrumpió antes de recibir confirmación del proveedor.",
    queue_delayed: "La cola de envíos presentó retraso y se reprogramó.",
    rate_limited: "Esperando disponibilidad del proveedor para continuar.",
};
const label = (options, value) =>
    labelFromCatalog(options, value, "Dato histórico no disponible");
const date = (value) =>
    value ? new Date(value).toLocaleString("es-MX") : "Sin registro";
const severity = (status) =>
    ({
        failed: "danger",
        uncertain: "warn",
        delivered: "success",
        read: "success",
        accepted: "info",
    })[status] || "secondary";
const parseDay = (value) => (value ? new Date(`${value}T12:00:00`) : null);
function setDay(key, value) {
    props.filters[key] = value
        ? `${value.getFullYear()}-${String(value.getMonth() + 1).padStart(2, "0")}-${String(value.getDate()).padStart(2, "0")}`
        : "";
}
function paginate(event) {
    router.get(
        route("comunicaciones.index"),
        { ...props.appliedFilters, tab: "history", page: event.page + 1 },
        { preserveScroll: true },
    );
}
</script>

<template>
    <section class="space-y-5" aria-labelledby="history-title">
        <div>
            <h2 id="history-title" class="text-lg font-semibold">
                Qué ocurrió con cada aviso
            </h2>
            <p
                class="mt-1 max-w-2xl text-sm text-surface-500 dark:text-surface-400"
            >
                «Aceptado por proveedor» indica que recibió la solicitud. La
                entrega y la lectura necesitan una confirmación adicional.
            </p>
        </div>
        <form
            class="grid min-w-0 gap-4 sm:grid-cols-2 xl:grid-cols-4"
            @submit.prevent="$emit('filter')"
        >
            <div class="grid gap-2">
                <label for="history-channel">Canal</label
                ><Select
                    inputId="history-channel"
                    aria-label="Canal"
                    v-model="filters.channel"
                    placeholder="Todos"
                    :options="channels"
                    optionLabel="label"
                    optionValue="value"
                />
            </div>
            <div class="grid gap-2">
                <label for="history-event">Evento</label
                ><Select
                    inputId="history-event"
                    aria-label="Evento"
                    v-model="filters.event_type"
                    placeholder="Todos"
                    :options="events"
                    optionLabel="label"
                    optionValue="value"
                />
            </div>
            <div class="grid gap-2">
                <label for="history-status">Estado</label
                ><Select
                    inputId="history-status"
                    aria-label="Estado"
                    v-model="filters.status"
                    placeholder="Todos"
                    :options="statusOptions"
                    optionLabel="label"
                    optionValue="value"
                />
            </div>
            <div class="grid gap-2">
                <label for="history-client">Número de cliente</label
                ><InputNumber
                    inputId="history-client"
                    v-model="filters.cliente_id"
                    :min="1"
                    :useGrouping="false"
                />
            </div>
            <div class="grid gap-2">
                <label for="history-credit">Número de crédito</label
                ><InputNumber
                    inputId="history-credit"
                    v-model="filters.credito_id"
                    :min="1"
                    :useGrouping="false"
                />
            </div>
            <div class="grid gap-2">
                <label for="history-from">Desde</label
                ><DatePicker
                    inputId="history-from"
                    :modelValue="parseDay(filters.from)"
                    @update:modelValue="setDay('from', $event)"
                    dateFormat="dd/mm/yy"
                    showIcon
                    :manualInput="false"
                    showButtonBar
                />
            </div>
            <div class="grid gap-2">
                <label for="history-to">Hasta</label
                ><DatePicker
                    inputId="history-to"
                    :modelValue="parseDay(filters.to)"
                    @update:modelValue="setDay('to', $event)"
                    dateFormat="dd/mm/yy"
                    showIcon
                    :manualInput="false"
                    showButtonBar
                />
            </div>
            <Button type="submit" label="Filtrar historial" class="self-end" />
        </form>
        <DataTable
            :value="deliveries.data"
            v-model:expandedRows="expandedRows"
            dataKey="id"
            size="small"
            scrollable
            tableStyle="min-width: 40rem"
            class="hidden md:block"
        >
            <template #empty>Aún no hay avisos registrados en esta sucursal.</template>
            <Column expander style="width: 3rem" />
            <Column header="Fecha"
                ><template #body="{ data }">{{
                    date(data.created_at)
                }}</template></Column
            >
            <Column header="Cliente / crédito"
                ><template #body="{ data }"
                    >{{ data.cliente_id }} / {{ data.credito_id }}</template
                ></Column
            >
            <Column header="Evento / canal"
                ><template #body="{ data }"
                    >{{ label(events, data.event_type)
                    }}<span class="block text-xs text-surface-500">{{
                        label(channels, data.channel)
                    }}</span></template
                ></Column
            >
            <Column header="Estado"
                ><template #body="{ data }"
                    ><Tag
                        :value="
                            statuses[data.status] ||
                            'Estado histórico no disponible'
                        "
                        :severity="severity(data.status)" /></template
            ></Column>
            <template #expansion="{ data }">
                <dl class="grid gap-4 p-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="font-medium">Motivo</dt>
                        <dd>
                            {{
                                reasons[data.reason] ||
                                (data.reason
                                    ? "El aviso tiene un motivo histórico registrado."
                                    : "Sin motivo adicional")
                            }}
                        </dd>
                    </div>
                    <div>
                        <dt class="font-medium">Versión de plantilla</dt>
                        <dd v-if="data.notification_version">
                            V{{ data.notification_version.number }}
                            <Link
                                v-if="canReadTemplates"
                                :href="
                                    route('notificaciones.index', {
                                        plantilla_id:
                                            data.notification_version
                                                .notification_template_id,
                                        version_id:
                                            data.notification_version.id,
                                    })
                                "
                                class="text-primary underline"
                                >Consultar versión exacta</Link
                            >
                        </dd>
                        <dd v-else>
                            {{
                                data.channel === "whatsapp"
                                    ? data.template_version
                                        ? "V" + data.template_version
                                        : "Sin versión registrada"
                                    : "Sin referencia global en el registro original"
                            }}
                        </dd>
                    </div>
                    <div
                        v-for="[key, title] in [
                            ['attempted_at', 'Intentado'],
                            ['accepted_at', 'Aceptado'],
                            ['delivered_at', 'Entregado'],
                            ['read_at', 'Leído'],
                        ]"
                        :key="key"
                    >
                        <dt class="font-medium">{{ title }}</dt>
                        <dd>{{ date(data[key]) }}</dd>
                    </div>
                </dl>
                <Fieldset
                    legend="Detalles del registro"
                    toggleable
                    collapsed
                    ><dl class="grid gap-3 text-sm sm:grid-cols-2">
                        <div>
                            <dt>Proveedor</dt>
                            <dd>{{ data.provider || "Sin registro" }}</dd>
                        </div>
                        <div>
                            <dt>Referencia del proveedor</dt>
                            <dd class="break-all">
                                {{ data.provider_message_id || "Sin registro" }}
                            </dd>
                        </div>
                        <div>
                            <dt>Folio de seguimiento</dt>
                            <dd class="break-all">
                                {{
                                    data.provider_correlation_id ||
                                    "Sin registro"
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>Motivo original</dt>
                            <dd class="break-all">
                                {{ data.reason || "Sin registro" }}
                            </dd>
                        </div>
                    </dl></Fieldset
                >
            </template>
        </DataTable>
        <div
            class="divide-y divide-surface-200 dark:divide-surface-700 md:hidden"
        >
            <article
                v-for="item in deliveries.data"
                :key="item.id"
                class="space-y-2 py-4"
            >
                <div class="flex flex-wrap justify-between gap-2">
                    <strong>Cliente {{ item.cliente_id }}</strong
                    ><Tag
                        :value="
                            statuses[item.status] ||
                            'Estado histórico no disponible'
                        "
                        :severity="severity(item.status)"
                    />
                </div>
                <p class="text-sm">
                    {{ label(events, item.event_type) }} por
                    {{ label(channels, item.channel).toLowerCase() }}
                </p>
                <p class="text-xs text-surface-500">
                    Crédito {{ item.credito_id }} · {{ date(item.created_at) }}
                </p>
                <Fieldset legend="Ver intento" toggleable collapsed
                    ><p class="text-sm">
                        {{
                            reasons[item.reason] ||
                            (item.reason
                                    ? "El aviso tiene un motivo histórico registrado."
                                : "Sin motivo adicional")
                        }}
                    </p>
                    <p v-if="item.notification_version" class="mt-2 text-sm">
                        Versión {{ item.notification_version.number }}
                        <Link
                            v-if="canReadTemplates"
                            :href="
                                route('notificaciones.index', {
                                    plantilla_id:
                                        item.notification_version
                                            .notification_template_id,
                                    version_id: item.notification_version.id,
                                })
                            "
                            class="text-primary underline"
                            >Consultar versión exacta</Link
                        >
                    </p>
                    <p v-else class="mt-2 text-sm">
                        {{
                            item.channel === "whatsapp" && item.template_version
                                ? "Versión Meta " + item.template_version
                                : "Sin referencia global en el registro original"
                        }}
                    </p>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div
                            v-for="[key, title] in [
                                ['attempted_at', 'Intentado'],
                                ['accepted_at', 'Aceptado'],
                                ['delivered_at', 'Entregado'],
                                ['read_at', 'Leído'],
                            ]"
                            :key="key"
                        >
                            <dt class="font-medium">{{ title }}</dt>
                            <dd>{{ date(item[key]) }}</dd>
                        </div>
                        <div>
                            <dt class="font-medium">Detalles del registro</dt>
                            <dd class="break-all">
                                {{
                                    item.provider || "Sin proveedor registrado"
                                }}
                                ·
                                {{
                                    item.provider_message_id ||
                                    "Sin identificador"
                                }}
                                ·
                                {{
                                    item.provider_correlation_id ||
                                    "Sin folio de seguimiento"
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt class="font-medium">Motivo original</dt>
                            <dd class="break-all">{{ item.reason || "Sin registro" }}</dd>
                        </div>
                    </dl></Fieldset
                >
            </article>
            <p
                v-if="!deliveries.data.length"
                class="py-5 text-sm text-surface-500"
            >
                Aún no hay avisos registrados en esta sucursal.
            </p>
        </div>
        <Paginator
            v-if="deliveries.total > deliveries.per_page"
            :first="(deliveries.current_page - 1) * deliveries.per_page"
            :rows="deliveries.per_page"
            :totalRecords="deliveries.total"
            @page="paginate"
            aria-label="Páginas del historial"
        />
    </section>
</template>
