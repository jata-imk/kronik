import assert from "node:assert/strict";
import { mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { join, resolve } from "node:path";
import { spawnSync } from "node:child_process";
import { test } from "node:test";
import { createServer } from "node:net";
import { classify, changesForEvent, diffPaths, git, moduleScenarioRules, statusPaths } from "../../.github/scripts/changes.mjs";
import { evaluateGate } from "../../.github/scripts/gate.mjs";
import { checkDocumentation, localLinks } from "../../.github/scripts/docs.mjs";
import { pushedChanges, pushCommands } from "../../.github/scripts/pre-push.mjs";
import { allShards, fixtureFlags, scenarioById, scenarioEnvironment, shardsForScenarios, suiteScenarios } from "../E2E/suites.mjs";
import { scenarioReport } from "../E2E/support/report.mjs";
import { closeContext } from "../E2E/support/context.js";
import { measure } from "../../.github/scripts/measure.mjs";

test("clasifica documentación, frontend, backend, mixtos y desconocidos conservadoramente", () => {
    for (const paths of [["docs/reference/ci.md"], ["README.md", "AGENTS.md"], ["docs/image.png"]]) {
        assert.equal(classify(paths).build, false);
    }
    for (const path of ["resources/js/Form.vue", "resources/css/app.css", "public/logo.svg"]) {
        assert.equal(classify([path]).frontend, true);
        assert.equal(classify([path]).backend, false);
    }
    for (const path of ["app/Services/Credito.php", "routes/web.php", "database/migrations/new.php", "tests/Feature/Test.php", "tests/Pest.php"]) {
        assert.equal(classify([path]).backend, true);
        assert.equal(classify([path]).frontend, false);
    }
    for (const path of ["resources/views/pdf.blade.php", "package-lock.json", "composer.lock", ".env.example", ".github/workflows/ci.yml", ".githooks/pre-push", "tests/E2E/run.js", "unknown-file"]) {
        assert.equal(classify([path]).frontend, true);
        assert.equal(classify([path]).backend, true);
    }
    assert.equal(classify(["README.md"], { uncertain: true }).build, true);
    assert.equal(classify(["README.md"], { forceFull: true }).backend, true);
    assert.equal(classify(["app/Test.php", "resources/js/Test.vue"]).transversal, false);
});

test("el diff incluye eliminaciones, nombres con espacios y ambos extremos de renombres", () => {
    assert.deepEqual(statusPaths("D\0app/Deleted.php\0R100\0resources/js/old.vue\0docs/new name.md\0M\0README.md\0"),
        ["app/Deleted.php", "resources/js/old.vue", "docs/new name.md", "README.md"]);
    assert.throws(() => statusPaths("R100\0old\0"));
});

function needsFor(change) {
    const needs = Object.fromEntries(["changes", "documentation", "build", "frontend", "backend", "concurrency", "pdf", "e2e"]
        .map(name => [name, { result: "skipped" }]));
    needs.changes = {
        result: "success",
        outputs: {
            frontend: String(change.frontend),
            backend: String(change.backend),
            build: String(change.build),
            e2e: String(change.e2e),
            full: String(change.full),
            e2e_mode: change.e2eMode,
            e2e_scenarios: change.e2eScenarios.join(","),
            e2e_shards: JSON.stringify(change.e2eShards),
        },
    };
    for (const name of ["documentation", ...(change.build ? ["build", "pdf", "e2e"] : []), ...(change.frontend ? ["frontend"] : []), ...(change.backend ? ["backend", "concurrency"] : [])]) needs[name].result = "success";
    return needs;
}

test("el modo híbrido fail-safe selecciona escenarios locales y recurre a 22 E2E ante rutas compartidas o push", () => {
    for (const rule of moduleScenarioRules) {
        for (const id of rule.scenarios) assert.ok(scenarioById.has(id), `Escenario ausente: ${id}`);
    }

    const comm = classify(["resources/js/Pages/Communications/Index.vue", "docs/agent-notes/comunicaciones-notificaciones.md"]);
    assert.equal(comm.frontend, true);
    assert.equal(comm.backend, false);
    assert.equal(comm.e2eMode, "selective");
    assert.deepEqual(comm.e2eScenarios, ["notificaciones"]);
    assert.deepEqual(comm.e2eShards, [6]);

    const combined = classify(["resources/js/Pages/Communications/Index.vue", "app/Services/Credito/CalendarioCrediticioService.php"]);
    assert.equal(combined.frontend, true);
    assert.equal(combined.backend, true);
    assert.equal(combined.e2eMode, "selective");
    assert.deepEqual(combined.e2eScenarios, ["calendario", "notificaciones"]);
    assert.deepEqual(combined.e2eShards, [1, 6]);

    const specOnly = classify(["tests/E2E/historico-ciclo.spec.js"]);
    assert.equal(specOnly.frontend, false);
    assert.equal(specOnly.backend, false);
    assert.equal(specOnly.build, true);
    assert.equal(specOnly.e2eMode, "selective");
    assert.deepEqual(specOnly.e2eScenarios, ["historico"]);
    assert.deepEqual(specOnly.e2eShards, [4]);

    for (const shared of [
        ["resources/js/Pages/Communications/Index.vue", "resources/js/app.js"],
        ["resources/js/Utils/primeVueLocale.js"],
        ["app/Models/Cliente.php"],
        ["routes/web.php"],
        ["database/migrations/2026_12_05_test.php"],
        ["tests/E2E/support/auth.js"],
    ]) {
        const result = classify(shared);
        assert.equal(result.e2eMode, "habitual", `Esperaba habitual para ${shared}`);
        assert.deepEqual(result.e2eShards, allShards);
        assert.deepEqual(result.e2eScenarios, []);
    }

    const onPush = classify(["resources/js/Pages/Communications/Index.vue"], { forceHabitual: true });
    assert.equal(onPush.e2eMode, "habitual");
    assert.deepEqual(onPush.e2eShards, allShards);

    const onFull = classify(["resources/js/Pages/Communications/Index.vue"], { forceFull: true });
    assert.equal(onFull.e2eMode, "full");
    assert.deepEqual(onFull.e2eShards, allShards);

    assert.deepEqual(suiteScenarios("ci", "6/6", { selectedScenarios: ["notificaciones"] }).map(s => s.id), ["notificaciones"]);
    assert.deepEqual(suiteScenarios("ci", "1/6", { selectedScenarios: ["notificaciones"] }), []);
    assert.deepEqual(shardsForScenarios(["notificaciones", "calendario"]), [1, 6]);
    assert.throws(() => suiteScenarios("ci", undefined, { selectedScenarios: ["inexistente"] }));
    assert.throws(() => suiteScenarios("full", undefined, { selectedScenarios: ["notificaciones"] }));
});

test("el check obligatorio acepta solamente éxitos y omisiones previstos por clasificación", () => {
    for (const paths of [["README.md"], ["resources/css/app.css"], ["resources/js/Pages/Communications/Index.vue"], ["tests/E2E/communications.spec.js"], ["app/Test.php"], ["package.json"]]) {
        const needs = needsFor(classify(paths));
        assert.deepEqual(evaluateGate(needs), []);
        for (const result of ["failure", "cancelled", "skipped", undefined]) {
            const failed = structuredClone(needs);
            failed.documentation.result = result;
            assert.ok(evaluateGate(failed).length > 0, `${paths}: ${result}`);
        }
    }
    const selective = needsFor(classify(["resources/js/Pages/Communications/Index.vue"]));
    const badShards = structuredClone(selective);
    badShards.changes.outputs.e2e_shards = "[1]";
    assert.ok(evaluateGate(badShards).some(error => error.includes("no coinciden")));
    const badScenario = structuredClone(selective);
    badScenario.changes.outputs.e2e_scenarios = "desconocido";
    assert.ok(evaluateGate(badScenario).some(error => error.includes("desconocidos")));
    const docs = needsFor(classify(["README.md"]));
    docs.build.result = "success";
    assert.ok(evaluateGate(docs).length > 0);
    delete docs.changes.outputs.backend;
    assert.ok(evaluateGate(docs).length > 0);
    const full = needsFor(classify(["package.json"]));
    full.build.result = "failure";
    full.backend.result = "skipped";
    full.e2e.result = "skipped";
    assert.ok(evaluateGate(full).some(error => error.startsWith("backend:")));
});

function repository() {
    const cwd = mkdtempSync(join(tmpdir(), "kronik-ci-contract-"));
    git(["init", "-q"], cwd);
    git(["config", "user.email", "ci@example.test"], cwd);
    git(["config", "user.name", "CI sintético"], cwd);
    git(["config", "core.hooksPath", "disabled-hooks"], cwd);
    return cwd;
}
function commit(cwd, files) {
    for (const [path, content] of Object.entries(files)) {
        mkdirSync(join(cwd, path, ".."), { recursive: true });
        writeFileSync(join(cwd, path), content);
    }
    git(["add", "."], cwd);
    git(["commit", "-qm", "cambio sintético"], cwd);
    return git(["rev-parse", "HEAD"], cwd).trim();
}

test("PR usa todo el diff acumulado y push compara el SHA anterior", () => {
    const cwd = repository();
    try {
        const base = commit(cwd, { "README.md": "Base\n" });
        commit(cwd, { "app/Code.php": "<?php\n" });
        const head = commit(cwd, { "README.md": "Documento actualizado\n" });
        const change = changesForEvent({ pull_request: { base: { sha: base }, head: { sha: head }, labels: [] } }, { cwd });
        assert.equal(change.backend, true);
        const full = changesForEvent({ pull_request: { base: { sha: base }, head: { sha: head }, labels: [{ name: "ci:completo" }] } }, { cwd });
        assert.equal(full.full, true);
        assert.equal(full.frontend, true);
        assert.equal(changesForEvent({ before: base, after: head }, { cwd, eventName: "push" }).backend, true);
        assert.equal(changesForEvent({ before: "0".repeat(40) }, { cwd, eventName: "push" }).uncertain, true);
        assert.ok(diffPaths(base, head, { cwd }).includes("app/Code.php"));
    } finally { rmSync(cwd, { recursive: true }); }
});

test("pre-push inspecciona primeras publicaciones, varias refs y eliminaciones sin usar el último commit únicamente", () => {
    const cwd = repository();
    try {
        const base = commit(cwd, { "README.md": "Base\n" });
        git(["update-ref", "refs/remotes/origin/base", base], cwd);
        const code = commit(cwd, { "app/Code.php": "<?php\n" });
        const docs = commit(cwd, { "README.md": "Actualizado\n" });
        const first = pushedChanges(`refs/heads/test ${docs} refs/heads/test ${"0".repeat(40)}\n`, "origin", cwd);
        assert.equal(first.backend, true);
        const update = pushedChanges(`refs/heads/docs ${docs} refs/heads/docs ${code}\nrefs/heads/code ${code} refs/heads/code ${base}\n`, "origin", cwd);
        assert.equal(update.backend, true);
        const deletion = pushedChanges(`(delete) ${"0".repeat(40)} refs/heads/test ${docs}\n`, "origin", cwd);
        assert.equal(deletion.build, false);
        assert.equal(pushedChanges("entrada inválida", "origin", cwd).uncertain, true);
        assert.deepEqual(pushCommands(classify(["README.md"]), { manifest: false }), []);
        assert.deepEqual(pushCommands(classify(["resources/css/app.css"])).map(command => command[1].join(" ")), ["run build", "run test:unit"]);
        assert.deepEqual(pushCommands(classify(["app/Code.php"]), { manifest: true }), [["php", ["artisan", "test"]]]);
        assert.equal(pushCommands(classify(["app/Code.php"]), { manifest: false }).length, 2);
        // Real hook runner: a documentation-only push succeeds without any Laravel installation.
        const result = spawnSync(process.execPath, [resolve(".github/scripts/pre-push.mjs"), "origin"], {
            cwd, input: `refs/heads/docs ${docs} refs/heads/docs ${code}\n`, encoding: "utf8",
        });
        assert.equal(result.status, 0, result.stderr);
    } finally { rmSync(cwd, { recursive: true }); }
});

test("documentación comprueba enlaces cambiados y referencias entrantes al borrar destinos", () => {
    const cwd = repository();
    try {
        commit(cwd, { "README.md": "[Guía](docs/guide.md)\n", "docs/guide.md": "# Guía\n" });
        assert.deepEqual(checkDocumentation(["docs/guide.md"], { cwd }), []);
        rmSync(join(cwd, "docs/guide.md"));
        assert.ok(checkDocumentation(["docs/guide.md"], { cwd }).some(error => error.includes("README.md")));
        assert.ok(checkDocumentation(["app/Code.php"], { cwd }).some(error => error.includes("requieren documentación")));
        assert.deepEqual(localLinks("```md\n[Ejemplo](missing.md)\n```\n[Real](guide.md)\n[Externo](https://example.test)\n[Sección](#section)"), ["guide.md"]);
    } finally { rmSync(cwd, { recursive: true }); }
});

test("las seis particiones conservan 22 specs habituales y cubren los 44 ampliados sin duplicados", () => {
    for (const [suite, count] of [["ci", 22], ["full", 44]]) {
        const all = suiteScenarios(suite).flatMap(item => item.specs);
        const partitioned = Array.from({ length: 6 }, (_, n) => suiteScenarios(suite, `${n + 1}/6`)).flat().flatMap(item => item.specs);
        assert.equal(all.length, count);
        assert.equal(new Set(all).size, count);
        assert.deepEqual(partitioned.sort(), all.sort());
    }
    assert.throws(() => suiteScenarios("missing"));
    assert.throws(() => suiteScenarios("ci", "7/6"));
    for (const scenario of suiteScenarios("full")) {
        const environment = scenarioEnvironment(scenario, { ...Object.fromEntries(fixtureFlags.map(flag => [flag, "true"])),
            E2E_DB_DATABASE: "operativa", E2E_BASE_URL: "http://other.test", LARAVEL_STORAGE_PATH: "other", E2E_PORT: "8016" });
        assert.equal(environment.E2E_DB_DATABASE, undefined);
        assert.equal(environment.E2E_BASE_URL, undefined);
        assert.equal(environment.LARAVEL_STORAGE_PATH, undefined);
        assert.equal(environment.E2E_PORT, "8016");
        for (const flag of fixtureFlags) assert.equal(environment[flag], scenario.flags.includes(flag) ? "true" : "false");
    }
    assert.equal(suiteScenarios("full").find(item => item.id === "sic-qa").flags[0], "E2E_SIC_FIXTURES");
});

test("los reportes exponen reintentos y rechazan omisiones, cero casos o errores globales", () => {
    const directory = mkdtempSync(join(tmpdir(), "kronik-ci-report-"));
    const path = join(directory, "results.json");
    try {
        const report = { stats: { expected: 2, flaky: 1, skipped: 0, unexpected: 0 }, errors: [] };
        writeFileSync(path, JSON.stringify(report));
        assert.equal(scenarioReport(path).valid, true);
        assert.equal(scenarioReport(path).flaky, 1);
        for (const stats of [{ expected: 0, flaky: 0 }, { skipped: 1 }, { unexpected: 1 }]) {
            writeFileSync(path, JSON.stringify({ ...report, stats: { ...report.stats, ...stats } }));
            assert.equal(scenarioReport(path).valid, false);
        }
        writeFileSync(path, JSON.stringify({ ...report, errors: [{ message: "fallo global" }] }));
        assert.equal(scenarioReport(path).valid, false);
        writeFileSync(path, "{}");
        assert.throws(() => scenarioReport(path), /incompleto/);
    } finally { rmSync(directory, { recursive: true }); }
});

test("el cierre del navegador está acotado y no sustituye el error original", async () => {
    await closeContext({ close: async () => {} });
    await assert.rejects(closeContext({ close: async () => { throw new Error("fallo de cierre"); } }), /fallo de cierre/);
    await closeContext({ close: async () => { throw new Error("fallo de cierre"); } }, new Error("fallo de dominio"));
    await assert.rejects(closeContext({ close: () => new Promise(() => {}) }, undefined, 5), /no cerró/);
});

test("el harness rechaza un puerto ocupado antes de preparar datos y conserva el servidor ajeno", async () => {
    const directory = mkdtempSync(join(tmpdir(), "kronik-ci-port-"));
    const server = createServer();
    await new Promise(resolve => server.listen(0, "127.0.0.1", resolve));
    const port = server.address().port;
    try {
        const result = spawnSync(process.execPath, [resolve("tests/E2E/run.js"), "authentication.spec.js"], {
            env: { ...process.env, E2E_PORT: String(port), E2E_BASE_URL: `http://127.0.0.1:${port}`,
                E2E_DIAGNOSTICS_DIR: directory, E2E_DB_DATABASE: join(directory, "operativa.sqlite") },
            encoding: "utf8", timeout: 10000,
        });
        assert.equal(result.status, 1, result.stderr);
        assert.match(result.stderr, /ocupado; no se prepararon datos/);
        assert.equal(server.listening, true);
        assert.equal(JSON.parse(readFileSync(join(directory, "harness.json"), "utf8")).prepareSeconds, undefined);
    } finally {
        await new Promise(resolve => server.close(resolve));
        rmSync(directory, { recursive: true });
    }
});

test("la medición diferencia tiempo de reloj, suma de runners, cola y fallos", () => {
    const run = { id: 1, head_sha: "synthetic", run_attempt: 2, run_started_at: "2026-12-02T10:00:00Z", conclusion: "success" };
    const jobs = { jobs: [
        { name: "a", conclusion: "success", started_at: "2026-12-02T10:00:10Z", completed_at: "2026-12-02T10:01:10Z" },
        { name: "b", conclusion: "success", started_at: "2026-12-02T10:00:10Z", completed_at: "2026-12-02T10:02:10Z" },
        { name: "omitido", conclusion: "skipped", started_at: "2026-12-02T10:00:00Z" },
    ] };
    const result = measure(run, jobs, "habitual");
    assert.equal(result.wallSeconds, 120);
    assert.equal(result.firstQueueSeconds, 10);
    assert.equal(result.runnerMinutes, 3);
    assert.equal(result.attempt, 2);
    assert.equal(measure({ ...run, conclusion: "failure" }, jobs).successful, false);
    assert.throws(() => measure(run, { jobs: [] }));
});

test("ningún archivo Pest *Test.php depende de funciones globales definidas en otro *Test.php", () => {
    const files = git(["ls-files", "tests/Feature", "tests/Unit"]).trim().split(/\r?\n/).filter(file => file.endsWith("Test.php"));
    const definitions = new Map();
    for (const file of files) {
        const source = readFileSync(resolve(file), "utf8");
        for (const match of source.matchAll(/^function\s+([a-zA-Z0-9_]+)\s*\(/gm)) {
            definitions.set(match[1], [...(definitions.get(match[1]) ?? []), file]);
        }
    }
    const crossReferences = [];
    for (const file of files) {
        const source = readFileSync(resolve(file), "utf8");
        for (const [fn, owners] of definitions.entries()) {
            if (owners.includes(file)) continue;
            if (new RegExp(`\\b${fn}\\s*\\(`).test(source)) crossReferences.push(`${file} -> ${fn} (${owners.join(", ")})`);
        }
    }
    assert.deepEqual(crossReferences, [], `Mover helpers compartidos a tests/Support/: ${crossReferences.join("; ")}`);
});
