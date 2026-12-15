<script setup>
import { Link } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import Captura from "./Partials/Captura.vue";

defineProps({
    capturas: Object,
    seleccion: Object,
    candidatos: Array,
    modo: String,
    contexto: Array,
    puedeCapturar: Boolean,
    puedeRevisar: Boolean,
    puedeRevisarInstitucional: Boolean,
    puedeResolver: Boolean,
});

const estados = {
    registrada: "Registrada",
    vinculada: "Identidad vinculada",
    pendiente: "Vinculación pendiente",
};
</script>

<template>
    <AppLayout title="Prospectos">
    <template #card-content>
    <section class="mx-auto grid max-w-6xl gap-4 p-4">
        <h1 class="text-2xl font-semibold">Prospectos</h1>
        <nav aria-label="Secciones de Prospectos" class="flex flex-wrap gap-4">
            <Link :href="route('prospectos.index')" :aria-current="modo === 'capturas' ? 'page' : undefined">Capturas</Link>
            <Link v-if="puedeRevisar" :href="route('prospectos.index', { modo: 'revision' })" :aria-current="modo === 'revision' ? 'page' : undefined">Revisión de sucursal</Link>
            <Link v-if="puedeRevisarInstitucional" :href="route('prospectos.index', { modo: 'institucional' })" :aria-current="modo === 'institucional' ? 'page' : undefined">Revisión institucional</Link>
        </nav>
        <Captura
            :key="JSON.stringify([contexto, modo, seleccion?.id])"
            :seleccion="seleccion" :candidatos="candidatos" :modo="modo"
            :contexto="contexto"
            :puede-capturar="puedeCapturar" :puede-resolver="puedeResolver"
        />
        <div class="card grid gap-3">
            <h2 class="text-lg font-semibold">{{ modo === "capturas" ? "Capturas de la sucursal" : "Vinculaciones pendientes" }}</h2>
            <p v-if="!capturas.data.length">Todavía no hay registros para mostrar.</p>
            <ul v-else class="grid gap-2">
                <li v-for="captura in capturas.data" :key="captura.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200 py-2 dark:border-surface-700">
                    <Link :href="route('prospectos.index', { modo, captura: captura.id, page: capturas.current_page })" class="break-all font-medium">
                        {{ captura.nombre }}
                    </Link>
                    <Tag :value="estados[captura.estado]" :severity="captura.estado === 'pendiente' ? 'warn' : 'success'" />
                </li>
            </ul>
            <nav v-if="capturas.last_page > 1" aria-label="Páginas de prospectos" class="flex flex-wrap items-center gap-4">
                <Link v-if="capturas.prev_page_url" :href="capturas.prev_page_url">Anterior</Link>
                <span>Página {{ capturas.current_page }} de {{ capturas.last_page }}</span>
                <Link v-if="capturas.next_page_url" :href="capturas.next_page_url">Siguiente</Link>
            </nav>
        </div>
    </section>
    </template>
    </AppLayout>
</template>
