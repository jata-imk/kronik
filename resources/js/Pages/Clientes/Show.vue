<script setup>
import {
    DEFAULT_CHANNELS,
    DEFAULT_PURPOSES,
} from "@/Components/Communications/communicationCatalogDefaults";
import PageHeader from "@/Components/PageHeader.vue";
import { Link, usePage } from "@inertiajs/vue3";
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { computed } from "vue";
import FormCliente from "./Partials/FormCliente.vue";

const page = usePage();
const canPermission = (permission) =>
    page.props.auth?.is_super_admin ||
    page.props.auth?.permissions?.[permission.replaceAll(" ", "-")] === true;
const puedeVerCotizaciones = computed(
    () => canPermission("read cotizaciones") || canPermission("create cotizaciones"),
);
const puedeCrearCotizacion = computed(() => canPermission("create cotizaciones"));
const defaultChannelLabels = Object.fromEntries(
    DEFAULT_CHANNELS.map((item) => [item.value, item.label]),
);
const defaultPurposeLabels = Object.fromEntries(
    DEFAULT_PURPOSES.map((item) => [item.value, item.label]),
);
const consentChannelLabel = (channel) =>
    page.props.communicationCatalog?.channels?.[channel] ??
    defaultChannelLabels[channel] ??
    channel;
const consentPurposeLabel = (purpose) =>
    page.props.communicationCatalog?.purposes?.[purpose] ??
    defaultPurposeLabels[purpose] ??
    purpose;
const nombreCompleto = computed(() =>
    page.props.cliente.datos_fiscales?.tipo_persona === "moral" ? (page.props.cliente.datos_fiscales.razon_social || "Razón social pendiente") :
    [
        page.props.cliente.primer_nombre,
        page.props.cliente.segundo_nombre,
        page.props.cliente.apellido_paterno,
        page.props.cliente.apellido_materno,
    ]
        .filter(Boolean)
        .join(" "),
);
</script>

<template>
    <AppLayout title="Informacion del cliente">
        <template #card-header>
            <PageHeader eyebrow="Operación · Clientes" :title="nombreCompleto" description="Información y documentos del cliente.">
                <template #actions>
                    <div v-if="puedeVerCotizaciones || puedeCrearCotizacion" class="flex flex-wrap gap-2">
                        <Link v-if="puedeVerCotizaciones" :href="route('cotizaciones.index', { cliente_id: page.props.cliente.id })">
                            <Button label="Cotizaciones" icon="pi pi-file-pdf" severity="secondary" />
                        </Link>
                        <Link v-if="puedeCrearCotizacion" :href="route('cotizaciones.create', { cliente_id: page.props.cliente.id })">
                            <Button label="Nueva cotización" icon="pi pi-calculator" />
                        </Link>
                    </div>
                </template>
            </PageHeader>
        </template>
        <template #card-content>
            <FormCliente />
            <section v-if="page.props.communicationConsents !== null" class="mt-6 rounded-lg border border-surface-200 p-4 dark:border-surface-700" aria-labelledby="comunicaciones-cliente">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="comunicaciones-cliente" class="text-lg font-semibold">Comunicaciones</h2>
                        <p class="text-sm text-surface-500">Autorizaciones registradas para este cliente y el equipo activo. Los datos de contacto se muestran arriba; su presencia no acredita consentimiento ni verificación.</p>
                    </div>
                    <Link v-if="page.props.canManageCommunications" :href="route('comunicaciones.index', { tab: 'consents', cliente_id: page.props.cliente.id })" class="rounded bg-primary-600 px-3 py-2 text-sm text-white">Gestionar consentimientos</Link>
                </div>
                <ul v-if="page.props.communicationConsents.length" class="mt-3 divide-y divide-surface-200 dark:divide-surface-700">
                    <li v-for="consent in page.props.communicationConsents" :key="consent.id" class="flex flex-wrap justify-between gap-2 py-2 text-sm">
                        <span>{{ consentChannelLabel(consent.channel) }} · {{ consentPurposeLabel(consent.purpose) }}</span>
                        <span>{{ { revoked: 'Revocado', current: 'Vigente', contact_changed: 'Contacto cambiado; requiere nueva autorización' }[consent.effective_status] }} · {{ new Date(consent.granted_at).toLocaleDateString('es-MX') }}</span>
                    </li>
                </ul>
                <p v-else class="mt-3 text-sm">No hay consentimientos registrados para este equipo.</p>
            </section>
        </template>
    </AppLayout>
</template>
