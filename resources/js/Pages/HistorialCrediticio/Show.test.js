import { flushPromises, mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import ResumenSic from "@/Components/Creditos/ResumenSic.vue";
import Show from "./Show.vue";

vi.mock("@inertiajs/vue3", () => ({
    Link: { props: ["href"], template: '<a :href="href"><slot /></a>' },
    router: { reload: vi.fn() },
    useForm: (data) => ({
        ...data,
        errors: {},
        processing: false,
        reset: vi.fn(),
        clearErrors: vi.fn(),
        post: vi.fn(),
    }),
}));

vi.stubGlobal("route", (name, params) => (params ? `${name}:${JSON.stringify(params)}` : name));

const stubs = {
    AppLayout: { template: '<main><slot name="card-header" /><slot name="card-content" /></main>' },
    PageHeader: { props: ["title", "description"], template: '<header><h1>{{ title }}</h1><slot name="actions" /></header>' },
    ResumenSic: { template: '<div data-stub="resumen-sic" />' },
    SerieFinanciera: true,
    Message: { template: '<div role="alert"><slot /></div>' },
    Tag: { props: ["value"], template: "<span>{{ value }}</span>" },
    Button: { props: ["label"], emits: ["click"], template: '<button type="button" @click="$emit(\'click\')">{{ label }}</button>' },
    Paginator: {
        props: ["first", "rows", "totalRecords"],
        emits: ["page"],
        template: '<nav data-testid="paginator"><button type="button" @click="$emit(\'page\', { first: rows, rows })">Siguiente página</button></nav>',
    },
};

function montar(props) {
    return mount(Show, {
        attachTo: document.body,
        props: {
            consulta: {
                id: 1,
                estado_operacion: "completada",
                ambiente: "qa",
                fecha_consulta: "2026-11-29T18:00:00Z",
                servicio: "Reporte de Crédito + FICO",
                cliente: { id: 1, primer_nombre: "Ana", apellido_paterno: "Prueba" },
            },
            eventos: [],
            puedeConciliar: false,
            ...props,
        },
        global: { mocks: { route: (name, params) => (params ? `${name}:${JSON.stringify(params)}` : name) }, stubs },
    });
}

describe("Detalle de reporte SIC almacenado", () => {
    it("presenta nombres y ejecución del sistema sin IDs de actor ni controles de edición", () => {
        const wrapper = montar({
            resultado: { estado: "sin_score", scores: [], secciones: {} },
            eventos: [
                { id: 1, estado: "preparada", actor: { name: "José" }, automatico: false },
                { id: 2, estado: "completada", actor: { name: "José" }, automatico: true },
                { id: 3, estado: "incierta", actor: null, automatico: true },
                { id: 4, estado: "conciliada_sin_resultado", actor: null, automatico: false },
            ],
        });
        expect(wrapper.text()).toContain("Preparada · José");
        expect(wrapper.text()).toContain("Completada · Sistema · solicitado por José");
        expect(wrapper.text()).toContain("Resultado incierto · Sistema");
        expect(wrapper.text()).toContain("Conciliada sin resultado · Usuario no disponible");
        expect(wrapper.text()).not.toContain("actor #");
        expect(wrapper.find("form").exists()).toBe(false);
        wrapper.unmount();
    });

    it("dibuja medidor semicircular para escala documentada y cambia a valor + modelo para escala desconocida", async () => {
        const wrapper = montar({
            resultado: { estado: "con_score", scores: [{ modelo: "FICO Score", valor: "685" }, { modelo: "Fintech Score", valor: "730" }], secciones: {} },
            resumen: {
                scores: [
                    { modelo: "FICO Score", valor: "685", razones: ["A1"], escala: { documentada: true, medidor: true, minimo: 300, maximo: 850, bandas: [], etiqueta: "Escala documentada: 300 a 850 puntos", nota: "Sin bandas." } },
                    { modelo: "Fintech Score", valor: "730", razones: ["F2"], escala: { documentada: false, medidor: false, motivo: "escala_desconocida", bandas: [], etiqueta: "Escala no documentada", nota: "Escala no documentada." } },
                ],
                secciones_estado: {
                    creditos: { presente: false, cantidad: null, estado: "ausente" },
                    domicilios: { presente: true, cantidad: 0, estado: "cero_registros" },
                    consultas: { presente: false, cantidad: null, estado: "ausente" },
                },
            },
        });

        expect(wrapper.find('[data-testid="sic-score-gauge"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="sic-score-gauge"]').attributes("aria-valuenow")).toBe("685");
        expect(wrapper.find('[data-testid="sic-score-sin-escala"]').exists()).toBe(false);

        const fintechBtn = wrapper.findAll("button.k-sic-selector-btn")[1];
        await fintechBtn.trigger("click");
        expect(wrapper.find('[data-testid="sic-score-gauge"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="sic-score-sin-escala"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="sic-score-value"]').text()).toBe("730");
        expect(wrapper.get('[data-testid="sic-score-model"]').text()).toBe("Fintech Score");
        wrapper.unmount();
    });

    it("distingue estados especiales bloqueo, sin score e incertidumbre sin dibujar medidor", () => {
        for (const [label, extra] of [
            ["Resultado bloqueado", { resultado: { estado: "bloqueado", scores: [{ modelo: "FICO", valor: "0", razones: ["E2"] }], razones: ["E2"], secciones: {} } }],
            ["Sin score positivo utilizable", { resultado: { estado: "sin_score", scores: [], razones: ["E1"], secciones: {} } }],
            ["Resultado incierto", { consulta: { id: 9, estado_operacion: "incierta", ambiente: "qa", cliente: { id: 1, primer_nombre: "Ana" } }, resultado: null }],
        ]) {
            const wrapper = montar(extra);
            expect(wrapper.text()).toContain(label);
            expect(wrapper.find('[data-testid="sic-score-gauge"]').exists()).toBe(false);
            wrapper.unmount();
        }
    });

    it("abre cuentas desde tarjeta, pagina, distingue saldo cero de dato ausente y recupera posición y foco al volver", async () => {
        const scrollTo = vi.fn();
        Object.defineProperty(window, "scrollY", { value: 420, configurable: true });
        vi.stubGlobal("scrollTo", scrollTo);

        const cuentas = Array.from({ length: 7 }, (_, i) => ({
            nombreOtorgante: `Otorgante ${i + 1}`,
            claveUnidadMonetaria: i === 0 ? "US" : "MX",
            saldoActual: i === 0 ? 0 : i === 1 ? null : (i + 1) * 1000,
            saldoVencido: i === 0 ? 0 : i === 1 ? null : 100,
        }));

        const wrapper = montar({
            escenarioQa: { clave: "cdc_rc_fico_score_01", nombre: "Reporte completo", version: 1, procedencia: "cdc_sandbox" },
            volverSolicitud: { id: 44, folio: "MAT-SOL-0044", url: "/solicitudes/44?enfocar=requisitos" },
            resultado: {
                estado: "con_score",
                scores: [{ modelo: "FICO", valor: "680" }],
                secciones: { creditos: cuentas, domicilios: [], consultas: [{ nombreOtorgante: "Banco Uno", fechaConsulta: "2026-10-01" }] },
            },
            resumen: {
                scores: [{ modelo: "FICO", valor: "680", razones: [], escala: { documentada: true, medidor: true, minimo: 300, maximo: 850, bandas: [], etiqueta: "Escala documentada: 300 a 850 puntos", nota: "Ok" } }],
                secciones_estado: {
                    creditos: { presente: true, cantidad: 7, estado: "con_registros" },
                    domicilios: { presente: true, cantidad: 0, estado: "cero_registros" },
                    consultas: { presente: true, cantidad: 1, estado: "con_registros" },
                },
                monedas: [
                    { moneda: "MX", saldo_actual: "25000.00", saldo_vencido: "500.00", cuentas_con_saldo: 5, cuentas_con_vencido: 5, cuentas: cuentas.slice(1) },
                    { moneda: "US", saldo_actual: "0.00", saldo_vencido: "0.00", saldo_actual_cero: true, saldo_vencido_cero: true, cuentas_con_saldo: 1, cuentas_con_vencido: 1, cuentas: [cuentas[0]] },
                ],
                atraso: [{ etiqueta: "Con saldo vencido", cantidad: 5 }],
                consultas_meses: [{ etiqueta: "2026-10", cantidad: 1 }],
                consultas_sin_fecha: 0,
            },
        });

        expect(wrapper.text()).toContain("Volver a MAT-SOL-0044");
        expect(wrapper.get('button[data-section="domicilios"]').text()).toContain("0 registros");

        const cuentasBtn = wrapper.get('button[data-section="creditos"]');
        await cuentasBtn.trigger("click");
        await flushPromises();

        expect(wrapper.find('[data-testid="sic-section-detail"]').exists()).toBe(true);
        expect(wrapper.find('[data-testid="sic-aviso-sintetico"]').exists()).toBe(true);
        expect(wrapper.findAll('[data-testid="sic-detail-item"]')).toHaveLength(5);
        expect(wrapper.text()).toContain("Saldo reportado en cero");
        expect(wrapper.text()).toContain("Dato no informado");

        await wrapper.get('[data-testid="paginator"] button').trigger("click");
        await flushPromises();
        expect(wrapper.findAll('[data-testid="sic-detail-item"]')).toHaveLength(2);

        await wrapper.get('[data-testid="sic-volver-resumen"]').trigger("click");
        await flushPromises();

        expect(wrapper.find('[data-testid="sic-section-detail"]').exists()).toBe(false);
        expect(scrollTo).toHaveBeenCalledWith({ top: 420, behavior: "auto" });
        expect(document.activeElement?.getAttribute("data-section")).toBe("creditos");
        wrapper.unmount();
    });

    it("no dibuja medidor en histórico de procedencia no verificada y preserva el modelo seleccionado al navegar", async () => {
        const historico = montar({
            consulta: { id: 10, estado_operacion: null, status: "success", ambiente: null, cliente: { id: 1, primer_nombre: "Ana" } },
            resultado: { estado: "con_score", scores: [{ modelo: "FICO", valor: "790" }], secciones: {} },
            resumen: {
                scores: [
                    { modelo: "FICO", valor: "790", razones: [], escala: { documentada: true, medidor: true, minimo: 300, maximo: 850, bandas: [], etiqueta: "300-850", nota: "" } },
                ],
            },
        });
        expect(historico.find('[data-testid="sic-score-gauge"]').exists()).toBe(false);
        expect(historico.find('[data-testid="sic-score-sin-escala"]').exists()).toBe(true);
        expect(historico.get('[data-testid="sic-score-value"]').text()).toBe("790");
        historico.unmount();

        const multi = montar({
            resultado: {
                estado: "con_score",
                scores: [{ modelo: "FICO", valor: "680" }, { modelo: "Fintech Score", valor: "730" }],
                secciones: { creditos: [{ nombreOtorgante: "Banco A", claveUnidadMonetaria: "MX", saldoActual: 100 }] },
            },
            resumen: {
                scores: [
                    { modelo: "FICO", valor: "680", razones: ["A1"], escala: { documentada: true, medidor: true, minimo: 300, maximo: 850, bandas: [], etiqueta: "300-850", nota: "" } },
                    { modelo: "Fintech Score", valor: "730", razones: [], escala: { documentada: false, medidor: false, motivo: "escala_desconocida", bandas: [], etiqueta: "Escala no documentada", nota: "" } },
                ],
                secciones_estado: {
                    creditos: { presente: true, cantidad: 1, estado: "con_registros" },
                    domicilios: { presente: false, cantidad: null, estado: "ausente" },
                    consultas: { presente: false, cantidad: null, estado: "ausente" },
                },
            },
        });

        await multi.findAll("button.k-sic-selector-btn")[1].trigger("click");
        expect(multi.get('[data-testid="sic-score-model"]').text()).toBe("Fintech Score");
        // Does not cross-attribute reasons from score #1 onto score #2.
        expect(multi.text()).not.toContain("A1");

        await multi.get('button[data-section="creditos"]').trigger("click");
        await flushPromises();
        await multi.get('[data-testid="sic-volver-resumen"]').trigger("click");
        await flushPromises();
        expect(multi.get('[data-testid="sic-score-model"]').text()).toBe("Fintech Score");

        await multi.setProps({
            consulta: { id: 99, estado_operacion: "completada", ambiente: "qa", cliente: { id: 1, primer_nombre: "Ana" } },
        });
        await flushPromises();
        expect(multi.get('[data-testid="sic-score-model"]').text()).toBe("FICO");
        multi.unmount();
    });

    it("muestra códigos de bloqueo de cualquier score, oculta tarjetas en error y conserva índices, cobertura y estados al filtrar", async () => {
        const bloqueado = montar({
            resultado: {
                estado: "bloqueado",
                scores: [
                    { modelo: "FICO", valor: "0", razones: ["A1"] },
                    { modelo: "FICO 4", valor: "0", razones: ["E2"] },
                ],
                razones: [],
                secciones: {},
            },
        });
        expect(bloqueado.text()).toContain("E2");
        expect(bloqueado.find('[data-testid="sic-score-gauge"]').exists()).toBe(false);
        bloqueado.unmount();

        const errorOp = montar({
            consulta: { id: 12, estado_operacion: "error", ambiente: "qa", codigo_error: "proveedor", cliente: { id: 1, primer_nombre: "Ana" } },
            resultado: { estado: "error", scores: [], secciones: {} },
        });
        expect(errorOp.find('button[data-section="creditos"]').exists()).toBe(false);
        expect(errorOp.find('[data-section="creditos"]').exists()).toBe(false);
        errorOp.unmount();

        const cuentas = [
            { nombreOtorgante: "   ", cuentaActual: "   ", claveUnidadMonetaria: "   ", saldoActual: 0, saldoVencido: null, tipoCredito: " " },
            { nombreOtorgante: "Banco US", claveUnidadMonetaria: "US", saldoActual: 0, saldoVencido: -50, tipoCredito: "TC" },
        ];
        const detalle = montar({
            resultado: {
                estado: "con_score",
                scores: [{ modelo: "FICO", valor: "700" }],
                secciones: {
                    creditos: cuentas,
                    consultas: [{ nombreOtorgante: " ", fechaConsulta: null, tipoCredito: " " }],
                },
            },
            resumen: {
                scores: [{ modelo: "FICO", valor: "700", razones: [], escala: { documentada: true, medidor: true, minimo: 300, maximo: 850, bandas: [], etiqueta: "300-850", nota: "" } }],
                secciones_estado: {
                    creditos: { presente: true, cantidad: 2, estado: "con_registros" },
                    domicilios: { presente: false, cantidad: null, estado: "ausente" },
                    consultas: { presente: true, cantidad: 1, estado: "con_registros" },
                },
                monedas: [
                    { moneda: "Sin moneda informada", saldo_actual: "0.00", saldo_vencido: null, saldo_actual_cero: true, saldo_vencido_cero: false, cuentas_con_saldo: 1, cuentas_con_vencido: 0, cuentas: [cuentas[0]] },
                    { moneda: "US", saldo_actual: "0.00", saldo_vencido: "-50.00", saldo_actual_cero: true, saldo_vencido_cero: false, cuentas_con_saldo: 1, cuentas_con_vencido: 1, cuentas: [cuentas[1]] },
                ],
                atraso: [
                    { etiqueta: "Con saldo vencido", cantidad: 0 },
                    { etiqueta: "Sin saldo vencido", cantidad: 0 },
                    { etiqueta: "Saldo vencido no informado", cantidad: 2 },
                ],
                consultas_meses: [],
                consultas_sin_fecha: 1,
            },
        });

        // Uninformed overdue balances never claim "Sin saldo vencido reportado" and exclude "Sin moneda informada" from currency count.
        const cardCreditos = detalle.get('button[data-section="creditos"]').text();
        expect(cardCreditos).toContain("1 moneda");
        expect(cardCreditos).toContain("Saldo vencido no informado");
        expect(cardCreditos).not.toContain("Sin saldo vencido reportado");

        await detalle.get('button[data-section="creditos"]').trigger("click");
        await flushPromises();
        expect(detalle.text()).toContain("Otorgante no informado");
        expect(detalle.text()).toContain("1 de 1 con dato");
        expect(detalle.text()).toContain("Saldo vencido negativo");

        // Filtering by USD keeps original account numbering ("Cuenta 2", not "Cuenta 1").
        const usdBtn = detalle.findAll("button.k-sic-filter-chip").find((b) => b.text().includes("USD"));
        await usdBtn.trigger("click");
        await flushPromises();
        expect(detalle.findAll('[data-testid="sic-detail-item"]')).toHaveLength(1);
        expect(detalle.get('[data-testid="sic-detail-item"]').text()).toContain("Cuenta 2");
        expect(detalle.get('[data-testid="sic-detail-item"]').text()).not.toContain("Cuenta 1");

        // Undated consultations still display the temporal summary banner.
        await detalle.get('[data-testid="sic-volver-resumen"]').trigger("click");
        await flushPromises();
        await detalle.get('button[data-section="consultas"]').trigger("click");
        await flushPromises();
        expect(detalle.find('[data-testid="sic-consultas-temporal"]').exists()).toBe(true);
        expect(detalle.get('[data-testid="sic-consultas-temporal"]').text()).toContain("Sin fechas válidas");
        detalle.unmount();
    });

    it("reinicia la paginación de ResumenSic al cambiar el resumen de consulta", async () => {
        const cuentas = (prefijo) =>
            Array.from({ length: 10 }, (_, i) => ({ etiqueta: `${prefijo} ${i + 1}`, actual: "100.00", vencido: "0.00" }));
        const wrapper = mount(ResumenSic, {
            props: {
                resumen: {
                    monedas: [{ moneda: "MX", saldo_actual: "1000.00", saldo_vencido: "0.00", cuentas_con_saldo: 10, cuentas_con_vencido: 10, cuentas: cuentas("A") }],
                },
            },
            global: {
                stubs: {
                    Tag: stubs.Tag,
                    Paginator: stubs.Paginator,
                    SerieFinanciera: { props: ["filas"], template: '<div data-testid="serie-primera">{{ filas[0]?.etiqueta }}</div>' },
                },
            },
        });

        expect(wrapper.get('[data-testid="serie-primera"]').text()).toBe("A 1");
        await wrapper.get('[data-testid="paginator"] button').trigger("click");
        expect(wrapper.get('[data-testid="serie-primera"]').text()).toBe("A 9");

        await wrapper.setProps({
            resumen: {
                monedas: [{ moneda: "MX", saldo_actual: "500.00", saldo_vencido: "0.00", cuentas_con_saldo: 10, cuentas_con_vencido: 10, cuentas: cuentas("B") }],
            },
        });
        expect(wrapper.get('[data-testid="serie-primera"]').text()).toBe("B 1");
        wrapper.unmount();
    });
});
