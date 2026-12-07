import { defineConfig, devices } from "@playwright/test";
import { fileURLToPath } from "node:url";

const root = fileURLToPath(new URL(".", import.meta.url));
const port = Number(process.env.E2E_PORT ?? 8015);
const baseURL = process.env.E2E_BASE_URL ?? `http://127.0.0.1:${port}`;
const localDatabase = fileURLToPath(
    new URL("./storage/framework/testing/kronik-e2e.sqlite", import.meta.url),
);

const cycle = process.env.E2E_HISTORICO_FIXTURES === "true" || process.env.E2E_ORIGINACION_DUAL === "true" || process.env.E2E_BULLET_FIXTURES === "true";
const e2eEnvironment = {
    APP_ENV: "e2e",
    APP_URL: baseURL,
    APP_DEBUG: "false",
    DEBUGBAR_ENABLED: "false",
    APP_KEY: "base64:VdUXfE4mVbQd4D4QnS2SGdlx1DsFJsPhlfLCMyn5LIk=",
    E2E_DATABASE: "true",
    E2E_BULLET_FIXTURES: process.env.E2E_BULLET_FIXTURES === "true" ? "true" : "false",
    E2E_ORIGINACION_DUAL: process.env.E2E_ORIGINACION_DUAL === "true" ? "true" : "false",
    ORIGINACION_APROBACIONES_HABILITADAS: cycle ? "true" : "false",
    ORIGINACION_PAQUETES_QA_HABILITADOS: cycle ? "true" : "false",
    ORIGINACION_FIRMAS_QA_HABILITADAS: cycle ? "true" : "false",
    ORIGINACION_DESEMBOLSOS_QA_HABILITADOS: cycle ? "true" : "false",
    ORIGINACION_PAGOS_QA_HABILITADOS: cycle ? "true" : "false",
    ORIGINACION_ANTICIPOS_QA_HABILITADOS: cycle ? "true" : "false",
    E2E_SIC_FIXTURES: process.env.E2E_SIC_FIXTURES === "true" ? "true" : "false",
    SIC_QA_HABILITADO: process.env.E2E_SIC_FIXTURES === "true" ? "true" : "false",
    SIC_CA_BUNDLE: "",
    CIRCULO_CREDITO_HOST: "https://services.circulodecredito.com.mx",
    CIRCULO_CREDITO_SANDBOX: "true",
    CIRCULO_CREDITO_API_KEY: "E2E-NO-PROVIDER-CREDENTIAL",
    GEOCODING_ENABLED: "false",
    DB_CONNECTION: process.env.E2E_DB_CONNECTION ?? "sqlite",
    DB_DATABASE: process.env.E2E_DB_DATABASE ?? localDatabase,
    DB_HOST: process.env.E2E_DB_HOST ?? "127.0.0.1",
    DB_PORT: process.env.E2E_DB_PORT ?? "3306",
    DB_USERNAME: process.env.E2E_DB_USERNAME ?? "",
    DB_PASSWORD: process.env.E2E_DB_PASSWORD ?? "",
    CACHE_STORE: "array",
    MAIL_MAILER: "array",
        COMMUNICATIONS_SEND_ENABLED: "false",
        COMMUNICATIONS_SMS_SEND_ENABLED: "false",
        COMMUNICATIONS_SMS_TEST_ENABLED: "false",
        COMMUNICATIONS_SMS_TEST_RECIPIENTS: "",
        LABSMOBILE_USERNAME: "",
        LABSMOBILE_TOKEN: "",
        LABSMOBILE_SENDER: "",
    QUEUE_CONNECTION: "sync",
    SESSION_DRIVER: process.env.E2E_BULLET_FIXTURES === "true" ? "database" : "file",
    SESSION_LIFETIME: process.env.E2E_BULLET_FIXTURES === "true" ? "525600" : "120",
    BCRYPT_ROUNDS: "4",
    DOCUMENTOS_NODE_BINARY: process.execPath,
    DOCUMENTOS_NPM_BINARY: "",
    DOCUMENTOS_NODE_MODULES_PATH: fileURLToPath(new URL("./node_modules", import.meta.url)),
    DOCUMENTOS_CHROME_PATH: process.env.DOCUMENTOS_CHROME_PATH ?? "",
    DOCUMENTOS_DISK: "e2e_dual",
};

export default defineConfig({
    testDir: "./tests/E2E",
    outputDir: "test-results",
    fullyParallel: false,
    workers: 1,
    timeout: 90_000,
    expect: { timeout: 15_000 },
    retries: process.env.CI ? 1 : 0,
    reporter: [["list"], ...(process.env.PLAYWRIGHT_JSON_OUTPUT_NAME ? [["json"]] : []), ["html", { open: "never" }]],
    use: {
        baseURL,
        trace: "retain-on-failure",
        screenshot: "only-on-failure",
        video: "retain-on-failure",
        locale: "es-MX",
        timezoneId: "America/Mexico_City",
    },
    projects: [
        {
            name: "chromium",
            use: { ...devices["Desktop Chrome"],
                ...(process.env.E2E_BROWSER_PATH ? { launchOptions: { executablePath: process.env.E2E_BROWSER_PATH } } : {}),
            },
        },
    ],
    webServer:
        process.env.E2E_MANAGED_SERVER === "true"
            ? undefined
            : {
                  command: `php artisan serve --host=127.0.0.1 --port=${port}`,
                  cwd: root,
                  env: { ...process.env, ...e2eEnvironment },
                  url: `${baseURL}/login`,
                  reuseExistingServer: false,
                  timeout: 120_000,
                  stdout: "pipe",
                  stderr: "pipe",
              },
    metadata: { e2eEnvironment },
});
