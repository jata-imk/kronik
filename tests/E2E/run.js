import { spawn, spawnSync } from "node:child_process";
import { closeSync, mkdirSync, openSync, writeFileSync } from "node:fs";
import { createServer } from "node:net";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { e2eEnvironment, prepareE2eDatabase } from "./prepare.js";

const root = fileURLToPath(new URL("../..", import.meta.url));
const port = Number(process.env.E2E_PORT ?? 8015);
const baseURL = process.env.E2E_BASE_URL ?? `http://127.0.0.1:${port}`;
const diagnostics = resolve(process.env.E2E_DIAGNOSTICS_DIR ?? "test-results-e2e/local");
const started = Date.now();
const timings = {};
let server;
let runner;
let serverFailure;
let interrupted = false;
let exitCode = 1;

async function stop(child) {
    if (!child?.pid || child.exitCode !== null || child.signalCode !== null) return;
    if (process.platform === "win32") {
        spawnSync("taskkill.exe", ["/PID", String(child.pid), "/T", "/F"], { stdio: "ignore", windowsHide: true });
    } else {
        try { process.kill(-child.pid, "SIGTERM"); } catch { /* Already stopped. */ }
    }
    await Promise.race([new Promise(resolve => child.once("close", resolve)), new Promise(resolve => setTimeout(resolve, 2000))]);
    if (process.platform !== "win32" && child.exitCode === null && child.signalCode === null) {
        try { process.kill(-child.pid, "SIGKILL"); } catch { /* Already stopped. */ }
    }
}
for (const signal of ["SIGINT", "SIGTERM"]) process.on(signal, () => {
    interrupted = true;
    void stop(runner);
    void stop(server);
});

try {
    const url = new URL(baseURL);
    if (!Number.isInteger(port) || port < 1 || port > 65535 || url.protocol !== "http:"
        || url.hostname !== "127.0.0.1" || Number(url.port || 80) !== port || url.pathname !== "/" || url.search || url.hash) {
        throw new Error("E2E_BASE_URL debe coincidir con el puerto local E2E_PORT en 127.0.0.1.");
    }
    // Check before migrations/fixtures; never use somebody else's server.
    await new Promise((resolve, reject) => {
        const probe = createServer();
        probe.once("error", () => reject(new Error(`El puerto E2E ${port} está ocupado; no se prepararon datos.`)));
        probe.listen(port, "127.0.0.1", () => probe.close(resolve));
    });
    mkdirSync(diagnostics, { recursive: true });
    const environment = prepareE2eDatabase({ ...e2eEnvironment(), APP_URL: baseURL });
    timings.prepareSeconds = (Date.now() - started) / 1000;
    const log = openSync(resolve(diagnostics, "server.log"), "a");
    server = spawn("php", ["-d", "variables_order=EGPCS", "-d", "max_execution_time=120", "-S", `127.0.0.1:${port}`, "-t", ".", fileURLToPath(new URL("./server.php", import.meta.url))], {
        cwd: fileURLToPath(new URL("../../public", import.meta.url)), env: { ...process.env, ...environment },
        stdio: ["ignore", log, log], detached: process.platform !== "win32", windowsHide: true,
    });
    closeSync(log);
    server.on("error", error => { serverFailure = error.message; });
    server.on("exit", (code, signal) => { serverFailure = `Servidor E2E terminado (${code ?? signal}).`; });
    const deadline = Date.now() + 120_000;
    let ready = false;
    while (Date.now() < deadline && !interrupted) {
        if (serverFailure) throw new Error(serverFailure);
        try {
            const response = await fetch(`${baseURL}/login`, { signal: AbortSignal.timeout(3000) });
            if (response.ok) { ready = true; break; }
        } catch { /* Server errors remain available in server.log. */ }
        await new Promise(resolve => setTimeout(resolve, 250));
    }
    if (!ready) throw new Error("Laravel E2E no inició dentro del tiempo esperado; revisar server.log.");
    timings.readySeconds = (Date.now() - started) / 1000;
    runner = spawn(process.execPath, [fileURLToPath(new URL("../../node_modules/@playwright/test/cli.js", import.meta.url)), "test", ...process.argv.slice(2)], {
        cwd: root, env: { ...process.env, ...environment, E2E_MANAGED_SERVER: "true", E2E_BASE_URL: baseURL,
            E2E_DB_DATABASE: environment.DB_DATABASE, E2E_DB_CONNECTION: environment.DB_CONNECTION },
        stdio: "inherit", detached: process.platform !== "win32", windowsHide: true,
    });
    exitCode = await new Promise(resolve => {
        runner.once("error", error => { console.error(error.message); resolve(1); });
        runner.once("close", code => resolve(code ?? 1));
    });
} catch (error) {
    console.error(error.message);
    timings.error = error.message;
} finally {
    await stop(runner);
    await stop(server);
    mkdirSync(diagnostics, { recursive: true });
    writeFileSync(resolve(diagnostics, "harness.json"), JSON.stringify({ ...timings, seconds: (Date.now() - started) / 1000,
        scenario: process.env.E2E_SCENARIO, code: interrupted ? 130 : exitCode }, null, 2) + "\n");
}
process.exitCode = interrupted ? 130 : exitCode;
