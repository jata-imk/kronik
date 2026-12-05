import { mount, flushPromises } from "@vue/test-utils";
import { afterEach, beforeEach, expect, it, vi } from "vitest";
import PrimeVue from "primevue/config";
window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});
globalThis.ResizeObserver = class {
    observe() {}
    unobserve() {}
    disconnect() {}
};
import { router } from "@inertiajs/vue3";
import CommunicationsLayout from "./CommunicationsLayout.vue";
vi.mock("@inertiajs/vue3", () => ({ router: { get: vi.fn() } }));
vi.mock("@sakai-vue/layout/AppLayout.vue", () => ({
    default: { template: "<main><slot name='card-content'/></main>" },
}));
const render = (props) =>
    mount(CommunicationsLayout, {
        props: { active: "channels", ...props },
        slots: { default: "Contenido autorizado" },
        global: { plugins: [[PrimeVue, { unstyled: true }]] },
    });
beforeEach(() => vi.useFakeTimers({ toFake: ["setTimeout", "clearTimeout"] }));
afterEach(() => vi.useRealTimers());

it("la actualización diferida de pestañas tolera un cambio de página inmediato", async () => {
    const wrapper = render({
        canReadCommunications: true,
        canReadTemplates: true,
    });
    wrapper.unmount();
    await vi.advanceTimersByTimeAsync(160);
});

it("ofrece seis pestañas con los dos permisos de lectura y solo Plantillas con lectura exclusiva del catálogo", async () => {
    const wrapper = render({
        canReadCommunications: true,
        canReadTemplates: true,
    });
    await vi.advanceTimersByTimeAsync(160);
    expect(wrapper.findAll('[role="tab"]').map((tab) => tab.text())).toEqual([
        "Canales",
        "Plantillas",
        "Reglas",
        "Consentimientos",
        "Historial",
        "Pruebas",
    ]);
    await wrapper.setProps({
        active: "templates",
        canReadCommunications: false,
    });
    expect(wrapper.findAll('[role="tab"]').map((tab) => tab.text())).toEqual([
        "Plantillas",
    ]);
    expect(wrapper.get('[role="tab"]').attributes("aria-selected")).toBe(
        "true",
    );
    expect(wrapper.text()).toContain("compartidas por todos los equipos");
    wrapper.unmount();
});

it("usa visitas protegidas y conserva la pestaña activa mientras una navegación no se ha confirmado", async () => {
    vi.stubGlobal("route", (name) => name);
    router.get.mockClear();
    const wrapper = render({
        canReadCommunications: true,
        canReadTemplates: true,
    });
    await vi.advanceTimersByTimeAsync(160);
    await wrapper.findAll('[role="tab"]')[1].trigger("click");
    await flushPromises();
    expect(router.get).toHaveBeenCalledWith(
        "notificaciones.index",
        {},
        expect.objectContaining({ preserveState: false }),
    );
    expect(wrapper.findAll('[role="tab"]')[0].attributes("aria-selected")).toBe(
        "true",
    );
    expect(wrapper.get('[role="tabpanel"]').text()).toBe(
        "Contenido autorizado",
    );
    wrapper.unmount();
});

it("desplaza horizontalmente la barra para dejar visible una pestaña activa fuera de pantalla", async () => {
    const wrapper = render({
        active: "tests",
        canReadCommunications: true,
        canReadTemplates: true,
    });
    const content = wrapper.get('[data-pc-section="content"]').element;
    const activeTab = wrapper.get('[data-pc-name="tab"][data-p-active="true"]').element;
    content.getBoundingClientRect = () => ({ left: 0, right: 320, width: 320 });
    activeTab.getBoundingClientRect = () => ({ left: 480, right: 560, width: 80 });
    await vi.advanceTimersByTimeAsync(160);
    expect(content.scrollLeft).toBe(360);
    wrapper.unmount();
});
