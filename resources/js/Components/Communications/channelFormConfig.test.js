import { describe, expect, it } from "vitest";
import {
    buildChannelFormDefaults,
    buildChannelSubmitPayload,
    canCheckChannelConnection,
    canEnableChannel,
    isEmailTestReady,
} from "./channelFormConfig";

describe("channelFormConfig", () => {
    it("inicializa valores por defecto sin inventar nombre ni reply_to en registros vacíos", () => {
        expect(buildChannelFormDefaults("email", null)).toEqual({
            channel: "email",
            sender: "",
            from_name: "",
            reply_to: "",
            secret: "",
            eligibility: "unverified",
            eligibility_reference: "",
        });

        expect(
            buildChannelFormDefaults("email", {
                from_name: "Financiera Aurora",
                reply_to: "respuestas@gmail.com",
                eligibility: "approved",
                eligibility_reference: "ACTA-1",
            }),
        ).toEqual({
            channel: "email",
            sender: "",
            from_name: "Financiera Aurora",
            reply_to: "respuestas@gmail.com",
            secret: "",
            eligibility: "approved",
            eligibility_reference: "ACTA-1",
        });

        expect(
            buildChannelFormDefaults("whatsapp", {
                sender: "123456",
                from_name: "Ignorar",
                reply_to: "ignorar@example.test",
                eligibility: "testing",
            }),
        ).toEqual({
            channel: "whatsapp",
            sender: "123456",
            from_name: "",
            reply_to: "",
            secret: "",
            eligibility: "testing",
            eligibility_reference: "",
        });
    });

    it("arma el payload mínimo por canal sin enviar sender ni secret en correo ni SMS", () => {
        const raw = {
            channel: "email",
            sender: "prohibido@example.test",
            secret: "secreto",
            from_name: "Financiera Aurora",
            reply_to: "atencion@gmail.com",
            eligibility: "approved",
            eligibility_reference: "REF-1",
        };

        expect(buildChannelSubmitPayload("email", raw)).toEqual({
            channel: "email",
            from_name: "Financiera Aurora",
            reply_to: "atencion@gmail.com",
            eligibility: "approved",
            eligibility_reference: "REF-1",
        });

        expect(
            buildChannelSubmitPayload("sms", { ...raw, channel: "sms" }),
        ).toEqual({
            channel: "sms",
            eligibility: "approved",
            eligibility_reference: "REF-1",
        });

        expect(
            buildChannelSubmitPayload("whatsapp", {
                ...raw,
                channel: "whatsapp",
            }),
        ).toEqual({
            channel: "whatsapp",
            sender: "prohibido@example.test",
            secret: "secreto",
            eligibility: "approved",
            eligibility_reference: "REF-1",
        });
    });

    it("evalúa activación, comprobación de conexión y disponibilidad de prueba de correo con una sola regla", () => {
        expect(
            canEnableChannel(
                { configured: true, approved: true, team_enabled: false },
                { id: 1 },
            ),
        ).toBe(true);
        expect(
            canEnableChannel(
                { configured: false, approved: true, team_enabled: false },
                { id: 1 },
            ),
        ).toBe(false);

        expect(canCheckChannelConnection("email", { has_secret: true })).toBe(
            false,
        );
        expect(
            canCheckChannelConnection("sms", {
                has_secret: true,
                provider: "labsmobile",
            }),
        ).toBe(true);
        expect(
            canCheckChannelConnection("sms", {
                has_secret: true,
                provider: "infobip",
            }),
        ).toBe(false);
        expect(
            canCheckChannelConnection("whatsapp", { has_secret: true }),
        ).toBe(true);

        expect(
            isEmailTestReady({
                controlledTestsEnabled: true,
                testRecipient: "qa@example.test",
                channelRecord: { enabled: true, eligibility: "approved" },
                channelState: { configured: true },
            }),
        ).toBe(true);
        expect(
            isEmailTestReady({
                controlledTestsEnabled: true,
                testRecipient: "qa@example.test",
                channelRecord: { enabled: false, eligibility: "testing" },
                channelState: { configured: true },
            }),
        ).toBe(true);
        expect(
            isEmailTestReady({
                controlledTestsEnabled: true,
                testRecipient: "qa@example.test",
                channelRecord: { enabled: true, eligibility: "approved" },
                channelState: { configured: false },
            }),
        ).toBe(false);
        expect(
            isEmailTestReady({
                emailTest: { can_send: false },
                controlledTestsEnabled: true,
                testRecipient: "qa@example.test",
                channelRecord: { enabled: true, eligibility: "approved" },
                channelState: { configured: true },
            }),
        ).toBe(false);
    });
});
