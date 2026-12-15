import { flushPromises, mount } from "@vue/test-utils";
import axios from "axios";
import PrimeVue from "primevue/config";
import { beforeEach, describe, expect, it, vi } from "vitest";
import SystemMailCatalogPanel from "./SystemMailCatalogPanel.vue";

vi.mock("axios", () => ({
    default: {
        get: vi.fn(),
        isCancel: vi.fn((err) => err?.name === "CanceledError"),
    },
}));

const mails = [
    {
        key: "invitacion",
        name: "Invitación de cuenta",
        category: "Acceso y seguridad",
        trigger: "Al invitar a un usuario nuevo",
        description: "Crea la contraseña inicial.",
        subject: "Te invitaron a Kronik",
        note: "Correo automático del sistema.",
    },
    {
        key: "recuperacion",
        name: "Recuperación de contraseña",
        category: "Acceso y seguridad",
        trigger: "Al solicitar restablecer contraseña",
        description: "Envía enlace temporal.",
        subject: "Restablece tu contraseña en Kronik",
        note: "Correo automático del sistema.",
    },
];

beforeEach(() => {
    vi.clearAllMocks();
    globalThis.route = (name, param) => `/${name}/${param}`;
});

describe("SystemMailCatalogPanel", () => {
    it("renderiza correos del sistema en modo solo lectura con conmutador HTML/Texto y descarta respuestas tardías", async () => {
        let resolveFirst;
        let resolveSecond;
        axios.get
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

        const wrapper = mount(SystemMailCatalogPanel, {
            props: {
                mails,
                selectedKey: "invitacion",
                identity: "1:1:true:invitacion",
            },
            global: { plugins: [[PrimeVue, { unstyled: true }]] },
        });

        expect(wrapper.text()).toContain("Solo lectura · Correo del sistema");
        expect(wrapper.findAll("form, input, textarea")).toHaveLength(0);

        await wrapper.setProps({
            selectedKey: "recuperacion",
            identity: "1:1:true:recuperacion",
        });

        resolveSecond({
            data: {
                key: "recuperacion",
                subject: "Restablece tu contraseña en Kronik",
                html: "<html><body>Recuperar acceso</body></html>",
                text: "Texto plano de recuperación",
                notice: "Datos ficticios",
            },
        });
        await flushPromises();

        resolveFirst({
            data: {
                key: "invitacion",
                subject: "Invitación tardía",
                html: "<html><body>Vieja</body></html>",
                text: "Viejo",
                notice: "Viejo",
            },
        });
        await flushPromises();

        expect(wrapper.text()).toContain("Restablece tu contraseña en Kronik");
        expect(wrapper.text()).not.toContain("Invitación tardía");
        const iframe = wrapper.get('[data-testid="system-mail-html-iframe"]');
        expect(iframe.attributes("sandbox")).toBe("");
        expect(iframe.attributes("srcdoc")).toContain("Recuperar acceso");

        const textBtn = wrapper
            .findAll("button")
            .find((b) => b.text() === "Texto plano");
        await textBtn.trigger("click");
        expect(
            wrapper.get('[data-testid="system-mail-text-preview"]').text(),
        ).toBe("Texto plano de recuperación");
    });
});
