<script setup>
import { ref, onMounted, onBeforeUnmount } from "vue";
import { router, useForm } from "@inertiajs/vue3";
import axios from "axios";

const props = defineProps({ solicitud: Object, editable: Boolean, lista: Array, historial: Array });
const roles = { aval: "Aval", obligado_solidario: "Obligado solidario", representante: "Representante firmante", aportante: "Propietario de garantía" };
const form = useForm({ lock_version: props.solicitud.lock_version, rol: "aval", persona_id: null, documento_id: null, poder_id: null, garantia_id: null, nueva: null });
const opciones = ref(null);
const consulta = ref(null);
const error = ref("");
const anterior = ref(null);
const texto = ref("");
let turno = 0;
onMounted(() => {
    const id = new URLSearchParams(window.location.search).get("revision_participantes");
    if (id) cargar(id);
});
function volver() {
    cerrar();
    if (new URLSearchParams(window.location.search).has("revision_participantes")) {
        router.get(route("solicitudes.show", props.solicitud.id), {}, { replace: true, preserveScroll: true });
    }
}
function cerrar() {
    turno++;
    opciones.value = consulta.value = null;
    error.value = texto.value = "";
    form.reset();
    form.clearErrors();
}
onBeforeUnmount(() => turno++);
async function cargar(id = null) {
    const actual = ++turno;
    error.value = "";
    consulta.value = id ? { numero: "…", participantes: [] } : null;
    if (!id) {
        if (!props.editable) return;
        form.persona_id = null;
        opciones.value = null;
    }
    try {
        const url = id ? route("participantes.revision", [props.solicitud.id, id]) : route("participantes.opciones", props.solicitud.id);
        const { data } = await axios.get(url, { params: id ? {} : { q: texto.value } });
        if (actual === turno) (id ? consulta : opciones).value = data;
    } catch {
        if (actual === turno) {
            if (id) consulta.value = { numero: "no disponible", participantes: [] };
            error.value = "No se pudo consultar la selección. Revisa los permisos y vuelve a intentarlo.";
        }
    }
}
function iniciar(id) {
    if (!props.editable) return;
    cerrar();
    anterior.value = id;
    cargar();
}
function elegir() {
    const poder = opciones.value.poderes.find(p => p.id === form.poder_id);
    const bien = opciones.value.garantias.find(g => g.id === form.garantia_id);
    form.persona_id = poder?.persona_id ?? bien?.persona_id ?? null;
    form.documento_id = poder?.documento_id ?? null;
    form.nueva = form.rol === "aportante" && !bien ? { tipo: "prendaria", descripcion: "", moneda: "MXN", valor_estimado: null, notas: "" } : null;
}
function guardar(retirar = null) {
    if (!props.editable || form.processing || consulta.value) return;
    const config = { preserveScroll: true, onSuccess: cerrar };
    if (retirar) {
        if (window.confirm("¿Retirar esta participación de la solicitud?")) form.delete(route("participantes.retirar", [props.solicitud.id, retirar]), config);
    } else form.post(route("participantes.guardar", anterior.value ? [props.solicitud.id, anterior.value] : [props.solicitud.id]), config);
}
</script>

<template>
<section class="space-y-3 rounded border border-surface-200 p-4 dark:border-surface-700">
    <h2 class="text-lg font-semibold">Participantes y garantías</h2>
    <div v-if="historial.length" class="flex flex-wrap gap-2">
        <button v-for="r in historial" :key="r.id" type="button" class="text-primary underline" @click="cerrar(); cargar(r.id)">Revisión {{ r.numero }}</button>
    </div>
    <div v-if="consulta" class="space-y-2">
        <strong>Revisión {{ consulta.numero }} · Solo lectura</strong>
        <p v-if="consulta.titular">Acreditada · {{ consulta.titular.nombre }}</p>
        <p v-if="!consulta.participantes">Revisión anterior sin registro de participantes por operación.</p>
        <Button label="Volver a la solicitud" text @click="volver" />
    </div>
    <p v-else>Los vínculos del expediente son antecedentes. La representación y la aportación de bienes no implican obligación personal.</p>
    <p v-if="!error && consulta?.numero !== '…' && !(consulta ? consulta.participantes : lista)?.length && (!consulta || consulta.participantes)">Sin participantes adicionales.</p>
    <article v-for="p in (consulta ? consulta.participantes : lista)" :key="p.id" class="break-words border-t pt-2">
        <strong>{{ roles[p.rol] }} · {{ p.nombre }}</strong>
        <p>Documento #{{ p.documento_id }} · Versión {{ p.version }}</p>
        <p v-if="p.poder_id">Instrumento #{{ p.poder_id }} · Sin obligación personal</p>
        <p v-if="p.bien || p.nueva">{{ p.bien ? "Del expediente" : "Exclusiva" }} · {{ (p.bien ?? p.nueva).descripcion }} · {{ (p.bien ?? p.nueva).tipo }} {{ (p.bien ?? p.nueva).valor_estimado }} {{ (p.bien ?? p.nueva).moneda }}</p>
        <div v-if="editable && !consulta && !opciones" class="flex flex-wrap">
            <Button text label="Sustituir" @click="iniciar(p.id)" />
            <Button text severity="danger" label="Retirar" :disabled="form.processing" @click="guardar(p.id)" />
        </div>
    </article>
    <p v-if="editable && opciones && !opciones.poderes.length && form.rol === 'representante'">No hay representación acreditada disponible para esta solicitud.</p>
    <Message v-if="error"  severity="error">{{ error }}</Message>
    <Message v-for="(msg,k) in form.errors" :key="k" severity="error">{{ msg }}</Message>
    <Button v-if="editable && !consulta && !opciones" label="Agregar participante" outlined @click="iniciar(null)" />
    <form v-if="editable && opciones && !consulta" class="grid gap-3" @submit.prevent="guardar()">
        <label>Rol<select v-model="form.rol" @change="form.reset('poder_id','garantia_id'); elegir()"><option v-for="(label,key) in roles" :key="key" :value="key">{{ label }}</option></select></label>
        <div v-if="form.rol === 'representante' && form.poder_id" class="break-words rounded-lg border p-3">
            <template v-for="poder in opciones.poderes.filter(p => p.id === form.poder_id)" :key="poder.id">
                <p>Vigencia desde {{ poder.desde }} · {{ poder.hasta ? "Hasta " + poder.hasta : "Sin fecha de término" }}</p>
                <p class="whitespace-pre-wrap">{{ poder.facultades }}</p>
            </template>
        </div>
        <label v-if="form.rol==='representante'">Representante e instrumento vigente<select v-model="form.poder_id" required @change="elegir"><option v-for="p in opciones.poderes" :key="p.id" :value="p.id">{{ p.nombre }} · Instrumento #{{ p.id }}</option></select></label>
        <template v-if="form.rol==='aportante'">
            <label>Garantía<select v-model="form.garantia_id" @change="elegir"><option :value="null">Nueva exclusiva de esta solicitud</option><option v-for="g in opciones.garantias" :key="g.id" :value="g.id">{{ g.descripcion }} · Propietario #{{ g.persona_id }}</option></select></label>
            <template v-if="form.nueva">
                <label>Tipo<select v-model="form.nueva.tipo"><option v-for="tipo in ['prendaria','hipotecaria','liquida','otra']" :key="tipo">{{ tipo }}</option></select></label>
                <label>Descripción<input v-model="form.nueva.descripcion" required maxlength="255"></label>
                <label>Valor estimado<input v-model="form.nueva.valor_estimado" type="number" min="0" step="0.01"></label>
                <label>Moneda<input v-model="form.nueva.moneda" required maxlength="3"></label>
                <label>Notas<input v-model="form.nueva.notas" maxlength="2000"></label>
            </template>
        </template>
        <template v-if="form.rol!=='representante' && !form.garantia_id">
            <label>Buscar persona de la sucursal<input v-model="texto" placeholder="Al menos dos letras" @keydown.enter.prevent="cargar()"></label>
            <Button type="button" label="Buscar persona" outlined @click="cargar()" />
            <label>Persona<select v-model="form.persona_id" required><option v-if="form.nueva" :value="opciones.titular">La solicitante</option><option v-for="p in opciones.personas.filter(p => p.id!==opciones.titular && (form.nueva || p.tipo_persona==='fisica'))" :key="p.id" :value="p.id">{{ p.nombre }} · #{{ p.id }}</option></select></label>
        </template>
        <label v-if="form.rol!=='representante'">Evidencia validada del expediente<select v-model="form.documento_id" required><option v-for="d in opciones.documentos" :key="d.id" :value="d.id">{{ d.nombre || d.tipo }} · #{{ d.id }} v{{ d.version }}</option></select></label>
        <p v-if="!opciones.documentos.length">Solicita la validación del documento en el expediente antes de continuar.</p>
        <div class="flex flex-wrap gap-2"><Button type="submit" :label="anterior ? 'Confirmar sustitución' : 'Guardar participación'" :loading="form.processing" /><Button type="button" label="Cancelar" text @click="cerrar" /></div>
    </form>
</section>
</template>
<style scoped>
label { display:grid; gap:.3rem; min-width:0 }
input,select { width:100%; min-width:0; padding:.65rem; border:1px solid var(--p-inputtext-border-color); border-radius:.4rem; background:var(--p-inputtext-background); color:inherit }
</style>
