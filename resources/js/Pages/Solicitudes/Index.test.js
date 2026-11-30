import { mount } from "@vue/test-utils";
import { beforeEach, describe, expect, it, vi } from "vitest";
import Index from "./Index.vue";
import { router } from "@inertiajs/vue3";

vi.mock("@inertiajs/vue3", () => ({
    Link: { props: ["href"], template: '<a :href="href"><slot /></a>' },
    router: { get: vi.fn() },
}));
const route = vi.fn((name, params) =>
    params ? `${name}:${JSON.stringify(params)}` : name,
);
vi.stubGlobal("route", route);
const layout = {
    props: ["title"],
    template:
        '<main><h1 class="layout-title">{{ title }}</h1><slot name="card-header" /><slot name="card-content" /></main>',
};
const header = {
    props: ["title", "description"],
    template:
        '<header><h2>{{ title }}</h2><p class="descripcion">{{ description }}</p><slot name="actions" /></header>',
};
const paginator = {
    emits: ["page"],
    template:
        '<button class="paginator" @click="$emit(\'page\', { page: 1, rows: 10 })">Siguiente</button>',
};
const solicitudes = (data = []) => ({
    data,
    current_page: 1,
    per_page: 10,
    total: data.length,
});

function render(extra = {}) {
    return mount(Index, {
        props: {
            solicitudes: solicitudes(),
            sucursales: [],
            filters: { scope: "current" },
            miTrabajo: false,
            puedeCrear: true,
            bandeja: null,
            rutaBandeja: "solicitudes.index",
            ...extra,
        },
        global: {
            mocks: { route },
            stubs: {
                AppLayout: layout,
                PageHeader: header,
                Paginator: paginator,
                ConsultaSucursalFilter: true,
                Message: true,
                InputText: true,
                Select: true,
                Button: true,
                DataTable: true,
                Column: true,
            },
        },
    });
}

describe("Bandeja de solicitudes", () => {
    beforeEach(() => router.get.mockClear());

    it("identifica al cliente exacto y conserva su ID al paginar", async () => {
        const wrapper = render({
            cliente: { id: 7, nombre: "Ana Pérez" },
            rutaBandeja: "clientes.solicitudes.index",
            filters: { scope: "current", estado: "borrador" },
        });

        expect(wrapper.find("h2").text()).toBe("Solicitudes de Ana Pérez");
        expect(wrapper.find(".descripcion").text()).toContain("cliente #7");
        expect(wrapper.text()).toContain(
            "Este cliente no tiene solicitudes con estos filtros",
        );
        expect(wrapper.text()).toContain("Volver al cliente");
        expect(wrapper.text()).not.toContain("Mis pendientes");
        expect(
            wrapper.findAll("a").map((link) => link.attributes("href")),
        ).toContain('solicitudes.create:{"cliente_id":7}');

        await wrapper.find(".paginator").trigger("click");
        expect(router.get).toHaveBeenCalledWith(
            'clientes.solicitudes.index:{"cliente":7}',
            expect.objectContaining({
                estado: "borrador",
                page: 2,
                por_pagina: 10,
            }),
            expect.any(Object),
        );
        // The exact ID travels only in the route path, never duplicated in the query.
        expect(router.get.mock.calls[0][1]).not.toHaveProperty("cliente");
    });

    it("sin sucursal activa no presenta al cliente como vacío", () => {
        const wrapper = render({
            cliente: { id: 7, nombre: "Ana Pérez" },
            rutaBandeja: "clientes.solicitudes.index",
            filters: { scope: "current", requiereSucursal: true },
        });

        expect(wrapper.text()).toContain("Selecciona una sucursal activa");
        expect(wrapper.text()).not.toContain(
            "Este cliente no tiene solicitudes",
        );
    });

    it("la bandeja general no añade cliente a la consulta", async () => {
        const wrapper = render();

        expect(wrapper.find("h2").text()).toBe("Solicitudes");
        expect(wrapper.text()).toContain("Mis pendientes");
        await wrapper.find("form").trigger("submit");
        const [ruta, params] = router.get.mock.calls[0];
        expect(ruta).toBe("solicitudes.index");
        expect(params).not.toHaveProperty("cliente");
    });
});
