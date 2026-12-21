import { flushPromises, shallowMount } from "@vue/test-utils";
import { afterEach, expect, it, vi } from "vitest";
import { router } from "@inertiajs/vue3";
import Expediente from "./Expediente.vue";
import { forgetUnsavedChanges, hasUnsavedChanges } from "@/Utils/unsavedChanges";

vi.mock("primevue/usetoast", () => ({ useToast: () => ({ add: vi.fn() }) }));
vi.mock("primevue/useconfirm", () => ({ useConfirm: () => ({ require: vi.fn() }) }));
let wrapper;
afterEach(() => { wrapper?.unmount(); forgetUnsavedChanges(); vi.restoreAllMocks(); });
function render(documentoSolicitud = null, extra = {}) {
    wrapper = shallowMount(Expediente, {
        props: { cliente: { id: 1, documentos: [] }, resumen: {}, opciones: { moneda: "MXN" }, can: { update: true }, documentoSolicitud, ...extra },
        global: { directives: { "empresa-operacion": {} }, stubs: { AppLayout: true } },
    });
    return wrapper.vm;
}
it("descarta la carga pendiente si el servidor ofrece sustituir otra versión", async () => {
    const contexto = { tipo: "comprobante_domicilio", carga_url: "/carga", accion: "cargar" };
    const vm = render(contexto);
    vm.openDocumentUpload({ tipo: "comprobante_domicilio" });
    expect(vm.documentDialog).toBe(true);
    vm.documentForm.archivo = new File(["sintético"], "evidencia.pdf", { type: "application/pdf" });
    await wrapper.setProps({ documentoSolicitud: {
        ...contexto, carga_url: "/carga/2", accion: "sustituir", documento: { id: 2 },
    } });
    expect(vm.documentDialog).toBe(false);
    expect(vm.documentForm.archivo).toBe(null);
});
it("abre Documentos con el requisito destacado, otros actuales y sin abrir el visor", async () => {
    const documento = { id: 4, tipo: "ine", estado: "recibido", es_actual: true };
    const otro = { id: 5, tipo: "comprobante_domicilio", estado: "validado", es_actual: true };
    const vm = render({ tipo: "ine", documento, revision_url: "/revision/4", archivo_disponible: true }, {
        cliente: { id: 1, documentos: [documento, otro] },
    });
    await flushPromises();
    expect(vm.activeTab).toBe("documentos");
    expect(vm.visibleDocuments.map(item => item.id)).toEqual([4, 5]);
    expect(vm.viewerVisible).toBe(false);
    expect(vm.puedeRevisarDocumento(documento)).toBe(true);
    expect(vm.puedeRevisarDocumento(otro)).toBe(false);
    vm.openReview(otro);
    expect(vm.reviewDialog).toBe(false);
    vm.openReview(documento);
    expect(vm.reviewDialog).toBe(true);
});
it("mantiene visible la versión histórica junto a la actual sin ofrecer mutaciones", () => {
    const historico = { id: 4, tipo: "ine", estado: "rechazado", es_actual: false };
    const actual = { id: 5, tipo: "ine", estado: "recibido", es_actual: true };
    const vm = render({ tipo: "ine", documento: historico, historico: true }, {
        cliente: { id: 1, documentos: [historico, actual] },
    });
    expect(vm.visibleDocuments.map(item => item.id)).toEqual([4, 5]);
    expect(vm.esDocumentoContexto(historico)).toBe(true);
    expect(vm.esDocumentoContexto(actual)).toBe(false);
    for (const documento of vm.visibleDocuments) {
        expect(vm.puedeRevisarDocumento(documento)).toBe(false);
        expect(vm.puedeCargarDocumento(documento)).toBe(false);
    }
});
it("un requisito sin archivo no adopta el documento actual de una revisión archivada", () => {
    const actual = { id: 5, tipo: "ine", es_actual: true };
    const vm = render({ tipo: "ine", documento: null, revision_vigente: false }, { cliente: { id: 1, documentos: [actual] } });
    expect(vm.visibleDocuments).toHaveLength(2);
    expect(vm.visibleDocuments[0].id).toBeUndefined();
    expect(vm.esDocumentoContexto(actual)).toBe(false);
    expect(vm.puedeCargarDocumento(vm.visibleDocuments[0])).toBe(false);
});
it("el lector no abre editores ni envía cargas o revisiones desde métodos internos", () => {
    const vm = render(null, { can: { update: false } });
    vm.openDocumentUpload();
    vm.openReview({ id: 4, estado: "recibido" });
    const post = vi.spyOn(vm.documentForm, "post");
    const patch = vi.spyOn(vm.reviewForm, "patch");
    vm.uploadDocument();
    vm.updateDocumentStatus();
    expect(vm.documentDialog).toBe(false);
    expect(vm.reviewDialog).toBe(false);
    expect(post).not.toHaveBeenCalled();
    expect(patch).not.toHaveBeenCalled();
});
it.each([false, true])("envía la fecha elegida del calendario como fecha civil al recibir o sustituir (solicitud: %s)", (desdeSolicitud) => {
    const documento = { id: 4, tipo: "ine", es_actual: true, fecha_vencida: true };
    const contexto = desdeSolicitud ? { tipo: "ine", documento, accion: "sustituir", carga_url: "/carga/4" } : null;
    const vm = render(contexto);
    vm.openDocumentUpload(documento);
    const elegida = new Date(2027, 2, 1);
    vm.documentForm.vence_en = elegida;
    const transform = vi.spyOn(vm.documentForm, "transform");
    const post = vi.spyOn(vm.documentForm, "post").mockImplementation(() => {});

    vm.uploadDocument();

    const payload = transform.mock.calls[0][0](vm.documentForm.data());
    expect(payload.vence_en).toBe("2027-03-01");
    expect(payload.reemplaza_documento_id).toBe(4);
    expect(vm.documentForm.vence_en).toEqual(elegida);
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][1].forceFormData).toBe(true);
    if (desdeSolicitud) expect(payload.accion_documental).toBe("sustituir");

    vm.documentForm.vence_en = null;
    expect(transform.mock.calls[0][0](vm.documentForm.data()).vence_en).toBeNull();
});
it("cambiar cliente limpia archivos, errores y diálogos incluso sin contexto de solicitud", async () => {
    const vm = render();
    vm.openDocumentUpload();
    vm.documentForm.archivo = new File(["sintético"], "evidencia.pdf");
    vm.documentForm.errors.archivo = "Revisa el archivo";
    await wrapper.setProps({ cliente: { id: 2, documentos: [] }, pestanaInicial: "documentos" });
    expect(vm.documentDialog).toBe(false);
    expect(vm.documentForm.archivo).toBe(null);
    expect(vm.documentForm.errors).toEqual({});
    expect(vm.activeTab).toBe("documentos");
});
it("muestra el día exacto de vigencia y distingue vencidos y ausencia de fecha", () => {
    const vm = render();
    expect(vm.vigenciaDocumento({ nombre_original: "archivo.pdf", vence_en: "2027-02-28T00:00:00.000000Z" })).toBe("Válido hasta el 28/02/2027");
    expect(vm.vigenciaDocumento({ nombre_original: "archivo.pdf", vence_en: "2026-02-28", fecha_vencida: true })).toBe("Venció el 28/02/2026");
    expect(vm.vigenciaDocumento({ nombre_original: "archivo.pdf" })).toBe("Sin fecha de vencimiento registrada");
    expect(vm.vigenciaDocumento({})).toBe("");
});
it("paginar y actualizar generaciones refresca también el documento y sus permisos", async () => {
    const vm = render({ tipo: "ine", documento: { id: 4 } });
    const get = vi.spyOn(router, "get").mockImplementation(() => {});
    const reload = vi.spyOn(router, "reload").mockImplementation(options => options.onFinish());
    vm.changeGeneratedPage({ page: 1 });
    await vm.reloadGeneratedDocuments();
    expect(get.mock.calls[0][1]).toEqual({ pestana: "documentos", documentos_page: 2 });
    for (const options of [get.mock.calls[0][2], reload.mock.calls[0][0]]) {
        expect(options.only).toEqual(expect.arrayContaining(["documentosGenerados", "cliente", "documentoSolicitud", "can", "resumen", "auth", "pendientes", "versionPerfil", "renovaciones", "politicaDocumental"]));
        expect(options.preserveState).toBe(true);
    }
});
it("retira una revisión abierta al archivar la solicitud durante una recarga parcial", async () => {
    const documento = { id: 4, tipo: "ine", estado: "recibido", es_actual: true };
    const contexto = { tipo: "ine", documento, accion: "revisar", revision_url: "/revision/4", revision_vigente: true };
    const vm = render(contexto, { cliente: { id: 1, documentos: [documento] } });
    await flushPromises();
    vm.openReview(documento);
    vm.reviewForm.motivo_rechazo = "Captura pendiente";
    await wrapper.setProps({ documentoSolicitud: { ...contexto, accion: null, revision_url: null, revision_vigente: false } });
    expect(vm.reviewDialog).toBe(false);
    expect(vm.reviewForm.motivo_rechazo).toBe("");
    expect(vm.puedeRevisarDocumento(documento)).toBe(false);
    const patch = vi.spyOn(vm.reviewForm, "patch");
    vm.updateDocumentStatus();
    expect(patch).not.toHaveBeenCalled();
});
it("perder el permiso limpia carga y revisión aunque las URLs permanezcan iguales", async () => {
    const documento = { id: 4, tipo: "ine", estado: "recibido", es_actual: true };
    const vm = render({ tipo: "ine", documento, carga_url: "/carga", revision_url: "/revision/4" });
    await flushPromises();
    vm.openDocumentUpload(documento);
    vm.documentForm.archivo = new File(["sintético"], "evidencia.pdf");
    vm.openReview(documento);
    await wrapper.setProps({ can: { update: false } });
    expect(vm.documentDialog).toBe(false);
    expect(vm.reviewDialog).toBe(false);
    expect(vm.documentForm.archivo).toBe(null);
    expect(vm.selectedDocument).toBe(null);
    expect(vm.puedeCargarDocumento(documento)).toBe(false);
    expect(vm.puedeRevisarDocumento(documento)).toBe(false);
});
it("no pide revisar o sustituir la evidencia histórica ni de una revisión archivada", () => {
    const historico = { id: 4, tipo: "ine", es_actual: false, fecha_vencida: true };
    const vm = render({ tipo: "ine", documento: historico, revision_vigente: false });
    expect(vm.siguientePasoDocumento(historico)).toBe("");
    expect(vm.siguientePasoDocumento({ ...historico, es_actual: true, estado: "recibido" })).toBe("");
    expect(vm.siguientePasoDocumento({ id: 5, es_actual: true, fecha_vencida: true })).toContain("sustituirlo");
    expect(vm.siguientePasoDocumento({ id: 6, es_actual: true, estado: "recibido", archivo_disponible: true })).toContain("Falta revisar");
});
it("explica un archivo faltante y ofrece sustituirlo cuando corresponde al documento editable", async () => {
    const documento = { id: 4, nombre_original: "evidencia.pdf", archivo_disponible: false, es_actual: true };
    const vm = render();
    expect(vm.siguientePasoDocumento(documento)).toBe("El archivo registrado no está disponible. Puedes sustituirlo.");
    await wrapper.setProps({ can: { update: false } });
    expect(vm.siguientePasoDocumento(documento)).toBe("El archivo registrado no está disponible.");
    await wrapper.setProps({ can: { update: true }, documentoSolicitud: { documento: { id: 8 }, carga_url: "/carga" } });
    expect(vm.siguientePasoDocumento(documento)).toBe("El archivo registrado no está disponible.");
});
it("abrir referencias y garantías existentes establece una base limpia", async () => {
    const vm = render();
    vm.openReference({ id: 2, tipo: "personal", nombre: "Referencia sintética", telefono: "5555555555" });
    await flushPromises();
    expect(hasUnsavedChanges()).toBe(false);
    vm.closeEditor("reference");
    vm.openGuarantee({ id: 3, propietario_cliente_id: 1, tipo: "prendaria", descripcion: "Garantía sintética", valor_estimado: "1500.00", moneda: "MXN" });
    await flushPromises();
    expect(hasUnsavedChanges()).toBe(false);
    vm.closeEditor("guarantee");
    vm.openReference();
    await flushPromises();
    expect(vm.referenceForm.nombre).toBe("");
    expect(hasUnsavedChanges()).toBe(false);
});
it("descarte rechazado conserva el diálogo y aceptar limpia archivos y captura", async () => {
    const vm = render();
    vm.openDocumentUpload({ id: 4, tipo: "identificacion", nombre: "Documento sintético" });
    await flushPromises();
    expect(hasUnsavedChanges()).toBe(false);
    vm.documentForm.archivo = new File(["sintético"], "evidencia.pdf", { type: "application/pdf" });
    vm.documentForm.errors.archivo = "Revisa el archivo";
    await flushPromises();
    const confirm = vi.spyOn(window, "confirm").mockReturnValue(false);
    vm.closeEditor("document");
    expect(vm.documentDialog).toBe(true);
    expect(vm.documentForm.errors.archivo).toBe("Revisa el archivo");
    confirm.mockReturnValue(true);
    vm.closeEditor("document");
    await flushPromises();
    expect(vm.documentDialog).toBe(false);
    expect(vm.documentForm.archivo).toBe(null);
    expect(hasUnsavedChanges()).toBe(false);
    vm.openGeneration();
    await flushPromises();
    expect(hasUnsavedChanges()).toBe(false);
    vm.closeEditor("generation");
});

it("muestra la razón social y conserva titular y clase al sustituir sin mezclar versiones", async () => {
    const cliente = { id: 8, datos_fiscales: { tipo_persona: "moral", razon_social: "Empresa sintética" }, documentos: [] };
    const documento = { id: 53, tipo: "adicional", participacion_id: 42, clase_pm: "identificacion" };
    const vm = render(null, { cliente, sociedad: { participantes: [{ id: 42, nombre: "Titular" }] } });
    await flushPromises();
    expect(vm.nombreCompleto).toBe("Empresa sintética");
    vm.openDocumentUpload(documento);
    expect(vm.documentForm.participacion_id).toBe(42);
    expect(vm.documentForm.clase_pm).toBe("identificacion");
    await wrapper.setProps({ can: { update: false } });
    expect(vm.documentDialog).toBe(false);
    expect(vm.puedeCargarDocumento(documento)).toBe(false);
});
