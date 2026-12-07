import { mount } from "@vue/test-utils";
import PrimeVue from "primevue/config";
import { describe, expect, it } from "vitest";
import ChannelStepper from "./ChannelStepper.vue";

window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});

function makeState(overrides = {}) {
    return {
        channel: "sms",
        label: "SMS",
        configured: false,
        approved: false,
        team_enabled: false,
        environment_enabled: false,
        ready: false,
        current_step: "connection",
        status: "Conexión pendiente",
        headline: "Falta conectar el servicio SMS",
        summary:
            "Falta conectar el servicio de mensajes SMS. Falta configurar un remitente válido para los mensajes SMS.",
        steps: [
            {
                key: "connection",
                title: "Conexión",
                icon: "pi pi-link",
                status: "blocked",
                current: true,
                detail: "Falta conexión y remitente",
            },
            {
                key: "approval",
                title: "Aprobación",
                icon: "pi pi-verified",
                status: "pending",
                current: false,
                detail: "Falta aprobación",
            },
            {
                key: "team",
                title: "Activación",
                icon: "pi pi-power-off",
                status: "pending",
                current: false,
                detail: "Desactivado en este equipo",
            },
            {
                key: "delivery",
                title: "Envíos",
                icon: "pi pi-send",
                status: "pending",
                current: false,
                detail: "Envíos desactivados",
            },
        ],
        blockers: [
            "Falta conectar el servicio de mensajes SMS.",
            "Falta configurar un remitente válido para los mensajes SMS.",
            "Falta aprobar el uso de este canal.",
            "El canal está desactivado en este equipo.",
            "Los envíos a clientes están desactivados en el sistema.",
        ],
        ...overrides,
    };
}

function render(props = {}) {
    return mount(ChannelStepper, {
        props: {
            state: makeState(),
            editing: false,
            canManage: true,
            canTest: true,
            canEnable: false,
            canCheck: false,
            processing: false,
            ...props,
        },
        global: {
            plugins: [[PrimeVue, { unstyled: true }]],
        },
    });
}

describe("ChannelStepper", () => {
    it("usa semántica de progreso con cuatro pasos, un solo paso actual y textos sin jerga ni roles", () => {
        const wrapper = render();
        expect(wrapper.get("ol").attributes("aria-label")).toBe(
            "Pasos de preparación para SMS",
        );
        const pasos = wrapper.findAll("li.k-canal-paso");
        expect(pasos).toHaveLength(4);
        const actuales = wrapper.findAll('[aria-current="step"]');
        expect(actuales).toHaveLength(1);
        expect(actuales[0].text()).toContain("Paso 1 de 4:");
        expect(actuales[0].text()).toContain("En espera");
        expect(actuales[0].text()).toContain("paso actual");
        expect(wrapper.get(".k-canal-estado").text()).toBe(
            "Falta conectar el servicio SMS",
        );
        expect(wrapper.text()).not.toMatch(
            /responsable|entorno|técnic|LabsMobile|SMTP|IANA/i,
        );
    });

    it("despliega y oculta la lista vertical en móvil con un control accesible", async () => {
        const wrapper = render();
        const toggle = wrapper.get(".k-canal-toggle");
        expect(toggle.attributes("aria-expanded")).toBe("false");
        expect(toggle.attributes("aria-controls")).toBe(
            wrapper.get("ol").attributes("id"),
        );
        expect(toggle.text()).toContain("Ver los 4 pasos");
        await toggle.trigger("click");
        expect(toggle.attributes("aria-expanded")).toBe("true");
        expect(wrapper.get("nav").attributes("data-expandido")).toBe("true");
        expect(toggle.text()).toContain("Ocultar pasos");
    });

    it("ofrece una sola acción clara según el paso actual", async () => {
        const connectionSms = render();
        const editBtn = connectionSms.get(".k-canal-accion button");
        expect(editBtn.text()).toBe("Configurar canal");
        await editBtn.trigger("click");
        expect(connectionSms.emitted("edit")).toHaveLength(1);

        const smsApprovedPendingConnection = render({
            state: makeState({ approved: true }),
        });
        expect(
            smsApprovedPendingConnection.find(".k-canal-accion").exists(),
        ).toBe(false);

        const teamStep = render({
            canEnable: true,
            state: makeState({
                configured: true,
                approved: true,
                current_step: "team",
                headline: "Listo para activar en este equipo",
                steps: makeState().steps.map((step) =>
                    step.key === "connection" || step.key === "approval"
                        ? { ...step, status: "completed", current: false }
                        : step.key === "team"
                          ? { ...step, status: "current", current: true }
                          : step,
                ),
            }),
        });
        const enableBtn = teamStep.get(".k-canal-accion button");
        expect(enableBtn.text()).toBe("Activar canal en este equipo");
        await enableBtn.trigger("click");
        expect(teamStep.emitted("toggle")).toHaveLength(1);

        const deliveryBlockedWithCheck = render({
            canCheck: true,
            state: makeState({
                configured: true,
                approved: true,
                team_enabled: true,
                current_step: "delivery",
                headline: "Envíos desactivados en el sistema",
            }),
        });
        const checkBtn = deliveryBlockedWithCheck.get(".k-canal-accion button");
        expect(checkBtn.text()).toBe("Comprobar conexión");
        await checkBtn.trigger("click");
        expect(deliveryBlockedWithCheck.emitted("test")).toHaveLength(1);

        const readyState = render({
            state: makeState({
                configured: true,
                approved: true,
                team_enabled: true,
                environment_enabled: true,
                ready: true,
                current_step: "delivery",
                headline: "Canal listo para enviar avisos",
            }),
        });
        const testBtn = readyState.get(".k-canal-accion button");
        expect(testBtn.text()).toBe("Ir a Pruebas");
        await testBtn.trigger("click");
        expect(readyState.emitted("test")).toHaveLength(1);
    });

    it("omite acciones de escritura en solo consulta y durante edición", () => {
        const readonly = render({ canManage: false, canTest: false });
        expect(readonly.find(".k-canal-accion").exists()).toBe(false);
        expect(readonly.text()).toContain(
            "Solo tienes permiso de consulta para la configuración de este canal.",
        );
        expect(readonly.text()).not.toMatch(/responsable/i);

        const editing = render({ editing: true });
        expect(editing.find(".k-canal-accion").exists()).toBe(false);
    });

    it("permite activar Correo cuando falta servicio pero ya tiene remitente y aprobación, y omite CTA si ya está activo", async () => {
        const emailWaitingService = makeState({
            channel: "email",
            label: "Correo",
            configured: false,
            approved: true,
            team_enabled: false,
            current_step: "connection",
            headline: "Falta conectar el servicio de correo",
        });

        const canActivate = render({
            state: emailWaitingService,
            hasSender: true,
            canEnable: true,
        });
        const activateBtn = canActivate.get(".k-canal-accion button");
        expect(activateBtn.text()).toBe("Activar canal en este equipo");
        await activateBtn.trigger("click");
        expect(canActivate.emitted("toggle")).toHaveLength(1);

        const alreadyEnabled = render({
            state: { ...emailWaitingService, team_enabled: true },
            hasSender: true,
            canEnable: false,
        });
        expect(alreadyEnabled.find(".k-canal-accion").exists()).toBe(false);

        const missingSender = render({
            state: emailWaitingService,
            hasSender: false,
            canEnable: false,
        });
        expect(missingSender.get(".k-canal-accion button").text()).toBe(
            "Configurar canal",
        );
    });

    it("cubre pasos de aprobación, rechazo, activación sin registro, envíos sin comprobación y respaldo sin steps", () => {
        const approvalStep = render({
            state: makeState({
                configured: true,
                approved: false,
                current_step: "approval",
                steps: makeState().steps.map((step) =>
                    step.key === "connection"
                        ? { ...step, status: "completed", current: false }
                        : step.key === "approval"
                          ? {
                                ...step,
                                status: "blocked",
                                current: true,
                                detail: "Uso rechazado",
                            }
                          : step,
                ),
            }),
        });
        expect(approvalStep.get(".k-canal-accion button").text()).toBe(
            "Configurar canal",
        );

        const teamWithoutRecord = render({
            canEnable: false,
            state: makeState({
                configured: true,
                approved: true,
                team_enabled: false,
                current_step: "team",
            }),
        });
        expect(teamWithoutRecord.get(".k-canal-accion button").text()).toBe(
            "Configurar canal",
        );

        const deliveryNoCheck = render({
            canCheck: false,
            state: makeState({
                configured: true,
                approved: true,
                team_enabled: true,
                current_step: "delivery",
            }),
        });
        expect(deliveryNoCheck.find(".k-canal-accion").exists()).toBe(false);

        const readyNoTest = render({
            canTest: false,
            state: makeState({
                configured: true,
                approved: true,
                team_enabled: true,
                environment_enabled: true,
                ready: true,
                current_step: "delivery",
            }),
        });
        expect(readyNoTest.find(".k-canal-accion").exists()).toBe(false);

        const fallback = render({
            state: {
                channel: "email",
                label: "Correo",
                configured: false,
                approved: false,
                team_enabled: false,
                environment_enabled: false,
            },
        });
        expect(fallback.findAll("li.k-canal-paso")).toHaveLength(4);
    });
});
