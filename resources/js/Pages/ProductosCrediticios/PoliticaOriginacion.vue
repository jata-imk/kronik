<script setup>
import RequisitosDocumentales from "@/Components/RequisitosDocumentales.vue";
import { respaldos } from "@/Components/Solicitudes/respaldos";
const documentosEmpresa = { fiscal: "Constancia fiscal", domicilio: "Comprobante de domicilio", composicion: "Composición societaria", financiero: "Información financiera", identificacion: "Identificación de cada representante elegido" };
import PageHeader from "@/Components/PageHeader.vue";
import FieldHelp from "@/Components/FieldHelp.vue";
import { Link, router, usePage } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { computed, ref, watch } from "vue";
import { formatMoneyWithCents as money } from "./productValidation";
import "../../../css/originacion.css";
const props = defineProps({ catalogoExpediente:Object, version: Object, politica: Object, politicaSeleccionada: Object, historial: Object, tiposDocumento: Array, puedeCrear: Boolean, modoPolitica: String, herencia: { type: Object, default: null } });
const page = usePage();
const puedeCrearAhora = computed(() => props.puedeCrear && (page.props.auth.is_super_admin || (page.props.auth.permissions?.["manage-origination-productos-crediticios"] === true && page.props.auth.permissions?.["read-productos-crediticios"] === true)));
const editando = ref(props.modoPolitica === "nueva" && puedeCrearAhora.value);
const guiaVisible = ref(false);
const readonly = computed(() => !editando.value || !puedeCrearAhora.value);
// Profiles only prepare approver and SIC; operational values stay empty until operations approves defaults.
const perfiles = [
    { clave: "individual", titulo: "Individual · revisión manual", descripcion: "Modalidad individual y evaluación manual documentada permitida.", valores: { modalidad: "individual", sic: "manual_permitido" } },
    { clave: "dual", titulo: "Dual · SIC integrado", descripcion: "Modalidad dual y SIC integrado requerido. Elige servicios y tratamiento sin score.", valores: { modalidad: "dual", sic: "requerido" } },
];
const inicio = ref(null);
const datos = (politica, extra = {}) => {
    const c = politica?.condiciones ?? {};
    return { version_anterior: props.politica?.numero ?? 0, origen_politica_id: null, modalidad: c.modalidad ?? null, sic: c.sic ?? null,
        sic_apis: [...(c.sic_apis ?? [])], sic_sin_score: c.sic_sin_score ?? null,
        monto_maximo: c.monto_maximo == null ? null : Number(c.monto_maximo), reserva_dias: c.reserva_dias ?? "", vigencia_dias: c.vigencia_dias ?? "",
        pm_via: c.pm_via ?? (c.pm_manual ? 'manual':'ninguna'), pm_sin_historial:c.pm_sin_historial??null, documentos_pm: [...(c.documentos_pm ?? [])], respaldos: [...(c.respaldos ?? [])],
        expediente: (c.expediente ?? []).map(r=>({...r})),
        documentos: [...(c.documentos ?? [])], criterio_capacidad: c.criterio_capacidad ?? "", confirmacion: false, ...extra };
};
const form = useForm(datos(editando.value ? props.politica : props.politicaSeleccionada));
const primeraPolitica = computed(() => !readonly.value && !props.politica);
const origen = computed(() => (inicio.value === "herencia" && props.herencia ? props.herencia : null));
const fueraDeRango = computed(() => !readonly.value && form.monto_maximo != null && form.monto_maximo !== ""
    && (Number(form.monto_maximo) < Number(props.version.monto_minimo) || Number(form.monto_maximo) > Number(props.version.monto_maximo)));
const rango = computed(() => `${money(props.version.monto_minimo)} a ${money(props.version.monto_maximo)} MXN`);
const nombreOrigen = computed(() => origen.value ? `${props.version.producto.nombre} v${origen.value.version_numero} · Política ${origen.value.numero}` : "");
const nombreDestino = computed(() => `${props.version.producto.nombre} v${props.version.numero} · Política ${(props.politica?.numero ?? 0) + 1}`);
const historica = computed(() => readonly.value ? props.politicaSeleccionada : null);
const fecha = valor => (valor ? new Date(valor).toLocaleString("es-MX") : "fecha no disponible");
function preparar(valores) {
    form.cancel(); form.defaults(valores); form.reset(); form.clearErrors();
}
function nueva() {
    if (!puedeCrearAhora.value) return;
    inicio.value = null; preparar(datos(props.politica)); editando.value = true;
}
function elegirPerfil(perfil) {
    if (readonly.value || props.politica) return;
    inicio.value = "perfil:" + perfil.clave; preparar(datos(null, { ...perfil.valores }));
}
function heredar() {
    if (readonly.value || props.politica || !props.herencia) return;
    inicio.value = "herencia"; preparar(datos(props.herencia, { origen_politica_id: props.herencia.politica_id }));
}
function consultar() {
    form.cancel(); editando.value = false; inicio.value = null; preparar(datos(props.politicaSeleccionada));
}
watch([() => props.version.id, () => props.politicaSeleccionada?.id, () => puedeCrearAhora.value, () => props.modoPolitica, () => props.herencia?.politica_id], () => {
    consultar();
    if (props.modoPolitica === "nueva" && puedeCrearAhora.value) nueva();
});
function guardar() {
    if (readonly.value) return;
    if (fueraDeRango.value) { document.getElementById("pol-maximo")?.focus(); return; }
    form.transform(data => ({ ...data, monto_maximo: data.monto_maximo == null ? null : Number(data.monto_maximo).toFixed(2) }))
        .post(route("originacion-politicas.store", props.version.id), { preserveScroll: true, onSuccess: consultar });
}
function seleccionar(id) {
    router.get(route("originacion-politicas.show", props.version.id), { politica_id: id, modo: "consulta", page: props.historial.current_page }, { preserveScroll: true });
}
</script>
<template>
    <AppLayout title="Política de originación">
        <template #card-header><PageHeader eyebrow="Configuración · Reglas de decisión" title="Política de originación" :description="version.producto.nombre + ' · versión de producto ' + version.numero"><template #actions><Link :href="route('productos-crediticios.index', {producto_id:version.producto.id, version_id:version.id})" class="text-primary underline">Volver a productos</Link></template></PageHeader></template>
        <template #card-content>
            <div class="originacion-content space-y-5 p-4 md:p-6">
                <p>Las condiciones contractuales del producto se congelan al activar o programar. Esta política define criterios internos de aprobación y tiene versionado independiente: cambiarla exige devolver y reenviar las solicitudes anteriores.</p>
                <Message severity="warn" :closable="false">Guardar configura criterios internos, no acredita validación jurídica ni habilita operaciones reales. El producto debe estar activo y vigente para seleccionarlo; la política permite comprobar los requisitos de aprobación.</Message>
                <div class="flex flex-wrap items-center gap-3"><p>{{ politica ? 'Política vigente ' + politica.numero : 'Política pendiente: se puede capturar y enviar, pero no aprobar' }}.</p><Button type="button" label="Guía de originación" icon="pi pi-book" outlined @click="guiaVisible = true" /><Button v-if="puedeCrearAhora && !editando" type="button" :label="politica ? 'Nueva versión de política' : 'Crear política'" @click="nueva" /></div>
                <Message v-if="version.estado === 'retirada'" severity="info" :closable="false">Versión de producto retirada. Su política e historia se consultan; no se crean políticas nuevas.</Message>
                <Message severity="info" :closable="false">{{ readonly ? ('Consulta · política ' + (politicaSeleccionada?.numero ?? 'sin configurar') + ' · versión de producto ' + version.numero) : (politica ? 'Nueva política a partir de la vigente ' + politica.numero : (origen ? 'Nueva política ' + nombreDestino + ' heredada de ' + nombreOrigen : 'Primera política de esta versión')) }}.</Message>
                <section v-if="historica" class="k-surface space-y-1 p-4 text-sm" aria-label="Trazabilidad de la política consultada">
                    <p>Registrada por {{ historica.creador?.name ?? 'usuario no disponible' }} · {{ fecha(historica.created_at) }} · confirmada al registrar.</p>
                    <p v-if="historica.origen">Heredada de {{ version.producto.nombre }} v{{ historica.origen.producto_version?.numero }} · Política {{ historica.origen.numero }}.</p>
                    <p v-if="historica.condiciones?.referencia_validacion" class="whitespace-pre-wrap">Referencia interna (histórica): {{ historica.condiciones.referencia_validacion }}</p>
                </section>
                <section v-if="primeraPolitica" class="space-y-3" aria-labelledby="pol-inicio">
                    <h2 id="pol-inicio" class="text-lg font-semibold">Cómo empezar</h2>
                    <p class="text-sm">Elegir una opción solo prepara el formulario. Revisa y selecciona límite, vigencia y documentos antes de confirmar.</p>
                    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        <button v-if="herencia" type="button" class="k-surface p-4 text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" :aria-pressed="inicio === 'herencia'" @click="heredar"><span class="block font-semibold">Heredar política anterior</span><span class="block text-sm">Copia las condiciones editables de {{ version.producto.nombre }} v{{ herencia.version_numero }} · Política {{ herencia.numero }}.</span></button>
                        <button v-for="perfil in perfiles" :key="perfil.clave" type="button" class="k-surface p-4 text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary" :aria-pressed="inicio === 'perfil:' + perfil.clave" @click="elegirPerfil(perfil)"><span class="block font-semibold">{{ perfil.titulo }}</span><span class="block text-sm">{{ perfil.descripcion }}</span></button>
                    </div>
                </section>
                <form class="space-y-5" @submit.prevent="guardar">
                    <div class="grid gap-5 md:grid-cols-2">
                        <fieldset class="k-surface min-w-0 space-y-4 p-4"><legend class="font-semibold">Aprobador y SIC</legend>
                            <div class="flex flex-col gap-1"><label for="pol-modalidad">Separación de funciones</label><Select input-id="pol-modalidad" aria-label="Separación de funciones" v-model="form.modalidad" :disabled="readonly" :options="[{label:'Dual: quien capturó no aprueba',value:'dual'},{label:'Individual: misma persona, decisión auditada',value:'individual'}]" option-label="label" option-value="value" fluid /><small>Individual admite la misma persona con permiso. Dual exige un aprobador distinto de quien capturó, modificó o envió, incluso con Super Admin.</small></div>
                            <div class="flex flex-col gap-1"><label for="pol-sic">Requisito SIC para PF</label><Select input-id="pol-sic" aria-label="Requisito SIC" v-model="form.sic" :disabled="readonly" :options="[{label:'SIC integrado requerido (sandbox para créditos QA)',value:'requerido'},{label:'Evaluación manual documentada permitida',value:'manual_permitido'}]" option-label="label" option-value="value" fluid /><small>Selecciona la evidencia admitida por la institución. La evaluación manual debe quedar documentada; no sustituye un SIC obligatorio.</small></div>
                            <fieldset v-if="form.sic === 'requerido'" class="min-w-0 space-y-3"><legend>Servicios SIC aceptados</legend><label v-for="s in [{clave:'fico_score_v2',nombre:'FICO Score v2'},{clave:'fintech',nombre:'Fintech Score'},{clave:'rc_fico_score',nombre:'Reporte de Crédito + FICO'}]" :key="s.clave" class="flex items-center gap-3"><Checkbox v-model="form.sic_apis" :disabled="readonly" :value="s.clave" /><span>{{ s.nombre }}</span></label><small>La consulta de la revisión debe corresponder a uno de estos servicios permitidos.</small><label for="pol-sin-score" class="block">Resultado sin score utilizable</label><Select input-id="pol-sin-score" v-model="form.sic_sin_score" :disabled="readonly" :options="[{label:'Bloquear aprobación',value:'bloquear'},{label:'Permitir evaluación manual documentada',value:'evaluacion_manual'}]" option-label="label" option-value="value" fluid /><p class="text-sm text-muted-color">Define qué hacer cuando no existe un score utilizable, sin inventar un umbral. Evaluación y PLD siguen siendo obligatorias.</p></fieldset>
                        </fieldset>
                        <fieldset class="k-surface min-w-0 space-y-4 p-4"><legend class="font-semibold">Límite y vigencia</legend>
                            <div class="flex flex-col gap-1"><label for="pol-maximo">Límite de aprobación (MXN)</label><InputNumber input-id="pol-maximo" v-model="form.monto_maximo" :disabled="readonly" :invalid="fueraDeRango || !!form.errors.monto_maximo" aria-describedby="pol-maximo-ayuda" mode="currency" currency="MXN" locale="es-MX" :min-fraction-digits="2" :max-fraction-digits="2" fluid required /><small id="pol-maximo-ayuda">Importe máximo aprobable con esta política, dentro del rango del producto: {{ rango }}.</small>
                                <Message v-if="fueraDeRango" severity="warn" :closable="false" role="status">{{ origen ? 'El límite heredado (' + money(form.monto_maximo) + ' MXN) está fuera del rango de esta versión (' + rango + '). Ajústalo antes de guardar.' : 'El límite está fuera del rango de esta versión (' + rango + '). Ajústalo antes de guardar.' }}</Message></div>
                            <div class="flex flex-col gap-1">
                                <label for="pol-reserva">Reserva de condiciones en días (opcional)</label>
                                <InputText id="pol-reserva" v-model="form.reserva_dias" :readonly="readonly" inputmode="numeric" placeholder="Sin reserva" />
                                <small>De 1 a 365 días desde el primer envío válido a revisión. Sin reserva solo se permiten cotizaciones informativas y solicitudes ordinarias.</small>
                            </div>
                            <div class="flex flex-col gap-1"><label for="pol-vigencia">Vigencia de aprobación en días</label><InputText id="pol-vigencia" v-model="form.vigencia_dias" :readonly="readonly" inputmode="numeric" required /><small>Entre 1 y 365; cuenta la fecha de aprobación como primer día. No es un plazo legal predeterminado ni la fecha de activación del producto.</small></div>
                        </fieldset>
                        <div v-if="catalogoExpediente" class="md:col-span-2 k-surface p-4">
                            <p>Los requisitos generales se suman una sola vez. La vigencia es común para cada titular.</p>
                            <RequisitosDocumentales v-model="form.expediente" :tipos="catalogoExpediente.tipos" :retirados="catalogoExpediente.retirados" :lectura="readonly" producto />
                            <Message v-if="form.errors.expediente" severity="error">{{form.errors.expediente}}</Message>
                        </div>
                        <fieldset class="k-surface min-w-0 p-4 md:col-span-2"><legend class="mb-2 font-semibold">Documentos requeridos por esta política · Persona física</legend><div class="grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3"><div v-for="tipo in tiposDocumento" :key="tipo.value" class="mb-2 flex items-center gap-2"><Checkbox :input-id="'pol-doc-' + tipo.value" v-model="form.documentos" :disabled="readonly" :value="tipo.value" /><label :for="'pol-doc-' + tipo.value">{{ tipo.label }}</label></div></div><small>Selecciona de uno a cinco tipos del expediente que la institución exige para aprobar. No constituye un checklist legal universal.</small></fieldset>
                    </div>
                    <fieldset class="k-surface space-y-3 p-4" :disabled="readonly">
                        <legend class="font-semibold">Personas morales · QA</legend>
                        <label>Evaluación empresarial<select v-model="form.pm_via" :disabled="readonly" class="block w-full border rounded p-2 bg-surface-0 dark:bg-surface-900"><option value="ninguna">No habilitar empresas</option><option value="manual">Permitir evaluación manual de empresas</option><option value="sic">Exigir RCC PM v2 · QA</option></select></label>
<label v-if="form.pm_via==='sic'">Empresa sin historial<select v-model="form.pm_sin_historial" :disabled="readonly" required class="block w-full border rounded p-2 bg-surface-0 dark:bg-surface-900"><option :value="null" disabled>Selecciona un criterio</option><option value="bloquear">Bloquear aprobación</option><option value="evaluacion_manual">Permitir evaluación humana justificada</option></select></label>
<template v-if="form.pm_via!=='ninguna'">
                            <p class="text-sm">Documentos adicionales necesarios para aprobar. Al enviar se validan acta y representación.</p>
                            <label v-for="(nombre, id) in documentosEmpresa" :key="id" class="flex gap-2"><input v-model="form.documentos_pm" type="checkbox" :value="id" /> {{ nombre }}</label>
                        </template>
                    </fieldset>
                    <fieldset class="k-surface space-y-3 p-4" :disabled="readonly">
                        <legend class="font-semibold">Respaldos obligatorios para aprobar · PF y PM</legend>
                        <label v-for="(nombre, id) in respaldos" :key="id" class="flex gap-2"><input v-model="form.respaldos" type="checkbox" :value="id" /> {{ nombre }}</label>
                        <p class="text-sm">Se pueden incorporar durante una devolución. Cada opción marcada requiere al menos una participación vigente.</p>
                    </fieldset>
                    <details class="k-surface p-4" :open="readonly && !!form.criterio_capacidad">
                        <summary class="cursor-pointer font-semibold">Opciones avanzadas</summary>
                        <div class="mt-3 flex flex-col gap-1"><div class="flex items-center"><label for="pol-instrucciones">Instrucciones de evaluación (opcional)</label><FieldHelp title="Instrucciones de evaluación" description="Texto opcional que verá quien registra el dictamen de Evaluación como ayuda de lectura. Si queda vacío, la aprobación y el dictamen siguen disponibles." example="Revisar ingresos y egresos documentados conforme al procedimiento interno vigente." /></div><Textarea id="pol-instrucciones" v-model="form.criterio_capacidad" :readonly="readonly" maxlength="1000" rows="3" :placeholder="readonly ? 'Sin instrucciones de evaluación' : ''" /><small>Hasta 1000 caracteres. No incluyas datos personales ni secretos.</small></div>
                    </details>
                    <div v-if="!readonly" class="flex items-start gap-2"><Checkbox input-id="pol-confirmacion" v-model="form.confirmacion" binary /><label for="pol-confirmacion">{{ origen ? 'Confirmo la política ' + nombreDestino + ' a partir de ' + nombreOrigen + '. Revisé las condiciones copiadas y el límite contra el rango de esta versión.' : 'Confirmo esta nueva versión; las solicitudes anteriores deben devolverse y reenviarse antes de aprobar.' }}</label></div>
                    <Message v-for="(error,key) in form.errors" :key="key" severity="error" :closable="false">{{ error }}</Message>
                    <div v-if="!readonly" class="flex flex-wrap gap-3"><Button type="button" label="Cancelar nueva política" severity="secondary" @click="consultar" /><Button type="submit" label="Guardar nueva versión de política" :loading="form.processing" /></div>
                </form>
                <section><h2 class="text-lg font-semibold">Historia de políticas</h2><p v-if="!historial.data.length" class="mt-2 text-sm">Esta versión aún no tiene políticas registradas.</p><div v-for="item in historial.data" :key="item.id" class="mt-3 flex flex-wrap items-center gap-3"><Button type="button" :label="'Consultar política ' + item.numero" outlined @click="seleccionar(item.id)" /><span>{{ fecha(item.created_at) }} · {{ item.creador?.name ?? 'usuario no disponible' }}<template v-if="item.origen"> · heredada de v{{ item.origen.producto_version?.numero }} · Política {{ item.origen.numero }}</template></span></div><Paginator v-if="historial.total > historial.per_page" :first="(historial.current_page-1)*historial.per_page" :rows="historial.per_page" :total-records="historial.total" @page="event => router.get(route('originacion-politicas.show',version.id),{page:event.page+1,politica_id:politicaSeleccionada?.id,modo:'consulta'},{preserveScroll:true})" /></section>
            </div>
            <Drawer v-model:visible="guiaVisible" header="Guía de la política de originación" position="right" :style="{width:'min(38rem,96vw)'}"><div class="space-y-4"><p>La versión del producto conserva condiciones contractuales. La política define cómo se evalúa y aprueba una solicitud y conserva su propio número.</p><p>Borrador permite configurar. Activar o programar congela condiciones; la vigencia empresarial determina cuándo se ofrece el producto. Una política pendiente no impide capturar ni enviar, pero no permite aprobar: la solicitud enviada sin política debe devolverse y reenviarse para incorporarla a una nueva revisión.</p><p>La primera política de una versión puede partir de un perfil o heredar la política vigente de la versión anterior del mismo producto. Los perfiles solo preparan el formulario; heredar copia condiciones editables y exige revisar el límite y confirmar la nueva política.</p><p>Una política nueva conserva la anterior. Las solicitudes que usaron otra política deben devolverse y reenviarse; luego se renuevan los dictámenes correspondientes.</p><p>Los valores los decide la institución conforme a su procedimiento. Esta ayuda explica los campos y no recomienda límites financieros ni acredita cumplimiento legal.</p></div></Drawer>
        </template>
    </AppLayout>
</template>
