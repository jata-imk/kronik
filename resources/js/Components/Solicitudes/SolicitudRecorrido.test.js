import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import SolicitudRecorrido from "./SolicitudRecorrido.vue";

vi.mock("@inertiajs/vue3", () => ({
    Link: { props: ["href"], template: '<a :href="href"><slot /></a>' },
}));
vi.stubGlobal("route", (name) => `/${name}`);

const etapa = (clave, titulo, estado, extra = {}) => ({
    clave,
    titulo,
    icono: "pi pi-circle",
    estado,
    actual: false,
    detalle: null,
    destino: null,
    ...extra,
});

function recorrido(overrides = {}) {
    return {
        etapas: [
            etapa("solicitud", "Solicitud", "completada", {
                destino: {
                    ancla: "estado",
                    etiqueta: "Ver estado de la solicitud",
                },
            }),
            etapa("revision", "Revisión", "en_curso", {
                actual: true,
                destino: {
                    ancla: "requisitos",
                    etiqueta: "Ver requisitos de la revisión",
                },
            }),
            etapa("aprobacion", "Aprobación", "pendiente"),
            etapa("formalizacion", "Formalización y firma", "pendiente"),
            etapa("desembolso", "Desembolso", "pendiente"),
        ],
        actual: {
            etapa: "revision",
            estado_label: "En revisión",
            mensaje: "Revisión 1: 2 de 3 frentes pendientes.",
            aviso: null,
            accion_principal: {
                ancla: "evaluacion",
                etiqueta: "Registrar evaluación",
            },
            quien_resuelve: null,
        },
        revision: {
            numero: 1,
            pistas: [
                {
                    clave: "documentos",
                    titulo: "Documentos",
                    estado: "cumplido",
                    detalle: "Documentos requeridos validados.",
                    accion: null,
                    tipo_accion: null,
                    quien_resuelve: null,
                },
                {
                    clave: "sic",
                    titulo: "SIC",
                    estado: "no_aplica",
                    detalle: "Revisión manual.",
                    accion: null,
                    tipo_accion: null,
                    quien_resuelve: null,
                },
                {
                    clave: "evaluacion",
                    titulo: "Evaluación",
                    estado: "pendiente",
                    detalle: "Falta dictamen.",
                    accion: {
                        ancla: "evaluacion",
                        etiqueta: "Registrar evaluación",
                    },
                    tipo_accion: "resolver",
                    quien_resuelve: null,
                },
                {
                    clave: "pld",
                    titulo: "PLD",
                    estado: "pendiente",
                    detalle: "Falta dictamen.",
                    accion: null,
                    tipo_accion: null,
                    quien_resuelve: "Responsable de cumplimiento",
                },
            ],
        },
        ...overrides,
    };
}

const montar = (datos = recorrido()) =>
    mount(SolicitudRecorrido, { props: { recorrido: datos } });

describe("Recorrido de la solicitud", () => {
    it("usa semántica de progreso con una sola etapa actual y texto de estado visible", () => {
        const wrapper = montar();
        const lista = wrapper.get("ol");
        expect(lista.attributes("aria-label")).toBe(
            "Etapas de solicitud a desembolso",
        );
        expect(wrapper.findAll("li.k-recorrido-paso")).toHaveLength(5);
        const actuales = wrapper.findAll('[aria-current="step"]');
        expect(actuales).toHaveLength(1);
        expect(actuales[0].text()).toContain("Etapa 2 de 5:");
        expect(actuales[0].text()).toContain("Revisión");
        expect(actuales[0].text()).toContain("Etapa actual");
        expect(wrapper.findAll("li.k-recorrido-paso")[0].text()).toContain(
            "Completada",
        );
        expect(wrapper.findAll("li.k-recorrido-paso")[2].text()).toContain(
            "Pendiente",
        );
        expect(wrapper.get(".k-recorrido-kicker").text()).toBe(
            "Etapa 2 de 5 · Revisión",
        );
    });

    it("solo las etapas con destino autorizado son interactivas", async () => {
        const wrapper = montar();
        const pasos = wrapper.findAll("li.k-recorrido-paso");
        expect(pasos[0].find("button").exists()).toBe(true);
        for (const paso of pasos.slice(2)) {
            expect(paso.find("a").exists()).toBe(false);
            expect(paso.find("button").exists()).toBe(false);
        }
        await pasos[0].get("button").trigger("click");
        expect(wrapper.emitted("enfocar")).toEqual([["estado"]]);
    });

    it("las rutas autorizadas se presentan como enlaces y las anclas emiten el enfoque", async () => {
        const datos = recorrido();
        datos.etapas[3] = {
            ...datos.etapas[3],
            estado: "completada",
            destino: {
                ruta: "solicitudes.paquete.show",
                parametros: { solicitud: 1 },
                etiqueta: "Abrir formalización y firma",
            },
        };
        const wrapper = montar(datos);
        expect(
            wrapper
                .findAll("li.k-recorrido-paso")[3]
                .get("a")
                .attributes("href"),
        ).toBe("/solicitudes.paquete.show");
        await wrapper.get(".k-recorrido-boton").trigger("click");
        expect(wrapper.emitted("enfocar")).toEqual([["evaluacion"]]);
    });

    it("despliega el recorrido completo con un control accesible", async () => {
        const wrapper = montar();
        const toggle = wrapper.get(".k-recorrido-toggle");
        expect(toggle.attributes("aria-expanded")).toBe("false");
        expect(toggle.attributes("aria-controls")).toBe(
            wrapper.get("ol").attributes("id"),
        );
        expect(wrapper.get("nav").attributes("data-expandido")).toBe("false");
        await toggle.trigger("click");
        expect(toggle.attributes("aria-expanded")).toBe("true");
        expect(wrapper.get("nav").attributes("data-expandido")).toBe("true");
        expect(toggle.text()).toContain("Ocultar etapas");
    });

    it("muestra los frentes paralelos con su estado y quién resuelve lo reservado a otro rol", () => {
        const wrapper = montar();
        const pistas = wrapper.findAll(".k-recorrido-pista");
        expect(pistas.map((p) => p.attributes("data-estado"))).toEqual([
            "cumplido",
            "no_aplica",
            "pendiente",
            "pendiente",
        ]);
        expect(pistas[0].text()).toContain("Cumplido");
        expect(pistas[1].text()).toContain("No aplica");
        expect(pistas[3].text()).toContain(
            "Lo resuelve: Responsable de cumplimiento",
        );
        expect(wrapper.text()).toContain("Revisión 1 · frentes en paralelo");
    });

    it("presenta avisos, quién resuelve y omite la acción principal cuando no está autorizada", () => {
        const datos = recorrido({
            revision: null,
            actual: {
                etapa: "formalizacion",
                estado_label: "Aprobación vencida",
                mensaje: "Se necesita una nueva revisión.",
                aviso: {
                    tipo: "vencida",
                    texto: "La aprobación venció el 01/11/2026.",
                    accion: {
                        ruta: "solicitudes.show",
                        parametros: {},
                        etiqueta: "Consultar motivo",
                    },
                },
                accion_principal: null,
                quien_resuelve: "Revisor de solicitudes",
            },
        });
        datos.etapas[2] = { ...datos.etapas[2], estado: "vencida" };
        const wrapper = montar(datos);
        expect(wrapper.find(".k-recorrido-boton").exists()).toBe(false);
        expect(wrapper.get(".k-recorrido-aviso").attributes("data-tipo")).toBe(
            "vencida",
        );
        expect(wrapper.get(".k-recorrido-aviso").text()).toContain(
            "La aprobación venció el 01/11/2026.",
        );
        expect(wrapper.get(".k-recorrido-aviso a").text()).toBe(
            "Consultar motivo",
        );
        expect(wrapper.text()).toContain(
            "Quién lo resuelve: Revisor de solicitudes",
        );
        expect(wrapper.findAll("li.k-recorrido-paso")[2].text()).toContain(
            "Vencida",
        );
        expect(wrapper.find(".k-recorrido-pistas").exists()).toBe(false);
        expect(wrapper.findAll(".k-recorrido-aviso")).toHaveLength(1);
    });

    it("reserva el estilo de etapa actual para una sola etapa", () => {
        const wrapper = montar();
        expect(wrapper.findAll('li[data-actual="true"]')).toHaveLength(1);
        expect(
            wrapper.get('li[data-actual="true"]').attributes("data-estado"),
        ).toBe("en_curso");
    });
});
