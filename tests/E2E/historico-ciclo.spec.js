import { fixturePath } from "./support/paths.js";
import { expect, test } from "@playwright/test";
import { readFileSync } from "node:fs";
import { login, failOnConsoleErrors } from "./support/auth.js";
import { days, addDays, month, cash, oracle } from "./support/historico-oracle.js";

const fixturesFile = fixturePath("historico-e2e-fixtures.json");

test.describe.configure({ retries: 0 });

async function selectDropdownOption(page, label, optionName) {
    const control = page.getByRole("combobox", { name: label, exact: true });
    await control.scrollIntoViewIfNeeded();
    await expect(control).toBeEnabled();
    await control.click();
    await expect(control).toHaveAttribute("aria-expanded", "true");
    const listbox = page.locator(`[id="${await control.getAttribute("aria-controls")}"]`);
    const overlay = listbox.locator("xpath=ancestor::*[@data-pc-section='overlay'][1]");
    await expect(overlay).toBeVisible();
    await expect(overlay).not.toHaveClass(/p-connected-overlay-enter/);
    const option = listbox.getByRole("option", { name: optionName, exact: typeof optionName === "string" });
    await option.scrollIntoViewIfNeeded();
    await expect(option).toBeInViewport();
    await option.click();
    await expect(control).toHaveAttribute("aria-expanded", "false");
}

for (const policy of ["periodicos", "al_vencimiento"]) {
    test(`Histórico ${policy}: UI real, pagos cronológicos, saldo y reverso`, async ({ page }, testInfo) => {
        test.setTimeout(300_000);
        page.setDefaultTimeout(15000);
        page.setDefaultNavigationTimeout(30_000);
        test.skip(process.env.E2E_HISTORICO_FIXTURES !== "true", "Requiere base nueva y fixtures históricos aislados; conserva el reloj real.");
        const fixture = JSON.parse(readFileSync(fixturesFile, "utf8"))[policy];
        const vencimientos = [1, 2, 3].map((n) => month(fixture.fecha, n));
        const assertConsole = await failOnConsoleErrors(page);
        await login(page, { email: "historico.e2e@example.test", password: "password" });
        await page.goto(`/productos-crediticios?producto_id=${fixture.producto}&version_id=${fixture.version}`, { waitUntil: "domcontentloaded" });
        await page.getByRole("button", { name: "Editar versión 1", exact: true }).click();
        const editor = page.locator("#product-editor");
        await editor.getByRole("tab", { name: "Reglas", exact: true }).click();
        await editor.getByRole("combobox", { name: "Pago de intereses Bullet", exact: true }).click();
        await page.getByRole("option", { name: policy === "periodicos" ? "Intereses periódicos" : "Intereses al vencimiento", exact: true }).click();
        await expect(editor).toContainText("Conservar vencimiento");
        await editor.getByRole("button", { name: "Guardar borrador", exact: true }).click();
        await expect(editor).toHaveCount(0);
        await page.getByRole("button", { name: "Activar versión 1", exact: true }).click();
        await page.locator("#activation-date").fill(fixture.fecha);
        await page.locator("#activation-date").press("Tab");
        await page.getByLabel("Confirmo la vigencia pasada exclusivamente para QA.", { exact: true }).check();
        await page.getByRole("button", { name: "Activar ahora", exact: true }).click();
        await expect(page.getByRole("button", { name: "Editar versión 1", exact: true })).toHaveCount(0);
        await page.getByRole("button", { name: "Simular versión 1", exact: true }).click();
        const simulator = page.locator(".p-drawer").last();
        const amount = simulator.locator(".p-inputnumber-input").first();
        await amount.press("ControlOrMeta+A");
        await amount.pressSequentially("12000");
        await amount.blur();
        await expect(amount).toHaveValue(/12,000\.00/);
        await simulator.locator(".p-datepicker-input").fill(fixture.fecha);
        await simulator.locator(".p-datepicker-input").press("Tab");
        const periods = simulator.locator(".p-inputnumber-input").nth(1);
        await periods.press("ControlOrMeta+A");
        await periods.pressSequentially("3");
        await periods.blur();
        const simulated = page.waitForResponse(response => response.request().method() === "POST" && response.url().includes("/simular"));
        await page.getByRole("button", { name: "Calcular escenario", exact: true }).click();
        const simulation = await (await simulated).json();
        expect(simulation.politica_interes_bullet).toBe(policy);
        const intereses = vencimientos.map((v, i) => 800 * days(i === 0 ? fixture.fecha : vencimientos[i - 1], v));
        expect(simulation.tabla.slice(1).map(row => row.pago_total)).toEqual(policy === "periodicos" ? [cash(intereses[0]), cash(intereses[1]), cash(1200000 + intereses[2])] : ["0.00", "0.00", cash(1200000 + intereses.reduce((a, b) => a + b, 0))]);
        await page.keyboard.press("Escape");

        await page.goto(`/solicitudes/create?cliente_id=${fixture.cliente}`, { waitUntil: "domcontentloaded" });
        await expect(page.getByLabel("Fecha estimada de desembolso", { exact: true })).toHaveValue(fixture.hoy);
        await selectDropdownOption(page, "Producto y versión", new RegExp(`Bullet QA ${policy}`));
        await expect(page.getByRole("combobox", { name: "Producto y versión", exact: true })).toContainText(`Bullet QA ${policy}`);
        await expect(page.getByRole("combobox", { name: "Periodicidad", exact: true })).toBeEnabled();
        await page.getByLabel("Monto solicitado (MXN)").pressSequentially("12000");
        await selectDropdownOption(page, "Periodicidad", "Mensual");
        await page.getByLabel("Número de periodos hasta vencer el capital").fill("3");
        await selectDropdownOption(page, "Amortización", "Bullet");
        await page.getByLabel("Fecha estimada de desembolso").fill(fixture.fecha);
        await page.getByLabel("Destino del crédito", { exact: true }).fill("Ciclo Bullet sintético aislado.");
        await page.getByRole("button", { name: "Guardar borrador", exact: true }).click();
        await expect(page).toHaveURL(/\/solicitudes\/\d+$/);
        await page.getByRole("button", { name: "Enviar a revisión", exact: true }).click();
        for (const type of ["evaluacion", "pld"]) {
            // Brief capture: an ordinary result is registered without a comment.
            const panel = page.getByRole("region", { name: type === "evaluacion" ? "Evaluación" : "Revisión PLD", exact: true });
            await panel.getByLabel("Resultado", { exact: true }).click();
            await page.getByRole("option", { name: type === "evaluacion" ? "Favorable" : "Sin observaciones", exact: true }).click();
            if (type === "pld") {
                await panel.getByLabel("Riesgo", { exact: true }).click();
                await page.getByRole("option", { name: "Bajo", exact: true }).click();
            }
            await panel.getByRole("button", { name: type === "evaluacion" ? "Registrar evaluación" : "Registrar revisión PLD", exact: true }).click();
            await expect(panel.getByRole("heading", { name: type === "evaluacion" ? "Favorable · Última evaluación" : "Sin observaciones · Último de la revisión actual", exact: true })).toBeVisible();
        }
        await page.getByLabel("Motivo de aprobación").fill("Aprobación sintética del recorrido completo Bullet.");
        await page.getByRole("button", { name: "Confirmar aprobación", exact: true }).click();
        await expect(page.getByRole("heading", { name: "Aprobada", exact: true })).toBeVisible();
        await page.getByRole("link", { name: "Contrato y tabla de pagos", exact: true }).click();
        await page.getByRole("button", { name: "Preparar contrato QA", exact: true }).click();
        await page.getByLabel("Plantilla de contrato").click();
        await page.getByRole("option").first().click();
        await page.getByRole("checkbox").check();
        await page.getByRole("button", { name: "Confirmar preparación QA", exact: true }).click();
        await expect(page.getByRole("button", { name: "Ver PDF QA", exact: true })).toBeVisible({ timeout: 60000 });
        await page.getByRole("button", { name: "Ver PDF QA", exact: true }).click();
        const download = page.getByRole("link", { name: "Descargar", exact: true });
        const pdf = await page.request.get(await download.getAttribute("href"));
        expect(pdf.ok()).toBe(true);
        const originalPdf = await pdf.body();
        const originalPdfUrl = await download.getAttribute("href");
        expect(originalPdf.subarray(0, 5).toString()).toBe("%PDF-");
        await expect(page.locator('iframe[title^="PDF:"]')).toBeVisible();
        await page.keyboard.press("Escape");
        await page.getByRole("button", { name: "Recibir copia firmada", exact: true }).click();
        const fechaFirmaInput = page.getByLabel("Fecha de firma", { exact: false });
        await expect(fechaFirmaInput).toHaveValue("");
        await expect(page.locator("#firma-fecha-ayuda")).toContainText("Coteja y captura explícitamente");
        await expect(page.locator("#firma-fecha-ayuda")).toContainText("La fecha real de recepción se registra por separado.");
        if (policy === "periodicos") {
            await page.getByRole("button", { name: "Enviar copia para revisión", exact: true }).click();
            await expect(page.locator("#firma-archivo-error")).toBeVisible();
            await expect(page.locator("#firma-fecha-error")).toBeVisible();
            await expect(page.locator("#firma-confirmacion-qa-error")).toBeVisible();
            await page.getByLabel("Contrato firmado en PDF").setInputFiles({ name: "bullet-firma-qa.pdf", mimeType: "application/pdf", buffer: Buffer.concat([originalPdf, Buffer.from("\n% Firma sintetica Bullet")]) });
            await fechaFirmaInput.fill("2099-01-01");
            await page.getByRole("checkbox").check();
            await page.getByRole("button", { name: "Enviar copia para revisión", exact: true }).click();
            await expect(page.locator("#firma-fecha-error")).toBeVisible();
            await expect(fechaFirmaInput).toHaveAttribute("aria-invalid", "true");
            await expect(fechaFirmaInput).toHaveValue("2099-01-01");
            await page.setViewportSize({ width: 390, height: 844 });
            await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
            await page.screenshot({ path: testInfo.outputPath("firma-cotejo-mobile.png"), animations: "disabled" });
            await page.setViewportSize({ width: 1280, height: 720 });
            await fechaFirmaInput.fill(fixture.hoy);
        } else {
            await page.getByLabel("Contrato firmado en PDF").setInputFiles({ name: "bullet-firma-qa.pdf", mimeType: "application/pdf", buffer: Buffer.concat([originalPdf, Buffer.from("\n% Firma sintetica Bullet")]) });
            await fechaFirmaInput.fill(fixture.hoy);
            await page.getByRole("checkbox").check();
        }
        await page.getByRole("button", { name: "Enviar copia para revisión", exact: true }).click();
        await page.getByRole("button", { name: "Revisar firma", exact: true }).click();
        await page.getByRole("checkbox").nth(0).check();
        await page.getByRole("checkbox").nth(1).check();
        await page.getByRole("button", { name: "Aceptar firma y formalizar QA", exact: true }).click();
        await page.getByRole("link", { name: "Registrar desembolso QA", exact: true }).click();
        await page.getByRole("button", { name: "Revisar y registrar desembolso QA", exact: true }).click();
        const desembolsoFecha = page.locator("#desembolso-fecha");
        await expect(desembolsoFecha).toHaveValue(fixture.fecha);
        await expect(desembolsoFecha).toHaveAttribute("readonly", "");
        await expect(desembolsoFecha).toHaveAttribute("aria-readonly", "true");
        await expect(page.locator("#desembolso-fecha-ayuda")).toContainText("Fecha efectiva de la tabla firmada");
        await page.getByLabel("Referencia única de transferencia", { exact: false }).fill(`BULLET-DES-${policy}`);
        await page.getByRole("checkbox").first().check();
        if (policy === "periodicos") {
            await page.getByRole("button", { name: "Confirmar registro QA", exact: true }).click();
            await expect(page.locator("#desembolso-historico-error")).toBeVisible();
            await page.setViewportSize({ width: 390, height: 844 });
            await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true);
            await page.screenshot({ path: testInfo.outputPath("desembolso-historico-drawer-mobile.png"), animations: "disabled" });
            await page.setViewportSize({ width: 1280, height: 720 });
        }
        await page.getByLabel("Confirmo que registro una operación histórica sintética ya ocurrida; no solicito una transferencia nueva.", { exact: true }).check();
        await page.getByRole("button", { name: "Confirmar registro QA", exact: true }).click();
        await expect(page).toHaveURL(/\/creditos\/\d+$/);
        const creditUrl = page.url();
        await expect(page.getByRole("heading", { name: "Captura histórica pendiente", exact: true })).toBeVisible();
        async function registrar(fechaPago, importe, n) {
            await page.goto(creditUrl, { waitUntil: "domcontentloaded" });
            await page.getByRole("link", { name: policy === "periodicos" ? "Registrar pago QA" : "Anticipos y liquidación", exact: true }).click();
            await page.getByLabel("Fecha efectiva", { exact: false }).fill(fechaPago);
            await page.getByLabel(policy === "periodicos" ? "Importe recibido (MXN)" : "Total recibido (MXN)", { exact: false }).pressSequentially(importe);
            await page.getByLabel(policy === "periodicos" ? "Referencia única del pago" : "Referencia única", { exact: false }).fill("HIST-" + policy + "-" + n);
            await page.getByRole("button", { name: policy === "periodicos" ? "Revisar distribución" : "Revisar efecto y distribución", exact: true }).click();
            await page.getByRole("checkbox").check();
            await page.getByRole("button", { name: policy === "periodicos" ? "Confirmar pago QA" : "Confirmar operación QA", exact: true }).click();
            await expect(page.getByRole("heading", { name: /^Recibo interno/ })).toBeVisible();
        }
        if (policy === "periodicos") {
            await registrar(vencimientos[0], "100", 1);
            await registrar(addDays(vencimientos[0], 2), "50", 2);
        } else {
            await registrar(addDays(fixture.fecha, 15), "3120", 1);
            await registrar(addDays(fixture.fecha, 16), "1000", 2);
        }
        async function verificarSaldo(reversado) {
            const version = JSON.parse(await page.locator("#app").getAttribute("data-page")).version;
            const respuesta = await page.request.get(creditUrl, { headers: { "X-Inertia": "true", "X-Inertia-Version": version, "X-Requested-With": "XMLHttpRequest" } });
            expect(respuesta.ok()).toBe(true);
            const props = (await respuesta.json()).props;
            const esperado = oracle(fixture, policy, reversado);
            for (const [campo, valor] of Object.entries(esperado)) expect(props.situacion.resumen[campo], campo).toBe(valor);
            expect(props.desembolso.fecha_efectiva.slice(0, 10)).toBe(fixture.fecha);
            expect(props.desembolso.created_at.slice(0, 10)).not.toBe(fixture.fecha);
            expect(props.capturaHistorica.estado).toBe("pendiente");
        }
        await verificarSaldo(false);
        await page.getByRole("button", { name: "Revertir último pago", exact: true }).click();
        await page.getByLabel("Motivo del reverso", { exact: false }).fill("Corrección sintética del último movimiento histórico.");
        await page.getByRole("checkbox").check();
        await page.getByRole("button", { name: "Confirmar reverso QA", exact: true }).click();
        await expect(page.getByRole("heading", { name: /^Reverso/ })).toBeVisible();
        await verificarSaldo(true);
        await page.goto(creditUrl, { waitUntil: "domcontentloaded" });
        await page.screenshot({ path: testInfo.outputPath("historico-" + policy + "-desktop.png"), fullPage: true });
        await page.setViewportSize({ width: 390, height: 844 });
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true);
        await page.screenshot({ path: testInfo.outputPath("historico-" + policy + "-mobile.png"), fullPage: true });
        const panel = page.locator('[aria-label="Captura histórica"]');
        await panel.getByRole("checkbox").nth(0).check();
        await panel.getByRole("checkbox").nth(1).check();
        await panel.getByRole("button", { name: "Completar captura histórica", exact: true }).click();
        await expect(page.getByText("Captura histórica completada el", { exact: false })).toBeVisible();
        await expect(page.getByRole("heading", { name: "Captura histórica pendiente", exact: true })).toHaveCount(0);
        const conservado = await page.request.get(originalPdfUrl);
        expect(await conservado.body()).toEqual(originalPdf);
        assertConsole();
    });
}
