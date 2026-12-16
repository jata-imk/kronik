# ADR 0058: arquitectura extensible de Comunicaciones (`ChannelDriver`, catálogo de eventos y finalidades de consentimiento)

Estado: aceptado, 2026-12-15.

Amplía y evoluciona [ADR 0049: orquestación de comunicaciones externas](adr-0049-orquestacion-comunicaciones-externas.md),
conservando [ADR 0050: LabsMobile](adr-0050-proveedor-sms-labsmobile.md),
[ADR 0051: catálogo global de notificaciones](adr-0051-notificaciones-globales-y-previas-html.md),
[ADR 0053: eventos candidatos](adr-0053-eventos-candidatos-comunicacion.md),
[ADR 0056: modo de prueba SMS aislado](adr-0056-modo-prueba-sms-aislado.md) y
[ADR 0057: estandarización de entornos con `APP_ENV`](adr-0057-estandarizacion-entornos-app-env.md).

## Contexto

Con la evolución de Comunicaciones (I0–I4, experiencia unificada en PrimeVue, pruebas SMS aisladas, identidad de correo institucional y previsualización unificada), crecieron tres fuentes de acoplamiento que dificultarían incorporar nuevos eventos del ciclo crediticio o nuevos canales externos:

1. **Ramas `match`/`if` por canal dispersas:** `CommunicationChannelService`, `CommunicationChannelStatusService`, `CommunicationOrchestrator`, `ConfigureChannelRequest` y `CommunicationController` conocían reglas internas de Correo, SMS y WhatsApp; además `CommunicationController::checkConnection()` ejecutaba directamente llamadas `Http::get` hacia Meta Graph API.
2. **Eventos, finalidades y variables duplicados entre backend y frontend:** `payment_received` y `upcoming_due` se repetían como cadenas literales en controladores, requests, servicios y componentes Vue, y `NotificationContent` aplicaba una lista única de variables para todos los eventos y canales.
3. **Finalidades de consentimiento binarias:** el catálogo soportaba únicamente `operational` y `preventive` mediante ternarios fijos en `CommunicationOrchestrator::revokeConsent()` y `hasConsent()`, lo que impedía soportar consentimientos independientes por finalidad a medida que crecen los eventos.

Al mismo tiempo, convenía fijar por escrito las fronteras permanentes entre avisos a clientes, correos obligatorios del sistema y futuras integraciones técnicas transversales.

## Decisión

### 1. Fronteras permanentes de dominio

- **Comunicaciones (clientes):** concentra únicamente avisos externos a clientes/acreditados sujetos al freno global `COMMUNICATIONS_SEND_ENABLED`, reglas por equipo, plantillas globales y consentimientos por finalidad.
- **Correos transaccionales del sistema (`AccountMailFactory` / `SystemMailCatalog`):** conserva su motor transaccional obligatorio e independiente para acceso y seguridad de cuentas (invitación, recuperación de contraseña y verificación de correo), exento de `COMMUNICATIONS_SEND_ENABLED` y de consentimientos de clientes. Su visibilidad dentro de **Comunicaciones → Plantillas → Correos del sistema** permanece estrictamente en solo lectura.
- **Integraciones (`Configuración → Integraciones`, entrega independiente):** las credenciales y diagnósticos transversales por entorno pertenecen a un catálogo técnico separado y no se mezclan con la operación diaria de Comunicaciones.

### 2. Patrón Adaptador pragmático (`ChannelRegistry` + `ChannelDriver`)

Se introduce `App\Services\Communications\ChannelRegistry` (registrado como singleton en `AppServiceProvider`) y la interfaz `App\Services\Communications\Drivers\ChannelDriver`, con tres implementaciones concretas:

- `EmailChannelDriver` (compone `EmailConfiguration` y `EmailTransport`)
- `LabsMobileSmsChannelDriver` (compone `LabsMobileConfiguration`, `LabsMobileSmsTransport`, `LabsMobileRequestLimiter`, `LabsMobileAcknowledgementService` y `SmsText`)
- `MetaWhatsAppChannelDriver` (compone `MetaWhatsAppTransport` y `CommunicationWebhookService`)

Cada `ChannelDriver` encapsula en un solo lugar:

- Metadatos y capacidades del canal (clave, proveedor, etiqueta, descripción, icono, soporte de plantillas globales, soporte de comprobación de conexión y serialización segura para UI).
- Reglas/mensajes de validación, normalización/aplicación de configuración y requisitos de activación por canal.
- Cálculo de estado técnico de conexión para el Stepper (`ChannelConnectionStatus`), conservando la presentación no técnica de solo lectura en `CommunicationChannelStatusService`.
- Extracción/normalización del contacto del cliente, prevalidación en cola/pre-envío, generación de correlación, envoltura de límite de tasa (`runWithRateLimit`), envío, reconciliación de recibos tempranos/post-envío y comprobación manual de conexión (`checkConnection`, retirando `Http::get` de `CommunicationController`).

Se conservan `ChannelTransport` y los tres transportes (`EmailTransport`, `LabsMobileSmsTransport` y `MetaWhatsAppTransport`) como capa de transporte delegada por cada driver, preservando intacto el contrato actual de Meta/WhatsApp y sus pruebas.

### 3. Catálogo tipado de eventos (`CommunicationEventType` + `CommunicationEventCatalog`) y variables por `(evento, canal)`

`App\Enums\CommunicationEventType` y `App\Services\Communications\CommunicationEventCatalog` actúan como fuente única de verdad para los eventos de negocio (`payment_received` y `upcoming_due`, preparados para sumar nuevos eventos en entregas posteriores):

- Declaran clave, etiqueta no técnica, descripción, finalidad de consentimiento, soporte de `lead_days`, carácter transaccional, disparador legible, textos por defecto de regla, verificación de vigencia sobre lecturas financieras y resolución de variables reales y de muestra.
- Aplican una política declarativa de variables permitidas por `(evento, canal)`:
  - En todos los canales (`email`, `sms`, `whatsapp`): `{nombre}`, la fecha propia del evento (`{fecha_pago}` en `payment_received`, `{fecha_vencimiento}` en `upcoming_due`) y `{folio_credito}`.
  - `{monto}` quedó inicialmente restringido **únicamente a Correo en eventos transaccionales** (`payment_received`) y bloqueado en SMS y WhatsApp en la Entrega 2 *(actualizado el 16/12/2026 en Entrega 3 para habilitar `{monto}` de forma uniforme en los tres canales; ver Consecuencias más abajo)*.
- Alimentan tanto la validación PHP (`NotificationContent`, `CommunicationRuleService`, Form Requests y controladores) como las props de Inertia (`communicationCatalog` y `templateCatalog`), eliminando listas duplicadas en Vue sin introducir abstracciones de formularios genéricos.

### 4. Cuatro finalidades independientes de consentimiento (`CommunicationConsentPurpose`)

`App\Enums\CommunicationConsentPurpose` define cuatro finalidades tipadas con opt-in independiente por `(team_id, cliente_id, channel, purpose)` y textos 100% no técnicos en español:

| Finalidad | Etiqueta visible | Uso |
| --- | --- | --- |
| `operational` | Avisos de operación y pagos | Confirmaciones de pagos y movimientos importantes de créditos |
| `preventive` | Recordatorios de vencimiento | Avisos anticipados antes de la próxima fecha de pago |
| `security` | Alertas de seguridad | Avisos importantes sobre cambios o accesos en la cuenta |
| `service_updates` | Novedades del servicio | Información opcional sobre mejoras, beneficios o comunicados |

`CommunicationOrchestrator::revokeConsent()` y `hasConsent()` consultan `CommunicationEventCatalog` para resolver qué eventos pertenecen a cada finalidad. Al revocar un consentimiento se cancelan únicamente las salidas pendientes (`prepared`, `queued`) de los eventos asociados a esa finalidad; si una finalidad aún no tiene eventos registrados en el catálogo (como `security` o `service_updates` en esta entrega), la revocación persiste y audita limpiamente sin afectar entregas de otras finalidades.

## Consecuencias

- **Extensibilidad real sin sobre-ingeniería:** agregar un nuevo evento en la Entrega 3 (`credit_disbursed`, `credit_settled`) o un nuevo canal en el futuro se acota a registrar un caso/entrada en `CommunicationEventCatalog` o un `ChannelDriver` en `ChannelRegistry`, propagando validación, revocación y opciones de UI desde backend.
- **Cero migraciones y equivalencia operativa:** `communication_consents.purpose` (`varchar(30)`) y `event_type` (`varchar(40)`) ya admiten las nuevas claves sin alterar el esquema. El orden de bloqueos I4, la auditoría sin datos sensibles/montos y el freno `COMMUNICATIONS_SEND_ENABLED=false` permanecen intactos.
- **Límites explícitos (actualizado 16/12/2026 con Entrega 3):**
  - En la Entrega 3 se incorporaron los dos nuevos eventos reales del ciclo crediticio (`credit_disbursed` y `credit_settled`, ambos con finalidad `operational` y emisión/reverso transaccionales), se rediseñó la pestaña **Reglas** (`RulePanel.vue`) en vista agrupada por Evento con sub-pestañas `Correo | SMS | WhatsApp` y se añadió la alternancia compacta `Editor | Vista previa` con guía de límites y consumo aproximado por variable.
  - Por decisión explícita de producto confirmada el 16/12/2026, se levantó la asimetría por canal de `{monto}`: `{monto}` queda habilitado de forma uniforme en **Correo, SMS y WhatsApp** para los eventos transaccionales (`payment_received`, `credit_disbursed` y `credit_settled`, obtenido siempre de evidencia original del dominio), manteniendo `upcoming_due` sin `{monto}` y conservando intacta la prohibición de registrar montos, folios, contactos o contenido renderizado en `activity_log` y en props de Inertia.
  - Permanecen fuera de alcance `COMMUNICATIONS_SEND_ENABLED=true`, I2 externo autenticado, webhooks de ZeptoMail y `Configuración → Integraciones`.

Ver [contrato de canales](../reference/canales-comunicacion.md), [contrato de eventos](../reference/eventos-comunicacion.md) y [plantillas globales](../reference/plantillas-notificaciones.md).
