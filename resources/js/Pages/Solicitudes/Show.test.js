import { flushPromises, mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import Show from "./Show.vue";
import { router } from "@inertiajs/vue3";
import Tooltip from "primevue/tooltip";

vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    router: { reload: vi.fn() },
    useForm: (data) => ({ ...data, errors: {}, processing: false, post: vi.fn(), patch: vi.fn() }),
}));
vi.stubGlobal("route", (name) => name);
const layout = { template: '<main><slot name="card-header" /><slot name="card-content" /></main>' };
const button = { props: ["label"], template: '<button>{{ label }}</button>' };
const passthrough = { template: '<div><slot /></div>' };
const solicitud = {
    id: 1, lock_version: 0, estado: "borrador", cliente_id: 5,
    cliente: { primer_nombre: "Ana", apellido_paterno: "Prueba" },
    sucursal: { nombre: "Matriz" }, responsable: { name: "Analista" },
    producto_version_id: null, monto: null, plazo: null, periodicidad: null,
    metodo: null, destino: null, fecha_estimada: null, eventos: [],
};
function render(overrides = {}, can = { update: true, assign: true, sic: true }, extra = {}) {
    return mount(Show, {
        attachTo: extra.enfocar || extra.recorrido ? document.body : undefined,
        props: { solicitud: { ...solicitud, ...overrides }, can, responsables: [], ...extra },
        global: { mocks: { route: (name) => name }, directives: { tooltip: Tooltip }, stubs: { AppLayout: layout, Button: button, Message: passthrough, Select: true, DataTable: true, Column: true } },
    });
}

describe("Detalle de solicitud", () => {
    it("muestra respaldos solicitados y reserva la confirmación de facultades para edición PM", async () => {
        const wrapper = render({ estado: "devuelta" }, { update: true }, {
            empresaSolicitante: true, preparacion: { faltantes: [], avisos: [] },
            participantes: [], respaldosSolicitados: ["aval"],
        });
        expect(wrapper.text()).toContain("Aval · Pendiente de agregar");
        expect(wrapper.text()).toContain("Revisé el acta");
        await wrapper.setProps({ participantes: [{ id: 51, rol: "aval" }] });
        expect(wrapper.text()).toContain("Registrado, se comprobará");
        await wrapper.setProps({ can: { update: false } });
        expect(wrapper.text()).not.toContain("Revisé el acta");
        wrapper.unmount();
    });

    it("permite completar un expediente pendiente sin ofrecer SIC ni enlaces vacíos", () => {
        const wrapper = render({ cliente: null, cliente_id: null, persona: { nombre: "Ana" } }, { update: true, sic: true }, {
            completar: true, preparacion: { faltantes: ["Expediente pendiente"], avisos: [] },
        });
        expect(wrapper.text()).toContain("Expediente pendiente");
        expect(wrapper.text()).toContain("Completar expediente");
        expect(wrapper.text()).not.toContain("Historial SIC");
        expect(wrapper.text()).not.toContain("Expediente y documentos del cliente");
    });
    it("enfoca la sección pedida por el recorrido y conserva la acción documental en el checklist", async () => {
        const accion = { ruta: "solicitudes.documentos.show", parametros: {}, etiqueta: "Ver comprobante de domicilio" };
        const wrapper = render({ estado: "en_revision" }, {}, {
            enfocar: "requisitos",
            aprobacion: { requisitos: [
                { clave: "documento_ine", cumplido: false },
                { clave: "documento_comprobante_domicilio", cumplido: false, accion },
            ] },
        });
        await flushPromises();
        expect(document.activeElement.textContent).toContain("Requisitos para aprobación");
        expect(wrapper.findAll("a").filter(link => link.text() === accion.etiqueta)).toHaveLength(1);
        wrapper.unmount();
    });
    it("vuelve al estado cuando la sección pedida no está disponible", async () => {
        const wrapper = render({ estado: "en_revision" }, {}, { enfocar: "evaluacion" });
        await flushPromises();
        expect(document.activeElement.textContent).toContain("En revisión");
        wrapper.unmount();
    });
    it("muestra el recorrido en el encabezado y atiende sus anclas", async () => {
        const recorrido = {
            etapas: [{ clave: "solicitud", titulo: "Solicitud", icono: "pi pi-file-edit", estado: "completada", actual: false, detalle: null, destino: null },
                { clave: "revision", titulo: "Revisión", icono: "pi pi-search", estado: "en_curso", actual: true, detalle: null, destino: null }],
            actual: { etapa: "revision", estado_label: "En revisión", mensaje: "Frentes pendientes.", aviso: null, accion_principal: { ancla: "resoluciones", etiqueta: "Ir a resoluciones" }, quien_resuelve: null },
            revision: null,
        };
        const wrapper = render({ estado: "en_revision" }, {}, { recorrido, resoluciones: [{ id: 1, accion: "devolver", actor: { name: "Revisor" }, created_at: "2026-11-01T12:00:00Z", motivo: "Corregir monto." }] });
        await wrapper.findAll("button").find(b => b.text().includes("Ir a resoluciones")).trigger("click");
        await flushPromises();
        expect(document.activeElement.textContent).toContain("Decisiones recientes");
        wrapper.unmount();
    });
    it("describe el desembolso en la bitácora sin claves internas", () => {
        const wrapper = render({ estado: "desembolsada", eventos: [{ id: 1, tipo: "desembolso_qa", actor: { name: "Operador" }, created_at: "2026-09-29T12:00:00Z" }] });
        expect(wrapper.text()).toContain("Desembolso QA registrado");
        expect(wrapper.text()).not.toContain("desembolso_qa");
    });
    it("recarga requisitos y confirma el resultado sin confundirlo con edición", async () => {
        const wrapper = render();
        await wrapper.findAll("button").find(button => button.text() === "Actualizar información").trigger("click");
        const options = router.reload.mock.lastCall[0];
        options.onSuccess();
        options.onFinish();
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[role="status"]').text()).toContain("Información actualizada");
        expect(wrapper.text()).toContain("No cambia los datos guardados ni los resultados de evaluación");
    });
    it("permite reintentar una recarga fallida", async () => {
        const wrapper = render();
        await wrapper.findAll("button").find(button => button.text() === "Actualizar información").trigger("click");
        const options = router.reload.mock.lastCall[0];
        options.onError();
        options.onFinish();
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[role="status"]').text()).toContain("No se pudo actualizar");
    });
    it("orienta la captura sin representar aprobación", () => {
        const wrapper = render();
        expect(wrapper.text()).toContain("Captura: 0/6 datos obligatorios");
        expect(wrapper.text()).not.toContain("No representa avance de aprobación");
        expect(wrapper.text()).toContain("Datos de la solicitud");
        expect(wrapper.text()).toContain("Enviar a revisión");
        expect(wrapper.text()).toContain("Expediente y documentos del cliente");
        expect(wrapper.get('a[href="solicitudes.edit"]').text()).toBe("Editar solicitud");
    });
    it("explica cómo devolver y editar una solicitud en revisión según el permiso", async () => {
        const wrapper = render({ estado: "en_revision" }, { update: true, review: true });
        expect(wrapper.find('a[href="solicitudes.edit"]').exists()).toBe(false);
        const boton = wrapper.findAll("button").find(item => item.text() === "Editar solicitud");
        expect(boton.attributes()).toHaveProperty("disabled");
        expect(wrapper.get("#sol-edicion-motivo").text()).toContain("primero devuelve la solicitud");
        const ayuda = wrapper.get('[aria-describedby="sol-edicion-motivo"]');
        expect(ayuda.attributes("tabindex")).toBe("0");
        expect(ayuda.attributes("title")).toBeUndefined();
        await ayuda.trigger("mouseenter");
        await vi.waitFor(() => expect(document.querySelector('[role="tooltip"]')?.textContent).toContain("primero devuelve la solicitud"));
        await ayuda.trigger("mouseleave");
        await wrapper.setProps({ can: { update: true, review: false } });
        expect(wrapper.get("#sol-edicion-motivo").text()).toContain("pide a una persona con permiso de revisión");
        await ayuda.trigger("mouseenter");
        await vi.waitFor(() => expect(document.querySelector('[role="tooltip"]')?.textContent).toContain("pide a una persona con permiso de revisión"));
        await ayuda.trigger("keydown", { code: "Escape" });
        await boton.trigger("click");
        expect(wrapper.find("form").exists()).toBe(false);
        await wrapper.setProps({ solicitud: { ...solicitud, estado: "devuelta" } });
        expect(wrapper.get('a[href="solicitudes.edit"]').text()).toBe("Corregir solicitud");
        expect(wrapper.find("#sol-edicion-motivo").exists()).toBe(false);
        wrapper.unmount();
    });
    it("un lector no recibe una acción de edición y un cierre no sugiere devolver", () => {
        const lector = render({ estado: "en_revision" }, { update: false });
        expect(lector.text()).not.toContain("Editar solicitud");
        const cerrada = render({ estado: "cancelada" }, { update: true });
        expect(cerrada.get("#sol-edicion-motivo").text()).toContain("solo se pueden consultar");
        expect(cerrada.get("#sol-edicion-motivo").text()).not.toContain("devuelve");
    });
    it("completa la captura sin destino y no lo lista como pendiente", () => {
        const completa = { producto_version_id: 3, monto: "10000.00", plazo: 12, periodicidad: "mensual", metodo: "cuota_nivelada", fecha_estimada: "2026-12-01" };
        const wrapper = render(completa);
        expect(wrapper.text()).toContain("Captura: 6/6 datos obligatorios");
        expect(wrapper.text()).not.toContain("Pendiente:");
        expect(wrapper.findAll("li").some(item => item.text().includes("Destino"))).toBe(false);
        expect(wrapper.text()).not.toContain("Destino:");
    });
    it("cuenta como pendientes los datos ausentes o con solo espacios", () => {
        const wrapper = render({ producto_version_id: 3, monto: "  ", plazo: undefined, periodicidad: "mensual", metodo: "cuota_nivelada", fecha_estimada: "2026-12-01" });
        expect(wrapper.text()).toContain("Captura: 4/6 datos obligatorios");
        expect(wrapper.text()).toContain("Pendiente: Monto");
        expect(wrapper.text()).toContain("Pendiente: Número de pagos");
    });
    it("muestra el destino en las condiciones solo cuando existe", () => {
        const wrapper = render({ destino: "Compra de herramienta para el taller." });
        expect(wrapper.findAll("p").map(item => item.text()).filter(text => text.startsWith("Destino:"))).toEqual(["Destino: Compra de herramienta para el taller."]);
        expect(wrapper.text()).toContain("Captura: 0/6 datos obligatorios");
    });
    it("oculta acciones no autorizadas", () => {
        const wrapper = render({}, { update: false, assign: false, sic: false });
        expect(wrapper.text()).not.toContain("Enviar a revisión");
        expect(wrapper.text()).not.toContain("Asignar responsable");
        expect(wrapper.text()).not.toContain("Historial SIC");
        expect(wrapper.text()).not.toContain("Editar solicitud");
    });
    it("no ofrece editar o reenviar condiciones ya enviadas", () => {
        const wrapper = render({ estado: "en_revision" });
        expect(wrapper.text()).toContain("En revisión");
        expect(wrapper.text()).not.toContain("Enviar a revisión");
        expect(wrapper.find('a[href="solicitudes.edit"]').exists()).toBe(false);
        expect(wrapper.findAll("button").find(item => item.text() === "Editar solicitud").attributes()).toHaveProperty("disabled");
    });
    it("orienta la corrección de una devolución", () => {
        const wrapper = render({ estado: "devuelta" });
        expect(wrapper.text()).toContain("Devuelta para corrección");
        expect(wrapper.text()).toContain("Corregir solicitud");
        expect(wrapper.text()).toContain("Enviar a revisión");
    });
    it("oculta mutaciones en una solicitud cerrada incluso con permisos", () => {
        const wrapper = render({ estado: "rechazada" }, { update: true, assign: true, review: true, cancel: true });
        expect(wrapper.text()).toContain("Rechazada");
        expect(wrapper.text()).not.toContain("Enviar a revisión");
        expect(wrapper.text()).not.toContain("Asignar responsable");
        expect(wrapper.text()).not.toContain("Devolución o cierre");
        expect(wrapper.find('a[href="solicitudes.edit"]').exists()).toBe(false);
        expect(wrapper.findAll("button").find(item => item.text() === "Editar solicitud").attributes()).toHaveProperty("disabled");
    });
});

describe("Aviso de envío sin política", () => {
    it("advierte que deberá devolverse y reenviarse cuando la política está pendiente", () => {
        const wrapper = render({ producto_version_id: 4 }, { update: true }, { originacion: { estado: "pendiente" } });
        expect(wrapper.text()).toContain("habrá que devolver y reenviar la solicitud para incorporar la política");
        expect(wrapper.findAll("button").some(b => b.text() === "Enviar a revisión")).toBe(true);
    });
    it("no muestra el aviso con política vigente ni sin permiso de envío", () => {
        expect(render({ producto_version_id: 4 }, { update: true }, { originacion: { estado: "vigente" } }).text()).not.toContain("habrá que devolver");
        expect(render({ producto_version_id: 4 }, { update: false }, { originacion: { estado: "pendiente" } }).text()).not.toContain("habrá que devolver");
    });
});

it("con una versión retirada sin política orienta a elegir otra versión en lugar de configurar", () => {
    const text = render({ producto_version_id: 4 }, { update: true }, { originacion: { estado: "pendiente", version_retirada: true } }).text();
    expect(text).toContain("La versión del producto está retirada");
    expect(text).not.toContain("habrá que devolver");
});
