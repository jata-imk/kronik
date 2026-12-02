import { appendFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { requiredJobs } from "./changes.mjs";

export function evaluateGate(needs) {
    const change = Object.fromEntries(["frontend", "backend", "build", "e2e"].map(key => [key, needs.changes?.outputs?.[key] === "true"]));
    const expected = new Set(requiredJobs(change));
    const errors = [];
    for (const key of ["frontend", "backend", "build", "e2e", "full"]) {
        if (!["true", "false"].includes(needs.changes?.outputs?.[key])) errors.push(`Clasificación ausente o inválida: ${key}`);
    }
    if (change.build !== (change.frontend || change.backend) || change.e2e !== change.build
        || (needs.changes?.outputs?.full === "true" && (!change.frontend || !change.backend))) errors.push("Clasificación contradictoria.");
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
