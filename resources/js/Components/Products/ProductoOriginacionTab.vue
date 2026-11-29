<script setup>
import { Link } from "@inertiajs/vue3";
import { computed } from "vue";
// Read-only summary inside the product version editor; the policy itself is versioned on its own page.
// consulta: the product editor is read-only, so the link only opens the policy in consultation mode.
const props = defineProps({ version: { type: Object, default: null }, consulta: Boolean });
const info = computed(() => props.version?.originacion ?? null);
const enlace = computed(() => info.value?.accion && (props.consulta ? { ...info.value.accion, parametros: { ...info.value.accion.parametros, modo: "consulta" }, etiqueta: "Consultar política" } : info.value.accion));
const pendiente = computed(() => info.value?.estado === "pendiente" || (info.value && !info.value.estado && !info.value.existe));
</script>
<template>
    <div class="space-y-4 pt-3">
        <Message v-if="!version" severity="info" :closable="false">La política de originación se configura por versión. Guarda el borrador del producto y vuelve a esta pestaña para configurarla.</Message>
        <template v-else-if="info">
            <div class="flex flex-wrap items-center gap-3">
                <Tag :severity="pendiente ? 'warn' : 'success'" :value="pendiente ? 'Política pendiente' : 'Política vigente ' + info.numero" />
                <span class="text-sm">Versión de producto {{ version.numero }}</span>
            </div>
            <p>{{ info.mensaje }}</p>
            <p class="text-sm text-surface-600 dark:text-surface-300">{{ info.ubicacion }}</p>
            <p v-if="pendiente" class="text-sm">{{ info.siguiente }}</p>
            <p v-if="consulta && pendiente && info.accion?.parametros?.modo === 'nueva'" class="text-sm">Esta es una consulta del producto: abre la política y usa «Crear política» para configurarla.</p>
            <p v-if="info.herencia_disponible" class="text-sm">Puedes heredar la política vigente de la versión anterior de este producto o empezar con un perfil. Ambas opciones solo preparan el formulario y exigen tu confirmación.</p>
            <Message v-if="info.version_retirada" severity="info" :closable="false">Versión retirada: su política e historia se consultan; no se crean políticas nuevas.</Message>
            <Link v-if="enlace" :href="route(enlace.ruta, enlace.parametros)" class="inline-flex items-center gap-2 font-semibold text-primary underline"><i class="pi pi-sliders-h" aria-hidden="true" />{{ enlace.etiqueta }}</Link>
            <p v-else class="text-sm">Necesitas permiso de consulta de productos para abrir la política.</p>
        </template>
    </div>
</template>
