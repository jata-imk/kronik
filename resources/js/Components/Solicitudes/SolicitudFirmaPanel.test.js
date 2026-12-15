import { mount } from "@vue/test-utils";
import { reactive, nextTick } from "vue";
import { describe, expect, it, vi } from "vitest";
import Panel from "./SolicitudFirmaPanel.vue";

vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    useForm: (data) => {
        let defaults = { ...data };
        const state = reactive({
            ...data,
            errors: {},
            processing: false,
            progress: null,
            defaults(next) { defaults = { ...next }; },
            reset() { Object.assign(state, defaults); },
            clearErrors(field) {
                if (!field) state.errors = {};
                else delete state.errors[field];
            },
            post: vi.fn(),
        });
        return state;
    },
}));
function render(overrides = {}, extraStubs = {}) {
    return mount(Panel, { props: {
        solicitud: { id: 1, estado: "aprobada", lock_version: 5 }, actual: { id: 2 },
        firmas: { data: [], last_page: 1 }, requisitos: { permitido: true, requisitos: [] }, can: { recibirFirma: true },
        maxArchivoKb: 10240, fechaFirmaMin: "2026-11-12", fechaFirmaMax: "2026-11-15",
        ...overrides,
    }, global: { directives: { "empresa-operacion": {} }, stubs: {
        Button: { props: ["label", "disabled", "type"], template: '<button :type="type || \'button\'" :disabled="disabled">{{ label }}</button>' },
        Message: { props: ["id"], template: '<p :id="id"><slot /></p>' }, Tag: true, Drawer: true, PrivateDocumentViewer: true,
        ...extraStubs,
    } } });
}
const drawerStubs = {
    Drawer: { props: ["visible"], template: '<div v-if="visible" data-drawer><slot /></div>' },
    InputText: { props: ["modelValue"], emits: ["update:modelValue"], template: '<input :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
    Checkbox: { props: ["modelValue", "inputId"], emits: ["update:modelValue"], template: '<input :id="inputId" type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)" />' },
    Select: true, Textarea: true,
};
describe("Firma autógrafa digitalizada", () => {
    it("explica que recibir no equivale a aprobar y bloquea requisitos pendientes", () => {
        const wrapper = render({ requisitos: { permitido: false, requisitos: [{ clave: "qa", cumplido: false, mensaje: "Solicita habilitación QA al administrador." }] } });
        expect(wrapper.text()).toContain("Cargarlo no lo aprueba");
        expect(wrapper.text()).toContain("Solicita habilitación QA");
        expect(wrapper.get("button").attributes("disabled")).toBeDefined();
    });
    it("no ofrece duplicar una recepción pendiente", () => {
        const wrapper = render({ pendiente: true });
        expect(wrapper.text()).toContain("No necesitas volver a subirla");
        expect(wrapper.findAll("button")).toHaveLength(0);
    });
    it("no ofrece recepción a lectores y distingue formalización QA de desembolso", () => {
        const wrapper = render({ can: {}, formalizacion: { id: 1 } });
        expect(wrapper.text()).toContain("Formalizada en QA");
        expect(wrapper.text()).toContain("No hay desembolso");
        expect(wrapper.findAll("button")).toHaveLength(0);
    });
    it("permite consultar pero no revisar una copia histórica", () => {
        const wrapper = render({ can: { revisarFirma: true }, firmas: { data: [{ id: 1, estado: "recibida", actual: false, fecha_firma: "2026-09-29", recibida_en: "2026-09-30T18:00:00Z" }] } });
        expect(wrapper.text()).toContain("Contrato histórico");
        expect(wrapper.text()).toContain("Firmada el 2026-09-29");
        expect(wrapper.text()).toContain("Ver copia firmada");
        expect(wrapper.text()).not.toContain("Revisar firma");
    });
    it("inicia fecha de firma vacía con cotejo visible y muestra errores junto a cada campo", async () => {
        const wrapper = render({}, drawerStubs);
        await wrapper.get("button").trigger("click");
        const fecha = wrapper.get("#firma-fecha");
        expect(fecha.element.value).toBe("");
        expect(fecha.attributes("min")).toBe("2026-11-12");
        expect(fecha.attributes("max")).toBe("2026-11-15");
        expect(wrapper.get("#firma-fecha-ayuda").text()).toContain("Coteja y captura explícitamente");
        expect(wrapper.get("#firma-fecha-ayuda").text()).toContain("2026-11-12 y 2026-11-15");
        expect(wrapper.get("#firma-fecha-ayuda").text()).toContain("La fecha real de recepción se registra por separado.");

        wrapper.vm.recibir.errors = {
            archivo: "Adjunta un PDF con todas las páginas del contrato firmado y su tabla de pagos.",
            fecha_firma: "La fecha de firma debe estar entre la generación del contrato y hoy.",
            confirmacion_qa: "Confirma que esta firma es una prueba QA sin validez contractual.",
        };
        await nextTick();
        expect(wrapper.get("#firma-archivo-error").text()).toContain("Adjunta un PDF");
        expect(wrapper.get("#firma-archivo").attributes("aria-invalid")).toBe("true");
        expect(wrapper.get("#firma-archivo").attributes("aria-describedby")).toBe("firma-archivo-ayuda firma-archivo-error");
        expect(wrapper.get("#firma-fecha-error").text()).toContain("entre la generación del contrato y hoy");
        expect(wrapper.get("#firma-fecha").attributes("aria-invalid")).toBe("true");
        expect(wrapper.get("#firma-fecha").attributes("aria-describedby")).toBe("firma-fecha-ayuda firma-fecha-error");
        expect(wrapper.get("#firma-confirmacion-qa-error").text()).toContain("prueba QA");
        expect(wrapper.text().match(/entre la generación del contrato y hoy/g)).toHaveLength(1);
    });
    it("limpia la fecha y rota la clave de idempotencia tras un envío exitoso promovido por Inertia", async () => {
        vi.stubGlobal("route", name => name);
        const wrapper = render({}, drawerStubs);
        await wrapper.get("button").trigger("click");
        const claveAnterior = wrapper.vm.recibir.idempotency_key;
        await wrapper.get("#firma-fecha").setValue("2026-11-13");
        wrapper.vm.recibir.post.mockImplementation((_url, options = {}) => {
            // Simula que Inertia promueve los valores enviados a defaults antes de llamar onSuccess.
            wrapper.vm.recibir.defaults({ ...wrapper.vm.recibir });
            options.onSuccess?.();
        });
        await wrapper.get("form").trigger("submit");
        await nextTick();
        expect(wrapper.vm.drawer).toBe(false);
        await wrapper.get("button").trigger("click");
        expect(wrapper.get("#firma-fecha").element.value).toBe("");
        expect(wrapper.vm.recibir.idempotency_key).not.toBe(claveAnterior);
    });
});
