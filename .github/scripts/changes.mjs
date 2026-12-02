import { execFileSync } from "node:child_process";
import { appendFileSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";

export function git(args, cwd = process.cwd()) {
    return execFileSync("git", ["-c", `safe.directory=${cwd.replaceAll("\\", "/")}`, ...args], {
        cwd, encoding: "utf8", maxBuffer: 32 * 1024 * 1024,
    });
}

export function statusPaths(output) {
    const fields = output.split("\0");
    const paths = [];
    for (let index = 0; index < fields.length && fields[index];) {
        const status = fields[index++];
        const count = /^[RC]/.test(status) ? 2 : 1;
        if (!/^[ACDMRTUXB][0-9]*$/.test(status)) throw new Error("Diff Git inválido.");
        for (let n = 0; n < count; n++) {
            if (!fields[index]) throw new Error("Ruta ausente en el diff Git.");
            paths.push(fields[index++]);
        }
    }
    return [...new Set(paths)];
}

export function diffPaths(base, head, { mergeBase = false, cwd } = {}) {
    return statusPaths(git(["diff", "--name-status", "-z", "--find-renames", `${base}${mergeBase ? "..." : ".."}${head}`, "--"], cwd));
}

export function isDocumentation(path) {
    return /\.md$/i.test(path) || /^docs\//.test(path);
}

export function classify(paths, { forceFull = false, uncertain = false } = {}) {
    let frontend = false;
    let backend = false;
    let transversal = forceFull || uncertain;
    for (const path of paths) {
        if (isDocumentation(path)) continue;
        if (/^resources\/(js|css|external)\//.test(path) || (/^public\//.test(path) && !/\.php$/i.test(path))) frontend = true;
        else if (/^(app|config|database|routes)\/|^tests\/(Feature|Unit|Support|Fixtures|Concurrency)\/|^tests\/(Pest|TestCase)\.php$/.test(path)) backend = true;
        else transversal = true;
    }
    frontend ||= transversal;
    backend ||= transversal;
    const build = frontend || backend;
    return { paths, frontend, backend, build, e2e: build, full: forceFull, uncertain, transversal };
}

export function changesForEvent(event, { cwd, eventName = process.env.GITHUB_EVENT_NAME } = {}) {
    const forceFull = event.pull_request?.labels?.some(label => label.name === "ci:completo") === true;
    try {
        if (event.pull_request) return classify(diffPaths(event.pull_request.base.sha, event.pull_request.head.sha, { mergeBase: true, cwd }), { forceFull });
        if (eventName === "push" && event.before && !/^0+$/.test(event.before)) {
            return classify(diffPaths(event.before, event.after ?? "HEAD", { cwd }), { forceFull });
        }
    } catch (error) {
        console.error(`No se pudo resolver el diff; se ejecutará la ruta completa: ${error.message}`);
    }
    return classify([], { forceFull, uncertain: true });
}

export function requiredJobs(change) {
    return ["changes", "documentation", ...(change.build ? ["build", "pdf", "e2e"] : []),
        ...(change.frontend ? ["frontend"] : []), ...(change.backend ? ["backend", "concurrency"] : [])];
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const event = JSON.parse(readFileSync(process.env.GITHUB_EVENT_PATH, "utf8"));
    const change = changesForEvent(event);
    console.log(JSON.stringify(change, null, 2));
    if (process.env.GITHUB_OUTPUT) {
        for (const key of ["frontend", "backend", "build", "e2e", "full"]) appendFileSync(process.env.GITHUB_OUTPUT, `${key}=${change[key]}\n`);
    }
    if (process.env.GITHUB_STEP_SUMMARY) appendFileSync(process.env.GITHUB_STEP_SUMMARY,
        `## Selección de comprobaciones\n\nFrontend: ${change.frontend}; backend: ${change.backend}; E2E: ${change.full ? "44 (ampliada)" : change.e2e ? "22 (habitual)" : "no"}; diff incierto: ${change.uncertain}.\n`);
}
