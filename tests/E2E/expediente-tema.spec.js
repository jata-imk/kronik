import { execFileSync } from "node:child_process";
import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login } from "./support/auth.js";

test.skip(
    process.env.E2E_RECORRIDO_SOLICITUD !== "true" || process.env.E2E_MANAGED_SERVER !== "true",
    "Requiere el fixture aislado del recorrido y el lanzador E2E del repositorio.",
);

test.use({ actionTimeout: 15_000 });

const name = "comprobante-" + "vigenciadomicilio".repeat(10) + ".png";
const reason = "La evidencia de prueba carece de fecha legible. Referencia: " + "referenciasintetica".repeat(20);

async function theme(page, dark) {
    const root = page.locator("html");
    if ((await root.evaluate((element) => element.classList.contains("app-dark"))) !== dark) {
        await page.getByRole("button", { name: "Cambiar tema" }).press("Enter");
    }
    await expect(root).toHaveClass(dark ? /app-dark/ : /^(?!.*app-dark)/);
}

async function selectAppearance(page, name) {
    const customize = page.getByRole("button", { name: "Personalizar apariencia" });
    const panel = page.locator(".config-panel");
    await customize.click();
    await expect(panel).toBeVisible();
    await expect(panel).not.toHaveClass(/animate-scalein/);
    const option = panel.getByRole("button", { name, exact: true, includeHidden: true });
    await option.click();
    await expect(option).toHaveAttribute("aria-pressed", "true");
    if (await panel.isVisible()) await customize.click();
    await expect(panel).toBeHidden();
}

async function contrast(locator, minimum, property = "color") {
    const ratio = () => locator.evaluate((element, property) => {
        const canvas = document.createElement("canvas");
        canvas.width = canvas.height = 1;
        const ctx = canvas.getContext("2d", { willReadFrequently: true });
        const layers = [];
        for (let current = element; current; current = current.parentElement) {
            layers.unshift(getComputedStyle(current).backgroundColor);
        }
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, 1, 1);
        const luminance = () => {
            const rgb = [...ctx.getImageData(0, 0, 1, 1).data].slice(0, 3).map((channel) => {
                const value = channel / 255;
                return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
            });
            return 0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2];
        };
        for (const color of layers) {
            ctx.fillStyle = color;
            ctx.fillRect(0, 0, 1, 1);
        }
        const background = luminance();
        ctx.fillStyle = getComputedStyle(element)[property];
        ctx.fillRect(0, 0, 1, 1);
        const foreground = luminance();
        return (Math.max(background, foreground) + 0.05) / (Math.min(background, foreground) + 0.05);
    }, property);
    await expect.poll(ratio, { message: property + " en " + locator }).toBeGreaterThanOrEqual(minimum);
}

async function documentStatuses(rows) {
    for (const [label, icon] of [["Recibido", "pi-inbox"], ["Validado", "pi-check-circle"], ["Rechazado", "pi-times-circle"]]) {
        const tag = rows.locator(".p-tag").filter({ hasText: label }).first();
        await expect(tag.locator("." + icon)).toBeVisible();
        await contrast(tag, 4.5);
    }
}

async function picture(page, testInfo, label, fullPage = true) {
    await expect.poll(() => page.evaluate(() => {
        const elements = [document.documentElement, ...document.querySelectorAll(
            ".dossier-shell, .dossier-content, .rail-nav, .document-main, .consent-row, .p-dialog-content, .dialog-form",
        )];
        return elements.filter(element => element.clientWidth > 0 && element.scrollWidth > element.clientWidth + 1)
            .map(element => element.className || element.tagName);
    })).toEqual([]);
    if (fullPage) {
        await page.evaluate(() => window.scrollTo({ top: 0, behavior: "instant" }));
    }
    await page.screenshot({ path: testInfo.outputPath(label + ".png"), fullPage, animations: "disabled" });
}

test("expediente legible en ambos temas y enlazado al visor del recorrido", async ({ page, browser }, testInfo) => {
    test.setTimeout(240_000);
    const assertConsole = await failOnConsoleErrors(page);
    await login(page, { email: "operador.recorrido@example.test", password: "password" });
    const seedOutput = execFileSync("php", ["artisan", "db:seed", "--class=E2eExpedienteTemaSeeder", "--force"], {
        cwd: new URL("../..", import.meta.url),
        encoding: "utf8",
    });
    const [, requestId] = seedOutput.match(/^EXPEDIENTE_TEMA_SOLICITUD=(\d+)$/m) ?? [];
    expect(requestId, seedOutput).toBeDefined();
    const png = Buffer.from(await page.evaluate(() => {
        const canvas = document.createElement("canvas");
        canvas.width = 280;
        canvas.height = 180;
        const ctx = canvas.getContext("2d");
        ctx.fillStyle = "#fff";
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.fillStyle = "#1e293b";
        ctx.font = "bold 20px sans-serif";
        ctx.fillText("Archivo de prueba", 24, 48);
        ctx.font = "14px sans-serif";
        ctx.fillText("Evidencia documental sintetica", 24, 83);
        return canvas.toDataURL("image/png").split(",")[1];
    }), "base64");
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto("/solicitudes/" + requestId);
    await theme(page, true);
    const next = page.locator("nav.k-recorrido .k-recorrido-siguiente");
    await expect(next).toContainText("Cargar comprobante de domicilio");
    await next.press("Enter");
    await page.getByRole("button", { name: "Cargar documento", exact: true }).press("Enter");
    const upload = page.getByRole("dialog");
    await expect(upload.locator(".p-dialog-close-button")).toBeFocused();
    await upload.getByLabel("Archivo privado").setInputFiles({ name, mimeType: "image/png", buffer: png });
    await upload.getByRole("button", { name: "Guardar archivo" }).press("Enter");
    const highlighted = page.locator(".document-row-highlighted");
    await expect(upload).toHaveCount(0);
    await expect(highlighted).toContainText("Validado");
    await highlighted.getByRole("button", { name: `Ver ${name}`, exact: true }).click();
    const preview = page.getByRole("img", { name });
    await expect(preview).toBeVisible();
    await expect.poll(() => preview.evaluate(image => image.naturalWidth)).toBeGreaterThan(0);
    const contextUrl = page.url();
    const client = contextUrl.match(/\/clientes\/(\d+)\/expediente/)[1];
    const dossierUrl = "/clientes/" + client + "/expediente";
    await picture(page, testInfo, "visor-recorrido-390-oscuro", false);
    await page.keyboard.press("Escape");
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await expect(page.locator(".p-tag").filter({ hasText: "Recibido" }).first().locator(".pi-inbox")).toBeVisible();
    await page.getByRole("link", { name: "Volver a la solicitud" }).press("Enter");
    await expect(page).toHaveURL(new RegExp("/solicitudes/" + requestId + "\\?enfocar=requisitos$"));
    await expect(page.getByRole("heading", { name: "Requisitos para aprobación" })).toBeFocused();

    await page.setViewportSize({ width: 1440, height: 1000 });
    await page.goto(dossierUrl);
    const rail = page.getByRole("navigation", { name: "Secciones del expediente" });
    await rail.getByRole("button", { name: "Documentos" }).press("Enter");
    const rows = page.locator(".document-list").first().locator(".document-row");
    const row = text => rows.filter({ has: page.getByText(text, { exact: true }) });
    const income = row("Ingresos anteriores");
    await page.getByRole("button", { name: "Documento adicional", exact: true }).press("Enter");
    await expect(upload.locator(".p-dialog-close-button")).toBeFocused();
    await upload.getByLabel("Nombre del documento").fill("Comprobante de ingresos de prueba");
    await upload.getByLabel("Archivo privado").setInputFiles({
        name: "ingresos-sinteticos.png", mimeType: "image/png", buffer: png,
    });
    await upload.getByRole("button", { name: "Guardar archivo" }).click();
    await expect(upload).toHaveCount(0);
    await income.getByRole("button", { name: "Revisar documento" }).press("Enter");
    const reviewSetup = page.getByRole("dialog", { name: "Revisión documental" });
    await expect(reviewSetup.locator(".p-dialog-close-button")).toBeFocused();
    await reviewSetup.getByRole("button", { name: "Rechazar" }).click();
    await reviewSetup.getByLabel("Motivo de rechazo").fill(reason);
    await reviewSetup.getByRole("button", { name: "Aplicar estado" }).click();
    await expect(reviewSetup).toHaveCount(0);
    await expect(income.getByText("Rechazado", { exact: true })).toBeVisible();

    await rail.getByRole("button", { name: "Consentimiento SIC" }).press("Enter");
    const register = page.getByRole("button", { name: "Registrar consentimiento", exact: true });
    for (const filename of ["autorizacion-revocada.png", "autorizacion-vigente.png"]) {
        await register.click();
        const dialog = page.getByRole("dialog", { name: "Registrar consentimiento SIC" });
        await dialog.getByLabel("Evidencia privada").setInputFiles({ name: filename, mimeType: "image/png", buffer: png });
        await dialog.getByRole("button", { name: "Registrar consentimiento" }).click();
        await expect(dialog).toHaveCount(0);
        if (filename.includes("revocada")) {
            await page.getByRole("button", { name: "Revocar", exact: true }).click();
            await page.getByRole("alertdialog").getByRole("button", { name: "Revocar", exact: true }).click();
            await expect(page.locator(".consent-row").getByText("Consentimiento revocado")).toBeVisible();
        }
    }

    await expect(page.locator(".p-toast-message")).toHaveCount(0);
    for (const width of [390, 768, 1440]) {
        await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
        for (const dark of [false, true]) {
            await theme(page, dark);
            const suffix = "-" + width + "-" + (dark ? "oscuro" : "claro");
            const profile = rail.getByRole("button", { name: "Perfil económico" });
            await profile.press("Enter");
            await expect(profile).toHaveAttribute("aria-current", "true");
            await expect(profile).toBeFocused();
            await expect(profile).toHaveCSS("outline-style", "solid");
            await contrast(profile, 3, "outlineColor");
            await contrast(profile, 3, width <= 900 ? "borderBottomColor" : "borderLeftColor");
            await contrast(page.locator("label[for=ocupacion]"), 4.5);
            await contrast(page.getByLabel("Ocupación"), 3, "borderTopColor");
            await picture(page, testInfo, "perfil" + suffix);

            await rail.getByRole("button", { name: "Documentos" }).press("Enter");
            await documentStatuses(rows);
            await contrast(rows.getByText(reason), 4.5);
            await picture(page, testInfo, "documentos" + suffix);

            await row("INE").getByRole("button", { name: "Sustituir documento" }).press("Enter");
            const replace = page.getByRole("dialog", { name: "Sustituir documento" });
            await expect(replace.locator(".p-dialog-close-button")).toBeFocused();
            await expect(replace.getByRole("combobox", { name: "Tipo" })).toBeDisabled();
            await contrast(replace.locator(".p-select-label"), 4.5);
            await contrast(replace.getByText(/Sin archivo seleccionado/), 4.5);
            await replace.getByLabel("Archivo privado").setInputFiles({ name, mimeType: "image/png", buffer: png });
            await expect(replace.getByText(name, { exact: true })).toBeVisible();
            await picture(page, testInfo, "carga" + suffix, false);
            await replace.getByRole("button", { name: "Quitar selección" }).press("Enter");
            await page.keyboard.press("Escape");
            await expect(replace).toHaveCount(0);

            await row("Identificación anterior").getByRole("button", { name: "Revisar documento" }).press("Enter");
            const review = page.getByRole("dialog", { name: "Revisión documental" });
            await expect(review.locator(".p-dialog-close-button")).toBeFocused();
            await review.getByRole("button", { name: "Rechazar" }).press("Enter");
            const rejection = review.getByLabel("Motivo de rechazo");
            await rejection.fill(reason);
            await expect(rejection).toHaveValue(reason);
            await contrast(review.locator("small"), 4.5);
            await picture(page, testInfo, "revision" + suffix, false);
            page.once("dialog", dialog => dialog.accept());
            await page.keyboard.press("Escape");
            await expect(review).toHaveCount(0);

            await rail.getByRole("button", { name: "Consentimiento SIC" }).press("Enter");
            const revoked = page.locator(".consent-row").filter({ hasText: "Consentimiento revocado" });
            await expect(revoked.locator(".lucide-shield-x")).toBeVisible();
            await expect(page.locator(".consent-row").filter({ hasText: "Consentimiento registrado" }).locator(".lucide-shield-check")).toBeVisible();
            await contrast(revoked.locator("p"), 4.5);
            await picture(page, testInfo, "consentimientos" + suffix);
        }
    }

    await theme(page, false);
    for (const preset of ["Lara", "Nora"]) {
        await selectAppearance(page, preset);
        const documents = rail.getByRole("button", { name: "Documentos", exact: true });
        await documents.press("Enter");
        await expect(documents).toHaveCSS("outline-width", "2px");
        await contrast(documents, 3, "outlineColor");
        await documentStatuses(rows);
        await contrast(rows.getByText(reason), 4.5);
    }

    await selectAppearance(page, "Aura");
    await selectAppearance(page, "Color de fondo soho");
    await contrast(row("Comprobante de domicilio").getByText(name), 4.5);
    await rail.getByRole("button", { name: "Consentimiento SIC" }).press("Enter");
    await contrast(page.locator(".consent-row").filter({ hasText: "Consentimiento revocado" }).locator("p"), 4.5);

    await selectAppearance(page, "Lara");
    await page.goto(contextUrl);
    await highlighted.getByRole("button", { name: `Ver ${name}`, exact: true }).click();
    await expect(preview).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(upload).toHaveCount(0);
    await contrast(page.locator(".document-status").filter({ hasText: "Recibido" }), 4.5);
    const back = page.getByRole("link", { name: "Volver a la solicitud" });
    await back.focus();
    await expect(back).toHaveCSS("outline-width", "2px");
    await contrast(back, 3, "outlineColor");
    await back.press("Enter");
    await expect(page.getByRole("heading", { name: "Requisitos para aprobación" })).toBeFocused();

    const reader = await browser.newPage({ baseURL: new URL(page.url()).origin, viewport: { width: 390, height: 844 } });
    const assertReaderConsole = await failOnConsoleErrors(reader);
    await login(reader, { email: "lector.recorrido@example.test", password: "password" });
    await reader.goto(dossierUrl);
    for (const dark of [false, true]) {
        await theme(reader, dark);
        await expect(reader.getByRole("button", { name: "Guardar perfil" })).toHaveCount(0);
        const activity = reader.getByLabel("Actividad económica");
        await expect(activity).toBeDisabled();
        await contrast(activity, 4.5);
        await picture(reader, testInfo, "perfil-consulta-390-" + (dark ? "oscuro" : "claro"));
    }
    assertReaderConsole();
    await reader.close();
    assertConsole();
});
