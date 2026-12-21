<script setup>
import { Link, router } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { ref } from "vue";
import VistaPropuesta from "./VistaPropuesta.vue";

const props = defineProps({ comercial: Object, detalle: Object, lista: Object, buscar: String });
const filtro = ref(props.buscar ?? "");
const visible = ref(true);
const pendiente = ref(false);
function accion(tipo, anterior) {
    if (pendiente.value) return;
    const c = props.comercial;
    const mensaje = anterior ? "Se sustituirá la oferta de " + anterior.folio + ". Se conservará el historial y deberá ejercerse la nueva oferta." : { autorizar: "Autorizar estas condiciones para la persona indicada", emitir: "Emitir oferta vinculante de prueba con las condiciones autorizadas", solicitud: "Crear el borrador para esta persona" }[tipo];
    if (!window.confirm(mensaje + ". ¿Continuar?")) return;
    pendiente.value = true;
    router.post(route("propuestas.accion", [props.detalle.id, tipo]), {
        contexto: c.contexto, huella: c.huella, mostrar_nombre_pdf: visible.value,
        solicitud_id: anterior?.id, lock_version: anterior?.lock_version,
    }, { preserveState: false, onFinish: () => pendiente.value = false });
}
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
                <section v-if="comercial" class="space-y-3 rounded-xl border border-surface-300 p-4">
                    <h2 class="text-lg font-semibold">{{ comercial.folio || (comercial.autorizada ? "Autorizada para emitir" : "Pendiente de autorización") }}</h2>
                    <Message v-if="comercial.excede" severity="warn">El monto excede el límite de aprobación de la política de la propuesta.</Message>
                    <Message v-for="(error, campo) in $page.props.errors" :key="campo" severity="error">{{ error }}</Message>
                    <p v-if="comercial.folio">Vencimiento de oferta · {{ comercial.vence }} · {{ comercial.cierre || (comercial.reserva ? "Ejercida. Reserva hasta " + comercial.reserva : "Sin ejercer") }}</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <Button v-if="comercial.autorizar" label="Autorizar propuesta" :loading="pendiente" @click="accion('autorizar')" />
                        <template v-if="comercial.emitir">
                            <p v-if="detalle.vista.tipo_persona === 'moral'">La oferta incluye la razón social de la empresa.</p>
                            <label v-else><input v-model="visible" type="checkbox" /> Mostrar nombre en el PDF</label>
                            <Button label="Emitir oferta de prueba" :loading="pendiente" @click="accion('emitir')" />
                        </template>
                        <Link v-if="comercial.documento" class="text-primary underline" :href="route('cotizaciones.show', comercial.documento)">Consultar oferta y PDF</Link>
                        <Link v-if="comercial.solicitud" class="text-primary underline" :href="route('solicitudes.show', comercial.solicitud)">Abrir solicitud</Link>
                        <Button v-if="comercial.crear" label="Crear solicitud" :loading="pendiente" @click="accion('solicitud')" />
                        <Button v-for="s in comercial.opciones" :key="s.id" outlined :label="'Sustituir oferta de ' + s.folio" @click="accion('solicitud', s)" />
                    </div>
                </section>
                <VistaPropuesta :historica="comercial?.autorizada" :vista="detalle.vista" />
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
