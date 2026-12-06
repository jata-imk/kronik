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
                Elegir una prueba no activa canales ni automatizaciones.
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
            >Puedes consultar las pruebas disponibles. Solicita al responsable
            del equipo permiso para ejecutarlas.</Message
        >
        <template v-if="selected === 'email'">
            <h3 class="font-semibold">Prueba técnica de correo</h3>
            <p class="text-sm">
                Envía un mensaje sin datos de clientes al destinatario
                autorizado. La aceptación por el servidor no confirma la llegada
                al buzón.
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
                        >El responsable técnico define este destinatario para el
                        entorno.</small
                    >
                </div>
                <Message v-if="!emailReady" severity="warn" :closable="false"
                    >La prueba requiere preparar el correo, aprobar y habilitar
                    el canal, definir el destinatario y permitir envíos en el
                    entorno. Puedes revisar estos requisitos en
                    Canales.</Message
                >
                <Message
                    v-if="Object.keys(form.errors).length"
                    severity="error"
                    :closable="false"
                    >{{ Object.values(form.errors).join(" ") }}</Message
                >
                <Button
                    type="submit"
                    label="Enviar prueba técnica de correo"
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
                Consulta al proveedor sin enviar mensajes. Esta comprobación
                conserva su función actual y no requiere abrir los envíos
                automáticos.
            </p>
            <Message v-if="!canCheck" severity="info" :closable="false"
                >Primero guarda la configuración del canal y solicita al
                responsable técnico que complete la conexión.</Message
            >
            <Button
                v-if="canTest"
                label="Comprobar conexión técnica"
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
                Una consulta correcta no confirma permiso de uso, capacidad de
                envío ni recepción por un destinatario.
            </p>
            <div
                v-if="selected === 'sms'"
                class="space-y-2 border-t border-surface-200 pt-5 dark:border-surface-700"
            >
                <h3 class="font-semibold">Envío de prueba SMS</h3>
                <Tag value="Todavía no disponible" severity="secondary" />
                <p class="text-sm">
                    Las pruebas SMS simuladas y reales desde la interfaz
                    pertenecen a la siguiente tarea. Aquí todavía no se envían
                    SMS ni se confirma su recepción.
                </p>
            </div>
        </template>
    </section>
</template>
