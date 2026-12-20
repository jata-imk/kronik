<script setup>
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { ref } from "vue";
import VistaPropuesta from "./VistaPropuesta.vue";

const props = defineProps({ detalle: Object, lista: Object, buscar: String });
const filtro = ref(props.buscar ?? "");
</script>

<template>
    <AppLayout title="Propuestas de oferta">
        <template #card-header>
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 pt-4">
                <h1 class="text-xl font-semibold">{{ detalle ? "Propuesta #" + detalle.id : "Propuestas de oferta" }}</h1>
                <Link class="text-primary" :href="route(detalle ? 'propuestas.index' : 'cotizaciones.index')">{{ detalle ? "Ver propuestas" : "Cotizaciones" }}</Link>
            </div>
        </template>
        <template #card-content>
            <div v-if="detalle" class="space-y-4">
                <VistaPropuesta :vista="detalle.vista" />
                <div class="flex flex-wrap items-center gap-4">
                    <Link v-for="id in detalle.revisiones" :key="id" class="text-primary" :href="route('propuestas.show', id)">
                        {{ id < detalle.id ? "Anterior" : "Derivada" }} #{{ id }}
                    </Link>
                    <Link v-if="detalle.editable" class="font-semibold text-primary" :href="route('cotizaciones.create', { anterior_id: detalle.id })">Preparar nueva revisión</Link>
                </div>
            </div>
            <div v-else class="space-y-4">
                <form class="flex flex-wrap gap-3" @submit.prevent="router.get(route('propuestas.index'), { buscar: filtro })">
                    <InputText v-model="filtro" placeholder="Nombre del destinatario" aria-label="Nombre del destinatario" maxlength="150" />
                    <Button type="submit" label="Buscar" />
                </form>
                <p v-if="!lista.data.length">Sin propuestas para esta búsqueda.</p>
                <Link v-for="p in lista.data" :key="p.id" :href="route('propuestas.show', p.id)" class="flex flex-wrap justify-between gap-2 rounded-lg border border-surface-300 p-4 hover:border-primary">
                    <strong>#{{ p.id }} · {{ p.nombre }}</strong>
                    <span v-if="p.anterior_id">Revisión de #{{ p.anterior_id }}</span>
                    <span class="text-primary">Consultar →</span>
                </Link>
                <nav class="flex gap-4 text-primary">
                    <Link v-if="lista.prev_page_url" :href="lista.prev_page_url">Anterior</Link>
                    <Link v-if="lista.next_page_url" :href="lista.next_page_url">Siguiente</Link>
                </nav>
            </div>
        </template>
    </AppLayout>
</template>
