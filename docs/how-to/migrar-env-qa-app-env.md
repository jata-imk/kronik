# Migrar el `.env` de la VPS QA a `APP_ENV=qa` y retirar variables obsoletas

Esta guía acompaña al [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md). El usuario conserva acceso exclusivo por SSH a la VPS y ejecuta los comandos; nunca compartir `.env`, contraseñas, tokens, teléfonos ni correos reales en chat o Git.

## Requisitos previos

- Rama desplegada en la VPS actualizada con la entrega del Paso 3 (`APP_ENV` estandarizado).
- Confirmar que la VPS QA ya conserva explícitos (para que el cambio de `APP_ENV` no altere seguridad ni transporte):
  - `APP_DEBUG=false`
  - `SESSION_DRIVER=database`
  - `SESSION_SECURE_COOKIE=true`
  - `CACHE_STORE=database`
  - `QUEUE_CONNECTION=database`
  - `MAIL_MAILER=smtp`

## 1. Respaldar el `.env` actual fuera del árbol público

Desde la cuenta de sistema del sitio (ej. `~/htdocs/kronik.josetejero.com`):

```bash
cd ~/htdocs/kronik.josetejero.com
cp .env ~/.env.kronik-qa.bak.$(date +%F-%H%M)
chmod 600 ~/.env.kronik-qa.bak.*
```

## 2. Actualizar el código y compilar activos

```bash
git status --short --branch
git pull --ff-only origin feat/comunicaciones-notificaciones
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

No hay migraciones ni seeders nuevos en esta entrega.

## 3. Editar `.env`: cambiar `APP_ENV` y limpiar las 12 líneas obsoletas

Abre `.env` con tu editor (`nano .env`):

1. **Cambiar una sola línea:**
   ```dotenv
   APP_ENV=qa
   ```
   *(antes decía `APP_ENV=production`).*

2. **Eliminar estas 12 líneas obsoletas** (11 ya no existen en el código y `ORIGINACION_APROBACIONES_HABILITADAS` ya es automática con `APP_ENV=qa`):
   ```dotenv
   SIC_QA_HABILITADO=true
   SIC_QA_ESCENARIOS_HABILITADOS=true
   SIC_QA_APROBACION_SINTETICA_HABILITADA=true
   CIRCULO_CREDITO_SANDBOX=true
   ORIGINACION_APROBACIONES_HABILITADAS=true
   ORIGINACION_PAGOS_QA_HABILITADOS=true
   ORIGINACION_PAQUETES_QA_HABILITADOS=true
   ORIGINACION_FIRMAS_QA_HABILITADAS=true
   ORIGINACION_DESEMBOLSOS_QA_HABILITADOS=true
   ORIGINACION_ANTICIPOS_QA_HABILITADOS=true
   COMMUNICATIONS_SMS_SEND_ENABLED=false
   COMMUNICATIONS_SMS_TEST_ENABLED=true
   ```

3. **Conservar intactas:**
   - `APP_DEBUG=false`, `APP_KEY`, `APP_URL`, `DB_*`, `SESSION_*`, `CACHE_STORE`, `QUEUE_CONNECTION`, `DOCUMENTOS_*`, `MAIL_*`, `JS_LOCAL_STORAGE_KEY`, `VITE_JS_LOCAL_STORAGE_KEY`.
   - `CIRCULO_CREDITO_HOST`, `CIRCULO_CREDITO_API_KEY`.
   - `COMMUNICATIONS_SEND_ENABLED=false` (mantener cerrado en QA para evitar envíos automáticos a clientes; omitirlo tiene el mismo efecto).
   - `COMMUNICATIONS_TEST_RECIPIENT`, `COMMUNICATIONS_SMS_TEST_RECIPIENTS` y `LABSMOBILE_*` (permiten pruebas manuales controladas en `APP_ENV=qa` sin abrir tráfico automático).

## 4. Reconstruir cachés y reiniciar workers

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Si ejecutas workers de cola (`supervisorctl` / `systemd`), reinícialos después de regenerar la caché de configuración para que tomen `APP_ENV=qa`:

```bash
php artisan queue:restart
```

## 5. Verificación segura (sin exponer secretos)

Comprueba el entorno efectivo y que el modo depuración sigue apagado:

```bash
php artisan about --only=environment
```

Resultado esperado:
- `Environment`: `qa`
- `Debug Mode`: `OFF`

Comprobaciones rápidas en la interfaz (`https://kronik.josetejero.com`):

1. **Originación / Cartera:** confirmar que aprobación, paquetes, firmas, desembolsos, pagos y anticipos QA siguen disponibles sin avisos de banderas faltantes.
2. **Consultas SIC:** abrir **Nueva consulta QA** y confirmar que aparecen los servicios y el selector de escenarios QA (siempre en sandbox).
3. **Comunicaciones → Pruebas:** confirmar que **Envíos a clientes** sigue desactivado (`COMMUNICATIONS_SEND_ENABLED=false`) y que tanto **Correo de prueba** (con canal de correo aprobado y activo) como **Simular envío** / **Envío real de prueba** SMS siguen disponibles hacia tus destinos autorizados.

## 6. Plan de reversión inmediata

Si detectas cualquier anomalía durante la migración:

```bash
cp ~/.env.kronik-qa.bak.FECHA-HORA ~/htdocs/kronik.josetejero.com/.env
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```
