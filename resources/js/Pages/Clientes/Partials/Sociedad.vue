<script setup>
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import { ref, computed, watch, onBeforeUnmount } from "vue";
import axios from "axios";
import { formatDateOnly, parseDateOnly } from "@/Utils/date";

const props = defineProps({
    cliente: Object,
    sociedad: Object,
    editar: Boolean,
});
const emit = defineEmits(["documentos", "ver"]);
const url = (accion) => route("clientes.moral", [props.cliente.id, accion]);
const instrumento = {
    notario: "Nombre del fedatario", rfc_notario: "RFC del fedatario",
    notaria: "Número de notaría o correduría", domicilio_notarial: "Domicilio de la notaría",
    escritura: "Número de escritura", fecha_escritura: "Fecha de escritura",
};
const campos = {
    fecha: "Fecha de constitución", lugar: "Lugar de constitución (país, estado y localidad)",
    figura: "Figura jurídica", nacionalidad: "Nacionalidad", giro: "Giro",
    objeto: "Objeto social", ...instrumento, folio: "Folio de inscripción",
    fecha_inscripcion: "Fecha de inscripción", lugar_inscripcion: "Lugar de inscripción",
};
const vacios = (labels) => Object.fromEntries(Object.keys(labels).map(key => [key, null]));
const constitucion = useForm({ ...vacios(campos), ...props.sociedad.constitucion });
const persona = useForm({
    rol: "representante", nombre: "", tipo_persona: "fisica", rfc: "", email: "",
    codigo_pais: "+52", telefono: "", porcentaje: null, desde: null,
    revision: null, persona_id: null, distinta: false,
});
const poder = useForm({
    participacion_id: null, documento_id: null, facultades: "", desde: null, hasta: null,
    ...vacios(instrumento),
});
const baja = useForm({ id: null });
const textoFecha = (fecha) => fecha ? fecha.split("-").reverse().join("-") : "";
const poderes = (id) => props.sociedad.poderes.filter(p => p.participacion_id === id);
const documento = (id) => props.cliente.documentos.find(d => d.id === id);
const disponibles = computed(() => props.cliente.documentos
    .filter(d => d.es_actual && ["acta", "poder"].includes(d.clase_pm) && (!d.participacion_id || d.participacion_id === poder.participacion_id))
    .map(d => ({ id: d.id, label: "#" + d.id + " · " + d.nombre + " · " + d.estado })));
const candidatos = ref([]);
const buscando = ref(false);
const agregar = ref(false);
const aviso = ref("");
let peticion;
function limpiar() {
    peticion?.abort();
    persona.revision = null;
    persona.persona_id = null;
    persona.distinta = false;
    candidatos.value = [];
    buscando.value = false;
}
onBeforeUnmount(limpiar);
watch(() => [persona.nombre, persona.tipo_persona, persona.email, persona.telefono, persona.codigo_pais, persona.rfc], limpiar);
watch(() => persona.rol, () => {
    persona.porcentaje = null;
    if (persona.rol === "representante") persona.tipo_persona = "fisica";
    limpiar();
});
async function buscar() {
    if (!props.editar) return;
    limpiar();
    const solicitud = new AbortController();
    peticion = solicitud;
    buscando.value = true;
    persona.clearErrors();
    try {
        const { data } = await axios.post(url("buscar"), persona.data(), { signal: solicitud.signal });
        if (solicitud.signal.aborted || !props.editar) return;
        candidatos.value = data.candidatos;
        persona.revision = data.revision;
    } catch (error) {
        if (!solicitud.signal.aborted) persona.setError("nombre", Object.values(error.response?.data?.errors ?? {}).flat()[0] ?? "No se pudo completar la búsqueda.");
    } finally {
        if (peticion === solicitud) buscando.value = false;
    }
}
function guardar(form, accion) {
    if (!props.editar || form.processing) return;
    aviso.value = "";
    form.post(url(accion), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (form === constitucion) form.defaults(form.data());
            else form.reset();
            if (form === persona) {
                agregar.value = false;
                limpiar();
                constitucion.sin_socios = page.props.sociedad.constitucion.sin_socios;
            }
            aviso.value = "Cambios guardados en el expediente.";
        },
        onError: () => {
            if (form === persona) limpiar();
        },
    });
}
function finalizar(tipo, id) {
    if (!props.editar || !window.confirm("¿Finalizar esta relación hoy? Se conservará su historial.")) return;
    baja.id = id;
    guardar(baja, "finalizar-" + tipo);
}
function nuevoPoder(id) {
    if (!props.editar) return;
    poder.reset();
    poder.clearErrors();
    poder.participacion_id = id;
}
</script>

<template>
    <div class="sociedad">
        <Message v-if="aviso" severity="success">{{ aviso }}</Message>
        <Message v-for="error in baja.errors" :key="error" severity="error">{{ error }}</Message>
        <header>
            <h2>Constitución</h2>
            <p>Para integrar esta sección registra fecha y lugar y valida el acta en Documentos.</p>
        </header>
        <form @submit.prevent="guardar(constitucion, 'constitucion')">
            <div class="campos">
                <label v-for="(titulo, campo) in campos" :key="campo">
                    {{ titulo }}
                    <DatePicker v-if="campo.startsWith('fecha')" :model-value="parseDateOnly(constitucion[campo])"
                        @update:model-value="constitucion[campo] = formatDateOnly($event)" dateFormat="dd-mm-yy" showIcon fluid :disabled="!editar" />
                    <Textarea v-else-if="campo === 'objeto'" v-model="constitucion[campo]" rows="2" fluid :disabled="!editar" />
                    <InputText v-else v-model="constitucion[campo]" fluid :disabled="!editar" />
                </label>
            </div>
            <label class="flex gap-2 items-center"><Checkbox v-model="constitucion.sin_socios" binary :disabled="!editar" /> Composición societaria no aplicable</label>
            <Message v-for="error in constitucion.errors" :key="error" severity="error">{{ error }}</Message>
            <Button v-if="editar" type="submit" label="Guardar constitución" :loading="constitucion.processing" />
        </form>
        <div class="acciones">
            <h2>Representantes y accionistas</h2>
            <Button v-if="editar && !agregar" outlined label="Añadir participante" @click="agregar = true" />
        </div>
        <form v-if="editar && agregar" @submit.prevent="persona.revision ? guardar(persona, 'participacion') : buscar()">
            <div class="campos">
                <label>Relación
                    <Select v-model="persona.rol" :options="[{ id: 'representante', label: 'Representante legal' },{ id:'accionista', label:'Socio o accionista' }]" optionLabel="label" optionValue="id" fluid />
                </label>
                <label>Tipo de persona
                    <Select v-model="persona.tipo_persona" :disabled="persona.rol === 'representante'" :options="[{ id:'fisica',label:'Física' },{ id:'moral',label:'Moral' }]" optionLabel="label" optionValue="id" fluid />
                </label>
                <label>{{ persona.tipo_persona === "fisica" ? "Nombre completo" : "Razón social" }}<InputText v-model="persona.nombre" fluid required /></label>
                <label>RFC propio (opcional)<InputText v-model="persona.rfc" fluid /></label>
                <label>Correo (opcional)<InputText v-model="persona.email" type="email" fluid /></label>
                <label>Teléfono (opcional)<div class="flex gap-2"><InputText v-model="persona.codigo_pais" class="w-20" aria-label="Código de país" /><InputText v-model="persona.telefono" class="min-w-0 flex-1" /></div></label>
                <label>Inicio de la relación (por defecto hoy)<DatePicker :model-value="parseDateOnly(persona.desde)" @update:model-value="persona.desde = formatDateOnly($event)" dateFormat="dd-mm-yy" showIcon fluid /></label>
                <label v-if="persona.rol === 'accionista'">Participación (%)<InputNumber v-model="persona.porcentaje" :minFractionDigits="0" :maxFractionDigits="6" :min="0" :max="100" fluid /></label>
            </div>
            <template v-if="persona.revision">
                <p>{{ candidatos.length ? "Confirma la identidad que deseas vincular." : "Sin coincidencias. Se registrará una identidad sin expediente propio." }}</p>
                <label v-for="c in candidatos" :key="c.id" class="flex gap-2"><input type="radio" v-model="persona.persona_id" :value="c.id" @change="persona.distinta = false" /> #{{ c.id }} · {{ c.nombre }} ({{ c.tipo_persona }})</label>
                <label v-if="candidatos.length" class="flex gap-2"><input type="radio" v-model="persona.distinta" :value="true" @change="persona.persona_id = null" /> Confirmo que es otra persona</label>
            </template>
            <Message v-for="error in persona.errors" :key="error" severity="error">{{ error }}</Message>
            <div class="acciones">
                <Button type="submit" :loading="buscando || persona.processing" :label="persona.revision ? 'Guardar participante' : 'Buscar coincidencias'" />
                <Button type="button" text label="Cancelar" @click="limpiar(); persona.reset(); persona.clearErrors(); agregar = false" />
            </div>
        </form>
        <p v-if="!sociedad.participantes.length">Sin participantes registrados.</p>
        <article v-for="p in sociedad.participantes" :key="p.id" :id="'participacion-' + p.id">
            <div class="acciones">
                <strong>{{ p.nombre }} · #{{ p.id }}</strong>
                <Tag :severity="p.hasta ? 'secondary' : 'info'" :value="p.rol === 'representante' ? 'Representante legal' : 'Accionista'" />
            </div>
            <p>{{ p.tipo_persona === "fisica" ? "Persona física" : "Persona moral" }} · Desde {{ textoFecha(p.desde) }} {{ p.hasta ? " · Finalizó el " + textoFecha(p.hasta) : "" }}</p>
            <p>{{ [p.rfc, p.email, [p.codigo_pais, p.telefono].filter(Boolean).join(" ")].filter(Boolean).join(" · ") }}</p>
            <p v-if="p.rol === 'accionista'">{{ p.porcentaje == null ? "Porcentaje pendiente" : Number(p.porcentaje) + " %" }}</p>
            <details v-for="a in poderes(p.id)" :key="a.id">
                <summary>Poder #{{ a.id }} · {{ a.acreditado ? "Acreditado" : a.vigente ? "Revisar evidencia" : "Histórico" }}</summary>
                <p>{{ a.facultades }}</p>
                <p>{{ textoFecha(a.desde) }} – {{ textoFecha(a.hasta) || "Indefinido" }} {{ a.finalizado_en ? " · Finalizó el " + textoFecha(a.finalizado_en) : "" }}</p>
                <template v-for="(titulo, campo) in instrumento" :key="campo">
                    <p v-if="a.datos[campo]">{{ titulo }} · {{ campo.startsWith("fecha") ? textoFecha(a.datos[campo]) : a.datos[campo] }}</p>
                </template>
                <Button v-if="documento(a.documento_id)?.archivo_disponible" text :label="'Ver documento #' + a.documento_id" @click="emit('ver', documento(a.documento_id))" />
                <p v-else>Archivo no disponible. Revisa los documentos del expediente.</p>
                <Button v-if="editar && a.vigente" text severity="danger" label="Finalizar poder" @click="finalizar('poder', a.id)" />
            </details>
            <div v-if="editar && !p.hasta" class="acciones">
                <Button v-if="p.rol === 'representante'" outlined label="Registrar poder o nombramiento" @click="nuevoPoder(p.id)" />
                <Button text severity="danger" label="Finalizar relación" @click="finalizar('participacion', p.id)" />
            </div>
            <form v-if="editar && !p.hasta && poder.participacion_id === p.id" @submit.prevent="guardar(poder, 'poder')">
                <div class="campos">
                    <label>Acta o poder<Select v-model="poder.documento_id" :options="disponibles" optionLabel="label" optionValue="id" placeholder="Seleccionar documento" fluid /></label>
                    <Button type="button" text label="Ir a Documentos" @click="emit('documentos')" />
                    <label>Facultades<Textarea v-model="poder.facultades" required fluid /></label>
                    <label>Vigente desde<DatePicker :model-value="parseDateOnly(poder.desde)" @update:model-value="poder.desde = formatDateOnly($event)" dateFormat="dd-mm-yy" showIcon fluid /></label>
                    <label>Vence el (vacío si es indefinido)<DatePicker :model-value="parseDateOnly(poder.hasta)" @update:model-value="poder.hasta = formatDateOnly($event)" dateFormat="dd-mm-yy" showIcon fluid /></label>
                    <label v-for="(titulo, campo) in instrumento" :key="campo">{{ titulo }}
                        <DatePicker v-if="campo.startsWith('fecha')" :model-value="parseDateOnly(poder[campo])" @update:model-value="poder[campo] = formatDateOnly($event)" dateFormat="dd-mm-yy" showIcon fluid />
                        <InputText v-else v-model="poder[campo]" fluid />
                    </label>
                </div>
                <Message v-for="error in poder.errors" :key="error" severity="error">{{ error }}</Message>
                <div class="acciones">
                    <Button type="submit" label="Guardar poder" :loading="poder.processing" />
                    <Button type="button" text label="Cancelar" @click="poder.reset(); poder.clearErrors()" />
                </div>
            </form>
        </article>
    </div>
</template>

<style scoped>
.sociedad, form, article { display:grid; gap:1rem; min-width:0; overflow-wrap:anywhere; }
.sociedad { grid-template-columns:minmax(0, 1fr); }
h2 { font-size:1.15rem; font-weight:650; margin:0; }
p { margin:0; color:var(--p-text-muted-color); }
.campos { display:grid; gap:1rem; grid-template-columns:repeat(auto-fit, minmax(min(100%, 16rem),1fr)); }
label { min-width:0; font-weight:500; }
label > :deep(.p-component) { margin-top:.35rem; }
.acciones { display:flex; align-items:center; flex-wrap:wrap; gap:.5rem; justify-content:space-between; }
article, form { padding:1rem; border:1px solid var(--p-content-border-color); border-radius:.75rem; }
form, article { grid-template-columns:minmax(0,1fr); }
form { justify-items:start; }
.acciones > *, .campos > *, form > * { min-width:0; max-width:100%; }
.campos :deep(.p-datepicker-input), .campos :deep(.p-inputnumber-input) { width:100%; min-width:0; }
.sociedad :deep(.p-button-label) { white-space:normal; }
.campos { width:100%; }
summary { cursor:pointer; font-weight:600; }
</style>
