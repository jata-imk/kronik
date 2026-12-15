import { flushPromises, mount } from "@vue/test-utils";
import axios from "axios";
import { reactive } from "vue";
import { afterEach, expect, test, vi } from "vitest";
import Captura from "./Captura.vue";

vi.mock("axios", () => ({ default: { post: vi.fn() } }));
vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    useForm: (fields) => {
        const form = reactive({
            ...fields,
            errors: {},
            clearErrors: () => {},
            cancel: () => {},
            data: () => Object.fromEntries(Object.keys(fields).map((name) => [name, form[name]])),
        });
        return form;
    },
}));

afterEach(() => vi.unstubAllGlobals());

test("descarta una respuesta de coincidencias si cambió el contacto", async () => {
    vi.stubGlobal("route", (name) => name);
    let completar;
    axios.post.mockReturnValueOnce(new Promise((resolve) => {
        completar = resolve;
    }));

    const wrapper = mount(Captura, {
        props: { modo: "capturas", contexto: [1, 1], puedeCapturar: true },
        global: {
            stubs: {
                Button: { props: ["label"], template: "<button>{{ label }}</button>" },
                InputText: {
                    props: ["modelValue"],
                    template: "<input :value=\"modelValue\" @input=\"$emit('update:modelValue', $event.target.value)\">",
                },
                Select: true,
                Message: { template: "<div><slot /></div>" },
                Checkbox: true,
            },
        },
    });

    await wrapper.get('button[type="button"]').trigger("click");
    const { signal } = axios.post.mock.calls[0][2];
    await wrapper.get("#prospecto-email").setValue("nuevo@example.test");
    completar({ data: { locales: [], aviso_externo: true } });
    await flushPromises();

    expect(signal.aborted).toBe(true);
    expect(wrapper.text()).not.toContain("Hay una posible coincidencia externa");
    expect(wrapper.get('button[type="submit"]').attributes("disabled")).toBeDefined();
    wrapper.unmount();
});
