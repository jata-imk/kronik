<script setup>
import ChannelPanel from "@/Components/Communications/ChannelPanel.vue";
import ConsentPanel from "@/Components/Communications/ConsentPanel.vue";
import HistoryPanel from "@/Components/Communications/HistoryPanel.vue";
import RulePanel from "@/Components/Communications/RulePanel.vue";
import TestPanel from "@/Components/Communications/TestPanel.vue";
import {
    buildChannelFormDefaults,
    buildChannelSubmitPayload,
    canCheckChannelConnection,
    isEmailTestReady,
} from "@/Components/Communications/channelFormConfig";
import {
    DEFAULT_CHANNELS,
    DEFAULT_EVENTS,
    DEFAULT_PURPOSES,
    findCatalogItem,
    resolveCatalogList,
} from "@/Components/Communications/communicationCatalogDefaults";
import { useGuardedForm } from "@/Composables/useGuardedForm";
import CommunicationsLayout from "@/Layouts/CommunicationsLayout.vue";
import { confirmFormDiscard } from "@/Utils/unsavedChanges";
import { router, useForm, usePage } from "@inertiajs/vue3";
import { useConfirm } from "primevue/useconfirm";
import { computed, nextTick, onBeforeUnmount, ref, watch } from "vue";

const props = defineProps({
    dataContext: { type: Object, default: null },
    communicationCatalog: { type: Object, default: null },
    consentClient: { type: Object, default: null },
    channelStates: { type: Array, default: () => [] },
    noticeSeverity: { type: String, default: "success" },
    channels: { type: Array, required: true },
    capabilities: { type: Object, required: true },
    rules: { type: Array, required: true },
    ruleDefaults: { type: Object, required: true },
    consents: { type: Array, required: true },
    deliveries: { type: Object, required: true },
    canManage: Boolean,
    canGrantConsent: Boolean,
    contextoOperativo: { type: Object, default: () => ({}) },
    canReadNotifications: Boolean,
    notificationTemplates: { type: Array, default: () => [] },
    canTest: Boolean,
    sendingEnabled: Boolean,
    controlledTestsEnabled: { type: Boolean, default: false },
    emailConfiguration: { type: Object, default: () => ({}) },
    smsConfiguration: { type: Object, required: true },
    testRecipient: String,
    emailTest: { type: Object, default: null },
    smsTest: { type: Object, default: null },
    smsTestResult: { type: Object, default: null },
    filters: { type: Object, required: true },
    activeTab: String,
    notice: String,
});
const page = usePage();

const catalog = computed(() => ({
    channels: resolveCatalogList(
        props.communicationCatalog?.channels,
        DEFAULT_CHANNELS,
    ),
    events: resolveCatalogList(
        props.communicationCatalog?.events,
        DEFAULT_EVENTS,
    ),
    purposes: resolveCatalogList(
        props.communicationCatalog?.purposes,
        DEFAULT_PURPOSES,
    ),
}));

const confirm = useConfirm();
const channelEditing = ref(false);
const ruleEditing = ref(false);
const consentCreating = ref(false);
const ruleSelectionRevision = ref(0);
const contextReady = computed(
    () =>
        !props.dataContext ||
        (props.dataContext.team_id === props.contextoOperativo.team_id &&
            props.dataContext.sucursal_id ===
                props.contextoOperativo.sucursal_id),
);
let revision = 0;
const scope = () =>
    JSON.stringify([
        props.contextoOperativo.team_id,
        props.contextoOperativo.sucursal_id,
        revision,
    ]);
const focusErrors = async () => {
    await nextTick();
    const invalid = document.querySelector(
        ".communications-layout [aria-invalid='true']",
    );
    (invalid?.matches("input,textarea,button,[tabindex]")
        ? invalid
        : invalid?.querySelector("input,textarea,button,[tabindex]")
    )?.focus();
};
const tab = ref(props.activeTab || "channels");
const historyFilters = ref({
    channel: props.filters.channel || "",
    event_type: props.filters.event_type || "",
    status: props.filters.status || "",
    cliente_id: props.filters.cliente_id
        ? Number(props.filters.cliente_id)
        : null,
    credito_id: props.filters.credito_id
        ? Number(props.filters.credito_id)
        : null,
    from: props.filters.from || "",
    to: props.filters.to || "",
});
const selectedChannel = ref(props.filters.channel || "email");
const selectedEvent = ref("payment_received");
const selectedRuleChannel = ref("email");
const selectedChannelData = computed(() =>
    props.channels.find((item) => item.channel === selectedChannel.value),
);
const selectedChannelState = computed(() =>
    props.channelStates.find((item) => item.channel === selectedChannel.value),
);
const effectiveEmailRecipient = computed(
    () => props.emailTest?.recipient ?? props.testRecipient,
);
const emailTestReady = computed(() =>
    isEmailTestReady({
        controlledTestsEnabled: props.controlledTestsEnabled,
        testRecipient: effectiveEmailRecipient.value,
        channelRecord: props.channels.find((item) => item.channel === "email"),
        channelState: props.channelStates.find(
            (item) => item.channel === "email",
        ),
        emailTest: props.emailTest,
    }),
);
const testSourceMode = ref("default");
const testTemplateId = ref(null);
const testRenderMode = ref("sample");
const testWhatsappEventType = ref("");
const testPreviewState = ref({
    loading: false,
    error: "",
    exceedsSmsLimit: false,
    available: true,
});
const testPreviewIdentity = computed(() =>
    [
        props.contextoOperativo.team_id,
        props.contextoOperativo.sucursal_id,
        selectedChannel.value,
        revision,
    ].join(":"),
);
const testContentReady = computed(
    () =>
        testSourceMode.value !== "template" ||
        (!!testTemplateId.value &&
            !testPreviewState.value.loading &&
            !testPreviewState.value.error),
);
function resetTestContent() {
    testSourceMode.value = "default";
    testTemplateId.value = null;
    testRenderMode.value = "sample";
    testWhatsappEventType.value = "";
    testPreviewState.value = {
        loading: false,
        error: "",
        exceedsSmsLimit: false,
        available: true,
    };
}
function updateTestSourceMode(mode) {
    testSourceMode.value = mode;
    if (mode !== "template") {
        testTemplateId.value = null;
    }
}
watch(
    () => [props.notificationTemplates, selectedChannel.value],
    () => {
        if (
            testTemplateId.value &&
            !(props.notificationTemplates || []).some(
                (item) =>
                    item.id === testTemplateId.value &&
                    item.channel === selectedChannel.value,
            )
        ) {
            testTemplateId.value = null;
        }
    },
    { deep: true },
);
watch(
    () => props.rules,
    () => {
        if (
            testWhatsappEventType.value &&
            !(props.rules || []).some(
                (item) =>
                    item.channel === "whatsapp" &&
                    item.event_type === testWhatsappEventType.value,
            )
        ) {
            testWhatsappEventType.value = "";
        }
    },
    { deep: true },
);
const selectedRuleData = computed(() =>
    props.rules.find(
        (item) =>
            item.event_type === selectedEvent.value &&
            item.channel === selectedRuleChannel.value,
    ),
);
const channelForm = useGuardedForm(buildChannelFormDefaults("email"));
const ruleForm = useGuardedForm({
    notification_template_id: null,
    event_type: "payment_received",
    channel: "email",
    lead_days: props.ruleDefaults.leadDays,
    timezone: props.ruleDefaults.timezone,
    window_start: props.ruleDefaults.windowStart,
    window_end: props.ruleDefaults.windowEnd,
    daily_limit: props.ruleDefaults.dailyLimit,
    subject: "Confirmación de pago",
    body: "Hola {nombre}, registramos tu pago. Gracias.",
    external_template_name: "",
    external_template_locale: "es_MX",
    external_template_status: "draft",
});
const consentDefaults = (client = null) => ({
    client,
    channel: "email",
    purpose: "operational",
    source: "documento firmado",
    evidence_reference: "",
});
const consentForm = useGuardedForm(consentDefaults());
const testForm = useForm({ channel: "email" });
const checkForm = useForm({ channel: "sms" });
const smsTestForm = useForm({
    team_id: null,
    mode: "simulated",
    recipient_key: "",
});
const revokeForm = useForm({});
const selectedSmsRecipientKey = ref(
    props.smsTest?.authorized_recipients?.[0]?.key || "",
);
const currentSmsTestResult = computed(() =>
    props.canTest &&
    props.smsTestResult &&
    props.smsTestResult.team_id === props.contextoOperativo.team_id
        ? props.smsTestResult
        : null,
);

function loadChannel() {
    channelEditing.value = false;
    channelForm.cancel();
    checkForm.cancel();
    channelForm.defaults(
        buildChannelFormDefaults(
            selectedChannel.value,
            selectedChannelData.value,
        ),
    );
    channelForm.reset();
    channelForm.clearErrors();
    checkForm.clearErrors();
}

function loadRule() {
    ruleEditing.value = false;
    ruleForm.cancel();
    ruleForm.clearErrors();
    const item = selectedRuleData.value;
    const eventMeta = findCatalogItem(
        catalog.value.events,
        selectedEvent.value,
    );
    const defaults = {
        notification_template_id: item?.notification_template_id ?? null,
        event_type: selectedEvent.value,
        channel: selectedRuleChannel.value,
        lead_days: item
            ? (item.lead_days ?? null)
            : props.ruleDefaults.leadDays,
        timezone: item ? (item.timezone ?? "") : props.ruleDefaults.timezone,
        window_start: item
            ? (item.window_start?.slice(0, 5) ?? "")
            : props.ruleDefaults.windowStart,
        window_end: item
            ? (item.window_end?.slice(0, 5) ?? "")
            : props.ruleDefaults.windowEnd,
        daily_limit: item
            ? (item.daily_limit ?? null)
            : props.ruleDefaults.dailyLimit,
        subject: item
            ? (item.subject ?? "")
            : (eventMeta?.default_subject ?? "Pago recibido"),
        body: item
            ? (item.body ?? "")
            : (eventMeta?.default_body ??
              "Hola {nombre}, registramos tu pago."),
        external_template_name: item?.external_template_name || "",
        external_template_locale: item
            ? (item.external_template_locale ?? "")
            : "es_MX",
        external_template_status: item
            ? (item.external_template_status ?? null)
            : "draft",
    };
    ruleForm.defaults(defaults);
    ruleForm.reset();
}

function selectChannel(value) {
    if (!confirmFormDiscard(channelForm)) return;
    revision++;
    confirm.close();
    smsTestForm.cancel();
    smsTestForm.clearErrors();
    testForm.cancel();
    testForm.clearErrors();
    resetTestContent();
    selectedChannel.value = value;
    loadChannel();
}
function selectRule(kind, value) {
    if (
        (kind === "event" && value === selectedEvent.value) ||
        (kind === "channel" && value === selectedRuleChannel.value) ||
        (kind === "pair" &&
            value?.event_type === selectedEvent.value &&
            value?.channel === selectedRuleChannel.value)
    ) {
        return;
    }
    if (!confirmFormDiscard(ruleForm)) {
        ruleSelectionRevision.value++;
        nextTick(() =>
            document
                .getElementById(
                    kind === "event"
                        ? `rule-event-${selectedEvent.value}`
                        : `rule-channel-tab-${selectedRuleChannel.value}`,
                )
                ?.focus(),
        );
        return;
    }
    revision++;
    confirm.close();
    if (kind === "pair") {
        selectedEvent.value = value.event_type;
        selectedRuleChannel.value = value.channel;
    } else
        (kind === "event" ? selectedEvent : selectedRuleChannel).value = value;
    loadRule();
}

loadChannel();
loadRule();
watch(
    () => selectedChannelData.value,
    () => {
        if (!channelEditing.value) loadChannel();
    },
    { deep: true },
);
watch(
    () => selectedRuleData.value,
    () => {
        if (!ruleEditing.value) loadRule();
    },
    { deep: true },
);
watch(
    () => props.canManage,
    (allowed) => {
        if (!allowed) loadChannel();
    },
);
watch(
    [
        () => props.canManage,
        () => props.contextoOperativo.team_id,
        () => props.contextoOperativo.sucursal_id,
    ],
    loadRule,
);
watch(
    [
        () => props.contextoOperativo.team_id,
        () => props.contextoOperativo.sucursal_id,
    ],
    () => {
        revision++;
        loadChannel();
        consentForm.cancel();
        resetConsent();
        for (const form of [testForm, checkForm, smsTestForm, revokeForm]) {
            form.cancel();
            form.reset();
            form.clearErrors();
        }
        resetTestContent();
        confirm.close();
    },
);
watch(
    () => props.canManage,
    (allowed) => {
        revision++;
        if (!allowed) {
            consentForm.cancel();
            resetConsent();
            confirm.close();
        }
    },
);
watch(
    () => props.canGrantConsent,
    (allowed) => {
        revision++;
        if (!allowed) {
            consentForm.cancel();
            resetConsent();
            confirm.close();
        }
    },
);
const smsRecipientsSignature = computed(() =>
    JSON.stringify(props.smsTest?.authorized_recipients || []),
);
watch(
    () => [props.canTest, props.testRecipient, smsRecipientsSignature.value],
    ([allowed]) => {
        revision++;
        testForm.cancel();
        testForm.clearErrors();
        smsTestForm.cancel();
        smsTestForm.clearErrors();
        confirm.close();
        const recipients = props.smsTest?.authorized_recipients || [];
        if (
            !recipients.some(
                (item) => item.key === selectedSmsRecipientKey.value,
            )
        ) {
            selectedSmsRecipientKey.value = recipients[0]?.key || "";
        }
        if (!allowed) {
            checkForm.cancel();
            checkForm.clearErrors();
        }
    },
);

function saveChannel() {
    if (
        !contextReady.value ||
        !props.canManage ||
        !channelEditing.value ||
        channelForm.processing
    )
        return;
    const originalScope = scope();
    channelForm
        .transform((data) =>
            buildChannelSubmitPayload(selectedChannel.value, data),
        )
        .put(route("comunicaciones.channels.update"), {
            preserveScroll: true,
            onSuccess: () => {
                if (originalScope === scope() && props.canManage) loadChannel();
            },
            onError: focusErrors,
        });
}
function editChannel() {
    if (!contextReady.value || !props.canManage) return;
    loadChannel();
    channelEditing.value = props.canManage;
}
function cancelChannel() {
    if (confirmFormDiscard(channelForm)) loadChannel();
}
function toggleChannel() {
    if (
        !contextReady.value ||
        !props.canManage ||
        channelEditing.value ||
        !selectedChannelData.value ||
        !selectedChannelState.value ||
        channelForm.processing
    )
        return;
    const identity = scope() + selectedChannel.value;
    const enabled = !selectedChannelState.value.team_enabled;
    confirm.require({
        header: enabled ? "Activar canal" : "Desactivar canal",
        message: enabled
            ? "Se activará para este equipo. Las reglas y la configuración general conservan su estado."
            : "Los avisos pendientes se detendrán antes de salir. ¿Desactivar este canal?",
        acceptLabel: enabled ? "Activar canal" : "Desactivar canal",
        rejectLabel: "Cancelar",
        accept: () => {
            if (
                !contextReady.value ||
                !props.canManage ||
                channelForm.processing ||
                selectedChannelState.value?.team_enabled === enabled ||
                identity !== scope() + selectedChannel.value
            )
                return;
            channelForm
                .transform(() => ({
                    team_id: props.contextoOperativo.team_id,
                    channel: selectedChannel.value,
                    enabled,
                }))
                .patch(route("comunicaciones.channels.enabled"), {
                    preserveScroll: true,
                    onError: focusErrors,
                });
        },
    });
}
function goToTests() {
    router.get(route("comunicaciones.index"), {
        tab: "tests",
        channel: selectedChannel.value,
    });
}
function goToChannel(channel = "sms") {
    router.get(route("comunicaciones.index"), {
        tab: "channels",
        channel,
    });
}
watch(
    () => props.activeTab,
    (value) => {
        tab.value = value || "channels";
    },
);
onBeforeUnmount(() => {
    confirm.close();
    for (const form of [
        channelForm,
        ruleForm,
        consentForm,
        testForm,
        checkForm,
        smsTestForm,
        revokeForm,
    ])
        form.cancel();
});
function checkConnection() {
    if (
        !contextReady.value ||
        !props.canTest ||
        checkForm.processing ||
        smsTestForm.processing ||
        !canCheckChannelConnection(
            selectedChannel.value,
            selectedChannelData.value,
        )
    )
        return;
    checkForm.channel = selectedChannel.value;
    checkForm.post(route("comunicaciones.connection.check"), {
        preserveScroll: true,
        onError: focusErrors,
    });
}
function editRule() {
    if (!contextReady.value || !props.canManage) return;
    loadRule();
    ruleEditing.value = true;
}
function cancelRule() {
    if (confirmFormDiscard(ruleForm)) loadRule();
}
function saveRule() {
    if (
        !contextReady.value ||
        !props.canManage ||
        !ruleEditing.value ||
        ruleForm.processing
    )
        return;
    const originalScope = scope();
    ruleForm
        .transform((data) => data)
        .put(route("comunicaciones.rules.update"), {
            preserveScroll: true,
            onSuccess: () => {
                if (originalScope === scope() && props.canManage) loadRule();
            },
            onError: focusErrors,
        });
}
function toggleRule() {
    if (
        !contextReady.value ||
        !props.canManage ||
        ruleEditing.value ||
        !selectedRuleData.value ||
        ruleForm.processing
    )
        return;
    const original = scope() + selectedEvent.value + selectedRuleChannel.value;
    const enabled = !selectedRuleData.value.enabled;
    confirm.require({
        header: enabled ? "Activar regla" : "Desactivar regla",
        message: enabled
            ? "La regla preparará avisos cuando el canal esté listo, los envíos estén activos y el cliente haya dado su autorización."
            : "La regla dejará de preparar avisos. Los intentos ya realizados conservan su historial.",
        acceptLabel: enabled ? "Activar regla" : "Desactivar regla",
        rejectLabel: "Cancelar",
        accept: () => {
            if (
                !props.canManage ||
                !contextReady.value ||
                ruleForm.processing ||
                original !==
                    scope() + selectedEvent.value + selectedRuleChannel.value
            )
                return;
            ruleForm
                .transform(() => ({
                    team_id: props.contextoOperativo.team_id,
                    channel: selectedRuleChannel.value,
                    event_type: selectedEvent.value,
                    enabled,
                }))
                .patch(route("comunicaciones.rules.enabled"), {
                    preserveScroll: true,
                    onError: focusErrors,
                });
        },
    });
}
function createConsent() {
    if (
        !contextReady.value ||
        !props.canManage ||
        !props.canGrantConsent ||
        !confirmFormDiscard(consentForm)
    )
        return;
    resetConsent(props.consentClient);
    consentCreating.value = true;
}
function cancelConsent() {
    if (!consentForm.processing && confirmFormDiscard(consentForm))
        resetConsent();
}
function resetConsent(client = null) {
    consentForm.defaults(consentDefaults(client));
    consentForm.reset();
    consentForm.clearErrors();
    consentCreating.value = false;
}
function saveConsent() {
    if (
        !contextReady.value ||
        !props.canManage ||
        !props.canGrantConsent ||
        !consentCreating.value ||
        consentForm.processing
    )
        return;
    const clientId = consentForm.client?.id;
    if (!Number.isInteger(clientId) || clientId < 1) {
        consentForm.errors.cliente_id =
            "Selecciona un cliente autorizado de la sucursal actual.";
        focusErrors();
        return;
    }
    const originalScope = scope();
    consentForm.transform(({ client, ...data }) => ({
        ...data,
        cliente_id: client.id,
    }));
    consentForm.post(route("comunicaciones.consents.store", clientId), {
        preserveScroll: true,
        onSuccess: () => {
            if (originalScope !== scope() || !props.canManage) return;
            resetConsent();
        },
        onError: focusErrors,
    });
}
function revokeConsent(item) {
    if (
        !contextReady.value ||
        !props.canManage ||
        !props.canGrantConsent ||
        !item.can_revoke ||
        item.revoked_at ||
        revokeForm.processing
    )
        return;
    const originalScope = scope();
    confirm.require({
        header: "Revocar consentimiento",
        message:
            "Se retirará esta autorización y se cancelarán los envíos pendientes que la requieren.",
        acceptLabel: "Revocar consentimiento",
        rejectLabel: "Cancelar",
        accept: () => {
            if (
                !contextReady.value ||
                !props.canManage ||
                !props.canGrantConsent ||
                revokeForm.processing ||
                !props.consents.some(
                    (current) =>
                        current.id === item.id &&
                        current.cliente_id === item.cliente_id &&
                        current.can_revoke &&
                        !current.revoked_at,
                ) ||
                originalScope !== scope()
            )
                return;
            revokeForm.patch(
                route("comunicaciones.consents.revoke", [
                    item.cliente_id,
                    item.id,
                ]),
                { preserveScroll: true },
            );
        },
    });
}
function sendTest() {
    if (
        !contextReady.value ||
        !props.canTest ||
        !emailTestReady.value ||
        !testContentReady.value ||
        testForm.processing ||
        selectedChannel.value !== "email"
    )
        return;
    const originalScope = scope();
    const recipient = effectiveEmailRecipient.value;
    const sourceMode = testSourceMode.value;
    const templateId = sourceMode === "template" ? testTemplateId.value : null;
    const renderMode = testRenderMode.value;
    const selectedTemplate = templateId
        ? props.notificationTemplates.find((item) => item.id === templateId)
        : null;
    confirm.require({
        header: "Enviar prueba de correo",
        message: selectedTemplate
            ? `Se enviará un correo de prueba usando la plantilla «${selectedTemplate.name}» al destinatario autorizado, sin datos reales de clientes. No activa los avisos automáticos.`
            : "Se enviará un correo de prueba al destinatario autorizado, sin datos de clientes. No activa los avisos automáticos.",
        acceptLabel: "Enviar prueba",
        rejectLabel: "Cancelar",
        accept: () => {
            if (
                !contextReady.value ||
                !props.canTest ||
                !emailTestReady.value ||
                !testContentReady.value ||
                testForm.processing ||
                originalScope !== scope() ||
                recipient !== effectiveEmailRecipient.value ||
                selectedChannel.value !== "email" ||
                sourceMode !== testSourceMode.value ||
                templateId !==
                    (testSourceMode.value === "template"
                        ? testTemplateId.value
                        : null) ||
                renderMode !== testRenderMode.value
            )
                return;
            testForm.transform((data) => ({
                ...data,
                team_id: props.contextoOperativo.team_id,
                recipient,
                notification_template_id: templateId,
                render_mode: renderMode,
            }));
            testForm.post(route("comunicaciones.test"), {
                preserveScroll: true,
                onError: focusErrors,
            });
        },
    });
}
function runSmsTest(mode) {
    if (
        !contextReady.value ||
        !props.canTest ||
        selectedChannel.value !== "sms" ||
        smsTestForm.processing ||
        checkForm.processing ||
        !props.smsTest ||
        !testContentReady.value ||
        testPreviewState.value.exceedsSmsLimit
    )
        return;

    const teamId = props.contextoOperativo.team_id;
    const recipientKey = selectedSmsRecipientKey.value || null;
    const sourceMode = testSourceMode.value;
    const templateId = sourceMode === "template" ? testTemplateId.value : null;
    const renderMode = testRenderMode.value;
    const selectedTemplate = templateId
        ? props.notificationTemplates.find((item) => item.id === templateId)
        : null;

    if (mode === "simulated") {
        if (!props.smsTest.can_simulate) return;
        smsTestForm.mode = "simulated";
        smsTestForm
            .transform(() => ({
                team_id: teamId,
                mode: "simulated",
                recipient_key: null,
                notification_template_id: templateId,
                render_mode: renderMode,
            }))
            .post(route("comunicaciones.test.sms"), {
                preserveScroll: true,
                onError: focusErrors,
            });
        return;
    }

    if (mode !== "real" || !props.smsTest.can_send_real || !recipientKey) {
        return;
    }

    const recipient = (props.smsTest.authorized_recipients || []).find(
        (item) => item.key === recipientKey,
    );
    if (!recipient) return;

    const originalScope = scope();
    confirm.require({
        header: "Confirmar envío real de SMS",
        message: selectedTemplate
            ? `Se enviará un SMS real con la plantilla «${selectedTemplate.name}» al teléfono terminado en ${recipient.last4} (${recipient.label}). Esta prueba puede consumir saldo del servicio y no activa los avisos automáticos. ¿Deseas continuar?`
            : `Se enviará un SMS real al teléfono terminado en ${recipient.last4} (${recipient.label}). Esta prueba puede consumir saldo del servicio y no activa los avisos automáticos. ¿Deseas continuar?`,
        acceptLabel: "Sí, enviar SMS de prueba",
        rejectLabel: "Cancelar",
        accept: () => {
            if (
                !contextReady.value ||
                !props.canTest ||
                selectedChannel.value !== "sms" ||
                smsTestForm.processing ||
                checkForm.processing ||
                !props.smsTest?.can_send_real ||
                !testContentReady.value ||
                testPreviewState.value.exceedsSmsLimit ||
                originalScope !== scope() ||
                selectedSmsRecipientKey.value !== recipientKey ||
                sourceMode !== testSourceMode.value ||
                templateId !==
                    (testSourceMode.value === "template"
                        ? testTemplateId.value
                        : null) ||
                renderMode !== testRenderMode.value
            )
                return;
            smsTestForm.mode = "real";
            smsTestForm
                .transform(() => ({
                    team_id: props.contextoOperativo.team_id,
                    mode: "real",
                    recipient_key: recipientKey,
                    notification_template_id: templateId,
                    render_mode: renderMode,
                }))
                .post(route("comunicaciones.test.sms"), {
                    preserveScroll: true,
                    onError: focusErrors,
                });
        },
    });
}
function filterHistory() {
    const filters = Object.fromEntries(
        Object.entries(historyFilters.value).filter(
            ([, value]) => value != null && value !== "",
        ),
    );
    router.get(
        route("comunicaciones.index"),
        { ...filters, tab: "history" },
        { preserveScroll: true },
    );
}

function clearConsentFilter() {
    router.get(
        route("comunicaciones.index"),
        { tab: "consents" },
        { preserveScroll: true },
    );
}
</script>

<template>
    <CommunicationsLayout
        :active="tab"
        :canReadCommunications="true"
        :canReadTemplates="canReadNotifications"
    >
        <ConfirmDialog />
        <Message
            v-if="page.props.errors?.team_id"
            severity="error"
            :closable="false"
        >{{ page.props.errors.team_id }}</Message>
        <div v-if="contextReady" class="space-y-5">
            <Message v-if="!sendingEnabled" severity="info" :closable="false"
                >Los envíos a clientes están desactivados por ahora. Puedes
                preparar canales, reglas y autorizaciones sin enviar mensajes
                reales.</Message
            >
            <Message
                v-if="
                    notice &&
                    !(
                        tab === 'tests' &&
                        selectedChannel === 'sms' &&
                        currentSmsTestResult
                    )
                "
                :severity="noticeSeverity"
                :closable="false"
                >{{ notice }}</Message
            >
            <ChannelPanel
                v-if="tab === 'channels'"
                :channels="channels"
                :states="channelStates"
                :emailConfiguration="emailConfiguration"
                :selected="selectedChannel"
                :form="channelForm"
                :editing="channelEditing"
                :canManage="canManage"
                :canTest="canTest"
                @select="selectChannel"
                @edit="editChannel"
                @cancel="cancelChannel"
                @save="saveChannel"
                @toggle="toggleChannel"
                @test="goToTests"
            />
            <RulePanel
                v-if="tab === 'rules'"
                :catalog="catalog"
                :rules="rules"
                :form="ruleForm"
                :defaults="ruleDefaults"
                :templates="notificationTemplates"
                :selectedEvent="selectedEvent"
                :selectedChannel="selectedRuleChannel"
                :selectionRevision="ruleSelectionRevision"
                :editing="ruleEditing"
                :canManage="canManage"
                :canReadTemplates="canReadNotifications"
                @select="selectRule"
                @edit="editRule"
                @cancel="cancelRule"
                @save="saveRule"
                @toggle="toggleRule"
            />
            <ConsentPanel
                v-if="tab === 'consents'"
                :catalog="catalog"
                :consents="consents"
                :form="consentForm"
                :canManage="canManage"
                :canGrant="canGrantConsent"
                :creating="consentCreating"
                :filterClientId="filters.cliente_id"
                :filterClient="consentClient"
                @create="createConsent"
                @cancel="cancelConsent"
                @save="saveConsent"
                @revoke="revokeConsent"
                @clear-filter="clearConsentFilter"
            />
            <HistoryPanel
                v-if="tab === 'history'"
                :catalog="catalog"
                :deliveries="deliveries"
                :filters="historyFilters"
                :appliedFilters="filters"
                :canReadTemplates="canReadNotifications"
                @filter="filterHistory"
            />
            <TestPanel
                v-if="tab === 'tests'"
                :catalog="catalog"
                :selected="selectedChannel"
                :channels="channels"
                :states="channelStates"
                :rules="rules"
                :templates="notificationTemplates"
                :canManage="canManage"
                :canTest="canTest"
                :canReadTemplates="canReadNotifications"
                :form="testForm"
                :checkForm="checkForm"
                :smsTestForm="smsTestForm"
                :controlledTestsEnabled="controlledTestsEnabled"
                :testRecipient="testRecipient"
                :emailTest="emailTest"
                :smsTest="smsTest"
                :smsTestResult="currentSmsTestResult"
                :smsRecipientKey="selectedSmsRecipientKey"
                :sourceMode="testSourceMode"
                :templateId="testTemplateId"
                :renderMode="testRenderMode"
                :whatsappEventType="testWhatsappEventType"
                :previewIdentity="testPreviewIdentity"
                @select="selectChannel"
                @check="checkConnection"
                @send="sendTest"
                @update:smsRecipientKey="selectedSmsRecipientKey = $event"
                @update:sourceMode="updateTestSourceMode"
                @update:templateId="testTemplateId = $event"
                @update:renderMode="testRenderMode = $event"
                @update:whatsappEventType="testWhatsappEventType = $event"
                @previewState="testPreviewState = $event"
                @runSmsTest="runSmsTest"
                @goToChannels="goToChannel"
            />
        </div>
        <div v-else class="space-y-4" role="status">
            <p>Actualizando la información de Comunicaciones…</p>
            <Skeleton height="12rem" />
        </div>
    </CommunicationsLayout>
</template>
