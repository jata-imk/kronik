# Probar comunicaciones y notificaciones

La [nota original](../reference/comunicaciones-por-canales-envios-y-seguimiento.md) contiene el alcance. El [contrato de canales](../reference/canales-comunicacion.md) explica el comportamiento actual. Las pruebas automatizadas usan SQLite aislado, correo fake y HTTP fake; no contactan proveedores ni acreditados.

## Regresión local

La [experiencia unificada](../explanation/comunicaciones-experiencia-unificada.md)
añade `CommunicationExperienceTest`, pruebas de los paneles y de su layout.
Cubren estados y barreras independientes, consulta sin actividad, búsqueda mínima
autorizada, lectura exclusiva de Plantillas, recargas parciales y descarte de
respuestas anteriores. Los E2E usan controles PrimeVue por rol/nombre, confirmación
explícita, teclado y móvil claro/oscuro. La prueba humana de José sigue la
[guía del recorrido](validar-comunicaciones-unificadas.md) y se registra aparte.

La integración con main añade `ComunicacionesIntegracionMainTest`: catálogo
conjunto idempotente, reverso civil con contexto original tras cambiar equipo,
rollback ante fallo de auditoría y recordatorios sobre el calendario contractual
ajustado aunque cambie el publicado. Preparar las proyecciones derivadas al
avanzar el reloj sintético, igual que lo hace el programador, antes de exigir
cobertura completa. Esto no contabiliza devengos de negocio.

Las regresiones frontend y E2E comprueban cancelar/aceptar descarte al navegar
desde Notificaciones, selección protegida de canal/regla y limpieza forzada
al cambiar contexto. Se conservan calendario, Menubar y sidebar de main.

Usar PHP compatible con Laravel y SQLite habilitado (I1 se valida con PHP 8.3.29).
Confirmar que la ejecución usa `APP_ENV=testing`, SQLite `:memory:`, correo array,
colas fake y HTTP fake; no reutilizar la BD local para pruebas.

```powershell
php artisan test --filter='Communication|LabsMobile|SmsText|SmsTestDataCleanup|SmsMigrationInventory|CreditoPagos|OperatorNotifications'
npm run test:unit -- resources/js/Pages/Communications/Index.test.js resources/js/Components/Communications/TestPanel.test.js resources/js/Components/Notifications/OperatorNotificationBell.test.js
npm run build
$env:E2E_FRESH_DATABASE='true'
npm run test:e2e -- communications.spec.js
```

El harness E2E y `phpunit.xml` fuerzan cerrado el tráfico automático (`COMMUNICATIONS_SEND_ENABLED=false`) y mantienen cerradas las pruebas controladas (`APP_ENV=testing` / `APP_ENV=e2e`), con credenciales LabsMobile y lista blanca SMS/correo vacías. `LabsMobileSmsTestInterfaceTest` cubre permisos, simulación
local sin HTTP, aislamiento total respecto al orquestador y jobs, lista blanca
HMAC, límites por equipo y contención con `LabsMobileRequestLimiter`, resultados
(`simulated`/`accepted`/`failed`/`uncertain`) y ausencia de datos sensibles.

I4 añade `CommunicationSchemaTest` para migraciones I1–I3: instalación, rollback
y reinstalación en otra conexión SQLite en memoria, conservando correo/Meta y sin
DDL en la transacción original. La FK con nombre abreviado de I3 incluye sus
columnas al retirarse para soportar también SQLite.

`php tests/Concurrency/comunicaciones.php` requiere expresamente `APP_ENV=testing`
y MariaDB `kronik_test`; rechaza otras bases. Dos workers con conexiones distintas,
créditos diferentes y el mismo cliente disputan el cupo diario entre correo/SMS.
Otra espera se cruza con un reverso real: el worker debe cancelar sin intento y
la proyección debe conservar consistencia. Usa HTTP/correo fake, configuración
sintética de proceso y barreras de sincronización. Ejecutarlo separado de Pest y
de otros harness PHP; CI configura su MariaDB aislada. No trasladar sus banderas
temporales al entorno operativo.

El mismo harness cruza preparación del scheduler con un worker del mismo crédito:
ambos adquieren crédito antes de plantilla, incluidas las comprobaciones de FK al
insertar. Debe completar sin deadlock ni candidatos perdidos. La regresión E2E
de política espera la respuesta del POST antes de comprobar la redirección y usa
los mocks/diagnósticos de consola compartidos; conserva los pasos y las aserciones
de consulta histórica, sin depender del proveedor IP externo.
Las suites SMS bloquean HTTP no simulado. Ejecutar un solo proceso PHP de pruebas
por checkout: los fixtures documentales reutilizan `Storage::fake('local')` y
otro proceso puede limpiar sus archivos durante una prueba. Hacer la validación
focal del revisor y el pre-push de forma secuencial. También prueban doble barrera, formato
JSON/Basic Auth, saldo cero, respuesta ambigua/timeout, proveedor/correlación
previos al HTTP, máximo dos segmentos tras sustitución, exclusión compartida de
cuenta y limpieza selectiva con rollback. No ejecutan limpieza operativa.

`CommunicationReadinessTest` puede recibir `COMMUNICATION_QA_EMAIL` solo como variable temporal del proceso; si falta, usa `destinatario@example.test`. No colocar el correo personal autorizado en archivos versionados.

Casos principales: evento de pago único y reverso; recordatorio con anticipación variable por canal (tres días iniciales); lectura invalidada; propietario estable; consentimiento por equipo/canal/finalidad y cambio de contacto; activación de entorno, canal y regla; ventana, frecuencia y versión de texto; prueba técnica bloqueada con correo `log`; firma y duplicados de webhooks Meta; retiro del endpoint SMS; evento adelantado; estado aceptado distinto de entregado; aislamiento del identificador externo entre SMS y WhatsApp; plantilla Meta con texto adicional o variable vacía rechazada antes del POST; permisos y secreto cifrado.

Para ejecutar el transporte WhatsApp y sus webhooks simulados directamente:

```powershell
& 'C:\laragon\bin\php\php-8.4.27-1-Win32-vs17-x64\php.exe' -d extension=pdo_sqlite -d extension=sqlite3 vendor/bin/pest tests/Feature/CommunicationTransportTest.php tests/Feature/CommunicationWebhookTest.php --compact
```

## Revisión E2E de la pantalla

Capturas de la revisión con datos sintéticos: [escritorio](../assets/comunicaciones-desktop.png) y [móvil](../assets/comunicaciones-mobile.png).

1. Arrancar una **base QA aislada**, ejecutar las migraciones de comunicaciones, incluida la aditiva I1 y asignar permisos `read`, `manage` y `send test comunicaciones` al rol de prueba del equipo. No usar `migrate:fresh` sobre la base de trabajo.
2. Iniciar Laravel y Vite (`composer dev`) y entrar como operador autorizado. Abrir **Operación → Comunicaciones**. Revisar en escritorio y móvil las pestañas Canales, Reglas y plantillas, Consentimientos e Historial. La advertencia de entorno desactivado debe ser visible.
3. En **Canales → Correo**, confirmar que no existe un campo editable de correo remitente técnico y que los campos opcionales **Nombre visible del remitente** y **Correo para respuestas** validan en español; probar guardar con estado `testing` y confirmar que no permite activarlo hasta contar con conexión/dirección institucional listas, elegibilidad `approved` y una referencia. Configurar una regla de pago con `{nombre}`, horario y límite 1. Configurar una regla de vencimiento a cinco días, guardar y comprobar que al reabrirla conserva el valor. La vista previa debe sustituir las variables. Introducir `{importe}` o anticipación 0: debe mostrar un error en español.
4. Registrar en un cliente sintético consentimiento de correo para `operational` con referencia a evidencia protegida. Confirmar que la UI no devuelve correo ni evidencia. Revocar y confirmar que la autorización deja de estar vigente.
5. Generar un pago QA por el flujo de crédito existente. Ejecutar `php artisan comunicaciones:despachar` con `COMMUNICATIONS_SEND_ENABLED=false`: debe preparar a lo sumo una salida y registrar **cero envíos en cola o proveedores**. Repetir el comando para comprobar idempotencia.
6. Filtrar Historial por canal, evento, cliente, crédito, fecha y estado. Abrir un intento y comprobar fecha, versión, motivo y estados. Cambiar de equipo o sucursal y comprobar aislamiento. Un usuario sin permiso recibe 403.
7. Probar campana interna: asignar una solicitud a otro operador, abrir la campana y marcarla leída; el cambio de contexto no debe mostrar datos ajenos.

## Prueba real controlada de correo

El entorno local observado usa `MAIL_MAILER=log` y **no entrega correo**. Para una prueba real controlada en `local`/`qa` (ver [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)), configurar SMTP real con dominio autorizado en `MAIL_FROM_ADDRESS` (distinto de `hello@example.com`), definir `COMMUNICATIONS_TEST_RECIPIENT` con el correo personal autorizado y mantener `COMMUNICATIONS_SEND_ENABLED=false` (no hace falta abrir tráfico automático). En **Canales → Correo**, confirmar que el Paso 1 queda listo automáticamente, ajustar opcionalmente **Nombre visible del remitente** y **Correo para respuestas (`Reply-To`)**, aprobar y activar el canal del equipo, y usar **Enviar correo de prueba** en **Pruebas → Correo**. El texto no contiene datos de clientes. Registrar la aceptación SMTP y comprobar en el buzón que `From:` conserva el dominio institucional y que «Responder» dirige al `Reply-To` configurado; si el resultado es incierto, revisar el proveedor antes de repetir. La aceptación SMTP no prueba entrega ni lectura.

No activar reglas de acreditados en un entorno con datos reales hasta verificar consentimientos, remitente y políticas. SMS usa LabsMobile por entorno, con barrera independiente desactivada. I2 incorpora solo el [núcleo interno de seguimiento](../reference/seguimiento-sms.md); no existe callback SMS público. Mantener pendiente el piloto autorizado, elegibilidad, remitente y contrato de autenticidad. Para retirar datos anteriores, usar la [limpieza selectiva SMS de prueba](limpiar-sms-prueba.md). WhatsApp requiere elegibilidad de la actividad, WABA/número, plantilla aprobada en Meta y webhook firmado. Las cuentas, credenciales, aprobaciones y recepción real no están disponibles en este repositorio.

## Preparar WhatsApp Cloud API por equipo

1. En Meta, el responsable del prestamista crea la app y WABA, obtiene un número de prueba o uno dedicado y confirma que el uso financiero previsto está permitido para su cuenta. Obtiene un token con acceso a la WABA y al número, el secreto de la app y un token de verificación elegido para el webhook. Registrar la versión Graph vigente que use esa app; no copiar tokens a documentos o commits.
2. En **Operación → Comunicaciones → Canales**, configurar WhatsApp con `sender` igual al ID numérico del teléfono de Meta y secreto JSON con claves `token`, `api_version`, `waba_id`, `phone_number_id`, `app_secret` y `verify_token`. Confirmar elegibilidad y referencia del prestamista antes de activar el canal. **Comprobar conexión** consulta las plantillas sin enviar un mensaje; `checked_at` acredita solo esa consulta técnica.
3. En Meta, crear y obtener aprobación de las plantillas de pago recibido y próximo vencimiento en el idioma elegido. En **Reglas y plantillas**, registrar para cada evento el nombre y locale exactos. El cuerpo debe coincidir carácter por carácter con el único componente `BODY` de Meta, sustituyendo `{nombre}` y `{fecha_vencimiento}` por `{{1}}`, `{{2}}`, etcétera, según el orden de aparición. No agregar encabezado, pie ni botones en Meta para estas reglas. Ajustar anticipación, horario y límite diario en cada regla.
4. Registrar consentimiento WhatsApp del cliente para el propósito aplicable y verificar el teléfono con código de país. En Meta, configurar la URL HTTPS `/api/webhooks/comunicaciones/whatsapp/{team}`: GET verifica `hub.verify_token` y POST exige `X-Hub-Signature-256` calculada con `app_secret`. Confirmar que el callback usa el ID de teléfono configurado; seguir las salidas en **Historial**.
5. Para una **prueba técnica de un solo mensaje**, poner `COMMUNICATIONS_WHATSAPP_TEST_ENABLED=true` y `COMMUNICATIONS_WHATSAPP_TEST_RECIPIENT=+<código de país y número autorizado>` en el entorno QA, manteniendo `COMMUNICATIONS_SEND_ENABLED=false`. Reiniciar el proceso PHP o limpiar el caché de configuración si aplica. En **Pruebas → WhatsApp**, escribir exactamente el mismo destinatario en formato internacional y seleccionar el evento. **Enviar una prueba** usa datos ficticios y la plantilla aprobada; muestra el `wamid` solo si Meta acepta la solicitud. La ruta permite dos peticiones por hora. Comprobar el teléfono receptor y los eventos del proveedor; esta prueba no crea una salida en Historial ni prueba entrega por sí sola.
6. Para un piloto completo del flujo de negocio con datos QA y consentimiento, habilitar `COMMUNICATIONS_SEND_ENABLED` solo en QA, activar canal y regla, y ejecutar scheduler y worker de QA. Registrar por separado aceptación (`wamid`), webhook de entrega y lectura. Un HTTP 200 del POST no demuestra entrega. Si falla la consulta de plantilla o el contenido difiere, no se intenta el POST. Si el resultado del POST es incierto, revisar Meta antes de repetir para evitar duplicados.

Para abrir la interfaz contra la base SQLite QA ya migrada, iniciar Vite en una terminal con `npm run dev -- --host 127.0.0.1 --port 5174 --strictPort` y, en otra, ejecutar `.\tests\E2E\run-whatsapp-qa.ps1 -Database '<ruta absoluta de la base QA>'`. El lanzador acepta `-PhpBinary` y `-Port`, sirve solo en `127.0.0.1`, conserva los envíos automáticos desactivados y no modifica la base de trabajo. Una vez configurados canal y plantilla con credenciales de Meta en esa base QA, reiniciar el lanzador con `-WhatsAppTestRecipient '+<código de país y número autorizado>'` para habilitar exclusivamente la prueba técnica. El webhook de Meta requiere un endpoint HTTPS público independiente; el servidor local no lo sustituye.

## Regresión interna de I2

`LabsMobileAcknowledgementTest` (Unit y Feature) valida niveles, fechas UTC,
normalización estricta, correlación original, duplicados/desorden, HTTP adelantado,
rollback de auditoría y reversión de migración. Solo las pruebas llaman `record()`;
un payload sintácticamente válido no acredita autenticidad. Se simulan acuses
durante HTTP fake y se verifica que aceptación/timeout posteriores conservan
identificadores y estado sin reenvío. GET/POST públicos siguen respondiendo 404.
No usar cuenta, credenciales ni SMS reales para este recorrido.

La reversión de esquema I2 se prueba en otra conexión SQLite `:memory:` y
restaura el Schema builder al terminar. No ejecutar DDL sobre la transacción de
`RefreshDatabase`: MariaDB la confirmaría implícitamente.

## QA de I3

Para SMS/correo, redactar y activar una plantilla global antes de configurar la regla. Los textos de prueba anteriores no se migran. La edición ya no ocurre dentro de cada regla. Seguir [el procedimiento de Notificaciones](editar-notificaciones.md), que incluye previas texto/HTML, versiones exactas y PDF explícito. WhatsApp conserva el recorrido anterior. Nuevos E2E: notificaciones.spec.js; mantener regresiones communications.spec.js, documentos-editor.spec.js y consulta-versiones.spec.js.

La [guía de VPS](preparar-comunicaciones-vps.md) distingue actualización de rama,
variables, reutilización de SMTP/ZeptoMail, prueba técnica de correo y pendientes
externos de SMS/Meta. No ejecutar envíos reales como parte de la regresión I4.
