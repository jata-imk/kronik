import { appendFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { requiredJobs } from "./changes.mjs";
import { allShards, scenarioById, shardsForScenarios } from "../../tests/E2E/suites.mjs";

export function evaluateGate(needs) {
    const outputs = needs.changes?.outputs ?? {};
    const change = Object.fromEntries(["frontend", "backend", "build", "e2e"].map(key => [key, outputs[key] === "true"]));
    const expected = new Set(requiredJobs(change));
    const errors = [];
    for (const key of ["frontend", "backend", "build", "e2e", "full"]) {
        if (!["true", "false"].includes(outputs[key])) errors.push(`Clasificación ausente o inválida: ${key}`);
    }
    const mode = outputs.e2e_mode;
    if (!["none", "selective", "habitual", "full"].includes(mode)) errors.push(`Modo E2E inválido: ${mode ?? "ausente"}`);
    if ((!change.build && (change.frontend || change.backend)) || change.e2e !== change.build
        || (outputs.full === "true" && (!change.frontend || !change.backend || mode !== "full"))
        || (!change.e2e && mode !== "none")
        || (change.e2e && mode === "none")) {
        errors.push("Clasificación contradictoria.");
    }
    let shards = null;
    try {
        shards = JSON.parse(outputs.e2e_shards ?? "null");
    } catch {
        errors.push("Particiones E2E inválidas.");
    }
    if (!Array.isArray(shards)) {
        errors.push("Particiones E2E ausentes o inválidas.");
    } else if (mode === "none") {
        if (shards.length !== 0 || (outputs.e2e_scenarios ?? "") !== "") errors.push("Selección E2E inconsistente para modo none.");
    } else if (mode === "habitual" || mode === "full") {
        if (JSON.stringify(shards) !== JSON.stringify(allShards) || (outputs.e2e_scenarios ?? "") !== "") {
            errors.push(`Particiones E2E incompletas para modo ${mode}.`);
        }
    } else if (mode === "selective") {
        const list = (outputs.e2e_scenarios ?? "").split(",").map(item => item.trim()).filter(Boolean);
        if (!list.length || list.some(id => !scenarioById.has(id))) {
            errors.push("Escenarios E2E selectivos ausentes o desconocidos.");
        } else if (JSON.stringify(shards) !== JSON.stringify(shardsForScenarios(list))) {
            errors.push("Particiones E2E selectivas no coinciden con los escenarios elegidos.");
        }
    }
    for (const name of ["changes", "documentation", "build", "frontend", "backend", "concurrency", "pdf", "e2e"]) {
        const result = needs[name]?.result;
        if (expected.has(name) ? result !== "success" : result !== "skipped") errors.push(`${name}: ${result ?? "ausente"}`);
    }
    return errors;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const needs = JSON.parse(process.env.CI_NEEDS);
    const errors = evaluateGate(needs);
    const report = Object.entries(needs).map(([name, job]) => `| ${name} | ${job.result} |`).join("\n");
    if (process.env.GITHUB_STEP_SUMMARY) appendFileSync(process.env.GITHUB_STEP_SUMMARY,
        `## Resultado obligatorio\n\nÁrbol probado: ${process.env.GITHUB_SHA}.\n\n| Job | Resultado |\n| --- | --- |\n${report}\n\n${errors.length ? errors.join("\n\n") : "Todas las comprobaciones previstas aprobaron."}\n`);
    if (errors.length) { console.error(errors.join("\n")); process.exitCode = 1; }
}
