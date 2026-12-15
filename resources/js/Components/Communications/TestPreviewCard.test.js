import { flushPromises, mount } from "@vue/test-utils";
import axios from "axios";
import PrimeVue from "primevue/config";
import { beforeEach, describe, expect, it, vi } from "vitest";
import TestPreviewCard from "./TestPreviewCard.vue";

vi.mock("axios", () => ({
    default: {
        post: vi.fn(),
        isCancel: vi.fn((err) => err?.name === "CanceledError"),
    },
}));

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = (name) => `/${name}`;
});

function mountCard(props = {}) {
    return mount(TestPreviewCard, {
        props: {
            channel: "email",
            sourceMode: "default",
            templateId: null,
            renderMode: "sample",
            eventType: "",
            identity: "1:1:email:0",
            initialPreview: null,
            ...props,
        },
        global: {
            plugins: [[PrimeVue, { unstyled: true }]],
        },
    });
}

describe("TestPreviewCard", () => {
    it("muestra initialPreview en modo fijo sin disparar petición de red innecesaria", async () => {
        const wrapper = mountCard({
            channel: "email",
            sourceMode: "default",
            initialPreview: {
                channel: "email",
                available: true,
                format: "text",
                subject: "Correo de prueba de Kronik",
                body: "Mensaje fijo",
                envelope: {
                    from_name: "Financiera QA",
                    reply_to: "hola@qa.test",
                },
                notice: "Aviso sintético",
            },
        });

        await flushPromises();
        expect(axios.post).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain("Correo de prueba de Kronik");
        expect(wrapper.text()).toContain("Financiera QA");
        expect(wrapper.text()).toContain("hola@qa.test");
        expect(wrapper.get('[data-testid="test-preview-text"]').text()).toBe(
            "Mensaje fijo",
        );
    });

    it("solicita vista previa HTML en iframe seguro al elegir plantilla activa y descarta respuestas tardías", async () => {
        let resolveFirst;
        let resolveSecond;
        axios.post
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveFirst = resolve;
                    }),
            )
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveSecond = resolve;
                    }),
            );

        const wrapper = mountCard({
            channel: "email",
            sourceMode: "template",
            templateId: 10,
            renderMode: "sample",
        });

        await wrapper.setProps({ templateId: 11 });

        resolveSecond({
            data: {
                channel: "email",
                available: true,
                format: "html",
                subject: "Asunto Nuevo",
                html: "<p>Contenido vigente</p>",
                template: { id: 11, name: "Plantilla V2", version_number: 2 },
                notice: "Datos ficticios",
            },
        });
        await flushPromises();

        // Respuesta tardía de la petición anterior debe descartarse
        resolveFirst({
            data: {
                channel: "email",
                available: true,
                format: "html",
                subject: "Asunto Tardío",
                html: "<p>Contenido viejo</p>",
                notice: "Viejo",
            },
        });
        await flushPromises();

        expect(wrapper.text()).toContain("Asunto Nuevo");
        expect(wrapper.text()).not.toContain("Asunto Tardío");
        const iframe = wrapper.get('[data-testid="test-preview-iframe"]');
        expect(iframe.attributes("sandbox")).toBe("");
        expect(iframe.attributes("referrerpolicy")).toBe("no-referrer");
        expect(iframe.attributes("srcdoc")).toContain("Contenido vigente");
    });

    it("alerta y emite exceedsSmsLimit cuando una plantilla SMS supera 2 segmentos", async () => {
        axios.post.mockResolvedValueOnce({
            data: {
                channel: "sms",
                available: true,
                format: "text",
                body: "Texto muy largo",
                measurement: {
                    encoding: "GSM-7",
                    units: 340,
                    segments: 3,
                    max_segments: 2,
                    exceeds_limit: true,
                },
                notice: "Aviso",
            },
        });

        const wrapper = mountCard({
            channel: "sms",
            sourceMode: "template",
            templateId: 5,
            renderMode: "sample",
        });

        await flushPromises();
        expect(wrapper.text()).toContain("3 segmentos estimados (máximo 2)");
        expect(wrapper.text()).toContain(
            "supera el máximo permitido de 2 segmentos SMS",
        );
        const emitted = wrapper.emitted("preview-state");
        expect(emitted.at(-1)[0].exceedsSmsLimit).toBe(true);

        // Cambiar initialPreview mientras está en modo plantilla no dispara otra petición de red
        expect(axios.post).toHaveBeenCalledTimes(1);
        await wrapper.setProps({
            initialPreview: {
                channel: "sms",
                available: true,
                format: "text",
                body: "Nuevo objeto de recarga parcial",
            },
        });
        await flushPromises();
        expect(axios.post).toHaveBeenCalledTimes(1);
    });

    it("muestra el mensaje español de límite de frecuencia cuando el servidor devuelve 429", async () => {
        axios.post.mockRejectedValueOnce({
            response: {
                status: 429,
                data: {
                    message:
                        "Demasiadas previsualizaciones seguidas. Espera un momento.",
                },
            },
        });

        const wrapper = mountCard({
            channel: "email",
            sourceMode: "template",
            templateId: 12,
        });

        await flushPromises();
        expect(wrapper.text()).toContain(
            "Demasiadas previsualizaciones seguidas. Espera un momento.",
        );
    });
});
