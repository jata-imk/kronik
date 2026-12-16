import { execFileSync } from "node:child_process";
import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login, users } from "./support/auth.js";

test.setTimeout(240_000);

function seedClientes() {
    const output = execFileSync("php", ["artisan", "db:seed", "--class=E2eSolicitudesClienteSeeder", "--force"], {
        cwd: new URL("../..", import.meta.url),
        encoding: "utf8",
    });
    const id = (key) => output.match(new RegExp(`^SOLICITUDES_CLIENTE_${key}=(\\d+)$`, "m"))?.[1];
    const ids = { primera: id("PRIMERA"), segunda: id("SEGUNDA"), sin: id("SIN") };
    expect(Object.values(ids).every(Boolean), output).toBe(true);

    return ids;
}

const menubar = (page) => page.getByRole("menubar", { name: "Acciones de esta pantalla" });
const acceso = (page) => menubar(page).getByRole("menuitem", { name: "Solicitudes del cliente", exact: true });

test("solicitudes del cliente: homónimos, filtros, sucursal, teclado y móvil", async ({ page }, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    const ids = seedClientes();

    // Keyboard: reach the contextual action from the client detail and open it with Enter.
    await page.goto(`/clientes/${ids.primera}`);
    // PrimeVue Menubar keeps DOM focus on the bar and moves a virtual focus with the arrow keys.
    await menubar(page).focus();
    await expect(menubar(page)).toBeFocused();
    for (let step = 0; step < 8 && (await acceso(page).getAttribute("data-p-focused")) !== "true"; step++) {
        await page.keyboard.press("ArrowRight");
    }
    await expect(acceso(page)).toHaveAttribute("data-p-focused", "true");
    await page.keyboard.press("Enter");
    await expect(page).toHaveURL(new RegExp(`/clientes/${ids.primera}/solicitudes$`));
    await expect(page.getByRole("heading", { name: "Solicitudes de Homónima Prueba Contextual" })).toBeVisible();
    await expect(page.getByText(`Solo solicitudes del cliente #${ids.primera}`)).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath("solicitudes-cliente-escritorio.png"), fullPage: true });

    const sucursalInicial = await page.locator("#consulta-sucursal").innerText();
    // Ten per page: the second page keeps the exact client and the active branch scope.
    const paginator = page.locator(".p-paginator");
    await paginator.locator(".p-select").click();
    await page.getByRole("option", { name: "10", exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`/clientes/${ids.primera}/solicitudes\\?.*por_pagina=10`));
    await paginator.getByRole("button", { name: /Página 2|2/ }).last().click();
    await expect(page).toHaveURL(new RegExp(`/clientes/${ids.primera}/solicitudes\\?.*page=2`));
    await expect(page.locator(".k-desktop-records tbody tr")).toHaveCount(2);

    await expect(page.locator("#consulta-sucursal")).toHaveText(sucursalInicial);
    // Consultar exclusivamente las dos solicitudes de Norte.
    await page.locator("#consulta-sucursal").click();
    await page.getByRole("option", { name: "Sucursal Norte", exact: true }).click();
    await page.getByRole("button", { name: "Buscar", exact: true }).click();
    await expect(page).toHaveURL(new RegExp('/clientes/' + ids.primera + '/solicitudes\\?.*scope=all'));
    await expect(page.locator(".k-desktop-records tbody tr")).toHaveCount(2);

    await expect(page.locator("#consulta-sucursal")).toContainText("Sucursal Norte");
    await page.reload();
    await expect(page.locator("#consulta-sucursal")).toContainText("Sucursal Norte");

    // The homonym only sees its own three solicitudes.
    await page.goto(`/clientes/${ids.segunda}`);
    await acceso(page).click();
    await expect(page).toHaveURL(new RegExp(`/clientes/${ids.segunda}/solicitudes$`));
    await expect(page.locator(".k-desktop-records tbody tr")).toHaveCount(3);

    // Client without solicitudes, opened from the dossier.
    await page.goto(`/clientes/${ids.sin}/expediente`);
    await acceso(page).click();
    await expect(page.getByText("Este cliente no tiene solicitudes con estos filtros").filter({ visible: true }).first()).toBeVisible();

    // Mobile: the collapsed bar exposes the action and the tray renders record cards.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/clientes/${ids.segunda}`);
    const toggle = page.getByRole("button", { name: "Abrir acciones de esta pantalla", exact: true });
    if (await toggle.isVisible()) await toggle.click();
    await acceso(page).click();
    await expect(page).toHaveURL(new RegExp(`/clientes/${ids.segunda}/solicitudes$`));
    await expect(page.locator(".k-mobile-records article")).toHaveCount(3);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: testInfo.outputPath("solicitudes-cliente-movil.png"), fullPage: true });
    assertConsole();
});

test("solicitudes del cliente: sin permiso no hay acceso ni URL directa", async ({ page }) => {
    await login(page, users.reader);
    await page.goto("/clientes/1");
    await expect(page.getByRole("menuitem", { name: "Solicitudes del cliente", exact: true })).toHaveCount(0);
    const response = await page.goto("/clientes/1/solicitudes");
    expect(response.status()).toBe(403);
});
