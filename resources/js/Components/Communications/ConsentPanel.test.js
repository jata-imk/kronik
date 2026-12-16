import { flushPromises, mount } from "@vue/test-utils";
import axios from "axios";
import PrimeVue from "primevue/config";
import { expect, it, vi } from "vitest";
import { reactive } from "vue";
window.matchMedia = () => ({
    matches: false,
    addEventListener() {},
    removeEventListener() {},
});
import ConsentPanel from "./ConsentPanel.vue";
vi.mock("axios", () => ({ default: { get: vi.fn(), isCancel: () => false } }));
function render() {
    vi.stubGlobal("route", (name) => name);
    return mount(ConsentPanel, {
        props: {
            consents: [],
            canManage: true,
            canGrant: true,
            creating: true,
            form: reactive({
                client: null,
                channel: "email",
                purpose: "operational",
                source: "",
                evidence_reference: "",
                errors: {},
            }),
        },
        global: { plugins: [[PrimeVue, { unstyled: true }]] },
    });
}

it("descarta búsquedas anteriores y cancela al retirar capacidad o desmontar", async () => {
    let first;
    let second;
    axios.get
        .mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    first = resolve;
                }),
        )
        .mockImplementationOnce(
            () =>
                new Promise((resolve) => {
                    second = resolve;
                }),
        );
    const wrapper = render();
    wrapper.vm.updateClient("María");
    wrapper.vm.searchClients({ query: "María" });
    const signal = axios.get.mock.calls.at(-1)[1].signal;
    wrapper.vm.updateClient("Ana");
    expect(signal.aborted).toBe(true);
    first({ data: [{ id: 1, label: "María" }] });
    await flushPromises();
    expect(wrapper.vm.suggestions).toEqual([]);
    wrapper.vm.searchClients({ query: "Ana" });
    second({ data: [{ id: 2, label: "Ana" }] });
    await flushPromises();
    expect(wrapper.vm.suggestions).toEqual([{ id: 2, label: "Ana" }]);
    wrapper.vm.updateClient("");
    expect(wrapper.vm.suggestions).toEqual([]);
    const afterClear = axios.get.mock.calls.length;
    wrapper.vm.searchClients({ query: "Ana" });
    expect(axios.get).toHaveBeenCalledTimes(afterClear);
    await wrapper.setProps({ canManage: false });
    expect(wrapper.vm.suggestions).toEqual([]);
    const calls = axios.get.mock.calls.length;
    wrapper.vm.searchClients({ query: "María" });
    expect(axios.get).toHaveBeenCalledTimes(calls);
    wrapper.unmount();
});

it("muestra las 4 finalidades desde el catálogo del backend con descripción no técnica", async () => {
    vi.stubGlobal("route", (name) => name);
    const form = reactive({
        client: null,
        channel: "email",
        purpose: "security",
        source: "",
        evidence_reference: "",
        errors: {},
    });
    const wrapper = mount(ConsentPanel, {
        props: {
            catalog: {
                channels: [
                    { value: "email", label: "Correo" },
                    { value: "sms", label: "SMS" },
                    { value: "whatsapp", label: "WhatsApp" },
                ],
                purposes: [
                    {
                        value: "operational",
                        label: "Avisos de operación y pagos",
                        description:
                            "Confirmaciones de pagos y movimientos importantes de tus créditos.",
                    },
                    {
                        value: "preventive",
                        label: "Recordatorios de vencimiento",
                        description:
                            "Avisos anticipados antes de tu próxima fecha de pago.",
                    },
                    {
                        value: "security",
                        label: "Alertas de seguridad",
                        description:
                            "Avisos importantes sobre cambios o accesos relacionados con tu cuenta.",
                    },
                    {
                        value: "service_updates",
                        label: "Novedades del servicio",
                        description:
                            "Información opcional sobre mejoras, beneficios o comunicados del servicio.",
                    },
                ],
            },
            consents: [
                {
                    id: 9,
                    cliente_id: 4,
                    channel: "email",
                    purpose: "service_updates",
                    granted_at: "2026-12-15T12:00:00Z",
                    revoked_at: null,
                    effective_status: "current",
                    can_revoke: true,
                },
            ],
            canManage: true,
            canGrant: true,
            creating: true,
            form,
        },
        global: { plugins: [[PrimeVue, { unstyled: true }]] },
    });

    expect(wrapper.text()).toContain("Novedades del servicio");
    expect(wrapper.text()).toContain(
        "Avisos importantes sobre cambios o accesos relacionados con tu cuenta.",
    );
    form.purpose = "service_updates";
    await flushPromises();
    expect(wrapper.text()).toContain(
        "Información opcional sobre mejoras, beneficios o comunicados del servicio.",
    );
    wrapper.unmount();
});
