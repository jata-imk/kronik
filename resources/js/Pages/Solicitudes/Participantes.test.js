import { mount, flushPromises } from "@vue/test-utils";
import { expect, test, vi } from "vitest";
import axios from "axios";
import Participantes from "./Participantes.vue";

vi.mock("axios", () => ({ default: { get: vi.fn() } }));
vi.mock("@inertiajs/vue3", () => ({ useForm: () => ({ reset() {}, clearErrors() {}, errors: {} }) }));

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
