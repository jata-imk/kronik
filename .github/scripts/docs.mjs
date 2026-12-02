import { existsSync, readFileSync, statSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { changesForEvent, git, isDocumentation } from "./changes.mjs";

export function localLinks(markdown) {
    const prose = markdown.replace(/^\s*(`{3,}|~{3,})[^\n]*\n[\s\S]*?^\s*\1\s*$/gm, "").replace(/`[^`\n]*`/g, "");
    return [...prose.matchAll(/!?\[[^\]\n]*\]\((<[^>]+>|[^\s)]+)(?:\s+["'][^)]*)?\)/g),
        ...prose.matchAll(/^\s*\[[^\]]+\]:\s*(<?[^\s>]+>?)/gm)].map(match => match[1].replace(/^<|>$/g, ""))
        .filter(link => !/^(?:[a-z][a-z0-9+.-]*:|\/\/|#)/i.test(link));
}

export function checkDocumentation(paths, { cwd = process.cwd(), requireCoverage = true } = {}) {
    const errors = [];
    const hasDocumentation = paths.some(path => isDocumentation(path) || path === ".env.example");
    if (requireCoverage && paths.some(path => !isDocumentation(path)) && !hasDocumentation) {
        errors.push("Los cambios de código o configuración requieren documentación relacionada.");
    }
    const changed = new Set(paths);
    // Inspect inbound references too: deleting/renaming a target must not leave old links.
    const documents = git(["ls-files", "-z", "--", "*.md"], cwd).split("\0").filter(Boolean);
    for (const document of new Set([...documents, ...paths.filter(path => /\.md$/i.test(path))])) {
        const source = resolve(cwd, document);
        if (!existsSync(source)) continue;
        for (const link of localLinks(readFileSync(source, "utf8"))) {
            let target;
            try { target = decodeURIComponent(link.split("#")[0].split("?")[0]).replaceAll("\\", "/"); }
            catch { if (changed.has(document)) errors.push(`${document}: enlace inválido ${link}`); continue; }
            if (!target) continue;
            const absolute = target.startsWith("/") ? resolve(cwd, `.${target}`) : resolve(dirname(source), target);
            const relative = absolute.slice(resolve(cwd).length + 1).replaceAll("\\", "/");
            if ((changed.has(document) || changed.has(relative)) && (!existsSync(absolute) || !statSync(absolute))) {
                errors.push(`${document}: no existe ${link}`);
            }
        }
    }
    return [...new Set(errors)];
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const event = JSON.parse(readFileSync(process.env.GITHUB_EVENT_PATH, "utf8"));
    const change = changesForEvent(event);
    // Unknown history runs all tests, but cannot establish documentation absence.
    const errors = checkDocumentation(change.paths, { requireCoverage: !change.uncertain });
    if (errors.length) { console.error(errors.join("\n")); process.exitCode = 1; }
    else console.log("Documentación y enlaces locales afectados verificados.");
}
