<script setup>
import { computed } from "vue";
const props = defineProps({
    selected: String,
    channels: Array,
    states: Array,
    canTest: Boolean,
    form: Object,
    checkForm: Object,
    sendingEnabled: Boolean,
    testRecipient: String,
});
defineEmits(["select", "send", "check"]);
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
const canCheck = computed(
    () =>
        !!current.value?.has_secret &&
        (props.selected !== "sms" || current.value?.provider === "labsmobile"),
);
const emailReady = computed(
    () =>
        props.sendingEnabled &&
        !!props.testRecipient &&
        !!state.value?.configured &&
        !!current.value?.enabled &&
        current.value?.eligibility === "approved",
);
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
                <Message v-if="!emailReady" severity="warn" :closable="false"
                    >Para enviar esta prueba es necesario completar los pasos
                    del canal de correo en Canales y contar con un destinatario
                    de prueba autorizado.</Message
                >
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
            <h3 class="font-semibold">
                Comprobar conexión {{ selected === "sms" ? "SMS" : "WhatsApp" }}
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
                :disabled="!canCheck"
                :loading="checkForm.processing"
                @click="$emit('check')"
            />
            <Message
                v-if="Object.keys(checkForm.errors).length"
                severity="error"
                :closable="false"
                >{{ Object.values(checkForm.errors).join(" ") }}</Message
            >
            <p class="text-xs text-surface-500">
                Una conexión exitosa no confirma que el canal esté aprobado ni
                garantiza que los mensajes lleguen al destinatario.
            </p>
            <div
                v-if="selected === 'sms'"
                class="space-y-2 border-t border-surface-200 pt-5 dark:border-surface-700"
            >
                <h3 class="font-semibold">Envío de prueba SMS</h3>
                <Tag value="Todavía no disponible" severity="secondary" />
                <p class="text-sm">
                    El envío de mensajes SMS de prueba aún no está disponible.
                    Por ahora solo puedes comprobar la conexión del servicio.
                </p>
            </div>
        </template>
    </section>
</template>
