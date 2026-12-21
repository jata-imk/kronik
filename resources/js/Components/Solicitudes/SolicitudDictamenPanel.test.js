import { mount } from "@vue/test-utils";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { nextTick, reactive } from "vue";
import Panel from "./SolicitudDictamenPanel.vue";

const formularios = [];
vi.mock("@inertiajs/vue3", () => ({
    useForm: (data) => {
        const inicial = { ...data };
        const form = reactive({
            ...data,
            errors: {},
            processing: false,
            isDirty: false,
            transform(callback) {
                form.transformar = callback;
                return form;
            },
            post: vi.fn(),
            reset() {
                Object.assign(form, inicial);
            },
            clearErrors(...campos) {
                if (!campos.length) form.errors = {};
                for (const campo of campos) delete form.errors[campo];
            },
        });
        formularios.push(form);
        return form;
    },
}));

const registro = {
    id: 1,
    revision_actual: true,
    revision_numero: 1,
    solicitud_revision_id: 10,
    resultado: "favorable",
    actor: { name: "Analista" },
    created_at: "2026-09-20T12:00:00Z",
    contenido: { fundamento: "Comentario anterior reservado." },
};
const SelectStub = {
    props: ["modelValue", "options", "inputId", "invalid"],
    emits: ["update:modelValue"],
    template:
        '<select :id="inputId" :value="modelValue ?? \'\'" @change="$emit(\'update:modelValue\', $event.target.value || null)"><option value="">--</option><option v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</option></select>',
};
const TextareaStub = {
    props: ["modelValue", "invalid"],
    emits: ["update:modelValue"],
    template:
        '<textarea :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
};

function render(extra = {}) {
    return mount(Panel, {
        props: {
            tipo: "evaluacion",
            solicitud: { id: 7, estado: "en_revision", lock_version: 1 },
            registros: [registro],
            puedeRegistrar: true,
            ...extra,
        },
        global: {
            directives: { "empresa-operacion": {} },
            stubs: {
                Button: {
                    props: ["label"],
                    template: "<button>{{ label }}</button>",
                },
                Message: { template: "<div><slot /></div>" },
                Popover: true,
                Select: SelectStub,
                Textarea: TextareaStub,
            },
        },
    });
}
const ultimoFormulario = () => formularios.at(-1);
async function elegir(wrapper, id, valor) {
    await wrapper.get(`#${id}`).setValue(valor);
    await nextTick();
}

beforeEach(() => {
    formularios.length = 0;
    globalThis.route = vi.fn(() => "/solicitudes/7/dictaminar");
});
afterEach(() => {
    delete globalThis.route;
});

describe("Resumen del dictamen", () => {
    it("muestra el último resultado y abre una nueva captura solo bajo petición", async () => {
        const wrapper = render();
        expect(wrapper.find("form").exists()).toBe(false);
        expect(wrapper.text()).toContain(
            "Favorable · Última evaluación",
        );
        await wrapper.get("button").trigger("click");
        expect(wrapper.find("form").exists()).toBe(true);
        expect(wrapper.text()).toContain("habrá que repetir la evaluación y la revisión PLD");
    });
    it("abre la captura cuando el dictamen pertenece a una revisión anterior", () => {
        expect(
            render({ registros: [{ ...registro, revision_actual: false }] })
                .find("form")
                .exists(),
        ).toBe(true);
    });
    it("explica el envío previo y no permite capturar en borrador", () => {
        const wrapper = render({
            solicitud: { id: 7, estado: "borrador" },
            registros: [],
        });
        expect(wrapper.find("form").exists()).toBe(false);
        expect(wrapper.text()).toContain("envía la solicitud a revisión");
    });
    it("sin permiso de registro solo consulta el historial", () => {
        const wrapper = render({
            puedeRegistrar: false,
            registros: [{ ...registro, revision_actual: false }],
        });
        expect(wrapper.find("form").exists()).toBe(false);
        expect(wrapper.find("textarea").exists()).toBe(false);
        expect(wrapper.text()).toContain("Comentario anterior reservado.");
    });
});

describe("Captura breve", () => {
    it("Evaluación muestra Resultado y Comentario sin Riesgo, Metodología ni Fuentes", () => {
        const wrapper = render({ registros: [] });
        expect(wrapper.findAll("label").map((label) => label.text())).toEqual([
            "Resultado",
            "Comentario",
        ]);
        expect(wrapper.text()).not.toMatch(/Metodología|Fuentes/);
        expect(wrapper.find('[aria-label="Ayuda: Resultado"]').exists()).toBe(
            true,
        );
        expect(wrapper.find('[aria-label="Ayuda: Comentario"]').exists()).toBe(
            true,
        );
        expect(
            wrapper.get("#evaluacion-comentario-requisito").text(),
        ).toContain("requerido si el resultado es Desfavorable");
    });
    it("PLD muestra Resultado, Riesgo y Comentario", () => {
        const wrapper = render({ tipo: "pld", registros: [] });
        expect(wrapper.findAll("label").map((label) => label.text())).toEqual([
            "Resultado",
            "Riesgo",
            "Comentario",
        ]);
        expect(wrapper.find('[aria-label="Ayuda: Riesgo"]').exists()).toBe(
            true,
        );
        expect(wrapper.get("#pld-comentario-requisito").text()).toContain(
            "Bloqueada",
        );
    });
    it("la sugerencia cambia con el resultado y conserva el comentario escrito", async () => {
        const wrapper = render({ registros: [] });
        const sugerencia = () =>
            wrapper.get("#evaluacion-comentario-sugerencia").text();
        expect(sugerencia()).toBe(
            "Selecciona un resultado para ver qué conviene anotar.",
        );
        await wrapper
            .get("textarea")
            .setValue("Ingresos por confirmar con el cliente.");
        await elegir(wrapper, "evaluacion-resultado", "pendiente");
        expect(sugerencia()).toBe("Indica qué falta por confirmar.");
        await elegir(wrapper, "evaluacion-resultado", "desfavorable");
        expect(sugerencia()).toBe("Explica brevemente por qué no procede.");
        expect(
            wrapper.get("#evaluacion-comentario-requisito").text(),
        ).toContain("Obligatorio");
        expect(wrapper.get("textarea").element.value).toBe(
            "Ingresos por confirmar con el cliente.",
        );
        expect(ultimoFormulario().fundamento).toBe(
            "Ingresos por confirmar con el cliente.",
        );
    });
    it("Desfavorable con solo espacios no envía y muestra el error junto al comentario", async () => {
        const wrapper = render({ registros: [] });
        await elegir(wrapper, "evaluacion-resultado", "desfavorable");
        await wrapper.get("textarea").setValue("   ");
        await wrapper.get("form").trigger("submit");
        expect(ultimoFormulario().post).not.toHaveBeenCalled();
        expect(wrapper.get("#evaluacion-comentario-error").text()).toBe(
            "Escribe un comentario que explique por qué la evaluación es Desfavorable.",
        );
        await wrapper.get("textarea").setValue("  No acredita ingresos.  ");
        // The error leaves as soon as the comment is corrected, before submitting again.
        expect(wrapper.find("#evaluacion-comentario-error").exists()).toBe(
            false,
        );
        await wrapper.get("form").trigger("submit");
        const form = ultimoFormulario();
        expect(form.post).toHaveBeenCalledOnce();
        expect(form.transformar({ ...form })).toMatchObject({
            fundamento: "No acredita ingresos.",
            resultado: "desfavorable",
        });
    });
    it("Favorable y Pendiente se envían con comentario vacío y sin riesgo", async () => {
        for (const resultado of ["favorable", "pendiente"]) {
            const wrapper = render({ registros: [] });
            await elegir(wrapper, "evaluacion-resultado", resultado);
            await wrapper.get("form").trigger("submit");
            const form = ultimoFormulario();
            expect(form.post).toHaveBeenCalledOnce();
            expect(form.transformar({ ...form })).not.toHaveProperty(
                "nivel_riesgo",
            );
            expect(form.transformar({ ...form }).fundamento).toBe("");
        }
    });
    it("PLD Bloqueada exige comentario y Sin observaciones exige riesgo determinado", async () => {
        const wrapper = render({ tipo: "pld", registros: [] });
        await elegir(wrapper, "pld-resultado", "sin_observaciones");
        await elegir(wrapper, "pld-riesgo", "sin_determinar");
        await wrapper.get("form").trigger("submit");
        expect(ultimoFormulario().post).not.toHaveBeenCalled();
        expect(wrapper.get("#pld-riesgo-error").text()).toBe(
            "Determina el nivel de riesgo antes de concluir sin observaciones.",
        );
        await elegir(wrapper, "pld-resultado", "bloqueada");
        await elegir(wrapper, "pld-riesgo", "alto");
        await wrapper.get("form").trigger("submit");
        expect(wrapper.get("#pld-comentario-error").text()).toBe(
            "Escribe un comentario que explique por qué la revisión PLD queda Bloqueada.",
        );
        await elegir(wrapper, "pld-resultado", "pendiente");
        expect(wrapper.find("#pld-comentario-error").exists()).toBe(false);
        await wrapper.get("form").trigger("submit");
        expect(ultimoFormulario().post).toHaveBeenCalledOnce();
    });
    it("muestra junto al control los errores del servidor", async () => {
        const wrapper = render({ tipo: "pld", registros: [] });
        ultimoFormulario().errors = {
            fundamento: "Error del servidor en el comentario.",
            solicitud: "La solicitud cambió.",
        };
        await nextTick();
        expect(wrapper.get("#pld-comentario-error").text()).toBe(
            "Error del servidor en el comentario.",
        );
        expect(wrapper.text()).toContain("La solicitud cambió.");
        expect(
            wrapper.get("textarea").attributes("aria-describedby"),
        ).toContain("pld-comentario-error");
        await wrapper.get("textarea").setValue("Explicación corregida.");
        expect(wrapper.find("#pld-comentario-error").exists()).toBe(false);
        expect(wrapper.text()).toContain("La solicitud cambió.");
    });
    it("consulta el antecedente sin seleccionar su resultado, riesgo ni comentario", () => {
        const previo = {
            ...registro,
            revision_actual: false,
            resultado: "bloqueada",
            contenido: {
                fundamento: "Bloqueo anterior.",
                nivel_riesgo: "alto",
            },
        };
        const wrapper = render({ tipo: "pld", registros: [previo] });
        const antecedente = wrapper.get("aside");
        expect(antecedente.text()).toContain("Bloqueada · Revisión anterior");
        expect(antecedente.text()).toContain("Revisión 1");
        expect(antecedente.text()).toContain("Riesgo: Alto");
        expect(antecedente.text()).toContain("Bloqueo anterior.");
        const form = ultimoFormulario();
        expect([form.resultado, form.nivel_riesgo, form.fundamento]).toEqual([
            null,
            null,
            "",
        ]);
        expect(wrapper.get("#pld-resultado").element.value).toBe("");
        expect(wrapper.get("textarea").element.value).toBe("");
    });
    it("lee metodología y fuentes de dictámenes históricos sin etiquetas vacías en los nuevos", () => {
        const historico = {
            ...registro,
            id: 2,
            revision_actual: false,
            contenido: {
                fundamento: "Texto histórico.",
                metodologia: "Manual v1",
                fuentes: "Expediente físico",
            },
        };
        const nuevo = { ...registro, id: 3, contenido: { fundamento: null } };
        const articulos = render({ registros: [nuevo, historico] }).findAll(
            "details article",
        );
        expect(articulos[0].text()).toContain("Sin comentario.");
        expect(articulos[0].text()).not.toMatch(/Metodología|Fuentes/);
        expect(articulos[1].text()).toContain("Metodología: Manual v1");
        expect(articulos[1].text()).toContain("Fuentes: Expediente físico");
        expect(articulos[1].text()).toContain("Comentario: Texto histórico.");
    });
    it("muestra las instrucciones opcionales de la política solo cuando existen", () => {
        expect(render({ registros: [] }).text()).not.toContain(
            "Instrucciones de evaluación",
        );
        expect(
            render({
                registros: [],
                instrucciones: "Revisar ingresos y egresos.",
            }).text(),
        ).toContain("Revisar ingresos y egresos.");
        expect(
            render({ registros: [], instrucciones: "Revisar ingresos." }).text(),
        ).toContain("Instrucciones de evaluación");
    });
    it("conserva comentarios ante cambios de reporte y los limpia si se reenvía la solicitud", async () => {
        const wrapper = render({ registros: [], revisionId: 10, reporteSicId: 2 });
        ultimoFormulario().fundamento = "Pendiente de revisión";
        await wrapper.setProps({ reporteSicId: 3 });
        expect(ultimoFormulario().fundamento).toBe("Pendiente de revisión");
        await wrapper.setProps({ revisionId: 11 });
        expect(ultimoFormulario().fundamento).toBe("");
    });
    it("limpia el borrador al cambiar de solicitud o de revisión", async () => {
        const wrapper = render({ registros: [] });
        await elegir(wrapper, "evaluacion-resultado", "pendiente");
        await wrapper.get("textarea").setValue("Borrador de otra solicitud.");
        await wrapper.setProps({
            solicitud: { id: 8, estado: "en_revision", lock_version: 1 },
        });
        await nextTick();
        expect(ultimoFormulario().fundamento).toBe("");
        expect(ultimoFormulario().resultado).toBeNull();
    });
});
