import { shallowMount } from "@vue/test-utils";
import { reactive, nextTick } from "vue";
import { beforeEach, expect, it, vi } from "vitest";
import { router } from "@inertiajs/vue3";
import {
    forgetUnsavedChanges,
    hasUnsavedChanges,
} from "@/Utils/unsavedChanges";
import Notifications from "./Notifications.vue";
const state = vi.hoisted(() => ({ page: null, submit: vi.fn() }));
vi.mock("primevue/useconfirm", () => ({
    useConfirm: () => ({ require: vi.fn(), close: vi.fn() }),
}));
vi.mock("@inertiajs/vue3", () => ({
    Link: { name: "Link", template: "<a><slot/></a>" },
    router: { get: vi.fn(), post: vi.fn() },
    usePage: () => state.page,
    useForm: (data) => {
        let defaults = { ...data };
        const f = reactive({ ...data, errors: {}, processing: false });
        Object.assign(f, {
            data: () =>
                Object.fromEntries(
                    Object.keys(data).map((key) => [key, f[key]]),
                ),
            cancel() {},
            defaults: (value) => {
                defaults = value ?? f.data();
            },
            reset: () => Object.assign(f, defaults),
            clearErrors: () => {
                f.errors = {};
            },
            post: state.submit,
            put: state.submit,
        });
        Object.defineProperty(f, "isDirty", {
            get: () =>
                Object.keys(defaults).some((key) => f[key] !== defaults[key]),
        });
        return f;
    },
}));
beforeEach(() => {
    forgetUnsavedChanges();
    vi.spyOn(window, "confirm").mockReturnValue(true);
    vi.clearAllMocks();
});
it("consulta no guarda por teclado y descarta captura cuando cambia capacidad o versión", async () => {
    globalThis.route = () => "/";
    state.page = reactive({
        props: {
            auth: { permissions: { "read-comunicaciones": true } },
            contextoOperativo: { team_id: 1, sucursal_id: 1 },
        },
    });
    const version = {
        id: 1,
        number: 1,
        state: "draft",
        format: "text",
        body: "Original",
        can_edit: true,
    };
    const permissions = { read: true, update: true, create: true };
    const w = shallowMount(Notifications, {
        props: {
            templates: { data: [], total: 21, per_page: 20, current_page: 1 },
            selected: {
                id: 2,
                key: "qa",
                name: "QA",
                channel: "sms",
                event_type: "payment_received",
            },
            version,
            versions: { data: [version] },
            filters: {},
            mode: "edicion",
            permissions,
        },
        global: {
            mocks: { route: globalThis.route },
            stubs: {
                Link: false,
                CommunicationsLayout: {
                    template: "<main><slot /><slot name='actions' /></main>",
                },
            },
        },
    });
    expect(w.vm.editable).toBe(true);
    expect(w.text()).toContain("Plantillas globales");
    state.page.props.auth.permissions["read-comunicaciones"] = false;
    await nextTick();
    w.vm.form.body = "Sin guardar";
    w.vm.form.errors = { body: "Variable no permitida" };
    await w.setProps({
        version: { ...version },
        permissions: { ...permissions },
    });
    expect(w.vm.form.body).toBe("Sin guardar");
    expect(w.vm.form.errors.body).toBe("Variable no permitida");
    const paginator = w.get('[aria-label="Páginas de plantillas"]');
    w.vm.paginate("page", { page: 1 });
    await nextTick();
    expect(router.get).toHaveBeenCalledWith(
        "/",
        { page: 2, plantilla_id: 2, version_id: 1, modo: "edicion" },
        { preserveScroll: true },
    );
    expect(hasUnsavedChanges()).toBe(true);
    expect(w.vm.form.body).toBe("Sin guardar");
    const currentPaginator = w.get('[aria-label="Páginas de plantillas"]');
    expect(currentPaginator.element).not.toBe(paginator.element);
    expect(currentPaginator.attributes("first")).toBe("0");
    await w.setProps({
        permissions: { read: true, update: false, create: false },
    });
    expect(w.vm.editable).toBe(false);
    expect(w.vm.form.body).toBe("Original");
    state.submit.mockClear();
    await w.findAll("form")[1].trigger("submit");
    w.vm.insertVariable({ clave: "nombre" });
    expect(state.submit).not.toHaveBeenCalled();
    expect(w.vm.form.body).toBe("Original");
    await w.setProps({
        version: {
            ...version,
            id: 9,
            state: "retired",
            body: "Histórica",
            can_edit: false,
        },
    });
    expect(w.vm.form.body).toBe("Histórica");
    state.page.props.contextoOperativo.team_id = 2;
    await nextTick();
    expect(w.vm.form.body).toBe("Histórica");
    await w.setProps({ permissions });
    w.vm.create();
    await nextTick();
    w.vm.changeChannel("email");
    w.vm.form.subject = "Asunto sin guardar";
    w.vm.form.name = "Nueva sin guardar";
    w.vm.form.body = "Texto {desconocida}";
    w.vm.changeChannel("email");
    w.vm.changeFormat("text");
    expect(w.vm.form.subject).toBe("Asunto sin guardar");
    expect(w.vm.form.body).toBe("Texto {desconocida}");
    w.vm.form.errors = { body: "Variable no permitida" };
    await w.setProps({
        selected: { ...w.props("selected") },
        version: { ...w.props("version") },
        permissions: { ...permissions },
    });
    expect(w.vm.creating).toBe(true);
    expect(w.vm.form.name).toBe("Nueva sin guardar");
    expect(w.vm.form.body).toBe("Texto {desconocida}");
    expect(w.vm.form.errors.body).toBe("Variable no permitida");
    expect(hasUnsavedChanges()).toBe(true);
    window.confirm.mockReturnValue(false);
    router.get.mockClear();
    w.vm.visit(9, 3);
    w.vm.create();
    expect(router.get).not.toHaveBeenCalled();
    expect(w.vm.creating).toBe(true);
    expect(w.vm.form.body).toBe("Texto {desconocida}");
    state.page.props.contextoOperativo.sucursal_id = 4;
    await nextTick();
    expect(w.vm.creating).toBe(false);
    expect(hasUnsavedChanges()).toBe(false);
    w.unmount();
});

it("muestra avisos y errores del formulario con Message de PrimeVue", async () => {
    globalThis.route = () => "/";
    state.page = reactive({
        props: {
            flash: { success: "Borrador guardado." },
            contextoOperativo: { team_id: 1, sucursal_id: 1 },
        },
    });
    const version = {
        id: 1, number: 1, state: "draft", format: "text", body: "Hola", can_edit: true,
    };
    const w = shallowMount(Notifications, {
        props: {
            templates: { data: [], total: 0, per_page: 20, current_page: 1 },
            selected: { id: 2, key: "qa", name: "QA", channel: "sms", event_type: "payment_received" },
            version,
            versions: { data: [version] },
            filters: {},
            mode: "edicion",
            permissions: { read: true, update: true, create: true },
        },
        global: {
            mocks: { route: globalThis.route },
            stubs: {
                Link: false,
                CommunicationsLayout: { template: "<main><slot /><slot name='actions' /></main>" },
                Message: { name: "Message", props: ["severity"], template: "<div data-test-message :data-severity='severity'><slot /></div>" },
            },
        },
    });
    w.vm.form.errors = { body: "Variable no permitida" };
    await nextTick();
    expect(w.get('[data-test-message][data-severity="success"]').text()).toBe("Borrador guardado.");
    expect(w.get('[data-test-message][data-severity="error"]').text()).toBe("Variable no permitida");
    w.unmount();
});
