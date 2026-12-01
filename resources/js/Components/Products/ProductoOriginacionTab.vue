<script setup>
import { Link } from "@inertiajs/vue3";
import { computed } from "vue";
import { formatMoneyWithCents as money } from "@/Pages/ProductosCrediticios/productValidation";
// Read-only summary inside the product version editor; the policy itself is versioned on its own page.
// consulta: the product editor is read-only, so the link only opens the policy in consultation mode.
const props = defineProps({ version: { type: Object, default: null }, consulta: Boolean });
const info = computed(() => props.version?.originacion ?? null);
const enlace = computed(() => info.value?.accion && (props.consulta ? { ...info.value.accion, parametros: { ...info.value.accion.parametros, modo: "consulta" }, etiqueta: "Consultar política" } : info.value.accion));
const pendiente = computed(() => info.value?.estado === "pendiente" || (info.value && !info.value.estado && !info.value.existe));
const condiciones = computed(() => info.value?.condiciones_resumen ?? null);
const modalidades = { individual: "La misma persona puede capturar y aprobar", dual: "Aprueba otra persona" };
const consultas = { requerido: "Se requiere una consulta de crédito", manual_permitido: "Se permite revisar sin consulta de crédito" };
const documentos = { ine: "Identificación", comprobante_domicilio: "Comprobante de domicilio", comprobante_ingresos: "Comprobante de ingresos", constancia_fiscal: "Constancia fiscal", adicional: "Documento adicional" };
</script>
<template>
    <div class="pt-3">
        <section class="overflow-hidden rounded-2xl border border-surface-200 bg-surface-0 dark:border-surface-700 dark:bg-surface-900" aria-label="Reglas de aprobación">
            <div class="flex flex-wrap items-start gap-4 bg-primary-50/60 p-5 dark:bg-primary-950/30">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-100 text-primary-700 dark:bg-primary-900 dark:text-primary-200"><i class="pi pi-sliders-h text-xl" aria-hidden="true" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-3"><h3 class="m-0 text-lg font-semibold">Reglas para aprobar solicitudes</h3><Tag v-if="info" :severity="info.version_retirada ? 'secondary' : pendiente ? 'warn' : 'success'" :value="info.version_retirada ? 'Versión retirada' : pendiente ? 'Falta configurar' : 'Configuradas'" /></div>
                    <p class="mb-0 mt-2 text-sm text-surface-600 dark:text-surface-300">Define quién puede aprobar, hasta qué monto y qué documentos se necesitan.</p>
                </div>
            </div>
            <div class="space-y-4 p-5">
                <p v-if="!version" class="text-sm">Guarda el borrador del producto para configurar estas reglas.</p>
                <template v-else-if="info">
                    <p v-if="info.version_retirada" class="text-sm">Puedes consultar las reglas y su historial. Esta versión ya no admite cambios ni nuevas solicitudes.</p>
                    <template v-else-if="pendiente">
                        <p class="text-sm">Aún falta configurar estas reglas. Puedes capturar solicitudes, pero no aprobarlas.</p>
                        <p class="text-sm text-surface-600 dark:text-surface-300">Si ya enviaste una solicitud, tendrás que devolverla y reenviarla después de configurar las reglas.</p>
                        <p v-if="info.herencia_disponible" class="text-sm">Puedes partir de las reglas de la versión anterior y ajustarlas antes de confirmar.</p>
                    </template>
                    <template v-else-if="condiciones">
                        <dl class="m-0 grid gap-3 sm:grid-cols-2">
                            <div v-if="condiciones.modalidad" class="rounded-xl bg-surface-50 p-4 dark:bg-surface-800"><dt class="text-sm text-surface-600 dark:text-surface-300">Quién aprueba</dt><dd class="m-0 mt-1 font-medium">{{ modalidades[condiciones.modalidad] ?? 'Consulta la configuración' }}</dd></div>
                            <div v-if="condiciones.monto_maximo != null" class="rounded-xl bg-surface-50 p-4 dark:bg-surface-800"><dt class="text-sm text-surface-600 dark:text-surface-300">Monto máximo de aprobación</dt><dd class="m-0 mt-1 font-medium">{{ money(condiciones.monto_maximo) }} MXN</dd></div>
                            <div v-if="condiciones.sic" class="rounded-xl bg-surface-50 p-4 dark:bg-surface-800"><dt class="text-sm text-surface-600 dark:text-surface-300">Consulta de crédito</dt><dd class="m-0 mt-1 font-medium">{{ consultas[condiciones.sic] ?? 'Consulta la configuración' }}</dd></div>
                            <div v-if="condiciones.vigencia_dias != null" class="rounded-xl bg-surface-50 p-4 dark:bg-surface-800"><dt class="text-sm text-surface-600 dark:text-surface-300">Vigencia de la aprobación</dt><dd class="m-0 mt-1 font-medium">{{ condiciones.vigencia_dias }} {{ Number(condiciones.vigencia_dias) === 1 ? 'día' : 'días' }}. El día de aprobación cuenta como el primero.</dd></div>
                        </dl>
                        <div v-if="condiciones.documentos"><p class="mb-2 text-sm font-medium">Documentos necesarios</p><div v-if="condiciones.documentos.length" class="flex flex-wrap gap-2"><Tag v-for="tipo in condiciones.documentos" :key="tipo" severity="secondary" :value="documentos[tipo] ?? tipo.replaceAll('_', ' ')" /></div><p v-else class="text-sm text-surface-600 dark:text-surface-300">Estas reglas no exigen documentos.</p></div>
                    </template>
                    <p v-else class="text-sm">Las reglas están configuradas. Ábrelas para revisar sus detalles.</p>
                    <Link v-if="enlace" :href="route(enlace.ruta, enlace.parametros)" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-primary-200 px-4 py-2 font-semibold text-primary hover:bg-primary-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 dark:border-primary-800 dark:hover:bg-primary-950"><i class="pi pi-arrow-right" aria-hidden="true" />{{ enlace.etiqueta }}</Link>
                    <p v-else class="text-sm">Solicita acceso al administrador para consultar estas reglas.</p>
                </template>
                <p v-else class="text-sm">No se pudo cargar la configuración. Vuelve a abrir el producto.</p>
            </div>
        </section>
    </div>
</template>
