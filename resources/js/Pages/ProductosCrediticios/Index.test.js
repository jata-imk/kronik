import { shallowMount } from "@vue/test-utils";
import { reactive } from "vue";
import { describe, expect, it, vi } from "vitest";
import Index from "./Index.vue";

const { submit, state } = vi.hoisted(() => ({ submit: vi.fn(), state:{page:null} }));
vi.mock("@inertiajs/vue3", async importOriginal => {
    const { useForm } = await importOriginal();
    return {
    Link: { template: "<a><slot /></a>" }, router: { get: vi.fn() },
    usePage: () => state.page,
    useForm: data => {
        const form = useForm(data);
        Object.assign(form, { cancel: vi.fn(), submit });
        return form;
    },
    };
});
vi.mock("@/Composables/useListadoServidor", () => ({ useListadoServidor: () => ({ visit: vi.fn() }) }));
vi.mock("primevue/useconfirm", () => ({ useConfirm: () => ({}) }));
vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
const version = (id = 1) => ({ id, numero: id, estado: "activa", puede_editar: false, usos_count: 0, fiscalidad: null, periodicidades: [], comisiones: [], reglas: { metodos_amortizacion: [], permite_prepago_parcial: true } });
const product = selected => ({ id: 10, clave: "QA", nombre: `Producto ${selected.id}`, versiones: [selected], ultimaVersion: selected, versionSeleccionada: selected });
function render(selected = version(), modo = "consulta") {
    state.page=reactive({props:{auth:{permissions:{"update-productos-crediticios":true,"create-productos-crediticios":true}},listado:{}}});
    return shallowMount(Index, {
        props: { productoSeleccionado: product(selected), productos: [], modoVersion: modo, capacidadesCredito: {
            catalogo: { periodicidades: [], metodos_amortizacion: [], aplicaciones_prepago: [] },
            configuracion: { opciones: { periodicidades: [], metodos_amortizacion: [], aplicaciones_prepago: [], convenciones_interes: [] }, predeterminados: {} },
        } },
        global: { renderStubDefaultSlot: true, directives: { tooltip: {} }, mocks: { route: () => "/" }, stubs: {
            AppLayout: { template: '<main><slot name="card-content" /></main>' },
            Dialog: { props: ["visible", "header"], template: '<section v-if="visible"><h2>{{ header }}</h2><slot /></section>' },
            Button: { props: ["label", "type"], template: '<button :type="type || \'button\'">{{ label }}</button>' },
        } },
    });
}
describe("editor de producto", () => {
    it("editar solo un valor anidado detecta cambios y cancelar el descarte conserva el editor", async () => {
        const draft = { ...version(), estado: "borrador", puede_editar: true, monto_minimo: 5000, monto_maximo: 10000, tasa_ordinaria_anual: 36, tasa_moratoria_anual: 72 };
        const wrapper = render(draft, "edicion");
        await wrapper.vm.$nextTick();
        expect(wrapper.vm.form.isDirty).toBe(false);
        wrapper.vm.form.version.monto_minimo = 5500;
        await wrapper.vm.$nextTick();
        expect(wrapper.vm.form.isDirty).toBe(true);
        const confirm = vi.spyOn(window, "confirm").mockReturnValue(false);
        wrapper.vm.closeEditor();
        expect(wrapper.vm.editorVisible).toBe(true);
        expect(wrapper.vm.form.version.monto_minimo).toBe(5500);
        confirm.mockRestore();
        wrapper.unmount();
    });
    it("consulta una versión protegida sin envío ni controles de mutación", async () => {
        submit.mockClear();
        const wrapper = render();
        expect(wrapper.text()).toContain("Consultar versión 1");
        expect(wrapper.text()).not.toContain("Guardar borrador");
        await wrapper.get("#product-editor form").trigger("submit");
        expect(submit).not.toHaveBeenCalled();
        await wrapper.setProps({ productoSeleccionado: product(version(2)) });
        expect(wrapper.text()).toContain("Consultar versión 2");
        expect(wrapper.text()).not.toContain("Consultar versión 1");
        await wrapper.setProps({ modoVersion: null });
        expect(wrapper.find("#product-editor form").exists()).toBe(false);
    });
    it("no borra errores ni captura ante una recarga de validación del mismo borrador", async () => {
        const draft = { ...version(), estado: "borrador", puede_editar: true, monto_minimo: 5000, monto_maximo: 10000, tasa_ordinaria_anual: 36, tasa_moratoria_anual: 72 };
        const wrapper = render(draft, "edicion");
        wrapper.vm.form.nombre = "Captura sin guardar";
        wrapper.vm.form.errors.nombre = "Revisa el nombre";
        await wrapper.setProps({ productoSeleccionado: product({ ...draft }) });
        expect(wrapper.vm.form.nombre).toBe("Captura sin guardar");
        expect(wrapper.vm.form.errors.nombre).toBe("Revisa el nombre");
        await wrapper.setProps({ productoSeleccionado: product({ ...draft, estado: "activa", puede_editar: false }) });
        expect(wrapper.text()).toContain("Consultar versión 1");
        expect(wrapper.text()).not.toContain("Guardar borrador");
    });
});

it("retira edición cuando solo se recargan permisos compartidos",async()=>{
 const draft={...version(),estado:"borrador",puede_editar:true,reglas:{metodos_amortizacion:[]}};
 const w=render(draft,"edicion");expect(w.text()).toContain("Guardar borrador");
 state.page.props.auth.permissions["update-productos-crediticios"]=false;
 await w.vm.$nextTick();expect(w.text()).toContain("Consultar versión");expect(w.text()).not.toContain("Guardar borrador");
});

it("cierra alta y cancela envío al retirar creación en recarga parcial",async()=>{
 const w=render();w.vm.openCreate();await w.vm.$nextTick();expect(w.vm.editorVisible).toBe(true);
 state.page.props.auth.permissions["create-productos-crediticios"]=false;await w.vm.$nextTick();
 expect(w.vm.editorVisible).toBe(false);submit.mockClear();w.vm.submit();expect(submit).not.toHaveBeenCalled();
});

it("la respuesta de una acción tras cerrar no reabre la consulta descartada",async()=>{
 const v=version();const w=render(v);w.vm.closeEditor();await w.vm.$nextTick();
 await w.setProps({productoSeleccionado:product({...v})});expect(w.vm.editorVisible).toBe(false);
 w.vm.requestVersion(v);await w.setProps({productoSeleccionado:product({...v})});expect(w.vm.editorVisible).toBe(true);
});


it("impide abrir simulación desde cualquier acceso si la versión tiene problemas de capacidad", async () => {
    const v = { ...version(), capacidades: { problemas: ["Solo borrador"], motor_calculo_version: 2, opciones: {} } };
    const w = render(v);
    w.vm.openSimulator(v);
    await w.vm.$nextTick();
    expect(w.vm.simulatorVisible).toBe(false);
});

it("prellena cada alta respetando cero sin reemplazar captura ni el valor del origen", async () => {
    const draft = { ...version(), estado: "borrador", puede_editar: true, dias_gracia_mora: 7 };
    const w = render(draft, "edicion");
    await w.setProps({ nuevoProductoDefaults: { dias_gracia_mora: 0 } });
    expect(w.vm.form.version.dias_gracia_mora).toBe(7);
    w.vm.openCreate();
    expect(w.vm.form.version.dias_gracia_mora).toBe(0);
    w.vm.form.version.dias_gracia_mora = 5;
    await w.setProps({ nuevoProductoDefaults: { dias_gracia_mora: 9 } });
    expect(w.vm.form.version.dias_gracia_mora).toBe(5);
    w.vm.openCreate();
    expect(w.vm.form.version.dias_gracia_mora).toBe(9);
    await w.setProps({ nuevoProductoDefaults: {} });
    w.vm.openCreate();
    expect(w.vm.form.version.dias_gracia_mora).toBe(3);
});

it("el editor de la versión incluye la pestaña Originación con el resumen de su política", () => {
    const originacion = { estado: "pendiente", existe: false, mensaje: "Política pendiente." };
    const w = render({ ...version(), originacion });
    expect(w.text()).toContain("Originación");
    const tab = w.findComponent({ name: "ProductoOriginacionTab" });
    expect(tab.exists()).toBe(true);
    expect(tab.props("version").originacion).toEqual(originacion);
});
