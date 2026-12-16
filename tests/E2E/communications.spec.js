import { test, expect } from "@playwright/test";
import { createNotification } from "./support/notifications.js";
import { failOnConsoleErrors, login } from "./support/auth.js";
import { selectPrime } from "./support/prime-select.js";

test("una validación conserva el cliente B en pantalla y en el POST de reintento", async ({
    page,
}) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    const lookup = async (buscar) => {
        const response = await page.request.get(
            "/comunicaciones/clientes-autorizados",
            { params: { buscar } },
        );
        expect(response.ok()).toBe(true);
        const [client] = await response.json();
        return client;
    };
    const first = await lookup("Ana");
    const second = await lookup("Carlos");
    expect(first.id).not.toBe(second.id);
    await page.goto(`/comunicaciones?tab=consents&cliente_id=${first.id}`);
    await expect(page.getByText(`Cliente filtrado: ${first.label}`)).toBeVisible();
    await page.getByRole("button", { name: "Registrar consentimiento" }).click();
    const input = page.getByRole("combobox", { name: "Cliente", exact: true });
    await expect(input).toHaveValue(first.label);
    await input.fill("Carlos");
    await page.getByRole("option", { name: second.label, exact: true }).click();
    await expect(input).toHaveValue(second.label);

    const save = () => Promise.all([
        page.waitForRequest(
            (request) =>
                request.method() === "POST" &&
                request.url().endsWith("/comunicaciones/consentimientos"),
        ),
        page.getByRole("button", { name: "Guardar consentimiento" }).click(),
    ]);
    const [invalid] = await save();
    const path = `/clientes/${second.id}/comunicaciones/consentimientos`;
    expect(new URL(invalid.url()).pathname).toBe(path);
    expect(Number(invalid.postDataJSON().cliente_id)).toBe(second.id);
    await expect(
        page.getByText(/El campo referencia de evidencia es obligatorio/),
    ).toBeVisible();
    await expect(input).toHaveValue(second.label);
    await page.getByLabel("Referencia del comprobante").fill("Evidencia sintética");
    const [retry] = await save();
    expect(new URL(retry.url()).pathname).toBe(path);
    expect(Number(retry.postDataJSON().cliente_id)).toBe(second.id);
    await expect(
        page.getByText("Consentimiento registrado.", { exact: true }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Ver todos los clientes de la sucursal" }).click();
    await expect(page).toHaveURL(/\/comunicaciones\?tab=consents$/);
    await expect(page.getByRole("cell", { name: String(second.id), exact: true })).toBeVisible();
    assertConsole();
});

test("el historial usa calendario en español y conserva la fecha civil al filtrar", async ({
    page,
}) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    await page.goto("/comunicaciones?tab=history");
    const client = page.getByLabel("Número de cliente", { exact: true });
    const credit = page.getByLabel("Número de crédito", { exact: true });
    await expect(client).toHaveValue("");
    await expect(credit).toHaveValue("");
    await client.focus();
    await page.keyboard.press("Tab");
    await page.keyboard.press("Tab");
    await expect(client).toHaveValue("");
    await expect(credit).toHaveValue("");
    await page.getByLabel("Desde", { exact: true }).click();
    await expect(
        page.getByRole("button", { name: "Hoy", exact: true }),
    ).toBeVisible();
    await page.getByRole("button", { name: "Hoy", exact: true }).click();
    const expected = await page.evaluate(() => {
        const day = new Date();
        return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, "0")}-${String(day.getDate()).padStart(2, "0")}`;
    });
    await page
        .getByRole("button", { name: "Filtrar historial", exact: true })
        .click();
    await expect(page).toHaveURL(new RegExp(`from=${expected}`));
    await expect(page).not.toHaveURL(/T\d{2}%3A/);
    expect(new URL(page.url()).searchParams.get("cliente_id")).toBeNull();
    expect(new URL(page.url()).searchParams.get("credito_id")).toBeNull();
    await page.getByRole("tab", { name: "Reglas", exact: true }).click();
    await expect(page).toHaveURL(/tab=rules/);
    await page.getByRole("tab", { name: "Historial", exact: true }).click();
    await expect(page).toHaveURL(
        (url) =>
            url.searchParams.get("tab") === "history" &&
            url.searchParams.get("from") === expected,
    );
    assertConsole();
});

test("el operador prepara canales y reglas sin activar tráfico externo", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    const key = "regla-correo-" + Date.now();
    await createNotification(page, { key, channel: "email" });
    await page.getByRole("tab", { name: "Canales", exact: true }).click();
    await expect(
        page.getByRole("heading", { name: "Comunicaciones", exact: true }),
    ).toBeVisible();
    await expect(
        page.getByText(/Los envíos a clientes están desactivados/),
    ).toBeVisible();
    await page
        .getByRole("button", { name: /SMS Conexión pendiente/ })
        .click();
    await expect(
        page.getByRole("heading", { name: "SMS", exact: true }),
    ).toBeVisible();
    await expect(
        page.getByRole("list", { name: "Pasos de preparación para SMS" }),
    ).toBeVisible();
    await expect(
        page.getByText(/Desactivado en este equipo/),
    ).toBeVisible();
    await expect(
        page.getByText("Todavía no puede enviar avisos"),
    ).toHaveCount(0);
    await page.screenshot({
        path: testInfo.outputPath("canales-sms-desktop-light.png"),
        fullPage: true,
    });
    await page.evaluate(() =>
        document.documentElement.classList.add("app-dark"),
    );
    await page.screenshot({
        path: testInfo.outputPath("canales-sms-desktop-dark.png"),
        fullPage: true,
    });
    await page.evaluate(() =>
        document.documentElement.classList.remove("app-dark"),
    );
    await page
        .getByRole("button", { name: "Configurar canal", exact: true })
        .click();
    await expect(page.getByTestId("sms-environment")).toContainText(
        "fuera de esta pantalla",
    );
    await expect(page.getByTestId("sms-environment")).not.toContainText(
        /responsable|entorno/i,
    );
    await expect(page.locator("textarea")).toHaveCount(0);
    await selectPrime(page, "Aprobación de uso", "En preparación para pruebas");
    await page
        .getByRole("button", { name: "Guardar canal", exact: true })
        .click();
    await expect(
        page.getByText("Canal actualizado.", { exact: true }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", { name: "Guardar canal", exact: true }),
    ).toHaveCount(0);
    await expect(
        page
            .getByRole("list", { name: "Pasos de preparación para SMS" })
            .getByText(/En preparación para pruebas/),
    ).toBeVisible();
    await page.getByRole("tab", { name: "Reglas", exact: true }).click();
    await expect(
        page.getByRole("heading", {
            name: "Cuándo enviar un aviso",
            exact: true,
        }),
    ).toBeVisible();
    await page
        .getByRole("button", {
            name: /Preparar regla|Configurar regla/,
            exact: true,
        })
        .click();
    await selectPrime(page, "Plantilla compartida", "QA " + key + " · V1");
    const timezone = page.locator("input#rule-zone");
    await timezone.fill("");
    await timezone.pressSequentially("America/Matamoros");
    await expect(timezone).toHaveValue("America/Matamoros");
    await page
        .getByRole("button", { name: "Guardar regla", exact: true })
        .click();
    await expect(
        page.getByText("Regla y plantilla actualizadas.", { exact: true }),
    ).toBeVisible();
    await expect(
        page.getByText("Esta regla está guardada y desactivada.", {
            exact: true,
        }),
    ).toBeVisible();
    await page.reload();
    await page.getByRole("button", { name: "Configurar regla", exact: true }).click();
    await expect(timezone).toHaveValue("America/Matamoros");
    await page.getByRole("button", { name: "Cancelar", exact: true }).click();
    await expect(page.getByTestId("rule-summary")).toContainText("09:00–20:00");
    await expect(
        page.locator("#rule-event-payment_received"),
    ).toContainText("Correo: Desactivada");
    await page.getByRole("tab", { name: "Historial", exact: true }).click();
    await expect(
        page
            .getByText("Aún no hay avisos registrados en esta sucursal.")
            .filter({ visible: true }),
    ).toBeVisible();
    assertConsole();
});

test("las seis pestañas caben en móvil claro y oscuro y Pruebas SMS separa simulación y envío real", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto("/comunicaciones");
    for (const dark of [false, true]) {
        await page.evaluate(
            (value) =>
                document.documentElement.classList.toggle("app-dark", value),
            dark,
        );
        for (const name of [
            "Canales",
            "Plantillas",
            "Reglas",
            "Consentimientos",
            "Historial",
            "Pruebas",
        ]) {
            await page.getByRole("tab", { name, exact: true }).click();
            await expect(
                page.getByRole("heading", {
                    name: "Comunicaciones",
                    exact: true,
                }),
            ).toBeVisible();
            await expect
                .poll(() =>
                    page.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                )
                .toBe(true);
            await expect(
                page.getByRole("tab", { name, exact: true }),
            ).toHaveAttribute("aria-selected", "true");
        }
        await selectPrime(page, "Canal de prueba", "SMS");
        await expect(
            page.getByRole("heading", {
                name: "Prueba de envío SMS",
                exact: true,
            }),
        ).toBeVisible();
        await expect(
            page.getByRole("button", { name: "Simular envío", exact: true }),
        ).toBeVisible();
        await expect(
            page.getByRole("button", {
                name: "Enviar SMS a mi teléfono de prueba",
                exact: true,
            }),
        ).toBeDisabled();
        await expect(
            page.getByRole("button", { name: "Comprobar conexión", exact: true }),
        ).toBeDisabled();
        const path = testInfo.outputPath(
            `pruebas-mobile-${dark ? "dark" : "light"}.png`,
        );
        await page.screenshot({ path, fullPage: true });
        await testInfo.attach(`Pruebas móvil ${dark ? "oscuro" : "claro"}`, {
            path,
            contentType: "image/png",
        });
    }
    assertConsole();
});

test("el formulario de consentimientos cabe en móvil de 320 px claro y oscuro", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await page.setViewportSize({ width: 320, height: 800 });
    await login(page);
    await page.goto("/comunicaciones?tab=consents");
    for (const dark of [false, true]) {
        await page.evaluate(
            (value) =>
                document.documentElement.classList.toggle("app-dark", value),
            dark,
        );
        await expect(
            page.getByRole("tab", { name: "Consentimientos", exact: true }),
        ).toHaveAttribute("aria-selected", "true");
        await page
            .getByRole("button", { name: "Registrar consentimiento" })
            .click();
        const client = page.getByRole("combobox", {
            name: "Cliente",
            exact: true,
        });
        await expect(client).toBeVisible();
        await client.focus();
        await expect(client).toBeFocused();
        await expect
            .poll(() =>
                client.evaluate((input) => {
                    const { left, right } = input.getBoundingClientRect();
                    return (
                        left >= 0 &&
                        right <= innerWidth &&
                        document.documentElement.scrollWidth <= innerWidth
                    );
                }),
            )
            .toBe(true);
        await page.screenshot({
            path: testInfo.outputPath(
                `consentimientos-320-${dark ? "dark" : "light"}.png`,
            ),
            fullPage: true,
        });
        await page.getByRole("button", { name: "Cancelar", exact: true }).click();
    }
    assertConsole();
});

test("el stepper de canales se despliega en móvil claro y oscuro sin desbordamiento", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await page.setViewportSize({ width: 390, height: 844 });
    await login(page);
    await page.goto("/comunicaciones");
    await page.getByRole("button", { name: /SMS Conexión pendiente/ }).click();
    const toggleSteps = page.getByRole("button", { name: /Ver los 4 pasos/ });
    await expect(toggleSteps).toBeVisible();
    await toggleSteps.click();
    await expect(
        page.getByRole("list", { name: "Pasos de preparación para SMS" }),
    ).toBeVisible();
    for (const dark of [false, true]) {
        await page.evaluate(
            (value) =>
                document.documentElement.classList.toggle("app-dark", value),
            dark,
        );
        await expect
            .poll(() =>
                page.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
            )
            .toBe(true);
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({
            path: testInfo.outputPath(
                `canales-sms-mobile-${dark ? "dark" : "light"}.png`,
            ),
            fullPage: true,
        });
    }
    assertConsole();
});

test("cancelar un cambio de pestaña conserva selección y captura, también con teclado", async ({
    page,
}) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    await page.goto("/comunicaciones");
    await page
        .getByRole("button", { name: "Configurar canal", exact: true })
        .click();
    await page
        .getByLabel("Referencia de aprobación", { exact: true })
        .fill("Captura pendiente de revisión");
    page.once("dialog", (dialog) => dialog.dismiss());
    await page.getByRole("tab", { name: "Reglas", exact: true }).click();
    await expect(
        page.getByRole("tab", { name: "Canales", exact: true }),
    ).toHaveAttribute("aria-selected", "true");
    await expect(
        page.getByLabel("Referencia de aprobación", { exact: true }),
    ).toHaveValue("Captura pendiente de revisión");
    await page.getByRole("tab", { name: "Canales", exact: true }).focus();
    await page.keyboard.press("ArrowRight");
    await expect(
        page.getByRole("tab", { name: "Plantillas", exact: true }),
    ).toBeFocused();
    page.once("dialog", (dialog) => dialog.accept());
    await page.keyboard.press("Enter");
    await expect(page).toHaveURL(/\/comunicaciones\/notificaciones$/);
    await expect(
        page.getByRole("tab", { name: "Plantillas", exact: true }),
    ).toHaveAttribute("aria-selected", "true");
    assertConsole();
});

test("cada lector descubre solo sus secciones sin controles de escritura", async ({
    page,
    browser,
}) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page, {
        email: "plantillas.lectura@example.test",
        password: "password",
    });
    await expect(
        page
            .locator(".layout-sidebar")
            .getByRole("link", { name: "Comunicaciones", exact: true }),
    ).toHaveCount(1);
    await page
        .locator(".layout-sidebar")
        .getByRole("link", { name: "Comunicaciones", exact: true })
        .click();
    await expect(page).toHaveURL(/\/comunicaciones\/notificaciones$/);
    const sections = page.getByRole("tablist", {
        name: "Secciones de comunicaciones",
    });
    await expect(sections.getByRole("tab")).toHaveCount(1);
    await expect(
        sections.getByRole("tab", { name: "Plantillas", exact: true }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", { name: "Nueva plantilla", exact: true }),
    ).toHaveCount(0);
    assertConsole();

    const baseURL = new URL(page.url()).origin;
    const readerPage = await browser.newPage({ baseURL });
    try {
        const assertReaderConsole = await failOnConsoleErrors(readerPage);
        await login(readerPage, {
            email: "comunicaciones.lectura@example.test",
            password: "password",
        });
        await readerPage.goto("/comunicaciones");
        await expect(
            readerPage.getByRole("tab", { name: "Plantillas", exact: true }),
        ).toHaveCount(0);
        await expect(
            readerPage.getByRole("button", { name: "Configurar canal", exact: true }),
        ).toHaveCount(0);
        await readerPage
            .getByRole("tab", { name: "Reglas", exact: true })
            .click();
        await expect(
            readerPage.getByRole("button", {
                name: /Preparar regla|Configurar regla|Activar regla|Desactivar regla/,
            }),
        ).toHaveCount(0);
        await readerPage.getByRole("tab", { name: "Pruebas", exact: true }).click();
        await expect(
            readerPage.getByRole("button", { name: /Enviar|Simular/ }),
        ).toHaveCount(0);
        assertReaderConsole();
    } finally {
        await readerPage.close();
    }
});

test("el operador simula un SMS desde Pruebas sin habilitar envío real ni reglas automáticas", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    await page.goto("/comunicaciones?tab=tests&channel=sms");
    await expect(
        page.getByRole("heading", { name: "Prueba de envío SMS", exact: true }),
    ).toBeVisible();

    const simulateBtn = page.getByRole("button", {
        name: "Simular envío",
        exact: true,
    });
    if (await simulateBtn.isDisabled()) {
        await page
            .getByRole("button", { name: "Ir a Canales", exact: true })
            .click();
        await expect(
            page.getByRole("heading", { name: "SMS", exact: true }),
        ).toBeVisible();
        await page
            .getByRole("button", { name: "Configurar canal", exact: true })
            .click();
        await selectPrime(
            page,
            "Aprobación de uso",
            "En preparación para pruebas",
        );
        await page
            .getByRole("button", { name: "Guardar canal", exact: true })
            .click();
        await expect(
            page.getByText("Canal actualizado.", { exact: true }),
        ).toBeVisible();
        await page.goto("/comunicaciones?tab=tests&channel=sms");
    }

    await expect(
        page.getByText(
            "Kronik: mensaje de prueba SMS. No contiene datos de clientes.",
        ),
    ).toBeVisible();
    await expect(
        page.getByText("1 segmento estimado (máximo 2)"),
    ).toBeVisible();
    await expect(
        page.getByRole("button", {
            name: "Enviar SMS a mi teléfono de prueba",
            exact: true,
        }),
    ).toBeDisabled();
    await expect(
        page.getByText(
            "Las pruebas reales de SMS están desactivadas en el sistema.",
        ),
    ).toBeVisible();

    await simulateBtn.click();
    const resultCard = page.getByTestId("sms-test-result");
    await expect(resultCard).toBeVisible();
    await expect(resultCard).toContainText("Simulación completada");
    await expect(resultCard).toContainText("Referencia:");
    await expect(resultCard).toContainText(
        "sin contactar al proveedor ni consumir saldo",
    );

    for (const dark of [false, true]) {
        await page.evaluate(
            (value) => {
                document.documentElement.classList.toggle("app-dark", value);
                window.scrollTo(0, 0);
            },
            dark,
        );
        await page.screenshot({
            path: testInfo.outputPath(
                `pruebas-sms-desktop-${dark ? "dark" : "light"}.png`,
            ),
            fullPage: true,
        });
    }
    await page.evaluate(() =>
        document.documentElement.classList.remove("app-dark"),
    );
    assertConsole();
});

test("Canales Correo reemplaza remitente libre por nombre visible y correo para respuestas sin jerga técnica", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    await page.goto("/comunicaciones?tab=channels&channel=email");

    await expect(
        page.getByRole("heading", { name: "Correo", exact: true }),
    ).toBeVisible();
    await expect(page.getByText("Correo remitente", { exact: true })).toHaveCount(0);
    await expect(
        page.getByRole("list", { name: "Pasos de preparación para Correo" }),
    ).toBeVisible();

    await page
        .getByRole("button", { name: "Configurar canal", exact: true })
        .click();

    await expect(page.getByTestId("email-environment")).toContainText(
        "fuera de esta pantalla",
    );
    await expect(page.getByTestId("email-environment")).not.toContainText(
        /SMTP|MAIL_FROM|responsable|entorno|técnic/i,
    );

    const fromName = page.getByLabel("Nombre visible del remitente", {
        exact: true,
    });
    const replyTo = page.getByLabel("Correo para respuestas", { exact: true });
    await expect(fromName).toBeVisible();
    await expect(replyTo).toBeVisible();

    await replyTo.fill("correo-invalido");
    await selectPrime(page, "Aprobación de uso", "En preparación para pruebas");
    await page
        .getByRole("button", { name: "Guardar canal", exact: true })
        .click();
    await expect(
        page
            .getByText(
                "Indica un correo para respuestas válido o deja el campo vacío.",
            )
            .first(),
    ).toBeVisible();

    await fromName.fill("Financiera Aurora");
    await replyTo.fill("atencion.aurora@gmail.com");
    await page
        .getByRole("button", { name: "Guardar canal", exact: true })
        .click();
    await expect(
        page.getByText("Canal actualizado.", { exact: true }),
    ).toBeVisible();

    await page.reload();
    await page
        .getByRole("button", { name: "Configurar canal", exact: true })
        .click();
    await expect(fromName).toHaveValue("Financiera Aurora");
    await expect(replyTo).toHaveValue("atencion.aurora@gmail.com");

    for (const dark of [false, true]) {
        await page.evaluate(
            (value) => {
                document.documentElement.classList.toggle("app-dark", value);
                window.scrollTo(0, 0);
            },
            dark,
        );
        await expect
            .poll(() =>
                page.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
            )
            .toBe(true);
        await page.screenshot({
            path: testInfo.outputPath(
                `canales-correo-desktop-${dark ? "dark" : "light"}.png`,
            ),
            fullPage: true,
        });
    }
    await page.evaluate(() =>
        document.documentElement.classList.remove("app-dark"),
    );

    await page.setViewportSize({ width: 390, height: 844 });
    await expect
        .poll(() =>
            page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        )
        .toBe(true);
    assertConsole();
});

test("Plantillas muestra Correos del sistema en solo lectura con vista HTML y texto plano en escritorio y móvil", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page, {
        sandboxedHtml: true,
    });
    await login(page);
    await page.goto("/comunicaciones/notificaciones");

    await page
        .getByRole("button", { name: "Correos del sistema", exact: true })
        .click();

    await expect(
        page.getByRole("heading", { name: "Correos del sistema", exact: true }),
    ).toBeVisible();
    await expect(
        page.getByRole("button", { name: "Nueva plantilla", exact: true }),
    ).toHaveCount(0);
    await expect(
        page.getByText("Solo lectura · Correo del sistema", { exact: true }),
    ).toBeVisible();
    await expect(page.getByTestId("system-mail-html-iframe")).toBeVisible();

    await page
        .getByRole("button", { name: "Texto plano", exact: true })
        .click();
    await expect(page.getByTestId("system-mail-text-preview")).toContainText(
        "Andrea Martínez",
    );
    await expect(page.getByTestId("system-mail-text-preview")).toContainText(
        "preview.example.invalid",
    );

    await page
        .getByRole("button", { name: /Recuperación de contraseña/ })
        .click();
    await expect(
        page.getByRole("heading", {
            name: "Recuperación de contraseña",
            exact: true,
        }),
    ).toBeVisible();
    await expect(page.getByTestId("system-mail-html-iframe")).toBeVisible();

    for (const dark of [false, true]) {
        await page.evaluate(
            (value) => {
                document.documentElement.classList.toggle("app-dark", value);
                window.scrollTo(0, 0);
            },
            dark,
        );
        await expect
            .poll(() =>
                page.evaluate(
                    () => document.documentElement.scrollWidth <= innerWidth,
                ),
            )
            .toBe(true);
        await page.screenshot({
            path: testInfo.outputPath(
                `correos-sistema-desktop-${dark ? "dark" : "light"}.png`,
            ),
            fullPage: true,
        });
    }
    await page.evaluate(() =>
        document.documentElement.classList.remove("app-dark"),
    );

    await page.setViewportSize({ width: 390, height: 844 });
    await expect
        .poll(() =>
            page.evaluate(
                () => document.documentElement.scrollWidth <= innerWidth,
            ),
        )
        .toBe(true);
    assertConsole();
});

test("Pruebas muestra vista previa por canal y permite elegir plantilla activa con datos de ejemplo o marcadores", async ({
    page,
}) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);

    // 1. Crear y activar una plantilla SMS para probar el selector en Pruebas
    await page.goto("/comunicaciones/notificaciones");
    await page
        .getByRole("button", { name: "Nueva plantilla", exact: true })
        .click();
    await page.getByLabel("Nombre", { exact: true }).fill("Pago SMS E2E");
    await page
        .getByLabel("Clave", { exact: true })
        .fill(`pago-sms-e2e-${Date.now()}`);
    await page
        .getByLabel("Contenido", { exact: true })
        .fill("Hola {nombre}, confirmamos tu pago del {fecha_pago}.");
    await page
        .getByLabel("Resumen de cambios", { exact: true })
        .fill("Prueba E2E");
    await page
        .getByRole("button", { name: "Guardar borrador", exact: true })
        .click();
    await expect(
        page.getByRole("heading", {
            name: "Consultar versión 1 · Borrador",
            exact: true,
        }),
    ).toBeVisible();
    await page
        .getByRole("button", { name: "Activar versión", exact: true })
        .click();
    await page
        .getByRole("button", { name: "Confirmar", exact: true })
        .click();
    await expect(
        page.getByRole("heading", {
            name: "Consultar versión 1 · Activa",
            exact: true,
        }),
    ).toBeVisible();

    // 2. Verificar vista previa de Correo y cambio a plantilla SMS (datos de ejemplo y marcadores)
    await page.goto("/comunicaciones?tab=tests&channel=email");
    await expect(page.getByTestId("test-preview-card")).toContainText(
        "Correo de prueba de Kronik",
    );

    await page.goto("/comunicaciones?tab=tests&channel=sms");
    await expect(page.getByTestId("test-preview-card")).toContainText(
        "Kronik: mensaje de prueba SMS. No contiene datos de clientes.",
    );

    await selectPrime(page, "Tipo de contenido", "Plantilla activa");
    await selectPrime(page, "Plantilla activa", "Pago SMS E2E · V1");
    await expect(page.getByTestId("test-preview-text")).toContainText(
        "Hola María, confirmamos tu pago del 30/11/2026.",
    );

    await selectPrime(page, "Campos de ejemplo", "Marcadores sin sustituir");
    await expect(page.getByTestId("test-preview-text")).toContainText(
        "Hola {nombre}, confirmamos tu pago del {fecha_pago}.",
    );

    assertConsole();
});

test("Reglas agrupa los 4 eventos con sub-pestañas por canal, teclado, protección de captura y responsividad 320–390 px claro/oscuro", async ({
    page,
}, testInfo) => {
    const assertConsole = await failOnConsoleErrors(page);
    await login(page);
    await page.goto("/comunicaciones?tab=rules");

    // 1. Vista agrupada con los 4 eventos y sus 3 canales de un vistazo
    await expect(
        page.getByRole("list", { name: "Eventos de comunicación" }),
    ).toBeVisible();
    for (const id of [
        "#rule-event-payment_received",
        "#rule-event-upcoming_due",
        "#rule-event-credit_disbursed",
        "#rule-event-credit_settled",
    ]) {
        await expect(page.locator(id)).toBeVisible();
    }

    // 2. Elegir Crédito desembolsado y navegar sub-pestañas Correo | SMS | WhatsApp con teclado
    await page.locator("#rule-event-credit_disbursed").click();
    await expect(
        page.getByRole("heading", { name: "Crédito desembolsado", exact: true }),
    ).toBeVisible();

    const emailTab = page.locator("#rule-channel-tab-email");
    const smsTab = page.locator("#rule-channel-tab-sms");
    const waTab = page.locator("#rule-channel-tab-whatsapp");
    await expect(emailTab).toHaveAttribute("aria-selected", "true");
    await emailTab.focus();
    await page.keyboard.press("ArrowRight");
    await expect(smsTab).toBeFocused();
    await page.keyboard.press("ArrowRight");
    await expect(waTab).toBeFocused();
    await page.keyboard.press("Enter");
    await expect(waTab).toHaveAttribute("aria-selected", "true");

    // 3. Preparar regla WhatsApp en Crédito desembolsado, alternar Editor | Vista previa y probar guarda de descarte
    await page
        .getByRole("button", { name: /Preparar regla|Configurar regla/ })
        .click();
    const waBody = page.getByLabel("Contenido", { exact: true });
    await waBody.fill(
        "Hola {nombre}, desembolso de {monto} el {fecha_desembolso} ({folio_credito}).",
    );
    await page.locator("#rule-meta-tab-preview").click();
    await expect(page.getByTestId("rule-meta-preview")).toContainText(
        "Hola María, desembolso de $1,500.00 el 30/11/2026 (CR-2026-0001).",
    );

    // Cancelar cambio de evento conserva edición y devuelve foco
    page.once("dialog", (dialog) => dialog.dismiss());
    await page.locator("#rule-event-credit_settled").click();
    await expect(
        page.locator("#rule-event-credit_disbursed"),
    ).toHaveAttribute("aria-pressed", "true");
    await page.locator("#rule-meta-tab-editor").click();
    await expect(waBody).toHaveValue(
        "Hola {nombre}, desembolso de {monto} el {fecha_desembolso} ({folio_credito}).",
    );

    // Aceptar cambio a Crédito liquidado limpia edición
    page.once("dialog", (dialog) => dialog.accept());
    await page.locator("#rule-event-credit_settled").click();
    await expect(
        page.getByRole("heading", { name: "Crédito liquidado", exact: true }),
    ).toBeVisible();

    // 4. Comprobar escritorio, 390 px y 320 px en claro y oscuro sin desbordamiento horizontal
    for (const [label, size] of [
        ["desktop", { width: 1280, height: 900 }],
        ["390", { width: 390, height: 844 }],
        ["320", { width: 320, height: 800 }],
    ]) {
        await page.setViewportSize(size);
        for (const dark of [false, true]) {
            await page.evaluate((value) => {
                document.documentElement.classList.toggle("app-dark", value);
                window.scrollTo(0, 0);
            }, dark);
            await expect
                .poll(() =>
                    page.evaluate(
                        () =>
                            document.documentElement.scrollWidth <= innerWidth,
                    ),
                )
                .toBe(true);
            if (label !== "390") {
                await page.screenshot({
                    path: testInfo.outputPath(
                        `reglas-multicanal-${label}-${dark ? "dark" : "light"}.png`,
                    ),
                    fullPage: true,
                });
            }
        }
    }
    await page.evaluate(() =>
        document.documentElement.classList.remove("app-dark"),
    );
    assertConsole();
});
