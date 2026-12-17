# Plantillas globales de comunicaciones

I3 administra SMS y correo dentro de Comunicaciones. Una instalación corresponde a
una financiera; los equipos son contextos de permisos y operación. Las plantillas
no pertenecen a equipos ni tienen variantes privadas. WhatsApp conserva sus reglas
y comprobaciones Meta anteriores.

## Catálogo y autorización

Se permiten varias plantillas globales por evento y canal. La clave, el canal y el
evento son estables. Eventos disponibles: pago recibido, próximo vencimiento,
crédito desembolsado y crédito liquidado.
Los permisos independientes de `plantillas-notificaciones` son `read`, `create`,
`update`, `version`, `activate` y `retire`. No exige Super Admin ni permisos
de documentos. Gate los evalúa en el equipo autorizado, sin convertirlo en dueño
del recurso. La navegación ofrece una sola entrada Comunicaciones y el catálogo
aparece en Plantillas. Su lectura no requiere lectura de la operación del equipo.
Las rutas `notificaciones.*` y sus parámetros se conservan para enlaces directos,
historial, versiones y permisos. La cabecera compartida no fusiona sus datos.

El listado y las versiones se paginan de diez en diez. `plantilla_id`,
`version_id` y `modo=consulta|edicion` resuelven el ID exacto independientemente
de filtros y páginas. Una versión ajena devuelve 404. Consulta reutiliza el
formulario sin guardar, insertar variables ni ofrecer controles internos de edición.

La navegación protegida comparte las guardas de los formularios de main.
Cambiar plantilla, versión, modo o iniciar otro borrador exige confirmar el
descarte cuando hay captura pendiente; cancelar conserva texto y errores.
Guardar correctamente establece una nueva base limpia. Las recargas con la
misma identidad conservan la captura; cambiar contexto o capacidad limpia el
formulario y las previas sin ofrecer esa captura bajo el nuevo contexto.

Con el sidebar visible, los campos conservan el ancho de su columna sin
solaparse. El panel de variables pasa debajo del contenido hasta disponer del
ancho de escritorio amplio; se comprueba a 1024, 1280 y 1536 píxeles, además
del recorrido móvil. No cambia el contenido ni la autorización del editor.

## Versiones y uso

Una versión borrador es editable. Activa y retirada conservan contenido, formato,
asunto, hash y resumen inmutables. Para modificar una redacción se duplica una
versión exacta en un borrador numerado. Activar retira la activa anterior de esa
misma plantilla. Retirar no borra el historial ni permite reactivarlo.

Las reglas SMS/correo eligen una plantilla compatible y utilizan su versión activa.
Horario, anticipación, consentimiento, límites y elegibilidad siguen operando por
su contexto original. Una regla sin selección o cuya plantilla quedó sin versión activa puede desactivarse
sin elegir reemplazo; volver a habilitarla exige una plantilla compatible activa.
No se copia el texto a cada equipo ni se modifica una
plantilla mediante el permiso de gestionar reglas.

Cada salida conserva `notification_template_version_id`; al intentar el envío,
`message_snapshot` guarda cifrados asunto, cuerpo definitivo, formato y variables.
No se serializa en props ni en auditoría. El formato pasa explícitamente al
transporte junto al cuerpo preparado; no se consulta de nuevo una versión activa
mutable después de iniciar el intento.

Activar una sustituta, retirar o cambiar la selección cancela salidas preparadas
y en cola que todavía no tienen intento. Las filas se conservan y su unicidad por
evento/canal evita recrear el aviso. Los intentos iniciados, aceptados o inciertos
conservan su evidencia y nunca se reenvían por el cambio. Plantilla, regla, versión
y salida se revalidan bajo bloqueos; estado y auditoría comparten transacción.

## Texto, HTML y variables

SMS persiste texto plano; correo elige texto o HTML. Las variables permitidas se resuelven dinámicamente por evento desde `CommunicationEventCatalog` de forma uniforme en todos los canales (Correo, SMS y WhatsApp) y se reflejan en el panel lateral junto con su ejemplo y consumo aproximado de caracteres (`consumo_aproximado`):
- **Todos los eventos (`payment_received`, `upcoming_due`, `credit_disbursed`, `credit_settled`):** `{nombre}` (primer nombre del titular, `~6–15 caracteres`), la fecha propia del evento (`{fecha_pago}`, `{fecha_vencimiento}`, `{fecha_desembolso}` o `{fecha_liquidacion}`, `10 caracteres`) y `{folio_credito}` (folio del crédito, `~12–16 caracteres`).
- **Eventos transaccionales (`payment_received`, `credit_disbursed`, `credit_settled`) en todos los canales:** `{monto}` (importe confirmado de la operación desde evidencia original, `~8–14 caracteres`). `upcoming_due` no habilita `{monto}`.

El editor muestra una guía en vivo de límites (SMS: máximo 2 segmentos al sustituir los datos reales — hasta 306 caracteres estándar o 134 con acentos o símbolos especiales; Correo texto plano: asunto 160 / cuerpo 2,000 caracteres) y ofrece pestañas segmentadas `Editor | Vista previa` para alternar entre redactar y revisar la previsualización sin ocupar espacio vertical adicional.

No se habilita el catálogo documental, expresiones ni propiedades arbitrarias.
Una variable utilizada sin dato produce un error legible en español.

Texto conserva acentos, saltos y entidades literales. HTML se sanea mediante el
compilador documental y sustituye valores escapados. El correo HTML admite formato
de texto del editor; no incluye imágenes privadas ni paginación. Su presentación
coincide con el HTML preparado para el Mailable. Correo de texto conserva la vista
de texto y SMTP; su parte MIME de texto conserva entidades y etiquetas literales sin aplicar escape HTML. Aceptación no acredita entrega al buzón.

La previa SMS mide el texto sintético ya sustituido mediante `SmsText`. Informa
codificación, unidades y segmentos estimados. El backend vuelve a medir el mensaje
real antes del intento y cancela si excede dos segmentos, sin truncar ni quitar
acentos. La muestra no demuestra facturación ni longitud de todos los destinatarios.

## Previsualización

GET de versión guardada requiere lectura y utiliza el ID exacto. POST de borrador
nuevo exige creación; con `version_id`, exige edición de un borrador efectivo.
Las previas usan datos sintéticos y no persisten recursos de negocio, documentos
ni salidas. Texto/HTML no resuelven renderer PDF, Chromium ni transportes.

El HTML aparece en iframe con sandbox sin capacidades y CSP restrictiva:
sin scripts, formularios, navegación, conexiones ni recursos externos. Los
documentos reutilizan recursos privados verificados y fuentes locales embebidas;
la consulta no concede acceso adicional a la biblioteca. Las respuestas no se
almacenan en caché. Cambiar contenido, selección, modo, permisos o contexto limpia
la previa, aborta peticiones y descarta respuestas tardías.

### Correos del sistema (solo lectura)

Dentro de **Comunicaciones → Plantillas**, el selector secundario **Correos del sistema** (`?origen=sistema&correo_sistema=invitacion|recuperacion|verificacion`) permite consultar en modo estrictamente solo lectura los correos transaccionales fijos de acceso y seguridad activos en Kronik (`SystemMailCatalog` sobre `AccountMailFactory`): **Invitación de cuenta**, **Recuperación de contraseña** y **Verificación de correo**.

- Exige únicamente `read plantillas-notificaciones` y nunca ofrece controles de creación, edición o envío.
- Sirve su vista previa mediante `GET /comunicaciones/notificaciones/sistema/{key}/previsualizar` (`Cache-Control: private, no-store`), alternando **Diseño visual (HTML)** en `iframe` sandboxed con la misma CSP estricta (`TemplateHtmlView::withStrictCsp`) y **Texto plano**, con datos ficticios y enlaces no utilizables (`preview.example.invalid`, `SOLO-VISTA-PREVIA`) sin consultar usuarios ni emitir tokens reales.
- Estos correos conservan su motor transaccional independiente (exentos de `COMMUNICATIONS_SEND_ENABLED` y de consentimientos de clientes). El código heredado inactivo de invitaciones de equipo de Jetstream (`team-invitation.blade.php` y `InviteTeamMember`) fue retirado; las rutas históricas `team-invitations/*` conservan su bloqueo `404`.

## Migración y límites

`2026_11_26_100000` añade catálogo/versiones y referencias nullable a reglas/salidas.
No convierte textos desechables ni rellena salidas anteriores. Las reglas SMS/correo
sin selección necesitan elegir una plantilla activa; no hay fallback al texto
antiguo. Las tablas se clasifican en el reinicio QA. No se ejecuta limpieza operativa.

El freno global `COMMUNICATIONS_SEND_ENABLED=false` permanece cerrado (ver [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)). I2 conserva únicamente su núcleo
interno; recepción autenticada, cuenta/ruta y piloto siguen pendientes. No se
implementa Integraciones. Ver [canales](canales-comunicacion.md),
[seguimiento SMS](seguimiento-sms.md), [decisión I3](../explanation/adr-0051-notificaciones-globales-y-previas-html.md),
[arquitectura extensible](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md)
y [procedimiento de edición](../how-to/editar-notificaciones.md).
