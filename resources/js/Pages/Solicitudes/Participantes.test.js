import { mount, flushPromises } from "@vue/test-utils";
import { expect, test, vi } from "vitest";
import axios from "axios";
import Participantes from "./Participantes.vue";

vi.mock("axios", () => ({ default: { get: vi.fn() } }));
vi.mock("@inertiajs/vue3", () => ({ router: { get: vi.fn() }, useForm: () => ({ reset() {}, clearErrors() {}, errors: {} }) }));

test("consulta la revisión exacta sin ofrecer cambios al lector", async () => {
    vi.stubGlobal("route", (name, ids) => ids.join("/"));
    axios.get.mockResolvedValue({ data: { numero: 1, participantes: [{ id: 4, rol: "representante", poder_id: 3, nombre: "Ana" }] } });
    const w = mount(Participantes, {
        props: { solicitud: { id: 7 }, historial: [{ id: 9, numero: 1 }], lista: [] },
        global: { stubs: { Button: { template: "<button>{{ $attrs.label }}</button>" }, Message: true } },
    });
    await w.get("button").trigger("click");
    await flushPromises();
    expect(axios.get).toHaveBeenCalledWith("7/9", { params: {} });
    expect(w.text()).toContain("Sin obligación personal");
    expect(w.text()).not.toMatch(/Retirar|Sustituir|Agregar participante/);
    expect(w.find("form").exists()).toBe(false);
    w.unmount();
    vi.unstubAllGlobals();
});

test("al salir del histórico se quita la revisión solicitada de la URL", async () => {
    const { router } = await import("@inertiajs/vue3");
    vi.stubGlobal("route", (name, ids) => String(ids));
    window.history.replaceState({}, "", "/solicitudes/7?revision_participantes=9");
    axios.get.mockResolvedValue({ data: { numero: 1, participantes: [] } });
    const w = mount(Participantes, {
        props: { solicitud: { id: 7 }, historial: [], lista: [] },
        global: { stubs: { Button: { template: "<button>{{ $attrs.label }}</button>" }, Message: true } },
    });
    await flushPromises();
    await w.get("button").trigger("click");
    expect(router.get).toHaveBeenCalledWith("7", {}, { replace: true, preserveScroll: true });
    w.unmount();
    window.history.replaceState({}, "", "/");
    vi.unstubAllGlobals();
});
