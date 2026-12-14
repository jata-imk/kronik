<script setup>
import FieldHelp from "@/Components/FieldHelp.vue";
import { computed } from "vue";

const props = defineProps({
    fromName: { type: String, default: "" },
    replyTo: { type: String, default: "" },
    defaultFromName: { type: String, default: "Kronik" },
    errors: { type: Object, default: () => ({}) },
    editing: { type: Boolean, default: false },
});

const emit = defineEmits(["update:fromName", "update:replyTo"]);

const fallbackName = computed(() => props.defaultFromName?.trim() || "Kronik");
const fromNameDescribedBy = computed(() =>
    props.errors.from_name
        ? "channel-from-name-error channel-from-name-help"
        : "channel-from-name-help",
);
const replyToDescribedBy = computed(() =>
    props.errors.reply_to
        ? "channel-reply-to-error channel-reply-to-help"
        : "channel-reply-to-help",
);

function updateFromName(value) {
    if (!props.editing) return;
    emit("update:fromName", value ?? "");
}

function updateReplyTo(value) {
    if (!props.editing) return;
    emit("update:replyTo", value ?? "");
}
</script>

<template>
    <div class="grid min-w-0 gap-4 sm:col-span-2 sm:grid-cols-2">
        <div class="grid min-w-0 gap-2">
            <div class="flex items-center gap-1">
                <label for="channel-from-name"
                    >Nombre visible del remitente</label
                >
                <FieldHelp
                    title="Nombre visible del remitente"
                    description="Es el nombre que verán tus clientes al recibir un correo de este equipo. Es opcional."
                    :example="fallbackName"
                    note="Si lo dejas vacío, se mostrará automáticamente el nombre de la empresa."
                />
            </div>
            <InputText
                id="channel-from-name"
                :modelValue="fromName"
                :readonly="!editing"
                :invalid="!!errors.from_name"
                :placeholder="fallbackName"
                maxlength="120"
                autocomplete="off"
                :aria-describedby="fromNameDescribedBy"
                @update:modelValue="updateFromName"
            />
            <small
                v-if="errors.from_name"
                id="channel-from-name-error"
                role="alert"
                class="text-red-600 dark:text-red-400"
                >{{ errors.from_name }}</small
            >
            <small
                id="channel-from-name-help"
                class="text-surface-500 dark:text-surface-400"
                >Opcional. Si lo dejas vacío, se mostrará «{{
                    fallbackName
                }}».</small
            >
        </div>
        <div class="grid min-w-0 gap-2">
            <div class="flex items-center gap-1">
                <label for="channel-reply-to">Correo para respuestas</label>
                <FieldHelp
                    title="Correo para respuestas"
                    description="Si un cliente responde al correo recibido, su respuesta llegará a esta dirección. Puedes usar cualquier correo válido, incluso una cuenta personal o de Gmail."
                    example="atencion@tuempresa.com"
                    note="Los correos siempre salen desde la cuenta institucional verificada, por lo que indicar otro correo aquí no afecta la entrega."
                />
            </div>
            <InputText
                id="channel-reply-to"
                :modelValue="replyTo"
                type="email"
                :readonly="!editing"
                :invalid="!!errors.reply_to"
                placeholder="ej. atencion@tuempresa.com"
                maxlength="255"
                autocomplete="off"
                :aria-describedby="replyToDescribedBy"
                @update:modelValue="updateReplyTo"
            />
            <small
                v-if="errors.reply_to"
                id="channel-reply-to-error"
                role="alert"
                class="text-red-600 dark:text-red-400"
                >{{ errors.reply_to }}</small
            >
            <small
                id="channel-reply-to-help"
                class="text-surface-500 dark:text-surface-400"
                >Opcional. Si un cliente responde, su mensaje llegará a este
                correo.</small
            >
        </div>
    </div>
</template>
