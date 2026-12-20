<script setup>
import { Link, useForm } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import Captura from "./Partials/Captura.vue";

const solicitud = useForm({});
const props = defineProps({
    puedeSolicitar: Boolean,
    personaId: Number,
    puedeCotizar: Boolean,
    puedeVerCotizaciones: Boolean,
    capturas: Object,
    seleccion: Object,
    candidatos: Array,
    revision: String,
    clienteId: Number,
    contexto: Array,
    puedeCapturar: Boolean,
    puedeResolver: Boolean,
});

let intento;
function iniciar() {
    if (!props.puedeSolicitar || solicitud.processing) return;
    const id = props.seleccion.id;
    if (intento?.captura_id !== id) intento = { captura_id: id, clave_creacion: crypto.randomUUID() };
    solicitud.transform(() => intento).post(route("solicitudes.store"), { onSuccess: () => { intento = null; } });
}

const estados = {
    registrada: "Registrada",
    vinculada: "Identidad vinculada",
    pendiente: "Identidad por confirmar",
};
</script>

<template>
    <AppLayout title="Prospectos">
    <template #card-content>
    <section class="mx-auto grid max-w-6xl gap-4 p-4">
        <h1 class="text-2xl font-semibold">Prospectos</h1>
        <div v-if="seleccion && (puedeSolicitar || puedeCotizar || puedeVerCotizaciones)" class="flex flex-wrap items-center gap-2">
            <Button v-if="puedeSolicitar" v-empresa-operacion="'capturar'" :loading="solicitud.processing" :label="'Nueva solicitud para ' + seleccion.nombre" @click="iniciar" />
            <Link v-if="puedeCotizar" :href="route('cotizaciones.create', { captura_id: seleccion.id })">
                <Button label="Nueva cotización" icon="pi pi-calculator" severity="secondary" />
            </Link>
            <Link v-if="puedeVerCotizaciones && personaId" :href="route('cotizaciones.index', { persona_id: personaId })">
                <Button label="Cotizaciones" icon="pi pi-file-pdf" severity="secondary" text />
            </Link>
            <Message v-for="error in solicitud.errors" :key="error" severity="error">{{ error }}</Message>
        </div>
        <Captura
            :key="JSON.stringify([contexto, seleccion?.id, revision, puedeResolver, puedeCapturar])"
            :seleccion="seleccion" :candidatos="candidatos" :revision="revision" :cliente-id="clienteId"
            :contexto="contexto"
            :puede-capturar="puedeCapturar" :puede-resolver="puedeResolver"
        />
        <div class="card grid gap-3">
            <h2 class="text-lg font-semibold">Capturas de la sucursal</h2>
            <p v-if="!capturas.data.length">Todavía no hay registros para mostrar.</p>
            <ul v-else class="grid gap-2">
                <li v-for="captura in capturas.data" :key="captura.id" class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200 py-2 dark:border-surface-700">
                    <Link :href="route('prospectos.index', { captura: captura.id, page: capturas.current_page })" class="break-all font-medium">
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
