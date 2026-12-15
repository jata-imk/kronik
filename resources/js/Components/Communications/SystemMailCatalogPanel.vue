<script setup>
import axios from "axios";
import { computed, onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
    mails: { type: Array, default: () => [] },
    selectedKey: { type: String, default: "invitacion" },
    identity: { type: [String, Number], default: "" },
});

const emit = defineEmits(["select"]);

const viewMode = ref("html");
const preview = ref(null);
const loading = ref(false);
const error = ref("");
let controller = null;
let revision = 0;

const selectedMail = computed(
    () =>
        props.mails.find((item) => item.key === props.selectedKey) ??
        props.mails[0] ??
        null,
);

function clear() {
    revision++;
    controller?.abort();
    controller = null;
    preview.value = null;
    loading.value = false;
    error.value = "";
}

async function fetchPreview() {
    clear();
    const key = selectedMail.value?.key;
    if (!key || typeof globalThis.route !== "function") return;

    const current = revision;
    controller = new AbortController();
    loading.value = true;

    try {
        const response = await axios.get(
            route("notificaciones.system.preview", key),
            {
                signal: controller.signal,
                headers: { Accept: "application/json" },
            },
        );
        if (current === revision) {
            preview.value = response.data;
        }
    } catch (failure) {
        if (current !== revision || axios.isCancel(failure)) return;
        error.value =
            (failure.response?.status === 429
                ? failure.response?.data?.message
                : null) ??
            "No fue posible cargar la vista previa del correo del sistema. Inténtalo de nuevo.";
    } finally {
        if (current === revision) loading.value = false;
    }
}

watch(() => [selectedMail.value?.key, props.identity], fetchPreview, {
    immediate: true,
});

onBeforeUnmount(clear);
</script>

<template>
    <div
        class="grid min-w-0 gap-5 lg:grid-cols-[280px_minmax(0,1fr)]"
        aria-label="Correos del sistema"
    >
        <aside class="min-w-0 space-y-3">
            <ul aria-label="Listado de correos del sistema" class="space-y-2">
                <li v-for="item in mails" :key="item.key">
                    <Button
                        type="button"
                        severity="secondary"
                        outlined
                        class="!w-full !justify-start !p-3 !text-left"
                        :class="
                            selectedMail?.key === item.key && 'border-primary'
                        "
                        :aria-current="
                            selectedMail?.key === item.key ? 'true' : undefined
                        "
                        @click="emit('select', item.key)"
                    >
                        <span class="block min-w-0">
                            <strong class="block break-words">{{
                                item.name
                            }}</strong>
                            <span
                                class="block text-xs text-surface-500 dark:text-surface-400"
                                >{{ item.category }}</span
                            >
                            <span class="mt-0.5 block text-xs">{{
                                item.trigger
                            }}</span>
                        </span>
                    </Button>
                </li>
            </ul>
        </aside>

        <section
            v-if="selectedMail"
            aria-label="Detalle del correo del sistema"
            class="min-w-0 space-y-4"
        >
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="space-y-1">
                    <h3 class="text-xl font-semibold">
                        {{ selectedMail.name }}
                    </h3>
                    <p class="text-sm text-surface-600 dark:text-surface-300">
                        {{ selectedMail.description }}
                    </p>
                </div>
                <Tag
                    value="Solo lectura · Correo del sistema"
                    severity="info"
                />
            </div>

            <Message severity="secondary" :closable="false">
                {{ selectedMail.note }}
            </Message>

            <div
                class="min-w-0 space-y-3 rounded-xl border border-surface-200 p-4 dark:border-surface-700"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            label="Diseño visual (HTML)"
                            size="small"
                            :severity="
                                viewMode === 'html' ? 'primary' : 'secondary'
                            "
                            :outlined="viewMode !== 'html'"
                            :aria-pressed="viewMode === 'html'"
                            @click="viewMode = 'html'"
                        />
                        <Button
                            type="button"
                            label="Texto plano"
                            size="small"
                            :severity="
                                viewMode === 'text' ? 'primary' : 'secondary'
                            "
                            :outlined="viewMode !== 'text'"
                            :aria-pressed="viewMode === 'text'"
                            @click="viewMode = 'text'"
                        />
                    </div>
                    <Button
                        type="button"
                        label="Actualizar vista previa"
                        icon="pi pi-refresh"
                        severity="secondary"
                        outlined
                        size="small"
                        :loading="loading"
                        @click="fetchPreview"
                    />
                </div>

                <p v-if="loading" role="status" class="text-sm">
                    Preparando vista previa…
                </p>
                <Message
                    v-else-if="error"
                    severity="error"
                    :closable="false"
                    role="alert"
                    >{{ error }}</Message
                >

                <template v-else-if="preview">
                    <p class="text-sm">
                        <strong>Asunto:</strong> {{ preview.subject }}
                    </p>
                    <p class="text-xs text-surface-500 dark:text-surface-400">
                        {{ preview.notice }}
                    </p>
                    <iframe
                        v-if="viewMode === 'html'"
                        :srcdoc="preview.html"
                        sandbox=""
                        referrerpolicy="no-referrer"
                        title="Previsualización HTML del correo del sistema"
                        class="h-[62vh] w-full rounded border border-surface-200 bg-white dark:border-surface-700"
                        data-testid="system-mail-html-iframe"
                    />
                    <pre
                        v-else
                        class="whitespace-pre-wrap break-words rounded border border-surface-200 bg-surface-50 p-4 font-sans text-sm text-surface-800 dark:border-surface-700 dark:bg-surface-900 dark:text-surface-100"
                        data-testid="system-mail-text-preview"
                        >{{ preview.text }}</pre
                    >
                </template>
            </div>
        </section>
    </div>
</template>
