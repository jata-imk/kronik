<script setup>
import { computed, ref, watch } from "vue";
import FieldHelp from "@/Components/FieldHelp.vue";
import SolicitudDictamenRegistro from "@/Components/Solicitudes/SolicitudDictamenRegistro.vue";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";

const props = defineProps({
    reporteSicId: Number,
    revisionId: Number,
    tipo: String,
    empresa: Boolean,
    solicitud: Object,
    registros: Array,
    puedeRegistrar: Boolean,
    // Optional reading aid from the preserved origination policy; never required to register.
    instrucciones: { type: String, default: "" },
});
const tituloRef = ref(null);
defineExpose({
    enfocar() {
        if (!tituloRef.value) return false;
        tituloRef.value.focus();
        tituloRef.value.scrollIntoView?.({ block: "start" });
        return true;
    },
});
const pld = computed(() => props.tipo === "pld");
const editando = ref(false);
const actual = computed(() => props.registros.find(item => item.revision_actual));
const antecedente = computed(() => props.registros[0] ?? null);
// Every new assessment starts empty: previous results, risk or comments are shown only as read-only background.
const form = useForm({ tipo_dictamen: props.tipo, lock_version: props.solicitud.lock_version, resultado: null, nivel_riesgo: null, fundamento: "" });
const errores = ref({});
const labels = { favorable: "Favorable", desfavorable: "Desfavorable", pendiente: "Pendiente", sin_observaciones: "Sin observaciones", bloqueada: "Bloqueada" };
const opciones = computed(() => (pld.value ? ["sin_observaciones", "pendiente", "bloqueada"] : ["favorable", "pendiente", "desfavorable"]).map(value => ({ value, label: labels[value] })));
const riesgos = [{ label: "Bajo", value: "bajo" }, { label: "Medio", value: "medio" }, { label: "Alto", value: "alto" }, { label: "Sin determinar", value: "sin_determinar" }];
const adverso = computed(() => (pld.value ? "bloqueada" : "desfavorable"));
const comentarioObligatorio = computed(() => form.resultado === adverso.value || (props.empresa && form.resultado === "favorable"));
const sugerencias = {
    evaluacion: { favorable: "Opcional: anota algún matiz de la capacidad de pago.", pendiente: "Indica qué falta por confirmar.", desfavorable: "Explica brevemente por qué no procede." },
    pld: { sin_observaciones: "Opcional: anota algún matiz de la revisión.", pendiente: "Indica qué falta por confirmar.", bloqueada: "Explica brevemente qué impide continuar." },
};
// The suggestion only guides; it never writes into the comment the operator already typed.
const sugerencia = computed(() => sugerencias[props.tipo]?.[form.resultado] ?? "Selecciona un resultado para ver qué conviene anotar.");
const error = campo => errores.value[campo] ?? form.errors[campo];
const generales = computed(() => Object.entries(form.errors).filter(([clave]) => !["resultado", "nivel_riesgo", "fundamento"].includes(clave)));
const id = campo => `${props.tipo}-${campo}`;
const mensajeComentario = () => props.empresa && form.resultado === "favorable" ? "Explica el fundamento de la evaluación de la empresa." : (pld.value ? "Escribe un comentario que explique por qué la revisión PLD queda Bloqueada." : "Escribe un comentario que explique por qué la evaluación es Desfavorable.");

function validar() {
    const encontrados = {};
    if (!form.resultado) encontrados.resultado = "Selecciona un resultado.";
    if (pld.value && !form.nivel_riesgo) encontrados.nivel_riesgo = "Selecciona el riesgo.";
    if (pld.value && form.resultado === "sin_observaciones" && form.nivel_riesgo === "sin_determinar") encontrados.nivel_riesgo = "Determina el nivel de riesgo antes de concluir sin observaciones.";
    if (comentarioObligatorio.value && !form.fundamento.trim()) encontrados.fundamento = mensajeComentario();
    errores.value = encontrados;
    return Object.keys(encontrados).length === 0;
}
function limpiar() {
    form.reset();
    form.clearErrors();
    errores.value = {};
}
function guardar() {
    form.clearErrors();
    if (!validar()) return;
    form.lock_version = props.solicitud.lock_version;
    form.transform(data => {
        const payload = { ...data, fundamento: data.fundamento.trim() };
        if (!pld.value) delete payload.nivel_riesgo;
        if (!pld.value && props.reporteSicId) payload.reporte_sic_id = props.reporteSicId;
        return payload;
    }).post(route("solicitudes.dictaminar", props.solicitud.id), {
        preserveScroll: true,
        onSuccess: () => {
            limpiar();
            editando.value = false;
        },
    });
}
// A different application or review must never inherit the draft of the previous one.
watch(
    [() => props.solicitud.id, () => props.revisionId ?? props.registros[0]?.solicitud_revision_id, () => props.solicitud.estado],
    () => {
        limpiar();
        editando.value = false;
    },
);
// Errors disappear as soon as the field that caused them is corrected, not on the next submit.
function quitarError(campo) {
    delete errores.value[campo];
    form.clearErrors(campo);
}
watch(
    () => form.resultado,
    () => {
        quitarError("resultado");
        if (!comentarioObligatorio.value) quitarError("fundamento");
        if (form.nivel_riesgo && !(form.resultado === "sin_observaciones" && form.nivel_riesgo === "sin_determinar")) quitarError("nivel_riesgo");
    },
);
watch(
    () => form.nivel_riesgo,
    () => quitarError("nivel_riesgo"),
);
watch(
    () => form.fundamento,
    valor => {
        if (valor.trim()) quitarError("fundamento");
    },
);
</script>

<template>
    <section :aria-labelledby="`${tipo}-titulo`" class="space-y-3 rounded border border-surface-200 p-4 dark:border-surface-700">
        <h2 :id="`${tipo}-titulo`" ref="tituloRef" tabindex="-1" class="text-lg font-semibold"><i :class="pld ? 'pi pi-shield mr-2 text-primary' : 'pi pi-chart-bar mr-2 text-primary'" aria-hidden="true" />{{ pld ? "Revisión PLD" : "Evaluación" }}</h2>
        <p>{{ pld ? "Dictamen humano y reservado. No consulta listas automáticamente ni acredita cumplimiento legal." : "Revisa si el cliente puede pagar el crédito y registra tu resultado." }}</p>
        <p v-if="!registros.length" class="text-sm text-surface-600 dark:text-surface-300">{{ pld ? "No hay dictámenes registrados en esta especialidad." : "Aún no se ha registrado una evaluación." }}</p>
        <p v-else-if="solicitud.estado === 'en_revision' && !registros.some(item => item.revision_actual)" role="status">{{ pld ? "Pendiente: los dictámenes anteriores no corresponden a una revisión actualmente evaluable." : "La solicitud cambió. Revisa los datos y registra una nueva evaluación." }}</p>
        <Message v-if="['borrador', 'devuelta'].includes(solicitud.estado)" severity="info" :closable="false">{{ pld ? "Primero completa la captura y envía la solicitud a revisión. Después el equipo autorizado podrá registrar este dictamen." : "Completa los datos y envía la solicitud a revisión para poder evaluarla." }}</Message>
        <div v-if="actual" class="rounded-xl bg-surface-50 p-4 dark:bg-surface-900"><h3 class="font-semibold">{{ labels[actual.resultado] }} · {{ pld ? 'Último de la revisión actual' : 'Última evaluación' }}</h3><p class="text-sm">{{ actual.actor.name }} · {{ new Date(actual.created_at).toLocaleString('es-MX') }}</p><p class="mt-2 text-sm">{{ pld ? 'Consulta los requisitos de aprobación para saber si sigue correspondiendo al expediente actual.' : 'Los requisitos de aprobación indican si necesitas evaluar de nuevo.' }}</p><Button v-if="puedeRegistrar && solicitud.estado === 'en_revision'" class="mt-3" outlined icon="pi pi-pencil" :label="editando ? 'Cerrar formulario' : pld ? 'Registrar nuevo dictamen' : 'Registrar nueva evaluación'" :aria-expanded="editando" @click="editando = !editando" /></div>
        <form v-if="puedeRegistrar && solicitud.estado === 'en_revision' && (!actual || editando)" class="space-y-4" novalidate @submit.prevent="guardar">
            <Message severity="info" :closable="false">{{ pld ? "Revisa primero los documentos. Validarlos o sustituirlos después de dictaminar exige renovar ambos dictámenes. Un nuevo registro conserva el anterior como evidencia." : "Revisa y valida los documentos antes de evaluar. Si después cambian, habrá que repetir la evaluación y la revisión PLD." }}</Message>
            <div v-if="instrucciones" class="rounded-lg border border-surface-200 p-3 text-sm dark:border-surface-700">
                <p class="font-semibold">Instrucciones de evaluación</p>
                <p class="whitespace-pre-wrap">{{ instrucciones }}</p>
            </div>
            <aside v-if="antecedente" :aria-labelledby="id('antecedente')" class="rounded-lg bg-surface-50 p-3 dark:bg-surface-900">
                <p :id="id('antecedente')" class="mb-1 text-sm font-semibold">{{ pld ? 'Antecedente para consulta' : 'Evaluación anterior' }}</p>
                <SolicitudDictamenRegistro :registro="antecedente" :pld="pld" encabezado="h4" :etiqueta="antecedente.revision_actual ? 'Revisión actual' : 'Revisión anterior'" />
                <p class="mt-2 text-xs text-surface-500">{{ pld ? 'Solo lectura. El nuevo dictamen no copia su resultado, riesgo ni comentario.' : 'Úsala como referencia y elige el resultado de tu nueva evaluación.' }}</p>
            </aside>
            <div class="grid gap-4" :class="{ 'sm:grid-cols-2': pld }">
                <div class="flex flex-col gap-1">
                    <div class="flex items-center gap-1">
                        <label :for="id('resultado')" class="font-medium">Resultado</label>
                        <FieldHelp title="Resultado" :description="pld ? 'Sin observaciones concluye la revisión manual. Pendiente indica que falta información. Bloqueada detiene la solicitud hasta su seguimiento.' : 'Favorable: puedes continuar con la revisión. Pendiente: falta información. Desfavorable: explica por qué no puede continuar.'" />
                    </div>
                    <Select :input-id="id('resultado')" aria-label="Resultado" v-model="form.resultado" :options="opciones" option-label="label" option-value="value" placeholder="Selecciona un resultado" :invalid="!!error('resultado')" :aria-describedby="error('resultado') ? id('resultado-error') : undefined" fluid />
                    <small v-if="error('resultado')" :id="id('resultado-error')" class="text-red-600 dark:text-red-400">{{ error("resultado") }}</small>
                </div>
                <div v-if="pld" class="flex flex-col gap-1">
                    <div class="flex items-center gap-1">
                        <label :for="id('riesgo')" class="font-medium">Riesgo</label>
                        <FieldHelp title="Riesgo" description="Nivel de riesgo PLD que asignas en esta revisión. Para concluir sin observaciones debe quedar determinado." />
                    </div>
                    <Select :input-id="id('riesgo')" aria-label="Riesgo" v-model="form.nivel_riesgo" :options="riesgos" option-label="label" option-value="value" placeholder="Selecciona el riesgo" :invalid="!!error('nivel_riesgo')" :aria-describedby="error('nivel_riesgo') ? id('riesgo-error') : undefined" fluid />
                    <small v-if="error('nivel_riesgo')" :id="id('riesgo-error')" class="text-red-600 dark:text-red-400">{{ error("nivel_riesgo") }}</small>
                </div>
            </div>
            <div class="flex flex-col gap-1">
                <div class="flex flex-wrap items-center gap-1">
                    <label :for="id('comentario')" class="font-medium">Comentario</label>
                    <FieldHelp title="Comentario" :description="pld ? 'Texto reservado para quienes consultan esta especialidad. No forma parte del motivo operativo de aprobación ni de la bitácora.' : 'Añade lo que ayude a entender tu resultado. Solo lo ven las personas con permiso para consultar evaluaciones.'" note="No copies respuestas completas de SIC ni credenciales." />
                    <span :id="id('comentario-requisito')" class="text-xs" :class="comentarioObligatorio ? 'font-semibold text-surface-900 dark:text-surface-0' : 'text-surface-500'">{{ comentarioObligatorio ? "Obligatorio" : "Opcional" }} · requerido si el resultado es {{ labels[adverso] }}</span>
                </div>
                <Textarea :id="id('comentario')" v-model="form.fundamento" rows="3" maxlength="4000" :required="comentarioObligatorio" :invalid="!!error('fundamento')" :aria-describedby="[id('comentario-requisito'), id('comentario-sugerencia'), error('fundamento') ? id('comentario-error') : null].filter(Boolean).join(' ')" fluid />
                <small :id="id('comentario-sugerencia')" class="text-surface-600 dark:text-surface-300" aria-live="polite">{{ sugerencia }}</small>
                <small v-if="error('fundamento')" :id="id('comentario-error')" class="text-red-600 dark:text-red-400">{{ error("fundamento") }}</small>
            </div>
            <p v-if="pld" class="text-sm">Cada registro conserva autor, fecha, revisión y la referencia del expediente evaluado. Para corregir un dictamen registra otro: no se elimina el anterior.</p>
            <Message v-for="[clave, mensaje] in generales" :key="clave" severity="error" :closable="false">{{ mensaje }}</Message>
            <Button v-empresa-operacion="'originar'" type="submit" :label="pld ? 'Registrar revisión PLD' : 'Registrar evaluación'" :loading="form.processing" />
        </form>
        <details v-if="registros.length">
            <summary class="cursor-pointer">{{ pld ? 'Últimos 20 dictámenes, del más reciente al más antiguo' : 'Evaluaciones anteriores' }}</summary>
            <article v-for="(item, index) in registros" :key="item.id" class="mt-3 border-l-2 pl-3">
                <SolicitudDictamenRegistro :registro="item" :pld="pld" :etiqueta="pld ? (item.revision_actual ? (index === 0 ? 'Registro vigente de esta revisión' : 'Antecedente de la revisión actual') : 'Histórico; no aplica a la revisión actual') : (item.revision_actual ? (index === 0 ? 'Último resultado de esta revisión' : 'Resultado anterior de esta revisión') : 'Revisión anterior')" />
            </article>
        </details>
    </section>
</template>
