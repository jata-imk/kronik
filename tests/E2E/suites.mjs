import { readdirSync } from "node:fs";
import { fileURLToPath } from "node:url";

// The existing CI coverage and fixture boundaries are explicit, independent of filenames/globs.
export const scenarios = [
    { id: "recorrido", shard: 1, flags: ["E2E_RECORRIDO_SOLICITUD", "E2E_SIC_FIXTURES"], specs: ["expediente-tema.spec.js", "recorrido-solicitud.spec.js"] },
    { id: "expediente-configuracion", shard: 4, flags: [], specs: ["expediente-configuracion.spec.js"] },
    { id: "calendario", shard: 1, flags: [], specs: ["calendario-crediticio.spec.js"] },
    { id: "navegacion", shard: 2, flags: [], specs: ["menubar.spec.js", "menubar-navegacion.spec.js", "sidebar.spec.js"] },
    { id: "gracia", shard: 2, flags: [], specs: ["dias-gracia.spec.js"] },
    { id: "cotizaciones", shard: 2, flags: [], specs: ["cotizaciones.spec.js"] },
    { id: "bullet", shard: 3, flags: ["E2E_BULLET_FIXTURES"], specs: ["bullet-ciclo.spec.js", "productos-bullet.spec.js"] },
    { id: "politica", shard: 3, flags: ["E2E_POLITICA_ORIGINACION"], specs: ["politica-originacion.spec.js"] },
    { id: "historico", shard: 4, flags: ["E2E_HISTORICO_FIXTURES"], specs: ["historico-ciclo.spec.js"] },
    { id: "tablero", shard: 4, flags: ["E2E_TABLERO_FIXTURES"], specs: ["tablero.spec.js"] },
    { id: "dual", shard: 5, flags: ["E2E_ORIGINACION_DUAL"], specs: ["solicitudes-dual.spec.js"] },
    { id: "rfc", shard: 5, flags: [], specs: ["clientes-rfc-genericos.spec.js"] },
    { id: "notificaciones", shard: 6, flags: [], specs: ["notificaciones.spec.js", "communications.spec.js", "documentos-editor.spec.js", "consulta-versiones.spec.js"] },
    { id: "checklist", shard: 6, flags: ["E2E_CHECKLIST_DOCUMENTAL"], specs: ["solicitudes-checklist-documental.spec.js"] },
    { id: "sic-resumen", shard: 6, flags: ["E2E_SIC_RESUMEN"], specs: ["sic-resumen-detalle.spec.js"] },
    { id: "solicitudes-cliente", shard: 6, flags: ["E2E_SOLICITUDES_CLIENTE"], specs: ["solicitudes-cliente.spec.js"] },
    { id: "menubar-pantalla", shard: 6, flags: ["E2E_MENUBAR_PANTALLA"], specs: ["menubar-quitar-pantalla.spec.js"] },
];

export const scenarioById = new Map(scenarios.map(item => [item.id, item]));
export const allShards = [1, 2, 3, 4, 5, 6];

export const fixtureFlags = ["E2E_RECORRIDO_SOLICITUD", "E2E_BULLET_FIXTURES", "E2E_HISTORICO_FIXTURES",
    "E2E_TABLERO_FIXTURES", "E2E_ORIGINACION_DUAL", "E2E_POLITICA_ORIGINACION", "E2E_CHECKLIST_DOCUMENTAL",
    "E2E_SIC_RESUMEN", "E2E_SOLICITUDES_CLIENTE", "E2E_MENUBAR_PANTALLA", "E2E_SIC_FIXTURES"];

export function shardsForScenarios(ids) {
    const shards = new Set();
    for (const id of ids) {
        const scenario = scenarioById.get(id);
        if (!scenario) throw new Error(`Escenario E2E desconocido: ${id}`);
        shards.add(scenario.shard);
    }
    return [...shards].sort((left, right) => left - right);
}

export function suiteScenarios(suite = "ci", shard, { selectedScenarios = [] } = {}) {
    if (!["ci", "full"].includes(suite)) throw new Error("La suite debe ser ci o full.");
    if (shard && !/^[1-6]\/6$/.test(shard)) throw new Error("La partición E2E debe ser 1/6 a 6/6.");
    if (suite === "full" && selectedScenarios.length > 0) {
        throw new Error("La suite ampliada (full) no admite selección parcial de escenarios.");
    }
    let result = [...scenarios];
    if (selectedScenarios.length > 0) {
        const requested = new Set();
        for (const id of selectedScenarios) {
            if (!scenarioById.has(id)) throw new Error(`Escenario E2E desconocido: ${id}`);
            requested.add(id);
        }
        result = result.filter(item => requested.has(item.id));
    }
    if (suite === "full") {
        const included = new Set(scenarios.flatMap(item => item.specs));
        const extra = readdirSync(fileURLToPath(new URL(".", import.meta.url)))
            .filter(name => name.endsWith(".spec.js") && !included.has(name)).sort();
        for (const [index, spec] of extra.entries()) {
            result.push({ id: spec.replace(".spec.js", ""), shard: index % 6 + 1,
                flags: spec === "sic-qa.spec.js" ? ["E2E_SIC_FIXTURES"] : [], specs: [spec] });
        }
    }
    return shard ? result.filter(item => item.shard === Number(shard[0])) : result;
}

export function scenarioEnvironment(scenario, original = process.env) {
    const environment = { ...original };
    for (const key of fixtureFlags) environment[key] = scenario.flags.includes(key) ? "true" : "false";
    // Do not inherit a database, storage, server, or report belonging to another execution.
    for (const key of Object.keys(environment)) {
        if (key.startsWith("E2E_DB_") || ["E2E_BASE_URL", "E2E_MANAGED_SERVER", "LARAVEL_STORAGE_PATH", "PLAYWRIGHT_HTML_OUTPUT_DIR", "PLAYWRIGHT_JSON_OUTPUT_NAME"].includes(key)) delete environment[key];
    }
    environment.E2E_FRESH_DATABASE = "true";
    environment.E2E_SCENARIO = scenario.id;
    return environment;
}
