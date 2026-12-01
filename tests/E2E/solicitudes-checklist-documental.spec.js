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
    const destacado = page.locator(".document-row-highlighted");
    await expect(destacado).toContainText("Falta revisar el archivo");
    await destacado.getByRole("button", { name: /^Ver / }).press("Enter");
    await expect(page.getByRole("img", { name: nombreArchivo })).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await destacado.getByRole("button", { name: "Revisar documento" }).press("Enter");
    await page.getByRole("button", { name: "Aplicar estado" }).press("Enter");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await expect(destacado.getByText("Validado", { exact: true })).toBeVisible();
    await expect(destacado).not.toContainText("Falta revisar el archivo");
}

async function volverConTeclado(page, detalle) {
    await page.getByRole("link", { name: "Volver a la solicitud" }).press("Enter");
    await expect(page).toHaveURL(`${detalle}?enfocar=requisitos`);
    await expect(page.getByRole("heading", { name: "Requisitos para aprobación" })).toBeFocused();
}

test("resuelve dos requisitos documentales desde el mismo folio con permisos, teclado y móvil", async ({ browser, page }, testInfo) => {
    test.setTimeout(240_000);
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
    await expect(lector.getByRole("navigation", { name: "Secciones del expediente" })).toBeVisible();
    await expect(lector.locator(".document-row")).not.toHaveCount(1);
    await expect(lector.getByRole("dialog")).toHaveCount(0);
    await lector.locator(".document-row-highlighted").getByRole("button", { name: /^Ver / }).press("Enter");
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
    const requisito = page.locator(".document-row-highlighted");
    await expect(requisito).toContainText("identificacion-sintetica");
    const seleccion = new URL(page.url());
    for (const campo of ["solicitud", "revision", "tipo", "documento"]) {
        expect(seleccion.searchParams.get(campo)).toBeTruthy();
    }
    const finales = page.locator(".document-final-section");
    await finales.getByRole("button", { name: /next page|página siguiente/i }).click();
    seleccion.searchParams.set("documentos_page", "2");
    await expect(page).toHaveURL(url => url.pathname === seleccion.pathname
        && [...seleccion.searchParams].every(([campo, valor]) => url.searchParams.get(campo) === valor));
    await expect(finales.getByText("final-sintetico-11.pdf", { exact: false })).toBeVisible();
    await page.reload();
    await expect(requisito).toContainText("identificacion-sintetica");
    await expect(finales.getByText("final-sintetico-11.pdf", { exact: false })).toBeVisible();
    const secciones = page.getByRole("navigation", { name: "Secciones del expediente" });
    await secciones.getByRole("button", { name: "Perfil económico" }).click();
    await expect(requisito).toBeHidden();
    await expect(page.getByRole("link", { name: "Volver a la solicitud" })).toBeVisible();
    await secciones.getByRole("button", { name: "Documentos", exact: true }).click();

    // Another session replaces the selected evidence while this dossier stays open.
    const concurrente = await browser.newPage({ baseURL: new URL(detalle).origin });
    const assertConcurrente = await failOnConsoleErrors(concurrente);
    await login(concurrente, perfilChecklist("operador"));
    await concurrente.goto(seleccion.toString());
    const otroRequisito = concurrente.locator(".document-row-highlighted");
    await otroRequisito.getByRole("button", { name: "Revisar documento" }).click();
    await concurrente.getByRole("button", { name: "Rechazar", exact: true }).click();
    await concurrente.getByLabel("Motivo de rechazo").fill("Sustitución sintética para comprobar una consulta abierta.");
    await concurrente.getByRole("button", { name: "Aplicar estado" }).click();
    await otroRequisito.getByRole("button", { name: "Sustituir documento" }).click();
    const nuevaIne = { ...comprobante, name: "identificacion-sustituta-sintetica.png" };
    await concurrente.locator('input[type="file"]').setInputFiles(nuevaIne);
    await concurrente.getByRole("button", { name: "Guardar archivo" }).click();
    await expect(otroRequisito).toContainText(nuevaIne.name);
    assertConcurrente();
    await concurrente.close();

    await expect(requisito.getByRole("button", { name: "Revisar documento" })).toBeVisible();
    await finales.getByRole("button", { name: /previous page|página anterior/i }).click();
    await expect(requisito).toHaveAttribute("data-documento-id", seleccion.searchParams.get("documento"));
    await expect(requisito).toContainText("Anterior");
    await expect(requisito.getByRole("button", { name: "Revisar documento" })).toHaveCount(0);
    await expect(requisito.getByRole("button", { name: "Sustituir documento" })).toHaveCount(0);
    await volverConTeclado(page, detalle);
    await page.getByRole("link", { name: "Revisar identificación" }).first().press("Enter");
    await validarConTeclado(page, nuevaIne.name);
    await volverConTeclado(page, detalle);
    await expect(page.getByRole("heading", { level: 1, name: folio })).toBeAttached();
    await expect(page.getByRole("link", { name: "Revisar identificación" })).toHaveCount(0);

    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole("link", { name: "Cargar comprobante de domicilio" }).first().press("Enter");
    await expect(page.getByRole("navigation", { name: "Secciones del expediente" })).toBeVisible();
    await expect(page.locator("#documento-solicitud-titulo")).toBeFocused();
    await page.locator(".document-row-highlighted").getByRole("button", { name: "Cargar documento", exact: true }).press("Enter");
    const fecha = new Date();
    fecha.setDate(fecha.getDate() + 90);
    const dia = String(fecha.getDate()).padStart(2, "0");
    const mes = String(fecha.getMonth() + 1).padStart(2, "0");
    await page.getByLabel("Fecha de vencimiento").fill(`${dia}-${mes}-${fecha.getFullYear()}`);
    await page.getByLabel("Fecha de vencimiento").press("Tab");
    await page.locator('input[type="file"]').setInputFiles(comprobante);
    const descarte = page.waitForEvent("dialog");
    const cancelar = page.getByRole("button", { name: "Cancelar", exact: true }).press("Enter");
    const dialogo = await descarte;
    expect(dialogo.message()).toContain("Hay cambios sin guardar");
    await dialogo.dismiss();
    await cancelar;
    await expect(page.getByRole("button", { name: "Quitar selección" })).toBeVisible();
    await page.getByRole("button", { name: "Guardar archivo" }).press("Enter");
    await expect(page).toHaveURL(url => /\/clientes\/\d+\/expediente$/.test(url.pathname)
        && url.searchParams.get("tipo") === "comprobante_domicilio" && !!url.searchParams.get("documento"));
    await expect(page.locator(".document-row-highlighted")).toContainText(`Válido hasta el ${dia}/${mes}/${fecha.getFullYear()}`);
    await validarConTeclado(page, comprobante.name);
    await expect(page.getByRole("link", { name: "Volver a la solicitud" })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await page.screenshot({ path: testInfo.outputPath("comprobante-validado-movil.png"), animations: "disabled" });
    for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: 1000 });
        for (const oscuro of [false, true]) {
            await page.evaluate(dark => document.documentElement.classList.toggle("app-dark", dark), oscuro);
            await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
            await page.locator(".document-row-highlighted").scrollIntoViewIfNeeded();
            await page.screenshot({ path: testInfo.outputPath(`documentos-${width}-${oscuro ? "oscuro" : "claro"}.png`), animations: "disabled" });
        }
    }
    await page.getByRole("link", { name: "Gestionar otros documentos del cliente" }).click();
    await expect(page).toHaveURL(url => url.pathname.endsWith("/expediente")
        && url.searchParams.get("pestana") === "documentos" && !url.searchParams.has("revision"));
    await expect(page.locator(".document-row-highlighted")).toHaveCount(0);
    await expect(page.getByRole("button", { name: "Documento adicional", exact: true })).toBeVisible();
    await volverConTeclado(page, detalle);
    await expect(page.getByRole("link", { name: "Cargar comprobante de domicilio" })).toHaveCount(0);
    await expect(page.getByRole("link", { name: "Revisar comprobante de domicilio" })).toHaveCount(0);
    assertNoConsoleErrors();
});

test.describe("Fecha civil documental", () => {
    test.use({ timezoneId: "Asia/Tokyo" });
    test("sustituye un vencido con el día elegido en Tokio y conserva el archivo anterior", async ({ page }) => {
        test.setTimeout(180_000);
        page.setDefaultTimeout(15_000);
        page.setDefaultNavigationTimeout(30_000);
        const assertConsole = await failOnConsoleErrors(page);
        await login(page, perfilChecklist("operador"));
        await page.goto("/solicitudes");
        await page.getByRole("row", { name: /Caso Checklist/ }).getByRole("link").click();
        await expect(page).toHaveURL(/\/solicitudes\/\d+$/);
        const detalle = page.url();
        const ine = page.getByRole("listitem").filter({ hasText: "Documento: INE" });
        await ine.getByRole("link").first().click();
        await expect(page.locator(".document-row-highlighted")).toHaveAttribute("data-documento-id", /^\d+$/);
        const idAnterior = await page.locator(".document-row-highlighted").getAttribute("data-documento-id");
        await page.getByRole("link", { name: "Gestionar otros documentos del cliente" }).click();
        await page.locator(`.document-row[data-documento-id="${idAnterior}"]`).getByRole("button", { name: "Sustituir documento" }).click();
        await page.getByLabel("Fecha de vencimiento").fill("01-01-2000");
        await page.getByLabel("Fecha de vencimiento").press("Tab");
        await page.locator('input[type="file"]').setInputFiles({ ...comprobante, name: "identificacion-vencida-fecha.png" });
        await page.getByRole("button", { name: "Guardar archivo" }).click();
        await expect(page.getByRole("dialog")).toHaveCount(0);
        await expect(page.locator(".document-row").filter({ hasText: "identificacion-vencida-fecha.png" })).toContainText("Venció el 01/01/2000");

        await page.goto(detalle);
        await ine.getByRole("link", { name: "Sustituir identificación" }).click();
        const destacado = page.locator(".document-row-highlighted");
        await destacado.getByRole("button", { name: "Sustituir documento" }).click();
        const fecha = new Date();
        fecha.setDate(fecha.getDate() + 90);
        const dia = String(fecha.getDate()).padStart(2, "0");
        const mes = String(fecha.getMonth() + 1).padStart(2, "0");
        const civil = `${fecha.getFullYear()}-${mes}-${dia}`;
        await page.getByLabel("Fecha de vencimiento").fill(`${dia}-${mes}-${fecha.getFullYear()}`);
        await page.getByLabel("Fecha de vencimiento").press("Tab");
        await page.locator('input[type="file"]').setInputFiles({ ...comprobante, name: "identificacion-vigente-fecha.png" });
        const request = page.waitForRequest(req => req.method() === "POST" && req.url().includes("/documentos/"));
        const response = page.waitForResponse(res => res.request().method() === "POST" && res.url().includes("/documentos/"));
        await page.getByRole("button", { name: "Guardar archivo" }).click();
        expect((await request).postData()).toContain(`name="vence_en"\r\n\r\n${civil}\r\n`);
        expect([302, 303]).toContain((await response).status());
        await expect(page.getByRole("dialog")).toHaveCount(0);
        await expect(destacado).toContainText("identificacion-vigente-fecha.png");
        await expect(destacado).toContainText(`Válido hasta el ${dia}/${mes}/${fecha.getFullYear()}`);
        await destacado.locator("details").locator("summary").click();
        await expect(destacado.locator(".history-row").filter({ hasText: "identificacion-vencida-fecha.png" })).toContainText("Venció el 01/01/2000");
        assertConsole();
    });
});
