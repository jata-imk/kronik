<script setup>
import { Link } from "@inertiajs/vue3";
import { computed } from "vue";
// info: OriginacionPoliticaService::resumen() contract (estado pendiente|vigente, mensaje, ubicacion, siguiente, accion).
const props = defineProps({ info: Object, consulta: Boolean });
const pendiente = computed(() => (props.info?.estado ?? (props.info?.existe ? "vigente" : "pendiente")) === "pendiente");
</script>
<template>
    <Message v-if="info" :severity="pendiente ? 'warn' : 'info'" :closable="false">
        <p class="font-semibold">{{ info.mensaje }}</p>
        <p>{{ info.ubicacion }}</p>
        <p v-if="pendiente">{{ info.siguiente }}</p>
        <Link v-if="info.accion" :href="route(info.accion.ruta, consulta ? {...info.accion.parametros, modo:'consulta'} : info.accion.parametros)" class="mt-2 inline-block underline">{{ consulta ? 'Consultar política' : info.accion.etiqueta }}</Link>
    </Message>
</template>
