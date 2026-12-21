import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login } from "./support/auth.js";

test("publica requisitos, consulta su versión y confirma el perfil sin recaptura", async ({ page }, testInfo) => {
    test.setTimeout(120000);
    const revisar = await failOnConsoleErrors(page);
    await login(page);
    await page.goto("/admin/configuracion-empresa");
    const panel = page.locator("details").filter({ hasText: "Expediente y perfil económico" }).first();
    await panel.locator("summary").first().click();
    await panel.getByLabel("Nombre del nuevo tipo documental").fill("Carta laboral");
    await panel.getByRole("button", { name: "Añadir tipo" }).click();
    await panel.getByRole("button", { name: "Añadir requisito" }).click();
    await panel
        .getByRole("combobox", { name: "Documento", exact: true })
        .last()
        .selectOption({ label: "Carta laboral" });
    await panel.getByText("Renovación económica · Persona física").click();
    await panel.getByLabel("Plazo fisica").fill("6");
    await panel.getByRole("button", { name: "Revisar cambios" }).click();
    await panel.getByLabel(/Confirmo la publicación/).check();
    await panel.getByRole("button", { name: "Publicar versión" }).click();
    await expect(page.locator("summary").filter({ hasText: "Versión 1" })).toBeVisible();
    await page.goto("/admin/configuracion-empresa?modo=consulta&expediente_version=1");
    await expect(panel.getByText("Retirar Carta laboral")).toBeVisible();
    await expect(panel.getByRole("button", { name: "Publicar versión" })).toHaveCount(0);
    await page.screenshot({ path: testInfo.outputPath("configuracion.png"), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("/clientes/1/expediente");
    await page.locator("#actividad").fill("Servicios de prueba");
    await page.getByRole("button", { name: "Guardar y confirmar revisión" }).click();
    await expect(page.getByText(/Revisiones económicas · Última confirmación/)).toBeVisible();
    await page.getByRole("button", { name: "Confirmar sin cambios" }).click();
    await expect(page.locator("summary").filter({ hasText: "Usuario #" })).toHaveCount(2);
    await page.getByRole("button", { name: "Documentos", exact: true }).click();
    const carta = page.getByRole("article").filter({ hasText: "Carta laboral" }).first();
    await carta.getByRole("button", { name: "Recibir", exact: true }).click();
    const dialog = page.getByRole("dialog");
    await dialog
        .getByLabel("Archivo privado")
        .setInputFiles({
            name: "carta.pdf",
            mimeType: "application/pdf",
            buffer: Buffer.from("%PDF-1.4\n% Carta sintética\n%%EOF"),
        });
    await dialog.getByRole("button", { name: "Guardar archivo" }).click();
    await expect(carta).toContainText("Vigente");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await page.screenshot({ path: testInfo.outputPath("expediente.png"), fullPage: true });
    await page.getByRole("article", { name: "Carta laboral" }).getByRole("button", { name: "Marcar como vencido" }).click();
    await expect(dialog).toContainText("dejará de acreditar");
    await dialog.getByRole("button", { name: "Aplicar estado" }).click();
    await expect(carta).toContainText("Vencido");
    revisar();
});
