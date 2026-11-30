export const ESTADOS_CONSULTA = {
    preparada: { etiqueta: "Preparada", severidad: "info", icono: "pi pi-clock" },
    enviando: { etiqueta: "En proceso", severidad: "info", icono: "pi pi-spin pi-spinner" },
    incierta: { etiqueta: "Resultado incierto", severidad: "warn", icono: "pi pi-question-circle" },
    completada: { etiqueta: "Completada", severidad: "success", icono: "pi pi-check-circle" },
    cancelada: { etiqueta: "Cancelada", severidad: "danger", icono: "pi pi-times-circle" },
    conciliada_sin_resultado: { etiqueta: "Conciliada sin resultado", severidad: "secondary", icono: "pi pi-info-circle" },
    respuesta_tardia: { etiqueta: "Respuesta tardía conservada", severidad: "warn", icono: "pi pi-history" },
    success: { etiqueta: "Resultado registrado", severidad: "success", icono: "pi pi-check-circle" },
    pending: { etiqueta: "Pendiente", severidad: "info", icono: "pi pi-clock" },
    error: { etiqueta: "Error", severidad: "danger", icono: "pi pi-exclamation-triangle" },
};

export const ERRORES_OPERACION = {
    persona_no_encontrada: "No se encontró a la persona del escenario (404.1).",
    validacion: "CDC rechazó los datos del escenario.",
    autenticacion: "El servicio rechazó la autenticación.",
    permisos: "El servicio rechazó el acceso.",
    limite: "El servicio indicó un límite de consultas.",
    proveedor: "El servicio informó un fallo técnico.",
};

export const UNIDADES_MONEDA = {
    MX: "MXN",
    US: "USD",
    UD: "UDI",
};

export const SECCIONES_CATALOGO = {
    creditos: {
        titulo: "Cuentas de crédito",
        tituloCorto: "Cuentas",
        icono: "pi pi-credit-card",
        descripcionVacia: "El proveedor incluyó la sección de cuentas con cero registros reportados.",
        descripcionAusente: "Esta consulta no incluye detalle de cuentas.",
        principal: true,
    },
    domicilios: {
        titulo: "Domicilios reportados",
        tituloCorto: "Domicilios",
        icono: "pi pi-map-marker",
        descripcionVacia: "El proveedor incluyó la sección de domicilios con cero registros reportados.",
        descripcionAusente: "Esta consulta no incluye domicilios reportados.",
        principal: true,
    },
    consultas: {
        titulo: "Consultas reportadas",
        tituloCorto: "Consultas",
        icono: "pi pi-history",
        descripcionVacia: "El proveedor incluyó la sección de consultas con cero registros reportados.",
        descripcionAusente: "Esta consulta no incluye consultas reportadas.",
        principal: true,
    },
    empleos: {
        titulo: "Empleos reportados",
        tituloCorto: "Empleos",
        icono: "pi pi-briefcase",
        descripcionVacia: "El proveedor no reportó registros de empleos.",
        descripcionAusente: "Esta consulta no incluye empleos.",
        principal: false,
    },
    mensajes: {
        titulo: "Mensajes del proveedor",
        tituloCorto: "Mensajes",
        icono: "pi pi-comment",
        descripcionVacia: "El proveedor no reportó mensajes.",
        descripcionAusente: "Esta consulta no incluye mensajes.",
        principal: false,
    },
    persona: {
        titulo: "Identidad reportada",
        tituloCorto: "Identidad",
        icono: "pi pi-id-card",
        descripcionVacia: "El proveedor no reportó datos de identidad.",
        descripcionAusente: "Esta consulta no incluye datos de identidad.",
        principal: false,
    },
    declaraciones: {
        titulo: "Declaraciones del consumidor",
        tituloCorto: "Declaraciones",
        icono: "pi pi-file",
        descripcionVacia: "El proveedor no reportó declaraciones.",
        descripcionAusente: "Esta consulta no incluye declaraciones.",
        principal: false,
    },
};

export const ETIQUETAS_CAMPO_SIC = {
    saldoActual: "Saldo actual",
    saldoVencido: "Saldo vencido",
    limiteCredito: "Límite de crédito",
    creditoMaximo: "Crédito máximo",
    nombreOtorgante: "Otorgante",
    tipoCuenta: "Tipo de cuenta (código)",
    tipoCredito: "Tipo de crédito (código)",
    tipoResponsabilidad: "Responsabilidad (código)",
    cuentaActual: "Cuenta reportada",
    numeroCuenta: "Cuenta",
    claveUnidadMonetaria: "Moneda (código)",
    numeroPagos: "Número de pagos",
    numeroPagosVencidos: "Pagos vencidos",
    frecuenciaPagos: "Frecuencia de pagos",
    montoPagar: "Monto a pagar",
    montoUltimoPago: "Último pago",
    importeCredito: "Importe solicitado",
    fechaUltimoPago: "Fecha del último pago",
    fechaUltimaCompra: "Última compra",
    fechaCierre: "Cierre",
    fechaCierreCuenta: "Fecha de cierre",
    fechaActualizacion: "Actualización",
    fechaApertura: "Apertura",
    fechaAperturaCuenta: "Fecha de apertura",
    fechaConsulta: "Fecha de consulta",
    fechaReporte: "Fecha del reporte",
    fechaRegistroDomicilio: "Fecha de registro",
    nombreEmpresa: "Empresa",
    puesto: "Puesto",
    coloniaPoblacion: "Colonia o población",
    delegacionMunicipio: "Municipio o alcaldía",
    ciudad: "Ciudad",
    estado: "Estado",
    CP: "Código postal",
    cp: "Código postal",
    moneda: "Moneda",
    formaPagoActual: "Forma de pago (código)",
    historicoPagos: "Historial de pagos (códigos)",
    clavePrevencion: "Prevención (código)",
    direccion: "Dirección",
    nombre: "Nombre",
    primerNombre: "Primer nombre",
    apellidoPaterno: "Apellido paterno",
    apellidoMaterno: "Apellido materno",
    fechaNacimiento: "Fecha de nacimiento",
    RFC: "RFC",
    mensaje: "Mensaje",
};

export function estadoConsulta(clave) {
    return ESTADOS_CONSULTA[clave] ?? {
        etiqueta: "Sin estado acreditado",
        severidad: "secondary",
        icono: "pi pi-info-circle",
    };
}

export function procedenciaConsulta(consulta, escenarioQa = null, resultado = null) {
    if (escenarioQa?.procedencia === "simulacion_interna" || consulta?.procedencia === "simulacion_interna") {
        return {
            etiqueta: "Simulación interna · QA",
            detalle: "Escenario sintético interno, sin comunicación con CDC.",
            severidad: "warn",
            icono: "pi pi-cog",
            sintetica: true,
        };
    }
    if (escenarioQa || consulta?.escenario_clave || consulta?.procedencia === "cdc_sandbox") {
        return {
            etiqueta: escenarioQa || consulta?.escenario_clave ? "Escenario CDC sandbox · QA" : "Sandbox · QA",
            detalle: escenarioQa || consulta?.escenario_clave
                ? "Respuesta sintética de Círculo de Crédito sandbox para un caso publicado."
                : "Consulta ejecutada en ambiente de pruebas QA.",
            severidad: "warn",
            icono: "pi pi-sliders-h",
            sintetica: Boolean(escenarioQa || consulta?.escenario_clave),
        };
    }
    if (consulta?.ambiente === "qa") {
        return {
            etiqueta: "Sandbox · QA",
            detalle: "Consulta ejecutada en ambiente de pruebas QA.",
            severidad: "warn",
            icono: "pi pi-shield",
            sintetica: Boolean(resultado?.demostrativo),
        };
    }

    return {
        etiqueta: "Histórico · procedencia no verificada",
        detalle: "Registro histórico conservado para consulta. No acredita requisito de aprobación.",
        severidad: "secondary",
        icono: "pi pi-history",
        sintetica: Boolean(resultado?.demostrativo),
    };
}

export function unidadMoneda(codigo) {
    if (typeof codigo !== "string") return "Sin moneda informada";
    const limpio = codigo.trim();
    if (!limpio) return "Sin moneda informada";
    return UNIDADES_MONEDA[limpio] ?? limpio;
}

export function formatearFechaHora(valor) {
    if (!valor) return "Sin fecha";
    const fecha = new Date(valor);
    if (Number.isNaN(fecha.getTime())) return String(valor);
    return new Intl.DateTimeFormat("es-MX", { dateStyle: "medium", timeStyle: "short" }).format(fecha);
}

export function numeroValido(valor) {
    if (valor === null || valor === undefined || valor === "") return null;
    if (typeof valor !== "number" && typeof valor !== "string") return null;
    const texto = String(valor).trim();
    if (!/^-?\d{1,14}(\.\d{1,8})?$/.test(texto)) return null;
    const n = Number(texto);
    return Number.isFinite(n) ? n : null;
}

export function esSaldoCero(valor) {
    const n = numeroValido(valor);
    return n !== null && n === 0;
}

export function formatearMontoSic(valor, codigoMoneda = null) {
    const n = numeroValido(valor);
    if (n === null) return "Sin dato";
    const monto = new Intl.NumberFormat("es-MX", {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(n);
    const limpia = typeof codigoMoneda === "string" ? codigoMoneda.trim() : "";
    return limpia && limpia !== "Sin moneda informada" ? `${monto} ${unidadMoneda(limpia)}` : monto;
}

export function etiquetaCampoSic(clave) {
    return ETIQUETAS_CAMPO_SIC[clave] ?? clave.replace(/([A-Z])/g, " $1").replace(/^./, (c) => c.toUpperCase());
}

export function valorCampoSic(valor) {
    if (valor === null || valor === undefined) return "Sin dato";
    if (typeof valor === "string") {
        return valor.trim() === "" ? "Sin dato" : valor;
    }
    if (Array.isArray(valor)) {
        const items = valor.map((item) => valorCampoSic(item)).filter((item) => item !== "Sin dato");
        return items.length ? items.join(" · ") : "Sin dato";
    }
    if (typeof valor === "object") {
        const entries = Object.entries(valor);
        if (!entries.length) return "Sin dato";
        return entries
            .map(([k, x]) => `${etiquetaCampoSic(k)}: ${valorCampoSic(x)}`)
            .join(" · ");
    }
    return String(valor);
}

export function normalizarScoresConFallback(resultado, resumen) {
    if (Array.isArray(resumen?.scores) && resumen.scores.length) {
        return resumen.scores;
    }
    const raw = Array.isArray(resultado?.scores) ? resultado.scores : [];
    const bloqueado = resultado?.estado === "bloqueado";
    const sinScore = resultado?.estado === "sin_score";
    return raw.map((score) => ({
        modelo: score.modelo ?? "Modelo no informado",
        valor: score.valor != null ? String(score.valor) : null,
        razones: Array.isArray(score.razones) ? score.razones : [],
        escala: {
            documentada: false,
            medidor: false,
            motivo: bloqueado ? "bloqueado" : sinScore ? "sin_score_positivo" : "escala_desconocida",
            minimo: null,
            maximo: null,
            bandas: [],
            porcentaje: null,
            etiqueta: "Escala no documentada",
            nota: "Escala no documentada para este modelo. Se muestra el valor informado y el nombre del modelo.",
        },
    }));
}
