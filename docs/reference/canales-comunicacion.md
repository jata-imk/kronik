# Canales externos de comunicación

I1 sustituye directamente Infobip por LabsMobile en desarrollo/QA, conforme al
[ADR 0050](../explanation/adr-0050-proveedor-sms-labsmobile.md). No existe migración
histórica ni convivencia de proveedores. I2 implementa el [núcleo interno de seguimiento](seguimiento-sms.md)
con pruebas sintéticas; recepción autenticada externa pendiente. I3 incorpora el [catálogo global de Notificaciones](plantillas-notificaciones.md) para SMS y correo.
I4 corrige los hallazgos del barrido conjunto; su evidencia e integración constan
en la [Agent Note](../agent-notes/comunicaciones-notificaciones.md). El piloto externo
sigue pendiente. Esta implementación no habilita tráfico.

La [nota original de producto](comunicaciones-por-canales-envios-y-seguimiento.md) fija el alcance. Este contrato describe el código de la rama de comunicaciones. La salida externa permanece desactivada hasta configurar `COMMUNICATIONS_SEND_ENABLED=true` en un entorno autorizado, con proveedor, consentimiento y reglas aprobados para cada equipo. La configuración y las pruebas locales no acreditan entrega real ni despliegue.

## Propiedad, consentimiento y permisos

La navegación principal ofrece una sola entrada **Comunicaciones** con pestañas
Canales, Plantillas, Reglas, Consentimientos, Historial y Pruebas. Plantillas
conserva su ruta y lectura independientes: quien solo puede consultar ese
catálogo abre su pestaña, sin recibir operación del equipo. La campana y la
bandeja interna mantienen su función.

Historial incluye en la URL solo los filtros completados. Las fechas se
envían como fechas civiles y los identificadores vacíos se omiten. La
paginación usa los filtros que produjeron la lista. Las pestañas operativas
conservan filtros y página al navegar dentro de Comunicaciones. Plantillas
mantiene su catálogo y filtros propios. Cuando un aviso deja de
cumplir un requisito de envío y el historial no identifica cuál, se muestra
el motivo general.

`channelStates` es una explicación de lectura calculada por
`CommunicationChannelStatusService`, sin persistencia ni HTTP. Expone presencia
de configuración, aprobación, habilitación del equipo, permiso del sistema,
última comprobación exitosa, todas las causas pendientes (`blockers`) y la
estructura ordenada de cuatro pasos (`steps`, `current_step`, `ready`,
`headline`, `summary`) que renderiza `ChannelStepper.vue` con textos no técnicos
sin menciones de roles ni jerga de entorno. El pulido UX del Stepper y de la
redacción es exclusivamente de presentación/lectura: no introduce mutaciones ni
eventos de auditoría nuevos y conserva los existentes. Una comprobación
ausente no se añade como nueva barrera de negocio; una fecha anterior tampoco
acredita conexión permanente. El servicio no sustituye al orquestador.
Una configuración SMS anterior en la base bloquea la preparación. Canales
muestra que hace falta la limpieza de datos de prueba, incluso si el entorno
de LabsMobile ya está configurado. La conexión y la validez del remitente
se indican por separado.
Correo requiere un transporte definido para el mailer del entorno y una dirección institucional válida en `MAIL_FROM_ADDRESS` (no editable desde la UI, rechazando valores vacíos, malformados o el placeholder `hello@example.com`). Cuando ambos están configurados, el Paso 1 (**Conexión**) del Stepper de Correo queda completado automáticamente. La
prueba técnica exige que todos los transportes de un mailer compuesto
puedan enviar, incluidos los de respaldo. Las URL de configuración se
resuelven antes de determinar cuál es el transporte efectivo. La prueba
queda bloqueada si Laravel no puede preparar ese transporte o si falta una dirección `MAIL_FROM_ADDRESS` válida. En **Canales → Correo** el equipo puede personalizar opcionalmente el **Nombre visible del remitente** (`from_name`, con respaldo automático en `EmpresaConfiguracion.nombre_comercial` → `razon_social` → `MAIL_FROM_NAME` → `APP_NAME`) y el **Correo para respuestas** (`reply_to`, que admite cualquier correo válido sin alterar `From:`). El remitente
de WhatsApp debe coincidir con el teléfono de sus credenciales guardadas. Una discrepancia
anula el aviso antes de registrar el intento. Canales muestra los requisitos
que faltan.
Configurar, habilitar un canal, guardar/activar una regla y probar son acciones
distintas. El cambio de estado usa `PATCH /comunicaciones/canales` con el
canal y `enabled`, o `PATCH /comunicaciones/reglas` con el evento, canal y
`enabled`. Ambas peticiones incluyen el `team_id` de la pantalla. Si cambió
el equipo activo, el servidor rechaza la acción y pide recargar. El servidor
aplica el estado al registro vigente del equipo,
conserva las demás configuraciones y registra el evento de auditoría
correspondiente cuando cambia el estado. Los formularios de configuración
omiten `enabled` al guardar con `PUT`. Si ese campo se omite, el servidor
conserva el estado vigente y crea registros nuevos deshabilitados.

La consulta reutiliza campos protegidos contra escritura. Una recarga parcial
actualiza capacidades. `dataContext` identifica el conjunto leído: si equipo o
sucursal no coincide con el contexto compartido, se ocultan los datos anteriores
mientras se actualiza la página. Se cancelan peticiones y descartan respuestas o
confirmaciones anteriores, incluso al volver al contexto inicial.

Pruebas ofrece una **vista previa del mensaje por canal** (`POST /comunicaciones/prueba/previsualizar`, accesible también en solo lectura con `read comunicaciones`) antes de simular o enviar:
- **Correo y SMS:** permiten elegir entre el **mensaje fijo de prueba** (por defecto) o una **plantilla activa** compatible del canal, renderizada con **datos de ejemplo ficticios** o **marcadores sin sustituir** (nunca consulta clientes reales ni genera envíos). En Correo HTML la vista previa se aísla en `iframe` sandboxed con CSP restrictiva y muestra el remitente visible y `Reply-To` efectivos; en SMS mide segmentos con `SmsText` y bloquea tanto la simulación como el envío real si el resultado excede 2 segmentos.
- **WhatsApp:** muestra vista previa de solo lectura de la regla local del equipo (y estado registrado en Meta) junto a la consulta de conexión existente, sin contactar a Meta ni enviar mensajes.

La **prueba controlada de Correo** (`POST /comunicaciones/prueba`, `EmailTestService`) queda alineada en paridad con SMS (`ADR 0056` / `ADR 0057`): funciona en `local`/`qa` hacia `COMMUNICATIONS_TEST_RECIPIENT` cuando el canal Correo del equipo está en estado `En preparación para pruebas` (`testing`) o `Aprobado` (`approved`) sin exigir activarlo (`enabled = true`), expone los bloqueos exactos faltantes y admite enviar tanto el mensaje fijo como una plantilla activa texto o HTML con `MAIL_FROM_ADDRESS`, nombre visible y `Reply-To`. Un resultado de correo incierto aparece como advertencia; la confirmación positiva corresponde solo a la aceptación por el transporte.
Para SMS, la pestaña Pruebas conserva el **modo de prueba aislado**
(`POST /comunicaciones/prueba-sms`, ver
[ADR 0056](../explanation/adr-0056-modo-prueba-sms-aislado.md) y
[ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)) completamente
separado de la barrera automática (`COMMUNICATIONS_SEND_ENABLED`), del programador y de las reglas:

- **Simular envío (`mode=simulated`):** valida permisos, canal SMS sin
  configuración heredada y medición de segmentos (`SmsText`) sin realizar
  llamadas HTTP a LabsMobile ni consumir saldo; funciona con la barrera
  cerrada.
- **Envío real de prueba (`mode=real`):** requiere `send test comunicaciones`,
  entorno `local` o `qa` (`APP_ENV`, bloqueado siempre en `production`), lista blanca E.164 en
  `COMMUNICATIONS_SMS_TEST_RECIPIENTS`, credenciales y remitente LabsMobile
  válidos y canal SMS del equipo en `testing` o `approved` (sin exigir activarlo
  ni crear clientes, créditos o consentimientos). La interfaz recibe solo claves
  opacas HMAC y etiquetas enmascaradas (`•••• 5678`), solicita confirmación
  explícita con advertencia de posible consumo de saldo, aplica un límite de
  intentos por equipo (`COMMUNICATIONS_SMS_TEST_MAX_ATTEMPTS` /
  `COMMUNICATIONS_SMS_TEST_WINDOW_MINUTES`) y comparte la exclusión de cuenta de
  `LabsMobileRequestLimiter`.
- **Resultados y auditoría:** distingue `simulated`, `accepted` (aceptado por
  LabsMobile, indicando revisar el teléfono para confirmar la llegada), `failed`
  y `uncertain` (sin reintento automático). Registra
  `communication.sms_test_executed` sin teléfonos, contenido ni secretos. No
  incorpora recepción externa autenticada I2 ni abre tráfico automático.

Meta conserva su formulario técnico existente en una sección avanzada y sus secretos
cifrados por equipo; no se añaden formularios de secretos ni Integraciones.

### Búsqueda de clientes para consentimiento

`GET /comunicaciones/clientes-autorizados?buscar=...` es una consulta interna,
fuera del catálogo de destinos navegables. Exige lectura y gestión de
Comunicaciones; devuelve hasta veinte opciones `{id, label}` de la sucursal
actual que pasan la política de actualización del cliente. No devuelve contactos,
documentos ni evidencias; usa `private, no-store` y no crea actividad.
`consentClient` resuelve la preselección al abrir el formulario con igual
autorización. Si guardar devuelve errores de validación, el formulario
conserva la selección del operador y toma el identificador del cliente
visible para reintentar. Se muestra el número junto al nombre para distinguir
clientes homónimos. Buscar por número encuentra el cliente exacto si se puede
gestionar en la sucursal actual. Cambiar o borrar el texto cancela la búsqueda
anterior y retira sus sugerencias.
Registrar o revocar exige la capacidad vigente de modificar consentimientos
(`canGrantConsent`). La revocación exige además `can_revoke` en la fila
correspondiente. El backend vuelve a comprobar los permisos al recibir la
acción.

Si Consentimientos se abre desde una ficha de cliente, se indica el filtro
vigente y se puede volver al listado de la sucursal desde el mismo panel.

### Contexto y consentimiento

Los créditos nuevos conservan `team_id` del desembolso. La migración recupera créditos históricos solo cuando la auditoría `credito.disbursed` identifica un único equipo. Los créditos ambiguos mantienen `team_id=null` y no pueden generar envíos externos. `communication_events` copia ese contexto estable. El operador debe tener permisos `read comunicaciones`, `manage comunicaciones` o `send test comunicaciones` en el equipo activo según la acción. Las vistas filtran además por la sucursal activa. El equipo del crédito fija el contexto original del aviso. Una instalación representa una financiera; sus equipos son departamentos o contextos de autorización.

`communication_consents` guarda cliente, equipo, canal, finalidad tipada (`CommunicationConsentPurpose`: `operational`, `preventive`, `security` o `service_updates`, con opt-in independiente y textos no técnicos), fecha, origen, referencia a evidencia protegida y hash del contacto autorizado. Registrar consentimiento exige permiso de gestión y edición del cliente en su sucursal. La evidencia permanece en su repositorio protegido y no se copia a esta tabla; el operador registra una referencia verificable. La baja (`CommunicationOrchestrator::revokeConsent`) consulta `CommunicationEventCatalog` para cancelar las salidas pendientes (`prepared`/`queued`) de todos los eventos pertenecientes a la finalidad revocada (si una finalidad aún no tiene eventos registrados, revoca limpiamente sin tocar entregas de otras finalidades). Cambiar correo o teléfono invalida el hash. Nunca se utilizan referencias ni terceros.

La ficha de consulta del cliente muestra el estado de sus consentimientos solo a quien puede leer comunicaciones en el equipo activo; enlaza al formulario de gestión con ese cliente preseleccionado cuando también puede editarlo. La presencia de correo o teléfono en la ficha no significa que estén verificados. No se añade una marca de verificación que los datos actuales no pueden acreditar.

Ficha e historial de consentimientos reciben `effective_status`: `current`,
`contact_changed` o `revoked`. Backend compara el contacto actual normalizado con
el hash autorizado; un contacto ausente o cambiado muestra «Contacto cambiado;
requiere nueva autorización». La consulta no revoca ni recrea consentimientos,
no expone hashes/evidencia y no añade eventos de auditoría por calcular el estado.

## Matriz de eventos

| Evento | Finalidad | Disparador | Destinatario | Canales configurables |
| --- | --- | --- | --- | --- |
| `payment_received` | `operational` | Pago QA confirmado y no reversado | Cliente titular del crédito | Correo, SMS, WhatsApp |
| `upcoming_due` | `preventive` | Obligación programada positiva, con anticipación configurada por canal, sin atraso y con lectura financiera vigente | Cliente titular del crédito | Correo, SMS, WhatsApp |
| `credit_disbursed` | `operational` | Desembolso QA vivo confirmado (excluye captura histórica pendiente) | Cliente titular del crédito | Correo, SMS, WhatsApp |
| `credit_settled` | `operational` | Liquidación explícita o pago ordinario final que cierra el crédito, no reversado y con evidencia original íntegra | Cliente titular del crédito | Correo, SMS, WhatsApp |

No existen reglas activas por defecto. El comando `comunicaciones:preparar-vencimientos` prepara candidatos horarios. `comunicaciones:despachar` corre cada cinco minutos, prepara una salida única por evento y canal, y encola un job después del commit. El job revalida todo antes de contactar al proveedor dentro de la ventana configurada. Si `COMMUNICATIONS_SEND_ENABLED=false`, no encola ni contacta a ningún proveedor (único freno global de tráfico automático para Correo, SMS y WhatsApp; cada canal exige además credenciales, elegibilidad aprobada, canal/regla activos y consentimiento). Ambos comandos requieren que el programador Laravel esté ejecutándose realmente en el entorno y el transporte `database` requiere un worker activo; `schedule:list` solo comprueba el registro de tareas.

La pestaña **Reglas** (`RulePanel.vue`) agrupa la configuración **por Evento** mostrando de un vistazo el estado de Correo, SMS y WhatsApp (`Activa`, `Desactivada` o `Sin regla`), y al seleccionar un evento presenta sub-pestañas segmentadas por canal (`Correo | SMS | WhatsApp`) con navegación por teclado, manteniendo 1 regla independiente por `(equipo, evento, canal)` en BD. En WhatsApp, el editor de plantilla Meta ofrece alternancia compacta `Editor | Vista previa` y muestra la longitud escrita y el consumo aproximado de cada variable.

Cada regla incluye anticipación en días para eventos que la soportan (`upcoming_due` vía `CommunicationEventCatalog`), zona horaria, ventana diaria, límite por cliente compartido entre canales, selección de plantilla global y versión. El valor inicial de anticipación es tres días y el operador autorizado puede elegir de 1 a 30 días por canal; el máximo es configurable. El candidato se crea en cada día correspondiente y el job confirma de nuevo la regla vigente. Las variables permitidas se declaran por evento en `CommunicationEventCatalog` de forma uniforme en todos los canales (Correo, SMS y WhatsApp): `{nombre}`, la fecha propia del evento (`{fecha_pago}`, `{fecha_vencimiento}`, `{fecha_desembolso}` o `{fecha_liquidacion}`) y `{folio_credito}` en todos los eventos, más `{monto}` (desde evidencia original de la operación) en los eventos transaccionales (`payment_received`, `credit_disbursed`, `credit_settled`); `upcoming_due` no incluye `{monto}`. Se usa texto sin enlaces a un portal de cliente. En SMS/correo, el texto se administra en el catálogo global y cada salida referencia su versión exacta. Sustituir o retirar redacción cancela pendientes sin recrearlos. WhatsApp conserva su texto local y contador de versión. Cambiar la anticipación también impide el envío fuera del nuevo día elegido. No hay reintento automático de una salida incierta. `communication_deliveries` conserva preparado, en proceso, aceptado por proveedor, entregado, leído, fallido, cancelado o incierto. Solo un recibo autenticado del proveedor eleva el estado a entregado o leído. Los webhooks Meta duplicados se deduplican y los adelantados se concilian al conocer el identificador del mensaje. SMS conserva aceptación o resultado fallido/incierto en su flujo externo; no recibe callbacks. I2 añade conciliación interna de evidencia sintética, con niveles separados y sin lectura SMS. Correo admite texto o HTML saneado según la versión seleccionada. Correo SMTP solo acredita aceptación del servidor; no incorpora rebotes ni lectura sin un proveedor de eventos de correo adicional.

La lista de reglas muestra anticipación y horario a quienes pueden consultar comunicaciones. Cambiar la anticipación deja una salida aún no intentada en estado preparado hasta el nuevo día configurado; una salida que ya llegó al proveedor no se duplica. El historial de auditoría conserva cada transición.
El selector de zona horaria admite tanto las opciones sugeridas como otras
zonas IANA válidas, por ejemplo `America/Ojinaga`.

I4 coordina el inicio del intento con pagos/reversos mediante el bloqueo del
crédito antes de plantilla, regla, cliente y salida. Las lecturas financieras se
realizan después de adquirirlo, sin reutilizar un snapshot anterior a la espera.
El bloqueo del cliente y la lectura actual de los intentos serializan el límite
diario entre canales y créditos del mismo titular. Los límites del día de la regla
se expresan en la zona de almacenamiento de la aplicación, también en madrugada.
La reserva del intento y su auditoría siguen en la misma transacción; no se
mantiene esa transacción abierta durante el HTTP/SMTP.

La integración con main conserva las fechas civiles de pagos/reversos y el
calendario contractual congelado. Los candidatos utilizan las obligaciones
proyectadas con su vencimiento ajustado, sin volver a calcularlo desde el
calendario vigente. Sin cobertura financiera válida no se prepara un aviso.
Los formularios de canales, reglas, consentimientos y Notificaciones comparten
la protección de captura al navegar; cancelar conserva los datos y errores.
Un cambio efectivo de equipo/sucursal o una retirada de permisos cancela y
limpia la captura correspondiente, sin guardar ni auditar esa limpieza visual.

## Conexiones y adaptadores (`ChannelRegistry` + `ChannelDriver`)

Cada canal externo se registra en `ChannelRegistry` mediante un `ChannelDriver` concreto (`EmailChannelDriver`, `LabsMobileSmsChannelDriver` y `MetaWhatsAppChannelDriver`) que encapsula metadatos, validación/normalización de configuración, estado técnico para el Stepper, extracción de contacto, prevalidación/límite de tasa/envío/reconciliación y comprobación manual de conexión (`checkConnection`), conservando `ChannelTransport` como capa de transporte delegada (ver [ADR 0058](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md)).

- **Correo:** usa siempre el transporte Laravel `MAIL_*` del entorno y la dirección institucional verificada de `MAIL_FROM_ADDRESS` (`config/mail.php`) como cabecera `From:`, nunca editable desde la UI (igual que SMS con `LABSMOBILE_SENDER`). El formulario de **Canales → Correo** rechaza `sender` y `secret` y expone únicamente dos campos opcionales no técnicos: **Nombre visible del remitente** (`from_name`, respaldo automático en nombre comercial/razón social de la empresa o `MAIL_FROM_NAME`) y **Correo para respuestas (`Reply-To`)** (`reply_to`, admite cualquier correo válido sin romper SPF/DKIM/DMARC ni causar rechazos en ZeptoMail). Probar únicamente con el destinatario autorizado en `COMMUNICATIONS_TEST_RECIPIENT` (solo en `local`/`qa` conforme a [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)); el endpoint rechaza transportes `log`/`array` y direcciones `MAIL_FROM_ADDRESS` ausentes o placeholder. Confirmar dominio, SPF, DKIM, DMARC y política del proveedor antes de activar. El botón de prueba informa aceptación técnica, no recepción.
- **SMS:** adaptador HTTP LabsMobile, configuración global de instalación mediante `config()` y variables de entorno. La UI solo muestra presencia de conexión/remitente y permite decisiones operativas por equipo; rechaza secretos y remitente técnico enviados por formulario. Ver [variables](variables-entorno.md). Usa Basic Auth, `POST /json/send`, un destinatario E.164 sin `+`, texto renderizado y `subid` aleatorio propio de 20 caracteres. No añade el antiguo `1` al prefijo mexicano 52. No envía callback ni usa SDK adicional. Solo `code=0` junto con el `subid` concordante acredita aceptación; un HTTP 200 sin esos datos no basta. Timeout, 408/429, 5xx, redirección o respuesta malformada son inciertos; un rechazo explícito es fallido. Sin reintento HTTP automático. [Contrato API](https://www.labsmobile.com/es/api-sms/versiones-api/http-rest-post-json).
- **WhatsApp:** adaptador Cloud API de Meta. Requiere token, versión Graph, WABA, número, secreto de app y token de verificación, todos cifrados. Cada envío comprueba que la [plantilla](https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/message_templates/) real esté `APPROVED`, tenga el idioma correcto y que el cuerpo sea igual al texto local con parámetros posicionales. El texto local no publica plantillas en Meta. El webhook verifica [`X-Hub-Signature-256`](https://developers.facebook.com/docs/graph-api/webhooks/getting-started/). La elegibilidad del negocio, número y plantillas aún requiere confirmación externa antes de usar un remitente real.
- **Telegram:** opcional y desactivado; no se creó adaptación ni vinculación de `chat_id` porque no hay usuarios que lo hayan solicitado.

Las credenciales Meta conservan su almacenamiento cifrado por equipo y su formulario actual. Las credenciales SMS y su remitente proceden solo del entorno, nunca de la BD ni del formulario. Se omiten secretos de respuestas, auditoría y old input de validación. Deshabilitar un canal detiene las salidas preparadas en la siguiente comprobación. Cambiar `APP_KEY` sin migrar cifrados rompe las conexiones.

La prueba de conexión SMS consulta `GET /json/balance` con Basic Auth, incluso con
las barreras de envío cerradas. Requiere `code=0` y saldo numérico no negativo:
cero acredita conexión, sin demostrar capacidad de pago. WhatsApp conserva la
consulta de plantillas del WABA. Ambas requieren `send test comunicaciones`, no
envían mensajes y auditan actor, resultado y contexto. `checked_at` es la fecha
de la última comprobación exitosa, no una conexión permanentemente vigente; un
fallo SMS borra esa fecha. Cambios de entorno exigen una nueva comprobación.

### Límites y correlación SMS

El backend calcula segmentos sobre el texto definitivo, sin truncar ni quitar
acentos. GSM usa 160 unidades individuales y 153 por parte concatenada;
caracteres extendidos consumen dos. Unicode usa 70/67 unidades UTF-16 y conserva
pares sustitutos completos. Más de dos segmentos, texto vacío o teléfono
inválido cancelan la salida antes del intento (`sms_content_invalid`). Las
capacidades coinciden con las tablas de coste de
[concatenados](https://www.labsmobile.com/es/envio-sms-masivo/sms-concatenados) y
[Unicode](https://www.labsmobile.com/es/envio-sms-masivo/sms-unicode); la tabla
comparativa comercial menciona 157, pero la tabla de coste fija 306 para dos
partes GSM. Se usa el límite conservador de 153 por parte.

`LABSMOBILE_REQUESTS_PER_SECOND` vale 5, acotado a 1–10. Un lock compartido por
cuenta cubre prevalidación, transición e HTTP, con intervalo mínimo después de
cada llamada. Saldo y envíos comparten cupo entre equipos. El almacén debe
soportar locks y ser compartido por todos los workers; `array` se admite solo en
pruebas. Si está ocupado, agotado o no disponible, no se contacta al proveedor y
la salida en cola vuelve a preparada (`sms_rate_limited`) para otro ciclo.
Nunca se aplica esta recuperación a un intento ya iniciado o incierto.

Las salidas nuevas guardan `provider` y `provider_correlation_id` antes del HTTP;
`provider_message_id` conserva el identificador aceptado. La migración aditiva
`2026_11_25_170000` no rellena filas anteriores. Una fila SMS sin proveedor y
correlación propios nunca se reinterpreta como LabsMobile. La correlación no
acredita idempotencia contractual del proveedor.

La [limpieza SMS de prueba](../how-to/limpiar-sms-prueba.md) resuelve datos,
configuración y jobs anteriores sin purgar correo, Meta o colas compartidas.
El [inventario I0](inventario-sms.md) es opcional.

## Estimación antes de contratar

El volumen mensual estimado por prestamista es `pagos confirmados + vencimientos elegibles`, multiplicado por los canales activados, sujeto al límite diario conjunto. Como escenario **hipotético** de dimensionamiento, 1,000 créditos con un pago y un recordatorio cada uno representarían hasta 2,000 avisos por canal al mes, antes de bajas, contactos inválidos, coincidencia de fechas y límites. No es una proyección de cartera real: faltan volúmenes y tasas de consentimiento de cada prestamista.

El costo de SMTP depende del contrato del remitente. [Amazon SES](https://aws.amazon.com/ses/pricing/) es una alternativa con cobro por volumen, pero esta implementación usa el transporte SMTP configurado y no presupone SES. LabsMobile factura SMS por segmentos según destino y cuenta; obtener precio mexicano y confirmación escrita del uso financiero antes de contratar. [Meta](https://whatsappbusiness.com/products/platform-pricing/) cobra mensajes entregados según mercado y categoría; confirmar la categoría y tarifa aplicables a las dos plantillas aprobadas y cualquier cargo de proveedor intermediario. Registrar el presupuesto y aprobación en la decisión comercial del prestamista; el repositorio no conoce esas tarifas de cuenta.

## Despliegue y límites

Migraciones: `2026_11_20_100000`, `100100`, `100200` y `100300`. `100200` registra módulo, permisos y menú; no concede permisos automáticamente a roles existentes. `100300` conserva tres días para reglas existentes hasta que el operador los cambie. Asignar `read/manage/send test comunicaciones` a los roles autorizados para el equipo correspondiente. Revisar `MAIL_*`, `QUEUE_CONNECTION`, scheduler, HTTPS público y las credenciales individuales de cada prestamista. El usuario administra exclusivamente la VPS; estos pasos deben ejecutarlos sus responsables y verificarse mediante salidas compartidas.

El endpoint `/api/webhooks/comunicaciones/whatsapp/{team}` conserva GET de
verificación y POST de estados firmados Meta.
La verificación devuelve el desafío exacto también cuando PHP normaliza los
parámetros `hub.*` como `hub_*`, conservando la comprobación del token por equipo.
No registra mensajes, acuses ni actividad de negocio por verificar la conexión.
El endpoint SMS anterior está retirado. I2 tampoco publica un endpoint LabsMobile: autenticidad de cuenta sigue pendiente,
y el núcleo interno no habilita aceptación de estados externos. No se atienden
respuestas conversacionales ni campañas.

Referencias: [ADR 0049 de orquestación](../explanation/adr-0049-orquestacion-comunicaciones-externas.md), [ADR 0058 de arquitectura extensible](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md), [eventos de negocio](eventos-comunicacion.md) y [guía de prueba](../how-to/probar-comunicaciones.md).

La migración aditiva I2 `2026_11_25_180000` amplía los acuses existentes, sin
backfill ni tablas nuevas. Ver el [contrato de seguimiento](seguimiento-sms.md).
