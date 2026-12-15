<script setup>
import { computed } from "vue";
import {
    canCheckChannelConnection,
    isEmailTestReady,
} from "./channelFormConfig";

const props = defineProps({
    selected: String,
    channels: Array,
    states: Array,
    canManage: Boolean,
    canTest: Boolean,
    form: Object,
    checkForm: Object,
    smsTestForm: { type: Object, default: null },
    controlledTestsEnabled: { type: Boolean, default: false },
    testRecipient: String,
    smsTest: { type: Object, default: null },
    smsTestResult: { type: Object, default: null },
    smsRecipientKey: { type: String, default: "" },
    whatsappTestForm: { type: Object, default: null },
    whatsappTestEnabled: { type: Boolean, default: false },
    whatsappTestMessageId: { type: String, default: null },
});

defineEmits([
    "select",
    "send",
    "sendWhatsAppTest",
    "check",
    "update:smsRecipientKey",
    "runSmsTest",
    "goToChannels",
]);

const options = [
    { label: "Correo", value: "email" },
    { label: "SMS", value: "sms" },
    { label: "WhatsApp", value: "whatsapp" },
];
const current = computed(() =>
    props.channels.find((item) => item.channel === props.selected),
);
const state = computed(() =>
    props.states.find((item) => item.channel === props.selected),
);
const canCheck = computed(() =>
    canCheckChannelConnection(props.selected, current.value),
);
const emailReady = computed(() =>
    isEmailTestReady({
        controlledTestsEnabled: props.controlledTestsEnabled,
        testRecipient: props.testRecipient,
        channelRecord: current.value,
        channelState: state.value,
    }),
);
const smsBusy = computed(
    () => !!props.smsTestForm?.processing || !!props.checkForm?.processing,
);
const smsFormErrors = computed(() =>
    Object.entries(props.smsTestForm?.errors || {})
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
            <label for="test-channel">Canal de prueba</label
            ><Select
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
            >Puedes consultar las pruebas disponibles, pero no tienes permiso
            para ejecutarlas en este equipo.</Message
        >
        <template v-if="selected === 'email'">
            <h3 class="font-semibold">Correo de prueba</h3>
            <p class="text-sm">
                Envía un mensaje de prueba sin datos de clientes al destinatario
                autorizado. Que el servicio acepte el correo no confirma que
                haya llegado a la bandeja de entrada.
            </p>
            <form
                v-if="canTest"
                class="space-y-4"
                @submit.prevent="$emit('send')"
            >
                <div class="grid gap-2">
                    <label for="test-recipient">Destinatario autorizado</label
                    ><InputText
                        id="test-recipient"
                        :modelValue="testRecipient"
                        type="email"
                        :invalid="!!form.errors.recipient"
                        readonly
                    /><small
                        >Este destinatario autorizado se define en la
                        configuración general del sistema.</small
                    >
                </div>
                <Message v-if="!emailReady" severity="warn" :closable="false">{{
                    controlledTestsEnabled
                        ? "Para enviar esta prueba es necesario completar los pasos del canal de correo en Canales y contar con un destinatario de prueba autorizado."
                        : "Las pruebas de correo están desactivadas en el sistema."
                }}</Message>
                <Message
                    v-if="Object.keys(form.errors).length"
                    severity="error"
                    :closable="false"
                    >{{ Object.values(form.errors).join(" ") }}</Message
                >
                <Button
                    type="submit"
                    label="Enviar correo de prueba"
                    :disabled="!emailReady"
                    :loading="form.processing"
                />
            </form>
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

            <form
                v-if="selected === 'whatsapp' && whatsappTestForm"
                class="space-y-4 border-t border-surface-200 pt-5 dark:border-surface-700"
                @submit.prevent="$emit('sendWhatsAppTest')"
            >
                <div class="space-y-1">
                    <h3 class="font-semibold">Enviar prueba WhatsApp</h3>
                    <p class="text-sm text-surface-600 dark:text-surface-300">
                        Usa datos ficticios, la plantilla aprobada del equipo y
                        solo el número permitido en el entorno. Esta prueba es
                        independiente de los envíos automáticos; la aceptación
                        de Meta no confirma entrega.
                    </p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <label
                            for="whatsapp-test-recipient"
                            class="text-sm font-medium"
                            >Destinatario autorizado en formato
                            internacional</label
                        >
                        <InputText
                            id="whatsapp-test-recipient"
                            v-model="whatsappTestForm.recipient"
                            type="tel"
                            inputmode="tel"
                            autocomplete="off"
                            placeholder="+525512345678"
                            :invalid="!!whatsappTestForm.errors?.recipient"
                            required
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <label
                            for="whatsapp-test-event"
                            class="text-sm font-medium"
                            >Plantilla del evento</label
                        >
                        <Select
                            inputId="whatsapp-test-event"
                            aria-label="Plantilla del evento"
                            v-model="whatsappTestForm.event_type"
                            :options="[
                                {
                                    label: 'Pago recibido',
                                    value: 'payment_received',
                                },
                                {
                                    label: 'Próximo vencimiento',
                                    value: 'upcoming_due',
                                },
                            ]"
                            optionLabel="label"
                            optionValue="value"
                        />
                    </div>
                </div>

                <div v-if="canTest">
                    <Button
                        type="submit"
                        label="Enviar una prueba"
                        icon="pi pi-send"
                        :disabled="
                            whatsappTestForm.processing ||
                            !whatsappTestEnabled ||
                            !current?.has_secret
                        "
                        :loading="whatsappTestForm.processing"
                    />
                </div>

                <p
                    v-if="whatsappTestMessageId"
                    class="break-all text-sm text-surface-700 dark:text-surface-200"
                >
                    Referencia de aceptación Meta: {{ whatsappTestMessageId }}
                </p>

                <Message
                    v-if="!whatsappTestEnabled"
                    severity="warn"
                    :closable="false"
                    >La prueba está desactivada: configura el destinatario
                    permitido y habilita la prueba en el entorno.</Message
                >

                <Message
                    v-if="Object.keys(whatsappTestForm.errors || {}).length"
                    severity="error"
                    :closable="false"
                    >{{
                        Object.values(whatsappTestForm.errors).join(" ")
                    }}</Message
                >
            </form>

            <div
                v-if="selected === 'sms' && smsTest"
                class="space-y-4 border-t border-surface-200 pt-5 dark:border-surface-700"
            >
                <div class="space-y-1">
                    <h3 class="font-semibold">Prueba de envío SMS</h3>
                    <p class="text-sm text-surface-600 dark:text-surface-300">
                        Comprueba el mensaje de prueba antes de activar avisos.
                        Puedes simular el envío sin costo o enviar un SMS real a
                        un teléfono autorizado.
                    </p>
                </div>

                <div
                    class="rounded-lg border border-surface-200 bg-surface-50 p-4 dark:border-surface-700 dark:bg-surface-900"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <span
                            class="text-xs font-medium uppercase tracking-wide text-surface-500 dark:text-surface-400"
                        >
                            Mensaje de prueba
                        </span>
                        <div class="flex flex-wrap items-center gap-2">
                            <Tag value="Canal: SMS" severity="secondary" />
                            <Tag
                                :value="`${smsTest.segments} ${smsTest.segments === 1 ? 'segmento estimado' : 'segmentos estimados'} (máximo ${smsTest.max_segments})`"
                                severity="secondary"
                            />
                        </div>
                    </div>
                    <p
                        class="mt-2 text-sm text-surface-800 dark:text-surface-100"
                    >
                        {{ smsTest.message }}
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
                                :disabled="!smsTest.can_simulate || smsBusy"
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
                                        smsTest.can_send_real
                                            ? 'Disponible'
                                            : 'Requiere preparación'
                                    "
                                    :severity="
                                        smsTest.can_send_real
                                            ? 'success'
                                            : 'secondary'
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
                                    @click="$emit('goToChannels')"
                                />
                            </div>
                        </div>

                        <div v-if="canTest">
                            <Button
                                type="button"
                                label="Enviar SMS a mi teléfono de prueba"
                                icon="pi pi-send"
                                :disabled="
                                    !smsTest.can_send_real ||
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
