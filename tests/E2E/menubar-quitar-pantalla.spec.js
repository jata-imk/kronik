import { execFileSync } from "node:child_process";
import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login, users } from "./support/auth.js";

test.setTimeout(240_000);
test.describe.configure({ mode: "serial" });

let clienteId;
let compartidaId;

// Seeds per test so a CI retry starts from the same shared configuration.
test.beforeEach(() => {
    const output = execFileSync("php", ["artisan", "db:seed", "--class=E2eMenubarPantallaSeeder", "--force"], {
        cwd: new URL("../..", import.meta.url),
        encoding: "utf8",
    });
    clienteId = output.match(/^MENUBAR_PANTALLA_CLIENTE=(\d+)$/m)?.[1];
    compartidaId = output.match(/^MENUBAR_PANTALLA_COMPARTIDA=(\d+)$/m)?.[1];
    expect(clienteId && compartidaId, output).toBeTruthy();
});

const menubar = (page) => page.getByRole("menubar", { name: "Acciones de esta pantalla" });
const configurar = (page) => page.getByRole("button", { name: "Configurar", exact: true });
const dialog = (page) => page.getByRole("dialog", { name: "Quitar de esta pantalla" });
const opcion = (page) => page.getByRole("menuitem", { name: "Quitar de esta pantalla", exact: true });

async function abrirDialogo(page) {
    await configurar(page).click();
    await opcion(page).click();
    await expect(dialog(page)).toBeVisible();
    await expect(dialog(page).getByTestId("menubar-quitar-pantalla")).toHaveText("Clientes · Información del cliente");
}

test("quitar de esta pantalla: compartido, última asociación, grupo, teclado y móvil", async ({ page, browser }, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    await page.goto(`/clientes/${clienteId}`);
    await expect(menubar(page).getByRole("menuitem", { name: "Acción compartida E2E", exact: true })).toBeVisible();

    // Keyboard: Configurar → option → listbox selection → confirm.
    await configurar(page).focus();
    await page.keyboard.press("Enter");
    await expect(opcion(page)).toBeVisible();
    for (let step = 0; step < 5 && !(await opcion(page).evaluate(node => node.closest("li")?.getAttribute("data-p-focused") === "true")); step++) {
        await page.keyboard.press("ArrowDown");
    }
    await page.keyboard.press("Enter");
    await expect(dialog(page)).toBeVisible();
    await expect(dialog(page)).toContainText("configuración compartida del menú");
    await expect(dialog(page)).toContainText("para todos los usuarios");
    await expect(dialog(page).getByTestId("menubar-quitar-pantalla")).toHaveText("Clientes · Información del cliente");
    const confirmar = dialog(page).getByRole("button", { name: "Quitar de esta pantalla", exact: true });
    await expect(confirmar).toBeDisabled();
    const listbox = dialog(page).getByRole("listbox");
    // PrimeVue ajusta el foco al terminar la transición de apertura del diálogo.
    await dialog(page).evaluate(async (node) => {
        await Promise.allSettled(node.getAnimations().map((animation) => animation.finished));
    });
    await listbox.focus();
    await expect(listbox).toBeFocused();
    const compartida = listbox.getByRole("option", { name: "Acción compartida E2E", exact: true });
    // Wait for each ArrowDown to re-render the focused option before deciding the next
    // key: reading a stale attribute overshoots the target on slower runners.
    const focused = listbox.locator('[role="option"][data-p-focused="true"]');
    const focusedText = async () => ((await focused.count()) ? (await focused.first().textContent()).trim() : "");
    for (let step = 0; step < 20 && (await focusedText()) !== "Acción compartida E2E"; step++) {
        const previous = await focusedText();
        await listbox.press("ArrowDown");
        await expect.poll(focusedText).not.toBe(previous);
    }
    await expect(compartida).toHaveAttribute("data-p-focused", "true");
    await page.keyboard.press("Enter");
    await expect(compartida).toHaveAttribute("aria-selected", "true");
    await page.screenshot({ path: testInfo.outputPath("quitar-pantalla-escritorio.png"), fullPage: true });
    await confirmar.focus();
    await page.keyboard.press("Enter");
    await expect(page.getByText("«Acción compartida E2E» se quitó de esta pantalla para todos los usuarios.")).toBeVisible();
    await expect(dialog(page)).toBeHidden();
    await expect(menubar(page).getByRole("menuitem", { name: "Acción compartida E2E", exact: true })).toHaveCount(0);
    await page.goto("/clientes");
    await expect(menubar(page).getByRole("menuitem", { name: "Acción compartida E2E", exact: true })).toBeVisible();

    // Another user's session sees the shared change: gone here, still on the other screen.
    const otherContext = await browser.newContext();
    const reader = await otherContext.newPage();
    await login(reader, users.reader);
    await reader.goto(`/clientes/${clienteId}`);
    await expect(menubar(reader).getByRole("menuitem", { name: "Acción única E2E", exact: true })).toBeVisible();
    await expect(menubar(reader).getByRole("menuitem", { name: "Acción compartida E2E", exact: true })).toHaveCount(0);
    await reader.goto("/clientes");
    await expect(menubar(reader).getByRole("menuitem", { name: "Acción compartida E2E", exact: true })).toBeVisible();
    await otherContext.close();

    // Last association: the item disappears from the bar but remains in the catalog.
    await page.goto(`/clientes/${clienteId}`);
    await abrirDialogo(page);
    await dialog(page).getByRole("option", { name: "Acción única E2E", exact: true }).click();
    await dialog(page).getByRole("button", { name: "Quitar de esta pantalla", exact: true }).click();
    await expect(menubar(page).getByRole("menuitem", { name: "Acción única E2E", exact: true })).toHaveCount(0);
    await page.goto("/admin/menubar-items?buscar=Acci%C3%B3n%20%C3%BAnica%20E2E");
    await expect(page.getByText("Acción única E2E").first()).toBeVisible();

    // A group kept visible by an assigned descendant explains why.
    await page.goto(`/clientes/${clienteId}`);
    await abrirDialogo(page);
    await dialog(page).getByRole("option", { name: "Grupo E2E (grupo)" }).click();
    await expect(dialog(page).getByTestId("menubar-quitar-grupo")).toContainText(
        "«Grupo E2E» es un grupo: aparece en esta pantalla mientras contenga elementos asignados aquí («Acción hija E2E»). Quítalos para ocultarlo.",
    );
    await expect(dialog(page).getByRole("button", { name: "Quitar de esta pantalla", exact: true })).toBeDisabled();
    // Removing the descendant is what hides the group.
    await dialog(page).getByRole("option", { name: "Grupo E2E › Acción hija E2E", exact: true }).click();
    await dialog(page).getByRole("button", { name: "Quitar de esta pantalla", exact: true }).click();
    await expect(page.getByText("«Acción hija E2E» se quitó de esta pantalla para todos los usuarios.")).toBeVisible();
    await expect(menubar(page).getByRole("menuitem", { name: "Grupo E2E", exact: true })).toHaveCount(0);

    // Mobile: the dialog fits 390 px without horizontal scrolling and keeps 44 px targets.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(`/clientes/${clienteId}`);
    const toggle = page.getByRole("button", { name: "Abrir acciones de esta pantalla", exact: true });
    if (await toggle.isVisible()) await toggle.click();
    await abrirDialogo(page);
    // The dialog scales in and other transitions may be cancelled meanwhile; poll the
    // settled geometry instead of awaiting individual animations.
    await expect
        .poll(async () => {
            const box = await dialog(page).boundingBox();
            return box && box.x >= 0 && box.x + box.width <= 390;
        })
        .toBe(true);
    for (const target of [
        dialog(page).getByRole("button", { name: "Cancelar", exact: true }),
        dialog(page).getByRole("link", { name: "Administrar menú" }),
    ]) {
        await expect.poll(async () => (await target.boundingBox())?.height ?? 0).toBeGreaterThanOrEqual(44);
    }
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
    await page.screenshot({ path: testInfo.outputPath("quitar-pantalla-movil.png"), fullPage: true });
    await page.keyboard.press("Escape");
    await expect(dialog(page)).toBeHidden();
    assertConsole();
});

test("quitar de esta pantalla: la lectura del menú no ofrece la acción y el servidor responde 403", async ({ page }) => {
    await login(page, users.reader);
    await page.goto(`/clientes/${clienteId}`);
    await configurar(page).click();
    await expect(page.getByRole("menuitem", { name: "Administrar menú", exact: true })).toBeVisible();
    await expect(opcion(page)).toHaveCount(0);
    const status = await page.evaluate(async (id) => {
        const token = decodeURIComponent(document.cookie.split("; ").find(row => row.startsWith("XSRF-TOKEN="))?.split("=")[1] ?? "");
        const response = await fetch(`/admin/menubar-items/${id}/pantalla`, {
            method: "DELETE",
            headers: { "X-XSRF-TOKEN": token, "Content-Type": "application/json", Accept: "application/json" },
            body: JSON.stringify({ screen: "clientes.show" }),
        });
        return response.status;
    }, compartidaId);
    expect(status).toBe(403);
});
