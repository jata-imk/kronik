import { mount } from "@vue/test-utils";
import { reactive, nextTick } from "vue";
import { describe, expect, it, vi } from "vitest";
import Desembolso from "./Desembolso.vue";
vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    useForm: (data) => {
        const state = reactive({
            ...data,
            errors: {},
            processing: false,
            setError(field, message) { state.errors[field] = message; },
            clearErrors(...fields) {
                if (!fields.length) state.errors = {};
                else fields.forEach((f) => delete state.errors[f]);
            },
            post: vi.fn(),
        });
        return state;
    },
}));
vi.stubGlobal("route", name => name);
function render(overrides = {}, extraStubs = {}) {
    return mount(Desembolso, { props: { solicitud: { id: 1, lock_version: 7, cliente: { primer_nombre: "QA" }, sucursal: { nombre: "Matriz" } },
        preparacion: { permitido: true, requisitos: [], resumen: { fecha: "2026-09-29", importe: "9400.00", monto: "10000.00", capital: "11000.00", retenido: "600.00", financiado: "1000.00", separado: "50.00" } }, puedeRegistrar: true, ...overrides },
        global: { mocks: { route: name => name }, directives: { "empresa-operacion": {} }, stubs: { AppLayout: { template: '<main><slot name="card-content" /></main>' }, Link: { template: '<a><slot /></a>' }, Drawer: true, Tag: true,
            Button: { props: ["label", "disabled", "type"], template: '<button :type="type || \'button\'" :disabled="disabled">{{ label }}</button>' }, Message: { props: ["id"], template: '<p :id="id"><slot /></p>' }, ...extraStubs } } });
}
const drawerStubs = {
    Drawer: { props: ["visible"], template: '<div v-if="visible" data-drawer><slot /></div>' },
    InputText: { props: ["modelValue", "readonly"], emits: ["update:modelValue"], template: '<input :value="modelValue" :readonly="readonly" @input="$emit(\'update:modelValue\', $event.target.value)" />' },
    Checkbox: { props: ["modelValue", "inputId"], emits: ["update:modelValue"], template: '<input :id="inputId" type="checkbox" :checked="modelValue" @change="$emit(\'update:modelValue\', $event.target.checked)" />' },
};
describe("Desembolso QA", () => {
    it("distingue importe transferido capital financiado y cargos separados", () => {
        const wrapper = render();
        expect(wrapper.text()).toContain("9,400.00");
        expect(wrapper.text()).toContain("11,000.00");
        expect(wrapper.text()).toContain("ni se marcan pagados aquí");
        expect(wrapper.text()).toContain("No envía dinero al banco");
    });
    it("muestra bloqueos y no permite confirmar antes de tiempo", () => {
        const wrapper = render({ preparacion: { permitido: false, requisitos: [{ clave: "fecha", cumplido: false, mensaje: "Espera a la fecha firmada." }], resumen: null } });
        expect(wrapper.text()).toContain("Espera a la fecha firmada");
        expect(wrapper.get("button").attributes("disabled")).toBeDefined();
    });
    it("orienta al lector sin permiso sin ofrecer una acción", () => {
        const wrapper = render({ puedeRegistrar: false });
        expect(wrapper.findAll("button")).toHaveLength(0);
        expect(wrapper.text()).toContain("Solicita el permiso de desembolso");
    });
    it("conserva fecha firmada día 10 en solo lectura exige confirmación histórica y muestra errores junto al campo", async () => {
        const wrapper = render({
            preparacion: {
                permitido: true,
                requisitos: [],
                resumen: {
                    fecha: "2026-11-10",
                    historica: true,
                    importe: "9400.00",
                    monto: "10000.00",
                    capital: "11000.00",
                    retenido: "600.00",
                    financiado: "1000.00",
                    separado: "50.00",
                },
            },
        }, drawerStubs);
        await wrapper.get("button").trigger("click");
        const fecha = wrapper.get("#desembolso-fecha");
        expect(fecha.element.value).toBe("2026-11-10");
        expect(fecha.attributes("readonly")).toBeDefined();
        expect(fecha.attributes("aria-readonly")).toBe("true");
        expect(wrapper.get("#desembolso-fecha-ayuda").text()).toContain("Fecha efectiva de la tabla firmada");
        expect(wrapper.get("#desembolso-fecha-ayuda").text()).toContain("registro y auditoría se conserva por separado");
        expect(wrapper.find("#desembolso-historico").exists()).toBe(true);

        await wrapper.get("form").trigger("submit");
        await nextTick();
        expect(wrapper.get("#desembolso-referencia-error").text()).toContain("referencia única de transferencia");
        expect(wrapper.get("#desembolso-confirmacion-qa-error").text()).toContain("sin mover dinero real");
        expect(wrapper.get("#desembolso-historico-error").text()).toContain("operación histórica sintética");
        expect(wrapper.vm.form.post).not.toHaveBeenCalled();

        await wrapper.get("#desembolso-referencia").setValue("QA-DIA10-001");
        await nextTick();
        expect(wrapper.find("#desembolso-referencia-error").exists()).toBe(false);

        wrapper.vm.form.errors.referencia = "Esta referencia ya se registró.";
        await nextTick();
        expect(wrapper.get("#desembolso-referencia-error").text()).toContain("Esta referencia ya se registró.");
        expect(wrapper.text().match(/Esta referencia ya se registró/g)).toHaveLength(1);
    });
});
