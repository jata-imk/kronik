import { shallowMount } from "@vue/test-utils";
import { reactive } from "vue";
import { describe, expect, it, vi } from "vitest";
import Page from "./PoliticaOriginacion.vue";
const { post, state } = vi.hoisted(() => ({ post: vi.fn(), state:{page:null} }));
vi.mock("@inertiajs/vue3", () => ({
    usePage: () => state.page, Link: { template: "<a><slot /></a>" }, router: { get: vi.fn() },
    useForm: data => {
        let defaults = data;
        const f = reactive({ ...data, errors: {} });
        Object.assign(f, { cancel() {}, defaults: value => { defaults = value; }, reset: () => Object.assign(f, JSON.parse(JSON.stringify(defaults))), clearErrors: () => { f.errors = {}; }, transform: () => ({ post }) });
        return f;
    },
}));
const policy = (numero, extra = {}) => ({ id: numero, numero, created_at: "2026-11-20T12:00:00Z", creador: { name: "Admin QA" }, condiciones: { modalidad: "individual", sic: "manual_permitido", monto_maximo: "10000.00", vigencia_dias: numero, referencia_validacion: "Referencia histórica " + numero, criterio_capacidad: "Criterio humano " + numero, documentos: ["ine"] }, ...extra });
const herencia = { politica_id: 22, numero: 2, version_numero: 1, condiciones: { modalidad: "dual", sic: "requerido", sic_apis: ["fintech"], sic_sin_score: "bloquear", monto_maximo: "80000.00", vigencia_dias: 30, documentos: ["ine", "comprobante_domicilio"], criterio_capacidad: null, referencia_validacion: "Folio anterior" } };
function render(puedeCrear = false, extra = {}) {
    state.page=reactive({props:{auth:{permissions:{"manage-origination-productos-crediticios":true,"read-productos-crediticios":true}}}});
    return shallowMount(Page, { props: { version: { id: 10, numero: 2, monto_minimo: "5000.00", monto_maximo: "50000.00", producto: { id: 3, nombre: "Producto" } }, politica: policy(3), politicaSeleccionada: policy(1), historial: { data: [policy(1), policy(3)], current_page: 1, per_page: 10, total: 2 }, tiposDocumento: [], puedeCrear, modoPolitica: "consulta", ...extra }, global: { renderStubDefaultSlot: true, mocks: { route: () => "/" }, stubs: {
        AppLayout: { template: '<main><slot name="card-content" /></main>' },
        Button: { props: ["label"], template: '<button type="button">{{ label }}</button>' },
    } } });
}
const boton = (w, texto) => w.findAll("button").find(b => b.text().startsWith(texto));
const primera = (extra = {}) => render(true, { politica: null, politicaSeleccionada: null, historial: { data: [], current_page: 1, per_page: 10, total: 0 }, ...extra });
describe("consulta y creación de políticas", () => {
    it("consulta la seleccionada sin sustituirla por la actual ni enviar, con su trazabilidad y referencia histórica", async () => {
        post.mockClear();
        const w = render();
        expect(w.text()).toContain("Consulta · política 1 · versión de producto 2");
        expect(w.text()).toContain("Registrada por Admin QA");
        expect(w.text()).toContain("Referencia interna (histórica): Referencia histórica 1");
        expect(w.vm.form.criterio_capacidad).toBe("Criterio humano 1");
        expect(w.text()).not.toContain("Guardar nueva versión de política");
        expect(w.text()).not.toContain("Cómo empezar");
        await w.get("form").trigger("submit");
        expect(post).not.toHaveBeenCalled();
        await w.setProps({ politicaSeleccionada: policy(3, { origen: { numero: 2, producto_version: { numero: 1 } } }) });
        expect(w.vm.form.vigencia_dias).toBe(3);
        expect(w.text()).toContain("Heredada de Producto v1 · Política 2");
    });
    it("una política nueva en la misma versión precarga la vigente sin referencia ni confirmación", async () => {
        const w = render(true);
        await boton(w, "Nueva versión de política").trigger("click");
        expect(w.vm.form.version_anterior).toBe(3);
        expect(w.vm.form.vigencia_dias).toBe(3);
        expect(w.vm.form.criterio_capacidad).toBe("Criterio humano 3");
        expect(w.vm.form).not.toHaveProperty("referencia_validacion");
        expect(w.vm.form.origen_politica_id).toBeNull();
        expect(w.vm.form.confirmacion).toBe(false);
        expect(w.find("#pol-validacion").exists()).toBe(false);
        expect(w.text()).not.toContain("Cómo empezar");
        expect(w.text()).not.toContain("Referencia interna");
        await w.setProps({ puedeCrear: false });
        expect(w.text()).not.toContain("Guardar nueva versión de política");
    });
});

describe("primera política de una versión", () => {
    it("cada perfil solo prepara aprobador y SIC; límite, vigencia, documentos y servicios quedan por seleccionar", async () => {
        const w = primera({ modoPolitica: "nueva" });
        expect(w.text()).toContain("Cómo empezar");
        expect(boton(w, "Heredar política anterior")).toBeUndefined();
        await boton(w, "Individual · revisión manual").trigger("click");
        expect(w.vm.form).toMatchObject({ modalidad: "individual", sic: "manual_permitido", monto_maximo: null, vigencia_dias: "", documentos: [], criterio_capacidad: "", confirmacion: false, origen_politica_id: null, version_anterior: 0 });
        expect(boton(w, "Individual · revisión manual").attributes("aria-pressed")).toBe("true");
        await boton(w, "Dual · SIC integrado").trigger("click");
        expect(w.vm.form).toMatchObject({ modalidad: "dual", sic: "requerido", sic_apis: [], sic_sin_score: null, monto_maximo: null, vigencia_dias: "", documentos: [] });
        expect(w.text()).toContain("Instrucciones de evaluación (opcional)");
        expect(w.find("#pol-instrucciones").attributes("required")).toBeUndefined();
        expect(w.find("#pol-instrucciones").attributes("minlength")).toBeUndefined();
    });
    it("heredar copia las condiciones editables, identifica el origen y señala el tope fuera de rango antes de guardar", async () => {
        post.mockClear();
        const w = primera({ modoPolitica: "nueva", herencia });
        await boton(w, "Heredar política anterior").trigger("click");
        expect(w.vm.form).toMatchObject({ origen_politica_id: 22, modalidad: "dual", sic_apis: ["fintech"], vigencia_dias: 30, monto_maximo: 80000, criterio_capacidad: "", confirmacion: false });
        expect(w.vm.form).not.toHaveProperty("referencia_validacion");
        expect(w.text()).toContain("heredada de Producto v1 · Política 2");
        expect(w.text()).toContain("El límite heredado");
        expect(w.text()).toContain("fuera del rango de esta versión");
        expect(w.text()).toContain("Confirmo la política Producto v2 · Política 1 a partir de Producto v1 · Política 2");
        w.vm.form.confirmacion = true;
        await w.get("form").trigger("submit");
        expect(post).not.toHaveBeenCalled();
        w.vm.form.monto_maximo = 40000;
        await w.vm.$nextTick();
        expect(w.text()).not.toContain("El límite heredado");
        await w.get("form").trigger("submit");
        expect(post).toHaveBeenCalledTimes(1);
    });
    it("cambiar de herencia a perfil descarta el origen", async () => {
        const w = primera({ modoPolitica: "nueva", herencia });
        await boton(w, "Heredar política anterior").trigger("click");
        await boton(w, "Individual · revisión manual").trigger("click");
        expect(w.vm.form.origen_politica_id).toBeNull();
        expect(w.vm.form.vigencia_dias).toBe("");
        expect(w.text()).not.toContain("a partir de Producto v1");
    });
});

it("política descarta captura cuando se retira gestión en props compartidas",async()=>{
    const w=render(true);
    await boton(w,"Nueva versión de política").trigger("click");
    w.vm.form.criterio_capacidad="Captura pendiente";
    state.page.props.auth.permissions["manage-origination-productos-crediticios"]=false;
    await w.vm.$nextTick();
    expect(w.text()).not.toContain("Guardar nueva versión de política");
    expect(w.vm.form.criterio_capacidad).toBe("Criterio humano 1");
});

it("política requiere lectura vigente además de gestión",async()=>{
    const w=render(true);await boton(w,"Nueva versión de política").trigger("click");
    state.page.props.auth.permissions["read-productos-crediticios"]=false;await w.vm.$nextTick();
    expect(w.text()).not.toContain("Guardar nueva versión de política");
    post.mockClear();await w.get("form").trigger("submit");expect(post).not.toHaveBeenCalled();
});

it("sin gestión no ofrece perfiles ni herencia aunque exista origen",()=>{
    const w=render(false,{politica:null,politicaSeleccionada:null,herencia,modoPolitica:"nueva"});
    expect(w.text()).not.toContain("Cómo empezar");
    expect(boton(w,"Heredar política anterior")).toBeUndefined();
});
