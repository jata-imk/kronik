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

    it("expone los 4 eventos y aplica variables uniformes en Correo, SMS y WhatsApp con consumo aproximado", () => {
        expect(DEFAULT_EVENTS.map((item) => item.value)).toEqual([
            "payment_received",
            "upcoming_due",
            "credit_disbursed",
            "credit_settled",
        ]);

        for (const channel of ["email", "sms", "whatsapp"]) {
            expect(
                findEventVariables(
                    DEFAULT_EVENTS,
                    "payment_received",
                    channel,
                ).map((item) => item.clave),
            ).toEqual(["nombre", "fecha_pago", "folio_credito", "monto"]);
            expect(
                findEventVariables(
                    DEFAULT_EVENTS,
                    "credit_disbursed",
                    channel,
                ).map((item) => item.clave),
            ).toEqual(["nombre", "fecha_desembolso", "folio_credito", "monto"]);
            expect(
                findEventVariables(
                    DEFAULT_EVENTS,
                    "credit_settled",
                    channel,
                ).map((item) => item.clave),
            ).toEqual([
                "nombre",
                "fecha_liquidacion",
                "folio_credito",
                "monto",
            ]);
            expect(
                findEventVariables(DEFAULT_EVENTS, "upcoming_due", channel).map(
                    (item) => item.clave,
                ),
            ).toEqual(["nombre", "fecha_vencimiento", "folio_credito"]);
        }

        const amountMeta = findEventVariables(
            DEFAULT_EVENTS,
            "credit_disbursed",
            "sms",
        ).find((item) => item.clave === "monto");
        expect(amountMeta?.consumo_aproximado).toBe("~8–14 caracteres");

        expect(
            formatVariableTokens(
                findEventVariables(
                    DEFAULT_EVENTS,
                    "payment_received",
                    "whatsapp",
                ),
            ),
        ).toBe("{nombre}, {fecha_pago}, {folio_credito} y {monto}");
    });
});
