import { flushPromises, mount } from "@vue/test-utils";
import axios from "axios";
import { describe, expect, it, vi } from "vitest";
import Create from "./Create.vue";
import Index from "./Index.vue";
import Show from "./Show.vue";

const { getMock, postMock, reloadMock } = vi.hoisted(() => ({
    getMock: vi.fn(),
    postMock: vi.fn(),
    reloadMock: vi.fn(),
}));

vi.mock("@inertiajs/vue3", () => ({
    Link: { props: ["href"], template: '<a :href="href"><slot /></a>' },
    router: { get: getMock, post: postMock, reload: reloadMock },
    useForm: () => ({
        processing: false,
        errors: {},
        transform: (fn) => ({ post: postMock, fn }),
        post: postMock,
        clearErrors: vi.fn(),
        reset: vi.fn(),
    }),
    usePage: () => ({
        props: {
            auth: { is_super_admin: false, permissions: {} },
            empresaOperacion: {
                estatus: "activa",
                capacidades: { documentar: true },
            },
        },
    }),
}));

vi.mock("axios", () => ({
    default: { get: vi.fn(), post: vi.fn(), isCancel: () => false },
}));
vi.stubGlobal(
    "route",
    (name, params) => `${name}:${JSON.stringify(params ?? {})}`,
);

const stubs = {
    AppLayout: {
        template:
            '<div><slot name="card-header" /><slot name="card-content" /></div>',
    },
    PageHeader: {
        props: ["title"],
        template: '<div><h1>{{ title }}</h1><slot name="actions" /></div>',
    },
    EmpresaOperacionBanner: { template: "<div />" },
    ConsultaSucursalFilter: {
        props: ["modelValue", "sucursales"],
        template: '<div data-testid="scope-filter" />',
    },
    PrivateDocumentViewer: {
        props: ["visible", "url", "downloadUrl", "name"],
        template: '<div data-testid="pdf-viewer" :data-visible="visible" />',
    },
    SimulationTaxSummary: { template: '<div data-testid="tax-summary" />' },
    Button: {
        props: ["label", "disabled", "href", "loading"],
        emits: ["click"],
        template:
            '<button :disabled="disabled" @click="$emit(\'click\')">{{ label }}</button>',
    },
    Message: { template: '<div role="alert"><slot /></div>' },
    Tag: { props: ["value"], template: "<span>{{ value }}</span>" },
    InputText: {
        props: ["modelValue"],
        template: '<input :value="modelValue" />',
    },
    InputNumber: {
        props: ["modelValue"],
        template: '<input :value="modelValue" />',
    },
    Checkbox: {
        props: ["modelValue", "disabled", "inputId"],
        template:
            '<input type="checkbox" :id="inputId" :checked="modelValue" :disabled="disabled" />',
    },
    Select: {
        props: [
            "modelValue",
            "options",
            "optionLabel",
            "optionValue",
            "inputId",
            "placeholder",
            "showClear",
            "fluid",
        ],
        template: "<select />",
    },
    DataTable: {
        props: ["value"],
        template:
            '<div><div v-for="(row, i) in value" :key="i">{{ row.folio ?? row.numero }}</div></div>',
    },
    Column: { template: "<div />" },
};

describe("Cotizaciones · Index y Show", () => {
    it("consulta histórica en Show oculta mutaciones a lectores y muestra comparación interna y huellas", () => {
        const wrapper = mount(Show, {
            props: {
                cotizacion: {
                    id: 10,
                    folio: "MTZ-COT-000010",
                    fecha_emision: "2026-12-20",
                    sucursal: { id: 1, nombre: "Matriz" },
                    destinatario: {
                        nombre_visible_pdf: "Cliente Demo",
                        mostrar_nombre_pdf: true,
                        atendio_visible_pdf: null,
                    },
                    producto: {
                        producto_nombre: "Crédito Simple",
                        version_numero: 2,
                        moneda: "MXN",
                    },
                    condiciones: {
                        tasas: {
                            tasa_ordinaria_anual: {
                                base: "36.00",
                                efectiva: "24.00",
                            },
                            tasa_moratoria_anual: {
                                base: "72.00",
                                efectiva: "48.00",
                            },
                        },
                        comisiones: [],
                    },
                    fiscalidad_estado: "sin_determinar",
                    cat_disponible: false,
                    cat_visible: null,
                    cat_etiqueta: "CAT efectivo informativo del escenario",
                    cat_leyenda: "CAT no aplicable según configuración.",
                    resultado: {
                        escenario: {
                            monto_solicitado: "10000.00",
                            saldo_financiado: "10000.00",
                            efectivo_entregado: "10000.00",
                        },
                        total_pagar: "11000.00",
                        tabla: [{ numero: 0 }, { numero: 1 }],
                    },
                    huellas: {
                        condiciones_hash: "a".repeat(64),
                        escenario_hash: "b".repeat(64),
                        archivo_hash: "c".repeat(64),
                        producto_snapshot_hash: "d".repeat(64),
                    },
                    documento: {
                        id: "uuid-1",
                        estado: "generado",
                        view_url: "/cotizaciones/10/pdf/ver",
                        download_url: null,
                    },
                    capacidades: {
                        puede_ver_pdf: true,
                        puede_descargar_pdf: false,
                        puede_reintentar: false,
                        puede_crear_derivada: false,
                    },
                },
            },
            global: {
                stubs,
                mocks: {
                    route: (name, params) =>
                        `${name}:${JSON.stringify(params ?? {})}`,
                },
                directives: { "empresa-operacion": () => {} },
            },
        });

        expect(wrapper.text()).toContain("MTZ-COT-000010");
        expect(wrapper.text()).toContain("Fiscalidad sin determinar");
        expect(wrapper.text()).toContain("CAT no disponible");
        expect(wrapper.text()).toContain("36.00%");
        expect(wrapper.text()).toContain("24.00%");
        expect(wrapper.text()).toContain("Ver PDF");
        expect(wrapper.text()).not.toContain("Descargar PDF");
        expect(wrapper.text()).not.toContain("Reintentar PDF");
        expect(wrapper.text()).not.toContain("Nueva basada en esta");
    });

    it("Index muestra aviso cuando falta folio exacto y oculta Nueva cotización sin permiso de creación", async () => {
        const wrapper = mount(Index, {
            props: {
                cotizaciones: {
                    data: [],
                    current_page: 1,
                    last_page: 1,
                    total: 0,
                },
                filters: { scope: "current", requiereSucursal: false },
                sucursales: [{ id: 1, nombre: "Matriz" }],
                puedeCrear: false,
            },
            global: {
                stubs,
                mocks: {
                    route: (name, params) =>
                        `${name}:${JSON.stringify(params ?? {})}`,
                },
                directives: { "empresa-operacion": () => {} },
            },
        });

        expect(wrapper.text()).not.toContain("Nueva cotización");
        const forms = wrapper.findAll("form");
        await forms[1].trigger("submit");
        expect(wrapper.text()).toContain(
            "Escribe un folio exacto para recuperar su cotización.",
        );
    });

    it("Create deshabilita impuestos con fiscalidad incompleta y descarta respuestas tardías de simulación", async () => {
        let resolveFirst;
        let resolveSecond;
        axios.post
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveFirst = resolve;
                    }),
            )
            .mockImplementationOnce(
                () =>
                    new Promise((resolve) => {
                        resolveSecond = resolve;
                    }),
            );

        const wrapper = mount(Create, {
            props: {
                versiones: [
                    {
                        id: 5,
                        producto_nombre: "Crédito Simple",
                        producto_clave: "CS",
                        numero: 1,
                        moneda: "MXN",
                        monto_minimo: "5000.00",
                        monto_maximo: "50000.00",
                        tasa_ordinaria_anual: "36.00",
                        tasa_moratoria_anual: "72.00",
                        cat_aplica: false,
                        cat_no_aplica_motivo: "Sin CAT aplicable en prueba.",
                        fiscalidad: {
                            uso: "ninguno",
                            ordinario: { tratamiento: "no_definido" },
                        },
                        capacidades: {
                            opciones: {
                                periodicidades: [
                                    {
                                        value: "mensual",
                                        label: "Mensual",
                                        plazo_minimo: 3,
                                        plazo_maximo: 12,
                                        plazo_predeterminado: 6,
                                    },
                                ],
                                metodos_amortizacion: [
                                    {
                                        value: "cuota_nivelada",
                                        label: "Cuota nivelada",
                                    },
                                ],
                            },
                        },
                        comisiones: [],
                    },
                ],
                plantillas: [],
                sucursalActiva: { id: 1, nombre: "Matriz" },
                prefill: { fecha: "2026-12-20" },
            },
            global: {
                stubs,
                mocks: {
                    route: (name, params) =>
                        `${name}:${JSON.stringify(params ?? {})}`,
                },
                directives: { "empresa-operacion": () => {} },
            },
        });

        const taxCheckbox = wrapper.find("#cot-incluir-impuestos");
        expect(taxCheckbox.attributes("disabled")).toBeDefined();
        expect(wrapper.text()).toContain("anterior a impuestos");

        const previewBtn = wrapper
            .findAll("button")
            .find((b) => b.text() === "Calcular vista previa");
        await previewBtn.trigger("click");
        await previewBtn.trigger("click");

        // Second request resolves first with 22222.00, then stale first request resolves with 11111.00
        resolveSecond({
            data: {
                total_pagar: "22222.00",
                total_intereses: "2222.00",
                escenario: {
                    monto_solicitado: "5000.00",
                    saldo_financiado: "5000.00",
                    efectivo_entregado: "5000.00",
                },
                cat_disponible: false,
                cat_etiqueta: "CAT informativo",
                cat_leyenda_visible: "CAT no aplicable.",
            },
        });
        await flushPromises();
        expect(wrapper.text()).toContain("22,222.00");

        resolveFirst({
            data: {
                total_pagar: "11111.00",
                total_intereses: "1111.00",
                escenario: {
                    monto_solicitado: "5000.00",
                    saldo_financiado: "5000.00",
                    efectivo_entregado: "5000.00",
                },
                cat_disponible: false,
                cat_etiqueta: "CAT informativo",
                cat_leyenda_visible: "CAT no aplicable.",
            },
        });
        await flushPromises();
        expect(wrapper.text()).toContain("22,222.00");
        expect(wrapper.text()).not.toContain("11,111.00");
    });
});
