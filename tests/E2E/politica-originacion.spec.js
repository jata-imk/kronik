import { fixturePath } from "./support/paths.js";
import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login } from "./support/auth.js";

test.skip(process.env.E2E_POLITICA_ORIGINACION !== "true", "Requiere el fixture aislado de la política de originación.");

const fixture = () => JSON.parse(readFileSync(fixturePath("politica-originacion-e2e.json"), "utf8"));
const politica = (version, query = "") => `/producto-versiones/${version}/politica-originacion${query}`;
const lector = { email: "lector.politica@example.test", password: "password" };

async function capturarImporte(page, valor) {
    // PrimeVue InputNumber updates its model from keystrokes, not from a programmatic fill.
    const campo = page.locator("#pol-maximo");
    await campo.click();
    await campo.press("Control+a");
    await campo.pressSequentially(valor);
    await campo.press("Tab");
}

async function sinDesbordeHorizontal(page, width) {
    // The layout animates the sidebar when crossing the mobile breakpoint; wait until it settles.
    const medir = () => page.evaluate(() => ({ total: document.documentElement.scrollWidth,
        culpables: [...document.querySelectorAll("body *")].filter(e => e.getBoundingClientRect().right > window.innerWidth + 1)
            .slice(0, 5).map(e => `${e.tagName}.${e.className}`) }));
    await expect.poll(async () => (await medir()).total, { timeout: 10_000 }).toBeLessThanOrEqual(width).catch(async (error) => {
        throw new Error(`${error.message}\n${JSON.stringify((await medir()).culpables)}`);
    });
}

test("configura la primera política desde la pestaña Originación con perfil dual, ayuda accesible e instrucciones vacías", async ({ page }, testInfo) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page);

    await page.goto(`/solicitudes/${ids.solicitud}`);
    await expect(page.getByText("Este producto aún no tiene política de originación. Puedes enviar")).toBeVisible();
    await expect(page.getByRole("button", { name: "Enviar a revisión" })).toBeVisible();

    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(`/productos-crediticios?producto_id=${ids.nuevo_producto}&version_id=${ids.nuevo_v1}&modo=consulta`);
    const dialog = page.locator("#product-editor");
    const pestana = dialog.getByRole("tab", { name: "Originación", exact: true });
    await pestana.focus();
    await pestana.press("Enter");
    await expect(dialog.getByText("Falta configurar", { exact: true })).toBeVisible();
    await expect(dialog.getByRole("heading", { name: "Reglas para aprobar solicitudes" })).toBeVisible();
    await expect(dialog.getByText("Aún falta configurar estas reglas. Puedes capturar solicitudes, pero no aprobarlas.")).toBeVisible();
    await expect(dialog).toContainText("devolverla y reenviarla");
    await page.screenshot({ path: testInfo.outputPath("pestana-originacion-pendiente.png"), animations: "disabled" });
    await expect(dialog.getByRole("link", { name: "Consultar política" })).toHaveAttribute("href", /modo=consulta/);
    await dialog.getByRole("link", { name: "Consultar política" }).press("Enter");
    await expect(page).toHaveURL(/politica-originacion\?.*modo=consulta/);
    await expect(page.getByRole("heading", { name: "Cómo empezar" })).toHaveCount(0);
    await page.getByRole("button", { name: "Crear política", exact: true }).press("Enter");

    await expect(page.getByRole("heading", { name: "Cómo empezar" })).toBeVisible();
    await expect(page.getByRole("button", { name: /Heredar política anterior/ })).toHaveCount(0);
    await page.getByRole("button", { name: /Dual · SIC integrado/ }).press("Enter");
    await expect(page.getByRole("button", { name: /Dual · SIC integrado/ })).toHaveAttribute("aria-pressed", "true");
    await expect(page.locator("#pol-modalidad")).toContainText("Dual");
    await expect(page.locator("#pol-sic")).toContainText("SIC integrado requerido");
    await expect(page.locator("#pol-maximo")).toHaveValue("");
    await expect(page.locator("#pol-vigencia")).toHaveValue("");
    await expect(page.locator("#pol-doc-ine")).not.toBeChecked();
    await expect(page.locator("#pol-validacion")).toHaveCount(0);

    await page.locator("label", { hasText: "Fintech Score" }).click();
    await page.locator("#pol-sin-score").click();
    await page.getByRole("option", { name: "Bloquear aprobación" }).click();
    await capturarImporte(page, "40000");
    await page.locator("#pol-vigencia").fill("20");
    await page.locator("#pol-doc-ine").check();

    await page.getByText("Opciones avanzadas", { exact: true }).press("Enter");
    const ayuda = page.getByRole("button", { name: "Ayuda: Instrucciones de evaluación" });
    await ayuda.focus();
    await ayuda.press("Enter");
    await expect(page.getByText("Texto opcional que verá quien registra el dictamen")).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(page.getByText("Texto opcional que verá quien registra el dictamen")).toBeHidden();
    await expect(ayuda).toBeFocused();
    await expect(page.locator("#pol-instrucciones")).toHaveValue("");

    await page.locator("#pol-confirmacion").check();
    await page.screenshot({ path: testInfo.outputPath("politica-dual-escritorio.png"), animations: "disabled", fullPage: true });
    await page.getByRole("button", { name: "Guardar nueva versión de política" }).press("Enter");
    await expect(page.getByText("Consulta · política 1 · versión de producto 1")).toBeVisible();
    await expect(page.getByText(/Registrada por .* confirmada al registrar/)).toBeVisible();

    await page.goto(`/solicitudes/${ids.solicitud}`);
    await expect(page.getByText("Este producto aún no tiene política de originación")).toHaveCount(0);
    assertNoConsoleErrors();
});

test("la tarjeta de reglas muestra el resumen autorizado en ambos temas sin activar edición", async ({ page }, testInfo) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, lector);
    await page.goto(`/productos-crediticios?producto_id=${ids.heredado_producto}&version_id=${ids.heredado_v1}&modo=consulta`);
    const dialog = page.locator("#product-editor");
    await dialog.getByRole("tab", { name: "Originación", exact: true }).click();
    const tarjeta = dialog.getByRole("region", { name: "Reglas de aprobación", exact: true });
    await expect(tarjeta).toContainText("Configuradas");
    await expect(tarjeta).toContainText("La misma persona puede capturar y aprobar");
    await expect(tarjeta).toContainText("50,000.00");
    await expect(tarjeta).toContainText("Monto máximo de aprobación");
    await expect(tarjeta).toContainText("20 días. El día de aprobación cuenta como el primero.");
    await expect(tarjeta).toContainText("Comprobante de domicilio");
    await expect(tarjeta).not.toContainText("Política vigente");
    await expect(tarjeta).not.toContainText("Versión de producto");
    await expect(tarjeta.getByRole("link", { name: "Consultar política" })).toHaveAttribute("href", /modo=consulta/);
    for (const width of [390, 768, 1440]) {
        for (const oscuro of [false, true]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.evaluate(dark => document.documentElement.classList.toggle("app-dark", dark), oscuro);
            await sinDesbordeHorizontal(page, width);
            await expect(tarjeta).toBeVisible();
            await expect(tarjeta.locator("input, textarea, select, button[type=submit]")).toHaveCount(0);
            await tarjeta.screenshot({ path: testInfo.outputPath(`reglas-${width}-${oscuro ? "oscuro" : "claro"}.png`), animations: "disabled" });
        }
    }
    assertNoConsoleErrors();
});

test("hereda v1/P2 a v2/P1, señala el tope fuera de rango y conserva la referencia histórica", async ({ page }, testInfo) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page);
    await page.goto(politica(ids.heredado_v2, "?modo=nueva"));
    const heredar = page.getByRole("button", { name: /Heredar política anterior/ });
    await expect(heredar).toContainText("v1 · Política 2");
    await heredar.press("Enter");
    await expect(page.getByText("El límite heredado")).toBeVisible();
    await expect(page.locator("#pol-doc-comprobante_domicilio")).toBeChecked();
    await expect(page.locator("label[for=pol-confirmacion]")).toContainText("Crédito política heredada v2 · Política 1 a partir de Crédito política heredada v1 · Política 2");
    await page.screenshot({ path: testInfo.outputPath("herencia-tope-fuera-de-rango.png"), animations: "disabled", fullPage: true });
    await page.locator("#pol-confirmacion").check();
    await page.getByRole("button", { name: "Guardar nueva versión de política" }).click();
    await expect(page.locator("#pol-maximo")).toBeFocused();
    await capturarImporte(page, "30000");
    await expect(page.getByText("El límite heredado")).toHaveCount(0);
    await page.getByRole("button", { name: "Guardar nueva versión de política" }).press("Enter");
    await expect(page.getByText("Consulta · política 1 · versión de producto 2")).toBeVisible();
    await expect(page.getByText("Heredada de Crédito política heredada v1 · Política 2.")).toBeVisible();
    await expect(page.getByText("Referencia interna")).toHaveCount(0);

    await page.getByRole("button", { name: "Nueva versión de política" }).click();
    await expect(page.getByRole("heading", { name: "Cómo empezar" })).toHaveCount(0);
    await expect(page.locator("#pol-vigencia")).toHaveValue("20");
    await page.getByRole("button", { name: "Cancelar nueva política" }).click();

    await page.goto(politica(ids.heredado_v1));
    await page.getByRole("button", { name: "Consultar política 1" }).click();
    await expect(page.getByText("Referencia interna (histórica): Acta sintética QA-01")).toBeVisible();
    await expect(page.getByRole("button", { name: "Guardar nueva versión de política" })).toHaveCount(0);
    assertNoConsoleErrors();
});

test("la consulta sin permiso de gestión no ofrece perfiles ni confirmación y se adapta a 390, 768 y 1440 px en claro y oscuro", async ({ page }, testInfo) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, lector);
    await page.goto(politica(ids.heredado_v1, "?modo=nueva"));
    await expect(page.getByRole("heading", { name: "Cómo empezar" })).toHaveCount(0);
    await expect(page.getByRole("button", { name: /Crear política|Nueva versión de política/ })).toHaveCount(0);
    await expect(page.locator("#pol-confirmacion")).toHaveCount(0);
    for (const width of [390, 768, 1440]) {
        for (const oscuro of [false, true]) {
            await page.setViewportSize({ width, height: 900 });
            await page.evaluate(dark => document.documentElement.classList.toggle("app-dark", dark), oscuro);
            await expect(page.getByText(/Consulta · política 2/)).toBeVisible();
            await sinDesbordeHorizontal(page, width);
            await page.screenshot({ path: testInfo.outputPath(`politica-consulta-${width}-${oscuro ? "oscuro" : "claro"}.png`), animations: "disabled", fullPage: true });
        }
    }
    assertNoConsoleErrors();
});
