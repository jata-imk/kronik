import { mount } from "@vue/test-utils";
import { reactive, nextTick } from "vue";
import { describe, it, expect, vi } from "vitest";
import Form from "./Form.vue";

vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    useForm: (data) => reactive({ ...data, errors: {}, clearErrors: vi.fn(), processing: false }),
}));
const select = {
    props: ["options", "modelValue", "inputId", "disabled"],
    emits: ["update:modelValue"],
    template:
        '<select :id="inputId" :disabled="disabled" :value="modelValue" @change="$emit(\'update:modelValue\', Number($event.target.value) || $event.target.value)"><option v-for="o in options" :value="o.id ?? o.value">{{ o.label }}</option></select>',
};
const product = (id, metodo, maximo = 24) => ({
    id,
    numero: 1,
    producto: { nombre: `Producto ${id}` },
    monto_minimo: "100",
    monto_maximo: "10000",
    capacidades: {
        problemas: [],
        opciones: {
            metodos_amortizacion: [
                {
                    value: metodo,
                    label: `Etiqueta ${metodo}`,
                    ayuda: "Ayuda recibida del backend",
                },
            ],
            periodicidades: [
                {
                    value: "mensual",
                    label: "Mensual",
                    plazo_minimo: 1,
                    plazo_maximo: maximo,
                    ayuda: "Calendario contractual",
                },
            ],
        },
    },
});
function render(extraStubs = {}, attach = false, propOverrides = {}) {
    return mount(Form, {
        attachTo: attach ? document.body : undefined,
        props: {
            capacidadesCredito: {},
            productos: [
                product(1, "cuota_nivelada"),
                product(2, "capital_fijo", 3),
            ],
            solicitud: {
                id: 1,
                cliente_id: 5,
                producto_version_id: 1,
                metodo: "cuota_nivelada",
                periodicidad: "mensual",
                plazo: 12,
                cliente: { primer_nombre: "Ana" },
                sucursal: { nombre: "Matriz" },
            },
            ...propOverrides,
        },
        global: {
            mocks: { route: () => "/" },
            directives: { "empresa-operacion": {} },
            stubs: {
                AppLayout: {
                    template: '<main><slot name="card-content" /></main>',
                },
                Select: select,
                Message: { template: "<div><slot /></div>" },
                InputText: {
                    props: ["modelValue", "disabled"],
                    emits: ["update:modelValue"],
                    template:
                        '<input :value="modelValue" :disabled="disabled" @input="$emit(\'update:modelValue\', $event.target.value)" />',
                },
                AutoComplete: true,
                Button: true,
                InputNumber: true,
                Textarea: true,
                ...extraStubs,
            },
        },
    });
}
describe("capacidades de solicitud", () => {
    it("muestra etiquetas y ayudas del backend sin reconstruir métodos", () => {
        const wrapper = render();
        expect(wrapper.get("#sol-metodo").text()).toBe(
            "Etiqueta cuota_nivelada",
        );
        expect(wrapper.text()).toContain("Ayuda recibida del backend");
    });
    it("conserva periodicidad compatible y limpia método y plazo incompatibles al cambiar producto", async () => {
        const wrapper = render();
        await wrapper.get("#sol-producto").setValue("2");
        await nextTick();
        expect(wrapper.get("#sol-periodicidad").element.value).toBe("mensual");
        expect(wrapper.get("#sol-plazo").element.value).toBe("");
        expect(wrapper.text()).toContain(
            "selección anterior no está permitida",
        );
        expect(wrapper.get("#sol-metodo").text()).toBe("Etiqueta capital_fijo");
    });
    it("explica duración y política Bullet desde capacidades y limpia la ayuda al cambiar de producto", async () => {
        const wrapper = render();
        const bullet = product(3, "bullet");
        bullet.capacidades.opciones.politicas_interes_bullet = [
            {
                value: "al_vencimiento",
                label: "Intereses al vencimiento",
                ayuda: "Sin capitalización",
            },
        ];
        await wrapper.setProps({
            productos: [product(1, "cuota_nivelada"), bullet],
        });
        await wrapper.get("#sol-producto").setValue("3");
        expect(wrapper.text()).toContain(
            "Número de periodos hasta vencer el capital",
        );
        expect(wrapper.text()).toContain(
            "Intereses al vencimiento. Sin capitalización",
        );
        await wrapper.get("#sol-producto").setValue("1");
        expect(wrapper.text()).not.toContain(
            "Intereses al vencimiento. Sin capitalización",
        );
    });
});
const popover = {
    emits: ["show", "hide"],
    data: () => ({ open: false }),
    methods: {
        toggle() {
            this.open = !this.open;
            this.$emit(this.open ? "show" : "hide");
        },
        hide() {
            this.open = false;
            this.$emit("hide");
        },
    },
    template: '<div v-if="open"><slot /></div>',
};
const destinoStubs = {
    Button: { template: "<button><slot /></button>" },
    Popover: popover,
    Textarea: {
        props: ["modelValue"],
        template: '<textarea :value="modelValue"></textarea>',
    },
};
describe("destino del crédito opcional", () => {
    it("muestra la etiqueta, la indicación Opcional y conserva el límite", () => {
        const wrapper = render(destinoStubs);
        expect(wrapper.get('label[for="sol-destino"]').text()).toBe(
            "Destino del crédito",
        );
        expect(wrapper.get("#sol-destino-opcional").text()).toBe("Opcional");
        const campo = wrapper.get("#sol-destino");
        expect(campo.attributes("maxlength")).toBe("2000");
        expect(campo.attributes("aria-describedby")).toBe(
            "sol-destino-opcional sol-destino-ayuda",
        );
        expect(wrapper.get("#sol-destino-ayuda").text()).toContain(
            "Máximo 2000 caracteres",
        );
    });
    it("abre la ayuda al tocarla y la cierra con Escape devolviendo el foco", async () => {
        const wrapper = render(destinoStubs, true);
        const ayuda = wrapper.get(
            'button[aria-label="Ayuda: Destino del crédito"]',
        );
        await ayuda.trigger("click");
        expect(wrapper.text()).toContain(
            "puedes guardar y enviar la solicitud sin capturarlo",
        );
        await ayuda.trigger("keydown", { key: "Escape", code: "Escape" });
        expect(wrapper.text()).not.toContain("puedes guardar y enviar");
        expect(document.activeElement).toBe(ayuda.element);
        wrapper.unmount();
    });
    it("presenta en español el error de longitud devuelto por el servidor", async () => {
        const wrapper = render(destinoStubs);
        wrapper.vm.form.errors = {
            destino: "El campo destino del crédito no debe exceder 2000 caracteres.",
        };
        await nextTick();
        expect(wrapper.text()).toContain(
            "El campo destino del crédito no debe exceder 2000 caracteres.",
        );
        expect(wrapper.text()).not.toContain("validation.");
        const campo = wrapper.get("#sol-destino");
        expect(campo.attributes("aria-invalid")).toBe("true");
        expect(campo.attributes("aria-describedby")).toBe(
            "sol-destino-opcional sol-destino-ayuda sol-destino-error",
        );
        expect(wrapper.get("#sol-destino-error").text()).toBe(
            "El campo destino del crédito no debe exceder 2000 caracteres.",
        );
    });
});
describe("fecha estimada de desembolso", () => {
    it("propone en solicitud nueva el valor del servidor sin usar el reloj del navegador", () => {
        const wrapper = render({}, false, {
            solicitud: null,
            fechaEstimadaInicial: "2026-11-28",
        });
        expect(wrapper.get("#sol-fecha").element.value).toBe("2026-11-28");
        expect(wrapper.get("#sol-fecha").attributes("type")).toBe("date");
        expect(wrapper.get("#sol-fecha").attributes("aria-describedby")).toBe(
            "sol-fecha-ayuda",
        );
    });
    it("no propone fecha al editar un borrador con fecha guardada ni con fecha vacía", () => {
        const conFecha = render({}, false, {
            fechaEstimadaInicial: "2026-11-29",
            solicitud: {
                id: 1,
                cliente_id: 5,
                producto_version_id: 1,
                metodo: "cuota_nivelada",
                periodicidad: "mensual",
                plazo: 12,
                fecha_estimada: "2026-11-10",
                cliente: { primer_nombre: "Ana" },
                sucursal: { nombre: "Matriz" },
            },
        });
        expect(conFecha.get("#sol-fecha").element.value).toBe("2026-11-10");

        const sinFecha = render({}, false, {
            fechaEstimadaInicial: "2026-11-29",
            solicitud: {
                id: 2,
                cliente_id: 5,
                fecha_estimada: null,
                cliente: { primer_nombre: "Ana" },
                sucursal: { nombre: "Matriz" },
            },
        });
        expect(sinFecha.get("#sol-fecha").element.value).toBe("");
    });
    it("conserva la fecha editada ante error de validación aunque cambien los props y muestra el error junto al campo", async () => {
        const wrapper = render({}, false, {
            solicitud: null,
            fechaEstimadaInicial: "2026-11-28",
        });
        await wrapper.get("#sol-fecha").setValue("2026-11-10");
        await wrapper.setProps({ fechaEstimadaInicial: "2026-11-29" });
        wrapper.vm.form.errors = {
            fecha_estimada:
                "El campo fecha estimada de desembolso debe tener el formato Y-m-d y ser una fecha válida.",
        };
        await nextTick();
        expect(wrapper.get("#sol-fecha").element.value).toBe("2026-11-10");
        expect(wrapper.get("#sol-fecha").attributes("aria-invalid")).toBe("true");
        expect(wrapper.get("#sol-fecha").attributes("aria-describedby")).toBe(
            "sol-fecha-ayuda sol-fecha-error",
        );
        expect(wrapper.get("#sol-fecha-error").text()).toContain(
            "fecha estimada de desembolso",
        );
        expect(wrapper.get("#sol-fecha-error").text()).not.toContain(
            "validation.",
        );
    });
});

it("solo permite elegir opcionales y descarta la selección al cambiar de versión", async () => {
    const primero = product(1, "cuota_nivelada");
    primero.cargos = [
        { id: 10, nombre: "Apertura", obligatoria: true, importe: "15", cobro: "financiada" },
        { id: 11, nombre: "Adicional", obligatoria: false, importe: "10", cobro: "cada_pago" },
    ];
    const wrapper = render({}, false, { productos: [primero, product(2, "capital_fijo")] });
    const selector = 'fieldset input[type="checkbox"]';
    expect(wrapper.findAll(selector)).toHaveLength(1);
    await wrapper.get(selector).setValue(true);
    await wrapper.get("#sol-producto").setValue("2");
    expect(wrapper.find(selector).exists()).toBe(false);
    await wrapper.get("#sol-producto").setValue("1");
    expect(wrapper.get(selector).element.checked).toBe(false);
    wrapper.unmount();
});
