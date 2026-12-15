<script setup>
import PlainTextTemplateEditor from "@/Components/Templates/PlainTextTemplateEditor.vue";
import { Link } from "@inertiajs/vue3";
import { computed } from "vue";
import {
    DEFAULT_CHANNELS,
    DEFAULT_EVENTS,
    findCatalogItem,
    findEventVariables,
    formatVariableTokens,
    labelFromCatalog,
    resolveCatalogList,
} from "./communicationCatalogDefaults";

const props = defineProps({
    catalog: { type: Object, default: null },
    rules: Array,
    form: Object,
    defaults: Object,
    templates: Array,
    selectedEvent: String,
    selectedChannel: String,
    selectionRevision: Number,
    editing: Boolean,
    canManage: Boolean,
    canReadTemplates: Boolean,
});
defineEmits(["select", "edit", "cancel", "save", "toggle"]);
const channels = computed(() =>
    resolveCatalogList(props.catalog?.channels, DEFAULT_CHANNELS),
);
const events = computed(() =>
    resolveCatalogList(props.catalog?.events, DEFAULT_EVENTS),
);
const selectedEventMeta = computed(() =>
    findCatalogItem(events.value, props.selectedEvent),
);
const selectedChannelMeta = computed(() =>
    findCatalogItem(channels.value, props.selectedChannel),
);
const usesGlobalTemplatesFor = (channel) =>
    findCatalogItem(channels.value, channel)?.uses_global_templates ??
    channel !== "whatsapp";
const usesGlobalTemplates = computed(() =>
    usesGlobalTemplatesFor(props.selectedChannel),
);
const supportsLeadDays = (eventType) =>
    !!findCatalogItem(events.value, eventType)?.supports_lead_days;
const localChannelVariables = computed(() =>
    findEventVariables(
        events.value,
        props.selectedEvent,
        props.selectedChannel,
    ),
);
const localVariablesSummary = computed(() =>
    formatVariableTokens(localChannelVariables.value),
);
const current = computed(() =>
    props.rules.find(
        (item) =>
            item.event_type === props.selectedEvent &&
            item.channel === props.selectedChannel,
    ),
);
const compatible = computed(() => {
    const options = props.templates
        .filter(
            (item) =>
                item.channel === props.selectedChannel &&
                item.event_type === props.selectedEvent,
        )
        .map((item) => ({
            label: `${item.name} · V${item.active_version?.number}`,
            value: item.id,
        }));
    if (
        current.value?.notification_template_id &&
        !options.some(
            (item) => item.value === current.value.notification_template_id,
        )
    )
        options.push({
            label: `${current.value.notification_template?.name || "Plantilla seleccionada"} · Sin versión activa`,
            value: current.value.notification_template_id,
        });
    return options;
});
const label = (options, value) => labelFromCatalog(options, value);
const metaStates = [
    { label: "Borrador", value: "draft" },
    { label: "Enviada a revisión", value: "submitted" },
    { label: "Aprobada", value: "approved" },
    { label: "Rechazada", value: "rejected" },
];
const timezones = computed(() => {
    const zones = [
        {
            label: "Centro de México (Ciudad de México)",
            value: "America/Mexico_City",
        },
        { label: "Quintana Roo (Cancún)", value: "America/Cancun" },
        { label: "Pacífico (Mazatlán)", value: "America/Mazatlan" },
        { label: "Sonora (Hermosillo)", value: "America/Hermosillo" },
        { label: "Baja California (Tijuana)", value: "America/Tijuana" },
        {
            label: "Frontera norte (Ciudad Juárez)",
            value: "America/Ciudad_Juarez",
        },
        { label: "Tiempo universal (UTC)", value: "UTC" },
    ];
    const savedZone = current.value?.timezone ?? props.defaults.timezone;
    if (savedZone && !zones.some((zone) => zone.value === savedZone))
        zones.push({
            label: savedZone,
            value: savedZone,
        });
    return zones;
});
const preview = computed(() => {
    const due = new Date();
    due.setDate(due.getDate() + Number(props.form.lead_days || 0));
    const sampleDate = due.toLocaleDateString("es-MX");
    let rendered = props.form.body || "";
    for (const variable of localChannelVariables.value) {
        const value =
            variable.clave === "fecha_vencimiento"
                ? sampleDate
                : (variable.ejemplo ?? "");
        rendered = rendered.replaceAll(`{${variable.clave}}`, value);
    }
    return rendered;
});
</script>

<template>
    <section class="space-y-5" aria-labelledby="rules-title">
        <div>
            <h2 id="rules-title" class="text-lg font-semibold">
                Cuándo enviar un aviso
            </h2>
            <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">
                Elige el evento y el canal. Guardar una regla no la activa.
            </p>
        </div>
        <template v-if="rules.length">
            <DataTable
                :value="rules"
                size="small"
                class="hidden md:block"
                tableStyle="min-width: 40rem"
                scrollable
            >
                <Column header="Evento"
                    ><template #body="{ data }">{{
                        label(events, data.event_type)
                    }}</template></Column
                >
                <Column header="Canal"
                    ><template #body="{ data }">{{
                        label(channels, data.channel)
                    }}</template></Column
                >
                <Column header="Plantilla"
                    ><template #body="{ data }">{{
                        !usesGlobalTemplatesFor(data.channel)
                            ? "Plantilla Meta"
                            : data.notification_template?.name ||
                              "Sin plantilla seleccionada"
                    }}</template></Column
                >
                <Column header="Estado"
                    ><template #body="{ data }"
                        ><Tag
                            :value="data.enabled ? 'Activa' : 'Desactivada'"
                            :severity="
                                data.enabled ? 'success' : 'secondary'
                            " /></template
                ></Column>
                <Column header="Horario"
                    ><template #body="{ data }">
                        <div class="min-w-28">
                            <p v-if="data.window_start && data.window_end">
                                {{ data.window_start.slice(0, 5) }}–{{ data.window_end.slice(0, 5) }}
                            </p>
                            <p v-else>Sin horario registrado</p>
                            <p v-if="supportsLeadDays(data.event_type)">
                                {{ data.lead_days == null ? "Anticipación sin registro" : `${data.lead_days} días de anticipación` }}
                            </p>
                        </div>
                    </template></Column
                >
                <Column header="Consulta"
                    ><template #body="{ data }"
                        ><Button
                            label="Ver regla"
                            text
                            size="small"
                            @click="$emit('select', 'pair', data)" /></template
                ></Column>
            </DataTable>
            <ul
                class="divide-y divide-surface-200 dark:divide-surface-700 md:hidden"
                aria-label="Reglas configuradas"
            >
                <li
                    v-for="item in rules"
                    :key="`${item.event_type}-${item.channel}`"
                    class="space-y-2 py-4"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong class="text-sm"
                            >{{ label(events, item.event_type) }} ·
                            {{ label(channels, item.channel) }}</strong
                        ><Tag
                            :value="item.enabled ? 'Activa' : 'Desactivada'"
                            :severity="item.enabled ? 'success' : 'secondary'"
                        />
                    </div>
                    <p class="text-sm text-surface-600 dark:text-surface-300">
                        {{
                            !usesGlobalTemplatesFor(item.channel)
                                ? "Plantilla Meta"
                                : item.notification_template?.name ||
                                  "Sin plantilla seleccionada"
                        }}
                    </p>
                    <p class="text-xs text-surface-500 dark:text-surface-400">
                        <template v-if="item.window_start && item.window_end">
                            Horario {{ item.window_start.slice(0, 5) }}–{{
                                item.window_end.slice(0, 5)
                            }}
                        </template>
                        <template v-else>Sin horario registrado</template>
                        <template v-if="supportsLeadDays(item.event_type)">
                            ·
                            {{
                                item.lead_days == null
                                    ? "Anticipación sin registro"
                                    : `${item.lead_days} días de anticipación`
                            }}
                        </template>
                    </p>
                    <Button
                        label="Ver regla"
                        text
                        size="small"
                        @click="$emit('select', 'pair', item)"
                    />
                </li>
            </ul>
        </template>
        <Message v-else severity="info" :closable="false"
            >No hay reglas configuradas para este equipo. Elige un evento y un
            canal para preparar la primera.</Message
        >
        <div
            class="grid gap-4 border-b border-surface-200 pb-5 dark:border-surface-700 sm:grid-cols-2"
        >
            <div class="grid gap-2">
                <label for="rule-event">Evento</label
                ><Select
                    :key="'event-' + selectionRevision"
                    inputId="rule-event"
                    aria-label="Evento"
                    :modelValue="selectedEvent"
                    :options="events"
                    optionLabel="label"
                    optionValue="value"
                    @update:modelValue="$emit('select', 'event', $event)"
                />
            </div>
            <div class="grid gap-2">
                <label for="rule-channel">Canal de la regla</label
                ><Select
                    :key="'channel-' + selectionRevision"
                    inputId="rule-channel"
                    aria-label="Canal de la regla"
                    :modelValue="selectedChannel"
                    :options="channels"
                    optionLabel="label"
                    optionValue="value"
                    @update:modelValue="$emit('select', 'channel', $event)"
                />
            </div>
        </div>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="font-semibold">
                    {{ label(events, selectedEvent) }} por
                    {{ label(channels, selectedChannel).toLowerCase() }}
                </h3>
                <p class="mt-1 text-sm text-surface-500">
                    {{
                        current
                            ? current.enabled
                                ? "Esta regla está activa."
                                : "Esta regla está guardada y desactivada."
                            : "No hay una regla guardada para esta combinación."
                    }}
                </p>
                <p v-if="current" class="mt-2 text-sm">
                    {{
                        supportsLeadDays(selectedEvent)
                            ? current.lead_days != null
                                ? current.lead_days +
                                  " días antes del vencimiento."
                                : "Sin anticipación registrada."
                            : selectedEventMeta?.trigger_summary ||
                              "Al registrar el pago."
                    }}
                    Horario
                    {{ current.window_start?.slice(0, 5) || "sin registro" }}–{{
                        current.window_end?.slice(0, 5) || "sin registro"
                    }}. Máximo diario por cliente:
                    {{ current.daily_limit ?? "sin registro" }}.
                </p>
            </div>
            <Button
                v-if="canManage && !editing"
                :label="current ? 'Configurar regla' : 'Preparar regla'"
                icon="pi pi-sliders-h"
                @click="$emit('edit')"
            />
        </div>
        <Message
            v-if="!current && !editing"
            severity="secondary"
            :closable="false"
            >{{
                canManage
                    ? "Prepara la regla para elegir contenido, horario y límites."
                    : "Solo tienes permiso de consulta para esta regla."
            }}</Message
        >
        <form
            v-if="editing || current"
            class="space-y-5"
            @submit.prevent="$emit('save')"
        >
            <div v-if="usesGlobalTemplates" class="grid gap-2">
                <label for="rule-template">Plantilla compartida</label
                ><Select
                    inputId="rule-template"
                    aria-label="Plantilla compartida"
                    v-model="form.notification_template_id"
                    :options="compatible"
                    optionLabel="label"
                    optionValue="value"
                    placeholder="Selecciona una plantilla activa"
                    :disabled="!editing"
                    :invalid="!!form.errors.notification_template_id"
                    :showClear="editing"
                />
                <small
                    >Se utilizará su versión activa. La redacción se administra
                    en Plantillas.</small
                >
                <Link
                    v-if="canReadTemplates"
                    :href="
                        route('notificaciones.index', {
                            channel: selectedChannel,
                            event_type: selectedEvent,
                        })
                    "
                    class="text-sm text-primary underline"
                    >Consultar plantillas compatibles</Link
                >
            </div>
            <div
                v-if="supportsLeadDays(selectedEvent)"
                class="grid max-w-sm gap-2"
            >
                <label for="rule-days">Días antes del vencimiento</label
                ><InputNumber
                    inputId="rule-days"
                    v-model="form.lead_days"
                    :min="1"
                    :max="defaults.maxLeadDays"
                    :disabled="!editing"
                    :invalid="!!form.errors.lead_days"
                    :useGrouping="false"
                /><small
                    >El aviso se prepara con esta anticipación al vencimiento
                    contractual.</small
                >
            </div>
            <Fieldset
                legend="Horario y límite diario"
                toggleable
                :collapsed="!editing"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <label for="rule-zone">Zona horaria</label
                        ><Select
                            inputId="rule-zone"
                            aria-label="Zona horaria"
                            v-model="form.timezone"
                            :options="timezones"
                            optionLabel="label"
                            optionValue="value"
                            editable
                            :disabled="!editing"
                            :invalid="!!form.errors.timezone"
                        />
                        <small v-if="editing">Si tu ciudad no aparece en la lista, puedes escribir otra zona horaria, por ejemplo America/Ojinaga.</small>
                    </div>
                    <div class="grid gap-2">
                        <label for="rule-limit">Máximo diario por cliente</label
                        ><InputNumber
                            inputId="rule-limit"
                            v-model="form.daily_limit"
                            :min="1"
                            :max="defaults.maxDailyLimit"
                            :disabled="!editing"
                            :invalid="!!form.errors.daily_limit"
                            :useGrouping="false"
                        /><small
                            >El límite se comparte entre canales y créditos del
                            cliente.</small
                        >
                    </div>
                    <div class="grid gap-2">
                        <label for="rule-start">Desde</label
                        ><InputMask
                            id="rule-start"
                            v-model="form.window_start"
                            mask="99:99"
                            placeholder="09:00"
                            :readonly="!editing"
                            :invalid="!!form.errors.window_start"
                        />
                    </div>
                    <div class="grid gap-2">
                        <label for="rule-end">Hasta</label
                        ><InputMask
                            id="rule-end"
                            v-model="form.window_end"
                            mask="99:99"
                            placeholder="20:00"
                            :readonly="!editing"
                            :invalid="!!form.errors.window_end"
                        />
                    </div>
                </div>
            </Fieldset>
            <Fieldset
                v-if="!usesGlobalTemplates"
                legend="Contenido de la plantilla Meta"
                toggleable
                :collapsed="!editing"
            >
                <p class="mb-4 text-sm">
                    Debe coincidir con una plantilla aprobada en Meta. Guardar
                    aquí no publica ni aprueba la plantilla.
                </p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <label for="meta-name">Nombre en Meta</label
                        ><InputText
                            id="meta-name"
                            v-model="form.external_template_name"
                            :readonly="!editing"
                        />
                    </div>
                    <div class="grid gap-2">
                        <label for="meta-language">Idioma</label
                        ><InputText
                            id="meta-language"
                            v-model="form.external_template_locale"
                            :readonly="!editing"
                        />
                    </div>
                    <div class="grid gap-2">
                        <label for="meta-state">Estado registrado</label
                        ><Select
                            inputId="meta-state"
                            aria-label="Estado registrado"
                            v-model="form.external_template_status"
                            placeholder="Sin registro"
                            :options="metaStates"
                            optionLabel="label"
                            optionValue="value"
                            :disabled="!editing"
                        />
                    </div>
                </div>
                <div class="mt-4">
                    <PlainTextTemplateEditor
                        v-model="form.body"
                        :readonly="!editing"
                    />
                </div>
                <p class="mt-2 text-xs text-surface-500">
                    Datos disponibles en el texto: {{ localVariablesSummary }}.
                </p>
                <div
                    class="mt-4 rounded border border-surface-200 p-3 dark:border-surface-700"
                >
                    <p class="text-sm font-medium">
                        Vista previa con datos de ejemplo
                    </p>
                    <p class="mt-2 whitespace-pre-wrap text-sm">
                        {{ preview }}
                    </p>
                </div>
            </Fieldset>
            <Message
                v-if="Object.keys(form.errors).length"
                severity="error"
                :closable="false"
                >{{ Object.values(form.errors).join(" ") }}</Message
            >
            <div v-if="editing" class="flex flex-wrap gap-2">
                <Button
                    type="submit"
                    label="Guardar regla"
                    :loading="form.processing"
                /><Button
                    type="button"
                    label="Cancelar"
                    text
                    severity="secondary"
                    :disabled="form.processing"
                    @click="$emit('cancel')"
                />
            </div>
        </form>
        <div
            v-if="current && canManage && !editing"
            class="flex flex-wrap items-center gap-3 border-t border-surface-200 pt-4 dark:border-surface-700"
        >
            <Message
                v-if="Object.keys(form.errors).length"
                severity="error"
                :closable="false"
            >{{ Object.values(form.errors).join(" ") }}</Message>
            <Button
                :label="current.enabled ? 'Desactivar regla' : 'Activar regla'"
                outlined
                :severity="current.enabled ? 'danger' : 'secondary'"
                :loading="form.processing"
                @click="$emit('toggle')"
            />
            <p class="max-w-xl text-xs text-surface-500">
                Antes de cada envío se verifica que el canal esté listo, los
                envíos estén activos, exista autorización del cliente y no se
                supere el límite diario.
            </p>
        </div>
    </section>
</template>
