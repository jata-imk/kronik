<script setup>
import { Link } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import { computed, ref } from "vue";
import DocumentFileInput from "@/Components/Documents/DocumentFileInput.vue";
import PrivateDocumentViewer from "@/Components/Documents/PrivateDocumentViewer.vue";

const props = defineProps({
    solicitud: Object,
    actual: Object,
    firmas: Object,
    requisitos: Object,
    formalizacion: Object,
    pendiente: Boolean,
    can: Object,
    maxArchivoKb: Number,
    fechaFirmaMin: { type: String, default: "" },
    fechaFirmaMax: { type: String, default: "" },
});
const drawer = ref(false);
const seleccion = ref(null);
const viewer = ref(false);
const archivo = ref(null);
const initialReceipt = () => ({ archivo: null, fecha_firma: "", confirmacion_qa: false, idempotency_key: crypto.randomUUID(), lock_version: props.solicitud.lock_version });
const recibir = useForm(initialReceipt());
const revision = useForm({ estado_firma: "aceptada", firmantes: [], motivo: "", confirmacion_revision: false, confirmacion_qa: false, lock_version: props.solicitud.lock_version });
const bloqueos = computed(() => props.requisitos?.requisitos.filter(r => !r.cumplido) ?? []);
const recibirFieldKeys = new Set(["archivo", "fecha_firma", "confirmacion_qa"]);
const revisionFieldKeys = new Set(["estado_firma", "motivo", "confirmacion_revision", "confirmacion_qa"]);
const erroresGeneralesRecibir = computed(() => Object.entries(recibir.errors ?? {}).filter(([key]) => !recibirFieldKeys.has(key)));
const erroresGeneralesRevision = computed(() => Object.entries(revision.errors ?? {}).filter(([key]) => !revisionFieldKeys.has(key)));
const fechaHora = value => value ? new Date(value).toLocaleString("es-MX") : "";
const estados = { recibida: ["Pendiente de revisión", "warn"], aceptada: ["Firma aceptada", "success"], rechazada: ["Copia rechazada", "danger"] };
function reiniciarRecepcion() {
    // Inertia promotes successful submissions to defaults; signature date must always be captured explicitly from the document.
    recibir.defaults?.(initialReceipt());
    recibir.reset?.();
    recibir.clearErrors?.();
}
function abrirRecepcion() {
    reiniciarRecepcion();
    drawer.value = true;
}
function enviar() {
    recibir.lock_version = props.solicitud.lock_version;
    recibir.post(route("solicitudes.firmas.store", [props.solicitud.id, props.actual.id]), {
        preserveScroll: true,
        onSuccess: () => {
            drawer.value = false;
            reiniciarRecepcion();
        },
    });
}
function revisar(item) {
    seleccion.value = item;
    // Inertia promotes successful submissions to defaults; never reuse a previous verdict or confirmation.
    revision.defaults?.({ estado_firma: "aceptada", firmantes: [], motivo: "", confirmacion_revision: false, confirmacion_qa: false, lock_version: props.solicitud.lock_version });
    revision.reset?.();
    revision.clearErrors?.();
}
function confirmar() {
    revision.lock_version = props.solicitud.lock_version;
    revision.post(route("solicitudes.firmas.review", [props.solicitud.id, seleccion.value.id]), { preserveScroll: true, onSuccess: () => { seleccion.value = null; } });
}
function ver(item) { archivo.value = item; viewer.value = true; }
</script>

<template>
    <section class="space-y-4 rounded-2xl border border-surface-200 p-5 dark:border-surface-700" aria-label="Firma del contrato">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div><p class="text-xs font-semibold uppercase tracking-widest text-primary"><i class="pi pi-pencil mr-2" aria-hidden="true" />Firma autógrafa digitalizada</p><h2 class="mt-2 text-xl font-semibold">Recibir y revisar la copia firmada</h2></div>
            <Button v-if="can.recibirFirma && actual && !pendiente && !formalizacion" v-empresa-operacion="'formalizar'" label="Recibir copia firmada" icon="pi pi-upload" :disabled="!requisitos?.permitido" @click="abrirRecepcion" />
        </div>
        <p class="text-sm text-surface-600 dark:text-surface-300">Descarga el contrato y su tabla, reúne las firmas y digitaliza todas las páginas en un PDF. Cargarlo no lo aprueba: una persona autorizada debe compararlo con el original. El sistema conserva archivos y responsables; no autentica automáticamente una firma ni utiliza firma electrónica.</p>
        <Message v-if="formalizacion" severity="success" :closable="false"><strong>Formalizada en QA.</strong> La copia fue aceptada y quedó ligada al contrato y tabla originales. {{ solicitud.estado === 'desembolsada' ? 'Desembolso QA registrado: consulta el crédito relacionado.' : 'No hay desembolso registrado; continúa desde Registrar desembolso QA si tienes permiso.' }} No autoriza dinero real.</Message>
        <Message v-else-if="!actual" severity="info" :closable="false">Primero prepara el contrato y la tabla de pagos de la aprobación actual.</Message>
        <Message v-else-if="pendiente" severity="info" :closable="false">Hay una copia pendiente. Un responsable con permiso de revisión debe aceptarla o rechazarla. No necesitas volver a subirla.</Message>
        <ul v-if="!formalizacion && actual && bloqueos.length" class="space-y-2" aria-label="Pendientes para aceptar la firma">
            <li v-for="item in bloqueos" :key="item.clave" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-100"><i class="pi pi-exclamation-circle mr-2" aria-hidden="true" />{{ item.mensaje }}</li>
        </ul>
        <div v-if="!firmas?.data?.length" class="rounded-xl bg-surface-50 p-5 text-sm dark:bg-surface-900">Todavía no se han recibido copias firmadas. Si no ves la acción, solicita el permiso de recepción al administrador.</div>
        <article v-for="item in firmas?.data ?? []" :key="item.id" class="space-y-3 rounded-xl border border-surface-200 p-4 dark:border-surface-700">
            <div class="flex flex-wrap items-center justify-between gap-3"><div><h3 class="font-semibold">Copia #{{ item.id }} · {{ item.actual ? 'Contrato actual' : 'Contrato histórico' }}</h3><p class="mt-1 text-sm text-surface-500">Firmada el {{ item.fecha_firma }} · Recibida por {{ item.receptor ?? `usuario #${item.recibida_por}` }} el {{ fechaHora(item.recibida_en) }}<span v-if="item.revisada_por"> · Revisada por {{ item.revisor ?? `usuario #${item.revisada_por}` }} el {{ fechaHora(item.revisada_en) }}</span></p></div><Tag :value="estados[item.estado]?.[0]" :severity="estados[item.estado]?.[1]" /></div>
            <p v-if="item.motivo" class="rounded-lg bg-surface-50 p-3 text-sm dark:bg-surface-900">Observaciones: {{ item.motivo }}</p>
            <div class="flex flex-wrap gap-2"><Button label="Ver copia firmada" icon="pi pi-eye" severity="secondary" @click="ver(item)" /><Button v-if="can.revisarFirma && item.actual && item.estado === 'recibida' && solicitud.estado === 'aprobada'" label="Revisar firma" icon="pi pi-check-square" @click="revisar(item)" /></div>
            <p class="break-all text-xs text-surface-500">Huella del archivo: {{ item.archivo_hash }}</p>
        </article>
        <nav v-if="firmas?.last_page > 1" class="flex justify-between gap-3" aria-label="Páginas de firmas"><Link v-if="firmas.prev_page_url" :href="firmas.prev_page_url" class="text-primary">Anteriores</Link><span>Página {{ firmas.current_page }} de {{ firmas.last_page }}</span><Link v-if="firmas.next_page_url" :href="firmas.next_page_url" class="text-primary">Siguientes</Link></nav>
        <Drawer v-model:visible="drawer" position="right" header="Recibir copia firmada" class="!w-full md:!w-[36rem]">
            <form class="space-y-5" novalidate @submit.prevent="enviar">
                <Message severity="warn" :closable="false">Prueba QA sin validez contractual. Adjunta el contrato completo, incluidas la tabla y las firmas. Una nueva copia no reemplaza la evidencia rechazada.</Message>
                <div>
                    <label for="firma-archivo" class="mb-2 block font-semibold">Contrato firmado en PDF *</label>
                    <DocumentFileInput input-id="firma-archivo" v-model="recibir.archivo" pdf-only :max-kb="maxArchivoKb || 10240" :error="recibir.errors.archivo" error-id="firma-archivo-error" described-by="firma-archivo-ayuda" @clear-error="recibir.clearErrors?.('archivo')" />
                    <p id="firma-archivo-ayuda" class="mt-1 text-sm text-surface-500">PDF legible con todas las páginas y la tabla firmada (hasta {{ maxArchivoKb || 10240 }} KB). El archivo será privado y se conservará su huella.</p>
                </div>
                <div>
                    <label for="firma-fecha" class="mb-2 block font-semibold">Fecha de firma *</label>
                    <InputText id="firma-fecha" v-model="recibir.fecha_firma" type="date" :min="fechaFirmaMin || undefined" :max="fechaFirmaMax || undefined" :invalid="!!recibir.errors.fecha_firma" :aria-invalid="recibir.errors.fecha_firma ? 'true' : undefined" :aria-describedby="recibir.errors.fecha_firma ? 'firma-fecha-ayuda firma-fecha-error' : 'firma-fecha-ayuda'" class="w-full" @update:model-value="recibir.clearErrors?.('fecha_firma')" />
                    <p id="firma-fecha-ayuda" class="mt-2 text-sm text-surface-500">Coteja y captura explícitamente la fecha que consta en el documento firmado<span v-if="fechaFirmaMin && fechaFirmaMax"> (entre {{ fechaFirmaMin }} y {{ fechaFirmaMax }})</span><span v-else> (entre la generación del contrato y hoy)</span>. La fecha real de recepción se registra por separado.</p>
                    <Message v-if="recibir.errors.fecha_firma" id="firma-fecha-error" severity="error" size="small" :closable="false" class="mt-2">{{ recibir.errors.fecha_firma }}</Message>
                </div>
                <div>
                    <label for="firma-confirmacion-qa" class="flex items-start gap-3"><Checkbox input-id="firma-confirmacion-qa" v-model="recibir.confirmacion_qa" :invalid="!!recibir.errors.confirmacion_qa" :pt="{ input: { 'aria-describedby': recibir.errors.confirmacion_qa ? 'firma-confirmacion-qa-error' : undefined } }" binary @update:model-value="recibir.clearErrors?.('confirmacion_qa')" /><span>Confirmo que es una firma de prueba QA, sin validez contractual.</span></label>
                    <Message v-if="recibir.errors.confirmacion_qa" id="firma-confirmacion-qa-error" severity="error" size="small" :closable="false" class="mt-2">{{ recibir.errors.confirmacion_qa }}</Message>
                </div>
                <Message v-for="[key, error] in erroresGeneralesRecibir" :key="key" severity="error" :closable="false">{{ error }}</Message>
                <p v-if="recibir.progress" role="status">Enviando {{ recibir.progress.percentage }} %</p>
                <Button type="submit" label="Enviar copia para revisión" icon="pi pi-upload" :loading="recibir.processing" class="w-full" />
            </form>
        </Drawer>
        <Drawer :visible="!!seleccion" @update:visible="value => { if (!value) seleccion = null; }" position="right" header="Revisar firma" class="!w-full md:!w-[38rem]">
            <form v-if="seleccion" class="space-y-5" novalidate @submit.prevent="confirmar">
                <Message severity="info" :closable="false">Compara ambas versiones: mismo cliente y condiciones, todas las páginas y anexos, firmas legibles y fecha correcta. No aceptes una copia incompleta o alterada.</Message>
                <div class="flex flex-wrap gap-2"><Button label="Ver original" severity="secondary" @click="ver(actual.documento)" /><Button label="Ver copia firmada" severity="secondary" @click="ver(seleccion)" /></div>
                <div>
                    <label for="firma-resultado" class="mb-2 block font-semibold">Resultado *</label>
                    <Select inputId="firma-resultado" aria-label="Resultado de firma" v-model="revision.estado_firma" :options="[{label:'Aceptar firma y formalizar QA',value:'aceptada'},{label:'Rechazar copia y pedir corrección',value:'rechazada'}]" optionLabel="label" optionValue="value" :invalid="!!revision.errors.estado_firma" class="w-full" />
                    <Message v-if="revision.errors.estado_firma" severity="error" size="small" :closable="false" class="mt-2">{{ revision.errors.estado_firma }}</Message>
                </div>
                <div>
                    <label for="firma-motivo" class="mb-2 block font-semibold">Observaciones {{ revision.estado_firma === 'rechazada' ? '*' : '(opcional)' }}</label>
                    <Textarea id="firma-motivo" v-model="revision.motivo" :required="revision.estado_firma === 'rechazada'" minlength="10" maxlength="2000" rows="3" :invalid="!!revision.errors.motivo" :aria-invalid="revision.errors.motivo ? 'true' : undefined" :aria-describedby="revision.errors.motivo ? 'firma-motivo-ayuda firma-motivo-error' : 'firma-motivo-ayuda'" class="w-full" />
                    <p id="firma-motivo-ayuda" class="text-sm text-surface-500">Explica qué debe corregirse. Visible para quienes consultan el contrato; no incluyas información reservada de PLD o SIC.</p>
                    <Message v-if="revision.errors.motivo" id="firma-motivo-error" severity="error" size="small" :closable="false" class="mt-2">{{ revision.errors.motivo }}</Message>
                </div>
                <div v-if="revision.estado_firma === 'aceptada'">
                    <fieldset v-if="actual?.firmantes?.length" class="mb-4 space-y-2">
                        <legend class="font-semibold">Comprueba cada firma en la misma copia</legend>
                        <label v-for="parte in actual.firmantes" :key="parte.id" class="flex gap-2"><input v-model="revision.firmantes" type="checkbox" :value="parte.id" /> {{ parte.nombre }} · {{ parte.funcion }}</label>
                    </fieldset>
                    <label class="flex items-start gap-3"><Checkbox v-model="revision.confirmacion_revision" :invalid="!!revision.errors.confirmacion_revision" binary /><span>Comparé todas las páginas, condiciones, identidad y firmas con el original.</span></label>
                    <Message v-if="revision.errors.confirmacion_revision" severity="error" size="small" :closable="false" class="mt-2">{{ revision.errors.confirmacion_revision }}</Message>
                </div>
                <div>
                    <label class="flex items-start gap-3"><Checkbox v-model="revision.confirmacion_qa" :invalid="!!revision.errors.confirmacion_qa" binary /><span>Confirmo la revisión exclusivamente QA, sin autorización de dinero real.</span></label>
                    <Message v-if="revision.errors.confirmacion_qa" severity="error" size="small" :closable="false" class="mt-2">{{ revision.errors.confirmacion_qa }}</Message>
                </div>
                <Message v-for="[key, error] in erroresGeneralesRevision" :key="key" severity="error" :closable="false">{{ error }}</Message>
                <Button type="submit" v-empresa-operacion="revision.estado_firma === 'aceptada' ? 'formalizar' : 'atender_cartera'" :label="revision.estado_firma === 'aceptada' ? 'Aceptar firma y formalizar QA' : 'Confirmar rechazo de copia'" :severity="revision.estado_firma === 'aceptada' ? 'success' : 'danger'" :disabled="revision.estado_firma === 'aceptada' && !requisitos?.permitido" :loading="revision.processing" class="w-full" />
            </form>
        </Drawer>
        <PrivateDocumentViewer v-model:visible="viewer" :url="archivo?.view_url ?? ''" :downloadUrl="archivo?.download_url ?? ''" name="Contrato QA" />
    </section>
</template>
