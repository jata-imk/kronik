export function condicionesSimulacion(versionId, ajustes) {
    const resultado = { version_id: versionId, comisiones: [] };
    for (const [clave, valor] of Object.entries(ajustes)) {
        if (!valor?.trim()) continue;
        const importe = valor.trim().replace(",", ".");
        if (/^[0-9]+$/.test(clave)) resultado.comisiones.push({ id: Number(clave), importe });
        else resultado[clave] = importe;
    }
    return resultado;
}
