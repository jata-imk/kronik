import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import RulePanel from "./RulePanel.vue";
import {
    DEFAULT_CHANNELS,
    DEFAULT_EVENTS,
    DEFAULT_PURPOSES,
} from "./communicationCatalogDefaults";

const globalConfig = {
    mocks: {
        route: (name, params) => `${name}:${JSON.stringify(params ?? {})}`,
    },
    stubs: {
        Link: { props: ["href"], template: '<a :href="href"><slot /></a>' },
        Button: {
            props: ["label", "disabled", "loading"],
            emits: ["click"],
            template:
                '<button type="button" :disabled="disabled || loading" @click="$emit(\'click\')">{{ label }}<slot /></button>',
        },
        Tag: { props: ["value"], template: "<span>{{ value }}</span>" },
        Message: { template: "<div><slot /></div>" },
        Select: {
            props: ["modelValue", "disabled", "inputId", "options"],
            emits: ["update:modelValue"],
            template:
                '<input :id="inputId" :value="modelValue" :disabled="disabled" @input="$emit(\'update:modelValue\', $event.target.value)" />',
        },
        InputNumber: {
            props: ["modelValue", "disabled", "inputId"],
            emits: ["update:modelValue"],
            template:
                '<input :id="inputId" type="number" :value="modelValue" :disabled="disabled" @input="$emit(\'update:modelValue\', Number($event.target.value))" />',
        },
        InputMask: {
            props: ["modelValue", "readonly", "id"],
            emits: ["update:modelValue"],
            template:
                '<input :id="id" :value="modelValue" :readonly="readonly" @input="$emit(\'update:modelValue\', $event.target.value)" />',
        },
        InputText: {
            props: ["modelValue", "readonly", "id"],
            emits: ["update:modelValue"],
            template:
                '<input :id="id" :value="modelValue" :readonly="readonly" @input="$emit(\'update:modelValue\', $event.target.value)" />',
        },
        Fieldset: {
            props: ["legend"],
            template:
                "<fieldset><legend>{{ legend }}</legend><slot /></fieldset>",
        },
        Textarea: {
            props: ["modelValue", "readonly"],
            emits: ["update:modelValue"],
            template:
                '<textarea :value="modelValue" :readonly="readonly" @input="$emit(\'update:modelValue\', $event.target.value)" />',
        },
    },
};

function render(overrides = {}, mountOptions = {}) {
    return mount(RulePanel, {
        ...mountOptions,
        props: {
            catalog: {
                channels: DEFAULT_CHANNELS,
                events: DEFAULT_EVENTS,
                purposes: DEFAULT_PURPOSES,
            },
            rules: [
                {
                    id: 1,
                    event_type: "payment_received",
                    channel: "email",
                    enabled: true,
                    timezone: "America/Mexico_City",
                    window_start: "09:00:00",
                    window_end: "20:00:00",
                    daily_limit: 1,
                    notification_template_id: 10,
                    notification_template: { name: "Pago Correo" },
                },
                {
                    id: 2,
                    event_type: "credit_disbursed",
                    channel: "sms",
                    enabled: false,
                    timezone: "America/Mexico_City",
                    window_start: "09:00:00",
                    window_end: "19:00:00",
                    daily_limit: 2,
                    notification_template_id: 11,
                    notification_template: { name: "Desembolso SMS" },
                },
            ],
            form: {
                notification_template_id: 10,
                lead_days: 3,
                timezone: "America/Mexico_City",
                window_start: "09:00",
                window_end: "20:00",
                daily_limit: 1,
                body: "Hola {nombre}, desembolso de {monto} el {fecha_desembolso}.",
                external_template_name: "desembolso_wa",
                external_template_locale: "es_MX",
                external_template_status: "draft",
                errors: {},
                processing: false,
            },
            defaults: {
                leadDays: 3,
                maxLeadDays: 30,
                timezone: "America/Mexico_City",
                windowStart: "09:00",
                windowEnd: "20:00",
                dailyLimit: 1,
                maxDailyLimit: 5,
            },
            templates: [],
            selectedEvent: "payment_received",
            selectedChannel: "email",
            selectionRevision: 0,
            editing: false,
            canManage: true,
            canReadTemplates: true,
            ...overrides,
        },
        global: globalConfig,
    });
}

describe("RulePanel", () => {
    it("agrupa los 4 eventos con estado por canal visible de un vistazo y emite selección de evento y sub-pestaña de canal", async () => {
        const wrapper = render();

        const eventButtons = wrapper.findAll(
            'ul[aria-label="Eventos de comunicación"] button',
        );
        expect(eventButtons).toHaveLength(4);
        expect(wrapper.text()).toContain("Pago recibido");
        expect(wrapper.text()).toContain("Próximo vencimiento");
        expect(wrapper.text()).toContain("Crédito desembolsado");
        expect(wrapper.text()).toContain("Crédito liquidado");

        // Pago recibido tiene Correo activo y SMS/WhatsApp sin regla
        expect(wrapper.get("#rule-event-payment_received").text()).toContain(
            "Correo: Activa",
        );
        expect(wrapper.get("#rule-event-payment_received").text()).toContain(
            "SMS: Sin regla",
        );
        expect(wrapper.get("#rule-event-credit_disbursed").text()).toContain(
            "SMS: Desactivada",
        );

        // Clic en otro evento emite select("event", ...)
        await wrapper.get("#rule-event-credit_disbursed").trigger("click");
        expect(wrapper.emitted("select")?.[0]).toEqual([
            "event",
            "credit_disbursed",
        ]);

        // Sub-pestañas por canal Correo | SMS | WhatsApp
        const channelTabs = wrapper.findAll(
            '[role="tablist"][aria-label^="Canales para"] [role="tab"]',
        );
        expect(channelTabs).toHaveLength(3);
        await wrapper.get("#rule-channel-tab-whatsapp").trigger("click");
        expect(wrapper.emitted("select")?.[1]).toEqual(["channel", "whatsapp"]);
    });

    it("soporta navegación por teclado en sub-pestañas de canal sin activar antes de Enter", async () => {
        const wrapper = render({}, { attachTo: document.body });
        const focusSpy = vi.spyOn(HTMLElement.prototype, "focus");

        await wrapper
            .get("#rule-channel-tab-email")
            .trigger("keydown", { key: "ArrowRight" });
        await wrapper.vm.$nextTick();
        expect(wrapper.emitted("select")).toBeUndefined();

        await wrapper
            .get("#rule-channel-tab-sms")
            .trigger("keydown", { key: "Enter" });
        expect(wrapper.emitted("select")?.[0]).toEqual(["channel", "sms"]);
        expect(focusSpy).toHaveBeenCalled();
        focusSpy.mockRestore();
        wrapper.unmount();
    });

    it("muestra anticipación solo en próximo vencimiento y alterna Editor | Vista previa en WhatsApp con monto y consumo aproximado", async () => {
        const dueWrapper = render({
            selectedEvent: "upcoming_due",
            selectedChannel: "email",
            editing: true,
        });
        expect(dueWrapper.find("#rule-days").exists()).toBe(true);

        const waWrapper = render({
            selectedEvent: "credit_disbursed",
            selectedChannel: "whatsapp",
            editing: true,
        });
        expect(waWrapper.find("#rule-days").exists()).toBe(false);
        expect(waWrapper.text()).toContain("{monto}");
        expect(waWrapper.text()).toContain("{fecha_desembolso}");
        expect(waWrapper.text()).toContain("~8–14 caracteres");

        // Alternar a Vista previa en WhatsApp
        expect(
            waWrapper.get("#rule-meta-tab-editor").attributes("aria-selected"),
        ).toBe("true");
        await waWrapper.get("#rule-meta-tab-preview").trigger("click");
        expect(
            waWrapper.get("#rule-meta-tab-preview").attributes("aria-selected"),
        ).toBe("true");
        expect(waWrapper.get('[data-testid="rule-meta-preview"]').text()).toBe(
            "Hola María, desembolso de $1,500.00 el 30/11/2026.",
        );

        // Un error de validación en body devuelve automáticamente al Editor
        await waWrapper.setProps({
            form: {
                ...waWrapper.props("form"),
                errors: { body: "Revisa el contenido." },
            },
        });
        expect(
            waWrapper.get("#rule-meta-tab-editor").attributes("aria-selected"),
        ).toBe("true");
    });

    it("respeta solo consulta sin controles de escritura ni jerga técnica", () => {
        const wrapper = render({
            canManage: false,
            selectedEvent: "credit_settled",
            selectedChannel: "email",
        });

        expect(wrapper.text()).toContain(
            "Solo tienes permiso de consulta para esta regla.",
        );
        expect(wrapper.text()).not.toContain("Preparar regla");
        expect(wrapper.text()).not.toContain("Configurar regla");
        expect(wrapper.text()).not.toContain("Activar regla");
        expect(wrapper.text()).not.toMatch(
            /SMTP|LABSMOBILE|webhook|cron|entorno/i,
        );
    });
});
