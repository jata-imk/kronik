<script setup>
import AppLayout from "@sakai-vue/layout/AppLayout.vue";
import { router } from "@inertiajs/vue3";
import TabList from "primevue/tablist";
import { computed, nextTick, ref, watch } from "vue";

const CommunicationsTabList = {
    extends: TabList,
    mounted() {
        document.fonts?.ready?.then(() => {
            if (this.$refs.inkbar) this.updateInkBar();
        });
    },
    methods: {
        updateInkBar() {
            // PrimeVue schedules this after mount, even if Inertia already replaced the page.
            if (!this.$refs.inkbar) return;
            TabList.methods.updateInkBar.call(this);
            const content = this.$refs.content;
            const activeTab = content?.querySelector(
                '[data-pc-name="tab"][data-p-active="true"]',
            );
            if (!content || !activeTab) return;
            const contentRect = content.getBoundingClientRect();
            const tabRect = activeTab.getBoundingClientRect();
            if (
                contentRect.width > 0 &&
                (tabRect.left < contentRect.left ||
                    tabRect.right > contentRect.right)
            ) {
                const target =
                    content.scrollLeft +
                    (tabRect.left - contentRect.left) -
                    (contentRect.width - tabRect.width) / 2;
                const previousBehavior = content.style.scrollBehavior;
                content.style.scrollBehavior = "auto";
                content.scrollLeft = Math.max(0, target);
                content.style.scrollBehavior = previousBehavior;
                this.updateButtonState?.();
            }
        },
    },
};

const props = defineProps({
    active: { type: String, required: true },
    canReadCommunications: Boolean,
    canReadTemplates: Boolean,
});
const selection = ref(props.active);
watch(
    () => props.active,
    (value) => {
        selection.value = value;
    },
);
const sections = computed(() =>
    [
        { id: "channels", label: "Canales" },
        { id: "templates", label: "Plantillas" },
        { id: "rules", label: "Reglas" },
        { id: "consents", label: "Consentimientos" },
        { id: "history", label: "Historial" },
        { id: "tests", label: "Pruebas" },
    ].filter((item) =>
        item.id === "templates"
            ? props.canReadTemplates
            : props.canReadCommunications,
    ),
);
const operationalFilters = [
    "channel", "event_type", "status", "cliente_id", "credito_id", "from", "to", "page",
];

async function navigate(value) {
    // PrimeVue changes its internal selection before emitting update:value.
    // Restore it until the guarded Inertia visit actually changes the page.
    selection.value = value;
    await nextTick();
    selection.value = props.active;
    if (value === props.active) return;
    const url =
        value === "templates"
            ? route("notificaciones.index")
            : route("comunicaciones.index", { tab: value });
    const query =
        props.active === "templates" || value === "templates"
            ? {}
            : Object.fromEntries(
                  [...new URLSearchParams(window.location.search)].filter(
                      ([key, value]) => operationalFilters.includes(key) && value !== "",
                  ),
              );
    router.get(url, query, { preserveScroll: false, preserveState: false });
}
</script>

<template>
    <AppLayout title="Comunicaciones">
        <template #card-content>
            <section
                aria-label="Comunicaciones"
                class="communications-layout mx-auto w-full min-w-0 max-w-[1440px] space-y-6 p-4 md:p-6"
            >
                <header
                    class="flex flex-wrap items-start justify-between gap-4"
                >
                    <div class="space-y-2">
                        <h1 class="text-2xl font-semibold tracking-tight">
                            Comunicaciones
                        </h1>
                        <p
                            class="max-w-2xl text-sm text-surface-600 dark:text-surface-300"
                        >
                            Prepara los canales, elige qué comunicar y consulta
                            lo que ocurrió.
                        </p>
                        <p
                            class="text-xs text-surface-500 dark:text-surface-400"
                        >
                            {{
                                active === "templates"
                                    ? "Plantillas compartidas por todos los equipos. Los permisos corresponden al equipo actual."
                                    : "Operación del equipo y la sucursal actuales."
                            }}
                        </p>
                    </div>
                    <slot name="actions" />
                </header>
                <Tabs
                    :value="selection"
                    :selectOnFocus="false"
                    scrollable
                    @update:value="navigate"
                >
                    <CommunicationsTabList
                        :pt="{
                            tabList: {
                                'aria-label': 'Secciones de comunicaciones',
                            },
                        }"
                    >
                        <Tab
                            v-for="item in sections"
                            :key="item.id"
                            :value="item.id"
                            >{{ item.label }}</Tab
                        >
                    </CommunicationsTabList>
                    <TabPanels class="!px-0 !pb-0 !pt-6">
                        <TabPanel
                            v-for="item in sections"
                            :key="item.id"
                            :value="item.id"
                            ><slot v-if="item.id === active"
                        /></TabPanel>
                    </TabPanels>
                </Tabs>
            </section>
        </template>
    </AppLayout>
</template>

<style scoped>
.communications-layout :deep(.p-tablist-tab-list) {
    background: transparent;
}
.communications-layout :deep(.p-tabpanels) {
    background: transparent;
}
.communications-layout :deep(.p-tab) {
    white-space: nowrap;
}
.communications-layout :deep(.p-inputtext),
.communications-layout :deep(.p-select),
.communications-layout :deep(.p-inputnumber),
.communications-layout :deep(.p-autocomplete),
.communications-layout :deep(.p-datepicker),
.communications-layout :deep(.p-textarea) {
    min-width: 0;
    max-width: 100%;
}
.communications-layout :deep(.p-autocomplete-input) {
    width: 100%;
}
</style>
