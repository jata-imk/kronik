import { readFileSync } from "node:fs";

export function scenarioReport(path) {
    const report = JSON.parse(readFileSync(path, "utf8"));
    const stats = report.stats;
    if (!stats || !Number.isFinite(stats.expected) || !Number.isFinite(stats.flaky)
        || !Number.isFinite(stats.skipped) || !Number.isFinite(stats.unexpected)) throw new Error("Reporte E2E incompleto.");
    return { expected: stats.expected, flaky: stats.flaky, skipped: stats.skipped, unexpected: stats.unexpected,
        valid: stats.expected + stats.flaky > 0 && stats.skipped === 0 && stats.unexpected === 0 && (report.errors?.length ?? 0) === 0 };
}
