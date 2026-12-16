import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login } from "./support/auth.js";

test.beforeEach(async ({ page }) => login(page));

test("recorre clientes, expediente e historial crediticio sin errores de consola", async ({ page }) => {
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await page.goto("/clientes");
    await expect(page.getByRole("row").filter({ hasText: "Ana Lucia Garcia Lopez" })).toBeVisible();
    await expect(page.getByRole("button", { name: "Sucursal actual", exact: true })).toHaveAttribute("aria-pressed", "true");

    const viewButton = page.getByRole("button", { name: /Ver Ana Lucia Garcia Lopez/i });
    await viewButton.hover();
    await expect(page.getByText("Ver cliente", { exact: true })).toBeVisible();
    await viewButton.click();
    await expect(page).toHaveURL(/\/clientes\/\d+/);

    const clientId = page.url().match(/\/clientes\/(\d+)/)?.[1];
    for (const url of [`/clientes/${clientId}`, `/clientes/${clientId}/edit`]) {
        await page.goto(url);
        await expect(page.getByRole("button", { name: "Abrir expediente", exact: true })).toHaveCount(0);
        await expect(page.getByRole("button", { name: "Nueva solicitud", exact: true })).toHaveCount(0);
        const solicitud = page.getByRole("menuitem", { name: "Nueva solicitud", exact: true });
        await expect(solicitud).toBeVisible();
        await solicitud.click();
        await expect(page).toHaveURL(new RegExp(`/solicitudes/create\\?cliente_id=${clientId}$`));
        await expect(page.getByText(/Ana.*Garcia.*Lopez/).first()).toBeVisible();
    }
    await page.goto(`/clientes/${clientId}`);
    await page.getByRole("menuitem", { name: /Expediente KYC|Abrir expediente/ }).click();
    await expect(page).toHaveURL(new RegExp(`/clientes/${clientId}/expediente$`));
    await expect(page.getByText(/Expediente|Perfil KYC/i).first()).toBeVisible();

    await page.goto("/clientes/historial-crediticio");
    await expect(page.getByText(/Historial/i).first()).toBeVisible();
    assertNoConsoleErrors();
});

test("explica los RFC genéricos admitidos y su repetición en el formulario", async ({ page }) => {
    await page.goto("/clientes/create");
    await expect(page.getByText(/Los genéricos pueden repetirse entre clientes/i)).toBeVisible();
});

test("abre perfil, seguridad y tokens API", async ({ page }) => {
    for (const url of ["/user/profile", "/user/api-tokens"]) {
        await page.goto(url);
        await expect(page.locator("body")).not.toContainText(/Server Error|Exception/i);
        await expect(page.locator("main, .layout-main, body").first()).toBeVisible();
    }
});

test("guarda una captura comercial y la recupera por ID en móvil", async ({ page }, testInfo) => {
    test.setTimeout(120_000);
    await page.setViewportSize({ width: 390, height: 844 });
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
