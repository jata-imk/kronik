<script setup>
import { computed } from "vue";

// Read-only view of an authorized assessment. Historical records may still carry
// methodology and sources from the previous capture; new ones only keep the comment.
const props = defineProps({ registro: { type: Object, required: true }, pld: Boolean, etiqueta: { type: String, default: "" }, encabezado: { type: String, default: "h3" } });
const resultados = { favorable: "Favorable", desfavorable: "Desfavorable", pendiente: "Pendiente", sin_observaciones: "Sin observaciones", bloqueada: "Bloqueada" };
const riesgos = { bajo: "Bajo", medio: "Medio", alto: "Alto", sin_determinar: "Sin determinar" };
const contenido = computed(() => props.registro.contenido ?? {});
const texto = valor => (typeof valor === "string" && valor.trim() !== "" ? valor : null);
</script>

<template>
    <div class="space-y-1 text-sm">
        <component :is="encabezado" class="text-base font-semibold">{{ resultados[registro.resultado] ?? registro.resultado }}<template v-if="etiqueta"> · {{ etiqueta }}</template></component>
        <p class="text-surface-600 dark:text-surface-300">
            {{ registro.actor?.name }} · {{ new Date(registro.created_at).toLocaleString("es-MX") }}<template v-if="registro.revision_numero"> · Revisión {{ registro.revision_numero }}</template>
        </p>
        <p v-if="pld && contenido.nivel_riesgo">Riesgo: {{ riesgos[contenido.nivel_riesgo] ?? contenido.nivel_riesgo }}</p>
        <p v-if="texto(contenido.fundamento)" class="whitespace-pre-wrap">Comentario: {{ contenido.fundamento }}</p>
        <p v-else class="text-surface-500">Sin comentario.</p>
        <p v-if="texto(contenido.metodologia)" class="whitespace-pre-wrap">Metodología: {{ contenido.metodologia }}</p>
        <p v-if="texto(contenido.fuentes)" class="whitespace-pre-wrap">Fuentes: {{ contenido.fuentes }}</p>
    </div>
</template>
