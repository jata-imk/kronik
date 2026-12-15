# ADR 0057: Estandarización de entornos con `APP_ENV` y modelo en 2 capas

- **Fecha:** 2026-12-10
- **Estado:** Aceptado
- **Relacionado con:** [ADR 0014](adr-0014-politicas-y-aprobacion-originacion.md), [ADR 0015](adr-0015-paquete-contractual-qa.md), [ADR 0018](adr-0018-firma-digitalizada-qa.md), [ADR 0019](adr-0019-desembolso-manual-qa.md), [ADR 0020](adr-0020-pagos-manuales-qa.md), [ADR 0022](adr-0022-sic-qa-evidencia.md), [ADR 0023](adr-0023-anticipos-liquidacion-qa.md), [ADR 0024](adr-0024-reinicio-integral-qa.md), [ADR 0043](adr-0043-escenarios-sic-qa.md), [ADR 0045](adr-0045-fechas-efectivas-captura-historica.md), [ADR 0050](adr-0050-proveedor-sms-labsmobile.md), [ADR 0056](adr-0056-modo-prueba-sms-aislado.md)

## Contexto

Durante la implementación incremental de Originación, Cartera, SIC y Comunicaciones se acumularon **13 banderas de entorno** (`ORIGINACION_*_QA_*`, `SIC_QA_*`, `CIRCULO_CREDITO_SANDBOX`, `COMMUNICATIONS_SEND_ENABLED`, `COMMUNICATIONS_SMS_SEND_ENABLED`, `COMMUNICATIONS_SMS_TEST_ENABLED`) mientras `APP_ENV` apenas gobernaba esos módulos.

Además, la VPS compartida de QA (`kronik.josetejero.com`) operaba históricamente con `APP_ENV=production` y todas las banderas QA encendidas en `.env`, lo cual:

1. Multiplicaba variables con nombres similares fáciles de confundir u olvidar al desplegar.
2. Obligaba a mantener una excepción en `dev:reset-data` para permitir `--minimal` bajo `APP_ENV=production`.
3. Acoplaba la prueba manual de correo a `COMMUNICATIONS_SEND_ENABLED=true` (abriendo tráfico automático) y duplicaba el freno de tráfico automático SMS (`COMMUNICATIONS_SMS_SEND_ENABLED`) pese a que cada canal ya posee credenciales, estado de elegibilidad y activación por equipo en base de datos.

## Decisión

Adoptar un **modelo limpio en 2 capas** usando únicamente los mecanismos nativos de Laravel (`config/*.php`, `config()` y `app()->environment()` / `app()->isProduction()`), sin capas paralelas ni clases envoltorio adicionales.

### Capa 1 — `APP_ENV` como fuente de verdad del comportamiento por entorno

Para operar instalaciones reales solo existen **3 valores operativos** de `APP_ENV`:

- `local`: estación de desarrollo del equipo.
- `qa`: instalación compartida de pruebas/staging (como `kronik.josetejero.com`). Cumple el rol de staging; no se mantiene un entorno `staging` separado.
- `production`: operación real con clientes y dinero reales. También es el comportamiento por defecto (*fail-closed*) ante ausencia o valor desconocido de `APP_ENV`.

Adicionalmente se conservan los **2 valores internos de pruebas automatizadas** (inyectados únicamente por los arneses, nunca escritos en `.env`):

- `testing`: `phpunit.xml` (aislado y cerrado por defecto; cada prueba activa explícitamente lo que ejercita).
- `e2e`: `playwright.config.js` / `tests/E2E/prepare.js` (habilita Originación QA para las suites de navegador, habilita SIC QA solo bajo `E2E_SIC_FIXTURES` o `E2E_SIC_RESUMEN`, protege los `E2e*Seeder` y mantiene cerrados los envíos externos).

#### Matriz normativa por `APP_ENV`

| Capacidad / Clave `config()` | `local` | `qa` | `production` (o desconocido) | `testing` | `e2e` |
| --- | --- | --- | --- | --- | --- |
| `originacion.qa_habilitado` (paquetes, firmas, desembolsos, fechas pasadas, pagos y anticipos QA) | `true` | `true` | **`false` (bloqueado siempre)** | `false` | `true` |
| `originacion.aprobaciones_habilitadas` | `true` | `true` | `ORIGINACION_APROBACIONES_HABILITADAS` (`false` por defecto) | `false` | `true` |
| `sic.qa_habilitado` (consultas QA, escenarios sintéticos y aprobación sintética) | `true` | `true` | **`false` (bloqueado siempre)** | `false` | `E2E_SIC_FIXTURES \|\| E2E_SIC_RESUMEN` |
| `sic.sandbox` | **`true`** | **`true`** | **`true`** (SIC productivo sigue cerrado) | **`true`** | **`true`** |
| `comunicaciones.send_enabled` (tráfico **automático** externo) | `COMMUNICATIONS_SEND_ENABLED` (`false`) | `COMMUNICATIONS_SEND_ENABLED` (`false`) | `COMMUNICATIONS_SEND_ENABLED` (`false`) | `false` (forzado) | `false` (forzado) |
| `comunicaciones.controlled_tests_enabled` (pruebas manuales Correo + SMS real a lista blanca) | `true` | `true` | **`false` (bloqueado siempre)** | `false` | `false` |
| `dev:reset-data` (mutaciones) | Directo con `--confirm-qa` | Solo `--minimal` / `--resume-cleanup` + modo mantenimiento + `--confirm-qa` | **Bloqueado siempre** | Directo con `--confirm-qa` | Bloqueado |
| `comunicaciones:limpiar-sms-prueba --apply` | Directo con `--confirm-qa` y `send_enabled=false` | Modo mantenimiento + `--confirm-qa` y `send_enabled=false` | **Bloqueado siempre** | Directo con `--confirm-qa` y `send_enabled=false` | Bloqueado |

Como defensa en profundidad, todos los servicios y controladores de flujos QA y pruebas controladas verifican además `! app()->isProduction()`, de modo que ni siquiera una mutación en memoria de `config()` pueda abrir atajos QA bajo `APP_ENV=production`.

### Capa 2 — Solo controles operativos mínimos reales

1. **Credenciales del proveedor:** la ausencia de credenciales mantiene inactiva la integración o canal (`CIRCULO_CREDITO_API_KEY`, `MAIL_*`, `LABSMOBILE_*`).
2. **Destinatarios autorizados y cuotas de prueba:** `COMMUNICATIONS_TEST_RECIPIENT`, `COMMUNICATIONS_SMS_TEST_RECIPIENTS`, `COMMUNICATIONS_SMS_TEST_MAX_ATTEMPTS` y `COMMUNICATIONS_SMS_TEST_WINDOW_MINUTES`. En `local`/`qa` permiten probar Correo y SMS manualmente hacia destinos autorizados sin activar tráfico automático.
3. **Solo dos frenos críticos opcionales** (ambos `false` por defecto; innecesarios en `.env` de QA):
   - `COMMUNICATIONS_SEND_ENABLED`: único freno global para envíos **automáticos** externos (Correo, SMS y WhatsApp). Cada canal sigue requiriendo además credenciales válidas, aprobación de elegibilidad, activación en el equipo, regla activa y consentimiento del cliente.
   - `ORIGINACION_APROBACIONES_HABILITADAS`: evaluado únicamente cuando `APP_ENV=production` para impedir aprobaciones productivas antes de validar políticas con el operador.

### Variables retiradas (11)

Se eliminan del código, de `config/`, de `.env.example` y de los arneses de prueba:

- **Originación y Cartera (5):** `ORIGINACION_PAQUETES_QA_HABILITADOS`, `ORIGINACION_FIRMAS_QA_HABILITADAS`, `ORIGINACION_DESEMBOLSOS_QA_HABILITADOS`, `ORIGINACION_PAGOS_QA_HABILITADOS`, `ORIGINACION_ANTICIPOS_QA_HABILITADOS`.
- **SIC (4):** `SIC_QA_HABILITADO`, `SIC_QA_ESCENARIOS_HABILITADOS`, `SIC_QA_APROBACION_SINTETICA_HABILITADA`, `CIRCULO_CREDITO_SANDBOX`.
- **Comunicaciones (2):** `COMMUNICATIONS_SMS_SEND_ENABLED`, `COMMUNICATIONS_SMS_TEST_ENABLED`.

### Regla para futuras integraciones

1. Derivar comportamientos de desarrollo/QA/sandbox directamente de `APP_ENV` en `config/*.php`, fallando cerrado ante `production` o valores desconocidos.
2. **Nunca** crear variables `*_QA_*` por pantalla, acción o canal.
3. Conservar en `.env` solo credenciales, destinos de prueba autorizados y, únicamente cuando exista impacto regulatorio o financiero directo en producción, un freno claro por superficie crítica.

### Auditoría

Esta decisión estandariza la evaluación de entorno y retira banderas redundantes sin introducir nuevas acciones de negocio ni cambiar transiciones auditables. Se conservan intactos los eventos existentes en [la matriz de auditoría](../reference/auditoria-eventos.md), su actor/sujeto, el aislamiento por equipo y sucursal y la ausencia de secretos o datos personales.

## Consecuencias

- **Positivas:** `.env` de QA pasa de 12 banderas manuales a `APP_ENV=qa` más credenciales y destinatarios autorizados; `dev:reset-data` y `comunicaciones:limpiar-sms-prueba` bloquean completamente `APP_ENV=production`; las pruebas manuales de correo y SMS funcionan en `qa` sin abrir tráfico automático; los arneses `phpunit.xml` y `playwright.config.js` quedan más simples.
- **Compromisos:** Las instalaciones QA existentes que operaban con `APP_ENV=production` deben migrar a `APP_ENV=qa` siguiendo [la guía de migración del `.env` en VPS QA](../how-to/migrar-env-qa-app-env.md) para conservar activos los flujos QA y `dev:reset-data --minimal`.
- **Sustitución histórica:** Las banderas específicas documentadas en ADRs 0014, 0015, 0018, 0019, 0020, 0022, 0023, 0024, 0043, 0045, 0050 y 0056 se sustituyen por este contrato; esos ADR conservan su valor histórico de diseño de dominio y seguridad.
