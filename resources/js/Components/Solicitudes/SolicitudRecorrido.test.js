import { mount } from "@vue/test-utils";
import { describe, expect, it, vi } from "vitest";
import SolicitudRecorrido from "./SolicitudRecorrido.vue";

vi.mock("@inertiajs/vue3", () => ({
    Link: { props: ["href"], template: '<a :href="href"><slot /></a>' },
}));
vi.stubGlobal("route", (name) => `/${name}`);

const etapa = (clave, titulo, estado, extra = {}) => ({ clave, titulo, icono: "pi pi-circle", estado, actual: false, detalle: null, destino: null, ...extra });

function recorrido(overrides = {}) {
    return {
        etapas: [
            etapa("solicitud", "Solicitud", "completada", { destino: { ancla: "estado", etiqueta: "Ver estado de la solicitud" } }),
            etapa("revision", "Revisión", "en_curso", { actual: true, destino: { ancla: "requisitos", etiqueta: "Ver requisitos de la revisión" } }),
            etapa("aprobacion", "Aprobación", "pendiente"),
            etapa("formalizacion", "Formalización y firma", "pendiente"),
            etapa("desembolso", "Desembolso", "pendiente"),
        ],
        actual: { etapa: "revision", estado_label: "Faltan 2 tareas para aprobar", aviso: null, accion_principal: { ancla: "evaluacion", etiqueta: "Registrar evaluación" } },
        revision: {
            pistas: [
                { clave: "documentos", titulo: "Documentos", estado: "cumplido", detalle: "Validados", accion: null, tipo_accion: null },
                { clave: "sic", titulo: "SIC", estado: "no_aplica", detalle: "No requerido", accion: null, tipo_accion: null },
                { clave: "evaluacion", titulo: "Evaluación", estado: "pendiente", detalle: "Falta dictamen", accion: { ancla: "evaluacion", etiqueta: "Registrar evaluación" }, tipo_accion: "resolver" },
                { clave: "pld", titulo: "PLD", estado: "bloqueado", detalle: "Bloqueada", accion: null, tipo_accion: null },
            ],
        },
        ...overrides,
    };
}

const message = { props: ["severity", "icon", "size"], template: '<div class="p-message" :data-severity="severity" :data-size="size"><slot /></div>' };
const montar = (datos = recorrido()) => mount(SolicitudRecorrido, {
    props: { recorrido: datos },
    global: { stubs: { Message: message }, directives: { tooltip: {} } },
});

describe("Recorrido de la solicitud", () => {
    it("usa semántica de progreso con una sola etapa actual y estados de una palabra", () => {
        const wrapper = montar();
        expect(wrapper.get("ol").attributes("aria-label")).toBe("Etapas de solicitud a desembolso");
        const pasos = wrapper.findAll("li.k-recorrido-paso");
        expect(pasos).toHaveLength(5);
        const actuales = wrapper.findAll('[aria-current="step"]');
        expect(actuales).toHaveLength(1);
        expect(actuales[0].text()).toContain("Etapa 2 de 5:");
        expect(pasos[1].get(".k-recorrido-paso-estado").text()).toBe(", Actual");
        expect(pasos[0].get(".k-recorrido-paso-estado").text()).toBe(", Completada");
        expect(pasos[2].get(".k-recorrido-paso-estado").text()).toBe(", Pendiente");
        expect(wrapper.get(".k-recorrido-estado").text()).toBe("Faltan 2 tareas para aprobar");
    });

    it("un estado distinto de en curso en la etapa actual se anuncia como etapa actual", () => {
        const datos = recorrido();
        datos.etapas[1] = { ...datos.etapas[1], estado: "bloqueada" };
        const paso = montar(datos).findAll("li.k-recorrido-paso")[1];
        expect(paso.get(".k-recorrido-paso-estado").text()).toContain("Bloqueada");
        expect(paso.get(".k-recorrido-paso-estado").text()).toContain("etapa actual");
    });

    it("solo las etapas con destino autorizado son interactivas", async () => {
        const wrapper = montar();
        const pasos = wrapper.findAll("li.k-recorrido-paso");
        for (const paso of pasos.slice(2)) {
            expect(paso.find("a").exists()).toBe(false);
            expect(paso.find("button").exists()).toBe(false);
        }
        await pasos[0].get("button").trigger("click");
        expect(wrapper.emitted("enfocar")).toEqual([["estado"]]);
    });

    it("las rutas autorizadas se presentan como enlaces y las anclas emiten el enfoque", async () => {
        const datos = recorrido();
        datos.etapas[3] = { ...datos.etapas[3], estado: "completada", destino: { ruta: "solicitudes.paquete.show", parametros: { solicitud: 1 }, etiqueta: "Abrir formalización y firma" } };
        const wrapper = montar(datos);
        expect(wrapper.findAll("li.k-recorrido-paso")[3].get("a").attributes("href")).toBe("/solicitudes.paquete.show");
        await wrapper.get(".k-recorrido-siguiente").trigger("click");
        expect(wrapper.emitted("enfocar")).toEqual([["evaluacion"]]);
    });

    it("despliega el recorrido completo con un control accesible", async () => {
        const wrapper = montar();
        const toggle = wrapper.get(".k-recorrido-toggle");
        expect(toggle.attributes("aria-expanded")).toBe("false");
        expect(toggle.attributes("aria-controls")).toBe(wrapper.get("ol").attributes("id"));
        await toggle.trigger("click");
        expect(toggle.attributes("aria-expanded")).toBe("true");
        expect(wrapper.get("nav").attributes("data-expandido")).toBe("true");
        expect(toggle.text()).toContain("Ocultar etapas");
    });

    it("los frentes muestran el estado con ícono y texto solo para lector de pantalla, sin responsables", () => {
        const wrapper = montar();
        const pistas = wrapper.findAll(".k-recorrido-pista");
        expect(pistas.map((p) => p.attributes("data-estado"))).toEqual(["cumplido", "no_aplica", "pendiente", "bloqueado"]);
        expect(pistas[0].get(".k-recorrido-pista-icono .sr-only").text()).toBe("Cumplido:");
        expect(pistas[3].get(".k-recorrido-pista-icono i").classes()).toContain("pi-lock");
        expect(pistas[2].get(".k-recorrido-pista-titulo").text()).toBe("Evaluación");
        expect(wrapper.text()).not.toMatch(/resuelve|Responsable/);
        expect(wrapper.text()).not.toMatch(/Revisión \d/);
    });

    it("presenta los avisos con el Message de PrimeVue y omite la acción sin permiso", () => {
        const datos = recorrido({
            revision: null,
            actual: { etapa: "formalizacion", estado_label: "Aprobación vencida",
                aviso: { tipo: "vencida", texto: "La aprobación venció el 01/11/2026.", accion: { ruta: "solicitudes.show", parametros: {}, etiqueta: "Consultar motivo" } },
                accion_principal: null },
        });
        datos.etapas[2] = { ...datos.etapas[2], estado: "vencida" };
        const wrapper = montar(datos);
        expect(wrapper.find(".k-recorrido-siguiente").exists()).toBe(false);
        const aviso = wrapper.get(".p-message");
        expect(aviso.attributes("data-severity")).toBe("warn");
        expect(aviso.attributes("data-size")).toBe("small");
        expect(aviso.text()).toContain("La aprobación venció el 01/11/2026.");
        expect(aviso.get("a").text()).toBe("Consultar motivo");
        expect(wrapper.findAll(".p-message")).toHaveLength(1);
        expect(wrapper.find(".k-recorrido-pistas").exists()).toBe(false);
    });

    it("el cierre usa severidad de error", () => {
        const wrapper = montar(recorrido({ revision: null, actual: { etapa: "revision", estado_label: "Rechazada", aviso: { tipo: "cierre", texto: "Rechazada en Revisión." }, accion_principal: null } }));
        expect(wrapper.get(".p-message").attributes("data-severity")).toBe("error");
    });

    it("reserva el estilo de etapa actual para una sola etapa", () => {
        const wrapper = montar();
        expect(wrapper.findAll('li[data-actual="true"]')).toHaveLength(1);
        expect(wrapper.get('li[data-actual="true"]').attributes("data-estado")).toBe("en_curso");
    });
});
