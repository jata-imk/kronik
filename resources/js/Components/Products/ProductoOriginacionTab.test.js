import { mount } from "@vue/test-utils";
import { describe, expect, it } from "vitest";
import ProductoOriginacionTab from "./ProductoOriginacionTab.vue";

const passthrough = { template: "<div><slot /></div>" };
const accion = (modo, etiqueta) => ({
    ruta: "originacion-politicas.show",
    parametros: { version: 7, modo },
    etiqueta,
});
function render(originacion, version = { id: 7, numero: 2 }) {
    return mount(ProductoOriginacionTab, {
        props: { version: version && { ...version, originacion } },
        global: {
            mocks: {
                route: (name, params) =>
                    `${name}?${new URLSearchParams(params)}`,
            },
            stubs: {
                Link: {
                    props: ["href"],
                    template: '<a :href="href"><slot /></a>',
                },
                Message: passthrough,
                Tag: { props: ["value"], template: "<span>{{ value }}</span>" },
            },
        },
    });
}

describe("pestaña Originación del editor de versión", () => {
    it("muestra la política pendiente, la herencia disponible y el enlace autorizado para configurar", () => {
        const wrapper = render({
            estado: "pendiente",
            existe: false,
            herencia_disponible: true,
            mensaje: "Política pendiente: deberá devolverse y reenviarse.",
            ubicacion: "Productos › P › v2",
            siguiente: "Configura la política.",
            accion: accion("nueva", "Configurar política"),
        });
        expect(wrapper.text()).toContain("Política pendiente");
        expect(wrapper.text()).toContain("deberá devolverse y reenviarse");
        expect(wrapper.text()).toContain(
            "Puedes heredar la política vigente de la versión anterior",
        );
        expect(wrapper.get("a").text()).toBe("Configurar política");
        expect(wrapper.get("a").attributes("href")).toContain("modo=nueva");
    });
    it("muestra la política vigente con enlace de consulta y sin herencia", () => {
        const wrapper = render({
            estado: "vigente",
            existe: true,
            numero: 3,
            herencia_disponible: false,
            mensaje: "Política vigente 3.",
            accion: accion("consulta", "Consultar política"),
        });
        expect(wrapper.text()).toContain("Política vigente 3");
        expect(wrapper.text()).not.toContain("heredar");
        expect(wrapper.get("a").text()).toBe("Consultar política");
    });
    it("sin permiso de lectura no ofrece enlace y una versión retirada solo se consulta", () => {
        const sinLectura = render({
            estado: "pendiente",
            existe: false,
            accion: null,
            mensaje: "Política pendiente.",
        });
        expect(sinLectura.find("a").exists()).toBe(false);
        expect(
            render({
                estado: "vigente",
                numero: 1,
                version_retirada: true,
                accion: accion("consulta", "Consultar política"),
            }).text(),
        ).toContain("Versión retirada");
    });
    it("un producto nuevo explica que primero debe guardarse el borrador", () => {
        expect(render(null, null).text()).toContain(
            "Guarda el borrador del producto",
        );
    });
});

it("en la consulta del producto el enlace solo abre la política en modo consulta", () => {
    const wrapper = mount(ProductoOriginacionTab, {
        props: {
            consulta: true,
            version: {
                id: 7,
                numero: 1,
                originacion: {
                    estado: "pendiente",
                    existe: false,
                    mensaje: "Política pendiente.",
                    accion: {
                        ruta: "originacion-politicas.show",
                        parametros: { version: 7, modo: "nueva" },
                        etiqueta: "Configurar política",
                    },
                },
            },
        },
        global: {
            mocks: {
                route: (name, params) =>
                    `${name}?${new URLSearchParams(params)}`,
            },
            stubs: {
                Link: {
                    props: ["href"],
                    template: '<a :href="href"><slot /></a>',
                },
                Message: { template: "<div><slot /></div>" },
                Tag: { props: ["value"], template: "<span>{{ value }}</span>" },
            },
        },
    });
    expect(wrapper.get("a").text()).toBe("Consultar política");
    expect(wrapper.get("a").attributes("href")).toContain("modo=consulta");
    expect(wrapper.text()).toContain("usa «Crear política» para configurarla");
});
