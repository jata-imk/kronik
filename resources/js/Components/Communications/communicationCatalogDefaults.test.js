import { describe, expect, it } from "vitest";
import {
    DEFAULT_CHANNELS,
    DEFAULT_EVENTS,
    DEFAULT_PURPOSES,
    findEventVariables,
    formatVariableTokens,
    labelFromCatalog,
    resolveCatalogList,
} from "./communicationCatalogDefaults";

describe("communicationCatalogDefaults", () => {
    it("expone las 4 finalidades de consentimiento y los 3 canales con respaldo", () => {
        expect(DEFAULT_CHANNELS.map((item) => item.value)).toEqual([
            "email",
            "sms",
            "whatsapp",
        ]);
        expect(DEFAULT_PURPOSES.map((item) => item.value)).toEqual([
            "operational",
            "preventive",
            "security",
            "service_updates",
        ]);
        expect(resolveCatalogList([], DEFAULT_PURPOSES)).toEqual(
            DEFAULT_PURPOSES,
        );
        expect(labelFromCatalog(DEFAULT_PURPOSES, "service_updates")).toBe(
            "Novedades del servicio",
        );
    });

    it("aplica la política de variables por (evento, canal) restringiendo monto solo a Correo en pago recibido", () => {
        const paymentEmail = findEventVariables(
            DEFAULT_EVENTS,
            "payment_received",
            "email",
        ).map((item) => item.clave);
        const paymentSms = findEventVariables(
            DEFAULT_EVENTS,
            "payment_received",
            "sms",
        ).map((item) => item.clave);
        const paymentWhatsapp = findEventVariables(
            DEFAULT_EVENTS,
            "payment_received",
            "whatsapp",
        ).map((item) => item.clave);
        const dueEmail = findEventVariables(
            DEFAULT_EVENTS,
            "upcoming_due",
            "email",
        ).map((item) => item.clave);

        expect(paymentEmail).toEqual([
            "nombre",
            "fecha_pago",
            "folio_credito",
            "monto",
        ]);
        expect(paymentSms).toEqual(["nombre", "fecha_pago", "folio_credito"]);
        expect(paymentWhatsapp).toEqual([
            "nombre",
            "fecha_pago",
            "folio_credito",
        ]);
        expect(dueEmail).toEqual([
            "nombre",
            "fecha_vencimiento",
            "folio_credito",
        ]);
        expect(
            formatVariableTokens(
                findEventVariables(
                    DEFAULT_EVENTS,
                    "payment_received",
                    "whatsapp",
                ),
            ),
        ).toBe("{nombre}, {fecha_pago} y {folio_credito}");
    });
});
