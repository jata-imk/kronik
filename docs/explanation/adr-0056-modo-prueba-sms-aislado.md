# ADR 0056: Modo de prueba SMS aislado para pruebas simuladas y reales desde la interfaz

Estado: implementado en la rama `feat/comunicaciones-pruebas-sms` el 2026-12-07;
**parcialmente sustituido** por [ADR 0057](adr-0057-estandarizacion-entornos-app-env.md)
(14/12/2026), que retiró `COMMUNICATIONS_SMS_TEST_ENABLED` y
`COMMUNICATIONS_SMS_SEND_ENABLED` para derivar la habilitación de pruebas
controladas directamente de `APP_ENV` (`local`/`qa`) y consolidar el tráfico
automático en `COMMUNICATIONS_SEND_ENABLED=false`.
Base funcional: `feat/comunicaciones-notificaciones` tras la PR #119.
Relacionado con [ADR 0049](adr-0049-orquestacion-comunicaciones-externas.md),
[ADR 0050](adr-0050-proveedor-sms-labsmobile.md) y
[ADR 0057](adr-0057-estandarizacion-entornos-app-env.md).

## Contexto

La pestaña **Pruebas** de Comunicaciones permitía enviar un correo de prueba y
comprobar la conexión con LabsMobile (`GET /json/balance`), pero no permitía
probar un envío SMS desde la interfaz de Kronik. Para validar en QA que el
sistema realmente envía SMS hacia teléfonos propios a través de LabsMobile sin
activar reglas automáticas ni abrir el tráfico hacia clientes, hacía falta un
mecanismo específico de prueba que no dependiera de abrir las barreras globales
(`COMMUNICATIONS_SEND_ENABLED` y `COMMUNICATIONS_SMS_SEND_ENABLED`).

## Decisión

Introducir un **modo de prueba SMS simple y aislado**, completamente separado
del orquestador, del programador y de las reglas automáticas:

1. **Barrera independiente (`COMMUNICATIONS_SMS_TEST_ENABLED=false`):**
   - Habilita únicamente el envío real de prueba SMS desde
     `POST /comunicaciones/prueba-sms` (`mode=real`).
   - Nunca es leída por `CommunicationOrchestrator`, `SendCommunicationDelivery`
     ni `LabsMobileSmsTransport::send()`. Abrir esta bandera en QA no habilita
     reglas, colas ni envíos a acreditados.
2. **Lista blanca E.164 con claves opacas HMAC (`COMMUNICATIONS_SMS_TEST_RECIPIENTS`):**
   - Solo se admiten números en formato internacional E.164 configurados en el
     entorno.
   - La interfaz recibe exclusivamente claves opacas HMAC y etiquetas
     enmascaradas (`•••• 5678`) cuando el usuario tiene `send test comunicaciones`,
     y nunca recibe ni teléfonos completos ni secretos. Alterar la petición no
     permite redirigir el SMS a otro número.
3. **Dos modos explícitos en la pestaña Pruebas:**
   - **Simulado (`mode=simulated`):** validación local sin peticiones HTTP a
     LabsMobile ni consumo de saldo, disponible incluso con barreras cerradas y
     sin credenciales externas.
   - **Real (`mode=real`):** requiere confirmación explícita en diálogo PrimeVue,
     canal SMS del equipo en estado `testing` o `approved` (sin exigir activarlo
     en el equipo ni crear clientes, créditos o consentimientos), credenciales y
     remitente LabsMobile válidos, límite simple de intentos por equipo
     (`COMMUNICATIONS_SMS_TEST_MAX_ATTEMPTS` / `COMMUNICATIONS_SMS_TEST_WINDOW_MINUTES`)
     y exclusión compartida mediante `LabsMobileRequestLimiter`.
4. **Distinción clara sin I2 externo ni migraciones:**
   - El resultado diferencia `simulated`, `accepted`, `failed` y `uncertain`,
     sin reintento automático ante `uncertain`.
   - Cuando LabsMobile acepta el envío (`code=0` + `subid` concordante), la
     interfaz aclara que la aceptación del proveedor no confirma entrega física
     e indica revisar el teléfono para comprobar la recepción. No se incorporan
     webhooks/callbacks externos de I2 ni cambios de `APP_ENV` (entrega aparte).
5. **Auditoría sin datos sensibles:**
   - Toda ejecución o bloqueo por límite emite
     `ActivityEvent::CommunicationSmsTestExecuted` (`communication.sms_test_executed`)
     vía `ActivityLogService` con `inheritActorContext: false`, conservando
     actor, canal SMS, equipo/sucursal, resultado y referencia de correlación,
     sin teléfonos, texto del mensaje ni credenciales.

## Consecuencias

- En QA se puede verificar de punta a punta el envío real de SMS desde Kronik
  hacia teléfonos propios manteniendo `COMMUNICATIONS_SEND_ENABLED=false` y
  `COMMUNICATIONS_SMS_SEND_ENABLED=false`.
- No se agregan migraciones de base de datos ni registros sintéticos en
  `communication_events` o `communication_deliveries`.
- El seguimiento automático autenticado de entrega (I2 externo) y la
  estandarización transversal de `APP_ENV` (Paso 3) conservan su alcance
  independiente.
