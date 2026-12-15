# Variables de Entorno

## Aplicacion

- `INVITATION_EXPIRE_MINUTES`: vigencia del enlace de invitación, 4320 minutos
  (72 horas) por defecto. No cambia los 60 minutos de recuperación de contraseña.

- `APP_ENV`: fuente de verdad del comportamiento por entorno ([ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)). Valores operativos: `local` (desarrollo), `qa` (VPS compartida de pruebas/staging, ej. `kronik.josetejero.com`) y `production` (operación real; valor por defecto *fail-closed* ante ausencia o valor desconocido). Los arneses automatizados inyectan `testing` (`phpunit.xml`) y `e2e` (`playwright.config.js`); nunca se escriben en `.env`.
- `APP_KEY`: clave de cifrado. Se genera una sola vez, se respalda y no se
  comparte entre instancias.
- `APP_DEBUG`: debe ser `false` en un dominio público.
- `APP_URL`: URL HTTPS canónica.
- `APP_TIMEZONE`: zona de ejecución, normalmente `America/Mexico_City`.
- `APP_LOCALE` y `APP_FALLBACK_LOCALE`: idioma de la aplicación.

## Base de Datos

- `DB_CONNECTION`
- `DB_HOST`
- `DB_PORT`
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`

Use un usuario exclusivo por instancia y no exponga MariaDB a Internet.

## Estado de la aplicación

- `SESSION_DRIVER`: `database` por defecto.
- `SESSION_SECURE_COOKIE`: `true` cuando HTTPS esté activo.
- `CACHE_STORE`: `database` por defecto.
- `QUEUE_CONNECTION`: `database` por defecto; requiere un worker permanente.
- `FILESYSTEM_DISK`: `local`; documentos KYC quedan en almacenamiento privado.

Las tablas para sesiones, cache, jobs y jobs fallidos están incluidas en las
migraciones.

## Documentos privados y generación PDF

- `DOCUMENTOS_DISK`: disco privado; normalmente `local`.
- `DOCUMENTOS_PDF_RENDERER`: use `browsershot`.
- `DOCUMENTOS_PDF_TIMEOUT`: presupuesto compartido de medición y PDF, 55 segundos por defecto; se acota a 50 para reservar persistencia dentro del job de 55 y a 35 por subproceso. La medición ya no impone un límite independiente de 10 segundos.
- `DOCUMENTOS_MAX_UPLOAD_KB`: máximo para PDF, JPG y PNG cargados.
- `DOCUMENTOS_NODE_BINARY`, `DOCUMENTOS_NPM_BINARY`,
  `DOCUMENTOS_NODE_MODULES_PATH` y `DOCUMENTOS_CHROME_PATH`: rutas opcionales
  cuando los binarios no están en el `PATH` del worker.

El usuario del worker debe poder leer `node_modules`, ejecutar Node y Chromium y
escribir en `storage/app/private`; no use `--no-sandbox` como configuración
normal de producción.

## Testing/CI

CI usa PHP 8.3 y MariaDB 11 con:

- `DB_CONNECTION=mysql`
- `DB_DATABASE=kronik_test`
- `DB_USERNAME=kronik`
- `DB_PASSWORD=secret`

`phpunit.xml` fuerza SQLite `:memory:` para ejecuciones locales de
`php artisan test`. GitHub Actions declara explícitamente MariaDB y reemplaza
esa configuración con las variables del workflow.

## Originación

- `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA` habilita la sincronización en línea de la identidad de expedientes y tiene valor `false` por defecto. Aplicar el esquema y seguir la [migración compatible de clientes](../how-to/migrar-identidad-clientes.md) antes de habilitarla.
- En `local` y `qa` (`APP_ENV`), los flujos QA (aprobaciones, paquetes, firmas, desembolsos, fechas históricas, pagos y anticipos) quedan activos automáticamente sin banderas adicionales. En `production` los flujos QA permanecen siempre bloqueados en código.
- `ORIGINACION_APROBACIONES_HABILITADAS`: `false` por defecto; solo se evalúa cuando `APP_ENV=production` (no hace falta declararla en QA). Mantener cerrada hasta validar al operador y sus políticas. Solo `true` explícito satisface esta barrera; no omite permisos, separación de funciones, SIC, documentos ni dictámenes.
- No habilita formalización, desembolso ni pagos reales. Las pruebas positivas usan configuración aislada, nunca cambian la instalación real.

## Integraciones SIC

Las credenciales de infraestructura y Círculo de Crédito viven en `.env`.
`empresa_configuraciones.integraciones` usa un cast cifrado y la interfaz nunca
devuelve una API key completa, pero `.env` sigue siendo la fuente requerida por
los servicios SIC actuales.

En `local` y `qa` (`APP_ENV`), las consultas SIC QA, escenarios sintéticos y aprobación sintética quedan activos automáticamente en modo sandbox obligatorio. En `production` las consultas SIC permanecen cerradas hasta validar la integración productiva.

Variables actuales:

- `CIRCULO_CREDITO_HOST`.
- `CIRCULO_CREDITO_API_KEY`.
- `SIC_CA_BUNDLE` (opcional; ruta a un paquete de autoridades certificadoras de confianza sin desactivar TLS).

El geocodificador actual usa Nominatim y no consume una API key configurable.

## Correo y logs

- `COMMUNICATIONS_SEND_ENABLED`: `false` por defecto; único freno global de salida **automática** externa (Correo, SMS y WhatsApp). Activar solo tras validar entorno, proveedores, roles y consentimientos. Un canal aprobado/activo y una regla activa del equipo también son obligatorios.
- `COMMUNICATIONS_TEST_RECIPIENT`: único correo autorizado para la prueba manual en `local`/`qa` (funciona sin activar `COMMUNICATIONS_SEND_ENABLED`; bloqueada en `production`). Guardar en el entorno, nunca en Git.
- `COMMUNICATIONS_DEFAULT_LEAD_DAYS` (3) y `COMMUNICATIONS_MAX_LEAD_DAYS` (30): valor inicial y máximo de anticipación de vencimiento; el operador configura los días de cada regla/canal en la UI.
- `COMMUNICATIONS_DEFAULT_TIMEZONE` (`America/Mexico_City`), `COMMUNICATIONS_DEFAULT_WINDOW_START` (`09:00`), `COMMUNICATIONS_DEFAULT_WINDOW_END` (`20:00`), `COMMUNICATIONS_DEFAULT_DAILY_LIMIT` (1) y `COMMUNICATIONS_MAX_DAILY_LIMIT` (5): valores iniciales y máximo de las reglas, editables por equipo y canal.
- `COMMUNICATIONS_PAYMENT_VALIDITY_HOURS` (24): vigencia máxima de un candidato de pago antes del envío.
- `COMMUNICATIONS_QUEUE_STALE_MINUTES` (15) y `COMMUNICATIONS_SENDING_UNCERTAIN_MINUTES` (5): recuperación de trabajo en cola y clasificación conservadora de intento interrumpido. No reenvían automáticamente un intento incierto.
- `COMMUNICATIONS_DUE_SCHEDULE_MINUTES` (60) y `COMMUNICATIONS_DISPATCH_SCHEDULE_MINUTES` (5): frecuencia del scheduler, de 1 a 60 minutos; usar divisores de 60 para una cadencia uniforme. Requiere cron real del servidor.
- WhatsApp conserva credenciales cifradas por equipo; SMS usa exclusivamente el entorno. Consultar [canales de comunicación](canales-comunicacion.md).

### SMS LabsMobile (I1)

| Variable | Valor inicial / contrato |
| --- | --- |
| `LABSMOBILE_BASE_URL` | `https://api.labsmobile.com/json`; solo se admite ese host/ruta HTTPS, sin redirecciones. |
| `LABSMOBILE_USERNAME` | Usuario de cuenta; sin valor inicial. No se devuelve a la UI. |
| `LABSMOBILE_TOKEN` | Token API; sin valor inicial. No guardar en Git, BD, UI o auditoría. |
| `LABSMOBILE_SENDER` | Remitente autorizado; sin valor inicial. Numérico de hasta 16 dígitos o alfanumérico de hasta 11 caracteres. |
| `LABSMOBILE_REQUESTS_PER_SECOND` | 5; acotado entre 1 y 10, compartido por cuenta, saldo y envíos. |
| `LABSMOBILE_RATE_CACHE_STORE` | `database`; almacén de caché con locks compartidos por todos los workers. `array` solo en testing. |
| `COMMUNICATIONS_SMS_TEST_RECIPIENTS` | Vacía por defecto; lista separada por comas de teléfonos autorizados en formato internacional E.164 (ej. `+525512345678`) solo para pruebas manuales en `local`/`qa` (bloqueadas en `production`). Nunca guardar teléfonos personales en Git. |
| `COMMUNICATIONS_SMS_TEST_MAX_ATTEMPTS` | `5`; máximo de intentos reales de prueba SMS por equipo dentro de la ventana (acotado 1–20). |
| `COMMUNICATIONS_SMS_TEST_WINDOW_MINUTES` | `60`; duración en minutos de la ventana de intentos de prueba SMS (acotada 5–1440). |

El tráfico automático SMS se gobierna con la barrera global única `COMMUNICATIONS_SEND_ENABLED`, además de credenciales válidas, elegibilidad aprobada, canal/regla activos y consentimiento del cliente. Las banderas anteriores (`COMMUNICATIONS_SMS_SEND_ENABLED`, `COMMUNICATIONS_SMS_TEST_ENABLED`, `SIC_QA_*`, `CIRCULO_CREDITO_SANDBOX` y `ORIGINACION_*_QA_*`) fueron retiradas en el [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md).

El código usa `config()` para respetar el caché de configuración. Rotar credenciales
requiere actualizar ese caché y reiniciar workers mediante el procedimiento del
entorno; después repetir comprobación técnica. La presencia no acredita conexión
actual ni autorización de tráfico. Esta entrega no cambia `.env` ni habilita envíos.

- `MAIL_*`: configure SMTP antes de enviar correo real. `MAIL_MAILER=log` solo
  sirve para pruebas controladas.
- `LOG_CHANNEL`, `LOG_STACK` y `LOG_LEVEL`: en producción se recomienda log
  diario y evitar nivel `debug`.

Consulte [Desplegar Kronik en una VPS Debian 12](../how-to/desplegar-vps-nuevo.md)
para un ejemplo completo sin secretos reales.

### Escenarios SIC QA

En `local` y `qa` (`APP_ENV`), el catálogo por intento, las simulaciones internas y la aprobación sintética quedan disponibles automáticamente en modo sandbox obligatorio (siempre bloqueados en `production`). Contrato: [escenarios SIC QA](sic-escenarios-qa.md) y [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md).
