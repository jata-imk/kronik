import { expect, test } from "@playwright/test";
import { login } from "./support/auth.js";

test("guarda una captura comercial y la recupera por ID en móvil", async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto("/prospectos");
    await page.getByLabel("Nombre", { exact: true }).fill("Persona comercial de prueba");
    await page.getByLabel("Correo electrónico").fill("prospecto-movil@example.test");
    const [busqueda] = await Promise.all([
        page.waitForResponse((response) => response.url().endsWith("/prospectos/coincidencias")),
        page.getByRole("button", { name: "Buscar coincidencias" }).click(),
    ]);
    expect(busqueda.ok()).toBe(true);
    await expect(page.getByText("No se encontraron coincidencias visibles.")).toBeVisible({ timeout: 30_000 });
    await page.getByRole("button", { name: "Guardar captura" }).click();
    await expect(page).toHaveURL(/prospectos\?captura=\d+/);
    await page.reload();
    await expect(page.getByRole("heading", { name: "Persona comercial de prueba" })).toBeVisible();
    await expect(page.getByText("prospecto-movil@example.test")).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await testInfo.attach("ficha-movil", { body: await page.screenshot(), contentType: "image/png" });
});
