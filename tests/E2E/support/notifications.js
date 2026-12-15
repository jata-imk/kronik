import { expect } from "@playwright/test";
import { confirmPrime, selectPrime } from "./prime-select.js";
export async function createNotification(
    page,
    {
        key,
        channel = "sms",
        event = "payment_received",
        format = "text",
        body = "Hola {nombre}, registramos tu pago.",
    },
) {
    await page.goto("/comunicaciones/notificaciones");
    await page
        .getByRole("button", { name: "Nueva plantilla", exact: true })
        .click();
    await page.getByLabel("Nombre", { exact: true }).fill("QA " + key);
    await page.getByLabel("Clave", { exact: true }).fill(key);
    await selectPrime(
        page,
        "Canal de la plantilla",
        channel === "email" ? "Correo" : "SMS",
    );
    await selectPrime(
        page,
        "Evento de la plantilla",
        event === "payment_received" ? "Pago recibido" : "Próximo vencimiento",
    );
    if (channel === "email") {
        await page
            .getByLabel("Asunto", { exact: true })
            .fill("Aviso para {nombre}");
        await selectPrime(
            page,
            "Formato",
            format === "html" ? "HTML" : "Texto plano",
        );
    }
    if (format === "html") await page.locator(".ql-editor").fill(body);
    else await page.getByLabel("Contenido", { exact: true }).fill(body);
    await Promise.all([
        page.waitForResponse(
            (response) =>
                response.request().method() === "GET" &&
                response
                    .url()
                    .includes("/comunicaciones/notificaciones?plantilla_id=") &&
                response.ok(),
            { timeout: 45_000 },
        ),
        page
            .getByRole("button", { name: "Guardar borrador", exact: true })
            .click(),
    ]);
    await expect(
        page.getByRole("heading", { name: /Consultar versión 1/ }),
    ).toBeVisible();
    await page
        .getByRole("button", { name: "Activar versión", exact: true })
        .click();
    await confirmPrime(page, "Activar versión");
    await expect(
        page.getByRole("heading", { name: /Consultar versión 1 · Activa/ }),
    ).toBeVisible();
}
