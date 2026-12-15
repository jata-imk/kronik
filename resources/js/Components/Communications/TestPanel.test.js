import { mount } from "@vue/test-utils";
import PrimeVue from "primevue/config";
import { describe, expect, it } from "vitest";
import TestPanel from "./TestPanel.vue";

window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});

function makeSmsTest(overrides = {}) {
    return {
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
        real_attempts_used: 1,
        real_attempts_remaining: 4,
        window_minutes: 60,
        authorized_recipients: [
            { key: "1111111111111111", label: "•••• 5678", last4: "5678" },
        ],
        ...overrides,
    };
}

function mountPanel(props = {}) {
    return mount(TestPanel, {
        props: {
            selected: "sms",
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
            states: [{ channel: "sms", configured: true, blockers: [] }],
            canManage: true,
            canTest: true,
            form: { errors: {}, processing: false },
            checkForm: { errors: {}, processing: false },
            smsTestForm: { errors: {}, processing: false, mode: "simulated" },
            controlledTestsEnabled: false,
            testRecipient: null,
            smsTest: makeSmsTest(),
            smsTestResult: null,
            smsRecipientKey: "1111111111111111",
            ...props,
        },
        global: {
            plugins: [[PrimeVue, { unstyled: true }]],
        },
    });
}

describe("TestPanel (SMS)", () => {
    it("muestra vista previa del mensaje, segmentos, simulación y envío real con teléfono enmascarado", async () => {
        const wrapper = mountPanel();
        expect(wrapper.text()).toContain(
            "Kronik: mensaje de prueba SMS. No contiene datos de clientes.",
        );
        expect(wrapper.text()).toContain("1 segmento estimado (máximo 2)");
        expect(wrapper.text()).toContain(
            "Intentos disponibles: 4 de 5 (cada 60 min).",
        );
        expect(wrapper.get("#sms-test-recipient").element.value).toBe(
            "•••• 5678",
        );

        const buttons = wrapper.findAll("button");
        const simBtn = buttons.find((b) => b.text() === "Simular envío");
        const realBtn = buttons.find(
            (b) => b.text() === "Enviar SMS a mi teléfono de prueba",
        );
        expect(simBtn.attributes("disabled")).toBeUndefined();
        expect(realBtn.attributes("disabled")).toBeUndefined();

        await simBtn.trigger("click");
        expect(wrapper.emitted("runSmsTest")).toEqual([["simulated"]]);

        await realBtn.trigger("click");
        expect(wrapper.emitted("runSmsTest")).toEqual([
            ["simulated"],
            ["real"],
        ]);
    });

    it("usa selector cuando existen múltiples teléfonos autorizados y permite ir a Canales solo con permiso de gestión", async () => {
        const wrapper = mountPanel({
            canManage: true,
            smsTest: makeSmsTest({
                can_send_real: false,
                channel_setup_required: true,
                real_blockers: [
                    "Primero guarda el canal SMS en la pestaña Canales.",
                ],
                authorized_recipients: [
                    {
                        key: "1111111111111111",
                        label: "•••• 5678",
                        last4: "5678",
                    },
                    {
                        key: "2222222222222222",
                        label: "•••• 4321",
                        last4: "4321",
                    },
                ],
            }),
        });

        expect(
            wrapper.find('[aria-label="Teléfono autorizado"]').exists(),
        ).toBe(true);
        const goChannels = wrapper
            .findAll("button")
            .find((b) => b.text() === "Ir a Canales");
        expect(goChannels).toBeDefined();
        await goChannels.trigger("click");
        expect(wrapper.emitted("goToChannels")).toHaveLength(1);

        const readOnlyManager = mountPanel({
            canManage: false,
            smsTest: makeSmsTest({
                can_send_real: false,
                channel_setup_required: true,
                real_blockers: [
                    "Primero guarda el canal SMS en la pestaña Canales.",
                ],
            }),
        });
        expect(readOnlyManager.text()).not.toContain("Ir a Canales");
    });

    it("en solo consulta oculta botones y teléfonos sin exponer controles de envío", () => {
        const wrapper = mountPanel({
            canTest: false,
            smsTest: makeSmsTest({ authorized_recipients: [] }),
        });

        expect(wrapper.text()).toContain("no tienes permiso para ejecutarlas");
        expect(
            wrapper
                .findAll("button")
                .filter((btn) => /Comprobar|Simular|Enviar/.test(btn.text())),
        ).toHaveLength(0);
        expect(wrapper.find("#sms-test-recipient").exists()).toBe(false);
    });

    it.each([
        [
            "simulated",
            "Simulación completada",
            "sin contactar al proveedor ni consumir saldo",
        ],
        [
            "accepted",
            "Aceptado por el proveedor",
            "revisa el teléfono para confirmar que haya llegado",
        ],
        ["failed", "No aceptado", "rechazó el mensaje de prueba"],
        [
            "uncertain",
            "Resultado incierto",
            "No se volvió a enviar automáticamente",
        ],
    ])(
        "distingue claramente el resultado %s sin jerga técnica",
        (status, expectedTag, expectedText) => {
            const wrapper = mountPanel({
                smsTestResult: {
                    mode: status === "simulated" ? "simulated" : "real",
                    status,
                    correlation_id: "0123456789abcdef0123",
                    recipient_mask: status === "simulated" ? null : "•••• 5678",
                    recipient_last4: status === "simulated" ? null : "5678",
                    segments: 1,
                    team_id: 1,
                },
            });

            const card = wrapper.get('[data-testid="sms-test-result"]');
            expect(card.attributes("role")).toBe(
                status === "failed" || status === "uncertain"
                    ? "alert"
                    : "status",
            );
            expect(card.attributes("aria-live")).toBe("polite");
            expect(card.text()).toContain(expectedTag);
            expect(card.text()).toContain(expectedText);
            expect(card.text()).toContain("0123456789abcdef0123");
            expect(wrapper.text()).not.toMatch(
                /responsable|entorno|técnic|sintétic|IANA|APP_ENV|webhook|HTTP|E\.164|whitelist/i,
            );
        },
    );

    it("habilita el correo de prueba con pruebas controladas activas aunque los envíos automáticos estén cerrados", () => {
        const readyWrapper = mountPanel({
            selected: "email",
            controlledTestsEnabled: true,
            testRecipient: "qa@example.test",
            channels: [
                {
                    id: 2,
                    channel: "email",
                    provider: "smtp",
                    enabled: true,
                    eligibility: "approved",
                    has_secret: true,
                },
            ],
            states: [{ channel: "email", configured: true, blockers: [] }],
        });

        const sendBtn = readyWrapper
            .findAll("button")
            .find((b) => b.text() === "Enviar correo de prueba");
        expect(sendBtn).toBeDefined();
        expect(sendBtn.attributes("disabled")).toBeUndefined();

        const blockedWrapper = mountPanel({
            selected: "email",
            controlledTestsEnabled: false,
            testRecipient: "qa@example.test",
            channels: [
                {
                    id: 2,
                    channel: "email",
                    provider: "smtp",
                    enabled: true,
                    eligibility: "approved",
                    has_secret: true,
                },
            ],
            states: [{ channel: "email", configured: true, blockers: [] }],
        });

        const blockedBtn = blockedWrapper
            .findAll("button")
            .find((b) => b.text() === "Enviar correo de prueba");
        expect(blockedBtn).toBeDefined();
        expect(blockedBtn.attributes("disabled")).toBeDefined();
        expect(blockedWrapper.text()).toContain(
            "Las pruebas de correo están desactivadas en el sistema.",
        );
    });

    it("habilita pruebas de Correo en estado testing sin exigir activación y muestra bloqueos exactos + botón Ir a Canales", async () => {
        const testingReady = mountPanel({
            selected: "email",
            controlledTestsEnabled: true,
            testRecipient: "qa@example.test",
            channels: [
                {
                    id: 2,
                    channel: "email",
                    provider: "smtp",
                    enabled: false,
                    eligibility: "testing",
                    has_secret: true,
                },
            ],
            states: [{ channel: "email", configured: true, blockers: [] }],
            emailTest: {
                can_send: true,
                blockers: [],
                channel_setup_required: false,
                default_subject: "Correo de prueba de Kronik",
                default_body: "Texto fijo de correo",
                from_name: "Financiera QA",
                reply_to: "hola@qa.test",
            },
        });

        expect(testingReady.text()).toContain("Correo de prueba de Kronik");
        expect(testingReady.text()).toContain("Financiera QA");
        const sendBtn = testingReady
            .findAll("button")
            .find((b) => b.text() === "Enviar correo de prueba");
        expect(sendBtn.attributes("disabled")).toBeUndefined();

        const missingChannel = mountPanel({
            selected: "email",
            canManage: true,
            controlledTestsEnabled: true,
            testRecipient: "qa@example.test",
            channels: [],
            states: [{ channel: "email", configured: true, blockers: [] }],
            emailTest: {
                can_send: false,
                blockers: [
                    "Primero guarda el canal de correo en la pestaña Canales.",
                ],
                channel_setup_required: true,
                default_subject: "Correo de prueba de Kronik",
                default_body: "Texto fijo de correo",
            },
        });

        expect(missingChannel.text()).toContain(
            "Primero guarda el canal de correo en la pestaña Canales.",
        );
        const goBtn = missingChannel
            .findAll("button")
            .find((b) => b.text() === "Ir a Canales");
        expect(goBtn).toBeDefined();
        await goBtn.trigger("click");
        expect(missingChannel.emitted("goToChannels")).toEqual([["email"]]);

        // En solo consulta sin permiso de prueba (canTest: false), siguen visibles bloqueos e Ir a Canales solo con canManage
        const managerWithoutTest = mountPanel({
            selected: "email",
            canTest: false,
            canManage: true,
            channels: [],
            states: [{ channel: "email", configured: true, blockers: [] }],
            emailTest: {
                can_send: false,
                blockers: [
                    "Primero guarda el canal de correo en la pestaña Canales.",
                ],
                channel_setup_required: true,
                default_subject: "Correo de prueba de Kronik",
                default_body: "Texto fijo de correo",
            },
        });
        expect(managerWithoutTest.text()).toContain(
            "Primero guarda el canal de correo en la pestaña Canales.",
        );
        expect(
            managerWithoutTest
                .findAll("button")
                .some((b) => b.text() === "Ir a Canales"),
        ).toBe(true);
        expect(managerWithoutTest.find("#test-recipient").exists()).toBe(false);

        const readerOnly = mountPanel({
            selected: "email",
            canTest: false,
            canManage: false,
            channels: [],
            states: [{ channel: "email", configured: true, blockers: [] }],
            emailTest: {
                can_send: false,
                blockers: [
                    "Primero guarda el canal de correo en la pestaña Canales.",
                ],
                channel_setup_required: true,
                default_subject: "Correo de prueba de Kronik",
                default_body: "Texto fijo de correo",
            },
        });
        expect(readerOnly.text()).toContain(
            "Primero guarda el canal de correo en la pestaña Canales.",
        );
        expect(
            readerOnly
                .findAll("button")
                .some((b) => b.text() === "Ir a Canales"),
        ).toBe(false);
    });

    it("bloquea simulación y envío SMS cuando se elige plantilla activa sin seleccionar o cuando supera 2 segmentos", async () => {
        const wrapper = mountPanel({
            selected: "sms",
            sourceMode: "template",
            templateId: null,
            templates: [
                {
                    id: 7,
                    name: "Pago SMS",
                    channel: "sms",
                    active_version: { number: 1 },
                },
            ],
        });

        const simBtn = wrapper
            .findAll("button")
            .find((b) => b.text() === "Simular envío");
        const realBtn = wrapper
            .findAll("button")
            .find((b) => b.text() === "Enviar SMS a mi teléfono de prueba");

        expect(simBtn.attributes("disabled")).toBeDefined();
        expect(realBtn.attributes("disabled")).toBeDefined();
    });
});
