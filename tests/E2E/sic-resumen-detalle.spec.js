import { fixturePath } from "./support/paths.js";
import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login } from "./support/auth.js";

test.skip(process.env.E2E_SIC_RESUMEN !== "true", "Requiere el fixture aislado del resumen SIC (Entrega 8).");

const fixture = () =>
    JSON.parse(readFileSync(fixturePath("sic-resumen-e2e.json"), "utf8"));
const operador = { email: "operador.sic@example.test", password: "password" };
const lector = { email: "lector.sic@example.test", password: "password" };
const sinSic = { email: "sin.sic@example.test", password: "password" };

async function sinDesbordeHorizontal(page, width) {
    const medir = () =>
        page.evaluate(() => ({
            total: document.documentElement.scrollWidth,
            culpables: [...document.querySelectorAll("body *")]
                .filter((e) => e.getBoundingClientRect().right > window.innerWidth + 1)
                .slice(0, 5)
                .map((e) => `${e.tagName}.${e.className}`),
        }));
    await expect
        .poll(async () => (await medir()).total, { timeout: 10_000 })
        .toBeLessThanOrEqual(width)
        .catch(async (error) => {
            throw new Error(`${error.message}\n${JSON.stringify((await medir()).culpables)}`);
        });
}

test("recorrido desde solicitud integrada al reporte voluminoso, selector multi-modelo, paginación y foco sin emitir consultas", async ({
    page,
}, testInfo) => {
    const ids = fixture();
    const assertConsole = await failOnConsoleErrors(page);
    const mutacionesSic = [];
    page.on("request", (req) => {
        if (req.method() === "POST" && /consultas-sic|circulo-credito/.test(req.url())) {
            mutacionesSic.push(`${req.method()} ${req.url()}`);
        }
        if (/circulodecredito\.com\.mx/.test(req.url())) {
            mutacionesSic.push(`EXTERNAL ${req.url()}`);
        }
    });

    await login(page, operador);
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(`/solicitudes/${ids.solicitud}`);

    // Integrated stepper links directly to the exact stored SIC consultation.
    const enlaceSic = page.locator("nav.k-recorrido").getByRole("link", { name: "Ver resultado SIC", exact: true });
    await expect(enlaceSic).toBeVisible();
    await enlaceSic.click();

    await expect(page).toHaveURL(new RegExp(`/consultas-sic/${ids.voluminoso}\\?solicitud=${ids.solicitud}$`));
    await expect(page.getByTestId("sic-estado-tag")).toContainText("Completada");
    await expect(page.getByTestId("sic-procedencia-tag")).toContainText("Escenario CDC sandbox · QA");
    await expect(page.getByTestId("sic-fecha")).toBeVisible();
    await expect(page.getByTestId("sic-aviso-sintetico")).toContainText("Escenario sintético QA");

    // Documented FICO Score renders semicircular gauge (300–850, no invented bands).
    const gauge = page.getByTestId("sic-score-gauge");
    await expect(gauge).toBeVisible();
    await expect(gauge).toHaveAttribute("aria-valuemin", "300");
    await expect(gauge).toHaveAttribute("aria-valuemax", "850");
    await expect(gauge).toHaveAttribute("aria-valuenow", "685");
    await expect(page.getByTestId("sic-score-value")).toHaveText("685");
    await expect(page.getByTestId("sic-score-model")).toHaveText("FICO Score");

    // Capture desktop light overview.
    await page.screenshot({ path: testInfo.outputPath("sic-resumen-1440-claro.png"), fullPage: true, animations: "disabled" });

    // Switch between documented models (FICO Score 4) and undocumented scale (Fintech Score).
    await page.getByRole("button", { name: /FICO Score 4/ }).click();
    await expect(gauge).toHaveAttribute("aria-valuenow", "745");
    await expect(page.getByTestId("sic-score-value")).toHaveText("745");

    await page.getByRole("button", { name: /Fintech Score/ }).click();
    await expect(gauge).toHaveCount(0);
    await expect(page.getByTestId("sic-score-sin-escala")).toBeVisible();
    await expect(page.getByTestId("sic-score-value")).toHaveText("730");
    await expect(page.getByTestId("sic-score-model")).toHaveText("Fintech Score");
    await expect(page.getByText("Escala no documentada", { exact: true }).first()).toBeVisible();

    await page.getByRole("button", { name: /FICO Score\s*685/ }).click();
    await expect(gauge).toHaveAttribute("aria-valuenow", "685");

    // Currency balances distinguish positive (MXN), zero balance (USD overdue = 0.00), and absent data (UDI).
    await expect(page.getByRole("heading", { name: "Saldos reportados · MXN", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Saldos reportados · USD", exact: true })).toBeVisible();
    await expect(page.getByRole("heading", { name: "Saldos reportados · UDI", exact: true })).toBeVisible();
    await expect(page.getByText("Saldo en cero", { exact: true }).first()).toBeVisible();
    await expect(page.getByText("Dato ausente", { exact: true }).first()).toBeVisible();

    // Scroll to section cards, remember scroll position, open Cuentas, paginate, filter by currency, and return.
    const tarjetaCuentas = page.locator('button[data-section="creditos"]');
    await tarjetaCuentas.scrollIntoViewIfNeeded();
    const scrollAntes = await page.evaluate(() => window.scrollY);
    await tarjetaCuentas.click();

    await expect(page.getByTestId("sic-section-detail")).toBeVisible();
    await expect(page.getByTestId("sic-aviso-sintetico")).toBeVisible();
    await expect(page.getByTestId("sic-detail-item")).toHaveCount(5);
    await expect(page.getByRole("heading", { name: "Financiera Sintética 01", exact: true })).toBeVisible();

    // Paginate to page 2 without network request.
    await page.getByRole("button", { name: "Página 2", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Financiera Sintética 06", exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath("sic-cuentas-detalle-1440-claro.png"), fullPage: true, animations: "disabled" });

    // Filter by USD and verify original account numbering (Cuenta 11 / Cuenta 12) + zero overdue balance vs UDI absent data.
    await page.getByRole("button", { name: /USD \(2\)/ }).click();
    await expect(page.getByTestId("sic-detail-item")).toHaveCount(2);
    await expect(page.getByTestId("sic-detail-item").first()).toContainText("Cuenta 11");
    await expect(page.getByTestId("sic-detail-item").nth(1)).toContainText("Cuenta 12");
    await expect(page.getByText("0.00 USD").first()).toBeVisible();
    await page.getByRole("button", { name: /UDI \(2\)/ }).click();
    await expect(page.getByTestId("sic-detail-item").first()).toContainText("Cuenta 13");
    await expect(page.getByText("Dato no informado").first()).toBeVisible();

    // Return to summary and verify scroll position and focus recovery.
    await page.getByTestId("sic-volver-resumen").click();
    await expect(page.getByTestId("sic-section-detail")).toHaveCount(0);
    await expect(page.locator(":focus")).toHaveAttribute("data-section", "creditos");
    const scrollDespues = await page.evaluate(() => window.scrollY);
    expect(Math.abs(scrollDespues - scrollAntes)).toBeLessThanOrEqual(40);

    // Open Domicilios, paginate, and return with focus restored.
    await page.locator('button[data-section="domicilios"]').click();
    await expect(page.getByRole("heading", { name: "Domicilios reportados" })).toBeVisible();
    await expect(page.getByTestId("sic-detail-item")).toHaveCount(5);
    await page.getByRole("button", { name: "Página 2", exact: true }).click();
    await expect(page.getByTestId("sic-detail-item")).toHaveCount(3);
    await page.getByTestId("sic-volver-resumen").click();
    await expect(page.locator(":focus")).toHaveAttribute("data-section", "domicilios");

    // Open Consultas, paginate, and return with focus restored.
    await page.locator('button[data-section="consultas"]').click();
    await expect(page.getByRole("heading", { name: "Consultas reportadas" })).toBeVisible();
    await expect(page.getByTestId("sic-detail-item")).toHaveCount(5);
    await page.getByRole("button", { name: "Página 2", exact: true }).click();
    await expect(page.getByRole("heading", { name: "Otorgante Consulta 06", exact: true })).toBeVisible();
    await page.getByTestId("sic-volver-resumen").click();
    await expect(page.locator(":focus")).toHaveAttribute("data-section", "consultas");

    // Contextual return to the solicitud focuses the approval checklist.
    await page.getByRole("link", { name: `Volver a ${ids.solicitud_folio}` }).click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.solicitud}\\?enfocar=requisitos$`));
    await expect(page.locator(":focus")).toContainText("Requisitos para aprobación");

    expect(mutacionesSic).toEqual([]);
    assertConsole();
});

test("estados especiales, cero registros, histórico de escala desconocida y permisos vigentes", async ({ page, browser }, testInfo) => {
    const ids = fixture();
    const assertConsole = await failOnConsoleErrors(page);

    await login(page, operador);
    await page.setViewportSize({ width: 1440, height: 1000 });

    // Cero registros vs dato ausente.
    await page.goto(`/consultas-sic/${ids.cero_registros}`);
    await expect(page.getByTestId("sic-score-gauge")).toHaveAttribute("aria-valuenow", "720");
    await expect(page.locator('button[data-section="creditos"]')).toContainText("0 registros");
    await expect(page.locator('button[data-section="domicilios"]')).toContainText("0 registros");
    await page.locator('button[data-section="creditos"]').click();
    await expect(page.getByTestId("sic-section-empty")).toContainText("Cero registros reportados");
    await page.getByTestId("sic-volver-resumen").click();
    await expect(page.locator(":focus")).toHaveAttribute("data-section", "creditos");

    // Sin score (no gauge, absent sections marked as No informada).
    await page.goto(`/consultas-sic/${ids.sin_score}`);
    await expect(page.getByText("Sin score positivo utilizable").first()).toBeVisible();
    await expect(page.getByTestId("sic-score-gauge")).toHaveCount(0);
    await expect(page.locator('[data-section="creditos"][data-estado="ausente"]')).toContainText("No informada");

    // Bloqueado (E2, no gauge).
    await page.goto(`/consultas-sic/${ids.bloqueado}`);
    await expect(page.getByText("Resultado bloqueado · requiere revisión").first()).toBeVisible();
    await expect(page.getByText("E2", { exact: true })).toBeVisible();
    await expect(page.getByTestId("sic-score-gauge")).toHaveCount(0);
    await page.screenshot({ path: testInfo.outputPath("sic-bloqueado-1440-claro.png"), fullPage: true, animations: "disabled" });

    // Incierto (shows reconciliation form for authorized operator).
    await page.goto(`/consultas-sic/${ids.incierta}`);
    await expect(page.getByText("Resultado incierto").first()).toBeVisible();
    await expect(page.getByRole("heading", { name: "Conciliar intento incierto" })).toBeVisible();
    await expect(page.getByTestId("sic-score-gauge")).toHaveCount(0);
    await page.screenshot({ path: testInfo.outputPath("sic-incierta-1440-claro.png"), fullPage: true, animations: "disabled" });

    // Historical exact ID with unknown scale (must NOT substitute the newer consultation #historico_reciente).
    await page.goto(`/consultas-sic/${ids.historico_desconocido}`);
    await expect(page.getByRole("heading", { name: `Consulta #${ids.historico_desconocido}` })).toBeVisible();
    await expect(page.getByTestId("sic-procedencia-tag")).toContainText("Histórico · procedencia no verificada");
    await expect(page.getByTestId("sic-score-sin-escala")).toBeVisible();
    await expect(page.getByTestId("sic-score-value")).toHaveText("615");
    await expect(page.getByTestId("sic-score-model")).toHaveText("Valor heredado sin modelo acreditado");
    await expect(page.getByTestId("sic-score-gauge")).toHaveCount(0);
    await page.screenshot({ path: testInfo.outputPath("sic-historico-desconocido-1440-claro.png"), fullPage: true, animations: "disabled" });

    // Historical consultation with unverified provenance never draws a semicircular gauge even when payload names FICO.
    await page.goto(`/consultas-sic/${ids.historico_reciente}`);
    await expect(page.getByRole("heading", { name: `Consulta #${ids.historico_reciente}` })).toBeVisible();
    await expect(page.getByTestId("sic-procedencia-tag")).toContainText("Histórico · procedencia no verificada");
    await expect(page.getByTestId("sic-score-sin-escala")).toBeVisible();
    await expect(page.getByTestId("sic-score-value")).toHaveText("790");
    await expect(page.getByTestId("sic-score-model")).toHaveText("FICO");
    await expect(page.getByTestId("sic-score-gauge")).toHaveCount(0);

    assertConsole();

    // Read-only SIC user can read uncertain report without seeing reconciliation form.
    const baseURL = new URL(page.url()).origin;
    const readerPage = await browser.newPage({ baseURL });
    try {
        const assertReaderConsole = await failOnConsoleErrors(readerPage);
        await login(readerPage, lector);
        await readerPage.goto(`/consultas-sic/${ids.incierta}`);
        await expect(readerPage.getByText("Resultado incierto").first()).toBeVisible();
        await expect(readerPage.getByRole("heading", { name: "Conciliar intento incierto" })).toHaveCount(0);
        assertReaderConsole();
    } finally {
        await readerPage.close();
    }

    // User without read historial-crediticio does not see SIC link in solicitud and gets 403 directly.
    const unauthorizedPage = await browser.newPage({ baseURL });
    try {
        await failOnConsoleErrors(unauthorizedPage);
        await login(unauthorizedPage, sinSic);
        await unauthorizedPage.goto(`/solicitudes/${ids.solicitud}`);
        await expect(unauthorizedPage.getByRole("link", { name: "Ver resultado SIC" })).toHaveCount(0);
        await expect(unauthorizedPage.getByRole("link", { name: "Historial SIC" })).toHaveCount(0);
        const respuesta = await unauthorizedPage.goto(`/consultas-sic/${ids.voluminoso}`);
        expect(respuesta?.status()).toBe(403);
    } finally {
        await unauthorizedPage.close();
    }
});

test("teclado, móvil 390 px, ambos temas y movimiento reducido sin desborde horizontal", async ({ page }, testInfo) => {
    const ids = fixture();
    const assertConsole = await failOnConsoleErrors(page);

    await page.emulateMedia({ reducedMotion: "reduce" });
    await login(page, operador);

    // Desktop dark screenshot + reduced-motion transition check.
    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(`/consultas-sic/${ids.voluminoso}`);
    await page.evaluate(() => document.documentElement.classList.add("app-dark"));
    const duracion = await page.locator(".k-sic-gauge-fill").evaluate((el) => getComputedStyle(el).transitionDuration);
    expect(duracion).toBe("0s");
    await sinDesbordeHorizontal(page, 1440);
    await page.screenshot({ path: testInfo.outputPath("sic-resumen-1440-oscuro.png"), fullPage: true, animations: "disabled" });

    // Tablet 768 px check.
    await page.setViewportSize({ width: 768, height: 1000 });
    await sinDesbordeHorizontal(page, 768);

    // Mobile 390 px in light and dark mode with keyboard-only navigation.
    await page.setViewportSize({ width: 390, height: 844 });
    await page.evaluate(() => document.documentElement.classList.remove("app-dark"));
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("sic-resumen-390-claro.png"), fullPage: true, animations: "disabled" });

    // Keyboard open Cuentas -> keyboard return to summary at 390 px in dark mode.
    await page.evaluate(() => document.documentElement.classList.add("app-dark"));
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("sic-resumen-390-oscuro.png"), fullPage: true, animations: "disabled" });

    const cuentasCard = page.locator('button[data-section="creditos"]');
    await cuentasCard.focus();
    await page.keyboard.press("Enter");
    await expect(page.getByTestId("sic-section-detail")).toBeVisible();
    await expect(page.locator(":focus")).toHaveAttribute("id", "sic-detalle-titulo");
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("sic-cuentas-390-oscuro.png"), fullPage: true, animations: "disabled" });

    const volverBtn = page.getByTestId("sic-volver-resumen");
    await volverBtn.focus();
    await page.keyboard.press("Enter");
    await expect(page.getByTestId("sic-section-detail")).toHaveCount(0);
    await expect(page.locator(":focus")).toHaveAttribute("data-section", "creditos");

    // Mobile sin_score capture.
    await page.evaluate(() => document.documentElement.classList.remove("app-dark"));
    await page.goto(`/consultas-sic/${ids.sin_score}`);
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("sic-sin-score-390-claro.png"), fullPage: true, animations: "disabled" });

    assertConsole();
});
