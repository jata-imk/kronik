import { spawnSync } from "node:child_process";
import { appendFileSync, mkdirSync, writeFileSync } from "node:fs";
import { randomUUID } from "node:crypto";
import { resolve } from "node:path";
import { scenarioEnvironment, suiteScenarios } from "./suites.mjs";
import { scenarioReport } from "./support/report.mjs";

const args = process.argv.slice(2);
const suite = args.find(arg => arg.startsWith("--suite="))?.split("=")[1] ?? "ci";
const shard = args.find(arg => arg.startsWith("--shard="))?.split("=")[1];
const scenariosArg = args.find(arg => arg.startsWith("--scenarios="))?.slice("--scenarios=".length)
    ?? process.env.E2E_SCENARIOS ?? "";
if (args.some(arg => !/^(--suite=|--shard=|--scenarios=|--list$)/.test(arg))) throw new Error("Opciones de suite E2E desconocidas.");
const selectedScenarios = scenariosArg.split(",").map(item => item.trim()).filter(Boolean);
const scenarios = suiteScenarios(suite, shard, { selectedScenarios });
if (args.includes("--list")) {
    console.log(JSON.stringify(scenarios, null, 2));
} else {
    if (!scenarios.length) throw new Error("La selección E2E no produjo ningún escenario para esta partición.");
    const results = [];
    for (const scenario of scenarios) {
        const directory = resolve(`test-results-e2e/${scenario.id}-${randomUUID()}`);
        mkdirSync(directory, { recursive: true });
        console.log(`\nE2E ${scenario.id}: ${scenario.specs.join(", ")}`);
        const started = Date.now();
        const run = spawnSync(process.execPath, ["tests/E2E/run.js", ...scenario.specs, `--output=${directory}/browser`], {
            stdio: "inherit", env: { ...scenarioEnvironment(scenario),
                E2E_DIAGNOSTICS_DIR: directory,
                PLAYWRIGHT_HTML_OUTPUT_DIR: `${directory}/html`,
                PLAYWRIGHT_JSON_OUTPUT_NAME: `${directory}/results.json`,
            },
        });
        let report;
        let reportError;
        try { report = scenarioReport(`${directory}/results.json`); }
        catch (error) { reportError = error.message; }
        const result = { scenario: scenario.id, specs: scenario.specs, seconds: (Date.now() - started) / 1000,
            code: run.status === 0 && report?.valid ? 0 : run.status || 1,
            report, directory, error: run.error?.message ?? reportError };
        results.push(result);
        if (process.env.GITHUB_STEP_SUMMARY) appendFileSync(process.env.GITHUB_STEP_SUMMARY,
            `- ${scenario.id}: ${result.seconds.toFixed(1)} s; resultado ${result.code}; aprobados ${report?.expected ?? "?"}; tras reintento ${report?.flaky ?? "?"}; omitidos ${report?.skipped ?? "?"}.\n`);
        if (result.error) console.error(result.error);
        // Continue independent scenarios to retain coverage and diagnostics after one failure.
    }
    writeFileSync(`test-results-e2e/summary-${shard?.replace("/", "-") ?? "all"}.json`, JSON.stringify({ suite, shard, selectedScenarios, results }, null, 2) + "\n");
    process.exitCode = results.some(result => result.code !== 0) ? 1 : 0;
}
