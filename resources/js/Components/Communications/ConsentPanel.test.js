import { mount, flushPromises } from "@vue/test-utils";
import { reactive } from "vue";
import { expect, it, vi } from "vitest";
import axios from "axios";
import PrimeVue from "primevue/config";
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
                cliente_id: null,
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
    let first, second;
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
    wrapper.vm.searchClients({ query: "María" });
    const signal = axios.get.mock.calls.at(-1)[1].signal;
    wrapper.vm.searchClients({ query: "Ana" });
    expect(signal.aborted).toBe(true);
    second({ data: [{ id: 2, label: "Ana" }] });
    await flushPromises();
    first({ data: [{ id: 1, label: "María" }] });
    await flushPromises();
    expect(wrapper.vm.suggestions).toEqual([{ id: 2, label: "Ana" }]);
    wrapper.vm.selectClient({ id: 2, label: "Ana" });
    expect(wrapper.props("form").cliente_id).toBe(2);
    wrapper.vm.selectClient("Otro nombre");
    expect(wrapper.props("form").cliente_id).toBeNull();
    await wrapper.setProps({ canManage: false });
    expect(wrapper.vm.suggestions).toEqual([]);
    const calls = axios.get.mock.calls.length;
    wrapper.vm.searchClients({ query: "María" });
    expect(axios.get).toHaveBeenCalledTimes(calls);
    wrapper.unmount();
});
