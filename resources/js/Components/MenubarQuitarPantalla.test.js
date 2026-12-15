import { mount } from "@vue/test-utils";
import { nextTick, reactive } from "vue";
import { beforeEach, expect, it, vi } from "vitest";
import MenubarQuitarPantalla from "./MenubarQuitarPantalla.vue";

const state = vi.hoisted(() => ({
    page: null,
    form: null,
    reload: null,
    toast: null,
    get: null,
}));
vi.mock("@inertiajs/vue3", async () => {
    const { reactive: make } = await import("vue");
    return {
        usePage: () => state.page,
        router: { reload: (...args) => state.reload(...args) },
        Link: { props: ["href"], template: '<a :href="href"><slot/></a>' },
        useForm: (initial) => {
            state.form = make({
                ...initial,
                errors: {},
                processing: false,
                delete: vi.fn(),
                clearErrors: vi.fn(),
                reset: vi.fn(),
            });
            return state.form;
        },
    };
});
vi.mock("primevue/usetoast", () => ({ useToast: () => state.toast }));
vi.mock("axios", () => ({ default: { get: (...args) => state.get(...args) } }));

const stubs = {
    Dialog: {
        props: ["visible", "header"],
        template:
            '<section v-if="visible" role="dialog" :aria-label="header"><slot/></section>',
    },
    Message: { template: '<div class="message"><slot/></div>' },
    Listbox: {
        name: "Listbox",
        props: ["modelValue", "options"],
        emits: ["update:modelValue"],
        template: '<ul><li v-for="o in options">{{ o.label }}</li></ul>',
    },
    Button: {
        props: ["label", "disabled"],
        template: '<button :disabled="disabled">{{ label }}</button>',
    },
};

beforeEach(() => {
    globalThis.route = (name, id) => (id ? `/${name}/${id}` : `/${name}`);
    state.reload = vi.fn();
    state.toast = { add: vi.fn() };
    state.get = vi.fn().mockResolvedValue({
        data: {
            pantallas: [
                {
                    key: "clientes.show",
                    label: "Clientes · Ver información",
                },
            ],
        },
    });
    state.page = reactive({
        url: "/clientes/1",
        props: {
            menubarAdmin: {
                canUpdate: true,
                canRead: true,
                currentRouteName: "clientes.show",
            },
            contextoOperativo: { team_id: 1, sucursal_id: 1 },
            menubarItems: [
                { key: "system:back", kind: "system", label: "Regresar" },
                {
                    key: "item:7",
                    kind: "group",
                    label: "Cliente",
                    items: [{ key: "item:8", kind: "action", label: "Editar" }],
                },
                {
                    key: "item:9",
                    kind: "action",
                    label: "Solicitudes",
                    disabled: true,
                },
            ],
        },
    });
});

const mountDialog = async () => {
    const wrapper = mount(MenubarQuitarPantalla, {
        global: { stubs, mocks: { route: globalThis.route } },
    });
    wrapper.vm.open();
    await nextTick();
    await Promise.resolve();
    await nextTick();
    return wrapper;
};
const elegir = async (wrapper, id) => {
    wrapper
        .findComponent({ name: "Listbox" })
        .vm.$emit("update:modelValue", id);
    await nextTick();
};
const confirmar = (wrapper) =>
    wrapper
        .findAll("button")
        .find((button) => button.text() === "Quitar de esta pantalla");

it("ofrece los elementos del catálogo de la pantalla con su grupo, sin acciones del sistema", async () => {
    const wrapper = await mountDialog();
    expect(wrapper.findComponent({ name: "Listbox" }).props("options")).toEqual(
        [
            {
                value: 7,
                label: "Cliente (grupo)",
                group: true,
                nombre: "Cliente",
                acciones: ["Editar"],
            },
            {
                value: 8,
                label: "Cliente › Editar",
                group: false,
                nombre: "Editar",
                acciones: [],
            },
            {
                value: 9,
                label: "Solicitudes",
                group: false,
                nombre: "Solicitudes",
                acciones: [],
            },
        ],
    );
    expect(wrapper.text()).toContain("Pantalla: Clientes · Ver información");
    expect(wrapper.text()).toContain("configuración compartida del menú");
    expect(wrapper.text()).toContain("para todos los usuarios");
});

it("solo envía la pantalla actual tras elegir una acción", async () => {
    const wrapper = await mountDialog();
    expect(confirmar(wrapper).attributes("disabled")).toBeDefined();
    await elegir(wrapper, 8);
    expect(confirmar(wrapper).attributes("disabled")).toBeUndefined();
    expect(wrapper.find("[data-testid=menubar-quitar-grupo]").exists()).toBe(
        false,
    );
    await wrapper.find("form").trigger("submit");
    expect(state.form.screen).toBe("clientes.show");
    expect(state.form.delete).toHaveBeenCalledWith(
        "/admin.menubar-items.quitar-pantalla/8",
        expect.objectContaining({ preserveScroll: true }),
    );
    state.form.delete.mock.calls[0][1].onSuccess({
        props: {
            jetstream: {
                flash: { menubarPantalla: { message: "«Editar» se quitó" } },
            },
        },
    });
    await nextTick();
    expect(state.toast.add).toHaveBeenCalledTimes(1);
    expect(state.toast.add).toHaveBeenCalledWith(
        expect.objectContaining({
            severity: "success",
            detail: "«Editar» se quitó",
        }),
    );
    expect(wrapper.find("[role=dialog]").exists()).toBe(false);
});

it("explica por qué un grupo sigue visible sin permitir confirmarlo", async () => {
    const wrapper = await mountDialog();
    await elegir(wrapper, 7);
    expect(wrapper.get("[data-testid=menubar-quitar-grupo]").text()).toContain(
        "«Cliente» es un grupo: aparece en esta pantalla mientras contenga elementos asignados aquí («Editar»). Quítalos para ocultarlo.",
    );
    expect(confirmar(wrapper).attributes("disabled")).toBeDefined();
    await wrapper.find("form").trigger("submit");
    expect(state.form.delete).not.toHaveBeenCalled();
});

it("muestra el error del servidor y recarga el menú", async () => {
    const wrapper = await mountDialog();
    await elegir(wrapper, 9);
    await wrapper.find("form").trigger("submit");
    state.form.errors.screen = "«Solicitudes» ya no aparece en esta pantalla";
    state.form.delete.mock.calls[0][1].onError();
    await nextTick();
    expect(wrapper.find("[role=alert]").text()).toContain(
        "ya no aparece en esta pantalla",
    );
    expect(state.reload).toHaveBeenCalledWith({
        only: ["menubarItems", "menubarEstado", "menubarAdmin"],
    });
});

it("se cierra al cambiar de pantalla e ignora respuestas tardías", async () => {
    const wrapper = await mountDialog();
    await elegir(wrapper, 8);
    await wrapper.find("form").trigger("submit");
    state.page.url = "/clientes/2";
    await nextTick();
    expect(wrapper.find("[role=dialog]").exists()).toBe(false);
    state.form.delete.mock.calls[0][1].onSuccess({ props: {} });
    expect(state.toast.add).not.toHaveBeenCalled();
});

it("sin permiso de actualización no abre", async () => {
    state.page.props.menubarAdmin.canUpdate = false;
    const wrapper = await mountDialog();
    expect(wrapper.find("[role=dialog]").exists()).toBe(false);
});
