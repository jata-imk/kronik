import { router } from "@inertiajs/vue3";
import { mount } from "@vue/test-utils";
import PrimeVue from "primevue/config";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import { reactive } from "vue";
window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});
import {
    forgetUnsavedChanges,
    hasUnsavedChanges,
} from "@/Utils/unsavedChanges";
import AutoComplete from "primevue/autocomplete";
import Index from "./Index.vue";

const state = vi.hoisted(() => ({
    sent: vi.fn(),
    cancelled: vi.fn(),
    require: vi.fn(),
    close: vi.fn(),
    pageErrors: {},
}));
vi.mock("primevue/useconfirm", () => ({
    useConfirm: () => ({ require: state.require, close: state.close }),
}));
vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    router: { get: vi.fn() },
    usePage: () => ({ props: { errors: state.pageErrors } }),
    useForm: (data) => {
        let defaults = { ...data };
        let transform = (value) => value;
        const form = reactive({ ...data, errors: {}, processing: false });
        const payload = () =>
            Object.fromEntries(
                Object.keys(defaults).map((key) => [key, form[key]]),
            );
        Object.assign(form, {
            cancel: state.cancelled,
            clearErrors: () => {
                form.errors = {};
            },
            defaults: (value) => {
                defaults = value ? { ...value } : payload();
            },
            reset: (...keys) =>
                Object.assign(
                    form,
                    keys.length
                        ? Object.fromEntries(
                              keys.map((key) => [key, defaults[key]]),
                          )
                        : defaults,
                ),
            transform: (callback) => {
                transform = callback;
                return form;
            },
            put: (url, options) =>
                state.sent(url, transform(payload()), options),
            post: (url, options) =>
                state.sent(url, transform(payload()), options),
            patch: (url, options) =>
                state.sent(url, transform(payload()), options),
        });
        Object.defineProperty(form, "isDirty", {
            get: () =>
                Object.keys(defaults).some(
                    (key) => form[key] !== defaults[key],
                ),
        });
        return form;
    },
}));

const wrappers = [];
beforeEach(() => {
    forgetUnsavedChanges();
    vi.clearAllMocks();
    state.pageErrors = {};
    vi.spyOn(window, "confirm").mockReturnValue(true);
    vi.stubGlobal("route", (name) => name);
});
afterEach(() => {
    for (const wrapper of wrappers.splice(0)) {
        wrapper.unmount();
    }
    vi.restoreAllMocks();
});
function render(changes = {}) {
    const wrapper = mount(Index, {
        props: {
            channels: [
                {
                    id: 1,
                    channel: "sms",
                    provider: "labsmobile",
                    enabled: false,
                    eligibility: "testing",
                    has_secret: true,
                },
            ],
            channelStates: ["email", "sms", "whatsapp"].map((channel) => ({
                channel,
                label:
                    channel === "email"
                        ? "Correo"
                        : channel === "sms"
                          ? "SMS"
                          : "WhatsApp",
                status: "Conexión pendiente",
                blockers: [
                    "Los envíos a clientes están desactivados en el sistema.",
                ],
                severity: "secondary",
                team_enabled: false,
            })),
            capabilities: {},
            rules: [],
            consents: [],
            deliveries: { data: [] },
            filters: {},
            ruleDefaults: {
                leadDays: 3,
                maxLeadDays: 30,
                timezone: "America/Mexico_City",
                windowStart: "09:00",
                windowEnd: "20:00",
                dailyLimit: 1,
                maxDailyLimit: 5,
            },
            emailConfiguration: {
                configured: false,
                service: false,
                sender: false,
                default_from_name: "Financiera Kronik",
            },
            smsConfiguration: {
                configured: true,
                credentials: true,
                sender: true,
                sending_enabled: false,
            },
            smsTest: {
                message:
                    "Kronik: mensaje de prueba SMS. No contiene datos de clientes.",
                segments: 1,
                max_segments: 2,
                real_mode_enabled: false,
                can_simulate: true,
                simulate_blockers: [],
                can_send_real: false,
                real_blockers: [
                    "Las pruebas reales de SMS están desactivadas en el sistema.",
                ],
                channel_setup_required: false,
                real_max_attempts: 5,
                real_attempts_used: 0,
                real_attempts_remaining: 5,
                window_minutes: 60,
                authorized_recipients: [],
            },
            canManage: true,
            canTest: true,
            sendingEnabled: false,
            controlledTestsEnabled: false,
            contextoOperativo: { team_id: 1, sucursal_id: 1 },
            ...changes,
        },
        global: {
            plugins: [[PrimeVue, { unstyled: true }]],
            mocks: { route: (name) => name },
            stubs: {
                CommunicationsLayout: {
                    template:
                        "<main class='communications-layout'><slot /></main>",
                },
                ConfirmDialog: true,
            },
        },
    });
    wrappers.push(wrapper);
    return wrapper;
}

it("consulta primero y conserva captura y errores cuando se cancela cambiar canal", async () => {
    const wrapper = render();
    expect(
        wrapper
            .find('[role="combobox"][aria-label="Aprobación de uso"]')
            .exists(),
    ).toBe(true);
    expect(wrapper.find("input").attributes("readonly")).toBeDefined();
    wrapper.vm.selectChannel("whatsapp");
    wrapper.vm.editChannel();
    wrapper.vm.channelForm.secret = "SYNTHETIC-UNSAVED";
    wrapper.vm.channelForm.errors.secret = "Revisa la conexión";
    expect(hasUnsavedChanges()).toBe(true);
    window.confirm.mockReturnValue(false);
    wrapper.vm.selectChannel("sms");
    expect(wrapper.vm.selectedChannel).toBe("whatsapp");
    expect(wrapper.vm.channelForm.secret).toBe("SYNTHETIC-UNSAVED");
    expect(wrapper.vm.channelForm.errors.secret).toBe("Revisa la conexión");
    expect(state.sent).not.toHaveBeenCalled();
    await wrapper.setProps({
        contextoOperativo: { team_id: 2, sucursal_id: 1 },
    });
    expect(wrapper.vm.channelForm.secret).toBe("");
    expect(wrapper.vm.channelEditing).toBe(false);
    expect(hasUnsavedChanges()).toBe(false);
});

it("registrar consentimiento exige elegir un cliente y conserva un error legible sin construir una ruta inválida", async () => {
    const wrapper = render({ activeTab: "consents", canGrantConsent: true });
    wrapper.vm.createConsent();
    await wrapper.vm.$nextTick();
    await wrapper.get("#consent-client").setValue("Nombre sin seleccionar");
    wrapper.vm.saveConsent();
    expect(state.sent).not.toHaveBeenCalled();
    expect(wrapper.vm.consentForm.errors.cliente_id).toBe(
        "Selecciona un cliente autorizado de la sucursal actual.",
    );
});

it("conserva el cliente visible y el destino del reintento después de una validación", async () => {
    const clientA = { id: 41, label: "Cliente A" };
    const clientB = { id: 42, label: "Cliente B" };
    vi.stubGlobal("route", (name, clientId) =>
        name === "comunicaciones.consents.store"
            ? `/consentimientos/${clientId}`
            : name,
    );
    const wrapper = render({
        activeTab: "consents",
        canGrantConsent: true,
        filters: { cliente_id: clientA.id },
        consentClient: clientA,
    });
    wrapper.vm.createConsent();
    await wrapper.vm.$nextTick();
    const input = wrapper.get("#consent-client").element;
    expect(input.value).toBe(clientA.label);
    wrapper.getComponent(AutoComplete).vm.$emit("update:modelValue", clientB);
    await wrapper.get("form").trigger("submit");
    const [url, body, { onError }] = state.sent.mock.lastCall;
    expect(url).toBe("/consentimientos/42");
    expect(body).toHaveProperty("cliente_id", clientB.id);
    expect(body).not.toHaveProperty("client");

    wrapper.vm.consentForm.errors.source =
        "Indica dónde se obtuvo la autorización.";
    onError();
    await wrapper.setProps({ consentClient: { ...clientA } });
    expect(wrapper.text()).toContain("Indica dónde se obtuvo la autorización.");
    expect(input.value).toBe(clientB.label);
    await wrapper.get("form").trigger("submit");
    expect(state.sent).toHaveBeenCalledTimes(2);
    expect(state.sent.mock.lastCall.slice(0, 2)).toEqual([url, body]);
});

it("descartar un consentimiento borra evidencia y errores al registrar otro cliente", async () => {
    const wrapper = render({
        activeTab: "consents",
        canGrantConsent: true,
        consentClient: { id: 41, label: "Cliente A" },
    });
    wrapper.vm.createConsent();
    wrapper.vm.consentForm.evidence_reference = "evidencia de A";
    wrapper.vm.consentForm.source = "origen de A";
    wrapper.vm.consentForm.errors.source = "Revisa el origen";
    wrapper.vm.cancelConsent();
    await wrapper.setProps({ consentClient: { id: 42, label: "Cliente B" } });
    wrapper.vm.createConsent();
    await wrapper.vm.$nextTick();
    expect(wrapper.get("#consent-client").element.value).toBe("Cliente B");
    expect(wrapper.get("#consent-evidence").element.value).toBe("");
    expect(wrapper.get("#consent-source").element.value).toBe(
        "documento firmado",
    );
    expect(wrapper.vm.consentForm.errors).toEqual({});
});

it("consultar una regla antigua no completa horario ni límites ausentes con valores actuales", () => {
    const wrapper = render({
        activeTab: "rules",
        rules: [
            {
                id: 1,
                event_type: "payment_received",
                channel: "email",
                enabled: false,
            },
        ],
    });
    expect(wrapper.vm.ruleForm.timezone).toBe("");
    expect(wrapper.vm.ruleForm.window_start).toBe("");
    expect(wrapper.vm.ruleForm.daily_limit).toBeNull();
    expect(wrapper.text()).toContain("sin registro");
});

it("guardar una regla acepta una zona IANA escrita y deja su estado al servidor", async () => {
    const wrapper = render({ activeTab: "rules" });
    wrapper.vm.editRule();
    await wrapper.vm.$nextTick();
    const input = wrapper.get("input#rule-zone");
    await input.setValue("");
    for (const char of "America/Ojinaga") {
        await input.setValue(input.element.value + char);
    }
    wrapper.vm.saveRule();
    expect(state.sent.mock.lastCall[0]).toBe("comunicaciones.rules.update");
    expect(state.sent.mock.lastCall[1]).toHaveProperty(
        "timezone",
        "America/Ojinaga",
    );
    expect(state.sent.mock.lastCall[1]).not.toHaveProperty("enabled");
});

it("consulta una regla Meta histórica con el estado original ausente", () => {
    const wrapper = render({
        activeTab: "rules",
        rules: [
            {
                id: 12,
                event_type: "payment_received",
                channel: "whatsapp",
                external_template_status: null,
                external_template_locale: null,
            },
        ],
    });
    wrapper.vm.selectRule("channel", "whatsapp");
    expect(wrapper.vm.ruleForm.external_template_status).toBeNull();
    expect(wrapper.vm.ruleForm.external_template_locale).toBe("");
    expect(wrapper.vm.ruleForm.body).toBe("");
});

it("Correo muestra nombre visible y correo para respuestas opcionales, sin campo remitente ni jerga técnica", async () => {
    const wrapper = render({
        channels: [
            {
                id: 2,
                channel: "email",
                provider: "smtp",
                from_name: "",
                reply_to: "",
                enabled: false,
                eligibility: "testing",
                eligibility_reference: "",
                has_secret: false,
            },
        ],
    });

    expect(wrapper.find("#channel-sender").exists()).toBe(false);
    expect(wrapper.find("#channel-from-name").exists()).toBe(true);
    expect(wrapper.find("#channel-reply-to").exists()).toBe(true);
    expect(wrapper.text()).not.toContain("Correo remitente");
    expect(wrapper.get('[data-testid="email-environment"]').text()).toContain(
        "fuera de esta pantalla",
    );
    expect(wrapper.get('[data-testid="email-environment"]').text()).not.toMatch(
        /responsable|entorno|técnic|SMTP|MAIL_FROM/i,
    );

    wrapper.vm.editChannel();
    await wrapper.vm.$nextTick();
    await wrapper.get("#channel-from-name").setValue("Cobranza Aurora");
    await wrapper.get("#channel-reply-to").setValue("atencion@gmail.com");
    wrapper.vm.saveChannel();

    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.channels.update",
        {
            channel: "email",
            from_name: "Cobranza Aurora",
            reply_to: "atencion@gmail.com",
            eligibility: "testing",
            eligibility_reference: "",
        },
        expect.any(Object),
    );
});

it("SMS guarda solo decisiones operativas y no se habilita al guardar", async () => {
    const wrapper = render();
    wrapper.vm.selectChannel("sms");
    wrapper.vm.editChannel();
    await wrapper.vm.$nextTick();
    wrapper.vm.saveChannel();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.channels.update",
        {
            channel: "sms",
            eligibility: "testing",
            eligibility_reference: "",
        },
        expect.any(Object),
    );
    expect(wrapper.find("textarea").exists()).toBe(false);
    expect(wrapper.text()).toContain(
        "La conexión y el remitente de SMS se configuran fuera de esta pantalla.",
    );
    expect(wrapper.text()).not.toMatch(/responsable|entorno|técnic/i);
});

it("consulta no ejecuta configuración, consentimiento ni prueba mediante Enter o manejadores", async () => {
    const wrapper = render({ canManage: false, canTest: false });
    await wrapper.get("form").trigger("submit");
    wrapper.vm.saveRule();
    wrapper.vm.checkConnection();
    wrapper.vm.saveConsent();
    wrapper.vm.sendTest();
    wrapper.vm.runSmsTest("simulated");
    wrapper.vm.runSmsTest("real");
    wrapper.vm.revokeConsent({ id: 4 });
    wrapper.vm.toggleChannel();
    expect(state.sent).not.toHaveBeenCalled();
    expect(state.require).not.toHaveBeenCalled();
    expect(wrapper.text()).not.toContain("Configurar canal");
});

it("la autorización cambiada se explica al lector sin ofrecer revocación", () => {
    const wrapper = render({
        activeTab: "consents",
        canManage: false,
        canTest: false,
        consents: [
            {
                id: 1,
                cliente_id: 2,
                channel: "email",
                purpose: "operational",
                effective_status: "contact_changed",
            },
        ],
    });
    expect(wrapper.text()).toContain(
        "Contacto cambiado; requiere nueva autorización",
    );
    expect(wrapper.text()).not.toContain("Vigente");
    expect(wrapper.text()).not.toContain("Revocar");
    expect(wrapper.find("form").exists()).toBe(false);
});

it("una recarga parcial sin permiso de cliente retira la revocación aunque conserve la fila", async () => {
    const consent = {
        id: 1,
        cliente_id: 50,
        channel: "email",
        purpose: "operational",
        effective_status: "current",
        can_revoke: true,
    };
    const wrapper = render({
        activeTab: "consents",
        canGrantConsent: true,
        consents: [consent],
    });
    expect(wrapper.text()).toContain("Revocar");
    wrapper.vm.revokeConsent(consent);
    const pending = state.require.mock.lastCall[0];
    await wrapper.setProps({ canGrantConsent: false });
    expect(wrapper.text()).not.toContain("Revocar");
    state.require.mockClear();
    wrapper.vm.revokeConsent(consent);
    pending.accept();
    expect(state.require).not.toHaveBeenCalled();
    expect(state.sent).not.toHaveBeenCalled();
});

it("una validación conserva la edición en una recarga parcial y retirarle permiso la limpia", async () => {
    const wrapper = render();
    wrapper.vm.selectChannel("sms");
    wrapper.vm.editChannel();
    wrapper.vm.channelForm.errors.eligibility = "Revisa la aprobación";
    await wrapper.setProps({ channels: [{ ...wrapper.props("channels")[0] }] });
    expect(wrapper.vm.channelForm.errors.eligibility).toBe(
        "Revisa la aprobación",
    );
    await wrapper.setProps({ canManage: false, canTest: false });
    expect(wrapper.vm.channelEditing).toBe(false);
    expect(wrapper.vm.channelForm.errors).toEqual({});
    wrapper.vm.saveChannel();
    expect(state.sent).not.toHaveBeenCalled();
});

it("las reglas conservan errores al cancelar selección y se limpian al cambiar contexto", async () => {
    const rule = {
        id: 4,
        event_type: "payment_received",
        channel: "email",
        enabled: true,
        timezone: "America/Mexico_City",
        window_start: "09:00",
        window_end: "20:00",
        daily_limit: 1,
    };
    const wrapper = render({ activeTab: "rules", rules: [rule] });
    wrapper.vm.editRule();
    wrapper.vm.ruleForm.window_end = "08:00";
    wrapper.vm.ruleForm.errors.window_end =
        "El fin debe ser posterior al inicio";
    await wrapper.setProps({ rules: [{ ...rule }] });
    window.confirm.mockReturnValue(false);
    wrapper.vm.selectRule("event", "upcoming_due");
    expect(wrapper.vm.selectedEvent).toBe("payment_received");
    expect(wrapper.vm.ruleForm.window_end).toBe("08:00");
    expect(wrapper.vm.ruleForm.errors.window_end).toContain("posterior");
    wrapper.vm.selectRule("channel", "sms");
    expect(wrapper.vm.selectedRuleChannel).toBe("email");
    expect(wrapper.vm.ruleForm.window_end).toBe("08:00");
    await wrapper.setProps({
        contextoOperativo: { team_id: 2, sucursal_id: 1 },
    });
    expect(wrapper.vm.ruleEditing).toBe(false);
    expect(wrapper.vm.ruleForm.window_end).toBe("20:00");
    expect(wrapper.vm.ruleForm.errors).toEqual({});
});

it("desactivar una regla sin versión activa es una acción confirmada independiente de guardar", () => {
    const wrapper = render({
        activeTab: "rules",
        rules: [
            {
                id: 4,
                event_type: "payment_received",
                channel: "email",
                enabled: true,
                notification_template_id: 8,
                notification_template: {
                    name: "Aviso retirado",
                    active_version: null,
                },
            },
        ],
    });
    expect(wrapper.text()).toContain("Aviso retirado");
    wrapper.vm.toggleRule();
    expect(state.sent).not.toHaveBeenCalled();
    state.require.mock.calls.at(-1)[0].accept();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.rules.enabled",
        {
            team_id: 1,
            channel: "email",
            event_type: "payment_received",
            enabled: false,
        },
        expect.any(Object),
    );
});

it("descarta confirmaciones y respuestas tardías incluso al volver al contexto original", async () => {
    const wrapper = render({ filters: { channel: "sms" } });
    wrapper.vm.toggleChannel();
    const stale = state.require.mock.calls.at(-1)[0];
    wrapper.vm.editChannel();
    wrapper.vm.saveChannel();
    const response = state.sent.mock.calls.at(-1)[2];
    await wrapper.setProps({
        contextoOperativo: { team_id: 2, sucursal_id: 1 },
    });
    await wrapper.setProps({
        contextoOperativo: { team_id: 1, sucursal_id: 1 },
    });
    wrapper.vm.editChannel();
    wrapper.vm.channelForm.eligibility_reference = "Captura nueva";
    state.sent.mockClear();
    stale.accept();
    response.onSuccess();
    expect(state.sent).not.toHaveBeenCalled();
    expect(wrapper.vm.channelForm.eligibility_reference).toBe("Captura nueva");
    expect(wrapper.vm.channelEditing).toBe(true);
});

it("el botón y la confirmación usan el estado actualizado en una recarga parcial", async () => {
    const status = {
        channel: "sms",
        label: "SMS",
        configured: true,
        approved: true,
        team_enabled: true,
        blockers: [],
    };
    const wrapper = render({
        filters: { channel: "sms" },
        channels: [{ channel: "sms", enabled: true }],
        channelStates: [status],
    });
    await wrapper.setProps({
        channelStates: [{ ...status, team_enabled: false }],
    });
    const button = wrapper
        .findAll("button")
        .find((item) => item.text() === "Activar canal en este equipo");
    await button.trigger("click");
    const configuration = state.require.mock.lastCall[0];
    expect(configuration.header).toBe("Activar canal");
    configuration.accept();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.channels.enabled",
        { team_id: 1, channel: "sms", enabled: true },
        expect.any(Object),
    );
});

it("muestra el rechazo por equipo desactualizado aunque el equipo actual no tenga reglas", () => {
    state.pageErrors = {
        team_id:
            "Cambió el equipo activo. Recarga la página antes de cambiar el estado.",
    };
    const wrapper = render({ activeTab: "rules", rules: [] });
    expect(wrapper.text()).toContain(state.pageErrors.team_id);
});

it("oculta datos y bloquea manejadores si una recarga trae contexto distinto sin los datos nuevos", async () => {
    const wrapper = render({ dataContext: { team_id: 1, sucursal_id: 1 } });
    await wrapper.setProps({
        contextoOperativo: { team_id: 2, sucursal_id: 1 },
    });
    expect(wrapper.text()).toContain("Actualizando la información");
    expect(wrapper.text()).not.toContain("Conexión pendiente");
    wrapper.vm.editChannel();
    wrapper.vm.saveChannel();
    wrapper.vm.checkConnection();
    expect(state.sent).not.toHaveBeenCalled();
});

it.each([undefined, "", null])(
    "inicializa filtros numéricos ausentes como null (%s)",
    (value) => {
        const wrapper = render({
            activeTab: "history",
            filters: { cliente_id: value, credito_id: value },
        });
        expect(wrapper.vm.historyFilters.cliente_id).toBeNull();
        expect(wrapper.vm.historyFilters.credito_id).toBeNull();
    },
);

it("conserva filtros numéricos explícitos como números", () => {
    const wrapper = render({
        activeTab: "history",
        filters: { cliente_id: "7", credito_id: "12" },
    });
    expect(wrapper.vm.historyFilters.cliente_id).toBe(7);
    expect(wrapper.vm.historyFilters.credito_id).toBe(12);
    wrapper.vm.historyFilters.credito_id = null;
    wrapper.vm.historyFilters.from = "2026-12-04";
    wrapper.vm.filterHistory();
    expect(router.get).toHaveBeenCalledWith(
        "comunicaciones.index",
        { tab: "history", cliente_id: 7, from: "2026-12-04" },
        { preserveScroll: true },
    );
});

it("Pruebas SMS separa conexión, simulación sin costo y envío real con confirmación explícita y descarte tardío", async () => {
    const smsTestReady = {
        message:
            "Kronik: mensaje de prueba SMS. No contiene datos de clientes.",
        segments: 1,
        max_segments: 2,
        real_mode_enabled: true,
        can_simulate: true,
        simulate_blockers: [],
        can_send_real: true,
        real_blockers: [],
        channel_setup_required: false,
        real_max_attempts: 5,
        real_attempts_used: 0,
        real_attempts_remaining: 5,
        window_minutes: 60,
        authorized_recipients: [
            { key: "1111111111111111", label: "•••• 5678", last4: "5678" },
        ],
    };
    const wrapper = render({
        activeTab: "tests",
        filters: { channel: "sms" },
        smsTest: smsTestReady,
    });
    expect(wrapper.text()).toContain("sin enviar mensajes");
    expect(wrapper.text()).toContain("Simular envío");
    expect(wrapper.text()).toContain("Enviar SMS a mi teléfono de prueba");

    wrapper.vm.sendTest();
    expect(state.require).not.toHaveBeenCalled();

    wrapper.vm.checkConnection();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.connection.check",
        { channel: "sms" },
        expect.any(Object),
    );

    wrapper.vm.runSmsTest("simulated");
    expect(state.sent).toHaveBeenLastCalledWith(
        "comunicaciones.test.sms",
        {
            team_id: 1,
            mode: "simulated",
            recipient_key: null,
            notification_template_id: null,
            render_mode: "sample",
        },
        expect.any(Object),
    );

    // Una recarga parcial que retira canTest oculta el resultado previo y bloquea checkConnection si smsTestForm procesa.
    await wrapper.setProps({
        smsTestResult: {
            mode: "real",
            status: "accepted",
            correlation_id: "0123456789abcdef0123",
            recipient_mask: "•••• 5678",
            recipient_last4: "5678",
            segments: 1,
            team_id: 1,
        },
    });
    expect(wrapper.find('[data-testid="sms-test-result"]').exists()).toBe(true);
    await wrapper.setProps({ canTest: false });
    expect(wrapper.find('[data-testid="sms-test-result"]').exists()).toBe(
        false,
    );
    await wrapper.setProps({ canTest: true });

    state.sent.mockClear();
    wrapper.vm.smsTestForm.processing = true;
    wrapper.vm.checkConnection();
    expect(state.sent).not.toHaveBeenCalled();
    wrapper.vm.smsTestForm.processing = false;

    // Validación sobre el mismo listado conserva errores tras recarga parcial de smsTest.
    wrapper.vm.smsTestForm.errors.mode =
        "Se alcanzó el límite de intentos reales.";
    await wrapper.setProps({ smsTest: { ...smsTestReady } });
    expect(wrapper.text()).toContain(
        "Se alcanzó el límite de intentos reales.",
    );

    // Envío real exige confirmación explícita y descarta si cambia la lista autorizada.
    state.sent.mockClear();
    wrapper.vm.runSmsTest("real");
    expect(state.sent).not.toHaveBeenCalled();
    const staleConfirm = state.require.mock.lastCall[0];
    expect(staleConfirm.message).toContain("5678");
    expect(staleConfirm.message).toContain("consumir saldo");

    await wrapper.setProps({
        smsTest: {
            ...smsTestReady,
            authorized_recipients: [
                { key: "2222222222222222", label: "•••• 4321", last4: "4321" },
            ],
        },
    });
    staleConfirm.accept();
    expect(state.sent).not.toHaveBeenCalled();

    wrapper.vm.runSmsTest("real");
    state.require.mock.lastCall[0].accept();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.test.sms",
        {
            team_id: 1,
            mode: "real",
            recipient_key: "2222222222222222",
            notification_template_id: null,
            render_mode: "sample",
        },
        expect.any(Object),
    );
});

it("usa el destinatario autorizado al actualizar permisos y descarta una confirmación anterior", async () => {
    const wrapper = render({
        activeTab: "tests",
        canTest: false,
        sendingEnabled: false,
        controlledTestsEnabled: true,
        channels: [
            { channel: "email", enabled: true, eligibility: "approved" },
        ],
        channelStates: [{ channel: "email", configured: true, blockers: [] }],
    });
    expect(wrapper.find("#test-recipient").exists()).toBe(false);
    await wrapper.setProps({
        canTest: true,
        testRecipient: "primero@example.test",
    });
    expect(wrapper.get("#test-recipient").element.value).toBe(
        "primero@example.test",
    );
    wrapper.vm.sendTest();
    const oldConfirmation = state.require.mock.lastCall[0];

    await wrapper.setProps({ testRecipient: "vigente@example.test" });
    oldConfirmation.accept();
    expect(state.sent).not.toHaveBeenCalled();
    expect(wrapper.get("#test-recipient").element.value).toBe(
        "vigente@example.test",
    );
    wrapper.vm.sendTest();
    state.require.mock.lastCall[0].accept();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.test",
        {
            team_id: 1,
            channel: "email",
            recipient: "vigente@example.test",
            notification_template_id: null,
            render_mode: "sample",
        },
        expect.any(Object),
    );
});

it("muestra lista agrupada de eventos y oculta limpiar plantilla en solo consulta", async () => {
    const wrapper = render({
        activeTab: "rules",
        notificationTemplates: [
            {
                id: 5,
                name: "Aviso pago",
                channel: "email",
                event_type: "payment_received",
                active_version: { number: 1 },
            },
        ],
        rules: [
            {
                event_type: "payment_received",
                channel: "email",
                enabled: false,
                notification_template_id: 5,
                notification_template: { id: 5, name: "Aviso pago" },
                window_start: "09:00:00",
                window_end: "20:00:00",
                daily_limit: 1,
                timezone: "America/Mexico_City",
            },
        ],
    });
    const eventsList = wrapper.get('ul[aria-label="Eventos de comunicación"]');
    expect(eventsList.text()).toContain("Pago recibido");
    expect(eventsList.text()).toContain("Crédito desembolsado");
    expect(eventsList.text()).toContain("Crédito liquidado");
    expect(wrapper.get('[data-testid="rule-summary"]').text()).toContain(
        "Aviso pago",
    );
    expect(wrapper.get('[data-testid="rule-summary"]').text()).toContain(
        "09:00–20:00",
    );
    expect(
        wrapper
            .find(
                '[aria-label="Plantilla compartida"] ~ [data-pc-section="clearicon"]',
            )
            .exists(),
    ).toBe(false);
    const select = wrapper
        .findAllComponents({ name: "Select" })
        .find((c) => c.props("inputId") === "rule-template");
    expect(select?.props("showClear")).toBe(false);
    wrapper.vm.editRule();
    await wrapper.vm.$nextTick();
    expect(select?.props("showClear")).toBe(true);
});

it("Correo exige conexión lista para activarse y, una vez activo, ofrece editar y desactivar sin duplicar team_id", async () => {
    const emailWaitingService = {
        channel: "email",
        label: "Correo",
        configured: false,
        approved: true,
        team_enabled: false,
        environment_enabled: false,
        ready: false,
        current_step: "connection",
        status: "Conexión pendiente",
        headline: "Falta conectar el servicio de correo",
        summary: "Falta conectar el servicio de correo.",
        blockers: ["Falta conectar el servicio de correo."],
    };
    const emailReadyToEnable = {
        ...emailWaitingService,
        configured: true,
        current_step: "team",
        status: "Desactivado en este equipo",
        headline: "Listo para activar en este equipo",
        summary:
            "Activa el canal para que este equipo pueda utilizarlo en sus reglas.",
        blockers: ["El canal está desactivado en este equipo."],
    };
    const emailChannel = {
        id: 2,
        channel: "email",
        provider: "smtp",
        from_name: "Financiera Aurora",
        reply_to: "atencion@gmail.com",
        eligibility: "approved",
        eligibility_reference: "ACTA-1",
        enabled: false,
    };
    const wrapper = render({
        filters: { channel: "email" },
        channels: [emailChannel],
        channelStates: [emailWaitingService],
    });
    expect(wrapper.find(".k-canal-accion").exists()).toBe(false);

    await wrapper.setProps({
        channelStates: [emailReadyToEnable],
    });
    const activateButton = wrapper
        .findAll("button")
        .find((item) => item.text() === "Activar canal en este equipo");
    expect(activateButton).toBeDefined();
    await activateButton.trigger("click");
    state.require.mock.lastCall[0].accept();
    expect(state.sent).toHaveBeenCalledWith(
        "comunicaciones.channels.enabled",
        { team_id: 1, channel: "email", enabled: true },
        expect.any(Object),
    );

    await wrapper.setProps({
        channels: [{ ...emailChannel, enabled: true }],
        channelStates: [
            {
                ...emailReadyToEnable,
                team_enabled: true,
                current_step: "delivery",
            },
        ],
    });
    expect(wrapper.find(".k-canal-accion").exists()).toBe(false);
    expect(wrapper.text()).toContain("Editar configuración");
    expect(wrapper.text()).toContain("Desactivar canal");

    const teamError =
        "Cambió el equipo activo. Recarga la página antes de cambiar el estado.";
    wrapper.vm.channelForm.errors.team_id = teamError;
    await wrapper.vm.$nextTick();
    expect(wrapper.text()).not.toContain(teamError);

    state.pageErrors = { team_id: teamError };
    const withPageError = render({
        filters: { channel: "email" },
        channels: [{ ...emailChannel, enabled: true }],
        channelStates: [
            {
                ...emailReadyToEnable,
                team_enabled: true,
                current_step: "delivery",
            },
        ],
    });
    withPageError.vm.channelForm.errors.team_id = teamError;
    await withPageError.vm.$nextTick();
    expect(withPageError.text().split(teamError).length - 1).toBe(1);
});

it("ninguna pestaña operativa muestra menciones de roles, jerga de entorno ni el enlace a GitHub", () => {
    const scenarios = [
        { canManage: false, canTest: false, channel: "sms" },
        { canManage: true, canTest: true, channel: "sms" },
        { canManage: true, canTest: true, channel: "email" },
        { canManage: true, canTest: true, channel: "whatsapp" },
    ];
    for (const scenario of scenarios) {
        for (const activeTab of [
            "channels",
            "rules",
            "consents",
            "history",
            "tests",
        ]) {
            const wrapper = render({
                activeTab,
                canManage: scenario.canManage,
                canTest: scenario.canTest,
                filters: { channel: scenario.channel },
                deliveries: {
                    data: [
                        {
                            id: 1,
                            cliente_id: 2,
                            credito_id: 3,
                            channel: scenario.channel,
                            event_type: "payment_received",
                            status: "cancelled",
                            reason: "sending_disabled",
                        },
                    ],
                },
            });
            expect(wrapper.text()).not.toMatch(
                /responsable|entorno|técnic|sintétic|IANA|siguiente tarea|APP_ENV|webhook|HTTP|E\.164|whitelist/i,
            );
            expect(wrapper.html()).not.toContain(
                "preparar-comunicaciones-vps.md",
            );
        }
    }
});
