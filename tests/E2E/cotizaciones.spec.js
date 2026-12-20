import { test, expect } from "@playwright/test";
import { login, failOnConsoleErrors, users } from "./support/auth.js";

test("emite cotización informativa desde simulador, consulta PDF real y entra desde persona en escritorio y móvil", async ({ page }, testInfo) => {
    test.setTimeout(180_000);
    const assertConsole = await failOnConsoleErrors(page);
    await login(page, users.superAdmin);

    // 1. Abrir Cotizaciones desde el simulador de Productos crediticios
    await page.goto("/productos-crediticios", { waitUntil: "domcontentloaded" });
    await page.getByRole("button", { name: "Simular", exact: true }).first().click();
    await expect(page.getByText("Simulador de crédito simple")).toBeVisible();
    await page.getByRole("button", { name: "Emitir cotización informativa", exact: true }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/nueva/, { timeout: 20_000 });

    // 2. Capturar nombre libre opcional y ajuste de tasa ordinaria, previsualizar y emitir
    await page.locator("#cot-nombre-visible").fill("Prospecto E2E Sintético");
    await page.locator("#cot-mostrar-nombre").check();
    await page.locator("#cot-ajuste-tasa_ordinaria_anual").fill("24");
    await page.getByRole("button", { name: "Calcular vista previa", exact: true }).click();
    await expect(page.getByText("Vista previa del cálculo del servidor")).toBeVisible({ timeout: 20_000 });

    await page.getByRole("button", { name: "Emitir cotización y generar PDF", exact: true }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/\d+$/, { timeout: 90_000 });

    // 3. Verificar consulta histórica, folio COT, comparación interna y PDF original listo
    await expect(page.getByText(/-COT-\d{6}/).first()).toBeVisible();
    await expect(page.getByText("Prospecto E2E Sintético")).toBeVisible();
    await expect(page.getByText("PDF original listo")).toBeVisible({ timeout: 45_000 });
    await expect(page.getByText("Comparación interna · Condiciones base vs efectivas")).toBeVisible();
    await expect(page.getByText("Evidencia y huellas criptográficas (SHA-256)")).toBeVisible();

    await page.screenshot({ path: testInfo.outputPath("cotizacion-show-desktop.png"), fullPage: true });

    // 4. Descargar PDF real y comprobar encabezados/bytes %PDF-
    const downloadHref = await page.getByRole("link", { name: "Descargar PDF" }).getAttribute("href");
    expect(downloadHref).toBeTruthy();
    const pdfResponse = await page.request.get(downloadHref);
    expect(pdfResponse.status()).toBe(200);
    expect(pdfResponse.headers()["content-type"]).toContain("application/pdf");
    const pdfBuffer = await pdfResponse.body();
    expect(pdfBuffer.subarray(0, 5).toString("latin1")).toBe("%PDF-");

    // 5. Recuperación por folio desde listado y verificación de modo oscuro
    const folio = (await page.locator("h1").textContent()).match(/[A-Z0-9-]+-COT-\d{6}/)[0];
    await page.goto("/cotizaciones", { waitUntil: "domcontentloaded" });
    await expect(page.getByText(folio)).toBeVisible();
    await page.locator("#cot-folio-exacto").fill(folio);
    await page.getByRole("button", { name: "Abrir folio", exact: true }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/\d+$/);

    await page.evaluate(() => document.documentElement.classList.add("app-dark"));
    await page.screenshot({ path: testInfo.outputPath("cotizacion-show-dark.png"), fullPage: true });
    await page.evaluate(() => document.documentElement.classList.remove("app-dark"));

    // 6. Acceso a Cotizaciones desde un cliente existente (con destinatario precargado)
    await page.goto("/clientes/1", { waitUntil: "domcontentloaded" });
    await page.getByRole("link", { name: "Nueva cotización" }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/nueva\?.*cliente_id=1/, { timeout: 20_000 });
    await expect(page.getByRole("button", { name: "Quitar vínculo" })).toBeVisible();
    await expect(page.getByText("Mostrar nombre del destinatario en el PDF generado")).toBeVisible();

    // 7. Vista móvil sin desbordamiento horizontal
    await page.setViewportSize({ width: 390, height: 844 });
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1)).toBe(true);
    await page.screenshot({ path: testInfo.outputPath("cotizacion-create-mobile.png"), fullPage: true });

    assertConsole();
});

test("acceso denegado a cotizaciones sin permiso", async ({ page }) => {
    await login(page, users.denied);
    const response = await page.goto("/cotizaciones", { waitUntil: "domcontentloaded" });
    expect(response.status()).toBe(403);
    await expect(page.getByText(/403|prohibido|forbidden|autorizado/i).first()).toBeVisible();
});
