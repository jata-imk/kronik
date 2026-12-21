<script setup>
import { Link } from "@inertiajs/vue3";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import PageHeader from "@/Components/PageHeader.vue";
import SolicitudRecorrido from "@/Components/Solicitudes/SolicitudRecorrido.vue";
import { computed, ref } from "vue";
import { formatMoneyWithCents as money } from "@/Pages/ProductosCrediticios/productValidation";
const props = defineProps({ solicitud: Object, preparacion: Object, puedeRegistrar: Boolean, recorrido: { type: Object, default: null } });
const drawer = ref(false);
const pendientes = computed(() => props.preparacion.requisitos.filter(r => !r.cumplido));
const resumen = computed(() => props.preparacion.resumen);
const form = useForm({ fecha_desembolso: resumen.value?.fecha ?? "", importe: resumen.value?.importe ?? "", referencia: "", confirmacion_qa: false, confirmacion_historica: false, idempotency_key: crypto.randomUUID(), lock_version: props.solicitud.lock_version });
const fieldKeys = new Set(["fecha_desembolso", "referencia", "confirmacion_qa", "confirmacion_historica"]);
const erroresGenerales = computed(() => Object.entries(form.errors ?? {}).filter(([key]) => !fieldKeys.has(key)));
function registrar() {
    if (!props.puedeRegistrar || !props.preparacion.permitido) return;
    let bloqueado = false;
    form.clearErrors?.("referencia", "confirmacion_qa", "confirmacion_historica");
    if (!String(form.referencia ?? "").trim()) {
        form.setError?.("referencia", "El campo referencia única de transferencia es obligatorio.");
        bloqueado = true;
    }
    if (!form.confirmacion_qa) {
        form.setError?.("confirmacion_qa", "Confirma que registras una transferencia sintética de QA, sin mover dinero real.");
        bloqueado = true;
    }
    if (resumen.value?.historica && !form.confirmacion_historica) {
        form.setError?.("confirmacion_historica", "Confirma el registro de una operación histórica sintética ya ocurrida; no se ejecutará una transferencia nueva.");
        bloqueado = true;
    }
    if (bloqueado) return;
    form.post(route("solicitudes.desembolso.store", props.solicitud.id), { preserveScroll: true });
}
</script>

<template>
    <AppLayout title="Registrar desembolso QA">
        <template #card-header><PageHeader eyebrow="Operación · Cartera" title="Registrar desembolso" :description="`${solicitud.cliente.razon_social || [solicitud.cliente.primer_nombre, solicitud.cliente.apellido_paterno].filter(Boolean).join(' ')} · ${solicitud.sucursal.nombre}`"><SolicitudRecorrido v-if="recorrido" :recorrido="recorrido" /></PageHeader></template>
        <template #card-content>
            <div class="space-y-6 p-4 md:p-6">
                <nav class="flex flex-wrap gap-4 text-sm" aria-label="Contexto del desembolso">
                    <Link :href="route('solicitudes.show', solicitud.id)" class="text-primary hover:underline"><i class="pi pi-arrow-left mr-2" />Solicitud {{ solicitud.folio ?? `SOL-${solicitud.id}` }}</Link>
                    <Link :href="route('solicitudes.paquete.show', solicitud.id)" class="text-primary hover:underline"><i class="pi pi-file-pdf mr-2" />Contrato y tabla de pagos</Link>
                </nav>
                <section v-if="resumen" class="k-feature p-6" aria-label="Importes firmados">
                    <Tag value="Transferencia manual · solo QA" severity="warn" />
                    <div class="mt-5 grid gap-4 sm:grid-cols-3">
                        <div><p class="text-white/80">Efectivo a entregar</p><p class="mt-2 text-3xl font-bold">{{ money(resumen.importe) }}</p><p class="mt-2 text-sm text-white/80">Importe exacto de la transferencia</p></div>
                        <div class="rounded-xl bg-white/10 p-4"><p>Capital financiado inicial</p><p class="mt-2 text-xl font-semibold">{{ money(resumen.capital) }}</p><p class="mt-2 text-sm">Incluye cargos financiados: {{ money(resumen.financiado) }}</p></div>
                        <div class="rounded-xl bg-white/10 p-4"><p>Fecha firmada</p><p class="mt-2 text-xl font-semibold">{{ resumen.fecha }}</p><p class="mt-2 text-sm">Fecha efectiva conservada; debe ser pasada o actual en la zona de la institución.</p></div>
                    </div>
                </section>
                <Message v-if="resumen?.historica" severity="warn" :closable="false">Registrarás una operación histórica sintética. Después incorpora los pagos desde el más antiguo y completa la captura. Los saldos serán provisionales mientras falten movimientos.</Message>
                <Message severity="warn" :closable="false">Esta pantalla solo registra una transferencia sintética para QA. No envía dinero al banco. No utilices comprobantes ni cuentas reales.</Message>
                <div class="grid min-w-0 grid-cols-1 gap-5 lg:grid-cols-3">
                    <section class="min-w-0 space-y-4 rounded-2xl border border-surface-200 p-5 dark:border-surface-700 lg:col-span-2">
                        <h2 class="text-lg font-semibold"><i class="pi pi-shield mr-2 text-primary" />Antes de registrar</h2>
                        <ul v-if="pendientes.length" class="space-y-3"><li v-for="item in pendientes" :key="item.clave" class="k-break rounded-xl bg-amber-50 p-3 text-amber-900 dark:bg-amber-950 dark:text-amber-100"><i class="pi pi-exclamation-circle mr-2" />{{ item.mensaje }}</li></ul>
                        <Message v-else severity="success" :closable="false">Formalización y evidencia vigentes. Se volverán a comprobar al confirmar.</Message>
                        <Button v-if="puedeRegistrar" label="Revisar y registrar desembolso QA" icon="pi pi-send" :disabled="!preparacion.permitido" @click="drawer = true" />
                        <p v-else class="text-sm text-surface-500">Solicita el permiso de desembolso al administrador y selecciona la sucursal responsable.</p>
                    </section>
                    <aside class="min-w-0 space-y-3 rounded-2xl border border-surface-200 bg-surface-50 p-5 dark:border-surface-700 dark:bg-surface-900">
                        <h2 class="font-semibold"><i class="pi pi-info-circle mr-2 text-primary" />Cómo se compone</h2>
                        <template v-if="resumen"><p>Monto solicitado: {{ money(resumen.monto) }}</p><p>Retenciones: {{ money(resumen.retenido) }}</p><p>Cargos iniciales separados: {{ money(resumen.separado) }}</p></template>
                        <p class="text-sm text-surface-500">Los importes incluyen los impuestos proyectados según su modalidad. Los cargos separados no se descuentan de la transferencia ni se marcan pagados aquí.</p>
                        <p class="text-sm text-surface-500">Al confirmar se crea un solo crédito, su calendario versión 1 y el movimiento de capital inicial. No podrás cancelar la solicitud ni editar el registro. Revisa antes de confirmar.</p>
                    </aside>
                </div>
                <Drawer v-model:visible="drawer" header="Confirmar desembolso QA" position="right" class="!w-full md:!w-[36rem]">
                    <form class="space-y-5" novalidate @submit.prevent="registrar">
                        <Message severity="info" :closable="false">Comprueba que los datos coinciden con la transferencia sintética. Si fecha o importe cambiaron, no registres: renueva las condiciones y la firma.</Message>
                        <div><label for="desembolso-importe" class="mb-2 block font-semibold">Importe transferido (MXN)</label><InputText id="desembolso-importe" :modelValue="money(form.importe)" readonly aria-readonly="true" class="w-full" /><p class="mt-2 text-sm text-surface-500">Congelado por el contrato; no se recaptura ni modifica.</p></div>
                        <div>
                            <label for="desembolso-fecha" class="mb-2 block font-semibold">Fecha del desembolso</label>
                            <InputText id="desembolso-fecha" :modelValue="form.fecha_desembolso" readonly aria-readonly="true" :invalid="!!form.errors.fecha_desembolso" :aria-invalid="form.errors.fecha_desembolso ? 'true' : undefined" :aria-describedby="form.errors.fecha_desembolso ? 'desembolso-fecha-ayuda desembolso-fecha-error' : 'desembolso-fecha-ayuda'" class="w-full" />
                            <p id="desembolso-fecha-ayuda" class="mt-2 text-sm text-surface-500">Fecha efectiva de la tabla firmada; no se edita aquí. El momento real de registro y auditoría se conserva por separado.</p>
                            <Message v-if="form.errors.fecha_desembolso" id="desembolso-fecha-error" severity="error" size="small" :closable="false" class="mt-2">{{ form.errors.fecha_desembolso }}</Message>
                        </div>
                        <div>
                            <label for="desembolso-referencia" class="mb-2 block font-semibold">Referencia única de transferencia *</label>
                            <InputText id="desembolso-referencia" v-model="form.referencia" required minlength="5" maxlength="120" :invalid="!!form.errors.referencia" :aria-invalid="form.errors.referencia ? 'true' : undefined" :aria-describedby="form.errors.referencia ? 'desembolso-referencia-ayuda desembolso-referencia-error' : 'desembolso-referencia-ayuda'" class="w-full" @update:model-value="form.clearErrors?.('referencia')" />
                            <p id="desembolso-referencia-ayuda" class="mt-2 text-sm text-surface-500">Identificador completo del comprobante sintético (por ejemplo QA-TRANSFERENCIA-001). No lo reutilices en otro crédito ni captures datos bancarios personales.</p>
                            <Message v-if="form.errors.referencia" id="desembolso-referencia-error" severity="error" size="small" :closable="false" class="mt-2">{{ form.errors.referencia }}</Message>
                        </div>
                        <div>
                            <label for="desembolso-confirmacion-qa" class="flex items-start gap-3"><Checkbox input-id="desembolso-confirmacion-qa" v-model="form.confirmacion_qa" :invalid="!!form.errors.confirmacion_qa" :pt="{ input: { 'aria-describedby': form.errors.confirmacion_qa ? 'desembolso-confirmacion-qa-error' : undefined } }" binary @update:model-value="form.clearErrors?.('confirmacion_qa')" /><span>Verifiqué fecha, cliente e importe. Confirmo el registro exclusivamente QA, sin dinero real.</span></label>
                            <Message v-if="form.errors.confirmacion_qa" id="desembolso-confirmacion-qa-error" severity="error" size="small" :closable="false" class="mt-2">{{ form.errors.confirmacion_qa }}</Message>
                        </div>
                        <div v-if="resumen?.historica">
                            <label for="desembolso-historico" class="flex items-start gap-3"><Checkbox v-model="form.confirmacion_historica" input-id="desembolso-historico" :invalid="!!form.errors.confirmacion_historica" :pt="{ input: { 'aria-describedby': form.errors.confirmacion_historica ? 'desembolso-historico-error' : undefined } }" binary @update:model-value="form.clearErrors?.('confirmacion_historica')" /><span>Confirmo que registro una operación histórica sintética ya ocurrida; no solicito una transferencia nueva.</span></label>
                            <Message v-if="form.errors.confirmacion_historica" id="desembolso-historico-error" severity="error" size="small" :closable="false" class="mt-2">{{ form.errors.confirmacion_historica }}</Message>
                        </div>
                        <Message v-for="[key, error] in erroresGenerales" :key="key" severity="error" :closable="false">{{ error }}</Message>
                        <Button type="submit" v-empresa-operacion="'desembolsar'" label="Confirmar registro QA" icon="pi pi-check" :loading="form.processing" :disabled="!preparacion.permitido" class="w-full" />
                    </form>
                </Drawer>
            </div>
        </template>
    </AppLayout>
</template>
