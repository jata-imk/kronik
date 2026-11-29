<script setup>
import { computed, ref, watch } from "vue";
const props = defineProps({
    modelValue: { default: null },
    error: { type: String, default: "" },
    inputId: { type: String, default: undefined },
    pdfOnly: { type: Boolean, default: false },
    maxKb: { type: Number, default: 10240 },
    errorId: { type: String, default: undefined },
    describedBy: { type: String, default: undefined },
});
const emit = defineEmits(["update:modelValue", "clear-error"]);
const input = ref(null);
const localError = ref("");
const hasError = computed(() => Boolean(localError.value || props.error));
const ariaDescribedby = computed(() => [props.describedBy, hasError.value ? props.errorId : null].filter(Boolean).join(" ") || undefined);
const maxBytes = computed(() => props.maxKb * 1024);
const maxLabel = computed(() => (props.maxKb % 1024 === 0 ? `${props.maxKb / 1024} MB` : `${props.maxKb} KB`));
const acceptAttr = computed(() => (props.pdfOnly ? ".pdf,application/pdf" : ".pdf,.png,.jpg,.jpeg"));
const buttonLabel = computed(() => (props.pdfOnly ? "Seleccionar PDF" : "Seleccionar PDF o imagen"));
const emptyHint = computed(() => (props.pdfOnly ? `Sin archivo seleccionado. PDF de hasta ${maxLabel.value}.` : `Sin archivo seleccionado. PDF, JPG o PNG de hasta ${maxLabel.value}.`));
function clear() {
    emit("update:modelValue", null); emit("clear-error"); localError.value = "";
    if (input.value) input.value.value = "";
}
function select(event) {
    const file = event.target.files?.[0];
    clear();
    if (!file) return;
    if (props.pdfOnly ? !/\.pdf$/i.test(file.name) : !/\.(pdf|png|jpe?g)$/i.test(file.name)) {
        localError.value = props.pdfOnly ? "Selecciona un archivo PDF." : "Selecciona un archivo PDF, JPG o PNG.";
    } else if (file.size > maxBytes.value) {
        localError.value = `El archivo no debe superar ${maxLabel.value}.`;
    } else {
        emit("update:modelValue", file);
    }
}
watch(() => props.modelValue, value => { if (!value && input.value) input.value.value = ""; });
</script>
<template>
    <div class="min-w-0 space-y-2">
        <input ref="input" :id="inputId" type="file" :accept="acceptAttr" class="sr-only" tabindex="-1" :aria-label="inputId ? undefined : buttonLabel" :aria-invalid="hasError ? 'true' : undefined" :aria-describedby="ariaDescribedby" @change="select" />
        <div class="flex min-w-0 flex-wrap items-center gap-2"><Button type="button" :label="buttonLabel" icon="pi pi-upload" :severity="hasError ? 'danger' : undefined" :aria-invalid="hasError ? 'true' : undefined" :aria-describedby="ariaDescribedby" @click="input.click()" /><Button v-if="modelValue" type="button" label="Quitar selección" severity="secondary" text @click="clear" /></div>
        <p v-if="modelValue" class="break-all text-sm">{{ modelValue.name }}</p>
        <p v-else class="text-sm text-surface-500">{{ emptyHint }}</p>
        <div class="min-h-6"><Message v-if="localError || error" :id="errorId" severity="error" size="small" :closable="false" class="break-words">{{ localError || error }}</Message></div>
    </div>
</template>
