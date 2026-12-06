import { spawnSync } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { classify, diffPaths, git, statusPaths } from "./changes.mjs";
import { checkDocumentation } from "./docs.mjs";

export function pushedChanges(input, remote, cwd = process.cwd()) {
    const paths = new Set();
    let uncertain = false;
    for (const line of input.trim().split("\n").filter(Boolean)) {
        const [localRef, localSha, remoteRef, remoteSha, extra] = line.trim().split(/\s+/);
        if (extra || ![localSha, remoteSha].every(value => /^[0-9a-f]{40,64}$/i.test(value ?? "")) || !localRef || !remoteRef) {
            uncertain = true; continue;
        }
        if (/^0+$/.test(localSha)) continue;
        try {
            if (!/^0+$/.test(remoteSha)) {
                for (const path of diffPaths(remoteSha, localSha, { cwd })) paths.add(path);
            } else {
                // First publication: inspect every commit not already present on this remote.
                const commits = git(["rev-list", localSha, "--not", `--remotes=${remote}`], cwd).trim().split("\n").filter(Boolean);
                for (const commit of commits) {
                    for (const path of statusPaths(git(["diff-tree", "--root", "-m", "--no-commit-id", "--name-status", "-r", "-z", commit], cwd))) paths.add(path);
                }
            }
        } catch { uncertain = true; }
    }
    return classify([...paths], { uncertain });
}

export function pushCommands(change, { manifest = existsSync("public/build/manifest.json") } = {}) {
    const commands = [];
    if (change.build && (change.frontend || !manifest)) commands.push(["npm", ["run", "build"]]);
    if (change.frontend) commands.push(["npm", ["run", "test:unit"]]);
    if (change.backend) commands.push(["php", ["artisan", "test"]]);
    return commands;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const change = pushedChanges(readFileSync(0, "utf8"), process.argv[2] ?? "origin");
    console.log(`Pre-push: frontend=${change.frontend}, backend=${change.backend}, diff incierto=${change.uncertain}.`);
    const errors = checkDocumentation(change.paths, { requireCoverage: !change.uncertain });
    if (errors.length) { console.error(errors.join("\n")); process.exit(1); }
    for (const [command, args] of pushCommands(change)) {
        const executable = process.platform === "win32" && command === "npm" ? "npm.cmd" : command;
        const child = spawnSync(executable, args, { stdio: "inherit", shell: process.platform === "win32" && command === "npm" });
        if (child.error) console.error(child.error.message);
        if (child.status !== 0) process.exit(child.status ?? 1);
    }
}
