import { flushPromises, shallowMount } from "@vue/test-utils";
import axios from "axios";
import { expect, it, vi } from "vitest";
import PrivateDocumentViewer from "./PrivateDocumentViewer.vue";

vi.mock("axios", () => ({ default: { get: vi.fn() } }));

it("descarta el archivo anterior si llega después de seleccionar otra versión", async () => {
    let completarAnterior;
    let completarActual;
    axios.get.mockImplementationOnce(() => new Promise(resolve => { completarAnterior = resolve; }));
    axios.get.mockImplementationOnce(() => new Promise(resolve => { completarActual = resolve; }));
    const createObjectURL = vi.fn(() => "blob:vigente");
    const revokeObjectURL = vi.fn();
    vi.stubGlobal("URL", { createObjectURL, revokeObjectURL });
    const wrapper = shallowMount(PrivateDocumentViewer, { props: { visible: true, url: "/version/1" } });
    try {
        const anterior = axios.get.mock.calls[0][1].signal;
        await wrapper.setProps({ url: "/version/2" });
        expect(anterior.aborted).toBe(true);
        const actual = { type: "image/png" };
        completarActual({ data: actual });
        await flushPromises();
        completarAnterior({ data: { type: "application/pdf" } });
        await flushPromises();
        expect(createObjectURL).toHaveBeenCalledExactlyOnceWith(actual);
        await wrapper.setProps({ visible: false });
        expect(revokeObjectURL).toHaveBeenCalledWith("blob:vigente");
    } finally {
        wrapper.unmount();
        vi.unstubAllGlobals();
    }
});
