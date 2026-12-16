<script setup>
import PlainTextTemplateEditor from "@/Components/Templates/PlainTextTemplateEditor.vue";
import { Link } from "@inertiajs/vue3";
import { computed, nextTick, ref, watch } from "vue";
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
    rules: { type: Array, default: () => [] },
    form: Object,
    defaults: Object,
    templates: { type: Array, default: () => [] },
    selectedEvent: String,
    selectedChannel: String,
    selectionRevision: Number,
    editing: Boolean,
    canManage: Boolean,
    canReadTemplates: Boolean,
});
const emit = defineEmits(["select", "edit", "cancel", "save", "toggle"]);

const channels = computed(() =>
    resolveCatalogList(props.catalog?.channels, DEFAULT_CHANNELS),
);
const events = computed(() =>
    resolveCatalogList(props.catalog?.events, DEFAULT_EVENTS),
);
const selectedEventMeta = computed(() =>
    findCatalogItem(events.value, props.selectedEvent),
);

const metaContentTab = ref("editor");
watch(
    () => [props.selectedEvent, props.selectedChannel, props.editing],
    () => {
        metaContentTab.value = "editor";
    },
);
watch(
    () => props.form?.errors?.body,
    (error) => {
        if (error) {
            metaContentTab.value = "editor";
        }
    },
);

const usesGlobalTemplatesFor = (channel) =>
    findCatalogItem(channels.value, channel)?.uses_global_templates ??
    channel !== "whatsapp";
const usesGlobalTemplates = computed(() =>
    usesGlobalTemplatesFor(props.selectedChannel),
);
const supportsLeadDays = (eventType) =>
    !!findCatalogItem(events.value, eventType)?.supports_lead_days;

const ruleFor = (eventType, channel) =>
    props.rules.find(
        (item) => item.event_type === eventType && item.channel === channel,
    ) ?? null;

const channelRuleStatus = (eventType, channel) => {
    const rule = ruleFor(eventType, channel);
    if (!rule) {
        return {
            configured: false,
            enabled: false,
            label: "Sin regla",
            severity: "secondary",
        };
    }
    return rule.enabled
        ? {
              configured: true,
              enabled: true,
              label: "Activa",
              severity: "success",
          }
        : {
              configured: true,
              enabled: false,
              label: "Desactivada",
              severity: "secondary",
          };
};

const groupedEvents = computed(() =>
    events.value.map((eventItem) => {
        const channelStatuses = channels.value.map((channelItem) => {
            const status = channelRuleStatus(
                eventItem.value,
                channelItem.value,
            );
            return {
                channel: channelItem.value,
                label: channelItem.label,
                icon: channelItem.icon || "pi-send",
                configured: status.configured,
                enabled: status.enabled,
                statusLabel: status.label,
                severity: status.severity,
            };
        });
        const activeCount = channelStatuses.filter(
            (item) => item.enabled,
        ).length;
        const savedCount = channelStatuses.filter(
            (item) => item.configured,
        ).length;

        return {
            ...eventItem,
            channels: channelStatuses,
            activeCount,
            savedCount,
        };
    }),
);

const current = computed(() =>
    ruleFor(props.selectedEvent, props.selectedChannel),
);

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
    ) {
        options.push({
            label: `${current.value.notification_template?.name || "Plantilla seleccionada"} · Sin versión activa`,
            value: current.value.notification_template_id,
        });
    }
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
    const savedZone = current.value?.timezone ?? props.defaults?.timezone;
    if (savedZone && !zones.some((zone) => zone.value === savedZone)) {
        zones.push({
            label: savedZone,
            value: savedZone,
        });
    }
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

const channelTabIds = computed(() =>
    channels.value.map((item) => ({
        value: item.value,
        id: `rule-channel-tab-${item.value}`,
    })),
);

function onChannelTabKeydown(event, index) {
    const list = channelTabIds.value;
    if (!list.length) return;
    let nextIndex = null;
    if (event.key === "ArrowRight") {
        nextIndex = (index + 1) % list.length;
    } else if (event.key === "ArrowLeft") {
        nextIndex = (index - 1 + list.length) % list.length;
    } else if (event.key === "Home") {
        nextIndex = 0;
    } else if (event.key === "End") {
        nextIndex = list.length - 1;
    } else if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        emit("select", "channel", list[index].value);
        return;
    }
    if (nextIndex === null) return;
    event.preventDefault();
    nextTick(() => document.getElementById(list[nextIndex].id)?.focus());
}

function onMetaTabKeydown(event) {
    const order = ["editor", "preview"];
    const currentIndex = order.indexOf(metaContentTab.value);
    let nextIndex = null;
    if (event.key === "ArrowRight" || event.key === "ArrowLeft") {
        nextIndex = (currentIndex + 1) % order.length;
    } else if (event.key === "Home") {
        nextIndex = 0;
    } else if (event.key === "End") {
        nextIndex = order.length - 1;
    }
    if (nextIndex === null) return;
    event.preventDefault();
    const target = order[nextIndex];
    metaContentTab.value = target;
    nextTick(() => document.getElementById(`rule-meta-tab-${target}`)?.focus());
}
</script>

<template>
    <section class="space-y-5" aria-labelledby="rules-title">
        <div>
            <h2 id="rules-title" class="text-lg font-semibold">
                Cuándo enviar un aviso
            </h2>
            <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">
                Elige un evento para revisar o configurar cómo se envía por
                Correo, SMS o WhatsApp. Guardar una regla no la activa.
            </p>
        </div>

        <Message v-if="!rules.length" severity="info" :closable="false">
            No hay reglas configuradas para este equipo. Elige un evento y un
            canal para preparar la primera.
        </Message>

        <div class="grid min-w-0 gap-6 lg:grid-cols-[320px_minmax(0,1fr)]">
            <ul
                aria-label="Eventos de comunicación"
                class="min-w-0 space-y-2"
            >
                <li
                    v-for="eventItem in groupedEvents"
                    :key="eventItem.value"
                    class="min-w-0"
                >
                    <button
                        :id="`rule-event-${eventItem.value}`"
                        type="button"
                        :aria-pressed="selectedEvent === eventItem.value"
                        class="w-full rounded-xl border p-3.5 text-left transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        :class="
                            selectedEvent === eventItem.value
                                ? 'border-primary bg-primary-50/80 dark:border-primary-400 dark:bg-primary-950/60'
                                : 'border-surface-200 bg-surface-0 hover:border-surface-300 dark:border-surface-700 dark:bg-surface-900 dark:hover:border-surface-600'
                        "
                        @click="$emit('select', 'event', eventItem.value)"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <span
                                class="font-semibold text-surface-900 dark:text-surface-0"
                            >
                                {{ eventItem.label }}
                            </span>
                            <span
                                class="text-xs text-surface-500 dark:text-surface-400"
                            >
                                {{
                                    eventItem.activeCount
                                        ? `${eventItem.activeCount} ${eventItem.activeCount === 1 ? "activo" : "activos"}`
                                        : eventItem.savedCount
                                          ? `${eventItem.savedCount} ${eventItem.savedCount === 1 ? "guardada" : "guardadas"}`
                                          : "Sin configurar"
                                }}
                            </span>
                        </div>
                        <p
                            class="mt-1 text-xs text-surface-600 dark:text-surface-300"
                        >
                            {{ eventItem.trigger_summary }}
                        </p>
                        <div
                            class="mt-3 flex flex-wrap gap-1.5"
                            :aria-label="`Estado de canales para ${eventItem.label}`"
                        >
                            <span
                                v-for="ch in eventItem.channels"
                                :key="`${eventItem.value}-${ch.channel}`"
                                class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-xs"
                                :class="
                                    ch.enabled
                                        ? 'border-green-200 bg-green-50 text-green-800 dark:border-green-800 dark:bg-green-950/60 dark:text-green-200'
                                        : ch.configured
                                          ? 'border-surface-300 bg-surface-100 text-surface-700 dark:border-surface-600 dark:bg-surface-800 dark:text-surface-200'
                                          : 'border-dashed border-surface-300 text-surface-500 dark:border-surface-700 dark:text-surface-400'
                                "
                            >
                                <span
                                    :class="['pi text-[0.7rem]', ch.icon]"
                                    aria-hidden="true"
                                />
                                <span>{{ ch.label }}: <strong class="font-medium">{{ ch.statusLabel }}</strong></span>
                            </span>
                        </div>
                    </button>
                </li>
            </ul>

            <div class="min-w-0 space-y-5">
                <header
                    class="space-y-2 border-b border-surface-200 pb-4 dark:border-surface-700"
                >
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="text-xl font-semibold">
                                {{ label(events, selectedEvent) }}
                            </h3>
                            <p
                                v-if="selectedEventMeta?.description"
                                class="mt-1 text-sm text-surface-600 dark:text-surface-300"
                            >
                                {{ selectedEventMeta.description }}
                            </p>
                        </div>
                        <Tag
                            v-if="selectedEventMeta?.purpose_label"
                            :value="selectedEventMeta.purpose_label"
                            severity="info"
                        />
                    </div>
                </header>

                <div
                    :key="`channels-${selectedEvent}-${selectionRevision}`"
                    role="tablist"
                    :aria-label="`Canales para ${label(events, selectedEvent)}`"
                    class="flex flex-wrap gap-1.5 rounded-xl border border-surface-200 bg-surface-50 p-1.5 dark:border-surface-700 dark:bg-surface-800/60"
                >
                    <button
                        v-for="(channelItem, idx) in channels"
                        :id="`rule-channel-tab-${channelItem.value}`"
                        :key="channelItem.value"
                        type="button"
                        role="tab"
                        :aria-selected="selectedChannel === channelItem.value"
                        :aria-controls="`rule-channel-panel-${channelItem.value}`"
                        :tabindex="selectedChannel === channelItem.value ? 0 : -1"
                        class="flex min-w-0 flex-1 basis-[9.5rem] items-center justify-between gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-left text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary"
                        :class="
                            selectedChannel === channelItem.value
                                ? 'bg-surface-0 font-semibold text-primary shadow-sm dark:bg-surface-900'
                                : 'text-surface-700 hover:bg-surface-100 dark:text-surface-200 dark:hover:bg-surface-800'
                        "
                        @click="$emit('select', 'channel', channelItem.value)"
                        @keydown="onChannelTabKeydown($event, idx)"
                    >
                        <span class="flex items-center gap-2">
                            <span
                                :class="[
                                    'pi text-sm',
                                    channelItem.icon || 'pi-send',
                                ]"
                                aria-hidden="true"
                            />
                            <span>{{ channelItem.label }}</span>
                        </span>
                        <Tag
                            :value="
                                channelRuleStatus(
                                    selectedEvent,
                                    channelItem.value,
                                ).label
                            "
                            :severity="
                                channelRuleStatus(
                                    selectedEvent,
                                    channelItem.value,
                                ).severity
                            "
                            class="shrink-0 whitespace-nowrap !text-[0.7rem]"
                        />
                    </button>
                </div>

                <div
                    :id="`rule-channel-panel-${selectedChannel}`"
                    role="tabpanel"
                    :aria-labelledby="`rule-channel-tab-${selectedChannel}`"
                    class="min-w-0 space-y-5 rounded-xl border border-surface-200 p-4 dark:border-surface-700 sm:p-5"
                >
                    <div
                        class="flex flex-wrap items-start justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <h4 class="font-semibold">
                                {{ label(events, selectedEvent) }} por
                                {{
                                    selectedChannel === "email"
                                        ? "correo"
                                        : label(channels, selectedChannel)
                                }}
                            </h4>
                            <p
                                class="mt-1 text-sm text-surface-500 dark:text-surface-400"
                            >
                                {{
                                    current
                                        ? current.enabled
                                            ? "Esta regla está activa."
                                            : "Esta regla está guardada y desactivada."
                                        : "No hay una regla guardada para esta combinación."
                                }}
                            </p>
                            <div
                                v-if="current"
                                data-testid="rule-summary"
                                class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm text-surface-700 dark:text-surface-200"
                            >
                                <span>
                                    <strong>Plantilla:</strong>
                                    {{
                                        !usesGlobalTemplates
                                            ? "Plantilla Meta"
                                            : current.notification_template
                                                  ?.name ||
                                              "Sin plantilla seleccionada"
                                    }}
                                </span>
                                <span>
                                    <strong>Horario:</strong>
                                    {{
                                        current.window_start &&
                                        current.window_end
                                            ? `${current.window_start.slice(0, 5)}–${current.window_end.slice(0, 5)}`
                                            : "sin registro"
                                    }}
                                </span>
                                <span v-if="supportsLeadDays(selectedEvent)">
                                    <strong>Anticipación:</strong>
                                    {{
                                        current.lead_days != null
                                            ? `${current.lead_days} días antes`
                                            : "sin registro"
                                    }}
                                </span>
                                <span>
                                    <strong>Máximo diario:</strong>
                                    {{ current.daily_limit ?? "sin registro" }}
                                </span>
                            </div>
                        </div>
                        <Button
                            v-if="canManage && !editing"
                            type="button"
                            :label="
                                current ? 'Configurar regla' : 'Preparar regla'
                            "
                            icon="pi pi-sliders-h"
                            @click="$emit('edit')"
                        />
                    </div>

                    <Message
                        v-if="!current && !editing"
                        severity="secondary"
                        :closable="false"
                    >
                        {{
                            canManage
                                ? "Prepara la regla para elegir contenido, horario y límites."
                                : "Solo tienes permiso de consulta para esta regla."
                        }}
                    </Message>

                    <form
                        v-if="editing || current"
                        class="space-y-5"
                        @submit.prevent="$emit('save')"
                    >
                        <div v-if="usesGlobalTemplates" class="grid gap-2">
                            <label for="rule-template">
                                Plantilla compartida
                            </label>
                            <Select
                                inputId="rule-template"
                                aria-label="Plantilla compartida"
                                v-model="form.notification_template_id"
                                :options="compatible"
                                optionLabel="label"
                                optionValue="value"
                                placeholder="Selecciona una plantilla activa"
                                :disabled="!editing"
                                :invalid="
                                    !!form.errors.notification_template_id
                                "
                                :showClear="editing"
                            />
                            <small>
                                Se utilizará su versión activa. La redacción se
                                administra en Plantillas.
                            </small>
                            <Link
                                v-if="canReadTemplates"
                                :href="
                                    route('notificaciones.index', {
                                        channel: selectedChannel,
                                        event_type: selectedEvent,
                                    })
                                "
                                class="text-sm text-primary underline"
                            >
                                Consultar plantillas compatibles
                            </Link>
                        </div>

                        <div
                            v-if="supportsLeadDays(selectedEvent)"
                            class="grid max-w-sm gap-2"
                        >
                            <label for="rule-days">
                                Días antes del vencimiento
                            </label>
                            <InputNumber
                                inputId="rule-days"
                                v-model="form.lead_days"
                                :min="1"
                                :max="defaults.maxLeadDays"
                                :disabled="!editing"
                                :invalid="!!form.errors.lead_days"
                                :useGrouping="false"
                            />
                            <small>
                                El aviso se prepara con esta anticipación al
                                vencimiento contractual.
                            </small>
                        </div>

                        <Fieldset
                            legend="Horario y límite diario"
                            toggleable
                            :collapsed="!editing"
                        >
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <label for="rule-zone">Zona horaria</label>
                                    <Select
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
                                    <small v-if="editing">
                                        Si tu ciudad no aparece en la lista,
                                        puedes escribir otra zona horaria, por
                                        ejemplo America/Ojinaga.
                                    </small>
                                </div>
                                <div class="grid gap-2">
                                    <label for="rule-limit">
                                        Máximo diario por cliente
                                    </label>
                                    <InputNumber
                                        inputId="rule-limit"
                                        v-model="form.daily_limit"
                                        :min="1"
                                        :max="defaults.maxDailyLimit"
                                        :disabled="!editing"
                                        :invalid="!!form.errors.daily_limit"
                                        :useGrouping="false"
                                    />
                                    <small>
                                        El límite se comparte entre canales y
                                        créditos del cliente.
                                    </small>
                                </div>
                                <div class="grid gap-2">
                                    <label for="rule-start">Desde</label>
                                    <InputMask
                                        id="rule-start"
                                        v-model="form.window_start"
                                        mask="99:99"
                                        placeholder="09:00"
                                        :readonly="!editing"
                                        :invalid="!!form.errors.window_start"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <label for="rule-end">Hasta</label>
                                    <InputMask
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
                                Debe coincidir con una plantilla aprobada en
                                Meta. Guardar aquí no publica ni aprueba la
                                plantilla.
                            </p>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <label for="meta-name">
                                        Nombre en Meta
                                    </label>
                                    <InputText
                                        id="meta-name"
                                        v-model="form.external_template_name"
                                        :readonly="!editing"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <label for="meta-language">Idioma</label>
                                    <InputText
                                        id="meta-language"
                                        v-model="form.external_template_locale"
                                        :readonly="!editing"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <label for="meta-state">
                                        Estado registrado
                                    </label>
                                    <Select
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

                            <div class="mt-4 space-y-3">
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <span class="text-sm font-medium">
                                        Redacción de la plantilla
                                    </span>
                                    <div
                                        role="tablist"
                                        aria-label="Vista del contenido WhatsApp"
                                        class="inline-flex rounded-lg border border-surface-200 bg-surface-100 p-1 dark:border-surface-700 dark:bg-surface-800"
                                    >
                                        <button
                                            id="rule-meta-tab-editor"
                                            type="button"
                                            role="tab"
                                            :aria-selected="
                                                metaContentTab === 'editor'
                                            "
                                            aria-controls="rule-meta-panel-editor"
                                            :tabindex="
                                                metaContentTab === 'editor'
                                                    ? 0
                                                    : -1
                                            "
                                            class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                                            :class="
                                                metaContentTab === 'editor'
                                                    ? 'bg-surface-0 text-primary shadow-sm dark:bg-surface-900'
                                                    : 'text-surface-600 hover:text-surface-900 dark:text-surface-300 dark:hover:text-surface-0'
                                            "
                                            @click="metaContentTab = 'editor'"
                                            @keydown="onMetaTabKeydown"
                                        >
                                            Editor
                                        </button>
                                        <button
                                            id="rule-meta-tab-preview"
                                            type="button"
                                            role="tab"
                                            :aria-selected="
                                                metaContentTab === 'preview'
                                            "
                                            aria-controls="rule-meta-panel-preview"
                                            :tabindex="
                                                metaContentTab === 'preview'
                                                    ? 0
                                                    : -1
                                            "
                                            class="rounded-md px-3 py-1 text-xs font-medium transition-colors"
                                            :class="
                                                metaContentTab === 'preview'
                                                    ? 'bg-surface-0 text-primary shadow-sm dark:bg-surface-900'
                                                    : 'text-surface-600 hover:text-surface-900 dark:text-surface-300 dark:hover:text-surface-0'
                                            "
                                            @click="metaContentTab = 'preview'"
                                            @keydown="onMetaTabKeydown"
                                        >
                                            Vista previa
                                        </button>
                                    </div>
                                </div>

                                <div
                                    v-show="metaContentTab === 'editor'"
                                    id="rule-meta-panel-editor"
                                    role="tabpanel"
                                    aria-labelledby="rule-meta-tab-editor"
                                    class="space-y-2"
                                >
                                    <PlainTextTemplateEditor
                                        v-model="form.body"
                                        :readonly="!editing"
                                    />
                                    <p
                                        class="text-xs text-surface-600 dark:text-surface-300"
                                    >
                                        Longitud escrita:
                                        {{ (form.body || "").length }} / 2,000
                                        caracteres. Datos disponibles:
                                        {{ localVariablesSummary }}.
                                    </p>
                                    <ul
                                        class="flex flex-wrap gap-2 text-xs text-surface-500 dark:text-surface-400"
                                        aria-label="Consumo aproximado de variables"
                                    >
                                        <li
                                            v-for="variable in localChannelVariables"
                                            :key="variable.clave"
                                            class="rounded border border-surface-200 px-2 py-0.5 dark:border-surface-700"
                                        >
                                            <code>{{ "{" + variable.clave + "}" }}</code>
                                            ·
                                            {{
                                                variable.consumo_aproximado ||
                                                variable.ejemplo
                                            }}
                                        </li>
                                    </ul>
                                </div>

                                <div
                                    v-show="metaContentTab === 'preview'"
                                    id="rule-meta-panel-preview"
                                    role="tabpanel"
                                    aria-labelledby="rule-meta-tab-preview"
                                    class="rounded-lg border border-surface-200 bg-surface-50 p-3 dark:border-surface-700 dark:bg-surface-800/60"
                                >
                                    <p class="text-sm font-medium">
                                        Vista previa con datos de ejemplo
                                    </p>
                                    <p
                                        data-testid="rule-meta-preview"
                                        class="mt-2 whitespace-pre-wrap break-words text-sm"
                                    >
                                        {{ preview || "Sin texto capturado." }}
                                    </p>
                                </div>
                            </div>
                        </Fieldset>

                        <Message
                            v-if="Object.keys(form.errors).length"
                            severity="error"
                            :closable="false"
                        >
                            {{ Object.values(form.errors).join(" ") }}
                        </Message>

                        <div v-if="editing" class="flex flex-wrap gap-2">
                            <Button
                                type="submit"
                                label="Guardar regla"
                                :loading="form.processing"
                            />
                            <Button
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
                        >
                            {{ Object.values(form.errors).join(" ") }}
                        </Message>
                        <Button
                            type="button"
                            :label="
                                current.enabled
                                    ? 'Desactivar regla'
                                    : 'Activar regla'
                            "
                            outlined
                            :severity="current.enabled ? 'danger' : 'secondary'"
                            :loading="form.processing"
                            @click="$emit('toggle')"
                        />
                        <p class="max-w-xl text-xs text-surface-500 dark:text-surface-400">
                            Antes de cada envío se verifica que el canal esté
                            listo, los envíos estén activos, exista autorización
                            del cliente y no se supere el límite diario.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
