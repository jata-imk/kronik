<script setup>
import axios from "axios";
import { computed, onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
    channel: { type: String, required: true },
    sourceMode: { type: String, default: "default" },
    templateId: { type: [Number, null], default: null },
    renderMode: { type: String, default: "sample" },
    eventType: { type: String, default: "" },
    identity: { type: [String, Number], default: "" },
    initialPreview: { type: Object, default: null },
});

const emit = defineEmits(["preview-state"]);

const preview = ref(null);
const loading = ref(false);
const error = ref("");
let controller = null;
let revision = 0;

const channelLabel = computed(
    () =>
        ({ email: "Correo", sms: "SMS", whatsapp: "WhatsApp" })[
            props.channel
        ] ?? props.channel,
);

const metaStatusLabel = (status) =>
    ({
        draft: "Borrador",
        submitted: "Enviada a revisión",
        approved: "Aprobada",
        rejected: "Rechazada",
    })[status] ?? "Sin registro";

const needsTemplateSelection = computed(
    () =>
        props.channel !== "whatsapp" &&
        props.sourceMode === "template" &&
        !props.templateId,
);

function clear() {
    revision++;
    controller?.abort();
    controller = null;
    preview.value = null;
    loading.value = false;
    error.value = "";
}

async function fetchPreview(forceNetwork = false) {
    clear();

    if (needsTemplateSelection.value) {
        emit("preview-state", {
            loading: false,
            error: "",
            exceedsSmsLimit: false,
            available: false,
        });
        return;
    }

    if (
        !forceNetwork &&
        props.channel !== "whatsapp" &&
        props.sourceMode === "default" &&
        props.initialPreview
    ) {
        preview.value = props.initialPreview;
        emit("preview-state", {
            loading: false,
            error: "",
            exceedsSmsLimit: !!props.initialPreview?.measurement?.exceeds_limit,
            available: props.initialPreview?.available !== false,
        });
        return;
    }

    if (typeof globalThis.route !== "function") {
        return;
    }

    const current = revision;
    controller = new AbortController();
    loading.value = true;
    emit("preview-state", {
        loading: true,
        error: "",
        exceedsSmsLimit: false,
        available: false,
    });

    const payload = {
        channel: props.channel,
        source_mode:
            props.channel === "whatsapp" ? "default" : props.sourceMode,
        render_mode: props.renderMode,
    };

    if (props.channel !== "whatsapp" && props.sourceMode === "template") {
        payload.notification_template_id = props.templateId;
    }
    if (props.channel === "whatsapp" && props.eventType) {
        payload.event_type = props.eventType;
    }

    try {
        const response = await axios.post(
            route("comunicaciones.test.preview"),
            payload,
            {
                signal: controller.signal,
                headers: { Accept: "application/json" },
            },
        );
        if (current !== revision) return;
        preview.value = response.data;
        emit("preview-state", {
            loading: false,
            error: "",
            exceedsSmsLimit: !!response.data?.measurement?.exceeds_limit,
            available: !!response.data?.available,
        });
    } catch (failure) {
        if (current !== revision || axios.isCancel(failure)) return;
        const message =
            Object.values(failure.response?.data?.errors ?? {}).flat()[0] ??
            (failure.response?.status === 429
                ? failure.response?.data?.message
                : null) ??
            "No fue posible preparar la vista previa. Inténtalo de nuevo.";
        error.value = message;
        emit("preview-state", {
            loading: false,
            error: message,
            exceedsSmsLimit: false,
            available: false,
        });
    } finally {
        if (current === revision) loading.value = false;
    }
}

watch(
    () => [
        props.channel,
        props.sourceMode,
        props.templateId,
        props.renderMode,
        props.eventType,
        props.identity,
    ],
    () => fetchPreview(false),
    { immediate: true },
);

watch(
    () => props.initialPreview,
    (nextInitial) => {
        if (
            props.channel !== "whatsapp" &&
            props.sourceMode === "default" &&
            nextInitial &&
            !loading.value
        ) {
            preview.value = nextInitial;
            emit("preview-state", {
                loading: false,
                error: "",
                exceedsSmsLimit: !!nextInitial?.measurement?.exceeds_limit,
                available: nextInitial?.available !== false,
            });
        }
    },
);

onBeforeUnmount(clear);
</script>

<template>
    <div
        class="space-y-3 rounded-lg border border-surface-200 bg-surface-50 p-4 dark:border-surface-700 dark:bg-surface-900"
        aria-label="Vista previa del mensaje"
        data-testid="test-preview-card"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span
                class="text-xs font-medium uppercase tracking-wide text-surface-500 dark:text-surface-400"
            >
                Vista previa del mensaje
            </span>
            <div class="flex flex-wrap items-center gap-2">
                <Tag :value="`Canal: ${channelLabel}`" severity="secondary" />
                <Tag
                    v-if="preview?.format && channel === 'email'"
                    :value="preview.format === 'html' ? 'HTML' : 'Texto plano'"
                    severity="secondary"
                />
                <Tag
                    v-if="preview?.template"
                    :value="`${preview.template.name} · V${preview.template.version_number}`"
                    severity="info"
                />
                <Tag
                    v-if="preview?.measurement"
                    :value="`${preview.measurement.segments} ${preview.measurement.segments === 1 ? 'segmento estimado' : 'segmentos estimados'} (máximo ${preview.measurement.max_segments})`"
                    :severity="
                        preview.measurement.exceeds_limit
                            ? 'danger'
                            : 'secondary'
                    "
                />
                <Button
                    v-if="!needsTemplateSelection"
                    type="button"
                    label="Actualizar"
                    icon="pi pi-refresh"
                    text
                    size="small"
                    :loading="loading"
                    @click="fetchPreview(true)"
                />
            </div>
        </div>

        <p
            v-if="needsTemplateSelection"
            class="text-sm text-surface-600 dark:text-surface-300"
        >
            Selecciona una plantilla activa para consultar su vista previa antes
            de ejecutar la prueba.
        </p>

        <p
            v-else-if="loading"
            role="status"
            class="text-sm text-surface-600 dark:text-surface-300"
        >
            Preparando vista previa…
        </p>

        <Message
            v-else-if="error"
            severity="error"
            :closable="false"
            role="alert"
            >{{ error }}</Message
        >

        <template v-else-if="preview">
            <template v-if="preview.available === false">
                <Message severity="info" :closable="false">{{
                    preview.notice
                }}</Message>
            </template>

            <template v-else>
                <div
                    v-if="channel === 'email'"
                    class="space-y-1 border-b border-surface-200 pb-3 text-sm dark:border-surface-700"
                >
                    <p v-if="preview.envelope?.from_name">
                        <span
                            class="font-medium text-surface-600 dark:text-surface-300"
                            >Remitente visible:</span
                        >
                        {{ preview.envelope.from_name }}
                    </p>
                    <p v-if="preview.envelope?.reply_to">
                        <span
                            class="font-medium text-surface-600 dark:text-surface-300"
                            >Responder a:</span
                        >
                        {{ preview.envelope.reply_to }}
                    </p>
                    <p v-if="preview.subject">
                        <span
                            class="font-medium text-surface-600 dark:text-surface-300"
                            >Asunto:</span
                        >
                        {{ preview.subject }}
                    </p>
                </div>

                <div
                    v-if="channel === 'whatsapp' && preview.meta_template"
                    class="flex flex-wrap items-center gap-2 border-b border-surface-200 pb-3 text-xs dark:border-surface-700"
                >
                    <Tag
                        v-if="preview.meta_template.name"
                        :value="`Plantilla Meta: ${preview.meta_template.name}`"
                        severity="secondary"
                    />
                    <Tag
                        v-if="preview.meta_template.locale"
                        :value="preview.meta_template.locale"
                        severity="secondary"
                    />
                    <Tag
                        :value="`Estado: ${metaStatusLabel(preview.meta_template.status)}`"
                        :severity="
                            preview.meta_template.status === 'approved'
                                ? 'success'
                                : 'secondary'
                        "
                    />
                </div>

                <iframe
                    v-if="channel === 'email' && preview.format === 'html'"
                    :srcdoc="preview.html"
                    sandbox=""
                    referrerpolicy="no-referrer"
                    title="Vista previa HTML del correo de prueba"
                    class="h-80 w-full rounded border border-surface-200 bg-white dark:border-surface-700"
                    data-testid="test-preview-iframe"
                />
                <pre
                    v-else
                    class="whitespace-pre-wrap break-words font-sans text-sm text-surface-800 dark:text-surface-100"
                    data-testid="test-preview-text"
                    >{{ preview.body }}</pre
                >

                <p
                    v-if="preview.measurement"
                    class="text-xs"
                    :class="
                        preview.measurement.exceeds_limit
                            ? 'font-medium text-red-600 dark:text-red-400'
                            : 'text-surface-500 dark:text-surface-400'
                    "
                >
                    Codificación: {{ preview.measurement.encoding }} ·
                    {{ preview.measurement.units }} unidades. Máximo permitido:
                    {{ preview.measurement.max_segments }} segmentos.
                </p>

                <Message
                    v-if="preview.measurement?.exceeds_limit"
                    severity="error"
                    :closable="false"
                    role="alert"
                    >El mensaje resultante supera el máximo permitido de
                    {{ preview.measurement.max_segments }} segmentos SMS.
                    Selecciona otra plantilla o reduce su longitud antes de
                    simular o enviar.</Message
                >

                <p class="text-xs text-surface-500 dark:text-surface-400">
                    {{ preview.notice }}
                </p>
            </template>
        </template>
    </div>
</template>
