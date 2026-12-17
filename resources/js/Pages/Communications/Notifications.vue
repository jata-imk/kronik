<script setup>
import SystemMailCatalogPanel from "@/Components/Communications/SystemMailCatalogPanel.vue";
import {
    DEFAULT_EVENTS,
    DEFAULT_TEMPLATE_CHANNELS,
    findEventVariables,
    labelFromCatalog,
    resolveCatalogList,
} from "@/Components/Communications/communicationCatalogDefaults";
import DocumentEditor from "@/Components/Documents/DocumentEditor.vue";
import PlainTextTemplateEditor from "@/Components/Templates/PlainTextTemplateEditor.vue";
import TemplatePreview from "@/Components/Templates/TemplatePreview.vue";
import TemplateVariablesPanel from "@/Components/Templates/TemplateVariablesPanel.vue";
import { useGuardedForm as useForm } from "@/Composables/useGuardedForm";
import CommunicationsLayout from "@/Layouts/CommunicationsLayout.vue";
import { confirmFormDiscard } from "@/Utils/unsavedChanges";
import { Link, router, usePage } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
    dataContext: Object,
    templateCatalog: { type: Object, default: null },
    canReadCommunications: Boolean,
    templates: Object,
    selected: Object,
    versions: Object,
    version: Object,
    filters: Object,
    mode: String,
    origin: { type: String, default: "plantillas" },
    selectedSystemMail: { type: String, default: "invitacion" },
    systemMails: { type: Array, default: () => [] },
    permissions: Object,
});
const page = usePage();
const confirm = useConfirm();
onBeforeUnmount(() => {
    form.cancel();
    confirm.close();
});
const creating = ref(false);
const textEditor = ref(null);
const htmlEditor = ref(null);
const subjectInput = ref(null);
const activeField = ref("body");
const contentTab = ref("editor");
const previewPanel = ref(null);
const subjectSelection = ref({ start: 0, end: 0 });
const selectionRevision = ref(0);
const paginationRevision = ref({ page: 0, versiones_page: 0 });
const search = ref({
    buscar: props.filters.buscar ?? "",
    channel: props.filters.channel ?? "",
    event_type: props.filters.event_type ?? "",
});
const form = useForm({
    key: "",
    name: "",
    description: "",
    event_type: "payment_received",
    channel: "sms",
    format: "text",
    subject: "",
    body: "",
    change_summary: "",
});
const contextReady = computed(
    () =>
        !props.dataContext ||
        (props.dataContext.team_id === page.props.contextoOperativo?.team_id &&
            props.dataContext.sucursal_id ===
                page.props.contextoOperativo?.sucursal_id),
);
const activeOrigin = computed(() =>
    props.origin === "sistema" ? "sistema" : "plantillas",
);
const editable = computed(
    () =>
        activeOrigin.value === "plantillas" &&
        contextReady.value &&
        !!props.permissions.read &&
        (creating.value
            ? props.permissions.create
            : props.mode === "edicion" &&
              props.version?.can_edit &&
              props.permissions.update),
);
const identity = computed(() =>
    [
        props.selected?.id,
        props.version?.id,
        props.mode,
        creating.value,
        editable.value,
        page.props.contextoOperativo?.team_id,
        page.props.contextoOperativo?.sucursal_id,
        selectionRevision.value,
    ].join(":"),
);
const channelOptions = computed(() =>
    resolveCatalogList(
        props.templateCatalog?.channels,
        DEFAULT_TEMPLATE_CHANNELS,
    ),
);
const eventOptions = computed(() =>
    resolveCatalogList(props.templateCatalog?.events, DEFAULT_EVENTS),
);
const variables = computed(() =>
    findEventVariables(eventOptions.value, form.event_type, form.channel),
);
const sampleEstimatedLength = computed(() => {
    let rendered = form.body || "";
    for (const variable of variables.value) {
        rendered = rendered.replaceAll(
            `{${variable.clave}}`,
            variable.ejemplo ?? "",
        );
    }
    return rendered.length;
});
const channelLabel = (channel) =>
    labelFromCatalog(channelOptions.value, channel, channel);
const eventLabel = (eventType) =>
    labelFromCatalog(eventOptions.value, eventType, eventType);
function load() {
    selectionRevision.value++;
    form.cancel();
    creating.value = false;
    if (
        !props.permissions.read ||
        !contextReady.value ||
        activeOrigin.value === "sistema"
    ) {
        form.defaults({
            key: "",
            name: "",
            description: "",
            event_type: "",
            channel: "",
            format: "text",
            subject: "",
            body: "",
            change_summary: "",
        });
        form.reset();
        form.clearErrors();
        confirm.close();
        return;
    }
    form.defaults({
        key: props.selected?.key ?? "",
        name: props.selected?.name ?? "",
        description: props.selected?.description ?? "",
        event_type: props.selected?.event_type ?? "payment_received",
        channel: props.selected?.channel ?? "sms",
        format: props.version?.format ?? "text",
        subject: props.version?.subject ?? "",
        body: props.version?.body ?? "",
        change_summary: props.version?.change_summary ?? "",
    });
    form.reset();
    form.clearErrors();
    activeField.value = "body";
    contentTab.value = "editor";
}
let loadedIdentity = null;
function syncFromServer() {
    const current = JSON.stringify([
        activeOrigin.value,
        props.selected?.id,
        props.version?.id,
        props.mode,
        props.version?.state,
        props.version?.can_edit,
        ...["read", "create", "update", "version", "activate", "retire"].map(
            (key) => !!props.permissions[key],
        ),
        page.props.contextoOperativo?.team_id,
        page.props.contextoOperativo?.sucursal_id,
    ]);
    if (current !== loadedIdentity) {
        loadedIdentity = current;
        load();
    } else if (!creating.value && !editable.value) {
        load();
    }
}
watch(
    () => [
        activeOrigin.value,
        props.selected,
        props.version,
        props.mode,
        props.permissions,
        page.props.contextoOperativo,
    ],
    syncFromServer,
    { immediate: true, deep: true },
);
function create() {
    if (
        activeOrigin.value !== "plantillas" ||
        !props.permissions.read ||
        !props.permissions.create
    )
        return;
    if (!confirmFormDiscard(form)) return;
    load();
    form.defaults({
        key: "",
        name: "",
        description: "",
        event_type: "payment_received",
        channel: "sms",
        format: "text",
        subject: "",
        body: "",
        change_summary: "",
    });
    form.reset();
    creating.value = true;
}
function visit(templateId, versionId, mode = "consulta") {
    if (!confirmFormDiscard(form)) return;
    form.cancel();
    creating.value = false;
    router.get(
        route("notificaciones.index"),
        {
            ...search.value,
            plantilla_id: templateId,
            version_id: versionId,
            modo: mode,
        },
        { preserveScroll: true },
    );
}
function paginate(key, event) {
    paginationRevision.value[key]++;
    nextTick(() =>
        document
            .querySelector(`#notification-pages-${key} [aria-current="page"]`)
            ?.focus(),
    );
    router.get(
        route("notificaciones.index"),
        {
            ...props.filters,
            plantilla_id: props.selected?.id,
            version_id: props.version?.id,
            modo: props.mode,
            [key]: event.page + 1,
        },
        { preserveScroll: true },
    );
}
function save() {
    if (!editable.value || form.processing) return;
    const original = identity.value;
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            if (original === identity.value && editable.value) form.defaults();
        },
        onError: async (errors) => {
            if (errors?.subject || errors?.body) {
                contentTab.value = "editor";
            }
            await nextTick();
            document
                .querySelector(".notification-form [aria-invalid='true']")
                ?.focus();
        },
    };
    if (creating.value) form.post(route("notificaciones.store"), options);
    else
        form.put(
            route("notificaciones.update", [
                props.selected.id,
                props.version.id,
            ]),
            options,
        );
}
function changeChannel(channel) {
    if (!editable.value || !creating.value || channel === form.channel) return;
    form.channel = channel;
    form.format = "text";
    form.subject = "";
    form.body = "";
    activeField.value = "body";
    form.clearErrors();
}
function changeEventType(eventType) {
    if (!editable.value || !creating.value || eventType === form.event_type)
        return;
    form.event_type = eventType;
    form.clearErrors();
}
function changeFormat(format) {
    if (!editable.value || format === form.format) return;
    form.format = format;
    // Formats are separate authoring modes; never silently reinterpret markup as plain text.
    form.body = "";
}
function rememberSubject() {
    const input = subjectInput.value?.$el ?? subjectInput.value;
    subjectSelection.value = {
        start: input?.selectionStart ?? 0,
        end: input?.selectionEnd ?? 0,
    };
}
function switchContentTab(nextTab) {
    if (nextTab === contentTab.value) return;
    contentTab.value = nextTab;
    if (nextTab === "preview") {
        nextTick(() => previewPanel.value?.refresh?.());
    }
}
function onContentTabKeydown(event, tabKey) {
    const order = ["editor", "preview"];
    const currentIndex = order.indexOf(tabKey);
    let nextIndex = null;
    if (event.key === "ArrowRight" || event.key === "ArrowLeft") {
        nextIndex = (currentIndex + 1) % order.length;
    } else if (event.key === "Home") {
        nextIndex = 0;
    } else if (event.key === "End") {
        nextIndex = order.length - 1;
    } else if (event.key === "Enter" || event.key === " ") {
        event.preventDefault();
        switchContentTab(tabKey);
        return;
    }
    if (nextIndex === null) return;
    event.preventDefault();
    const target = order[nextIndex];
    nextTick(() =>
        document.getElementById(`notification-content-tab-${target}`)?.focus(),
    );
}
function insertVariable(variable) {
    if (!editable.value) return;
    if (contentTab.value !== "editor") {
        contentTab.value = "editor";
    }
    if (activeField.value === "subject") {
        const token = `{${variable.clave}}`;
        const { start, end } = subjectSelection.value;
        form.subject =
            form.subject.slice(0, start) + token + form.subject.slice(end);
        subjectSelection.value = {
            start: start + token.length,
            end: start + token.length,
        };
    } else if (form.format === "html")
        htmlEditor.value?.insertVariable({
            ...variable,
            token: `{${variable.clave}}`,
        });
    else textEditor.value?.insertVariable(variable);
}
function action(kind) {
    if (
        !props.permissions[kind === "duplicate" ? "version" : kind] ||
        !props.version
    )
        return;
    const messages = {
        duplicate: "¿Crear un borrador desde esta versión exacta?",
        activate:
            "¿Activar esta versión? Quedará inmutable y cancelará los pendientes de la versión sustituida.",
        retire: "¿Retirar esta versión y cancelar sus pendientes sin recrearlos?",
    };
    if (kind === "duplicate" && !props.permissions.version) return;
    if (!confirmFormDiscard(form)) return;
    const original = identity.value;
    confirm.require({
        header: {
            duplicate: "Nueva versión",
            activate: "Activar versión",
            retire: "Retirar versión",
        }[kind],
        message: messages[kind],
        acceptLabel: "Confirmar",
        rejectLabel: "Cancelar",
        accept: () => {
            if (
                !contextReady.value ||
                original !== identity.value ||
                !props.permissions[kind === "duplicate" ? "version" : kind]
            )
                return;
            router.post(
                route(
                    `notificaciones.${kind}`,
                    kind === "duplicate"
                        ? [props.selected.id, props.version.id]
                        : props.version.id,
                ),
                {},
                { preserveScroll: true },
            );
        },
    });
}
const source = computed(() => {
    if (
        !contextReady.value ||
        !props.permissions.read ||
        (!creating.value && !props.version)
    )
        return null;
    return editable.value
        ? {
              method: "post",
              url: route("notificaciones.preview-draft"),
              data: {
                  ...form.data(),
                  version_id: creating.value ? undefined : props.version.id,
              },
          }
        : {
              method: "get",
              url: route("notificaciones.preview", props.version.id),
          };
});
const systemIdentity = computed(() =>
    [
        page.props.contextoOperativo?.team_id,
        page.props.contextoOperativo?.sucursal_id,
        props.permissions?.read,
        props.selectedSystemMail,
    ].join(":"),
);
function switchOrigin(nextOrigin) {
    if (nextOrigin === activeOrigin.value) return;
    if (!confirmFormDiscard(form)) return;
    confirm.close();
    form.cancel();
    creating.value = false;
    router.get(
        route("notificaciones.index"),
        nextOrigin === "sistema"
            ? {
                  origen: "sistema",
                  correo_sistema: props.selectedSystemMail || "invitacion",
              }
            : {},
        { preserveScroll: true },
    );
}
function selectSystemMail(key) {
    router.get(
        route("notificaciones.index"),
        { origen: "sistema", correo_sistema: key },
        { preserveScroll: true },
    );
}
const stateLabel = (state) =>
    ({ draft: "Borrador", active: "Activa", retired: "Retirada" })[state] ??
    state;
</script>

<template>
    <CommunicationsLayout
        active="templates"
        :canReadCommunications="canReadCommunications"
        :canReadTemplates="permissions.read"
    >
        <ConfirmDialog />
        <template #actions
            ><Button
                v-if="
                    activeOrigin === 'plantillas' &&
                    permissions.read &&
                    permissions.create &&
                    contextReady
                "
                type="button"
                label="Nueva plantilla"
                icon="pi pi-plus"
                @click="create"
        /></template>
        <div v-if="contextReady && permissions.read" class="space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold">
                        {{
                            activeOrigin === "sistema"
                                ? "Correos del sistema"
                                : "Plantillas globales"
                        }}
                    </h2>
                    <p
                        class="mt-1 text-sm text-surface-500 dark:text-surface-400"
                    >
                        {{
                            activeOrigin === "sistema"
                                ? "Consulta los correos automáticos de acceso y seguridad de la plataforma en modo solo lectura."
                                : "Redacta una vez y utiliza las versiones aprobadas en las reglas de cada equipo."
                        }}
                    </p>
                </div>
                <div
                    v-if="systemMails.length"
                    class="flex flex-wrap gap-2"
                    role="group"
                    aria-label="Sección de plantillas"
                >
                    <Button
                        type="button"
                        label="Plantillas de clientes"
                        size="small"
                        :severity="
                            activeOrigin === 'plantillas'
                                ? 'primary'
                                : 'secondary'
                        "
                        :outlined="activeOrigin !== 'plantillas'"
                        :aria-pressed="activeOrigin === 'plantillas'"
                        @click="switchOrigin('plantillas')"
                    />
                    <Button
                        type="button"
                        label="Correos del sistema"
                        size="small"
                        :severity="
                            activeOrigin === 'sistema'
                                ? 'primary'
                                : 'secondary'
                        "
                        :outlined="activeOrigin !== 'sistema'"
                        :aria-pressed="activeOrigin === 'sistema'"
                        @click="switchOrigin('sistema')"
                    />
                </div>
            </div>
            <SystemMailCatalogPanel
                v-if="activeOrigin === 'sistema'"
                :mails="systemMails"
                :selectedKey="selectedSystemMail"
                :identity="systemIdentity"
                @select="selectSystemMail"
            />
            <template v-else>
            <Message
                v-if="page.props.flash?.success"
                severity="success"
                :closable="false"
                >{{ page.props.flash.success }}</Message
            >
            <form
                class="flex flex-wrap gap-3"
                @submit.prevent="
                    router.get(route('notificaciones.index'), search)
                "
            >
                <label class="grid gap-1 text-sm"
                    >Buscar plantillas<InputText
                        v-model="search.buscar"
                        type="search"
                        class="w-full"
                /></label>
                <div class="grid min-w-[10rem] gap-2">
                    <label for="template-search-channel">Canal</label
                    ><Select
                        inputId="template-search-channel"
                        aria-label="Canal"
                        v-model="search.channel"
                        placeholder="Todos"
                        :options="[
                            { label: 'Todos', value: '' },
                            ...channelOptions,
                        ]"
                        optionLabel="label"
                        optionValue="value"
                    />
                </div>
                <div class="grid min-w-[12rem] gap-2">
                    <label for="template-search-event">Evento</label
                    ><Select
                        inputId="template-search-event"
                        aria-label="Evento"
                        v-model="search.event_type"
                        placeholder="Todos"
                        :options="[
                            { label: 'Todos', value: '' },
                            ...eventOptions,
                        ]"
                        optionLabel="label"
                        optionValue="value"
                    />
                </div>
                <Button
                    class="self-end"
                    severity="secondary"
                    outlined
                    type="submit"
                    >Filtrar</Button
                >
            </form>
            <div class="grid min-w-0 gap-5 lg:grid-cols-[280px_minmax(0,1fr)]">
                <aside class="min-w-0 space-y-4">
                    <ul aria-label="Plantillas globales" class="space-y-2">
                        <li v-for="item in templates.data" :key="item.id">
                            <Button
                                type="button"
                                severity="secondary"
                                outlined
                                class="!w-full !justify-start !p-3 !text-left"
                                :class="
                                    selected?.id === item.id && 'border-primary'
                                "
                                @click="visit(item.id)"
                                ><span class="block min-w-0"
                                    ><strong class="block break-words">{{
                                        item.name
                                    }}</strong
                                    ><span class="text-sm"
                                        >{{ channelLabel(item.channel) }}
                                        ·
                                        {{
                                            eventLabel(item.event_type)
                                        }}</span
                                    ><span class="block text-xs">{{
                                        item.active_version
                                            ? "Activa · V" +
                                              item.active_version.number
                                            : "Sin versión activa"
                                    }}</span></span
                                ></Button
                            >
                        </li>
                    </ul>
                    <p v-if="!templates.data.length">
                        No hay plantillas para estos filtros.
                    </p>
                    <Paginator
                        v-if="templates.total > templates.per_page"
                        id="notification-pages-page"
                        :key="paginationRevision.page"
                        :first="
                            (templates.current_page - 1) * templates.per_page
                        "
                        :rows="templates.per_page"
                        :totalRecords="templates.total"
                        @page="paginate('page', $event)"
                        aria-label="Páginas de plantillas"
                    />
                    <template v-if="selected">
                        <h2 class="font-semibold">
                            Versiones de {{ selected.name }}
                        </h2>
                        <ul
                            aria-label="Versiones de notificación"
                            class="space-y-2"
                        >
                            <li v-for="item in versions.data" :key="item.id">
                                <Button
                                    type="button"
                                    severity="secondary"
                                    text
                                    class="!w-full !justify-start !text-left"
                                    @click="visit(selected.id, item.id)"
                                    >V{{ item.number }} ·
                                    {{ stateLabel(item.state)
                                    }}<span class="block truncate text-xs">{{
                                        item.change_summary
                                    }}</span></Button
                                >
                            </li>
                        </ul>
                        <Paginator
                            v-if="versions.total > versions.per_page"
                            id="notification-pages-versiones_page"
                            :key="paginationRevision.versiones_page"
                            :first="
                                (versions.current_page - 1) * versions.per_page
                            "
                            :rows="versions.per_page"
                            :totalRecords="versions.total"
                            @page="paginate('versiones_page', $event)"
                            aria-label="Páginas de versiones"
                        />
                    </template>
                </aside>
                <section
                    aria-label="Contenido de plantilla"
                    v-if="version || creating"
                    class="min-w-0 space-y-4"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <h2 class="text-xl font-semibold">
                            {{
                                creating
                                    ? "Nueva plantilla"
                                    : (editable ? "Editar" : "Consultar") +
                                      " versión " +
                                      version.number +
                                      " · " +
                                      stateLabel(version.state)
                            }}
                        </h2>
                        <div v-if="!creating" class="flex flex-wrap gap-2">
                            <Button
                                v-if="version.can_edit && permissions.update"
                                type="button"
                                severity="secondary"
                                outlined
                                @click="
                                    visit(
                                        selected.id,
                                        version.id,
                                        editable ? 'consulta' : 'edicion',
                                    )
                                "
                                >{{
                                    editable
                                        ? "Consultar versión"
                                        : "Editar borrador"
                                }}</Button
                            >
                            <Button
                                v-if="permissions.version"
                                type="button"
                                severity="secondary"
                                outlined
                                @click="action('duplicate')"
                                >Nueva versión</Button
                            >
                            <Button
                                v-if="
                                    version.state === 'draft' &&
                                    permissions.activate
                                "
                                type="button"
                                severity="secondary"
                                outlined
                                @click="action('activate')"
                                >Activar versión</Button
                            >
                            <Button
                                v-if="
                                    version.state === 'active' &&
                                    permissions.retire
                                "
                                type="button"
                                severity="secondary"
                                outlined
                                @click="action('retire')"
                                >Retirar versión</Button
                            >
                        </div>
                    </div>
                    <form
                        class="notification-form grid min-w-0 gap-4 2xl:grid-cols-[minmax(0,1fr)_260px]"
                        @submit.prevent="save"
                    >
                        <div class="min-w-0 space-y-4">
                            <div class="grid gap-3 md:grid-cols-2">
                                <label class="grid gap-1 text-sm"
                                    >Nombre<InputText
                                        v-model="form.name"
                                        :invalid="!!form.errors.name"
                                        :readonly="!editable"
                                        class="w-full"
                                        required
                                        maxlength="160"
                                /></label>
                                <label class="grid gap-1 text-sm"
                                    >Clave<InputText
                                        v-model="form.key"
                                        :invalid="!!form.errors.key"
                                        :readonly="!editable || !creating"
                                        class="w-full"
                                        required
                                        maxlength="80"
                                /></label>
                                <div class="grid gap-2">
                                    <label for="template-channel"
                                        >Canal de la plantilla</label
                                    ><Select
                                        inputId="template-channel"
                                        aria-label="Canal de la plantilla"
                                        :modelValue="form.channel"
                                        :disabled="!editable || !creating"
                                        :options="channelOptions"
                                        optionLabel="label"
                                        optionValue="value"
                                        @update:modelValue="changeChannel"
                                    />
                                </div>
                                <div class="grid gap-2">
                                    <label for="template-event"
                                        >Evento de la plantilla</label
                                    ><Select
                                        inputId="template-event"
                                        aria-label="Evento de la plantilla"
                                        :modelValue="form.event_type"
                                        :disabled="!editable || !creating"
                                        :options="eventOptions"
                                        optionLabel="label"
                                        optionValue="value"
                                        @update:modelValue="changeEventType"
                                    />
                                </div>
                            </div>
                            <label class="grid gap-1 text-sm"
                                >Descripción<Textarea
                                    v-model="form.description"
                                    :invalid="!!form.errors.description"
                                    :readonly="!editable"
                                    class="w-full"
                                    rows="2"
                                    maxlength="500"
                            /></label>
                            <div
                                v-if="form.channel === 'email'"
                                class="grid gap-2"
                            >
                                <label for="template-format">Formato</label
                                ><Select
                                    inputId="template-format"
                                    aria-label="Formato"
                                    :modelValue="form.format"
                                    :disabled="!editable"
                                    :options="[
                                        { label: 'Texto plano', value: 'text' },
                                        { label: 'HTML', value: 'html' },
                                    ]"
                                    optionLabel="label"
                                    optionValue="value"
                                    @update:modelValue="changeFormat"
                                /><small
                                    >Cambiar el formato limpia el contenido para
                                    redactarlo desde cero.</small
                                >
                            </div>
                            <div
                                class="flex flex-wrap items-center justify-between gap-2 border-b border-surface-200 pb-3 dark:border-surface-700"
                            >
                                <span class="text-sm font-medium">
                                    Contenido del aviso
                                </span>
                                <div
                                    role="tablist"
                                    aria-label="Modo de vista del contenido"
                                    class="inline-flex rounded-lg border border-surface-200 bg-surface-100 p-1 dark:border-surface-700 dark:bg-surface-800"
                                >
                                    <button
                                        id="notification-content-tab-editor"
                                        type="button"
                                        role="tab"
                                        :aria-selected="contentTab === 'editor'"
                                        aria-controls="notification-content-panel-editor"
                                        :tabindex="
                                            contentTab === 'editor' ? 0 : -1
                                        "
                                        class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
                                        :class="
                                            contentTab === 'editor'
                                                ? 'bg-surface-0 text-primary shadow-sm dark:bg-surface-900'
                                                : 'text-surface-600 hover:text-surface-900 dark:text-surface-300 dark:hover:text-surface-0'
                                        "
                                        @click="switchContentTab('editor')"
                                        @keydown="
                                            onContentTabKeydown($event, 'editor')
                                        "
                                    >
                                        Editor
                                    </button>
                                    <button
                                        id="notification-content-tab-preview"
                                        type="button"
                                        role="tab"
                                        :aria-selected="
                                            contentTab === 'preview'
                                        "
                                        aria-controls="notification-content-panel-preview"
                                        :tabindex="
                                            contentTab === 'preview' ? 0 : -1
                                        "
                                        class="rounded-md px-3 py-1.5 text-sm font-medium transition-colors"
                                        :class="
                                            contentTab === 'preview'
                                                ? 'bg-surface-0 text-primary shadow-sm dark:bg-surface-900'
                                                : 'text-surface-600 hover:text-surface-900 dark:text-surface-300 dark:hover:text-surface-0'
                                        "
                                        @click="switchContentTab('preview')"
                                        @keydown="
                                            onContentTabKeydown(
                                                $event,
                                                'preview',
                                            )
                                        "
                                    >
                                        Vista previa
                                    </button>
                                </div>
                            </div>
                            <div
                                v-show="contentTab === 'editor'"
                                id="notification-content-panel-editor"
                                role="tabpanel"
                                aria-labelledby="notification-content-tab-editor"
                                class="space-y-4"
                            >
                                <label
                                    v-if="form.channel === 'email'"
                                    class="grid gap-1 text-sm"
                                    >Asunto<InputText
                                        ref="subjectInput"
                                        v-model="form.subject"
                                        :invalid="!!form.errors.subject"
                                        :readonly="!editable"
                                        class="w-full"
                                        maxlength="160"
                                        @focus="activeField = 'subject'"
                                        @select="rememberSubject"
                                        @keyup="rememberSubject"
                                        @blur="rememberSubject"
                                /></label>
                                <div @focusin="activeField = 'body'">
                                    <DocumentEditor
                                        v-if="form.format === 'html'"
                                        :key="identity + ':html'"
                                        ref="htmlEditor"
                                        v-model="form.body"
                                        section="contenido_html"
                                        profile="notification"
                                        :readonly="!editable"
                                    />
                                    <PlainTextTemplateEditor
                                        v-else
                                        :key="identity + ':text'"
                                        ref="textEditor"
                                        v-model="form.body"
                                        :readonly="!editable"
                                    />
                                </div>
                                <div
                                    data-testid="template-length-guide"
                                    class="rounded-lg border border-surface-200 bg-surface-50 p-3 text-xs text-surface-600 dark:border-surface-700 dark:bg-surface-800/60 dark:text-surface-300"
                                >
                                    <template v-if="form.channel === 'sms'">
                                        <p class="font-medium text-surface-800 dark:text-surface-100">
                                            Escrito: {{ (form.body || "").length }} caracteres · Estimado con datos de ejemplo: {{ sampleEstimatedLength }} caracteres.
                                        </p>
                                        <p class="mt-1">
                                            Límite SMS: máximo 2 segmentos al sustituir los datos reales (hasta 306 caracteres estándar o 134 con acentos o símbolos especiales). Revisa el consumo aproximado de cada variable en el panel lateral; si se supera el límite, el envío se cancela sin recortarse.
                                        </p>
                                    </template>
                                    <template v-else-if="form.format === 'text'">
                                        <p>
                                            Asunto: {{ (form.subject || "").length }} / 160 caracteres · Contenido: {{ (form.body || "").length }} / 2,000 caracteres.
                                        </p>
                                    </template>
                                    <template v-else>
                                        <p>
                                            Asunto: {{ (form.subject || "").length }} / 160 caracteres · Correo con formato de texto, sin imágenes privadas ni saltos de página.
                                        </p>
                                    </template>
                                </div>
                            </div>
                            <div
                                v-show="contentTab === 'preview'"
                                id="notification-content-panel-preview"
                                role="tabpanel"
                                aria-labelledby="notification-content-tab-preview"
                            >
                                <TemplatePreview
                                    ref="previewPanel"
                                    :key="identity"
                                    :source="source"
                                    :identity="identity"
                                />
                            </div>
                            <label class="grid gap-1 text-sm"
                                >Resumen de cambios<InputText
                                    v-model="form.change_summary"
                                    :invalid="!!form.errors.change_summary"
                                    :readonly="!editable"
                                    class="w-full"
                                    maxlength="500"
                            /></label>
                            <Message
                                v-if="Object.keys(form.errors).length"
                                severity="error"
                                :closable="false"
                                >{{ Object.values(form.errors).join(" ") }}</Message
                            >
                            <Button
                                v-if="editable"
                                type="submit"
                                :disabled="form.processing"
                                :loading="form.processing"
                                >Guardar borrador</Button
                            >
                        </div>
                        <TemplateVariablesPanel
                            :key="identity"
                            :variables="variables"
                            :readonly="!editable"
                            @insert="insertVariable"
                        />
                    </form>
                </section>
                <p v-else class="p-4">
                    {{
                        permissions.create
                            ? "Selecciona una plantilla o crea una nueva."
                            : "Selecciona una plantilla para consultarla."
                    }}
                </p>
            </div>
            </template>
        </div>
        <div v-else role="status">
            <p>Actualizando las plantillas…</p>
            <Skeleton height="12rem" />
        </div>
    </CommunicationsLayout>
</template>

<style scoped>
.notification-form label,
.notification-form :deep(input),
.notification-form :deep(select),
.notification-form :deep(textarea) {
    min-width: 0;
}

.notification-form :deep(input),
.notification-form :deep(select),
.notification-form :deep(textarea) {
    width: 100%;
}
</style>
