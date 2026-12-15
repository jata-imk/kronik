<script setup>
import { Link } from "@inertiajs/vue3";
import { computed, ref, watch } from "vue";
import TestPreviewCard from "./TestPreviewCard.vue";
import {
    canCheckChannelConnection,
    isEmailTestReady,
} from "./channelFormConfig";
import {
    DEFAULT_CHANNELS,
    DEFAULT_EVENTS,
    labelFromCatalog,
    resolveCatalogList,
} from "./communicationCatalogDefaults";

const props = defineProps({
    catalog: { type: Object, default: null },
    selected: String,
    channels: Array,
    states: Array,
    rules: { type: Array, default: () => [] },
    templates: { type: Array, default: () => [] },
    canManage: Boolean,
    canTest: Boolean,
    canReadTemplates: { type: Boolean, default: false },
    form: Object,
    checkForm: Object,
    smsTestForm: { type: Object, default: null },
    controlledTestsEnabled: { type: Boolean, default: false },
    testRecipient: String,
    emailTest: { type: Object, default: null },
    smsTest: { type: Object, default: null },
    smsTestResult: { type: Object, default: null },
    smsRecipientKey: { type: String, default: "" },
    sourceMode: { type: String, default: "default" },
    templateId: { type: [Number, null], default: null },
    renderMode: { type: String, default: "sample" },
    whatsappEventType: { type: String, default: "" },
    previewIdentity: { type: [String, Number], default: "" },
});

const emit = defineEmits([
    "select",
    "send",
    "check",
    "update:smsRecipientKey",
    "update:sourceMode",
    "update:templateId",
    "update:renderMode",
    "update:whatsappEventType",
    "previewState",
    "runSmsTest",
    "goToChannels",
]);

const options = computed(() =>
    resolveCatalogList(props.catalog?.channels, DEFAULT_CHANNELS),
);
const eventsCatalog = computed(() =>
    resolveCatalogList(props.catalog?.events, DEFAULT_EVENTS),
);
const sourceOptions = [
    { label: "Mensaje fijo de prueba", value: "default" },
    { label: "Plantilla activa", value: "template" },
];
const renderModeOptions = [
    { label: "Datos de ejemplo", value: "sample" },
    { label: "Marcadores sin sustituir", value: "placeholders" },
];

const previewState = ref({
    loading: false,
    error: "",
    exceedsSmsLimit: false,
    available: true,
});

function handlePreviewState(state) {
    previewState.value = state;
    emit("previewState", state);
}

watch(
    () => props.selected,
    () => {
        previewState.value = {
            loading: false,
            error: "",
            exceedsSmsLimit: false,
            available: true,
        };
    },
);

const current = computed(() =>
    props.channels.find((item) => item.channel === props.selected),
);
const state = computed(() =>
    props.states.find((item) => item.channel === props.selected),
);
const canCheck = computed(() =>
    canCheckChannelConnection(props.selected, current.value),
);
const compatibleTemplates = computed(() =>
    (props.templates || [])
        .filter((item) => item.channel === props.selected)
        .map((item) => ({
            label: `${item.name} · V${item.active_version?.number}`,
            value: item.id,
        })),
);
const whatsappEventOptions = computed(() =>
    (props.rules || [])
        .filter((item) => item.channel === "whatsapp")
        .map((item) => ({
            label: labelFromCatalog(
                eventsCatalog.value,
                item.event_type,
                item.event_type,
            ),
            value: item.event_type,
        })),
);
const effectiveWhatsappEvent = computed(() => {
    const valid = whatsappEventOptions.value.some(
        (item) => item.value === props.whatsappEventType,
    );
    return valid
        ? props.whatsappEventType
        : whatsappEventOptions.value[0]?.value || "";
});
const effectiveEmailRecipient = computed(
    () => props.emailTest?.recipient ?? props.testRecipient,
);
const emailReady = computed(() =>
    isEmailTestReady({
        controlledTestsEnabled: props.controlledTestsEnabled,
        testRecipient: effectiveEmailRecipient.value,
        channelRecord: current.value,
        channelState: state.value,
        emailTest: props.emailTest,
    }),
);
const emailBlockers = computed(() => {
    if (Array.isArray(props.emailTest?.blockers)) {
        return props.emailTest.blockers;
    }
    if (emailReady.value) return [];
    return [
        props.controlledTestsEnabled
            ? "Para enviar esta prueba es necesario completar los pasos del canal de correo en Canales y contar con un destinatario de prueba autorizado."
            : "Las pruebas de correo están desactivadas en el sistema.",
    ];
});
const defaultInitialPreview = computed(() => {
    if (props.selected === "email") {
        return {
            channel: "email",
            available: true,
            source: "default",
            format: "text",
            subject:
                props.emailTest?.default_subject ??
                "Correo de prueba de Kronik",
            body:
                props.emailTest?.default_body ??
                "Este es un correo de prueba enviado desde Kronik. No contiene datos de clientes.",
            envelope: props.emailTest
                ? {
                      from_name: props.emailTest.from_name,
                      reply_to: props.emailTest.reply_to,
                  }
                : null,
            notice: "Vista previa del mensaje fijo de prueba. No contiene datos de clientes ni activa envíos automáticos.",
        };
    }

    if (props.selected === "sms" && props.smsTest) {
        return {
            channel: "sms",
            available: true,
            source: "default",
            format: "text",
            body: props.smsTest.message,
            measurement: {
                encoding: props.smsTest.encoding ?? "GSM-7",
                units:
                    props.smsTest.units ?? props.smsTest.message?.length ?? 0,
                segments: props.smsTest.segments,
                max_segments: props.smsTest.max_segments,
                exceeds_limit:
                    props.smsTest.segments < 1 ||
                    props.smsTest.segments > props.smsTest.max_segments,
            },
            notice: "Vista previa del mensaje fijo de prueba SMS. No contiene datos de clientes ni consume saldo.",
        };
    }

    return null;
});
const templateSelectionBlocked = computed(
    () =>
        props.selected !== "whatsapp" &&
        props.sourceMode === "template" &&
        (!props.templateId ||
            previewState.value.loading ||
            !!previewState.value.error),
);
const smsExceedsLimit = computed(
    () => props.selected === "sms" && previewState.value.exceedsSmsLimit,
);
const emailCanSend = computed(
    () => emailReady.value && !templateSelectionBlocked.value,
);
const smsCanSimulate = computed(
    () =>
        !!props.smsTest?.can_simulate &&
        !templateSelectionBlocked.value &&
        !smsExceedsLimit.value,
);
const smsCanSendReal = computed(
    () =>
        !!props.smsTest?.can_send_real &&
        !templateSelectionBlocked.value &&
        !smsExceedsLimit.value,
);
const smsBusy = computed(
    () => !!props.smsTestForm?.processing || !!props.checkForm?.processing,
);
const smsFormErrors = computed(() =>
    Object.entries(props.smsTestForm?.errors || {})
        .filter(([key]) => key !== "team_id")
        .map(([, value]) => value),
);
const emailFormErrors = computed(() =>
    Object.entries(props.form?.errors || {})
        .filter(([key]) => key !== "team_id")
        .map(([, value]) => value),
);
const smsResultMeta = computed(() => {
    const result = props.smsTestResult;
    if (!result) return null;
    if (result.status === "simulated") {
        return {
            tag: "Simulación completada",
            severity: "info",
            message:
                "La simulación se completó sin contactar al proveedor ni consumir saldo. No se envió ningún SMS.",
        };
    }
    if (result.status === "accepted") {
        return {
            tag: "Aceptado por el proveedor",
            severity: "success",
            message: `El proveedor aceptó el mensaje para envío al teléfono terminado en ${result.recipient_last4}. Que el proveedor lo acepte no confirma su entrega: revisa el teléfono para confirmar que haya llegado.`,
        };
    }
    if (result.status === "failed") {
        return {
            tag: "No aceptado",
            severity: "danger",
            message:
                "El proveedor rechazó el mensaje de prueba. Revisa la conexión, el remitente o el saldo disponible antes de intentar de nuevo.",
        };
    }
    return {
        tag: "Resultado incierto",
        severity: "warn",
        message:
            "No fue posible confirmar si el proveedor aceptó el mensaje. No se volvió a enviar automáticamente. Revisa el teléfono y el historial del proveedor antes de intentar de nuevo.",
    };
});
</script>

<template>
    <section class="max-w-3xl space-y-5" aria-labelledby="tests-title">
        <div>
            <h2 id="tests-title" class="text-lg font-semibold">
                Comprueba antes de usar
            </h2>
            <p class="mt-1 text-sm text-surface-500 dark:text-surface-400">
                Realizar una prueba no activa canales ni avisos automáticos.
            </p>
        </div>
        <div class="grid max-w-sm gap-2">
            <label for="test-channel">Canal de prueba</label>
            <Select
                inputId="test-channel"
                aria-label="Canal de prueba"
                :modelValue="selected"
                :options="options"
                optionLabel="label"
                optionValue="value"
                @update:modelValue="$emit('select', $event)"
            />
        </div>
        <Message v-if="!canTest" severity="info" :closable="false"
            >Puedes consultar las pruebas disponibles y la vista previa del
            contenido, pero no tienes permiso para ejecutarlas en este
            equipo.</Message
        >

        <div
            v-if="selected === 'email' || selected === 'sms'"
            class="space-y-4 rounded-lg border border-surface-200 p-4 dark:border-surface-700"
        >
            <div class="space-y-1">
                <h3 class="font-semibold">Contenido de la prueba</h3>
                <p class="text-sm text-surface-600 dark:text-surface-300">
                    Elige el mensaje fijo de prueba o una plantilla activa del
                    canal para previsualizar exactamente lo que se enviará, sin
                    datos reales de clientes.
                </p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <label for="test-source-mode">Tipo de contenido</label>
                    <Select
                        inputId="test-source-mode"
                        aria-label="Tipo de contenido"
                        :modelValue="sourceMode"
                        :options="sourceOptions"
                        optionLabel="label"
                        optionValue="value"
                        @update:modelValue="$emit('update:sourceMode', $event)"
                    />
                </div>
                <div v-if="sourceMode === 'template'" class="grid gap-2">
                    <label for="test-render-mode">Campos de ejemplo</label>
                    <Select
                        inputId="test-render-mode"
                        aria-label="Campos de ejemplo"
                        :modelValue="renderMode"
                        :options="renderModeOptions"
                        optionLabel="label"
                        optionValue="value"
                        @update:modelValue="$emit('update:renderMode', $event)"
                    />
                </div>
            </div>
            <div v-if="sourceMode === 'template'" class="grid gap-2">
                <template v-if="compatibleTemplates.length">
                    <label for="test-template-id">Plantilla activa</label>
                    <Select
                        inputId="test-template-id"
                        aria-label="Plantilla activa"
                        :modelValue="templateId"
                        :options="compatibleTemplates"
                        optionLabel="label"
                        optionValue="value"
                        placeholder="Selecciona una plantilla activa"
                        @update:modelValue="$emit('update:templateId', $event)"
                    />
                </template>
                <Message v-else severity="info" :closable="false">
                    <span>No hay plantillas activas para este canal.</span>
                    <Link
                        v-if="canReadTemplates"
                        :href="
                            route('notificaciones.index', {
                                channel: selected,
                            })
                        "
                        class="ml-1 font-medium underline"
                        >Ir a Plantillas</Link
                    >
                </Message>
            </div>
        </div>

        <div
            v-if="selected === 'whatsapp' && whatsappEventOptions.length"
            class="grid gap-4 rounded-lg border border-surface-200 p-4 dark:border-surface-700 sm:grid-cols-2"
        >
            <div class="grid gap-2">
                <label for="test-whatsapp-event">Regla a previsualizar</label>
                <Select
                    inputId="test-whatsapp-event"
                    aria-label="Regla a previsualizar"
                    :modelValue="effectiveWhatsappEvent"
                    :options="whatsappEventOptions"
                    optionLabel="label"
                    optionValue="value"
                    @update:modelValue="
                        $emit('update:whatsappEventType', $event)
                    "
                />
            </div>
            <div class="grid gap-2">
                <label for="test-whatsapp-render-mode">Campos de ejemplo</label>
                <Select
                    inputId="test-whatsapp-render-mode"
                    aria-label="Campos de ejemplo"
                    :modelValue="renderMode"
                    :options="renderModeOptions"
                    optionLabel="label"
                    optionValue="value"
                    @update:modelValue="$emit('update:renderMode', $event)"
                />
            </div>
        </div>

        <TestPreviewCard
            :channel="selected"
            :sourceMode="sourceMode"
            :templateId="templateId"
            :renderMode="renderMode"
            :eventType="effectiveWhatsappEvent"
            :identity="previewIdentity"
            :initialPreview="defaultInitialPreview"
            @preview-state="handlePreviewState"
        />

        <template v-if="selected === 'email'">
            <div class="space-y-4">
                <div class="space-y-1">
                    <h3 class="font-semibold">Correo de prueba</h3>
                    <p class="text-sm text-surface-600 dark:text-surface-300">
                        Envía un mensaje de prueba sin datos de clientes al
                        destinatario autorizado. Que el servicio acepte el
                        correo no confirma que haya llegado a la bandeja de
                        entrada.
                    </p>
                </div>
                <Message
                    v-if="!emailReady && emailBlockers.length"
                    severity="warn"
                    :closable="false"
                >
                    <ul
                        v-if="emailBlockers.length > 1"
                        class="m-0 list-disc space-y-1 pl-4 text-sm"
                    >
                        <li v-for="reason in emailBlockers" :key="reason">
                            {{ reason }}
                        </li>
                    </ul>
                    <span v-else>{{ emailBlockers[0] }}</span>
                </Message>
                <div v-if="canManage && emailTest?.channel_setup_required">
                    <Button
                        type="button"
                        label="Ir a Canales"
                        icon="pi pi-sliders-h"
                        severity="secondary"
                        outlined
                        size="small"
                        @click="$emit('goToChannels', 'email')"
                    />
                </div>
                <form
                    v-if="canTest"
                    class="space-y-4"
                    @submit.prevent="$emit('send')"
                >
                    <div class="grid gap-2">
                        <label for="test-recipient"
                            >Destinatario autorizado</label
                        >
                        <InputText
                            id="test-recipient"
                            :modelValue="effectiveEmailRecipient"
                            type="email"
                            :invalid="!!form.errors.recipient"
                            readonly
                        />
                        <small
                            >Este destinatario autorizado se define en la
                            configuración general del sistema.</small
                        >
                    </div>
                    <Message
                        v-if="emailFormErrors.length"
                        severity="error"
                        :closable="false"
                        >{{ emailFormErrors.join(" ") }}</Message
                    >
                    <Button
                        type="submit"
                        label="Enviar correo de prueba"
                        icon="pi pi-send"
                        :disabled="!emailCanSend"
                        :loading="form.processing"
                    />
                </form>
            </div>
        </template>
        <template v-else>
            <div class="space-y-3">
                <h3 class="font-semibold">
                    Comprobar conexión
                    {{ selected === "sms" ? "SMS" : "WhatsApp" }}
                </h3>
                <p class="text-sm">
                    Verifica que el servicio responda sin enviar mensajes a
                    clientes. No activa los avisos automáticos.
                </p>
                <Message v-if="!canCheck" severity="info" :closable="false">{{
                    selected === "sms"
                        ? "Primero guarda el canal en la pestaña Canales y asegúrate de que el servicio SMS esté conectado."
                        : "Primero completa la configuración y la conexión de este canal en la pestaña Canales."
                }}</Message>
                <Button
                    v-if="canTest"
                    label="Comprobar conexión"
                    icon="pi pi-link"
                    severity="secondary"
                    outlined
                    :disabled="!canCheck || smsBusy"
                    :loading="checkForm.processing"
                    @click="$emit('check')"
                />
                <Message
                    v-if="Object.keys(checkForm.errors).length"
                    severity="error"
                    :closable="false"
                    >{{ Object.values(checkForm.errors).join(" ") }}</Message
                >
                <p class="text-xs text-surface-500 dark:text-surface-400">
                    Una conexión exitosa no confirma que el canal esté aprobado
                    ni garantiza que los mensajes lleguen al destinatario.
                </p>
            </div>

            <div
                v-if="selected === 'sms' && smsTest"
                class="space-y-4 border-t border-surface-200 pt-5 dark:border-surface-700"
            >
                <div class="space-y-1">
                    <h3 class="font-semibold">Prueba de envío SMS</h3>
                    <p class="text-sm text-surface-600 dark:text-surface-300">
                        Comprueba el mensaje antes de activar avisos. Puedes
                        simular el envío sin costo o enviar un SMS real a un
                        teléfono autorizado.
                    </p>
                </div>

                <div
                    v-if="smsResultMeta"
                    data-testid="sms-test-result"
                    :role="
                        smsResultMeta.severity === 'danger' ||
                        smsResultMeta.severity === 'warn'
                            ? 'alert'
                            : 'status'
                    "
                    aria-live="polite"
                    class="space-y-2 rounded-lg border border-surface-200 p-4 dark:border-surface-700"
                >
                    <div class="flex flex-wrap items-center gap-2">
                        <Tag
                            :value="smsResultMeta.tag"
                            :severity="smsResultMeta.severity"
                        />
                        <span
                            class="text-xs text-surface-500 dark:text-surface-400"
                        >
                            Referencia: {{ smsTestResult.correlation_id }}
                        </span>
                        <span
                            v-if="smsTestResult.template_name"
                            class="text-xs text-surface-500 dark:text-surface-400"
                        >
                            · Plantilla: {{ smsTestResult.template_name }}
                        </span>
                        <span
                            v-if="smsTestResult.recipient_mask"
                            class="text-xs text-surface-500 dark:text-surface-400"
                        >
                            · Destino: {{ smsTestResult.recipient_mask }}
                        </span>
                    </div>
                    <p class="text-sm text-surface-800 dark:text-surface-100">
                        {{ smsResultMeta.message }}
                    </p>
                </div>

                <Message
                    v-if="smsFormErrors.length"
                    severity="error"
                    :closable="false"
                    >{{ smsFormErrors.join(" ") }}</Message
                >

                <div class="grid gap-4 md:grid-cols-2">
                    <div
                        class="flex flex-col justify-between gap-4 rounded-lg border border-surface-200 p-4 dark:border-surface-700"
                    >
                        <div class="space-y-2">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h4 class="font-semibold">Simular envío</h4>
                                <Tag value="Sin costo" severity="info" />
                            </div>
                            <p
                                class="text-sm text-surface-600 dark:text-surface-300"
                            >
                                Valida el canal y el mensaje sin contactar al
                                proveedor ni consumir saldo. No envía ningún
                                SMS.
                            </p>
                            <Message
                                v-if="
                                    !smsTest.can_simulate &&
                                    smsTest.simulate_blockers?.length
                                "
                                severity="warn"
                                :closable="false"
                                >{{
                                    smsTest.simulate_blockers.join(" ")
                                }}</Message
                            >
                        </div>
                        <div v-if="canTest">
                            <Button
                                type="button"
                                label="Simular envío"
                                icon="pi pi-play"
                                severity="secondary"
                                :disabled="!smsCanSimulate || smsBusy"
                                :loading="
                                    smsTestForm?.processing &&
                                    smsTestForm?.mode === 'simulated'
                                "
                                @click="$emit('runSmsTest', 'simulated')"
                            />
                        </div>
                    </div>

                    <div
                        class="flex flex-col justify-between gap-4 rounded-lg border border-surface-200 p-4 dark:border-surface-700"
                    >
                        <div class="space-y-3">
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <h4 class="font-semibold">
                                    Envío real de prueba
                                </h4>
                                <Tag
                                    :value="
                                        smsCanSendReal
                                            ? 'Disponible'
                                            : 'Requiere preparación'
                                    "
                                    :severity="
                                        smsCanSendReal ? 'success' : 'secondary'
                                    "
                                />
                            </div>
                            <p
                                class="text-sm text-surface-600 dark:text-surface-300"
                            >
                                Envía un SMS real únicamente a un teléfono
                                autorizado para pruebas. Puede consumir saldo
                                del servicio y no activa los avisos automáticos.
                            </p>

                            <div
                                v-if="
                                    canTest &&
                                    smsTest.authorized_recipients?.length
                                "
                                class="grid gap-1.5"
                            >
                                <label
                                    for="sms-test-recipient"
                                    class="text-sm font-medium"
                                    >Teléfono autorizado</label
                                >
                                <InputText
                                    v-if="
                                        smsTest.authorized_recipients.length ===
                                        1
                                    "
                                    id="sms-test-recipient"
                                    :modelValue="
                                        smsTest.authorized_recipients[0].label
                                    "
                                    :invalid="
                                        !!smsTestForm?.errors?.recipient_key
                                    "
                                    readonly
                                />
                                <Select
                                    v-else
                                    inputId="sms-test-recipient"
                                    aria-label="Teléfono autorizado"
                                    :modelValue="smsRecipientKey"
                                    :options="smsTest.authorized_recipients"
                                    optionLabel="label"
                                    optionValue="key"
                                    :invalid="
                                        !!smsTestForm?.errors?.recipient_key
                                    "
                                    @update:modelValue="
                                        $emit('update:smsRecipientKey', $event)
                                    "
                                />
                                <small
                                    class="text-surface-500 dark:text-surface-400"
                                    >Los teléfonos autorizados se definen fuera
                                    de esta pantalla.</small
                                >
                            </div>

                            <p
                                v-if="canTest && smsTest.real_mode_enabled"
                                class="text-xs text-surface-500 dark:text-surface-400"
                            >
                                Intentos disponibles:
                                {{ smsTest.real_attempts_remaining }} de
                                {{ smsTest.real_max_attempts }} (cada
                                {{ smsTest.window_minutes }} min).
                            </p>

                            <Message
                                v-if="
                                    !smsTest.can_send_real &&
                                    smsTest.real_blockers?.length
                                "
                                severity="warn"
                                :closable="false"
                            >
                                <ul
                                    class="m-0 list-disc space-y-1 pl-4 text-sm"
                                >
                                    <li
                                        v-for="reason in smsTest.real_blockers"
                                        :key="reason"
                                    >
                                        {{ reason }}
                                    </li>
                                </ul>
                            </Message>

                            <div
                                v-if="
                                    canManage && smsTest.channel_setup_required
                                "
                            >
                                <Button
                                    type="button"
                                    label="Ir a Canales"
                                    icon="pi pi-sliders-h"
                                    severity="secondary"
                                    outlined
                                    size="small"
                                    @click="$emit('goToChannels', 'sms')"
                                />
                            </div>
                        </div>

                        <div v-if="canTest">
                            <Button
                                type="button"
                                label="Enviar SMS a mi teléfono de prueba"
                                icon="pi pi-send"
                                :disabled="
                                    !smsCanSendReal ||
                                    !smsRecipientKey ||
                                    smsBusy
                                "
                                :loading="
                                    smsTestForm?.processing &&
                                    smsTestForm?.mode === 'real'
                                "
                                @click="$emit('runSmsTest', 'real')"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </section>
</template>
