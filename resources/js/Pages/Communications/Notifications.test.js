import {
    forgetUnsavedChanges,
    hasUnsavedChanges,
} from "@/Utils/unsavedChanges";
import { router } from "@inertiajs/vue3";
import { shallowMount } from "@vue/test-utils";
import { beforeEach, expect, it, vi } from "vitest";
import { nextTick, reactive } from "vue";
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
        id: 1,
        number: 1,
        state: "draft",
        format: "text",
        body: "Hola",
        can_edit: true,
    };
    const w = shallowMount(Notifications, {
        props: {
            templates: { data: [], total: 0, per_page: 20, current_page: 1 },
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
            permissions: { read: true, update: true, create: true },
        },
        global: {
            mocks: { route: globalThis.route },
            stubs: {
                Link: false,
                CommunicationsLayout: {
                    template: "<main><slot /><slot name='actions' /></main>",
                },
                Message: {
                    name: "Message",
                    props: ["severity"],
                    template:
                        "<div data-test-message :data-severity='severity'><slot /></div>",
                },
            },
        },
    });
    w.vm.form.errors = { body: "Variable no permitida" };
    await nextTick();
    expect(w.get('[data-test-message][data-severity="success"]').text()).toBe(
        "Borrador guardado.",
    );
    expect(w.get('[data-test-message][data-severity="error"]').text()).toBe(
        "Variable no permitida",
    );
    w.unmount();
});

it("permite alternar a Correos del sistema en solo lectura ocultando Nueva plantilla y protegiendo borradores", async () => {
    globalThis.route = () => "/";
    state.page = reactive({
        props: {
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
    const systemMails = [
        {
            key: "invitacion",
            name: "Invitación de cuenta",
            category: "Acceso y seguridad",
            trigger: "Al invitar usuario",
            description: "Desc",
            subject: "Te invitaron a Kronik",
            note: "Automático",
        },
    ];
    const w = shallowMount(Notifications, {
        props: {
            templates: { data: [], total: 0, per_page: 20, current_page: 1 },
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
            origin: "plantillas",
            selectedSystemMail: "invitacion",
            systemMails,
            permissions: { read: true, update: true, create: true },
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

    // Borrador sucio: cancelar switchOrigin conserva edición y no navega
    w.vm.form.body = "Editado sin guardar";
    w.vm.form.errors = { body: "Error pendiente" };
    window.confirm.mockReturnValue(false);
    router.get.mockClear();
    w.vm.switchOrigin("sistema");
    expect(router.get).not.toHaveBeenCalled();
    expect(w.vm.form.body).toBe("Editado sin guardar");

    // Confirmar switchOrigin navega a origen=sistema
    window.confirm.mockReturnValue(true);
    w.vm.switchOrigin("sistema");
    expect(router.get).toHaveBeenCalledWith(
        "/",
        { origen: "sistema", correo_sistema: "invitacion" },
        { preserveScroll: true },
    );

    // Al cambiar a origin=sistema (incluso con mode=edicion), limpia borrador/errores y bloquea editable/create
    await w.setProps({ origin: "sistema", mode: "edicion" });
    expect(w.vm.editable).toBe(false);
    expect(hasUnsavedChanges()).toBe(false);
    expect(w.vm.form.errors).toEqual({});
    w.vm.create();
    expect(w.vm.creating).toBe(false);
    expect(w.text()).toContain("Correos del sistema");
    expect(w.text()).not.toContain("Nueva plantilla");
    expect(w.findComponent({ name: "SystemMailCatalogPanel" }).exists()).toBe(
        true,
    );

    router.get.mockClear();
    w.vm.selectSystemMail("recuperacion");
    expect(router.get).toHaveBeenCalledWith(
        "/",
        { origen: "sistema", correo_sistema: "recuperacion" },
        { preserveScroll: true },
    );
    w.unmount();
});

it("actualiza el panel de variables según (evento, canal) desde templateCatalog", async () => {
    globalThis.route = () => "/";
    state.page = reactive({
        props: {
            auth: { permissions: { "read-comunicaciones": true } },
            contextoOperativo: { team_id: 1, sucursal_id: 1 },
        },
    });
    const w = shallowMount(Notifications, {
        props: {
            templates: { data: [], total: 0, per_page: 10, current_page: 1 },
            selected: null,
            version: null,
            versions: null,
            filters: {},
            mode: "consulta",
            permissions: { read: true, create: true, update: true },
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

    w.vm.create();
    await nextTick();
    // Default: payment_received + sms -> incluye {monto} y metadato de consumo aproximado
    expect(w.vm.variables.map((item) => item.clave)).toEqual([
        "nombre",
        "fecha_pago",
        "folio_credito",
        "monto",
    ]);
    expect(w.text()).toContain("Límite SMS: máximo 2 segmentos");

    // Alternar entre Editor y Vista previa conserva captura y actualiza tab activo
    expect(w.vm.contentTab).toBe("editor");
    w.vm.form.body = "Hola {nombre}, pago de {monto}.";
    w.vm.switchContentTab("preview");
    await nextTick();
    expect(w.vm.contentTab).toBe("preview");
    expect(w.vm.form.body).toBe("Hola {nombre}, pago de {monto}.");

    // Cambiar evento a credit_disbursed y credit_settled -> variables propias + {monto}
    w.vm.form.event_type = "credit_disbursed";
    await nextTick();
    expect(w.vm.variables.map((item) => item.clave)).toEqual([
        "nombre",
        "fecha_desembolso",
        "folio_credito",
        "monto",
    ]);

    w.vm.form.event_type = "credit_settled";
    await nextTick();
    expect(w.vm.variables.map((item) => item.clave)).toEqual([
        "nombre",
        "fecha_liquidacion",
        "folio_credito",
        "monto",
    ]);

    // Cambiar evento a upcoming_due en email -> {fecha_vencimiento}, sin {monto}
    w.vm.changeChannel("email");
    w.vm.form.event_type = "upcoming_due";
    await nextTick();
    expect(w.vm.variables.map((item) => item.clave)).toEqual([
        "nombre",
        "fecha_vencimiento",
        "folio_credito",
    ]);
    w.unmount();
});
