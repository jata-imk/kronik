const SHARED_NAME_VARIABLE = {
    clave: "nombre",
    nombre: "Primer nombre",
    origen: "Cliente titular",
    formato: "Texto",
    requerida: true,
    ejemplo: "María",
    consumo_aproximado: "~6–15 caracteres",
};

const CREDIT_FOLIO_VARIABLE = {
    clave: "folio_credito",
    nombre: "Folio del crédito",
    origen: "Crédito",
    formato: "Texto",
    requerida: true,
    ejemplo: "CR-2026-0001",
    consumo_aproximado: "~12–16 caracteres",
};

const PAYMENT_DATE_VARIABLE = {
    clave: "fecha_pago",
    nombre: "Fecha del pago",
    origen: "Pago registrado",
    formato: "dd/mm/aaaa",
    requerida: true,
    ejemplo: "30/11/2026",
    consumo_aproximado: "10 caracteres",
};

const DUE_DATE_VARIABLE = {
    clave: "fecha_vencimiento",
    nombre: "Fecha de vencimiento",
    origen: "Calendario del crédito",
    formato: "dd/mm/aaaa",
    requerida: true,
    ejemplo: "30/11/2026",
    consumo_aproximado: "10 caracteres",
};

const DISBURSEMENT_DATE_VARIABLE = {
    clave: "fecha_desembolso",
    nombre: "Fecha de desembolso",
    origen: "Desembolso confirmado",
    formato: "dd/mm/aaaa",
    requerida: true,
    ejemplo: "30/11/2026",
    consumo_aproximado: "10 caracteres",
};

const SETTLEMENT_DATE_VARIABLE = {
    clave: "fecha_liquidacion",
    nombre: "Fecha de liquidación",
    origen: "Liquidación confirmada",
    formato: "dd/mm/aaaa",
    requerida: true,
    ejemplo: "30/11/2026",
    consumo_aproximado: "10 caracteres",
};

const AMOUNT_VARIABLE = {
    clave: "monto",
    nombre: "Monto de la operación",
    origen: "Operación confirmada",
    formato: "Moneda",
    requerida: true,
    ejemplo: "$1,500.00",
    consumo_aproximado: "~8–14 caracteres",
};

const PAYMENT_VARIABLES = [
    SHARED_NAME_VARIABLE,
    PAYMENT_DATE_VARIABLE,
    CREDIT_FOLIO_VARIABLE,
    AMOUNT_VARIABLE,
];

const DUE_VARIABLES = [
    SHARED_NAME_VARIABLE,
    DUE_DATE_VARIABLE,
    CREDIT_FOLIO_VARIABLE,
];

const DISBURSEMENT_VARIABLES = [
    SHARED_NAME_VARIABLE,
    DISBURSEMENT_DATE_VARIABLE,
    CREDIT_FOLIO_VARIABLE,
    AMOUNT_VARIABLE,
];

const SETTLEMENT_VARIABLES = [
    SHARED_NAME_VARIABLE,
    SETTLEMENT_DATE_VARIABLE,
    CREDIT_FOLIO_VARIABLE,
    AMOUNT_VARIABLE,
];

export const DEFAULT_CHANNELS = [
    {
        value: "email",
        label: "Correo",
        description: "Avisos de pago y recordatorios por correo.",
        icon: "pi-envelope",
        uses_global_templates: true,
        supports_connection_check: false,
    },
    {
        value: "sms",
        label: "SMS",
        description: "Mensajes breves al teléfono autorizado del cliente.",
        icon: "pi-mobile",
        uses_global_templates: true,
        supports_connection_check: true,
    },
    {
        value: "whatsapp",
        label: "WhatsApp",
        description: "Avisos con plantillas aprobadas de WhatsApp.",
        icon: "pi-whatsapp",
        uses_global_templates: false,
        supports_connection_check: true,
    },
];

export const DEFAULT_TEMPLATE_CHANNELS = DEFAULT_CHANNELS.filter(
    (item) => item.uses_global_templates,
);

export const DEFAULT_PURPOSES = [
    {
        value: "operational",
        label: "Avisos de operación y pagos",
        description:
            "Confirmaciones de pagos y movimientos importantes de tus créditos.",
    },
    {
        value: "preventive",
        label: "Recordatorios de vencimiento",
        description: "Avisos anticipados antes de tu próxima fecha de pago.",
    },
    {
        value: "security",
        label: "Alertas de seguridad",
        description:
            "Avisos importantes sobre cambios o accesos relacionados con tu cuenta.",
    },
    {
        value: "service_updates",
        label: "Novedades del servicio",
        description:
            "Información opcional sobre mejoras, beneficios o comunicados del servicio.",
    },
];

export const DEFAULT_EVENTS = [
    {
        value: "payment_received",
        label: "Pago recibido",
        description:
            "Confirmación enviada al cliente cuando se registra un pago en su crédito.",
        purpose: "operational",
        purpose_label: "Avisos de operación y pagos",
        supports_lead_days: false,
        is_transactional: true,
        trigger_summary: "Al registrar el pago.",
        default_subject: "Pago recibido",
        default_body: "Hola {nombre}, registramos tu pago.",
        variables_by_channel: {
            email: PAYMENT_VARIABLES,
            sms: PAYMENT_VARIABLES,
            whatsapp: PAYMENT_VARIABLES,
        },
    },
    {
        value: "upcoming_due",
        label: "Próximo vencimiento",
        description:
            "Recordatorio enviado con anticipación antes de la fecha programada de pago.",
        purpose: "preventive",
        purpose_label: "Recordatorios de vencimiento",
        supports_lead_days: true,
        is_transactional: false,
        trigger_summary: "Antes del vencimiento contractual.",
        default_subject: "Recordatorio de vencimiento",
        default_body:
            "Hola {nombre}, tu próximo vencimiento es el {fecha_vencimiento}.",
        variables_by_channel: {
            email: DUE_VARIABLES,
            sms: DUE_VARIABLES,
            whatsapp: DUE_VARIABLES,
        },
    },
    {
        value: "credit_disbursed",
        label: "Crédito desembolsado",
        description:
            "Confirmación enviada al cliente cuando se confirma el desembolso de su crédito.",
        purpose: "operational",
        purpose_label: "Avisos de operación y pagos",
        supports_lead_days: false,
        is_transactional: true,
        trigger_summary: "Al confirmar el desembolso.",
        default_subject: "Crédito desembolsado",
        default_body:
            "Hola {nombre}, confirmamos el desembolso de tu crédito {folio_credito} el {fecha_desembolso}.",
        variables_by_channel: {
            email: DISBURSEMENT_VARIABLES,
            sms: DISBURSEMENT_VARIABLES,
            whatsapp: DISBURSEMENT_VARIABLES,
        },
    },
    {
        value: "credit_settled",
        label: "Crédito liquidado",
        description:
            "Confirmación enviada al cliente cuando su crédito queda liquidado y cerrado.",
        purpose: "operational",
        purpose_label: "Avisos de operación y pagos",
        supports_lead_days: false,
        is_transactional: true,
        trigger_summary: "Al confirmar la liquidación del crédito.",
        default_subject: "Crédito liquidado",
        default_body:
            "Hola {nombre}, confirmamos que tu crédito {folio_credito} quedó liquidado el {fecha_liquidacion}.",
        variables_by_channel: {
            email: SETTLEMENT_VARIABLES,
            sms: SETTLEMENT_VARIABLES,
            whatsapp: SETTLEMENT_VARIABLES,
        },
    },
];

export function resolveCatalogList(list, fallback) {
    return Array.isArray(list) && list.length ? list : fallback;
}

export function findCatalogItem(list, value) {
    return (list || []).find((item) => item.value === value) ?? null;
}

export function labelFromCatalog(list, value, fallback = "Dato no disponible") {
    return findCatalogItem(list, value)?.label || fallback;
}

export function findEventVariables(events, eventType, channel) {
    return (
        findCatalogItem(events, eventType)?.variables_by_channel?.[channel] ??
        []
    );
}

export function formatVariableTokens(variables) {
    const tokens = (variables || []).map((item) => `{${item.clave}}`);
    if (tokens.length <= 1) return tokens[0] || "";
    if (tokens.length === 2) return `${tokens[0]} y ${tokens[1]}`;
    return `${tokens.slice(0, -1).join(", ")} y ${tokens.at(-1)}`;
}
