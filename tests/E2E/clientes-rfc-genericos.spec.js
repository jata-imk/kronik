import { expect, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { failOnConsoleErrors, login } from "./support/auth.js";

for (const [tipo, generic, own] of [["Fisica", "XAXX010101000", "GALA910418AB8"], ["Moral", "XEXX010101000", "KDE260101AB1"]]) {
    test(`${tipo}: alta repetida, corrección y consulta del RFC genérico`, async ({ page }, testInfo) => {
        test.setTimeout(240_000);
        page.setDefaultTimeout(15_000);
        const assertConsole = await failOnConsoleErrors(page);
        await page.route("https://tile.openstreetmap.org/**", route => route.fulfill({ contentType: "image/png", body: Buffer.from(
            "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=", "base64",
        ) }));
        await login(page);
        async function createClient(number) {
            await page.goto("/clientes/create");
            await page.locator("#tipo_persona").click();
            await page.getByRole("option", { name: tipo, exact: true }).click();
            if (tipo === "Fisica") {
                await page.locator("#primer_nombre").fill(`Generico ${tipo} ${number}`);
                await page.locator("#apellido_paterno").fill("Prueba");
                await page.locator("#fecha_nacimiento input").fill("18-04-1991");
                await page.locator("#fecha_nacimiento input").press("Tab");
                await page.locator("#pais_nacimiento_id").click();
                await page.getByRole("option", { name: /México/ }).click();
                await page.locator("#sexo").click();
                await page.getByRole("option", { name: "Femenino", exact: true }).click();
            }
            await page.locator("#email").fill(`generico-${tipo.toLowerCase()}-${number}@example.test`);
            await expect(page.getByRole("combobox", { name: "País seleccionado", exact: true })).toContainText("México +52");
            await page.locator("input[type=tel]").fill("9991234567");
            await page.locator("input[type=tel]").press("Tab");
            if (tipo === "Moral") {
                await expect(page.locator("#curp, #primer_nombre, #sexo")).toHaveCount(0);
            } else await page.locator("#curp").fill("GALA910418MDFRPN01");
            await page.locator("#rfc").fill(generic.toLowerCase());
            await expect(page.locator("#rfc")).toHaveValue(generic);
            await expect(page.getByText("RFC genérico: identidad fiscal propia pendiente.", { exact: true })).toBeVisible();
            if (tipo === "Moral") await page.locator("#razon_social").fill("Empresa de prueba E2E");
            await page.locator("#linea_uno").fill("Calle de prueba 123");
            await page.locator("#codigo_postal").fill("06000");
            await page.getByRole("option", { name: "06000", exact: true }).click();
            await page.locator("#division_admin_tres_id").click();
            await page.getByRole("option").first().click();
            if (tipo === "Moral" && number === 2) {
                await page.getByRole("button", { name: "Copiar al operativo" }).click();
                await expect(page.locator("#linea_uno")).toHaveValue("Calle de prueba 123");
                await page.locator("#linea_uno").fill("Oficina de prueba 456");
                await page.getByRole("button", { name: "Domicilio fiscal", exact: true }).click();
                await expect(page.locator("#linea_uno")).toHaveValue("Calle de prueba 123");
            }
            await page.getByRole("button", { name: "Guardar Cliente", exact: true }).click();
            await expect(page).toHaveURL(/\/clientes\/\d+\/expediente$/, { timeout: 30_000 });
            return page.url().match(/\/clientes\/(\d+)\//)[1];
        }
        const first = await createClient(1);
        if (tipo === "Moral") {
            await page.getByRole("button", { name: "Constitución y socios" }).click();
            await page.getByLabel("Lugar de constitución", { exact: false }).fill("México, Yucatán, Mérida");
            await page.getByRole("button", { name: "Guardar constitución" }).click();
            await expect(page.getByText("Cambios guardados en el expediente.")).toBeVisible();
            await page.getByRole("button", { name: "Añadir participante" }).click();
            await page.getByLabel("Nombre completo", { exact: true }).fill("Representante sintética de prueba");
            await page.getByRole("button", { name: "Buscar coincidencias" }).click();
            await page.getByRole("button", { name: "Guardar participante" }).click();
            await expect(page.getByText(/Representante sintética de prueba · #/)).toBeVisible();
            await page.goto(`/clientes/${first}/expediente?pestana=sociedad`);
            await expect(page.getByText(/Representante sintética de prueba · #/)).toBeVisible();
            await expect(page.getByLabel("Lugar de constitución", { exact: false })).toHaveValue("México, Yucatán, Mérida");
            await page.setViewportSize({ width: 390, height: 844 });
            await page.screenshot({ path: testInfo.outputPath("sociedad-movil.png"), fullPage: true });
            await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBe(0);
            await page.setViewportSize({ width: 1280, height: 900 });
        }
        const second = await createClient(2);
        expect(second).not.toBe(first);
        await page.goto(`/clientes/${second}/edit`);
        await expect(page.locator("#rfc")).toHaveValue(generic);
        if (tipo === "Moral") {
            await page.getByRole("button", { name: "Domicilio operativo", exact: true }).click();
            await expect(page.locator("#linea_uno")).toHaveValue("Oficina de prueba 456");
        }
        await page.locator("#rfc").fill(own);
        await expect(page.getByText("RFC genérico: identidad fiscal propia pendiente.", { exact: true })).toHaveCount(0);
        await page.getByRole("button", { name: "Guardar Cliente", exact: true }).click();
        await expect(page.getByText("Cliente actualizado exitosamente", { exact: true })).toBeVisible();
        await page.reload();
        await expect(page.locator("#rfc")).toHaveValue(own);
        await page.goto(`/clientes/${first}`);
        await expect(page.locator("#rfc")).toHaveValue(generic);
        await expect(page.locator("#rfc")).toBeDisabled();
        await expect(page.getByRole("button", { name: "Guardar Cliente", exact: true })).toHaveCount(0);
        const writes = [];
        page.on("request", r => { if (["POST", "PUT", "PATCH", "DELETE"].includes(r.method())) writes.push(r.url()); });
        await page.locator("form").filter({ has: page.locator("#rfc") }).dispatchEvent("submit");
        expect(writes).toEqual([]);
        await page.setViewportSize({ width: 390, height: 844 });
        await page.locator("#rfc").scrollIntoViewIfNeeded();
        await expect(page.getByText("RFC genérico: identidad fiscal propia pendiente.", { exact: true })).toBeVisible();
        await page.screenshot({ path: testInfo.outputPath(`rfc-${tipo.toLowerCase()}-consulta-movil.png`), fullPage: true });
        assertConsole();
    });
}

test("guarda una captura comercial y la recupera por ID en móvil", async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    const correo = `prospecto-${randomUUID()}@example.test`;
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto("/prospectos");
    await page.getByLabel("Nombre", { exact: true }).fill("Persona comercial de prueba");
    await page.getByLabel("Correo electrónico").fill(correo);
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
    await expect(page.getByText(correo, { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.goto("/prospectos");
    await page.getByLabel("Nombre", { exact: true }).fill("Otra atención");
    await page.getByLabel("Correo electrónico").fill(correo);
    await page.getByRole("button", { name: "Buscar coincidencias" }).click();
    await page.getByRole("button", { name: "Guardar con identidad por confirmar" }).click();
    await expect(page.getByText("Identidad por confirmar. Puedes continuar", { exact: false })).toBeVisible();
    await page.getByRole("button", { name: "Confirmar que es otra persona" }).click();
    await expect(page.getByRole("button", { name: "Confirmar que es otra persona" })).toHaveCount(0);
    await page.getByRole("button", { name: "Nueva solicitud para Otra atención" }).press("Enter");
    await expect(page).toHaveURL(/\/solicitudes\/\d+$/);
    await expect(page.getByText(/Expediente pendiente/).first()).toBeVisible();
    await expect(page.getByRole("link", { name: "Completar expediente" })).toBeVisible();
    await page.reload();
    await expect(page.getByText(/Expediente pendiente/).first()).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath("borrador-movil.png"), fullPage: true });
    await testInfo.attach("ficha-movil", { body: await page.screenshot(), contentType: "image/png" });
});
