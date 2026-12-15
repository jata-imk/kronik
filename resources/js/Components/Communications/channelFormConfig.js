export function buildChannelFormDefaults(channel, record = null) {
    return {
        channel,
        sender: channel === "whatsapp" ? record?.sender || "" : "",
        from_name: channel === "email" ? record?.from_name || "" : "",
        reply_to: channel === "email" ? record?.reply_to || "" : "",
        secret: "",
        eligibility: record?.eligibility || "unverified",
        eligibility_reference: record?.eligibility_reference || "",
    };
}

export function buildChannelSubmitPayload(channel, data) {
    const base = {
        channel: data.channel,
        eligibility: data.eligibility,
        eligibility_reference: data.eligibility_reference,
    };

    if (channel === "email") {
        return {
            ...base,
            from_name: data.from_name,
            reply_to: data.reply_to,
        };
    }

    if (channel === "sms") {
        return base;
    }

    return {
        ...base,
        sender: data.sender,
        secret: data.secret,
    };
}

export function canEnableChannel(state, record) {
    return (
        !!state &&
        !state.team_enabled &&
        !!state.approved &&
        !!record &&
        !!state.configured
    );
}

export function canCheckChannelConnection(channel, record) {
    return (
        channel !== "email" &&
        !!record?.has_secret &&
        (channel !== "sms" || record?.provider === "labsmobile")
    );
}

export function isEmailTestReady({
    controlledTestsEnabled = false,
    testRecipient = null,
    channelRecord = null,
    channelState = null,
    emailTest = null,
}) {
    if (emailTest && typeof emailTest.can_send === "boolean") {
        return emailTest.can_send;
    }

    return (
        !!controlledTestsEnabled &&
        !!testRecipient &&
        !!channelState?.configured &&
        ["testing", "approved"].includes(channelRecord?.eligibility)
    );
}
