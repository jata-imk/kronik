import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login } from "./support/auth.js";

const perfilChecklist = perfil => ({ email: `${perfil}.checklist@example.test`, password: "password" });
const comprobante = {
    name: "comprobante-domicilio-sintetico.png",
    mimeType: "image/png",
    buffer: Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=", "base64"),
};

test.skip(process.env.E2E_CHECKLIST_DOCUMENTAL !== "true", "Requiere el fixture aislado del checklist documental.");

async function validarConTeclado(page, nombreArchivo) {
    await expect(page.getByRole("img", { name: nombreArchivo })).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await page.getByRole("button", { name: "Revisar documento" }).press("Enter");
    await page.getByRole("button", { name: "Aplicar estado" }).press("Enter");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await expect(page.getByText("Validado", { exact: true })).toBeVisible();
}

async function volverConTeclado(page, detalle) {
    await page.getByRole("link", { name: "Volver a la solicitud" }).press("Enter");
    await expect(page).toHaveURL(`${detalle}?enfocar=requisitos`);
    await expect(page.getByRole("heading", { name: "Requisitos para aprobación" })).toBeFocused();
}

test("resuelve dos requisitos documentales desde el mismo folio con permisos, teclado y móvil", async ({ browser, page }, testInfo) => {
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, perfilChecklist("operador"));
    await page.goto("/solicitudes");
    await page.getByRole("row", { name: /Caso Checklist/ }).getByRole("link").click();
    await expect(page).toHaveURL(/\/solicitudes\/\d+$/);
    const detalle = page.url();
    const folio = await page.getByRole("heading", { level: 1 }).innerText();

    const lector = await browser.newPage({ baseURL: new URL(detalle).origin });
    await failOnConsoleErrors(lector);
    await login(lector, perfilChecklist("lector"));
    await lector.goto(detalle);
    await lector.getByRole("link", { name: "Ver identificación" }).first().press("Enter");
    await expect(lector.getByRole("img", { name: /identificacion-sintetica/ })).toBeVisible();
    await lector.keyboard.press("Escape");
    await expect(lector.getByRole("button", { name: "Revisar documento" })).toHaveCount(0);
    await expect(lector.getByRole("button", { name: "Datos generales" })).toHaveCount(0);
    await expect(lector.getByText("El responsable del expediente puede resolver el pendiente.")).toHaveCount(0);
    await volverConTeclado(lector, detalle);
    await lector.close();

    const revisarIne = page.getByRole("listitem").filter({ hasText: "Documento: INE" }).getByRole("link", { name: "Revisar identificación" });
    await revisarIne.scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath("checklist-escritorio.png"), animations: "disabled" });
    await revisarIne.press("Enter");
    await validarConTeclado(page, /identificacion-sintetica/);
    await volverConTeclado(page, detalle);
    await expect(page.getByRole("heading", { level: 1, name: folio })).toBeAttached();
    await expect(page.getByRole("link", { name: "Revisar identificación" })).toHaveCount(0);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole("link", { name: "Cargar comprobante de domicilio" }).first().press("Enter");
    await page.getByRole("button", { name: "Cargar documento" }).press("Enter");
    await page.locator('input[type="file"]').setInputFiles(comprobante);
    const descarte = page.waitForEvent("dialog");
    const cancelar = page.getByRole("button", { name: "Cancelar", exact: true }).press("Enter");
    const dialogo = await descarte;
    expect(dialogo.message()).toContain("Hay cambios sin guardar");
    await dialogo.dismiss();
    await cancelar;
    await expect(page.getByRole("button", { name: "Quitar selección" })).toBeVisible();
    await page.getByRole("button", { name: "Guardar archivo" }).press("Enter");
    await expect(page).toHaveURL(/\/documentos\/comprobante_domicilio\/\d+$/);
    await validarConTeclado(page, comprobante.name);
    await expect(page.getByRole("link", { name: "Volver a la solicitud" })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await page.screenshot({ path: testInfo.outputPath("comprobante-validado-movil.png"), animations: "disabled" });
    await volverConTeclado(page, detalle);
    await expect(page.getByRole("link", { name: "Cargar comprobante de domicilio" })).toHaveCount(0);
    await expect(page.getByRole("link", { name: "Revisar comprobante de domicilio" })).toHaveCount(0);
    assertNoConsoleErrors();
});
