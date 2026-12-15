import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";

export function measure(run, jobs, suite = "sin especificar") {
    const measured = jobs.jobs.filter(job => job.conclusion !== "skipped");
    const durations = measured.map(job => ({ name: job.name, result: job.conclusion,
        runner: job.runner_name, seconds: (Date.parse(job.completed_at) - Date.parse(job.started_at)) / 1000 }));
    const start = Math.min(...measured.map(job => Date.parse(job.started_at)));
    const end = Math.max(...measured.map(job => Date.parse(job.completed_at)));
    if (!measured.length || !Number.isFinite(start) || !Number.isFinite(end)
        || durations.some(job => !Number.isFinite(job.seconds) || job.seconds < 0)) throw new Error("La medición requiere jobs terminados con tiempos válidos.");
    return { run: run.id, url: run.html_url, headSha: run.head_sha, attempt: run.run_attempt, suite,
        result: run.conclusion, successful: run.conclusion === "success", wallSeconds: (end - start) / 1000,
        firstQueueSeconds: (start - Date.parse(run.run_started_at)) / 1000,
        runnerMinutes: durations.reduce((sum, job) => sum + job.seconds, 0) / 60,
        jobs: durations };
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    if (process.argv.length < 4) throw new Error("Uso: node measure.mjs run.json jobs.json [documental|habitual|ampliada]");
    console.log(JSON.stringify(measure(JSON.parse(readFileSync(process.argv[2], "utf8")),
        JSON.parse(readFileSync(process.argv[3], "utf8")), process.argv[4]), null, 2));
}
