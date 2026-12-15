import { mount } from "@vue/test-utils";
import PrimeVue from "primevue/config";
import { describe, expect, it } from "vitest";
import ChannelEmailFields from "./ChannelEmailFields.vue";

window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});

function render(props = {}) {
    return mount(ChannelEmailFields, {
        props: {
            fromName: "",
            replyTo: "",
            defaultFromName: "Financiera Aurora",
            errors: {},
            editing: false,
            ...props,
        },
        global: {
            plugins: [[PrimeVue, { unstyled: true }]],
        },
    });
}

describe("ChannelEmailFields", () => {
    it("muestra ambos campos opcionales en modo solo consulta con respaldo de empresa y sin jerga técnica", async () => {
        const wrapper = render();
        const fromNameInput = wrapper.get("#channel-from-name");
        const replyToInput = wrapper.get("#channel-reply-to");

        expect(fromNameInput.attributes("readonly")).toBeDefined();
        expect(replyToInput.attributes("readonly")).toBeDefined();
        expect(fromNameInput.attributes("placeholder")).toBe(
            "Financiera Aurora",
        );
        expect(fromNameInput.attributes("aria-describedby")).toBe(
            "channel-from-name-help",
        );
        expect(replyToInput.attributes("aria-describedby")).toBe(
            "channel-reply-to-help",
        );
        expect(wrapper.text()).toContain("Nombre visible del remitente");
        expect(wrapper.text()).toContain("Correo para respuestas");
        expect(wrapper.text()).toContain(
            "Si lo dejas vacío, se mostrará «Financiera Aurora».",
        );
        expect(wrapper.text()).not.toMatch(
            /SMTP|MAIL_FROM|SPF|DKIM|DMARC|entorno|responsable|técnic/i,
        );

        await fromNameInput.setValue("Mutación ignorada");
        await replyToInput.setValue("mutacion@gmail.com");
        expect(wrapper.emitted("update:fromName")).toBeUndefined();
        expect(wrapper.emitted("update:replyTo")).toBeUndefined();
    });

    it("emite actualizaciones en modo edición y muestra errores accesibles en español", async () => {
        const wrapper = render({
            editing: true,
            errors: {
                from_name:
                    "El nombre visible del remitente no puede contener saltos de línea ni caracteres de control.",
                reply_to:
                    "Indica un correo para respuestas válido o deja el campo vacío.",
            },
        });

        const fromNameInput = wrapper.get("#channel-from-name");
        const replyToInput = wrapper.get("#channel-reply-to");

        expect(fromNameInput.attributes("readonly")).toBeUndefined();
        expect(replyToInput.attributes("readonly")).toBeUndefined();
        expect(fromNameInput.attributes("aria-describedby")).toBe(
            "channel-from-name-error channel-from-name-help",
        );
        expect(replyToInput.attributes("aria-describedby")).toBe(
            "channel-reply-to-error channel-reply-to-help",
        );
        expect(wrapper.get("#channel-from-name-error").attributes("role")).toBe(
            "alert",
        );
        expect(wrapper.get("#channel-reply-to-error").attributes("role")).toBe(
            "alert",
        );

        await fromNameInput.setValue("Cobranza Aurora");
        await replyToInput.setValue("atencion@gmail.com");

        expect(wrapper.emitted("update:fromName")?.at(-1)).toEqual([
            "Cobranza Aurora",
        ]);
        expect(wrapper.emitted("update:replyTo")?.at(-1)).toEqual([
            "atencion@gmail.com",
        ]);
        expect(wrapper.text()).toContain(
            "El nombre visible del remitente no puede contener saltos de línea ni caracteres de control.",
        );
        expect(wrapper.text()).toContain(
            "Indica un correo para respuestas válido o deja el campo vacío.",
        );
    });
});
