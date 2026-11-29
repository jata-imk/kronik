<script setup>
import { useOpcionesRemotas } from "@/Composables/useOpcionesRemotas";
import PageHeader from "@/Components/PageHeader.vue";
import { Link, router } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { computed, ref, watch } from "vue";
import { solicitudEstados, solicitudEditable } from "@/Utils/solicitudEstados";
import SolicitudResolucionForm from "@/Components/Solicitudes/SolicitudResolucionForm.vue";
import SolicitudDictamenPanel from "@/Components/Solicitudes/SolicitudDictamenPanel.vue";
import SolicitudAprobacion from "@/Components/Solicitudes/SolicitudAprobacion.vue";
import "../../../css/originacion.css";
import { formatMoneyWithCents as money } from "@/Pages/ProductosCrediticios/productValidation";
const props = defineProps({ solicitud: Object, creditoId: Number, revision: { type: Object, default: null }, can: Object, responsables: Array, resoluciones: { type: Array, default: () => [] }, dictamenes: { type: Object, default: () => ({ evaluacion: null, pld: null }) }, aprobacion: { type: Object, default: null }, aprobacionVencida: Boolean, enfocarRequisitos: Boolean, originacion: { type: Object, default: null } });
const estadoSolicitud = ref(null);
const checklist = ref(null);
const accionDocumental = computed(() => props.solicitud.estado === "en_revision"
    ? props.aprobacion?.requisitos.find(item => item.clave.startsWith("documento_") && !item.cumplido && item.accion)?.accion
    : null);
watch([() => props.enfocarRequisitos, checklist, estadoSolicitud], ([enfocar, requisitos, estado]) => {
    if (enfocar && !requisitos?.enfocar()) estado?.focus();
}, { flush: "post" });
const envio = useForm({ lock_version: props.solicitud.lock_version });
const assignment = useForm({ lock_version: props.solicitud.lock_version, responsable_id: props.solicitud.responsable_id });
const choices = useOpcionesRemotas(() => [...(props.responsables ?? []), ...(props.solicitud.responsable ? [props.solicitud.responsable] : [])], () => route("solicitudes.responsables.index", props.solicitud.id), () => assignment.responsable_id);
// Required capture only: destino is optional and shown with the conditions when present.
const campos = { producto_version_id: "Producto y versión", monto: "Monto", plazo: "Número de pagos", periodicidad: "Periodicidad", metodo: "Amortización", fecha_estimada: "Fecha estimada" };
const totalCampos = Object.keys(campos).length;
// Mirrors SolicitudService::REQUERIDOS_ENVIO and Laravel's blank(); the server remains authoritative on submit.
const capturado = (valor) => valor !== null && valor !== undefined && String(valor).trim() !== "";
const completos = computed(() => Object.keys(campos).filter((k) => capturado(props.solicitud[k])).length);
const actualizando = ref(false);
const actualizacion = ref("");
function actualizar() {
    if (actualizando.value) return;
    actualizando.value = true;
    actualizacion.value = "";
    router.reload({
        onSuccess: () => { actualizacion.value = "Información actualizada. Se volvieron a comprobar los requisitos; recargar no modifica ni renueva dictámenes."; },
        onError: () => { actualizacion.value = "No se pudo actualizar. Intenta nuevamente."; },
        onFinish: () => { actualizando.value = false; if (!actualizacion.value) actualizacion.value = "La actualización no se completó. Intenta nuevamente."; },
    });
}
const eventos = { creada: "Solicitud creada", borrador_actualizado: "Captura actualizada", enviada: "Enviada a revisión", asignada: "Responsable asignado", devuelta: "Devuelta para corrección", rechazada: "Solicitud rechazada", cancelada: "Solicitud cancelada", dictamen_registrado: "Revisión especializada registrada", aprobada: "Solicitud aprobada", paquete_preparado: "Contrato y tabla de pagos preparados", paquete_reintentado: "Generación del contrato QA reintentada", firma_recibida: "Copia firmada recibida", firma_rechazada: "Copia firmada rechazada", formalizada_qa: "Firma aceptada · formalización QA", desembolso_qa: "Desembolso QA registrado" };
function enviar() {
    envio.lock_version = props.solicitud.lock_version;
    envio.post(route("solicitudes.enviar", props.solicitud.id), { preserveScroll: true });
}
function asignar() {
    assignment.lock_version = props.solicitud.lock_version;
    assignment.patch(route("solicitudes.asignar", props.solicitud.id), { preserveScroll: true });
}
</script>

<template>
    <AppLayout :title="`Solicitud ${solicitud.folio ?? `SOL-${solicitud.id}`}`">
        <template #card-header>
            <PageHeader eyebrow="Operación · Originación" :title="`Solicitud ${solicitud.folio ?? `SOL-${solicitud.id}`}`" :description="`${solicitud.cliente.primer_nombre} ${solicitud.cliente.apellido_paterno} · ${solicitud.sucursal.nombre}`">
                <template #actions><Link :href="route('solicitudes.index')" class="text-primary underline">Volver a solicitudes</Link></template>
            </PageHeader>
        </template>
        <template #card-content>
            <Message v-if="solicitud.folio_historico" severity="info" :closable="false">Folio asignado posteriormente. Los documentos y evidencias históricos conservan su contenido original.</Message>
            <div class="originacion-content space-y-6 p-4 md:p-6">
                <Message severity="info" :closable="false">{{ solicitudEditable(solicitud.estado) ? 'Siguiente paso: completa la captura y envía a revisión. Guardar el borrador todavía no habilita Evaluación ni PLD.' : solicitudEstados[solicitud.estado]?.siguiente }}</Message>
                <Message v-if="aprobacionVencida" severity="warn" :closable="false">La aprobación venció. Devuelve y reenvía para obtener nuevos dictámenes y resolución antes de formalizar.</Message>
                <section class="rounded border border-surface-200 p-4 dark:border-surface-700">
                    <h2 ref="estadoSolicitud" tabindex="-1" class="text-lg font-semibold">{{ solicitudEstados[solicitud.estado]?.label }}</h2>
                    <p>Responsable: {{ solicitud.responsable.name }}</p>
                    <p>Siguiente paso: {{ solicitudEstados[solicitud.estado]?.siguiente }}</p>
                    <p class="mt-3">Captura: {{ completos }}/{{ totalCampos }} datos obligatorios. No representa avance de aprobación.</p>
                    <ul class="mt-3 grid gap-2 md:grid-cols-2"><li v-for="(label, field) in campos" :key="field" class="flex items-center gap-2"><i :class="capturado(solicitud[field]) ? 'pi pi-check-circle text-green-600' : 'pi pi-clock text-amber-600'" aria-hidden="true" /><span><span class="sr-only">{{ capturado(solicitud[field]) ? 'Completo:' : 'Pendiente:' }}</span> {{ label }}</span></li></ul>
                </section>
                <div class="flex flex-wrap gap-4">
                    <Link v-if="creditoId" :href="route('creditos.show', creditoId)" class="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-contrast"><i class="pi pi-wallet mr-2" />Abrir crédito CR-{{ creditoId }}</Link>
                    <Link v-else-if="can.desembolso && solicitud.estado === 'formalizada'" :href="route('solicitudes.desembolso.create', solicitud.id)" class="rounded-lg bg-primary px-4 py-2 font-semibold text-primary-contrast"><i class="pi pi-send mr-2" aria-hidden="true" />Registrar desembolso QA</Link>
                    <Link v-if="can.paquete" :href="route('solicitudes.paquete.show', solicitud.id)" class="text-primary underline"><i class="pi pi-file-pdf mr-2" aria-hidden="true" />Contrato y tabla de pagos</Link>
                    <Link :href="route('clientes.expediente.show', solicitud.cliente_id)" class="text-primary underline">Expediente y documentos del cliente</Link>
                    <Link v-if="can.sic" :href="route('clientes.historial-crediticio.show', solicitud.cliente_id)" class="text-primary underline">Historial SIC</Link>
                    <Link v-if="can.politica && solicitud.producto_version_id" :href="route('originacion-politicas.show', solicitud.producto_version_id)" class="text-primary underline">Configurar política de originación</Link>
                    <Link v-if="can.update && solicitudEditable(solicitud.estado)" :href="route('solicitudes.edit', solicitud.id)" class="text-primary underline">{{ solicitud.estado === 'devuelta' ? 'Corregir solicitud' : 'Editar solicitud' }}</Link>
                </div>
                <section>
                    <h2 class="text-lg font-semibold">Condiciones solicitadas</h2>
                    <p>Producto: {{ solicitud.producto_version?.producto?.nombre ?? "Pendiente" }} · Monto: {{ solicitud.monto == null ? "Pendiente" : money(solicitud.monto) }} MXN</p>
                    <p>{{ solicitud.plazo ?? "—" }} pagos · {{ solicitud.periodicidad ?? "Periodicidad pendiente" }} · Fecha estimada: {{ solicitud.fecha_estimada ?? "Pendiente" }}</p>
                    <p v-if="solicitud.destino" class="whitespace-pre-wrap">Destino: {{ solicitud.destino }}</p>
                </section>
                <section v-if="can.update && solicitudEditable(solicitud.estado)">
                    <Message v-for="(error, key) in envio.errors" :key="key" severity="error" :closable="false">{{ error }}</Message>
                    <Message v-if="originacion?.estado === 'pendiente' && originacion.version_retirada" severity="warn" :closable="false" class="mb-3">La versión del producto está retirada y no admite una política nueva. Corrige la solicitud para elegir una versión vigente antes de enviarla.</Message>
                    <Message v-else-if="originacion?.estado === 'pendiente'" severity="warn" :closable="false" class="mb-3">Este producto aún no tiene política de originación. Puedes enviar, pero después de configurarla habrá que devolver y reenviar la solicitud para incorporar la política a una nueva revisión antes de aprobar.</Message>
                    <Button v-empresa-operacion="'originar'" label="Enviar a revisión" :loading="envio.processing" @click="enviar" />
                    <p class="mt-2 text-sm">Al enviar se congela la revisión y se validan las condiciones contra el producto vigente. No genera consultas SIC ni movimientos monetarios.</p>
                </section>
                <form v-if="can.assign && !['rechazada', 'cancelada'].includes(solicitud.estado)" class="flex flex-wrap items-end gap-3 rounded-2xl border border-surface-200 p-4 dark:border-surface-700" @submit.prevent="asignar">
                    <div class="flex min-w-0 flex-1 flex-col gap-1 sm:max-w-80"><label for="sol-responsable">Responsable</label><Select input-id="sol-responsable" aria-label="Responsable" v-model="assignment.responsable_id" :options="choices.options.value" @filter="choices.search" :loading="choices.loading.value" option-label="name" option-value="id" filter filter-placeholder="Buscar por nombre" empty-filter-message="No hay responsables con ese nombre." fluid /><small>Usuarios activos autorizados de esta sucursal.</small><small v-if="choices.error.value" class="text-red-500">{{ choices.error.value }}</small></div>
                    <Button type="submit" label="Asignar responsable" :loading="assignment.processing" class="w-full sm:w-auto" />
                    <Message v-for="(error, key) in assignment.errors" :key="key" severity="error" :closable="false">{{ error }}</Message>
                </form>
                <Link v-if="accionDocumental" :href="route(accionDocumental.ruta, accionDocumental.parametros)" class="inline-block rounded-lg bg-primary px-4 py-2 font-semibold text-primary-contrast">
                    {{ accionDocumental.etiqueta }}
                </Link>
                <div class="originacion-dictamenes grid items-start gap-4 xl:grid-cols-2">
                    <SolicitudDictamenPanel v-if="dictamenes.evaluacion !== null" tipo="evaluacion" :solicitud="solicitud" :registros="dictamenes.evaluacion" :puede-registrar="can.evaluate" :instrucciones="aprobacion?.politica?.condiciones?.criterio_capacidad ?? ''" />
                    <SolicitudDictamenPanel v-if="dictamenes.pld !== null" tipo="pld" :solicitud="solicitud" :registros="dictamenes.pld" :puede-registrar="can.compliance" />
                </div>
                <SolicitudAprobacion ref="checklist" :solicitud="solicitud" :estado="aprobacion" :puede-aprobar="can.approve" />
                <SolicitudResolucionForm :solicitud="solicitud" :can="can" :responsables="responsables" />
                <section v-if="resoluciones.length">
                    <h2 class="text-lg font-semibold">Resoluciones recientes</h2>
                    <p class="text-sm">Últimas 30 operaciones. Las revisiones anteriores se conservan aunque corrijas la captura.</p>
                    <article v-for="item in resoluciones" :key="item.id" class="mt-3 border-l-2 pl-3">
                        <p>{{ { devolver: 'Devolución', rechazar: 'Rechazo', cancelar: 'Cancelación', aprobar: 'Aprobación' }[item.accion] }} · {{ item.actor.name }} · {{ new Date(item.created_at).toLocaleString('es-MX') }}</p>
                        <p v-if="item.vigente_hasta">Vigencia registrada: hasta {{ item.vigente_hasta }} inclusive. Una devolución o cambio de evidencia exige nueva revisión; no autoriza desembolso.</p>
                        <p class="whitespace-pre-wrap">{{ item.motivo }}</p>
                    </article>
                </section>
                <section v-if="revision">
                    <h2 class="text-lg font-semibold">Revisión {{ revision.numero }} conservada</h2>
                    <p class="break-all text-sm">Huella: {{ revision.snapshot_hash }}</p>
                    <p>La simulación guardada es informativa y no incluye IVA. No es contrato ni saldo real.</p>
                    <DataTable :value="revision.snapshot.simulacion_informativa.tabla" scrollable paginator :rows="10">
                        <Column field="numero" header="Pago" /><Column field="fecha" header="Fecha" /><Column field="capital" header="Capital" /><Column field="interes" header="Interés" /><Column field="comisiones" header="Comisiones" /><Column field="pago_total" header="Total proyectado" />
                    </DataTable>
                </section>
                <section>
                    <h2 class="text-lg font-semibold">Actividad reciente</h2>
                    <p class="text-sm">Últimos 30 eventos, del más reciente al más antiguo.</p>
                    <ol class="mt-3 space-y-2"><li v-for="evento in solicitud.eventos" :key="evento.id">{{ eventos[evento.tipo] ?? evento.tipo }} · {{ evento.actor.name }} · {{ new Date(evento.created_at).toLocaleString("es-MX") }}</li></ol>
                </section>
                <div class="space-y-2"><Button outlined icon="pi pi-refresh" label="Actualizar datos de la solicitud" :loading="actualizando" :disabled="actualizando" @click="actualizar" /><p class="text-sm text-surface-500">Recarga la información del servidor; no edita la captura ni renueva dictámenes.</p><p role="status" aria-live="polite">{{ actualizacion }}</p></div>
            </div>
        </template>
    </AppLayout>
</template>
