<script setup>
import { Link, useForm } from "@inertiajs/vue3";
import axios from "axios";
import { onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
    seleccion: Object,
    candidatos: Array,
    modo: String,
    contexto: Array,
    puedeCapturar: Boolean,
    puedeResolver: Boolean,
});

const form = useForm({
    contexto: props.contexto,
    operacion: null,
    nombre: "",
    tipo_persona: "fisica",
    atendio: null,
    email: "",
    codigo_pais: "52",
    telefono: "",
    persona_id: null,
    confirmar_distinta: false,
    revision_local: null,
});
const revision = useForm({ accion: null, persona_id: null, contexto: props.contexto });
const coincidencias = ref(null);
const errorBusqueda = ref("");
const buscando = ref(false);
let busqueda;

function limpiarBusqueda() {
    busqueda?.abort();
    busqueda = undefined;
    buscando.value = false;
    coincidencias.value = null;
    errorBusqueda.value = "";
    form.persona_id = null;
    form.confirmar_distinta = false;
    form.revision_local = null;
}

watch([
    () => form.nombre, () => form.tipo_persona, () => form.email, () => form.codigo_pais, () => form.telefono,
], limpiarBusqueda, { flush: "sync" });
watch(() => form.tipo_persona, (tipo) => {
    if (tipo === "fisica") form.atendio = null;
});
onBeforeUnmount(() => {
    limpiarBusqueda();
    form.cancel();
    revision.cancel();
});

async function buscar() {
    limpiarBusqueda();
    form.clearErrors();
    const solicitud = new AbortController();
    busqueda = solicitud;
    buscando.value = true;
    try {
        const { data } = await axios.post(route("prospectos.buscar"), form.data(), { signal: solicitud.signal });
        if (busqueda === solicitud) coincidencias.value = data;
    } catch (error) {
        if (busqueda !== solicitud) return;
        const errores = error.response?.data?.errors;
        if (errores) {
            form.setError(Object.fromEntries(Object.entries(errores).map(([campo, mensajes]) => [campo, mensajes[0]])));
        } else {
            errorBusqueda.value = "No fue posible revisar las coincidencias. Intenta de nuevo.";
        }
    } finally {
        if (busqueda === solicitud) buscando.value = false;
    }
}

function guardar() {
    if (!coincidencias.value || buscando.value || form.processing) return;
    form.operacion ??= globalThis.crypto.randomUUID();
    form.revision_local = coincidencias.value.revision_local ?? null;
    form.post(route("prospectos.store"));
}

function resolver(accion) {
    revision.accion = accion;
    revision.patch(route("prospectos.resolver", { captura: props.seleccion.id }));
}

function etiqueta(opcion) {
    return [opcion.nombre || "Nombre sin registrar", opcion.categoria].join(" · ");
}
</script>

<template>
    <article v-if="seleccion" class="card grid gap-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="break-all text-xl font-semibold">{{ seleccion.nombre }}</h2>
            <Link :href="route('prospectos.index', { modo })">Cerrar ficha</Link>
        </div>
        <dl class="grid gap-2 sm:grid-cols-2">
            <div><dt class="font-medium">Tipo de persona</dt><dd>{{ seleccion.tipo_persona === "fisica" ? "Física" : "Moral" }}</dd></div>
            <div v-if="seleccion.atendio"><dt class="font-medium">Persona que atiende</dt><dd>{{ seleccion.atendio }}</dd></div>
            <div v-if="seleccion.telefono"><dt class="font-medium">Teléfono</dt><dd>+{{ seleccion.codigo_pais.replace(/^\+/, "") }} {{ seleccion.telefono }}</dd></div>
            <div v-if="seleccion.email"><dt class="font-medium">Correo</dt><dd class="break-all">{{ seleccion.email }}</dd></div>
        </dl>
        <Message v-if="modo === 'capturas' && seleccion.estado === 'pendiente'" severity="info">
            La captura está guardada. La identidad quedará confirmada cuando se resuelva la revisión.
        </Message>
        <div v-if="puedeResolver && modo !== 'capturas'" class="grid gap-3">
            <label for="prospecto-resolver-identidad">Identidad para vincular</label>
            <Select input-id="prospecto-resolver-identidad" v-model="revision.persona_id"
                :options="candidatos.filter((persona) => !persona.tipo_persona || persona.tipo_persona === seleccion.tipo_persona)"
                :option-label="etiqueta" option-value="id" placeholder="Selecciona una identidad" />
            <Message v-for="(error, campo) in revision.errors" :key="campo" severity="error" role="alert">{{ error }}</Message>
            <div class="flex flex-wrap gap-2">
                <Button label="Confirmar vinculación" :disabled="!revision.persona_id || revision.processing" @click="resolver('vincular')" />
                <Button label="Confirmar que es otra persona" severity="secondary" :disabled="revision.processing" @click="resolver('distinta')" />
            </div>
        </div>
    </article>
    <form v-else-if="modo === 'capturas' && puedeCapturar" class="card grid gap-3" @submit.prevent="guardar">
        <h2 class="text-lg font-semibold">Nueva captura</h2>
        <div class="grid gap-3 sm:grid-cols-2">
            <div class="grid gap-1">
                <label for="prospecto-tipo">Tipo de persona</label>
                <Select input-id="prospecto-tipo" v-model="form.tipo_persona"
                    :options="[{ label: 'Física', value: 'fisica' }, { label: 'Moral', value: 'moral' }]"
                    option-label="label" option-value="value" />
            </div>
            <div class="grid gap-1">
                <label for="prospecto-nombre">{{ form.tipo_persona === "fisica" ? "Nombre" : "Razón social" }}</label>
                <InputText id="prospecto-nombre" v-model="form.nombre" maxlength="511" :invalid="!!form.errors.nombre" />
            </div>
            <div v-if="form.tipo_persona === 'moral'" class="grid gap-1">
                <label for="prospecto-atendio">Persona que atiende</label>
                <InputText id="prospecto-atendio" v-model="form.atendio" maxlength="255" />
            </div>
            <div class="grid gap-1">
                <label for="prospecto-email">Correo electrónico</label>
                <InputText id="prospecto-email" v-model="form.email" type="email" autocomplete="email" :invalid="!!form.errors.email" />
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div class="grid min-w-0 gap-1">
                    <label for="prospecto-pais">País (+)</label>
                    <InputText id="prospecto-pais" v-model="form.codigo_pais" inputmode="numeric" maxlength="4" class="min-w-0" />
                </div>
                <div class="col-span-2 grid min-w-0 gap-1">
                    <label for="prospecto-telefono">Teléfono</label>
                    <InputText id="prospecto-telefono" v-model="form.telefono" type="tel" autocomplete="tel-national" :invalid="!!form.errors.telefono" class="min-w-0" />
                </div>
            </div>
        </div>
        <Message v-if="errorBusqueda" severity="error" role="alert">{{ errorBusqueda }}</Message>
        <Message v-for="(error, campo) in form.errors" :key="campo" severity="error" role="alert">{{ error }}</Message>
        <div v-if="coincidencias" class="grid gap-3" aria-live="polite">
            <div v-if="coincidencias.locales.length" class="grid gap-2">
                <label for="prospecto-identidad">Identidad existente</label>
                <Select input-id="prospecto-identidad" v-model="form.persona_id"
                    :options="coincidencias.locales.filter((persona) => !persona.tipo_persona || persona.tipo_persona === form.tipo_persona)"
                    :option-label="etiqueta" option-value="id" show-clear placeholder="Selecciona solo si es la misma persona" />
            </div>
            <label v-if="coincidencias.requiere_confirmar_distinta && !form.persona_id" class="flex items-center gap-2">
                <Checkbox v-model="form.confirmar_distinta" binary />
                Confirmo que se trata de otra persona
            </label>
            <Message v-if="coincidencias.aviso_externo && !form.persona_id" severity="info">
                Hay una posible coincidencia externa. La captura se guardará pendiente de revisión.
            </Message>
            <p v-else-if="!coincidencias.locales.length">No se encontraron coincidencias visibles.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <Button type="button" label="Buscar coincidencias" severity="secondary" :loading="buscando" :disabled="form.processing" @click="buscar" />
            <Button type="submit" :label="coincidencias?.aviso_externo && !form.persona_id ? 'Guardar y solicitar revisión' : 'Guardar captura'"
                :disabled="!coincidencias || buscando || (coincidencias.requiere_confirmar_distinta && !form.persona_id && !form.confirmar_distinta)" :loading="form.processing" />
        </div>
    </form>
</template>
