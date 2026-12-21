import { fixturePath } from "./support/paths.js";
import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";
import { failOnConsoleErrors, login, users } from "./support/auth.js";

test.skip(process.env.E2E_RECORRIDO_SOLICITUD !== "true", "Requiere el fixture aislado del recorrido de solicitud.");

const fixture = () => JSON.parse(readFileSync(fixturePath("recorrido-solicitud-e2e.json"), "utf8"));
const operador = { email: "operador.recorrido@example.test", password: "password" };
const lector = { email: "lector.recorrido@example.test", password: "password" };
const recorrido = (page) => page.locator("nav.k-recorrido");
const accionPrincipal = (page) => recorrido(page).locator(".k-recorrido-siguiente");
const etapaActual = (page) => recorrido(page).locator('[aria-current="step"]');

async function abrir(page, url) {
    // The single-threaded local PHP server can drop an asset under load (Windows ERR_NO_BUFFER_SPACE); reload once.
    await page.goto(url);
    if (!(await recorrido(page).waitFor({ state: "visible", timeout: 10_000 }).then(() => true, () => false))) {
        await page.reload();
    }
    await expect(recorrido(page)).toBeAttached();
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

test("en revisión la acción principal abre el documento exacto y el regreso enfoca el checklist", async ({ page }) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, operador);
    await page.goto(`/solicitudes/${ids.revision}`);
    await expect(etapaActual(page)).toHaveCount(1);
    await expect(etapaActual(page)).toContainText("Revisión");
    await expect(recorrido(page).getByText("Tareas para aprobar", { exact: true })).toBeVisible();
    await expect(recorrido(page)).not.toContainText("resuelve");
    await expect(page.getByRole("button", { name: "Editar solicitud", exact: true })).toBeDisabled();
    await expect(page.locator("#sol-edicion-motivo")).toContainText("primero devuelve la solicitud");
    await expect(page.getByRole("heading", { name: "Datos de la solicitud", exact: true })).toBeVisible();
    await expect(page.getByRole("region", { name: "Evaluación", exact: true })).toContainText("Revisa si el cliente puede pagar");
    await expect(accionPrincipal(page)).toHaveText(/Cargar comprobante de domicilio/);
    // Pending stages are not interactive.
    await expect(recorrido(page).locator("li.k-recorrido-paso").nth(2).locator("a, button")).toHaveCount(0);

    await accionPrincipal(page).focus();
    await page.keyboard.press("Enter");
    await expect(page).toHaveURL(url => /\/clientes\/\d+\/expediente$/.test(url.pathname)
        && url.searchParams.get("pestana") === "documentos" && url.searchParams.get("solicitud") === String(ids.revision)
        && url.searchParams.get("tipo") === "comprobante_domicilio");
    await expect(page.getByRole("navigation", { name: "Secciones del expediente" })).toBeVisible();
    await expect(page.locator(".document-row-highlighted")).toContainText("Comprobante de domicilio");
    await expect(page.locator("#documento-solicitud-titulo")).toBeFocused();
    await expect(page.locator(".document-row")).not.toHaveCount(1);
    await page.getByRole("link", { name: "Volver a la solicitud" }).press("Enter");
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.revision}\\?enfocar=requisitos`));
    await expect(page.locator(":focus")).toContainText("Requisitos para aprobación");

    await recorrido(page).getByRole("button", { name: "Registrar evaluación" }).click();
    await expect(page.locator(":focus")).toHaveAttribute("id", "evaluacion-titulo");
    await recorrido(page).getByRole("button", { name: "Registrar PLD" }).press("Enter");
    await expect(page.locator(":focus")).toHaveAttribute("id", "pld-titulo");
    assertNoConsoleErrors();
});

test("aprobación vencida, devolución y cierres explican el estado una sola vez y llevan al motivo", async ({ page }) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, operador);

    await page.goto(`/solicitudes/${ids.vencida}`);
    await expect(page.getByText(/La aprobación venció/)).toHaveCount(1);
    await expect(recorrido(page).locator('li[data-estado="vencida"]')).toContainText("Aprobación");
    await expect(etapaActual(page)).toContainText("Bloqueada");
    await accionPrincipal(page).click();
    await expect(page.locator(":focus")).toHaveText("Devolución o cierre");

    await page.goto(`/solicitudes/${ids.devuelta}`);
    await expect(recorrido(page).locator(".k-recorrido-aviso")).toContainText("Devuelta desde Aprobación");
    await recorrido(page).getByRole("button", { name: "Consultar motivo" }).click();
    await expect(page.locator(":focus")).toHaveText("Decisiones recientes");

    for (const [clave, etapa] of [["rechazada", "Revisión"], ["cancelada", "Formalización y firma"]]) {
        await page.goto(`/solicitudes/${ids[clave]}`);
        await expect(etapaActual(page)).toContainText(etapa);
        await expect(etapaActual(page)).toContainText("Cerrada");
        await expect(accionPrincipal(page)).toHaveCount(0);
        await expect(recorrido(page).locator('.k-recorrido-aviso[data-tipo="cierre"]')).toHaveCount(1);
    }
    assertNoConsoleErrors();
});

test("formalización, desembolso y crédito abren el recurso correcto sin enlazarse a sí mismos", async ({ page }) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, operador);

    await page.goto(`/solicitudes/${ids.firma_recibida}/paquete`);
    await expect(recorrido(page).getByText("Firma por revisar", { exact: true })).toBeVisible();
    await expect(accionPrincipal(page)).toHaveCount(0);
    await expect(etapaActual(page).locator("xpath=self::div")).toHaveCount(1);

    await page.goto(`/solicitudes/${ids.formalizada}`);
    await expect(recorrido(page).locator("li.k-recorrido-paso").nth(3)).toContainText("Firma aceptada");
    await page.getByRole("link", { name: "Registrar desembolso QA", exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.formalizada}/desembolso$`));
    await expect(etapaActual(page)).toContainText("Desembolso");
    await expect(accionPrincipal(page)).toHaveCount(0);
    await recorrido(page).locator("li.k-recorrido-paso").nth(3).locator("a").click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.formalizada}/paquete$`));

    await page.goto(`/solicitudes/${ids.desembolsada}`);
    await expect(recorrido(page).locator('li[data-estado="completada"]')).toHaveCount(5);
    await accionPrincipal(page).click();
    await expect(page).toHaveURL(new RegExp(`/creditos/${ids.credito}$`));
    assertNoConsoleErrors();
});

test("los cambios sin guardar se protegen al salir desde el recorrido de la captura", async ({ page }) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, operador);
    await page.goto(`/solicitudes/${ids.devuelta}`);
    await accionPrincipal(page).click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.devuelta}/edit$`));
    await expect(etapaActual(page)).toContainText("Devuelta");
    await page.locator("#sol-destino").fill("Destino corregido durante la prueba del recorrido.");

    page.once("dialog", (dialog) => dialog.dismiss());
    await recorrido(page).getByRole("link", { name: "Consultar motivo" }).click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.devuelta}/edit$`));
    await expect(page.locator("#sol-destino")).toHaveValue("Destino corregido durante la prueba del recorrido.");

    page.once("dialog", (dialog) => dialog.accept());
    await recorrido(page).getByRole("link", { name: "Consultar motivo" }).click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.devuelta}\\?enfocar=resoluciones`));
    await expect(page.locator(":focus")).toHaveText("Decisiones recientes");
    assertNoConsoleErrors();
});

test("el rol de solo lectura consulta el recorrido sin acciones de mutación", async ({ page }) => {
    const ids = fixture();
    const assertNoConsoleErrors = await failOnConsoleErrors(page);
    await login(page, lector);
    await page.goto(`/solicitudes/${ids.revision}`);
    await expect(accionPrincipal(page)).toHaveCount(0);
    await expect(recorrido(page)).not.toContainText("resuelve");
    await expect(recorrido(page).locator(".k-recorrido-pistas a, .k-recorrido-pistas button")).toHaveCount(0);

    await page.goto(`/solicitudes/${ids.formalizada}`);
    await expect(accionPrincipal(page)).toHaveCount(0);
    await expect(recorrido(page).getByText("Desembolso pendiente", { exact: true })).toBeVisible();
    await expect(page.getByRole("link", { name: "Registrar desembolso QA" })).toHaveCount(0);
    await recorrido(page).locator("li.k-recorrido-paso").nth(3).locator("a").click();
    await expect(page).toHaveURL(new RegExp(`/solicitudes/${ids.formalizada}/paquete$`));
    await expect(accionPrincipal(page)).toHaveCount(0);
    assertNoConsoleErrors();
});

for (const width of [390, 768, 1024, 1440]) {
    test(`se adapta a ${width} px en claro y oscuro sin desplazamiento horizontal`, async ({ page }, testInfo) => {
        test.setTimeout(240_000);
        const ids = fixture();
        const assertNoConsoleErrors = await failOnConsoleErrors(page);
        await login(page, operador);
        const vistas = [
            ["revision", `/solicitudes/${ids.revision}`],
            ["devuelta", `/solicitudes/${ids.devuelta}`],
            ["vencida", `/solicitudes/${ids.vencida}`],
            ["paquete", `/solicitudes/${ids.firma_recibida}/paquete`],
            ["desembolso", `/solicitudes/${ids.formalizada}/desembolso`],
            ["cancelada", `/solicitudes/${ids.cancelada}`],
        ];
        await page.setViewportSize({ width, height: width === 390 ? 844 : 1000 });
        for (const oscuro of [false, true]) {
            for (const [nombre, url] of vistas) {
                await abrir(page, url);
                await page.evaluate((dark) => document.documentElement.classList.toggle("app-dark", dark), oscuro);
                await sinDesbordeHorizontal(page, width);
                await expect(etapaActual(page)).toHaveCount(1);
                const toggle = recorrido(page).locator(".k-recorrido-toggle");
                const pasos = recorrido(page).locator("ol.k-recorrido-pasos");
                if (width === 390) {
                    await expect(toggle).toBeVisible();
                    await expect(pasos).toBeHidden();
                    // Current stage and its action come before the full journey.
                    const orden = await recorrido(page).evaluate((nav) => [...nav.children].map((c) => c.className));
                    expect(orden.findIndex((c) => c.includes("k-recorrido-resumen"))).toBeLessThan(orden.findIndex((c) => c.includes("k-recorrido-toggle")));
                    await toggle.press("Enter");
                    await expect(toggle).toHaveAttribute("aria-expanded", "true");
                    await expect(pasos).toBeVisible();
                } else {
                    await expect(toggle).toBeHidden();
                    await expect(pasos).toBeVisible();
                    const filas = await pasos.locator("li").evaluateAll((items) => new Set(items.map((i) => Math.round(i.getBoundingClientRect().top))).size);
                    expect(filas).toBe(1);
                }
                await page.screenshot({ path: testInfo.outputPath(`recorrido-${nombre}-${width}-${oscuro ? "oscuro" : "claro"}.png`), animations: "disabled" });
            }
        }
        assertNoConsoleErrors();
    });
}

test("prepara propuesta PF sin emitir y consulta una revisión en móvil", async ({ page }, testInfo) => {
    await login(page, users.superAdmin);
    await page.goto('/cotizaciones/nueva?cliente_id='+fixture().clienteOferta+'&version_id='+fixture().versionOferta+'&monto=12000&periodicidad=mensual&plazo=2&metodo=bullet');
    await page.getByRole("button", { name: "Vista previa de oferta" }).click();
    await expect(page.getByText("Reserva · 12 días")).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath("propuesta.png"), fullPage: true });
    await page.getByRole("button", { name: "Guardar propuesta" }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/propuestas\/\d+$/);
    await page.setViewportSize({ width: 390, height: 844 });
    await expect(page.getByText(/No reserva condiciones/)).toBeVisible();
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("consulta.png"), fullPage: true });
    await page.getByText("Preparar nueva revisión").click();
    await expect(page.getByText(/desde propuesta #/)).toBeVisible();
});

test("oferta PF con PDF y ejercicio en móvil", async ({ page }, testInfo) => {
    test.setTimeout(180000);
    await login(page, users.superAdmin);
    await page.goto('/cotizaciones/nueva?cliente_id='+fixture().clienteOferta+'&version_id='+fixture().versionOferta+'&monto=12000&periodicidad=mensual&plazo=2&metodo=bullet');
    await page.getByRole("button", { name: "Vista previa de oferta" }).click();
    await expect(page.getByText("Reserva · 12 días")).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath("propuesta.png"), fullPage: true });
    await page.getByRole("button", { name: "Guardar propuesta" }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/propuestas\/\d+$/);

    page.on("dialog", (dialog) => dialog.accept());
    await page.getByRole("button", { name: "Autorizar propuesta" }).click();
    await page.getByRole("button", { name: "Emitir oferta de prueba" }).click();
    await expect(page.getByText(/-OFE-\d+/).first()).toBeVisible({ timeout: 90000 });
    await page.screenshot({ path: testInfo.outputPath("oferta.png"), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole("button", { name: "Crear solicitud" }).click();
    await page.getByLabel(/Confirmo la aceptación/).check();
    await page.getByRole("button", { name: "Enviar a revisión", exact: true }).last().click();
    await expect(page.getByText(/Reserva hasta/).first()).toBeVisible();
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("reserva.png"), fullPage: true });
});

test("oferta PM con representantes conjuntos y ejercicio en móvil", async ({ page }, testInfo) => {
    test.setTimeout(180000);
    await login(page, users.superAdmin);
    await page.goto('/cotizaciones/nueva?cliente_id='+fixture().empresaOferta+'&version_id='+fixture().versionOferta+'&monto=12000&periodicidad=mensual&plazo=2&metodo=bullet');
    await page.getByRole("button", { name: "Vista previa de oferta" }).click();
    await expect(page.getByText("Reserva · 12 días")).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath("propuesta.png"), fullPage: true });
    await page.getByRole("button", { name: "Guardar propuesta" }).click();
    await expect(page).toHaveURL(/\/cotizaciones\/propuestas\/\d+$/);

    page.on("dialog", (dialog) => dialog.accept());
    await page.getByRole("button", { name: "Autorizar propuesta" }).click();
    await page.getByRole("button", { name: "Emitir oferta de prueba" }).click();
    await expect(page.getByText(/-OFE-\d+/).first()).toBeVisible({ timeout: 90000 });
    await page.screenshot({ path: testInfo.outputPath("oferta.png"), fullPage: true });
    await page.setViewportSize({ width: 390, height: 844 });
    await page.getByRole("button", { name: "Crear solicitud" }).click();
    await expect(page.getByText(/Transportes del Sureste QA/).first()).toBeVisible();
    for (const nombre of ["Juan QA", "María QA"]) {
        await page.getByRole("button", { name: "Agregar participante" }).click();
        await page.getByRole("combobox", { name: /^Rol/ }).selectOption("representante");
        const instrumento = page.getByRole("combobox", { name: /Representante e instrumento vigente/ });
        await instrumento.selectOption(await instrumento.locator("option").filter({ hasText: nombre }).getAttribute("value"));
        await page.getByRole("button", { name: "Guardar participación" }).click();
        await expect(page.getByRole("button", { name: "Agregar participante" })).toBeVisible();
    }
    await page.getByLabel(/Revisé el acta/).check();
    await page.getByLabel(/Confirmo la aceptación/).check();
    await page.screenshot({ path: testInfo.outputPath("representantes.png"), fullPage: true });
    await page.getByRole("button", { name: "Enviar a revisión", exact: true }).last().click();
    await expect(page.getByText(/Reserva hasta/).first()).toBeVisible();
    await sinDesbordeHorizontal(page, 390);
    await page.screenshot({ path: testInfo.outputPath("reserva.png"), fullPage: true });
});

test("RCC empresarial abre accionistas y avales en escritorio y móvil", async ({ page }) => {
    test.skip(process.env.E2E_SIC_FIXTURES !== "true", "Requiere transporte SIC aislado.");
    await login(page, operador);
    await page.goto("/consultas-sic/nueva/" + fixture().empresaOferta);
    await page.getByLabel("Servicio", { exact: false }).click();
    await page.getByRole("option", { name: "RCC PM v2" }).click();
    await page.getByLabel("Escenario QA").click();
    await page.getByRole("option", { name: "Simulación interna · Reporte completo" }).click();
    await page.getByLabel("Consentimiento", { exact: false }).click();
    await page.getByRole("option").first().click();
    await page.getByRole("checkbox").check();
    await page.getByRole("button", { name: /Consultar en sandbox|Consultar de nuevo/ }).click();
    await expect(page.getByText("Reporte empresarial · RCC PM v2")).toBeVisible();
    for (const [width, seccion, persona] of [[1280, /Accionistas/, "Ana QA"],[390, /Avales/, "Juan QA"]]) {
        await page.setViewportSize({width,height:844});
        await page.getByTestId('rcc-pm').screenshot({path:test.info().outputPath("rcc-"+width+".png"),animations:"disabled",style:".layout-topbar {visibility:hidden}"});
        await page.getByRole("button",{name:seccion}).click();
        await expect(page.getByText(persona,{exact:true})).toBeVisible();
        await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth)).toBe(true);
        await page.getByRole("button",{name:"Volver al resumen"}).click();
    }
});
