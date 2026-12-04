import { mount } from "@vue/test-utils";
import { reactive } from "vue";
import { expect, it, vi } from "vitest";
import PrimeVue from "primevue/config";
window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});
import HistoryPanel from "./HistoryPanel.vue";
import { primeVueLocale } from "@/Utils/primeVueLocale";
vi.mock("@inertiajs/vue3", () => ({
    Link: { template: "<a><slot /></a>" },
    router: { get: vi.fn() },
}));

it("serializa filtros como fechas civiles y no inventa el tipo de un evento histórico ausente", async () => {
    const filters = reactive({
        channel: "",
        event_type: "",
        status: "",
        from: "",
        to: "",
    });
    const wrapper = mount(HistoryPanel, {
        props: {
            filters,
            deliveries: {
                data: [
                    {
                        id: 1,
                        cliente_id: 2,
                        credito_id: 3,
                        channel: "sms",
                        status: "accepted",
                        event_type: null,
                    },
                ],
            },
        },
        global: {
            plugins: [[PrimeVue, { unstyled: true, locale: primeVueLocale }]],
        },
    });
    wrapper.vm.setDay("from", new Date(2026, 11, 4, 12));
    expect(filters.from).toBe("2026-12-04");
    wrapper.vm.setDay("to", null);
    expect(filters.to).toBe("");
    expect(wrapper.text()).toContain("Dato histórico no disponible");
    expect(wrapper.text()).not.toContain("Próximo vencimiento por");
    await wrapper.get("#history-from").trigger("focus");
    expect(document.body.textContent).toContain("diciembre");
    expect(document.body.textContent).toContain("Hoy");
    expect(document.body.textContent).not.toContain("Today");
    wrapper.unmount();
});
