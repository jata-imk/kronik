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
    state.get = vi
        .fn()
        .mockResolvedValue({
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

it("ofrece los elementos del catálogo de la pantalla con su grupo, sin acciones del sistema", async () => {
    const wrapper = await mountDialog();
    expect(wrapper.findComponent({ name: "Listbox" }).props("options")).toEqual(
        [
            { value: 7, label: "Cliente (grupo)", group: true },
            { value: 8, label: "Cliente › Editar", group: false },
            { value: 9, label: "Solicitudes", group: false },
        ],
    );
    expect(wrapper.text()).toContain("Pantalla: Clientes · Ver información");
    expect(wrapper.text()).toContain("configuración compartida del menú");
    expect(wrapper.text()).toContain("para todos los usuarios");
});

it("solo envía la pantalla actual tras elegir un elemento", async () => {
    const wrapper = await mountDialog();
    const confirm = wrapper
        .findAll("button")
        .find((button) => button.text() === "Quitar de esta pantalla");
    expect(confirm.attributes("disabled")).toBeDefined();
    wrapper.findComponent({ name: "Listbox" }).vm.$emit("update:modelValue", 8);
    await nextTick();
    expect(confirm.attributes("disabled")).toBeUndefined();
    expect(wrapper.text()).not.toContain("Un grupo sigue visible");
    await wrapper.find("form").trigger("submit");
    expect(state.form.screen).toBe("clientes.show");
    expect(state.form.delete).toHaveBeenCalledWith(
        "/admin.menubar-items.quitar-pantalla/8",
        expect.objectContaining({ preserveScroll: true }),
    );
    const options = state.form.delete.mock.calls[0][1];
    options.onSuccess({
        props: {
            jetstream: {
                flash: {
                    menubarPantalla: {
                        message: "«Editar» se quitó",
                        aviso: "«Cliente» sigue visible",
                    },
                },
            },
        },
    });
    await nextTick();
    expect(state.toast.add).toHaveBeenCalledWith(
        expect.objectContaining({
            severity: "success",
            detail: "«Editar» se quitó",
        }),
    );
    expect(state.toast.add).toHaveBeenCalledWith(
        expect.objectContaining({
            severity: "warn",
            detail: "«Cliente» sigue visible",
        }),
    );
    expect(wrapper.find("[role=dialog]").exists()).toBe(false);
});

it("explica el grupo y muestra el error del servidor recargando el menú", async () => {
    const wrapper = await mountDialog();
    wrapper.findComponent({ name: "Listbox" }).vm.$emit("update:modelValue", 7);
    await nextTick();
    expect(wrapper.text()).toContain(
        "Un grupo sigue visible mientras contenga elementos asignados a esta pantalla.",
    );
    await wrapper.find("form").trigger("submit");
    state.form.errors.screen = "«Cliente» no está asignado a esta pantalla";
    state.form.delete.mock.calls[0][1].onError();
    await nextTick();
    expect(wrapper.find("[role=alert]").text()).toContain(
        "no está asignado a esta pantalla",
    );
    expect(state.reload).toHaveBeenCalledWith({
        only: ["menubarItems", "menubarEstado", "menubarAdmin"],
    });
});

it("se cierra al cambiar de pantalla e ignora respuestas tardías", async () => {
    const wrapper = await mountDialog();
    wrapper.findComponent({ name: "Listbox" }).vm.$emit("update:modelValue", 8);
    await nextTick();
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
