<script setup>
import { respaldos } from "@/Components/Solicitudes/respaldos";
import Participantes from "./Participantes.vue";
import { useOpcionesRemotas } from "@/Composables/useOpcionesRemotas";
import PageHeader from "@/Components/PageHeader.vue";
import { Link, router } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { computed, nextTick, ref, watch } from "vue";
import { solicitudEstados, solicitudEditable } from "@/Utils/solicitudEstados";
import SolicitudResolucionForm from "@/Components/Solicitudes/SolicitudResolucionForm.vue";
import SolicitudDictamenPanel from "@/Components/Solicitudes/SolicitudDictamenPanel.vue";
import SolicitudAprobacion from "@/Components/Solicitudes/SolicitudAprobacion.vue";
import SolicitudRecorrido from "@/Components/Solicitudes/SolicitudRecorrido.vue";
import "../../../css/originacion.css";
import { formatMoneyWithCents as money } from "@/Pages/ProductosCrediticios/productValidation";
const props = defineProps({
    pendientesExpediente: Array, reporteSicId: Number, empresaSolicitante: Boolean, respaldosSolicitados: Array, oferta: Object, avisoFiscal: String, participantes: Array, historial: Array, preparacion: Object, vinculable: Number, completar: Boolean, solicitud: Object, revision: { type: Object, default: null }, can: Object, responsables: Array, resoluciones: { type: Array, default: () => [] }, dictamenes: { type: Object, default: () => ({ evaluacion: null, pld: null }) }, aprobacion: { type: Object, default: null }, enfocar: { type: String, default: null }, originacion: { type: Object, default: null }, recorrido: { type: Object, default: null } });
const estadoSolicitud = ref(null);
const checklist = ref(null);
const evaluacionPanel = ref(null);
const pldPanel = ref(null);
const resolucionForm = ref(null);
const envioBoton = ref(null);
const resolucionesTitulo = ref(null);
const revisionTitulo = ref(null);
const enfocarElemento = (el) => { if (!el) return false; el.focus(); el.scrollIntoView?.({ block: "start", behavior: window.matchMedia?.("(prefers-reduced-motion: reduce)").matches ? "auto" : "smooth" }); return true; };
// Sections reachable from the stepper (?enfocar=… or in-page anchors); falls back to the status heading.
const destinos = {
    estado: () => enfocarElemento(estadoSolicitud.value),
    envio: () => enfocarElemento(envioBoton.value?.$el ?? envioBoton.value),
    requisitos: () => checklist.value?.enfocar() ?? false,
    evaluacion: () => evaluacionPanel.value?.enfocar() ?? false,
    pld: () => pldPanel.value?.enfocar() ?? false,
    resolucion: () => resolucionForm.value?.enfocar() ?? false,
    resoluciones: () => enfocarElemento(resolucionesTitulo.value),
    revision: () => enfocarElemento(revisionTitulo.value),
};
async function irA(seccion) {
    await nextTick();
    if (!destinos[seccion]?.()) enfocarElemento(estadoSolicitud.value);
}
watch([() => props.enfocar, estadoSolicitud], ([seccion, estado]) => {
    if (seccion && estado) irA(seccion);
}, { flush: "post" });
const vinculo = useForm({ cliente_id: null, lock_version: null });
function vincular() {
    if (!props.vinculable || vinculo.processing) return;
    vinculo.transform(() => ({ cliente_id: props.vinculable, lock_version: props.solicitud.lock_version })).post(route("solicitudes.vincular", props.solicitud.id), { preserveState: "errors" });
}
const cambiosOferta = useForm({ fecha_estimada: props.solicitud.fecha_estimada, destino: props.solicitud.destino, lock_version: props.solicitud.lock_version });
const envio = useForm({ facultades: false, aceptacion: null, lock_version: props.solicitud.lock_version });
watch(() => [props.solicitud.id, props.solicitud.lock_version, props.oferta?.id], () => {
    envio.facultades = false;
    envio.aceptacion = null;
});
const assignment = useForm({ lock_version: props.solicitud.lock_version, responsable_id: props.solicitud.responsable_id });
const choices = useOpcionesRemotas(() => [...(props.responsables ?? []), ...(props.solicitud.responsable ? [props.solicitud.responsable] : [])], () => route("solicitudes.responsables.index", props.solicitud.id), () => assignment.responsable_id);
// Required capture only: destino is optional and shown with the conditions when present.
const campos = { producto_version_id: "Producto y versión", monto: "Monto", plazo: "Número de pagos", periodicidad: "Periodicidad", metodo: "Amortización", fecha_estimada: "Fecha estimada" };
const totalCampos = Object.keys(campos).length;
// Mirrors SolicitudService::REQUERIDOS_ENVIO and Laravel's blank(); the server remains authoritative on submit.
const capturado = (valor) => valor !== null && valor !== undefined && String(valor).trim() !== "";
const completos = computed(() => Object.keys(campos).filter((k) => capturado(props.solicitud[k])).length);
const motivoEdicion = computed(() => {
    if (!["en_revision", "aprobada", "formalizada"].includes(props.solicitud.estado)) {
        return "Esta solicitud está cerrada y sus datos solo se pueden consultar.";
    }
    return props.can.review
        ? "Para cambiar el monto, el plazo u otros datos, primero devuelve la solicitud para corrección."
        : "Para cambiar el monto, el plazo u otros datos, pide a una persona con permiso de revisión que devuelva la solicitud para corrección.";
});
const actualizando = ref(false);
const actualizacion = ref("");
function actualizar() {
    if (actualizando.value) return;
    actualizando.value = true;
    actualizacion.value = "";
    router.reload({
        onSuccess: () => { actualizacion.value = "Información actualizada. Se volvieron a comprobar los requisitos."; },
        onError: () => { actualizacion.value = "No se pudo actualizar. Intenta nuevamente."; },
        onFinish: () => { actualizando.value = false; if (!actualizacion.value) actualizacion.value = "La actualización no se completó. Intenta nuevamente."; },
    });
}
const eventos = { participante_alta: "Participante registrado", participante_retiro: "Participante retirado", participante_sustitucion: "Participante sustituido", expediente_vinculado: "Expediente vinculado", creada: "Solicitud creada", borrador_actualizado: "Captura actualizada", enviada: "Enviada a revisión", asignada: "Responsable asignado", devuelta: "Devuelta para corrección", rechazada: "Solicitud rechazada", cancelada: "Solicitud cancelada", dictamen_registrado: "Revisión especializada registrada", aprobada: "Solicitud aprobada", paquete_preparado: "Contrato y tabla de pagos preparados", paquete_reintentado: "Generación del contrato QA reintentada", firma_recibida: "Copia firmada recibida", firma_rechazada: "Copia firmada rechazada", formalizada_qa: "Firma aceptada · formalización QA", desembolso_qa: "Desembolso QA registrado" };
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
            <PageHeader eyebrow="Operación · Originación" :title="`Solicitud ${solicitud.folio ?? `SOL-${solicitud.id}`}`" :description="`${solicitud.cliente?.razon_social || solicitud.persona?.nombre || [solicitud.cliente?.primer_nombre, solicitud.cliente?.apellido_paterno].filter(Boolean).join(' ')} · ${solicitud.sucursal.nombre}`">
                <template #actions><Link :href="route('solicitudes.index')" class="text-primary underline">Volver a solicitudes</Link></template>
                <SolicitudRecorrido v-if="recorrido" :recorrido="recorrido" @enfocar="irA" />
            </PageHeader>
        </template>
        <template #card-content>
            <Message v-if="solicitud.folio_historico" severity="info" :closable="false">Folio asignado posteriormente. Los documentos y evidencias históricos conservan su contenido original.</Message>
            <div class="originacion-content space-y-6 p-4 md:p-6">
                <section v-if="oferta" class="space-y-3 rounded-xl border border-surface-300 p-4">
                    <h2 class="font-semibold">Oferta {{ oferta.folio }} · {{ oferta.cierre || (oferta.reserva ? "Ejercida" : "Sin ejercer") }}</h2>
                    <p>Vencimiento {{ oferta.vence }} · {{ oferta.aprobacion ? "Aprobación hasta " + oferta.aprobacion : oferta.reserva ? "Reserva hasta " + oferta.reserva : "Si se envía hoy, la reserva de " + oferta.dias + " días termina el " + oferta.estimada }}</p>
                    <Message v-if="oferta.aviso" severity="warn">{{ oferta.aviso }}</Message>
                    <details v-if="oferta.cambio">
                        <summary class="cursor-pointer">Nueva disposición · Total anterior {{ money(oferta.cambio.antes) }} · Nuevo total {{ money(oferta.cambio.despues) }}</summary>
                        <table class="w-full text-sm"><thead><tr><th>Fecha anterior</th><th>Nueva fecha</th><th>Pago</th></tr></thead>
                            <tbody><tr v-for="(fila, i) in oferta.cambio.filas" :key="i" class="text-center"><td>{{ fila.antes }}</td><td>{{ fila.fecha }}</td><td>{{ fila.pago == null ? "—" : money(fila.pago) }}</td></tr></tbody>
                        </table>
                    </details>
                    <Link v-if="oferta.propuesta" class="text-primary underline" :href="route('propuestas.show', oferta.propuesta)">Ver condiciones, PDF y renovaciones</Link>
                    <form v-if="can.update && solicitudEditable(solicitud.estado)" class="flex flex-wrap items-end gap-3" @submit.prevent="cambiosOferta.put(route('solicitudes.update', solicitud.id), { preserveState: false })">
                        <label>Disposición <input v-model="cambiosOferta.fecha_estimada" required type="date" /></label>
                        <label>Destino <InputText v-model="cambiosOferta.destino" /></label>
                        <Button type="submit" label="Guardar cambios" />
                        <Message v-for="(e,k) in cambiosOferta.errors" :key="k" severity="error">{{ e }}</Message>
                    </form>
                </section>
                <section v-if="respaldosSolicitados?.length && preparacion" class="k-surface space-y-2 p-4">
                    <h2 class="font-semibold">Respaldos solicitados para reenviar</h2>
                    <p v-for="rol in respaldosSolicitados" :key="rol">{{ respaldos[rol] }} · {{ participantes?.some(p => p.rol === rol) ? "Registrado, se comprobará su vigencia al enviar" : "Pendiente de agregar" }}</p>
                </section>
                <section v-if="pendientesExpediente?.some(r=>r.estado!=='Vigente' && (r.obligatorio || r.documento))" class="k-surface p-4 space-y-2">
                    <h3 class="font-semibold">Actualización del expediente</h3>
                    <p v-for="r in pendientesExpediente.filter(r=>r.estado!=='Vigente' && (r.obligatorio || r.estado!=='Faltante'))" :key="r.tipo+r.nombre">
                        {{r.nombre}} · {{r.estado}} · {{({1:"Desde envío",2:"Desde aprobación",3:"Antes de desembolsar"})[r.desde] ?? "Aviso"}}
                        <a class="underline" :href="route('clientes.expediente.show',{cliente:solicitud.cliente_id,solicitud:solicitud.id,pestana:r.tipo==='perfil'?'perfil':'documentos',pendiente:r.tipo})">Abrir pendiente</a>
                    </p>
                </section>
                <Participantes v-if="historial" :key="[solicitud.id, solicitud.lock_version, can.update, !!preparacion].join('-')" :solicitud="solicitud" :editable="!!(preparacion && can.update && solicitud.cliente_id)" :lista="participantes" :historial="historial" />
                <section class="rounded border border-surface-200 p-4 dark:border-surface-700">
                    <h2 ref="estadoSolicitud" tabindex="-1" class="text-lg font-semibold">{{ solicitudEstados[solicitud.estado]?.label }}</h2>
                    <p>Responsable: {{ solicitud.responsable.name }}</p>
                    <p class="mt-3">Captura: {{ completos }}/{{ totalCampos }} datos obligatorios.</p>
                    <ul class="mt-3 grid gap-2 md:grid-cols-2"><li v-for="(label, field) in campos" :key="field" class="flex items-center gap-2"><i :class="capturado(solicitud[field]) ? 'pi pi-check-circle text-green-600' : 'pi pi-clock text-amber-600'" aria-hidden="true" /><span><span class="sr-only">{{ capturado(solicitud[field]) ? 'Completo:' : 'Pendiente:' }}</span> {{ label }}</span></li></ul>
                </section>
                <div class="flex flex-wrap gap-4">
                    <Link v-if="can.paquete" :href="route('solicitudes.paquete.show', solicitud.id)" class="text-primary underline"><i class="pi pi-file-pdf mr-2" aria-hidden="true" />Contrato y tabla de pagos</Link>
                    <div v-if="preparacion" class="space-y-2">
                        <Message v-for="texto in preparacion.faltantes" :key="texto" severity="warn">{{ texto }}</Message>
                        <Message v-for="texto in preparacion.avisos" :key="texto" severity="info">{{ texto }}</Message>
                        <Link v-if="completar" :href="route('clientes.create', { solicitud: solicitud.id })" class="text-primary underline">Completar expediente</Link>
                        <Button v-if="vinculable" v-empresa-operacion="'capturar'" label="Vincular expediente" :loading="vinculo.processing" @click="vincular" />
                        <Message v-for="error in vinculo.errors" :key="error" severity="error">{{ error }}</Message>
                    </div>
                    <Link v-if="solicitud.cliente_id" :href="route('clientes.expediente.show', solicitud.cliente_id)" class="text-primary underline">Expediente y documentos del cliente</Link>
                    <Link v-if="can.sic && solicitud.cliente_id" :href="route('clientes.historial-crediticio.show', { cliente: solicitud.cliente_id, solicitud: solicitud.id })" class="text-primary underline">Historial SIC</Link>
                    <Link v-if="can.politica && solicitud.producto_version_id" :href="route('originacion-politicas.show', solicitud.producto_version_id)" class="text-primary underline">Configurar política de originación</Link>
                    <Link v-if="!oferta && can.update && solicitudEditable(solicitud.estado)" :href="route('solicitudes.edit', solicitud.id)" class="text-primary underline">{{ solicitud.estado === 'devuelta' ? 'Corregir solicitud' : 'Editar solicitud' }}</Link>
                    <span v-else-if="can.update && !solicitudEditable(solicitud.estado)" v-tooltip.top="motivoEdicion" class="inline-flex" tabindex="0" aria-describedby="sol-edicion-motivo"><Button label="Editar solicitud" icon="pi pi-pencil" outlined disabled class="pointer-events-none" /></span>
                </div>
                <p v-if="can.update && !solicitudEditable(solicitud.estado)" id="sol-edicion-motivo" class="flex items-start gap-2 text-sm text-surface-600 dark:text-surface-300"><i class="pi pi-info-circle mt-0.5" aria-hidden="true" />{{ motivoEdicion }}</p>
                <section>
                    <h2 class="text-lg font-semibold">Datos de la solicitud</h2>
                    <p>Producto: {{ solicitud.producto_version?.producto?.nombre ?? "Pendiente" }} · Monto: {{ solicitud.monto == null ? "Pendiente" : money(solicitud.monto) }} MXN</p>
                    <p>{{ solicitud.plazo ?? "—" }} pagos · {{ solicitud.periodicidad ?? "Periodicidad pendiente" }} · Fecha estimada: {{ solicitud.fecha_estimada ?? "Pendiente" }}</p>
                    <p v-if="solicitud.destino" class="whitespace-pre-wrap">Destino: {{ solicitud.destino }}</p>
                </section>
                <section v-if="can.update && solicitudEditable(solicitud.estado)">
                    <Message v-for="(error, key) in envio.errors" :key="key" severity="error" :closable="false">{{ error }}</Message>
                    <Message v-if="originacion?.estado === 'pendiente' && originacion.version_retirada" severity="warn" :closable="false" class="mb-3">La versión del producto está retirada y no admite una política nueva. Corrige la solicitud para elegir una versión vigente antes de enviarla.</Message>
                    <Message v-else-if="originacion?.estado === 'pendiente'" severity="warn" :closable="false" class="mb-3">Este producto aún no tiene política de originación. Puedes enviar, pero después de configurarla habrá que devolver y reenviar la solicitud para incorporar la política a una nueva revisión antes de aprobar.</Message>
                    <div v-if="empresaSolicitante" class="mb-3 space-y-2">
                        <p>En Participantes, elige a quienes representan a la empresa. Si seleccionas a varias personas, todas deberán firmar.</p>
                        <label class="flex gap-2"><input v-model="envio.facultades" type="checkbox" /> Revisé el acta o poder de cada representante seleccionado y confirmo sus facultades para esta operación.</label>
                    </div>
                    <label v-if="oferta && !oferta.reserva" class="mb-3 block"><input v-model="envio.aceptacion" type="checkbox" :true-value="oferta.id" :false-value="null" /> Confirmo la aceptación de la oferta {{ oferta.folio }} por la persona destinataria.</label>
                    <Button ref="envioBoton" v-empresa-operacion="'originar'" :disabled="Boolean(preparacion?.faltantes?.length)" label="Enviar a revisión" :loading="envio.processing" @click="enviar" />
                    <p class="mt-2 text-sm">Al enviar, los datos quedan guardados para revisión. Para cambiarlos después, devuelve la solicitud para corrección.</p>
                </section>
                <form v-if="can.assign && !['rechazada', 'cancelada'].includes(solicitud.estado)" class="flex flex-wrap items-end gap-3 rounded-2xl border border-surface-200 p-4 dark:border-surface-700" @submit.prevent="asignar">
                    <div class="flex min-w-0 flex-1 flex-col gap-1 sm:max-w-80"><label for="sol-responsable">Responsable</label><Select input-id="sol-responsable" aria-label="Responsable" v-model="assignment.responsable_id" :options="choices.options.value" @filter="choices.search" :loading="choices.loading.value" option-label="name" option-value="id" filter filter-placeholder="Buscar por nombre" empty-filter-message="No hay responsables con ese nombre." fluid /><small>Usuarios activos autorizados de esta sucursal.</small><small v-if="choices.error.value" class="text-red-500">{{ choices.error.value }}</small></div>
                    <Button type="submit" label="Asignar responsable" :loading="assignment.processing" class="w-full sm:w-auto" />
                    <Message v-for="(error, key) in assignment.errors" :key="key" severity="error" :closable="false">{{ error }}</Message>
                </form>
                <div class="originacion-dictamenes grid items-start gap-4 xl:grid-cols-2">
                    <SolicitudDictamenPanel v-if="dictamenes.evaluacion !== null" ref="evaluacionPanel" :revision-id="revision?.id" :reporte-sic-id="reporteSicId" :empresa="!!revision?.snapshot?.representacion" tipo="evaluacion" :solicitud="solicitud" :registros="dictamenes.evaluacion" :puede-registrar="can.evaluate" :instrucciones="aprobacion?.politica?.condiciones?.criterio_capacidad ?? ''" />
                    <SolicitudDictamenPanel v-if="dictamenes.pld !== null" ref="pldPanel" :revision-id="revision?.id" tipo="pld" :solicitud="solicitud" :registros="dictamenes.pld" :puede-registrar="can.compliance" />
                </div>
                <Message v-if="avisoFiscal" severity="warn" :closable="false">{{ avisoFiscal }}</Message>
                <SolicitudAprobacion ref="checklist" :solicitud="solicitud" :estado="aprobacion" :puede-aprobar="can.approve" />
                <SolicitudResolucionForm :key="solicitud.id" ref="resolucionForm" :solicitud="solicitud" :can="can" :responsables="responsables" />
                <section v-if="resoluciones.length">
                    <h2 ref="resolucionesTitulo" tabindex="-1" class="text-lg font-semibold">Decisiones recientes</h2>
                    <p class="text-sm">Puedes consultar las decisiones anteriores aunque la solicitud haya cambiado.</p>
                    <article v-for="item in resoluciones" :key="item.id" class="mt-3 border-l-2 pl-3">
                        <p>{{ { devolver: 'Devolución', rechazar: 'Rechazo', cancelar: 'Cancelación', aprobar: 'Aprobación' }[item.accion] }} · {{ item.actor.name }} · {{ new Date(item.created_at).toLocaleString('es-MX') }}</p>
                        <p v-if="item.vigente_hasta">Aprobación válida hasta {{ item.vigente_hasta }}, inclusive. Si se devuelve la solicitud o cambia el expediente, debe revisarse de nuevo.</p>
                        <p class="whitespace-pre-wrap">{{ item.motivo }}</p>
                    <p v-if="item.evidencia?.respaldos?.length">Se pidió para reenviar · {{ item.evidencia.respaldos.map(rol => respaldos[rol]).join(", ") }}</p>
                    </article>
                </section>
                <section v-if="revision">
                    <h2 ref="revisionTitulo" tabindex="-1" class="text-lg font-semibold">Datos enviados en la revisión {{ revision.numero }}</h2>
                    <p>Tabla estimada de pagos al enviar esta revisión, sin IVA.</p>
                    <div v-if="revision.snapshot.financiera" class="my-4 space-y-2">
                        <h3 class="font-semibold">Condiciones del producto y de la operación</h3>
                        <p v-for="(tasa, clave) in revision.snapshot.financiera.comparacion.tasas" :key="clave">
                            {{ clave === "tasa_ordinaria_anual" ? "Tasa ordinaria" : "Tasa moratoria" }} anual · Producto {{ tasa.base }}% · Operación {{ tasa.efectiva }}%
                        </p>
                        <p v-for="cargo in revision.snapshot.financiera.comparacion.comisiones" :key="cargo.id">
                            {{ cargo.concepto }} · Producto {{ cargo.base }} · Operación {{ cargo.efectiva }}
                            {{ cargo.tipo_importe === "porcentaje" ? "%" : "MXN" }} ·
                            {{ cargo.contingente ? "Solo al ocurrir el evento" : cargo.aplicada ? "Incluida" : "No seleccionada" }}
                        </p>
                    </div>
                    <DataTable :value="revision.snapshot.simulacion_informativa.tabla" scrollable paginator :rows="10">
                        <Column field="numero" header="Pago" /><Column field="fecha" header="Fecha" /><Column field="capital" header="Capital" /><Column field="interes" header="Interés" /><Column field="comisiones" header="Comisiones" /><Column field="pago_total" header="Total proyectado" />
                    </DataTable>
                </section>
                <section>
                    <h2 class="text-lg font-semibold">Actividad reciente</h2>
                    <p class="text-sm">Últimas 30 acciones, de la más reciente a la más antigua.</p>
                    <ol class="mt-3 space-y-2"><li v-for="evento in solicitud.eventos" :key="evento.id">{{ eventos[evento.tipo] ?? evento.tipo }} · {{ evento.actor.name }} · {{ new Date(evento.created_at).toLocaleString("es-MX") }}</li></ol>
                </section>
                <div class="space-y-2"><Button outlined icon="pi pi-refresh" label="Actualizar información" :loading="actualizando" :disabled="actualizando" @click="actualizar" /><p class="text-sm text-surface-500">Vuelve a comprobar los requisitos. No cambia los datos guardados ni los resultados de evaluación.</p><p role="status" aria-live="polite">{{ actualizacion }}</p></div>
            </div>
        </template>
    </AppLayout>
</template>
