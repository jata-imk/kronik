import { execFileSync } from "node:child_process";
import { appendFileSync, readFileSync } from "node:fs";
import { resolve } from "node:path";
import { fileURLToPath } from "node:url";
import { allShards, scenarios, shardsForScenarios } from "../../tests/E2E/suites.mjs";

// Explicit module-to-E2E mapping. Any shared, transversal, or unmapped code path
// falls back conservatively to the full habitual 22-spec suite across 6 shards.
export const moduleScenarioRules = [
    {
        name: "comunicaciones-documentos",
        scenarios: ["notificaciones"],
        patterns: [
            /^app\/Http\/Controllers\/(Communication|NotificationTemplate|OperatorNotification|PlantillaDocumento).*Controller\.php$/,
            /^app\/Http\/Requests\/(Communications|Notifications|PlantillaDocumento)\//,
            /^app\/Models\/(Communication|NotificationTemplate|OperatorNotification|PlantillaDocumento).*\.php$/,
            /^app\/Services\/(Communications|Documentos|Mail)\//,
            /^app\/Services\/(CommunicationEventService|OperatorNotificationService|TemplateHtmlView|LibreOfficeService)\.php$/,
            /^app\/Mail\//,
            /^resources\/js\/(Pages|Components)\/(Communications|Notifications|Documentos|Documents|Templates)\//,
            /^resources\/js\/Layouts\/CommunicationsLayout\.(vue|test\.js)$/,
            /^resources\/js\/Composables\/documentHistory\./,
            /^tests\/(Feature|Unit)\/(Communication|Notification|LabsMobile|Sms|OperatorNotification|PlantillaDocumento|Comunicaciones).*Test\.php$/,
            /^tests\/E2E\/(communications|notificaciones|documentos-editor|consulta-versiones)\.spec\.js$/,
        ],
    },
    {
        name: "calendario",
        scenarios: ["calendario"],
        patterns: [
            /^app\/Http\/Controllers\/CalendarioCrediticioController\.php$/,
            /^app\/Models\/CalendarioCrediticio.*\.php$/,
            /^app\/Services\/Credito\/CalendarioCrediticioService\.php$/,
            /^resources\/js\/Pages\/CalendarioCrediticio\//,
            /^tests\/(Feature|Unit)\/.*Calendario.*Test\.php$/,
            /^tests\/E2E\/calendario-crediticio\.spec\.js$/,
        ],
    },
    {
        name: "sic",
        scenarios: ["sic-resumen"],
        patterns: [
            /^app\/Http\/Controllers\/(CirculoDeCredito|HistorialCrediticio|ConsultaSic).*Controller\.php$/,
            /^app\/Services\/SICs\//,
            /^app\/Services\/ClienteConsentimientoSicService\.php$/,
            /^resources\/js\/(Pages|Components)\/HistorialCrediticio\//,
            /^tests\/(Feature|Unit)\/.*(Sic|Circulo|HistorialCrediticio).*Test\.php$/,
            /^tests\/E2E\/sic-resumen-detalle\.spec\.js$/,
        ],
    },
    {
        name: "tablero",
        scenarios: ["tablero"],
        patterns: [
            /^app\/Http\/Controllers\/TableroController\.php$/,
            /^app\/Services\/TableroService\.php$/,
            /^resources\/js\/Components\/Tablero\//,
            /^resources\/js\/Composables\/useTableroConsulta\./,
            /^tests\/(Feature|Unit)\/.*Tablero.*Test\.php$/,
            /^tests\/E2E\/tablero\.spec\.js$/,
        ],
    },
    {
        name: "clientes",
        scenarios: ["rfc", "solicitudes-cliente"],
        patterns: [
            /^app\/Http\/Controllers\/Cliente.*Controller\.php$/,
            /^app\/Http\/Requests\/(BaseCliente|.*Cliente).*Request\.php$/,
            /^app\/Services\/Cliente.*\.php$/,
            /^resources\/js\/Pages\/Clientes\//,
            /^tests\/(Feature|Unit)\/.*Cliente.*Test\.php$/,
            /^tests\/E2E\/clientes-rfc-genericos\.spec\.js$/,
        ],
    },
    {
        name: "credito-productos",
        scenarios: ["bullet", "historico", "politica", "tablero", "gracia"],
        patterns: [
            /^app\/Http\/Controllers\/(ProductoCrediticio|Credito|Pago|OriginacionPolitica).*Controller\.php$/,
            /^app\/Services\/Credito\//,
            /^app\/Services\/(OriginacionPoliticaService|ProductoVersionService)\.php$/,
            /^resources\/js\/Pages\/(ProductosCrediticios|Creditos)\//,
            /^resources\/js\/Components\/(Products|Creditos)\//,
            /^tests\/(Feature|Unit)\/.*(Producto|Credito|Bullet|Pago|OriginacionPolitica|Proyeccion|DiasGracia).*Test\.php$/,
            /^tests\/E2E\/(bullet-ciclo|productos-bullet|historico-ciclo|politica-originacion|dias-gracia)\.spec\.js$/,
        ],
    },
    {
        name: "solicitudes",
        scenarios: ["recorrido", "dual", "checklist", "solicitudes-cliente"],
        patterns: [
            /^app\/Http\/Controllers\/(Solicitud|EvaluacionSolicitud|Cumplimiento).*Controller\.php$/,
            /^app\/Services\/(Solicitud.*|RecorridoContexto)\.php$/,
            /^resources\/js\/(Pages|Components)\/Solicitudes\//,
            /^tests\/(Feature|Unit)\/.*Solicitud.*Test\.php$/,
            /^tests\/E2E\/(recorrido-solicitud|expediente-tema|solicitudes-dual|solicitudes-checklist-documental|solicitudes-cliente)\.spec\.js$/,
        ],
    },
    {
        name: "cotizaciones",
        scenarios: ["cotizaciones"],
        patterns: [
            /^app\/Http\/Controllers\/CotizacionController\.php$/,
            /^app\/Http\/Requests\/(Emitir|Simular)CotizacionRequest\.php$/,
            /^app\/Models\/Cotizacion\.php$/,
            /^app\/Policies\/CotizacionPolicy\.php$/,
            /^app\/Services\/Cotizacion(Listado)?Service\.php$/,
            /^resources\/js\/Pages\/Cotizaciones\//,
            /^tests\/(Feature|Unit)\/.*Cotizacion.*Test\.php$/,
            /^tests\/E2E\/cotizaciones\.spec\.js$/,
        ],
    },
    {
        name: "navegacion",
        scenarios: ["navegacion", "menubar-pantalla"],
        patterns: [
            /^app\/Http\/Controllers\/Menubar.*Controller\.php$/,
            /^app\/Services\/(Menubar.*|NavigationService)\.php$/,
            /^tests\/(Feature|Unit)\/.*(Menubar|Navigation|Sidebar).*Test\.php$/,
            /^tests\/E2E\/(menubar|menubar-navegacion|menubar-quitar-pantalla|sidebar)\.spec\.js$/,
        ],
    },
];

const habitualSpecToScenario = new Map(
    scenarios.flatMap(item => item.specs.map(spec => [`tests/E2E/${spec}`, item.id])),
);

export function scenariosForPath(path) {
    if (habitualSpecToScenario.has(path)) return [habitualSpecToScenario.get(path)];
    for (const rule of moduleScenarioRules) {
        if (rule.patterns.some(pattern => pattern.test(path))) return rule.scenarios;
    }
    return null;
}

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

export function classify(paths, { forceFull = false, uncertain = false, forceHabitual = false } = {}) {
    let frontend = false;
    let backend = false;
    let e2eSpecOnly = false;
    let transversal = forceFull || uncertain;
    let unmappedE2e = false;
    const matchedScenarios = new Set();

    for (const path of paths) {
        if (isDocumentation(path)) continue;
        if (habitualSpecToScenario.has(path)) {
            e2eSpecOnly = true;
            matchedScenarios.add(habitualSpecToScenario.get(path));
            continue;
        }
        if (/^resources\/(js|css|external)\//.test(path) || (/^public\//.test(path) && !/\.php$/i.test(path))) {
            frontend = true;
        } else if (/^(app|config|database|routes)\/|^tests\/(Feature|Unit|Support|Fixtures|Concurrency)\/|^tests\/(Pest|TestCase)\.php$/.test(path)) {
            backend = true;
        } else {
            transversal = true;
        }
        const mapped = scenariosForPath(path);
        if (mapped) {
            for (const id of mapped) matchedScenarios.add(id);
        } else {
            unmappedE2e = true;
        }
    }

    frontend ||= transversal;
    backend ||= transversal;
    const build = frontend || backend || e2eSpecOnly;
    const e2e = build;

    let e2eMode = "none";
    let e2eScenarios = [];
    let e2eShards = [];
    if (e2e) {
        if (forceFull) {
            e2eMode = "full";
            e2eShards = [...allShards];
        } else if (forceHabitual || transversal || uncertain || unmappedE2e || matchedScenarios.size === 0) {
            e2eMode = "habitual";
            e2eShards = [...allShards];
        } else {
            e2eMode = "selective";
            e2eScenarios = [...matchedScenarios].sort();
            e2eShards = shardsForScenarios(e2eScenarios);
        }
    }

    return {
        paths, frontend, backend, build, e2e, full: forceFull, uncertain, transversal,
        e2eMode, e2eScenarios, e2eShards,
    };
}

export function changesForEvent(event, { cwd, eventName = process.env.GITHUB_EVENT_NAME } = {}) {
    const forceFull = event.pull_request?.labels?.some(label => label.name === "ci:completo") === true;
    try {
        if (event.pull_request) {
            return classify(diffPaths(event.pull_request.base.sha, event.pull_request.head.sha, { mergeBase: true, cwd }), { forceFull });
        }
        if (eventName === "push" && event.before && !/^0+$/.test(event.before)) {
            return classify(diffPaths(event.before, event.after ?? "HEAD", { cwd }), { forceFull, forceHabitual: true });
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
        const outputs = {
            frontend: change.frontend,
            backend: change.backend,
            build: change.build,
            e2e: change.e2e,
            full: change.full,
            e2e_mode: change.e2eMode,
            e2e_scenarios: change.e2eScenarios.join(","),
            e2e_shards: JSON.stringify(change.e2eShards),
        };
        for (const [key, value] of Object.entries(outputs)) appendFileSync(process.env.GITHUB_OUTPUT, `${key}=${value}\n`);
    }
    if (process.env.GITHUB_STEP_SUMMARY) {
        const e2eSummary = change.e2eMode === "full"
            ? "44 (ampliada, 6 particiones)"
            : change.e2eMode === "habitual"
                ? "22 (habitual, 6 particiones)"
                : change.e2eMode === "selective"
                    ? `selectiva (${change.e2eScenarios.join(", ")}; particiones ${change.e2eShards.join(", ")})`
                    : "no";
        appendFileSync(process.env.GITHUB_STEP_SUMMARY,
            `## Selección de comprobaciones\n\nFrontend: ${change.frontend}; backend: ${change.backend}; E2E: ${e2eSummary}; diff incierto: ${change.uncertain}.\n`);
    }
}
