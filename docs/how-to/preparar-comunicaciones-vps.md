# Preparar y probar Comunicaciones en la VPS

Esta guía prepara una validación posterior a I4. El usuario administra la VPS y
ejecuta los comandos; la revisión del repositorio no acredita despliegue,
scheduler/worker activos, entrega real ni elegibilidad del proveedor.

## Comprobar primero la rama instalada

Desde el directorio de Kronik, sin mostrar `.env` ni credenciales:

```bash
git status --short --branch
git branch --show-current
git rev-parse HEAD
```

El destino de I0–I4 es `feat/comunicaciones-notificaciones`, la rama original de
Bryan. Ya incorpora main `217acef` mediante la
[PR #98](https://github.com/jata-imk/kronik/pull/98), merge `9ab3d20`, conservando
ambos trabajos. Código `337704a` con revisión medium y
[CI #320 aprobados](https://github.com/jata-imk/kronik/actions/runs/46047923792).
La [Agent Note](../agent-notes/comunicaciones-notificaciones.md) enlaza el SHA y
CI del cierre documental del destino. Este resultado acredita el repositorio;
no confirma actualización ni ejecución del servidor. Si la VPS usa `main` u otra
rama, compartir rama/SHA para preparar un cambio autorizado con esa evidencia.
La integración del repositorio no autoriza cambiar la rama del servidor.
La rama `feat/comunicaciones-whatsapp` contiene otro trabajo de Bryan y tampoco
forma parte de esta consolidación.

Solo si el checkout autorizado de la VPS ya corresponde al destino, está limpio
y se han revisado los respaldos y el plan de actualización:

```bash
git pull --ff-only origin feat/comunicaciones-notificaciones
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate:status
php artisan migrate --pretend
```

`--pretend` muestra SQL, pero no simula una base con los cambios aplicados:
Laravel devuelve vacías incluso las consultas de lectura. La migración
`2026_11_20_100200_register_communications_module` llama a los seeders del catálogo
y del menú en ese orden; en simulación el segundo puede detenerse con
«Falta el módulo dashboard». No demuestra que ese módulo falte en la BD real
ni requiere ejecutar seeders manualmente. El mismo límite afecta a la migración
de Notificaciones, que también registra el catálogo/menú. Una salida interrumpida
no acredita las migraciones posteriores ni completa la revisión SQL.

Si ocurre, revisar los archivos pendientes y su evidencia de instalación real
aislada; no usar seeders generales, modificar tablas ni marcar migraciones como
ejecutadas para completar la simulación. Antes de migrar tras actualizar código,
limpiar la caché de rutas (`php artisan route:clear`) para que los seeders de
menú invocados por migraciones históricas lean las rutas vigentes. Tras revisar
esos efectos, con respaldo y `COMMUNICATIONS_SEND_ENABLED=false`, aplicar
`php artisan migrate --force` y comprobar `php artisan migrate:status`. Si falla
la ejecución real, conservar toda la salida y revisar antes de repetir o
revertir: el DDL de MariaDB puede quedar aplicado parcialmente.

Revisar la salida antes de aplicar `php artisan migrate --force`. Las adiciones
SMS I1/I2 y Notificaciones I3 no hacen backfill ni convierten textos desechables.
El registro de módulos/menús no concede los permisos nuevos a roles existentes.
Asignar explícitamente los permisos autorizados por equipo. No ejecutar
`migrate:fresh`, seeders generales ni limpieza de datos/jobs como parte del despliegue.

Permisos del módulo: `read comunicaciones`, `manage comunicaciones` y
`send test comunicaciones`. El catálogo global usa acciones independientes
`read`, `create`, `update`, `version`, `activate` y `retire` sobre
`plantillas-notificaciones`; no exige Super Admin. Registrar o revocar
consentimiento requiere además autorización para actualizar al cliente de la sucursal.

## Variables y credenciales

José confirmó el 27/11/2026 que dispone de las credenciales del correo existente
y de LabsMobile. Su disponibilidad no acredita conexión, saldo, ruta ni recepción;
no compartirlas en el chat, Git o capturas. El piloto SMS conserva las condiciones
indicadas más abajo; esta confirmación no abre las barreras de envío.

Mantener inicialmente (con `APP_ENV=qa` en la VPS QA, ver [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md) y [migración del `.env`](migrar-env-qa-app-env.md)):

```dotenv
APP_ENV=qa
COMMUNICATIONS_SEND_ENABLED=false
COMMUNICATIONS_TEST_RECIPIENT=correo-personal-autorizado@example.test
```

Sustituir el destinatario sintético por el correo que el usuario autorice, solo
en el entorno. El catálogo completo está en [variables de entorno](../reference/variables-entorno.md).

### Correo: reutilizar el SMTP existente, incluido ZeptoMail

Comunicaciones utiliza el mismo mailer Laravel que los correos de acceso.
**Si el SMTP de la VPS ya está configurado para ZeptoMail, reutiliza exactamente
esas credenciales**; no crea otra cuenta ni otro almacenamiento de secretos.

| Variable existente | Qué conservar/comprobar |
| --- | --- |
| `MAIL_MAILER` | `smtp` para entrega SMTP; `log`/`array` no entregan. |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME` | Los valores que ya funcionan con el proveedor. No sustituirlos por los de desarrollo. |
| `MAIL_USERNAME`, `MAIL_PASSWORD` | Las credenciales actuales del SMTP, sin copiarlas a Git o a la UI. |
| `MAIL_URL` | Si existe, revisar su precedencia en la configuración instalada antes de cambiar variables individuales. |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Remitente institucional verificado para todos los correos de Kronik, incluido Comunicaciones (`From:` no editable desde la UI; `hello@example.com` se considera no configurado). `MAIL_FROM_NAME` sirve como respaldo del nombre visible cuando no hay nombre de empresa ni personalización en el canal. |

No hace falta una variable `ZEPTOMAIL_*` nueva. No cambiar la configuración
existente de sesiones o colas a partir de un ejemplo. Conservar también la zona
horaria de la instalación: I4 cuenta el día de la regla en la zona de los
timestamps almacenados, sin convertir históricos.

### SMS: configuración preparada, piloto pendiente

```dotenv
LABSMOBILE_BASE_URL=https://api.labsmobile.com/json
LABSMOBILE_USERNAME=
LABSMOBILE_TOKEN=
LABSMOBILE_SENDER=
LABSMOBILE_REQUESTS_PER_SECOND=5
LABSMOBILE_RATE_CACHE_STORE=database
COMMUNICATIONS_SMS_TEST_RECIPIENTS=
COMMUNICATIONS_SMS_TEST_MAX_ATTEMPTS=5
COMMUNICATIONS_SMS_TEST_WINDOW_MINUTES=60
```

Usuario/token/remitente deben venir de la cuenta y ruta autorizadas, no de valores
inventados (usar el **token API** generado en LabsMobile, nunca la contraseña de
acceso al panel). El almacén del limitador debe existir y compartir locks entre
todos los workers; `array` solo sirve en pruebas. Con `COMMUNICATIONS_SEND_ENABLED=false`
puede comprobarse la conexión consultando saldo, sin enviar SMS; saldo cero no
demuestra capacidad de envío ni elegibilidad.

Para ejecutar una **prueba SMS controlada desde la interfaz en QA** sin abrir
reglas ni tráfico automático (ver [ADR 0056](../explanation/adr-0056-modo-prueba-sms-aislado.md) y [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)):

1. Confirmar `APP_ENV=qa` y mantener `COMMUNICATIONS_SEND_ENABLED=false`.
2. Configurar `LABSMOBILE_USERNAME`, `LABSMOBILE_TOKEN`, `LABSMOBILE_SENDER` y
   `COMMUNICATIONS_SMS_TEST_RECIPIENTS=+52...` (solo teléfonos propios
   autorizados en formato E.164, sin guardarlos en Git). En `APP_ENV=qa` el modo
   de pruebas controladas queda activo automáticamente (y siempre bloqueado en `production`).
3. Regenerar cachés de configuración y rutas (indispensable para que Ziggy
   conozca las rutas nuevas) y recargar workers: `php artisan route:clear &&
   php artisan route:cache && php artisan config:cache && php artisan
   view:cache && php artisan queue:restart`.
4. En **Comunicaciones → Canales → SMS**, guardar el canal en **En preparación
   para pruebas** (sin activarlo en el equipo).
5. En **Comunicaciones → Pruebas → SMS**:
   - Probar **Comprobar conexión** (`GET /json/balance`, sin envío).
   - Probar **Simular envío** (sin salir a LabsMobile ni consumir saldo).
   - Ejecutar **Enviar SMS a mi teléfono de prueba**, revisar la confirmación
     con teléfono enmascarado y confirmar el envío real.
6. Anotar fecha, entorno, referencia de correlación y si el mensaje llegó
   físicamente al teléfono (la aceptación de LabsMobile no acredita entrega
   física). Ante resultado incierto, revisar el teléfono y el panel de
   LabsMobile antes de repetir.

**No habilitar `COMMUNICATIONS_SEND_ENABLED=true` con el canal SMS aprobado y activo para tráfico automático.** Falta confirmar el contrato de autenticidad y completar la
recepción externa correspondiente (I2 externo). No configurar `ackurl`, un
webhook permisivo o una consulta de estado supuesta. Cuenta, remitente, ruta
mexicana/OMV, tarifas, presupuesto y números autorizados también requieren
evidencia. El [procedimiento de piloto](../explanation/integracion-sms-labsmobile.md#piloto-y-criterios-propuestos)
define escenarios y mediciones, sin autorizar su ejecución.

### WhatsApp: conservar la configuración Meta por equipo

Esta rama no incorpora el piloto adicional de `feat/comunicaciones-whatsapp`.
El contrato existente guarda cifrados en el canal `token`, `api_version`,
`phone_number_id`, `waba_id`, `app_secret` y `verify_token`. No se añadieron
variables `WHATSAPP_*` ni se trasladaron esos secretos al entorno en I4.
El ID del remitente debe coincidir con el de la configuración; WABA/número,
elegibilidad y plantilla/idioma/texto aprobados requieren comprobación externa.
El endpoint Meta mantiene su verificación y firma. Una plantilla local no
publica ni aprueba una plantilla en Meta.

## Configuración efectiva, cola y programador

Después de cualquier cambio aprobado en `.env`:

```bash
php artisan config:cache
php artisan queue:restart
php artisan schedule:list
```

`queue:restart` solicita recarga a workers ya administrados; no instala ni inicia
un servicio. Confirmar el driver/servicio real y revisar su salida mediante el
mecanismo del servidor. El job de envío tiene un intento y timeout de 60 segundos;
el `retry_after` debe exceder el timeout y deben existir las tablas/infraestructura
del driver configurado. Los comandos registrados en `schedule:list` no prueban
que cron esté ejecutándolos. Pedir/revisar la evidencia del programador y del
worker antes de probar salidas automáticas. No purgar colas compartidas.

## Prueba controlada inicial de correo

1. Confirmar `APP_ENV=qa`, `MAIL_MAILER=smtp`, una dirección verificada en `MAIL_FROM_ADDRESS` (distinta de `hello@example.com`) y mantener `COMMUNICATIONS_SEND_ENABLED=false` (ya no hace falta abrir tráfico automático para enviar un correo de prueba autorizado). No usar datos de acreditados reales.
2. Con permisos `read/manage/send test comunicaciones`, abrir **Comunicaciones → Canales → Correo** y verificar que el Paso 1 (**Conexión**) aparezca completado automáticamente; opcionalmente personalizar **Nombre visible del remitente** y **Correo para respuestas (`Reply-To`)**, y guardar el canal en estado **En preparación para pruebas** (`testing`) o **Aprobado** (`approved`) (para pruebas controladas en `local`/`qa`, en paridad con SMS, no hace falta activar el canal del equipo ni abrir tráfico automático).
3. Configurar `COMMUNICATIONS_TEST_RECIPIENT` con el correo personal autorizado,
   regenerar caché de configuración (`php artisan config:cache`) y recargar workers si aplica.
4. En **Comunicaciones → Pruebas → Correo**, usar **Enviar correo de prueba** con ese mismo destinatario. El endpoint solo
   admite correo hacia el destinatario autorizado y no contiene datos de clientes.
5. Registrar aceptación técnica, hora y observación del buzón. Aceptación SMTP no
   equivale a entrega ni lectura. Ante resultado incierto, revisar el proveedor
   antes de repetir; no interpretar la falta de confirmación como permiso de reenvío.

Para probar el flujo automático, preparar después clientes/contactos sintéticos
autorizados, consentimiento efectivo, plantilla global activa y regla compatible.
Seguir [QA de Comunicaciones](probar-comunicaciones.md) y
[edición de Notificaciones](editar-notificaciones.md). Un cambio de contacto exige
nueva autorización; la consulta distingue ese estado de «Vigente» y «Revocado».
Registrar rama/SHA, entorno y resultados: no atribuir a la VPS las pruebas locales
o el CI de I4.
