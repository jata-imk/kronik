# Comunicaciones y notificaciones

## Barrido conjunto final contra `main` y PR de endurecimiento — 16/12/2026

- **Iniciativa en Notion:** [3fe61db7db7f81e4af50c4f0f3ab7e41](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41) («Kronik · Comunicaciones por canales, envíos y seguimiento»).
- **Base funcional evaluada:** `origin/main` (`48eabfd869acf070708c39e847ff095fbcd21f4e`) ... `feat/comunicaciones-notificaciones` (`bdd5ee6ae769031cb402dda7ccbfd60be884d284`) — 161 commits (0 detrás de `main`), 434 archivos y 13 migraciones.
- **Inventario acumulado de PR incluidas en `feat/comunicaciones-notificaciones` contra `main`:**
  - Comunicaciones y entorno: PRs #93–#98 (I0–I4), #118 (experiencia PrimeVue), #119 (pulido UX), #120 (pruebas SMS), #122 (estandarización `APP_ENV`, ADR 0057), #123 (remitente institucional ZeptoMail), #126 (Entrega 1 previsualización unificada y correos del sistema), #127 (Entrega 2 base extensible ADR 0058) y #128 (Entrega 3 `credit_disbursed`/`credit_settled`, `{monto}` uniforme y UX multicanal de Reglas).
  - Cambios transversales también integrados en la rama: PRs #113, #114, #115, #116 (optimización CI), #117 (roadmap cotización) y #121/#124/#125 (identidad de clientes / Personas / Captura comercial, con `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA=false` por defecto).
- **Rama de cierre del barrido e integración (17/12/2026):** `fix/comunicaciones-cierre-barrido` (`6f3ee2496742b511a1475704e65578a39f0e6603`) → [PR #129](https://github.com/jata-imk/kronik/pull/129) aprobó el CI remoto a la primera (**15/15 checks en verde** en [CI #50097202504](https://github.com/jata-imk/kronik/actions/runs/50097202504), incluidos `backend (1)`–`(2)`, `concurrency` MariaDB, `frontend`, `build`, `documentation`, `pdf`, `e2e (1)`–`(6)`, `changes` y `test`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `d3e869513b65ff3d921ef625c31b77c88a5bf74d` (árbol idéntico bit a bit a `6f3ee24`, conservando ramas).
- **Hallazgos del barrido conjunto resueltos antes de `main`:**
  - **P1 — Exclusión uniforme de `captura_historica_pendiente`:** alineados `PagoService::registrar()`, `CommunicationEventService::isEligible()` y `CommunicationEventCatalog::isEventCurrent()` para que `payment_received` y `upcoming_due` respeten `CapturaHistoricaService::permiteAvisosFinancieros()` igual que `credit_disbursed` y `credit_settled`.
  - **P2 — Webhooks Meta y endpoints salientes:** `throttle:communication-webhooks` (120/min por IP) en `routes/api.php`, respuesta `403` uniforme en `CommunicationWebhookController` (sin oráculo `404` vs `403`), y `throttle:communication-outbound-test` (10/min por usuario/IP con mensaje 429 en español) en `POST comunicaciones/prueba` y `POST comunicaciones/comprobar-conexion`.
  - **P2 — Contexto sin sucursal activa:** `CommunicationController::index()` y `ConsentClientLookupService` devuelven historial/consentimientos/clientes vacíos cuando `current_sucursal_id === null`, sin empatar filas con `sucursal_id IS NULL`.
  - **P2 — Configuración y migraciones:** eliminado `env('E2E_SIC_FIXTURES')` de `AppServiceProvider` vía `config('sic.e2e_fixtures')`, normalizado `filter_var(..., FILTER_VALIDATE_BOOLEAN)` en `config/identidad-clientes.php`, usada conexión/tabla configurable de `activitylog` en `2026_11_20_100000_create_communication_delivery_tables.php`, y documentado `php artisan route:clear` previo a `migrate` en [preparar-comunicaciones-vps.md](../how-to/preparar-comunicaciones-vps.md).
  - **P2 — Pruebas de auditoría y limpieza documental:** añadidas aserciones explícitas de persistencia para `notification_template.updated`, `notification_template.versioned` (`NotificationTemplateTest`) y `prospecto.capturado` (`CapturaComercialTest`); limpiadas menciones obsoletas previas a PR #122/#126 en guías activas, CLI `CleanSmsTestData`, [adr-0056-modo-prueba-sms-aislado.md](../explanation/adr-0056-modo-prueba-sms-aislado.md), [adr-0058-arquitectura-extensible-comunicaciones.md](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md) y emisores completos de `communication.delivery_cancelled` en [auditoria-eventos.md](../reference/auditoria-eventos.md).
  - **P3 — Pulido:** añadidos textos en español para `timing_changed`, `interrupted`, `queue_delayed` y `rate_limited` en `HistoryPanel.vue`, `form.clearErrors()` en `changeChannel()` de `Notifications.vue`, retiro de rama `pair` sin uso en `Index.vue` y `render_mode` en `CommunicationTestPreviewService::previewForWhatsApp()`.
- **Evidencia local del barrido y PR de cierre (16/12/2026):**
  - **Revisión `/review medium` de la PR de cierre:** `PASS` (**0 P0, 0 P1, 0 P2**).
  - **Backend focal (11 archivos de prueba):** **153/153 pruebas aprobadas** (incluidas nuevas regresiones en `CommunicationCreditEventsTest`, `CommunicationWebhookTest`, `CommunicationManagementTest`, `NotificationTemplateTest` y `CapturaComercialTest`).
  - **Frontend (`npm run test:unit`):** suite completa sobre `bdd5ee6` **99/99 archivos · 374/374 pruebas aprobadas** + revalidación focal post-edición **3/3 archivos · 33/33 pruebas aprobadas**.
  - **Formato, lint y build:** Pint (`--dirty --test`) **PASS (20/20 archivos)**, Biome **0 errores** (3/3 archivos Vue), `npm run build` **PASS** (1 m 26 s).
  - **Documentación y enlaces:** **916/916 enlaces locales** verificados en 80 archivos Markdown del diff acumulado contra `main` (**0 rotos**, 36/36 documentos nuevos cubiertos en índice Diátaxis y `docs/topic/`), más **101/101 enlaces** en los documentos editados de esta PR.
- **Pendientes reales fuera de esta iniciativa (entregas independientes posteriores):** `COMMUNICATIONS_SEND_ENABLED` permanece en `false`; I2 externo autenticado (LabsMobile), webhooks de rebotes ZeptoMail y `Configuración → Integraciones`.
- **Siguiente paso:** `feat/comunicaciones-notificaciones` queda lista y validada del lado de Comunicaciones; el merge hacia `main` se pospone intencionalmente hasta concluir la iniciativa paralela de «Cotización a crédito» (pendiente sincronizar la nota de cierre del barrido #129 en la iniciativa Notion `3fe61db7db7f81e4af50c4f0f3ab7e41` cuando vuelva a haber acceso a Notion).

## Entrega 3 — Nuevos eventos de crédito (`credit_disbursed`/`credit_settled`), `{monto}` uniforme y UX multicanal de Reglas — 16/12/2026

- **Tarea en Notion:** [43661db7db7f81e3915cca36544d8700](https://app.notion.com/p/43661db7db7f81e3915cca36544d8700) (subtarea de [3fe61db7db7f81e4af50c4f0f3ab7e41](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41), cerrada en `Done` el 16/12/2026 tras despliegue y validación QA confirmados por José).
- **Rama y commits:** `feat/comunicaciones-eventos-credito-reglas` creada desde `feat/comunicaciones-notificaciones` (`804463891e1f259258af95592814ec7b93494b10`); código en `d8b120e94bd05861b9ff09fc2f109253d383c80e`; **0 migraciones nuevas** propias de Comunicaciones (`communication_events` conserva `event_type` `varchar(40)`, `event_key` `varchar(120)` y `source_pago_id`).
- **Integración (16/12/2026):** [PR #128](https://github.com/jata-imk/kronik/pull/128) aprobó el CI remoto a la primera (**15/15 checks en verde** en [CI #49881284072](https://github.com/jata-imk/kronik/actions/runs/49881284072), incluidos `backend (1)`–`(2)`, `concurrency` MariaDB, `frontend`, `build`, `documentation`, `pdf`, `e2e (1)`–`(6)` y `test`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `803a9b52dc448a65efd893efd7fbe61b56ae2870` (sin conflictos sobre `d0df7b9`, conservando ramas; `pre-push` del árbol integrado aprobado con **1,471 pruebas backend, 2 omitidas optativas, 54,279 aserciones**, Vitest y `vite build`).
- **Cambios principales:**
  - **Nuevos eventos reales del ciclo de crédito (`CommunicationEventType` + `CommunicationEventCatalog` + `CommunicationEventService`):**
    - `credit_disbursed` (`operational`, `event_key = disbursement:{desembolso_id}`): emitido dentro de la misma transacción de `DesembolsoService::registrar()` después de `ProyeccionCreditoService::sincronizar()`, solo en desembolsos vivos (excluye `captura_historica_pendiente` y revalida `CapturaHistoricaService::permiteAvisosFinancieros()` en `isEventCurrent()`). `{fecha_desembolso}` y `{monto}` provienen estrictamente de `credito_desembolsos` (`fecha_efectiva` e `importe` efectivo desembolsado, nunca sustituido por `capital_inicial`).
    - `credit_settled` (`operational`, `event_key = settlement:{pago_id}`): emitido dentro de la misma transacción de `PagoService::registrar()` bajo `Credito::lockForUpdate()` cuando el estado operativo resultante es `liquidado` (tanto por `operacion=liquidacion` vía `MotorAnticipos` como por pago ordinario final con saldo cero), respetando `permiteAvisosFinancieros()`. `PagoService::reversar()` cancela tanto `payment:{id}` (`payment_reversed`) como `settlement:{id}` (`settlement_reversed`) en la misma transacción; antes del despacho, `isEventCurrent()` revalida contra la evidencia original mediante `LecturaCreditoService::estado()` (*fail-closed* si se altera la evidencia o se reabre el crédito, sin motor financiero paralelo).
    - Revocar consentimiento `operational` cancela automáticamente pendientes de `payment_received`, `credit_disbursed` y `credit_settled` vía `CommunicationEventCatalog`, sin tocar `upcoming_due`.
  - **Variables uniformes en todos los canales y guía de límites/consumo:**
    - Por decisión explícita de producto (16/12/2026), `{monto}` queda habilitado de forma uniforme en **Correo, SMS y WhatsApp** para eventos transaccionales (`payment_received`, `credit_disbursed`, `credit_settled`), eliminando diferencias por canal; `upcoming_due` mantiene `{nombre}`, `{fecha_vencimiento}` y `{folio_credito}` en los tres canales.
    - `CommunicationEventCatalog` expone `consumo_aproximado` en todas las variables (`TemplateVariablesPanel.vue` y bloque WhatsApp de `RulePanel.vue`), y `Notifications.vue` añade contador en vivo + recordatorio de límites (SMS 2 segmentos / 306 GSM o 134 Unicode al sustituir datos reales; Correo asunto 160 / texto plano 2,000).
  - **UX multicanal agrupada por Evento (`RulePanel.vue` + `Index.vue`) y alternancia compacta `Editor | Vista previa` (`Notifications.vue` + `TemplatePreview.vue` + `RulePanel.vue`):**
    - `RulePanel.vue` reemplaza la tabla plana `(Evento, Canal)` y los dos selectores sueltos por una lista agrupada por Evento (los 4 eventos con estado de Correo, SMS y WhatsApp visible de un vistazo) y sub-pestañas segmentadas por canal (`Correo | SMS | WhatsApp`) con navegación por teclado (`ArrowLeft`/`ArrowRight`/`Home`/`End` + `Enter`/`Espacio`), protección de captura y restauración de foco al cancelar descarte, inmutabilidad en solo consulta y responsividad verificada en escritorio, 390 px y 320 px, claro y oscuro.
    - `Notifications.vue` y el bloque de plantilla Meta de `RulePanel.vue` alternan entre `Editor` y `Vista previa` mediante pestañas segmentadas accesibles sin apilar altura vertical innecesaria.
  - **Auditoría y límites:** sin códigos nuevos en `ActivityEvent`; reutiliza `communication.event_prepared` y `communication.event_cancelled` (actor sistema, `team_id`/`sucursal_id` estables del crédito, `inheritActorContext: false`, lista blanca sin montos, folios, contactos ni texto) y `communication.rule_configured`. `COMMUNICATIONS_SEND_ENABLED=false`; sin eventos sin disparador real, sin I2 externo, sin webhooks ZeptoMail ni `Configuración → Integraciones`.
- **Revisión `/review medium` (16/12/2026):**
  - Barrido completo estático sobre `feat/comunicaciones-notificaciones...HEAD`: **0 P0**, **0 P1**, **3 P2** (hardening en `isEventCurrent()` de `credit_settled` exigiendo `in_array($pago->tipo, ['pago', 'liquidacion'], true)`, retorno automático a la pestaña `Editor` ante errores de validación en `subject`/`body` en `Notifications.vue` y `RulePanel.vue`, y activación manual por `Enter`/`Espacio` en las pestañas `Editor | Vista previa` de `Notifications.vue` para evitar peticiones accidentales al navegar con flechas) y **1 P3** (retiro de `selectedChannelMeta` sin uso en `RulePanel.vue`), además de pulido visual proporcional en el tablist de canales de escritorio (eliminando truncado de `WhatsApp` a `1280 px`) y ajuste del selector de pestañas superiores en el E2E de solo lectura.
  - Todas las correcciones agrupadas localmente con pruebas de regresión y **revisión incremental cerrada en `PASS` (0 P0, 0 P1, 0 P2 pendientes)**.
- **Evidencia local verificada (16/12/2026):**
  - **Suite backend completa (`php artisan test`):** **1,461 aprobadas, 2 omitidas optativas, 54,165 aserciones** (1,054.5 s; incluye `CommunicationCreditEventsTest` **6/6**, `CommunicationExtensibleBaseTest` **7/7**, `CommunicationReadinessTest`, `CreditoPagosTest`, `CreditoAnticiposTest`, `CapturaHistoricaTest`, `CommunicationDeliveryTest`, `CommunicationManagementTest`, `CommunicationUnifiedPreviewTest` y `NotificationTemplateTest`). Escenario concurrente I4 de reverso de `credit_settled` añadido en `tests/Concurrency/comunicaciones.php` (ejecución en job `concurrency` MariaDB de CI).
  - **Frontend (`npm run test:unit`):** suite completa **98/98 archivos · 373/373 pruebas aprobadas** + revalidación focal post-revisión (`RulePanel.test.js` **4/4**, `Notifications.test.js` **4/4**, `Index.test.js` **28/28**, `communicationCatalogDefaults.test.js` **2/2** — **38/38 pruebas aprobadas**).
  - **Lint, formato y build:** Pint (`--dirty --test`) **PASS (11/11 archivos)**, Biome **0 errores** en todos los archivos JS/Vue modificados y `npm run build` aprobado (1 m 8 s).
  - **E2E Playwright aislado (`E2E_FRESH_DATABASE=true`, barreras cerradas, arnés `node tests/E2E/run.js`):** **16/16 escenarios verificados** (`communications.spec.js` **13/13** + `notificaciones.spec.js` **3/3**, incluyendo nuevo escenario de Reglas multicanal en escritorio, 390 px y 320 px, claro y oscuro, con 0 errores de consola y 0 desbordamiento horizontal; inspección visual confirmada en escritorio y móvil 320 px claro/oscuro).
  - **Documentación viva:** **114/114 enlaces locales** verificados sin rotos; actualizados [auditoria-eventos.md](../reference/auditoria-eventos.md), [eventos-comunicacion.md](../reference/eventos-comunicacion.md), [canales-comunicacion.md](../reference/canales-comunicacion.md), [plantillas-notificaciones.md](../reference/plantillas-notificaciones.md), [adr-0058-arquitectura-extensible-comunicaciones.md](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md) y esta Agent Note.
- **Despliegue y validación QA confirmados por José (16/12/2026):** José confirmó el despliegue en la VPS QA (`feat/comunicaciones-notificaciones`, corte preparado `9cd75a2`) y que todo quedó funcionando correctamente (evidencia reportada por el usuario, sin acceso directo a la VPS ni transcripción de salidas o secretos). Subtarea cerrada en `Done`.
- **Siguiente paso:** barrido conjunto de todas las PR de `feat/comunicaciones-notificaciones` contra `main` antes del merge final; permanecen como entregas independientes posteriores I2 externo autenticado (LabsMobile), webhooks de rebotes ZeptoMail y `Configuración → Integraciones`.

## Entrega 2 — Base extensible (`ADR 0058`, `ChannelDriver`, catálogo de eventos y 4 finalidades) — 15/12/2026

- **Tarea en Notion:** [43661db7db7f8181a422f1030995d27e](https://app.notion.com/p/43661db7db7f8181a422f1030995d27e) (subtarea de [3fe61db7db7f81e4af50c4f0f3ab7e41](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41)).
- **Rama y commits:** `feat/comunicaciones-base-extensible` creada desde `feat/comunicaciones-notificaciones` (`92c4158`); código en `b831d3169dcd9b6370f74a452ec86081d2516aca`; 0 migraciones nuevas (`communication_consents.purpose` es `varchar(30)` y `event_type` `varchar(40)`).
- **Integración (15/12/2026):** [PR #127](https://github.com/jata-imk/kronik/pull/127) aprobó el CI remoto (**15/15 checks** en [CI #49622650916](https://github.com/jata-imk/kronik/actions/runs/49622650916) tras reejecutar manualmente dos checks inestables, incluidos `backend (1)`–`(2)`, `concurrency`, `frontend`, `build`, `documentation`, `pdf` y `e2e (1)`–`(6)`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `23a77d0ce686f0ea7e11f44c219d65b9dfb55fa8` (árbol idéntico bit a bit a `b831d31`, conservando ramas).
- **Cambios principales:**
  - **ADR 0058 (`docs/explanation/adr-0058-arquitectura-extensible-comunicaciones.md`):** fija la frontera permanente entre Comunicaciones (clientes), Correos transaccionales del sistema (`AccountMailFactory`/`SystemMailCatalog`) e Integraciones; el patrón `ChannelRegistry` + `ChannelDriver`; el catálogo tipado de eventos y variables por `(evento, canal)`; y las 4 finalidades de consentimiento. Enlazado desde `ADR 0049`, `docs/explanation/index.md` y `docs/topic/comunicaciones-notificaciones.md`.
  - **Patrón Adaptador pragmático (`ChannelRegistry` + 3 `ChannelDriver`):** `EmailChannelDriver`, `LabsMobileSmsChannelDriver` y `MetaWhatsAppChannelDriver` (registrados como singletons en `AppServiceProvider`, conservando `ChannelTransport` y los 3 transportes como capa delegada). Encapsulan metadatos, reglas/normalización de configuración, estado técnico del Stepper (`ChannelConnectionStatus`), extracción de contacto, prevalidación/rate-limit/envío/reconciliación y `checkConnection` (sacando el `Http::get` directo de Meta fuera de `CommunicationController`). Eliminan ramas `match`/`if` dispersas en `CommunicationChannelService`, `CommunicationChannelStatusService`, `CommunicationOrchestrator`, `ConfigureChannelRequest` y `CommunicationController`, preservando intacto el contrato y pruebas de Meta/WhatsApp y el orden de bloqueos I4.
  - **Catálogo tipado de eventos y variables por `(evento, canal)` (`CommunicationEventType` + `CommunicationEventCatalog`):** fuente única de verdad en backend para `payment_received` y `upcoming_due` alimentando Form Requests, `NotificationContent`, `CommunicationRuleService`, `CommunicationOrchestrator`, `CommunicationTestPreviewService` y props Inertia (`communicationCatalog`, `templateCatalog`). Política declarativa de variables: `{nombre}`, fecha del evento (`{fecha_pago}` en pago recibido / `{fecha_vencimiento}` en próximo vencimiento) y `{folio_credito}` en todos los canales; `{monto}` restringido únicamente a Correo en eventos transaccionales y bloqueado en SMS/WhatsApp por privacidad (filtrado también para no persistir `monto` en `message_snapshot` de SMS ni en la salida de WhatsApp).
  - **4 finalidades de consentimiento (`CommunicationConsentPurpose`):** `operational` («Avisos de operación y pagos»), `preventive` («Recordatorios de vencimiento»), `security` («Alertas de seguridad») y `service_updates` («Novedades del servicio») con opt-in independiente y textos no técnicos en `ConsentPanel.vue` y `Clientes/Show.vue`. `CommunicationOrchestrator::revokeConsent()` cancela salidas pendientes de todos los eventos pertenecientes a la finalidad revocada consultando `CommunicationEventCatalog` (sin afectar otras finalidades si la revocada aún no tiene eventos registrados).
  - **Mantenibilidad frontend:** nuevo helper compartido `communicationCatalogDefaults.js` y derivación de canales, eventos, finalidades y variables permitidas desde props del backend en `Index.vue`, `Notifications.vue`, `ChannelPanel.vue`, `RulePanel.vue`, `ConsentPanel.vue`, `HistoryPanel.vue`, `TestPanel.vue` y `Clientes/Show.vue`, conservando intactos `ChannelEmailFields.vue`, `channelFormConfig.js`, `TestPreviewCard.vue` y `SystemMailCatalogPanel.vue`.
  - **Auditoría y límites:** sin eventos de auditoría nuevos (`ActivityEvent`); conserva actor, sujeto, equipo/sucursal y lista blanca sin secretos, montos, folios, contactos ni texto en `activity_log`. `COMMUNICATIONS_SEND_ENABLED=false`; sin disparadores `credit_disbursed`/`credit_settled` ni rediseño agrupado de Reglas (Entrega 3).
- **Revisión `/review medium` (15/12/2026):**
  - Barrido completo estático sobre `feat/comunicaciones-notificaciones...HEAD`: **0 P0**, **2 P1** (validar placeholders prohibidos/heredados también en `NotificationContent::render()` y `CommunicationOrchestrator::render()` + filtrar `$variables` a `$allowedKeys` para no filtrar `monto` a `message_snapshot` de SMS; unificar validación de llaves malformadas/anidadas en `CommunicationEventCatalog::assertValidPlaceholders()` respetando con `$strictBraces = false` el contrato histórico `{}` de WhatsApp), **4 P2** (atribución exacta de errores a `subject` vs `body`, blindaje escalar del JSON Meta contra HTTP 500, fail-closed en `isAmountRestrictedFor(null, ...)` y `allowedVariableKeys(null, ...)`, y rama explícita SMS en `CommunicationTestPreviewService::preview()`) y **3 P3** (retiro de constantes obsoletas, guarda `$allowedKeys !== []`, `usesGlobalTemplatesFor` + `ejemplo ?? ""` en `RulePanel.vue` y `clearErrors` al cambiar evento en `Notifications.vue`).
  - Todas las correcciones agrupadas localmente con regresiones en `CommunicationExtensibleBaseTest` y **revisión incremental cerrada en `PASS` (0 P0, 0 P1, 0 P2 pendientes)**.
- **Evidencia local verificada (15/12/2026):**
  - **Suite backend completa (`php artisan test`):** **1,455 aprobadas, 2 omitidas optativas, 53,993 aserciones** (597.7 s; incluye `CommunicationExtensibleBaseTest` **7/7** y `CommunicationManagementTest` **26/26**).
  - **Frontend (`npm run test:unit`):** suite completa **97/97 archivos · 369/369 pruebas** + revalidación focal post-revisión de Comunicaciones **11/11 archivos · 63/63 pruebas aprobadas**.
  - **Lint, formato y build:** Pint (`--dirty`) **PASS (30/30 archivos)**, Biome **0 errores** en los 12 archivos JS/Vue tocados y `npm run build` aprobado (35.8 s).
  - **E2E Playwright aislado (`E2E_FRESH_DATABASE=true`, arnés oficial `node tests/E2E/run.js`, barreras cerradas):** **15/15 escenarios aprobados** (`communications.spec.js` **12/12** + `notificaciones.spec.js` **3/3**, 9.7 m; 0 errores de consola).
  - **Documentación viva:** **142/142 enlaces locales** verificados sin rotos; actualizados [adr-0058-arquitectura-extensible-comunicaciones.md](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md), [adr-0049-orquestacion-comunicaciones-externas.md](../explanation/adr-0049-orquestacion-comunicaciones-externas.md), [explanation/index.md](../explanation/index.md), [topic/comunicaciones-notificaciones.md](../topic/comunicaciones-notificaciones.md), [canales-comunicacion.md](../reference/canales-comunicacion.md), [eventos-comunicacion.md](../reference/eventos-comunicacion.md), [plantillas-notificaciones.md](../reference/plantillas-notificaciones.md), [auditoria-eventos.md](../reference/auditoria-eventos.md) y esta Agent Note.
- **Siguiente paso:** continuar con la **Entrega 3** ([43661db7db7f81e3915cca36544d8700](https://app.notion.com/p/43661db7db7f81e3915cca36544d8700) — `credit_disbursed`/`credit_settled` y UX multicanal de Reglas) desde `feat/comunicaciones-notificaciones`. Despliegue acumulado en VPS QA pendiente (0 migraciones nuevas en Entregas 1–2; ejecutar `php artisan route:clear && php artisan route:cache` si aplica).

## Entrega 1 — Previsualización unificada (pruebas por canal y correos del sistema) — 14/12/2026

- **Tarea en Notion:** [43261db7db7f813fb5cbecd16528678a](https://app.notion.com/p/43261db7db7f813fb5cbecd16528678a) (subtarea de [3fe61db7db7f81e4af50c4f0f3ab7e41](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41), pendiente de despliegue y validación manual en VPS QA).
- **Rama y commits:** `feat/comunicaciones-previsualizacion-unificada` creada desde `feat/comunicaciones-notificaciones` (`8e16462`); código en `922cd42e0dfde97d668fea7d358469d950ac0e43`.
- **Integración (15/12/2026):** [PR #126](https://github.com/jata-imk/kronik/pull/126) aprobó el CI remoto a la primera (**15/15 checks** en [CI #49589056791](https://github.com/jata-imk/kronik/actions/runs/49589056791), incluidos `backend (1)`–`(2)`, `concurrency`, `frontend`, `build`, `documentation`, `pdf` y `e2e (1)`–`(6)`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `26a582a9f9b31d695b3d34d0d1da98b3d8f4d0dc` (árbol idéntico bit a bit a `922cd42`, conservando ramas).
- **Suite backend completa (`pre-push` sobre `922cd42`):** **1,448 aprobadas, 2 omitidas optativas, 53,814 aserciones** + `vite build`.
- **Cambios principales:**
  - **Correos del sistema en solo lectura (`SystemMailCatalog` + `SystemMailCatalogPanel.vue`):** nueva sección secundaria **Correos del sistema** dentro de **Comunicaciones → Plantillas** (`?origen=sistema&correo_sistema=invitacion|recuperacion|verificacion`, protegida por `read plantillas-notificaciones`) que previsualiza en HTML seguro (`TemplateHtmlView::withStrictCsp` + `<iframe sandbox="" referrerpolicy="no-referrer">`) y texto plano los **3 correos transaccionales activos reales** de `AccountMailFactory` (**Invitación de cuenta**, **Recuperación de contraseña** y **Verificación de correo**) con datos ficticios (`Andrea Martínez`, `preview.example.invalid`, `SOLO-VISTA-PREVIA`), sin consultar usuarios ni emitir tokens reales. `PreviewAccountMail` (`mail:preview`) reutiliza la misma fuente `SystemMailCatalog`.
  - **Retiro de código muerto de Jetstream:** retirados `resources/views/emails/team-invitation.blade.php`, `app/Actions/Jetstream/InviteTeamMember.php` y el registro `inviteTeamMembersUsing` en `JetstreamServiceProvider`, manteniendo intactos los bloqueos `404` de `team-invitations/*`, `InviteTeamMemberTest` y `UserInvitationTest`.
  - **Vista previa por canal y selector opcional de plantilla activa en Pruebas (`CommunicationTestPreviewService` + `TestPreviewCard.vue` + `TestPanel.vue`):** `POST /comunicaciones/prueba/previsualizar` (accesible en solo lectura con `read comunicaciones`) ofrece vista previa previa al envío en Correo (texto/HTML en `iframe` seguro + `from_name`/`reply_to`), SMS (medición autoritativa de segmentos `SmsText` bloqueando > 2 segmentos tanto en simulación como en envío real) y WhatsApp (regla local del equipo sin consultar Meta). Permite elegir entre mensaje fijo de prueba o plantilla activa compatible con **Datos de ejemplo** o **Marcadores sin sustituir** (nunca consulta clientes reales).
  - **Paridad de prueba controlada de Correo con SMS (`EmailTestService` + `SendEmailTestRequest`):** permite ejecutar pruebas controladas de Correo en `local`/`qa` cuando el canal del equipo está en `En preparación para pruebas` (`testing`) o `Aprobado` (`approved`) sin exigir activarlo (`enabled = true`), expone los bloqueos exactos en lenguaje no técnico con botón `Ir a Canales` y soporta envío de plantillas activas texto o HTML conservando `MAIL_FROM_ADDRESS`, nombre visible, `Reply-To` y `COMMUNICATIONS_SEND_ENABLED=false`.
  - **Auditoría y seguridad:** sin eventos nuevos; `EmailTestService` y `SmsTestService` respetan la lista blanca estricta de `ActivityLogService` (`state: test_template / simulated_template / real_template` y `related: notification_template_version` cuando aplica, sin correos, teléfonos ni contenido). Las previsualizaciones de solo lectura no generan actividad ni `communication_deliveries`.
- **Revisión `/review medium` (15/12/2026):**
  - Barrido completo estático sobre `feat/comunicaciones-notificaciones...HEAD`: **0 P0**, **2 P1** (limpieza de borradores/errores y guardas `editable`/`create` al pasar a `origen=sistema` en `Notifications.vue` + pruebas de descarte; mover `emailBlockers` e `Ir a Canales` fuera de `<form v-if="canTest">` en `TestPanel.vue` para paridad con SMS y solo consulta), **5 P2** (`TemplateHtmlView::withStrictCsp()` sustituyendo CSP previa, validación estricta de `COMMUNICATIONS_TEST_RECIPIENT` en `EmailTestService::authorizedRecipient()`, desacoplar `initialPreview` del watch de red en `TestPreviewCard.vue` + propagar mensajes HTTP 429, quitar clave duplicada `notification_template_id` en `lang/es/validation.php`, y limpiar `testWhatsappEventType` desactualizado en `Index.vue`/`TestPanel.vue`) y **4 P3** (retiro de referencia obsoleta a `InviteTeamMember.php` en `docs/equipos-jetstream.md`, mensajes `notification_template_id.min`, `aria-current` + guarda `route` en `SystemMailCatalogPanel.vue`).
  - Todas las correcciones agrupadas localmente con regresiones y **revisión incremental cerrada en PASS (0 P0, 0 P1, 0 P2 pendientes)**.
- **Evidencia local (14–15/12/2026):**
  - **Backend focal post-revisión (`CommunicationUnifiedPreview`, `CommunicationEmailIdentity`, `CommunicationManagement`, `LabsMobileSmsTestInterface`, `NotificationTemplate`, `PreviewAccountMail`, `InviteTeamMember`, `UserInvitation`, `EnvironmentStandardization`):** **135/135 pruebas · 1,738 aserciones aprobadas** (incluyendo **6/6** en `CommunicationUnifiedPreviewTest`).
  - **Frontend (`npm run test:unit`):** suite completa **96/96 archivos · 364/364 pruebas** y revalidación focal post-revisión de Comunicaciones **10/10 archivos · 59/59 pruebas aprobadas**.
  - **Lint y build:** Pint (`--dirty`) **PASS (16/16 archivos)**, Biome **0 errores** y `npm run build` aprobado (46.5 s).
  - **E2E Playwright aislado (`E2E_FRESH_DATABASE=true`, barreras cerradas):** **15/15 escenarios aprobados** (`communications.spec.js` **10/10** previos + **2/2** nuevos de Correos del sistema y Pruebas con plantilla activa + `notificaciones.spec.js` **3/3**; 0 errores de consola y 0 desbordamiento horizontal en escritorio y móvil 390 px, claro y oscuro).
- **Documentación viva actualizada:** [canales-comunicacion.md](../reference/canales-comunicacion.md), [plantillas-notificaciones.md](../reference/plantillas-notificaciones.md), [auditoria-eventos.md](../reference/auditoria-eventos.md), [probar-comunicaciones.md](../how-to/probar-comunicaciones.md), [equipos-jetstream.md](../equipos-jetstream.md) y esta Agent Note.
- **Pendiente real:** despliegue en VPS QA (sin migraciones nuevas; ejecutar `php artisan route:clear && php artisan route:cache` si aplica) y validación manual de Correo en estado `testing` con plantilla HTML activa + sección «Correos del sistema». Siguiente entrega: [Entrega 2 — Base extensible (`ADR 0058`, `ChannelDriver`, `CommunicationEventCatalog` y 4 finalidades)](https://app.notion.com/p/43661db7db7f8181a422f1030995d27e).

## Correo remitente institucional / ZeptoMail (`From:` verificado + Nombre visible + `Reply-To`) — 14/12/2026

- **Tarea en Notion:** [43661db7db7f814bbfa1f9baf8c1df1d](https://app.notion.com/p/43661db7db7f814bbfa1f9baf8c1df1d) (subtarea de [3fe61db7db7f81e4af50c4f0f3ab7e41](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41), cerrada en `Done` el 14/12/2026).
- **Rama y commits:** `feat/comunicaciones-correo-remitente` creada desde `feat/comunicaciones-notificaciones` (`95e7809`); código en `63384703f194d31ed806f1691cb90268212a4cbf`.
- **Integración (14/12/2026):** [PR #123](https://github.com/jata-imk/kronik/pull/123) aprobó el CI remoto a la primera (**15/15 checks** en [CI #49361583450](https://github.com/jata-imk/kronik/actions/runs/49361583450), incluidos `backend (1)`–`(2)`, `concurrency`, `frontend`, `build`, `documentation`, `pdf` y `e2e (1)`–`(6)`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `20176464fa20e3306fcb249ddd99826af4024cdf` (árbol idéntico bit a bit a `6338470`, conservando ramas).
- **Suite backend completa (`pre-push` sobre `6338470`):** **1,442 aprobadas, 2 omitidas optativas, 53,633 aserciones** + `vite build`.
- **Cambios principales:**
  - **Remitente técnico institucional no editable (`EmailConfiguration` + `CommunicationMail` + `EmailTransport`):** `CommunicationMail` (actualizado a `Envelope` + `Content` de Laravel 11), `EmailTransport::send()` y `CommunicationController::sendTest()` usan siempre `MAIL_FROM_ADDRESS` desde `config/mail.php` como `From:` (rechazando vacío, malformado y el placeholder `hello@example.com`). El Paso 1 (**Conexión**) del Stepper de Correo queda completado automáticamente cuando el transporte SMTP/real y `MAIL_FROM_ADDRESS` son válidos, sin requerir registro previo en BD ni editar direcciones técnicas desde la UI (paridad con SMS/`LABSMOBILE_SENDER`).
  - **Identidad opcional no técnica en Canales → Correo:** migración reversible `2026_12_14_100000_add_email_identity_fields_to_communication_channels` añade `from_name` (`varchar(120)`) y `reply_to` (`varchar(255)`) nullable y limpia `sender = null` en filas `email` (conservando `sender` solo para WhatsApp). Cadena determinista de respaldo del nombre visible: `channel.from_name` → `EmpresaConfiguracion.nombre_comercial` → `razon_social` → `MAIL_FROM_NAME` (distinto de `Example`) → `APP_NAME` → `Kronik`. `Reply-To` opcional admite cualquier correo válido (incluido Gmail) sin alterar `From:` ni romper SPF/DKIM/DMARC.
  - **Validación, seguridad y auditoría:** `ConfigureChannelRequest` y `CommunicationChannelService` prohíben `sender`/`secret` en Correo y SMS, prohíben `from_name`/`reply_to` en SMS/WhatsApp, rechazan caracteres de control ASCII/Unicode (`\p{Cc}\p{Zl}\p{Zp}`) y exponen solo mensajes claros en español (`lang/es/validation.php`). Activar Correo exige conexión y dirección institucional válidas (paridad con SMS). `CommunicationChannelService::persist()` reutiliza `ActivityEvent::CommunicationChannelConfigured` con `changed_fields` (solo nombres de campo, nunca valores de correo, nombre ni secretos) y omite registros no-op; matriz actualizada en [auditoria-eventos.md](../reference/auditoria-eventos.md).
  - **Frontend modular y reutilizable:** nuevo componente `ChannelEmailFields.vue` (reutilizando `FieldHelp.vue`, con guarda de solo consulta, `role="alert"` y `aria-describedby` dinámico) y módulo de utilidades compartidas `channelFormConfig.js` (unificando defaults, payloads estrictos por canal, `canEnableChannel`, `canCheckChannelConnection` e `isEmailTestReady` entre `Index.vue`, `ChannelPanel.vue` y `TestPanel.vue`), retirando el caso especial `hasSender` en `ChannelStepper.vue` / `channelStepperAction.js` y añadiendo `novalidate` al formulario de `ChannelPanel.vue` para priorizar validación española del servidor.
  - **Límites y ADR 0057:** sin banderas `*_QA_*` ni variables nuevas; mantiene `COMMUNICATIONS_SEND_ENABLED=false` y pruebas controladas solo en `local`/`qa`. Fuera de alcance: vista previa/selector de plantillas en Pruebas ([43261db7db7f813fb5cbecd16528678a](https://app.notion.com/p/43261db7db7f813fb5cbecd16528678a)) y webhooks de rebotes de ZeptoMail.
- **Revisión `/review medium`:**
  - Barrido completo estático contra `feat/comunicaciones-notificaciones`: **0 P0**, **4 P1** (caracteres de control Unicode/ASCII en `from_name`, guardas directas en `CommunicationChannelService`, auditoría duplicada no-op y actualización de matriz de auditoría), **4 P2** (guarda `Schema::hasTable` y `readiness()` sin consulta duplicada en `EmailConfiguration`, guarda de solo consulta y accesibilidad `role="alert"`/`aria-describedby` en `ChannelEmailFields.vue`, lint Biome en `Index.test.js` y DDL aislado de `RefreshDatabase`) y **3 P3** menores.
  - Todas las correcciones agrupadas localmente con regresiones y **revisión incremental cerrada en PASS (0 hallazgos pendientes)**.
- **Evidencia local (14/12/2026):**
  - Backend focal inicial (`Communication*`, `EmailIdentity`, `EnvironmentStandardization`, `NotificationTemplate`, `LabsMobile*`, `AccountMail`): **239/239 pruebas aprobadas** (tras actualizar `NotificationTemplateTest` a `Envelope`/`Content`, **34/34 · 335 aserciones**); revalidación focal post-revisión (`CommunicationEmailIdentity`, `CommunicationManagement`, `CommunicationExperience`, `CommunicationSchema`, `EnvironmentStandardization`, `CommunicationDelivery`, `LabsMobileConfiguration`): **91/91 pruebas · 1,368 aserciones aprobadas**.
  - Pint (`--dirty`): **PASS (19/19 archivos)**; Biome sobre los 11 archivos JS/Vue tocados: **0 errores**; `npm run build`: **aprobado** (37.6 s).
  - Frontend completo previo (`npm run test:unit`): **93/94 archivos · 356/357** antes de actualizar el caso antiguo de activación sin servicio en `Index.test.js`; revalidación focal post-revisión (`Index.test.js`, `ChannelStepper.test.js`, `ChannelEmailFields.test.js`, `channelFormConfig.test.js`, `TestPanel.test.js`): **5/5 archivos · 47/47 pruebas aprobadas**.
  - E2E Playwright aislado (`E2E_FRESH_DATABASE=true`, barreras cerradas): `communications.spec.js` **10/10 escenarios aprobados** (8/10 en la primera pasada + 2/2 en revalidación tras añadir `novalidate`, incluyendo nuevo escenario de Correo claro/oscuro escritorio y móvil 390 px, 0 errores de consola y 0 desbordamiento horizontal).
- **Documentación viva actualizada:** [canales-comunicacion.md](../reference/canales-comunicacion.md), [auditoria-eventos.md](../reference/auditoria-eventos.md), [preparar-comunicaciones-vps.md](../how-to/preparar-comunicaciones-vps.md), [probar-comunicaciones.md](../how-to/probar-comunicaciones.md) y esta Agent Note.
- **Despliegue y validación QA real confirmados por José (14/12/2026):** José actualizó `kronik.josetejero.com`, aplicó `2026_12_14_100000_add_email_identity_fields_to_communication_channels` y confirmó en QA: Paso 1 (**Conexión · Servicio listo**) completado automáticamente, respaldo automático del nombre comercial de la empresa, correo de prueba enviado vía ZeptoMail recibido en bandeja principal con nombre visible + remitente institucional verificado, y respuesta entregada correctamente en el buzón configurado en **Correo para respuestas (`Reply-To`)** (evidencia reportada por el usuario, sin acceso directo a la VPS ni publicación de direcciones o secretos). Cerrada en `Done`.
- **Seguimiento anotado para la siguiente PR ([43261db7db7f813fb5cbecd16528678a](https://app.notion.com/p/43261db7db7f813fb5cbecd16528678a)):** alinear la prueba controlada de Correo con SMS (`SmsTestService` / ADR 0056) para permitir ejecutarla en estado `En preparación para pruebas` (`testing`) o `Aprobado` (`approved`) sin exigir activar el canal en el equipo (`enabled = true`), mostrando además los bloqueos exactos faltantes en lenguaje claro. Siguiente paso inmediato: sesión `/grill-me` de arquitectura de Comunicaciones (catálogo extensible de eventos, frontera correos de sistema/clientes, previsualización unificada y evolución del patrón adaptador).

## Paso 3 — Estandarización de entornos con `APP_ENV` y retiro de banderas QA redundantes — 14/12/2026

- **Tarea en Notion:** [42f61db7db7f81589efdda6d3b1c85bb](https://app.notion.com/p/42f61db7db7f81589efdda6d3b1c85bb) (cerrada en `Done` el 14/12/2026).
- **Rama y commits:** `feat/estandarizacion-entornos-app-env` desde `feat/comunicaciones-notificaciones` (`71698ca`); código en `bf2c17e7abbbe69bcbb180fdc4fd8aef4908e274` y merge limpio con `1a24118` (PR #121, conservando `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA=false`) en `8dd5a014f2eb9a8b3f4e85341a9a31dfb3e9312e`.
- **Auditoría previa del `.env` de la VPS QA (10/12/2026):** José compartió de forma segura (sin secretos, tokens, contraseñas, correos ni teléfonos) las claves presentes en `~/htdocs/kronik.josetejero.com/.env`. Confirmó `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `MAIL_MAILER=smtp`, 12 banderas QA/habilitación y credenciales/destinatarios de prueba definidos (`JS_LOCAL_STORAGE_KEY`/`VITE_JS_LOCAL_STORAGE_KEY` en uso por Sakai y conservadas).
- **Cambios principales ([ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)):**
  - **Modelo nativo en 2 capas (sin clases envoltorio extra):** `config/originacion.php`, `config/sic.php`, `config/services.php` y `config/comunicaciones.php` derivan el comportamiento QA/sandbox directamente de `APP_ENV` (`local`/`qa`/`production` como entornos operativos + `testing`/`e2e` internos de pruebas, *fail-closed* ante ausencia o valor desconocido) con defensa en profundidad `! app()->isProduction()` en servicios y controladores.
  - **Retiro de 11 variables obsoletas:** `ORIGINACION_{PAQUETES,FIRMAS,DESEMBOLSOS,PAGOS,ANTICIPOS}_QA_*` (5), `SIC_QA_{HABILITADO,ESCENARIOS_HABILITADOS,APROBACION_SINTETICA_HABILITADA}` y `CIRCULO_CREDITO_SANDBOX` (4), `COMMUNICATIONS_SMS_SEND_ENABLED` y `COMMUNICATIONS_SMS_TEST_ENABLED` (2). Se consolidan las barreras de tráfico automático en el único freno global `COMMUNICATIONS_SEND_ENABLED=false`, y `ORIGINACION_APROBACIONES_HABILITADAS=false` queda restringida a `APP_ENV=production`.
  - **Pruebas controladas desacopladas:** en `local`/`qa`, las pruebas manuales de Correo y SMS hacia destinatarios autorizados (`COMMUNICATIONS_TEST_RECIPIENT` / `COMMUNICATIONS_SMS_TEST_RECIPIENTS`) funcionan sin activar `COMMUNICATIONS_SEND_ENABLED` y quedan bloqueadas siempre en `production` (incluyendo ocultamiento de `testRecipient` y mensaje no técnico en `TestPanel.vue`).
  - **Comandos Artisan endurecidos:** `dev:reset-data` y `comunicaciones:limpiar-sms-prueba --apply` bloquean por completo cualquier mutación bajo `APP_ENV=production` (y en `SmsTestDataCleanup::run()` como defensa en profundidad); en `APP_ENV=qa` exigen mantenimiento activo y `--confirm-qa` (`dev:reset-data` limitado a `--minimal` / `--resume-cleanup`).
  - **Arneses, pruebas y documentación viva:** limpiados `.env.example`, `phpunit.xml`, `playwright.config.js`, `tests/E2E/prepare.js`, `E2eSicResumenSeeder` y pruebas existentes; creada `tests/Feature/EnvironmentStandardizationTest.php`; redactados [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md), [guía segura de migración `.env` en VPS QA](../how-to/migrar-env-qa-app-env.md) y actualizados índices, fichas temáticas y guías Diátaxis.
  - **Auditoría:** no se introducen acciones de negocio ni transiciones nuevas; se conservan intactos los eventos existentes en [auditoria-eventos.md](../reference/auditoria-eventos.md), actor/sujeto, aislamiento por equipo/sucursal y ausencia de secretos.
- **Revisión `/review medium`:**
  - Barrido completo estático sobre `feat/comunicaciones-notificaciones...HEAD`: **0 P0 / 0 P1**, **2 P2** (defensa en profundidad de entorno dentro de `SmsTestDataCleanup::run()`, y mensaje explícito + ocultamiento de `testRecipient` en `CommunicationController`/`TestPanel.vue` cuando `controlledTestsEnabled=false`) y **2 P3** (retiro de prop sin uso `sendingEnabled` en `TestPanel.vue` y `filled()` en `SicOperacionService::preparar()`).
  - Correcciones agrupadas localmente con regresiones en `EnvironmentStandardizationTest` y `TestPanel.test.js`, y revisión incremental limpia (0 hallazgos pendientes).
- **Evidencia local (11/12/2026):**
  - `git grep`: 0 referencias residuales a las 11 variables retiradas en código, `config/`, pruebas y arneses.
  - Backend focal (`EnvironmentStandardization`, `SolicitudesTest`, `SolicitudRecorrido`, `SolicitudChecklist`, `OriginacionPolitica`, `BulletPagos`, `CapturaHistorica`, `CreditoAnticipos`, `CreditoPagos`, `SicQa`, `SicEscenariosQa`, `SicSafety`, `SicResumenDetalle`, `Communication*`, `LabsMobile*`, `SmsTestDataCleanup`, `ResetDevelopmentData*`, `PreviewAccountMail`, `E2eIsolation`): **515 pruebas · 7,742 aserciones aprobadas**. Revalidación tras ajustes de revisión (`EnvironmentStandardizationTest`, `CommunicationManagementTest`, `SmsTestDataCleanupTest`, `SicEscenariosQaTest`): **66 pruebas · 895 aserciones aprobadas** y `CommunicationExperienceTest`: **15/15 (184 aserciones)** tras fijar `comunicaciones.controlled_tests_enabled=true` en el caso de recarga parcial de `testRecipient`.
  - Suite backend completa en `pre-push`: sobre `bf2c17e` **1,422 aprobadas, 2 omitidas optativas, 53,302 aserciones**; tras incorporar `1a24118` (PR #121), corrida íntegra sobre `8dd5a01` **1,430 aprobadas, 2 omitidas optativas, 53,465 aserciones** + `vite build`.
  - Pint: **PASS (47/47 archivos)**; Biome en archivos de Comunicaciones modificados: **0 errores**; arnés CI (`npm run test:ci`): **13/13 aprobadas**; enlaces locales Markdown: **332 verificados · 0 rotos**.
  - Frontend completo (`npm run test:unit`): **92/92 archivos · 351/351 pruebas aprobadas** (focal tras ajustes de revisión: **3/3 archivos · 38/38 pruebas aprobadas**) y `npm run build` aprobado.
  - E2E Playwright aislado (`E2E_FRESH_DATABASE=true`, barreras cerradas): `communications.spec.js` (**9/9**), `sic-safety.spec.js` (**1/1**), `sic-qa.spec.js` (`E2E_SIC_FIXTURES=true`, **1/1**), `sic-resumen-detalle.spec.js` (`E2E_SIC_RESUMEN=true`, **3/3**) y `recorrido-solicitud.spec.js` (`E2E_RECORRIDO_SOLICITUD=true`, **9/9**) — **23/23 escenarios aprobados**. `solicitudes-dual.spec.js` validó aprobación dual y requisitos de paquete QA y alcanzó el límite local conocido de PHP en Windows (`max_execution_time=30` al renderizar PDF Browsershot síncrono); verificado en verde en CI Linux.
- **Integración (14/12/2026):** [PR #122](https://github.com/jata-imk/kronik/pull/122) (HEAD `8dd5a014f2eb9a8b3f4e85341a9a31dfb3e9312e`) aprobó el CI remoto a la primera (**15/15 checks** en [CI #49321281006](https://github.com/jata-imk/kronik/actions/runs/49321281006), incluidos `backend (1)`–`(2)`, `pdf` y `e2e (1)`–`(6)`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `6f62713e601fcfe8c24ac414cd4eda6beb80ac2e` (árbol idéntico bit a bit a `8dd5a01`, conservando ramas).
- **Despliegue y migración QA confirmados por José (14/12/2026):** José actualizó `kronik.josetejero.com` (PHP 8.4.27, Laravel 11.45.1, Composer 2.10.0), aplicó [migrar-env-qa-app-env.md](../how-to/migrar-env-qa-app-env.md) retirando las 12 líneas obsoletas y confirmó con `php artisan about --only=environment`: **`Environment: qa`**, **`Debug Mode: OFF`**, `Maintenance Mode: OFF`, `Timezone: America/Mexico_City`, `Locale: es` (evidencia reportada por el usuario, sin acceso directo a la VPS ni exposición de secretos). Paso 3 cerrado en `Done`.
- **Siguientes entregas de Comunicaciones:** (1) [Pruebas con plantilla y vista previa por canal](https://app.notion.com/p/43261db7db7f813fb5cbecd16528678a) (`To Do`); (2) mejora aparte de **Correo remitente / ZeptoMail** (`From:` institucional desde `MAIL_FROM_ADDRESS` + Nombre visible + `Reply-To`); (3) cierre de validación humana del [Paso 1](https://app.notion.com/p/42c61db7db7f815c8184cdbad0c3bba6); (4) **I2 externo autenticado**, verificación de worker/scheduler y barrido conjunto antes del merge final a `main`.

## Paso 2 — Pruebas SMS simuladas y reales desde la interfaz — 07/12/2026

- **Tarea en Notion:** [42c61db7db7f81939c5cf58279e2c435](https://app.notion.com/p/42c61db7db7f81939c5cf58279e2c435).
- **Rama:** `feat/comunicaciones-pruebas-sms` desde `feat/comunicaciones-notificaciones` (`7771781`).
- **Commit principal:** `2c60e92` (modo de prueba SMS aislado, evento de auditoría `communication.sms_test_executed`, servicio `SmsTestService`, transporte `LabsMobileSmsTransport::sendTest()`, UI PrimeVue 100% no técnica en `TestPanel.vue` / `Index.vue`, pruebas backend/frontend/E2E, ADR 0056 y documentación viva) + commit de correcciones agrupadas tras `/review medium`.
- **Cambios principales:**
  - **Modo de prueba SMS aislado (`ADR 0056`):** nuevas variables `COMMUNICATIONS_SMS_TEST_ENABLED=false`, `COMMUNICATIONS_SMS_TEST_RECIPIENTS=`, `COMMUNICATIONS_SMS_TEST_MAX_ATTEMPTS=5` y `COMMUNICATIONS_SMS_TEST_WINDOW_MINUTES=60` en `config/comunicaciones.php` y `.env.example`, completamente independientes de `COMMUNICATIONS_SEND_ENABLED` y `COMMUNICATIONS_SMS_SEND_ENABLED` (nunca leídas por `CommunicationOrchestrator`, `SendCommunicationDelivery` ni `LabsMobileSmsTransport::send()`). Arneses `phpunit.xml` y `playwright.config.js` fuerzan ambas cerradas.
  - **Lista blanca E.164 opaca y defensa en profundidad:** `LabsMobileConfiguration` normaliza E.164, falla cerrado si `APP_KEY` está vacío, expone solo claves opacas HMAC y etiquetas enmascaradas (`•••• 5678`) únicamente con permiso `send test comunicaciones`, y `LabsMobileSmsTransport::sendTest()` revalida la lista blanca en el propio transporte.
  - **Simulación local vs envío real:** `SmsTestService` ofrece `mode=simulated` (0 HTTP, 0 consumo de saldo, cuota separada) y `mode=real` (requiere canal SMS en `testing` o `approved` sin exigir activarlo, confirmación explícita en `ConfirmDialog`, cuota por equipo con caché `LockProvider` no `NullStore` y exclusión compartida vía `LabsMobileRequestLimiter`). No crea clientes, créditos, consentimientos ni `communication_deliveries`, ni incorpora I2 externo ni cambios de `APP_ENV` (Paso 3).
  - **Resultado y auditoría:** distingue `Simulación completada`, `Aceptado por el proveedor` (aclarando que no acredita entrega física e indicando revisar el teléfono), `No aceptado` y `Resultado incierto` (sin reintento automático). Registra `ActivityEvent::CommunicationSmsTestExecuted` (`communication.sms_test_executed`) mediante `ActivityLogService` (`inheritActorContext: false`) sin teléfonos, texto ni secretos; matriz actualizada en [auditoria-eventos.md](../reference/auditoria-eventos.md).
- **Revisión `/review medium`:**
  - Barrido completo estático sobre `feat/comunicaciones-notificaciones...2c60e92`: **0 P0 / 0 P1**, **3 P2** (fallo cerrado de `quotaCache` ante almacenes sin `LockProvider`/`NullStore` y fallos de caché en `executeSimulated`/`executeReal`, validación de `canTest` y `team_id` en `smsTestResult`, y defensa en profundidad de lista blanca en `LabsMobileSmsTransport::sendTest()`) y **4 P3** (región viva ARIA `role`/`aria-live` en tarjeta de resultado, guarda `smsTestForm.processing` en `checkConnection()`, desacoplar simulación de `recipient_key` rotada y fallo cerrado con `APP_KEY` vacío).
  - Todos los hallazgos agrupados y corregidos localmente con pruebas de regresión y revisión incremental sobre `2c60e92..HEAD`.
- **Evidencia local:**
  - Pre-push completo sobre `d6a6a03`: **1,410 pruebas backend aprobadas, 2 omitidas optativas, 53,132 aserciones** + `npm run build` aprobado.
  - Backend focal de Comunicaciones/SMS/Notificaciones sobre `2c60e92`: **206 pruebas · 2,214 aserciones aprobadas**. Tras correcciones agrupadas (`d6a6a03`): `LabsMobileSmsTestInterfaceTest` **27/27 (223 aserciones)** aprobadas y Pint **PASS**.
  - Frontend completo (`npm run test:unit`): **92/92 archivos · 350/350 pruebas aprobadas** (incluye 7 pruebas nuevas en `TestPanel.test.js` y regresiones en `Index.test.js`); tras correcciones agrupadas: focal `TestPanel.test.js` + `Index.test.js` **34/34 aprobadas**, Biome sin errores y `npm run build` aprobado.
  - E2E Playwright aislado (`E2E_FRESH_DATABASE=true`, barreras cerradas): `communications.spec.js` **9 escenarios verificados** (6 escenarios previos + los 3 escenarios móvil/320 px/simulación SMS aprobados en **3/3**, 0 errores de consola y 0 desbordamiento horizontal claro/oscuro).
- **Integración (10/12/2026):** [PR #120](https://github.com/jata-imk/kronik/pull/120) (HEAD `d6a6a0308348a0b89eb4f146db6a06347cc3a3fc`) aprobó el CI remoto a la primera (**15/15 checks** en [CI #47933182607](https://github.com/jata-imk/kronik/actions/runs/47933182607)) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `85563cf257334ccbb5bd4c20dc0d4244205d5a4c`.
- **Despliegue y validación QA real confirmada por José (10/12/2026):** José desplegó en la VPS QA (`kronik.josetejero.com`, con `LABSMOBILE_SENDER=22435` — remitente numérico por defecto de su cuenta LabsMobile — y `COMMUNICATIONS_SMS_TEST_ENABLED=true`, manteniendo cerradas `COMMUNICATIONS_SEND_ENABLED` y `COMMUNICATIONS_SMS_SEND_ENABLED`). Incidencia detectada y resuelta en despliegue: el caché de rutas previo ocultaba la nueva ruta en Ziggy hasta ejecutar `php artisan route:clear && php artisan route:cache` (incorporado en [preparar-comunicaciones-vps.md](../how-to/preparar-comunicaciones-vps.md)). Con el caché actualizado, José confirmó en QA:
  - **Simular envío:** `Simulación completada` (`Referencia: 992b6d71551b6d048642`), sin contactar al proveedor ni consumir saldo.
  - **Comprobar conexión** y **Enviar SMS a mi teléfono de prueba:** envío real aceptado por LabsMobile y **recepción física confirmada en su teléfono celular** (evidencia reportada por el usuario, sin acceso directo a la VPS ni publicación de números o credenciales).
- **Pendiente real tras cierre del Paso 2:** confirmar el cierre de `COMMUNICATIONS_SMS_TEST_ENABLED=false` en la VPS QA al terminar las pruebas, completar la prueba controlada de correo si José la ejecuta, mantener pendiente I2 externo autenticado y piloto/contratación productiva LabsMobile, y continuar con el **[Paso 3 — Estandarización de entornos con `APP_ENV`](https://app.notion.com/p/42f61db7db7f81589efdda6d3b1c85bb)**.

## Paso 1 — Pulido UX de Comunicaciones (cierre de QA) — 07/12/2026

- **Rama:** `feat/comunicaciones-pulido-ux` desde `feat/comunicaciones-notificaciones` (`ea4255c`).
- **Commits de código:** `2f86f35` (Stepper horizontal/vertical de Canales + reescritura 100% no técnica sin roles ni jerga de entorno + pruebas + documentación Diátaxis + capturas sintéticas) y `9af5f3e` (correcciones agrupadas tras `/review medium`).
- **Cambios principales:**
  - `CommunicationChannelStatusService` conserva todas las claves previas de `channelStates` y añade `steps`, `current_step`, `ready`, `headline` y `summary` de solo lectura (sin escrituras BD, HTTP ni secretos), distinguiendo en Correo el servicio de correo del remitente del equipo.
  - Nuevo `ChannelStepper.vue` + fuente única `channelStepperAction.js` (horizontal en escritorio `>= 36rem`, vertical desplegable con 4 barras mini en móvil `< 36rem`, siguiendo el patrón y tokens de `SolicitudRecorrido.vue`) que sustituye la cuadrícula 2×2 y la caja amarilla redundante de `ChannelPanel.vue`, ofreciendo una sola acción clara para el paso actual.
  - Reescritura de textos visibles sin menciones de roles («responsable técnico», «responsable del equipo»), sin jerga de entorno ni términos técnicos en las seis pestañas (`ChannelPanel`, `RulePanel`, `TestPanel`, `HistoryPanel`, `Index`, `Notifications`, `TemplatePreview`) y mensajes de validación/controlador (`CommunicationController`, `CommunicationChannelService`, `ConfigureChannelRequest`, `NotificationContent`, `lang/es/validation.php`, incluido mensaje español dedicado para `eligibility_reference.required_if`). Retirado el enlace externo a GitHub (`preparar-comunicaciones-vps.md`) de la interfaz operativa.
- **Auditoría y límites:** cambio exclusivamente de presentación/lectura y redacción; no agrega acciones auditables nuevas ni altera permisos, rutas, migraciones, seeders ni `.env`. Ambas barreras de envío (`COMMUNICATIONS_SEND_ENABLED` y `COMMUNICATIONS_SMS_SEND_ENABLED`) permanecen cerradas; sin envíos reales ni acceso a VPS.
- **Revisión `/review medium`:**
  - Barrido completo estático sobre `feat/comunicaciones-notificaciones...2f86f35`: detectó **1 P1** (Correo con `configured=false` pero con remitente y aprobación guardados dejaba de ofrecer «Activar canal en este equipo» y mostraba «Configurar canal» de forma redundante) y **6 P3** (prop `smsConfiguration` sin uso, precisión del texto de solo consulta cuando `canTest=true`, aviso `!canCheck` para SMS en `TestPanel`, duplicación de error `team_id` en `ChannelPanel`, contraste `dark:text-surface-400` y casos borde de pruebas).
  - Correcciones agrupadas localmente en `9af5f3e` y revisión **incremental** sobre `2f86f35..9af5f3e`: **aprobada sin hallazgos bloqueantes**.
- **Evidencia local:**
  - Frontend completo (`npm run test:unit` sobre `9af5f3e`): **91/91 archivos · 343/343 pruebas aprobadas** (incluye 6 pruebas nuevas en `ChannelStepper.test.js` y regresiones en `Index.test.js`).
  - Backend completo (`php artisan test` en `pre-push` sobre `6a8885f`): **1,382 aprobadas, 2 omitidas optativas, 52,904 aserciones** y 1 aserción de texto antiguo en `LabsMobileConfigurationTest` actualizada y revalidada focalmente. Backend focal de Comunicaciones/Notificaciones: **85 pruebas · 1,185 aserciones aprobadas**.
  - `npm run build` aprobado sobre `9af5f3e`; Pint y Biome sin errores en los archivos modificados.
  - E2E Playwright aislado (BD SQLite nueva, barreras cerradas): `communications.spec.js` **6/6** sobre `2f86f35`, más verificación tras separar el Stepper móvil en su propio escenario (**2/2** en `1.4m` y `18.6s`), y `notificaciones.spec.js` **3/3**. Capturas sintéticas verificadas (0 errores de consola, 0 desbordamiento horizontal): `docs/assets/comunicaciones-ux/stepper-sms-{desktop,desktop-dark,mobile,mobile-dark}.png`.
- **Integración y despliegue QA (07/12/2026):** [PR #119](https://github.com/jata-imk/kronik/pull/119) (HEAD `abdfa56`) aprobó el CI remoto tras reejecutar el flake de `e2e (3)` (`bullet-ciclo.spec.js:89`, registrado en la tarjeta CI v2 `42e61db7db7f8174b407da439f0b978c`) y quedó integrada en `feat/comunicaciones-notificaciones` mediante el merge `a229c6769bd81e2d506eead64c8e7f052cf310ab`. José confirmó que desplegó en la VPS QA y comenzó su validación humana (evidencia reportada por el usuario, sin acceso directo a la VPS ni transcripción de SHA instalado).
- **Pendiente real:** resultado de la validación humana de José con [validar-comunicaciones-unificadas.md](../how-to/validar-comunicaciones-unificadas.md) (la tarea en Notion `42c61db7db7f815c8184cdbad0c3bba6` permanece en `Doing`, `Done` sin marcar) y arranque del **Paso 2** ([42c61db7db7f81939c5cf58279e2c435](https://app.notion.com/p/42c61db7db7f81939c5cf58279e2c435) — pruebas SMS simuladas y reales desde la interfaz).

## Despliegue QA y acuerdos de siguientes entregas — 07/12/2026

José confirmó el despliegue correcto en la VPS QA
(`~/htdocs/kronik.josetejero.com`). Estado previo compartido por el usuario:
rama `feat/comunicaciones-notificaciones` limpia en `b4de52a`, PHP 8.4.27 y
Node v22.23.1. El corte preparado en `origin/feat/comunicaciones-notificaciones`
fue `e24f56e` (incluye PR #118 merge `1b45b54` / código `a6e6bf0`, PR #117,
PR #116 y sincronización de `main` `48eabfd`, sin migraciones ni variables
`.env` nuevas). José confirmó que todas las migraciones figuran aplicadas y que
el despliegue terminó correctamente. Evidencia reportada por el usuario sin
acceso directo a la VPS ni transcripción posterior de `git rev-parse HEAD`,
`route:list` o `/up`: no se infiere el SHA instalado ni se acreditan todavía
validación funcional completa, worker/scheduler activos ni envíos externos.

El checkout local de esta PC se sincronizó por fast-forward:
`feat/comunicaciones-notificaciones` en `e24f56e` y `main` en `48eabfd` (cuatro
índices/temas locales previos quedaron respaldados en el stash
`respaldo-docs-locales-2026-12-07`).

### Observaciones de QA y orden acordado (base `feat/comunicaciones-notificaciones`)

Tras revisar la pantalla desplegada de **Canales → SMS**, José acordó ejecutar
las siguientes entregas en este orden, una tarea por sesión iniciando en modo
plan y con una PR por tarea conforme a
[flujo-tareas-pruebas-pr.md](../reference/flujo-tareas-pruebas-pr.md):

1. **Pulido UX de Comunicaciones (cierre de QA de la experiencia unificada):**
   - Reescribir textos para que sean cero técnicos y eliminar menciones a roles
     («responsable técnico», «responsable del equipo») y jerga como «entorno» o
     «remitente en el entorno».
   - Eliminar la duplicidad entre la cuadrícula 2×2 y la caja amarilla de
     bloqueos, sustituyéndolas por un **Stepper** (horizontal en escritorio,
     vertical en móvil, siguiendo el patrón de `SolicitudRecorrido.vue`) que
     muestre la etapa exacta de preparación del canal y una sola acción clara
     para el paso actual.
2. **Tarea 2 — [Pruebas SMS simuladas y reales desde la interfaz](https://app.notion.com/p/42c61db7db7f81939c5cf58279e2c435):**
   - Permitir pruebas SMS simuladas y reales hacia teléfonos autorizados en QA
     mediante un modo de prueba simple y aislado (sin activar reglas
     automáticas ni abrir tráfico general), con confirmación explícita, límite
     de intentos, auditoría y distinción entre aceptación de LabsMobile y
     confirmación manual de recepción. I2 externo autenticado sigue aparte.
3. **[Estandarización de entornos con `APP_ENV` y retiro de banderas QA redundantes](https://app.notion.com/p/42f61db7db7f81589efdda6d3b1c85bb)** (entrega transversal con ADR):
   - Analizar el `.env` real de la VPS QA, definir `APP_ENV` como fuente de
     verdad para diferenciar `local`/`qa`/`production`, retirar banderas
     `*_QA_*` redundantes (Originación, SIC, Comunicaciones) y verificar todos
     los flujos afectados.

Notion sincronizado el 07/12/2026: actualizadas la iniciativa
[Comunicaciones](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41),
la [Tarea 1](https://app.notion.com/p/42c61db7db7f815c8184cdbad0c3bba6)
(`Doing`) y la [Tarea 2](https://app.notion.com/p/42c61db7db7f81939c5cf58279e2c435)
(`To Do`), y creada la [Tarea 3 de `APP_ENV`](https://app.notion.com/p/42f61db7db7f81589efdda6d3b1c85bb)
(`To Do`). Listo para iniciar el Paso 1 en una nueva sesión en modo plan
(`/plan`) a partir de `feat/comunicaciones-notificaciones`.

## Continuación de la PR #118 — 04/12/2026

Se incorporó la base funcional `de0d822` al head `b5e88b2` mediante el merge
`19cecdd`. El índice de explicaciones conserva Comunicaciones, el roadmap de
cotización a crédito y el ADR 0054. El trabajo se hizo en `output/pr-118`,
conservando el checkout original y los worktrees anteriores.

La regresión del consentimiento reprodujo A → B → validación y mostró A al
volver del servidor, aunque el primer POST llevaba B. El formulario corregido
usa la selección visible para construir la ruta y el identificador enviado.
El reintento comprueba ambos valores. Se conservan los eventos existentes de
otorgamiento y revocación.

El [CI histórico de SIC](https://github.com/jata-imk/kronik/actions/runs/47435063811/job/145398003115)
esperaba «Page 2» en dos intentos. Las trazas muestran «Página 2» con la
configuración regional de PrimeVue. Se ajustaron los tres selectores, con los
mismos recorridos y aserciones. El incidente PDF anterior quedó en la espera
de la previsualización segura del editor, con el límite PHP de 30 s registrado
en Symfony Process. Las trazas locales de la otra PC no están en el repositorio.

El recorrido documental con Chrome local abrió la previa de dos páginas,
verificó nombres, recursos y marca de agua, y mantuvo los límites originales.
La primera repetición detectó además parámetros de historial vacíos enviados
como cadenas vacías. El filtro omite esos campos y conserva fechas civiles.

La revisión medium contra `de0d822` detectó homónimos sin distinguir,
paginación con filtros pendientes, destinatario de prueba desactualizado
en recargas parciales, el botón de Folios localizado y un motivo de
cancelación demasiado específico. Se corrigieron y se repitieron las
regresiones focales.

Una segunda revisión encontró datos descartados reutilizables al crear otro
consentimiento, cambios de estado que reenviaban la configuración completa,
una paginación desincronizada al conservar un borrador y el motivo original
ausente en el detalle móvil. El formulario parte de una captura nueva, los
cambios de estado se aplican sobre los registros vigentes, el paginador
vuelve a la página consultada y el detalle móvil conserva el motivo técnico.
Guardar configuración conserva la habilitación vigente. Se descartan las
sugerencias en cuanto cambia el texto de búsqueda y se aceptan zonas IANA
escritas además de las opciones sugeridas.

El 05/12 se retomó desde `da5d375`. Su CI falló en la prueba de confirmaciones
tardías: el montaje seleccionaba Correo sin un registro que activar. La
regresión usa el canal SMS registrado en el equipo sintético y conserva las
aserciones de descarte al regresar al contexto original. La revisión
interrumpida por el límite de uso se repite sobre el nuevo head.

La revisión del 05/12 sobre `78e0ab4` encontró controles de revocación con
permisos antiguos, un estado de Meta no registrado mostrado como borrador y
una navegación de página interrumpida capaz de quitar la protección al
borrador. La revocación usa el permiso vigente, la consulta conserva el
histórico y la paginación mantiene la protección hasta abandonar la página.

En `50d09f5`, la revisión detectó que el selector de zonas añadía su propia
etiqueta durante la escritura, un bloqueo de configuración SMS anterior sin
explicar y un resultado de correo incierto presentado como éxito. También
se reprodujo con Playwright que el autocompletado borraba la opción al hacer
clic. El E2E abre el consentimiento con A, elige B con el puntero, provoca una
validación y verifica qué cliente queda visible y qué ID viaja en el POST
del reintento.

El E2E de `b752335` confirmó ambos POST y el guardado del cliente B. En esa
revisión medium se corrigieron otros dos indicadores de preparación: Correo
requiere un transporte definido y WhatsApp compara el remitente con el
teléfono de las credenciales antes de guardar un cambio o habilitar.

La revisión de `ba0a38f` llevó a validar cada transporte de respaldo
antes de ofrecer la prueba de correo, registrar como cancelado un aviso Meta
bloqueado antes de intentar el envío y mostrar el filtro activo en
Consentimientos con un botón para retirarlo. El hallazgo sobre una lista
cerrada de zonas no se reproduce con el selector editable. El E2E
comprueba la escritura y persistencia de `America/Matamoros` fuera de las
sugerencias.
La comprobación vuelve a abrir la configuración después de recargar la
página para verificar el valor guardado del campo de zona horaria. La
tarjeta de consulta mantiene ese campo dentro de su sección plegable.

Las trazas de CI mostraron dos fallos intermitentes adicionales. Al cambiar
de pestaña con rapidez, PrimeVue podía actualizar la línea activa después
de que Inertia desmontara la lista. Se verifica que el elemento siga
montado antes de actualizarlo. En SIC, los cambios de usuario reutilizaban
el contexto del operador y el formulario de acceso podía quedar detrás de
una sesión previa. El caso de permisos abre un contexto limpio para cada
lector y conserva las aserciones de lectura y respuesta 403.

La revisión reanudada detectó que la URL del mailer puede cambiar el
transporte efectivo y que una recarga parcial podía desalinear el botón
del canal y su confirmación. Ambos usan ahora el estado vigente que
corresponde, con pruebas de la URL local y del cambio de estado parcial.

La revisión del cambio de pestañas identificó otra pérdida de captura:
volver a elegir el mismo canal o formato reiniciaba el borrador. Se
conservan asunto y cuerpo cuando el valor sigue igual. La detección de
transporte local admite nombres en mayúsculas y mantiene la auditoría sin
registrar pruebas que el servidor bloqueó.

La revisión de `60f15ed` comprobó los bloqueos de preparación, los filtros
y la consulta de reglas. Se rechazan transportes que Laravel no puede
resolver, se distinguen conexión y remitente SMS, se conservan los filtros
entre pestañas operativas y la lista de reglas muestra el horario y la
anticipación registrados.
El E2E comprueba la pestaña de destino y la fecha civil en la misma URL
después de completar la visita Inertia.

La revisión medium de `1320809` cerró el barrido completo. Se corrigieron
dos bloqueos: una dependencia de correo ausente ya no impide consultar
Comunicaciones, y los cambios de estado indican el equipo de la pantalla
para que el servidor rechace una pestaña desactualizada. El acceso directo
a Pruebas desde Canales sigue abriendo una consulta nueva con el canal
elegido. Los filtros se conservan al navegar con las pestañas operativas.
La revisión incremental comprobó el rechazo por equipo y llevó el aviso a
la página para que siga visible cuando el nuevo equipo no tenga esa regla.

El [CI #47576125620](https://github.com/jata-imk/kronik/actions/runs/47576125620)
aprobó `3cb4119` completo (19 min 5 s). La inspección visual posterior sobre
escritorio y móvil (claro/oscuro, 15 vistas sintéticas con 0 errores de consola
y 0 desbordamiento) identificó cuatro ajustes cosméticos/UX, agrupados en un
único commit antes de integrar: centrar horizontalmente la pestaña activa en el
`Tabs scrollable` móvil, añadir lista móvil `md:hidden` de reglas configuradas,
ocultar `showClear` en el selector de plantilla en solo consulta y unificar
avisos/errores con `Message` de PrimeVue y contraste `dark:text-red-400`.
Además, la verificación E2E local detectó en `communications.spec.js` el mismo
cruce de sesión tras `clearCookies()` que ya se corrigió en `sic-resumen-detalle`;
se aisló el segundo lector en un contexto limpio `browser.newPage`. No se
modifican contratos backend, rutas, permisos ni eventos auditables.

### Integración de PR #118 — 05/12/2026

- **HEAD final revisado:** `a6e6bf0807ad5fd08f3a1d6faf3a94b75f83cc99` (Vitest 90/90 archivos · 335/335 pruebas, build Vite, `communications.spec.js` 6/6, `notificaciones.spec.js` 3/3 y 15 capturas claro/oscuro escritorio/móvil con 0 errores de consola y 0 desbordamiento).
- **CI remoto aprobado:** [CI #47583920736](https://github.com/jata-imk/kronik/actions/runs/47583920736) (`success`, 13 min 25 s).
- **Integración:** [PR #118](https://github.com/jata-imk/kronik/pull/118) integrada en `feat/comunicaciones-notificaciones` mediante el merge `1b45b54ba5f306c8d26ef906e89e5b4f4c3efd36`. Ramas conservadas; `main` y `feat/comunicaciones-whatsapp` intactas; ambas barreras externas cerradas.
- **Pendiente real:** validación de uso humano por José con el
  [guion de QA](../how-to/validar-comunicaciones-unificadas.md) (tarea en Notion en `Doing` hasta completar QA), prueba SMS desde interfaz, I2 externo autenticado y despliegue en VPS.

## Rediseño unificado — implementación, 04/12/2026

Tarea: [experiencia unificada con PrimeVue](https://app.notion.com/p/42c61db7db7f815c8184cdbad0c3bba6).
Rama `feat/comunicaciones-experiencia-primevue`, worktree nuevo
`storage/framework/testing/comunicaciones-ux-worktree`, base local/remota
verificada `b4de52ab6206858c203a6b58ec0bacecd4164bd9`. El worktree antiguo sigue
en `c79e2ff`; no se reutiliza. No se incorpora main ni la rama WhatsApp separada.
Los ocho documentos modificados y todos los archivos sin seguimiento del
checkout original se conservan. Se copiaron al worktree solo los cuatro
documentos de Comunicaciones pertinentes, preservando su evidencia previa.

`frontend-design` instalada desde `anthropics/skills` y aplicada con prioridad
del tema Kronik, Inter y PrimeVue. Investigación y capturas públicas de
respond.io, Front, Notion y Geist mediante Playwright MCP. La
[propuesta inicial](../explanation/comunicaciones-experiencia-unificada.md)
incluye escritorio/móvil y claro/oscuro, antes de extender los demás paneles.
Su revisión llevó a plegar la configuración consultable.

Implementadas las seis pestañas, entrada única según lectura, consulta y edición
explícitas, causas de bloqueo, acciones separadas, capacidades por cliente,
búsqueda de consentimientos por nombre y detalle progresivo. Se conservan rutas,
permisos, alcance global de versiones y operación contextual, campana, HTML/PDF
explícito y los transportes. La consulta interna de clientes devuelve solo nombre
e identificador de clientes gestionables en la sucursal; no registra actividad.
La matriz justifica la ausencia de eventos nuevos y conserva los existentes.

PR en borrador: [#118](https://github.com/jata-imk/kronik/pull/118), base
`feat/comunicaciones-notificaciones`. Código funcional en `46205f5`; commits
posteriores de traspaso solo documentales. Punto de continuación solicitado
por José para retomar desde casa. Código
implementado; entrega técnica y aceptación todavía abiertas. Suite frontend
completa: **319 pruebas / 90 archivos aprobados**, antes del último ajuste de
filtros. Regresión posterior de Index: **16 pruebas aprobadas**, incluye cuatro
casos nuevos de filtros numéricos. Backend focal inicial: 62 casos / 839
aserciones, sin fallos de aserción; avisos por ausencia de `.env` en el worktree,
sin crear ni modificar ese archivo. Build completo aprobado antes del ajuste final.

E2E aislados: una pasada completa anterior aprobó 10 escenarios. La última,
con calendario español, terminó en **10 aprobados / 1 fallido**: el PDF del
editor documental no abrió la previsualización en 40 s. Log de Laravel mostró
el límite de ejecución PHP de 30 s durante Symfony Process; diagnóstico final
pendiente, sin debilitar la prueba. Las trazas/capturas/vídeos y logs siguen
locales en `test-results-comunicaciones-release/` y `storage/framework/testing/`;
no viajan con Git. Los E2E son reproducibles con BD SQLite nueva y barreras
cerradas. No ejecutar dos procesos de pruebas PHP en este checkout.

`/review medium` detectó P2: los InputNumber vacíos podían convertirse en 1 al
recorrerlos con Tab. Corregido inicializando número/null; regresión unitaria
aprobada y E2E de teclado añadido, pendiente repetir con el nuevo build.
También se ajustó el ancho del AutoComplete para el formulario de 320 px.
El pre-push completo se inició y se interrumpió para priorizar el punto de
continuación solicitado por José; no se acredita como aprobado. Este push de
borrador usa `SKIP_PRE_PUSH=1`; las comprobaciones siguen siendo obligatorias
antes de integrar. Siguiente: verificar build y suite backend, repetir frontend/E2E
del contenido final, revisar visualmente móvil tras estos ajustes, repetir
`/review medium` contra la base `b4de52a` y comprobar CI del HEAD publicado.
La PR debe permanecer en borrador hasta cerrar esa evidencia. No integrar.

La revisión estática medium posterior contra `b4de52a`, contenido funcional
`46205f5`, terminó con **P2 pendiente**: en `ConsentPanel.vue`, si el selector
parte de cliente A, se elige B y guardar devuelve validación, el nuevo objeto
`client` puede volver a mostrar A mientras `form.cliente_id` conserva B.
**Primer paso al retomar:** mantener sincronizados selección visible e ID en
respuestas de validación, añadir regresión A→B→error y repetir revisión. No
registrar consentimientos operativos hasta resolverlo. No se ha corregido este
hallazgo en el punto de continuación.

Para retomar en otro equipo: `git fetch origin` y
`git switch --track origin/feat/comunicaciones-experiencia-primevue` en un
checkout limpio, o crear un worktree separado desde esa referencia si existen
cambios locales. Leer esta nota y la PR antes de continuar. Instalar dependencias
en ese checkout; no copiar `.env` ni usar BD operativas para las pruebas.

José realizará la prueba de uso **después de la entrega**, conforme a lo acordado.
El [guion](../how-to/validar-comunicaciones-unificadas.md) permite registrar ayuda
necesitada y escenarios. No atribuir validación humana a automatización.
El envío de prueba SMS sigue pendiente de la segunda tarea. Sin envíos reales,
compras, `.env`, limpieza operativa, despliegue ni acceso a VPS. Barreras cerradas.

## Tareas autorizadas y creadas — 04/12/2026

José autoriza las dos tareas y ampliar la unificación con una mejora de diseño.
Público sin conocimientos técnicos: sencillez y consistencia de uso como iOS,
dirección visual sobria inspirada en Notion/Vercel y componentes PrimeVue del
proyecto. Es un principio transversal para Kronik; el trabajo creado se acota
a Comunicaciones, sin rediseñar todos los módulos en esta entrega.

- [Experiencia unificada y rediseño con PrimeVue](https://app.notion.com/p/42c61db7db7f815c8184cdbad0c3bba6):
  una entrada con pestañas, propuesta móvil/escritorio revisable, configuración
  guiada, causas de bloqueo y siguiente acción, alcance global/equipo y permisos
  conservados. Referencias consultadas: respond.io (conexión por canal), Front
  (configuración/reglas/plantillas), Notion (preparación frente a permiso) y
  Vercel Geist (consistencia visual). Criterios para validar con persona nueva.
- [Pruebas SMS simuladas y reales desde la interfaz](https://app.notion.com/p/42c61db7db7f81939c5cf58279e2c435):
  destino autorizado, límites, confirmación explícita, auditoría y resultados
  comprensibles. Definir modo de prueba sin abrir automatizaciones ni saltar
  barreras silenciosamente; recepción manual separada de aceptación del proveedor.
  Los acuses externos autenticados de I2 siguen pendientes como entrega separada.

Ambas en To Do, relacionadas con proyecto e iniciativa, con enlaces de
coordinación y criterios de aceptación; sin inventar fechas ni responsables.
Definir el recorrido visual de Pruebas antes de integrar su UI; backend puede
avanzar por separado. El catálogo técnico transversal de Integraciones conserva
su tarea propia. Crear tareas no acredita implementación, despliegue o recepción
ni autoriza envíos del agente, compras, cambios reales de configuración o acceso
a la VPS. No se alteran las prioridades de otras iniciativas.

## Observaciones de interfaz y prueba SMS — 04/12/2026

José solicita aclarar el uso escaso de PrimeVue, la separación entre
Comunicaciones y Notificaciones, el alcance de la bandera global frente a los
canales deshabilitados y la posibilidad de enviar un SMS real desde la interfaz.
Prefiere usar los componentes PrimeVue del proyecto. La captura aportada muestra
LabsMobile en estado DEMO, contador «Mensajes 10», generación de token disponible
y URL de confirmaciones/clics/recepción vacías; no acredita token generado,
conexión API ni recepción real. No registrar aquí usuario, token o números.

Diagnóstico de las pantallas: controles HTML propios; Notificaciones mantiene
plantillas/versiones globales y Comunicaciones configura operación por equipo.
Pueden agruparse en navegación sin mezclar permisos ni propiedad. La bandera
global permite tráfico pero no activa canales/reglas; SMS exige además su
bandera propia. La prueba técnica actual solo admite correo; SMS comprueba
conexión/saldo, sin botón de envío de prueba ni recepción externa autenticada.
Estos archivos coinciden entre `c79e2ff` y la rama original local `b4de52a`.

Propuesta inicial, autorizada después en las tareas anteriores: unificar
experiencia con PrimeVue y mostrar causas de
bloqueo; añadir prueba SMS autorizada y auditada con destinatarios restringidos,
límites y confirmación manual de recepción, conservando cerrado el tráfico
automático hasta su habilitación expresa. Seguimiento externo autenticado como
entrega independiente. En la aclaración inicial no se crearon tareas nuevas,
cambiaron barreras, enviaron mensajes ni administró la VPS.

## Aceptación QA del roadmap del recorrido — 01/12/2026

José confirma validadas en la VPS QA todas las entregas 1–9 del recorrido y las
correcciones de las PR #113 y #114. Se supera el bloqueo por sustitución del
documento vencido y quedan confirmados su despliegue y aceptación manual por
reporte del usuario. SHA instalado no compartido. Las entradas anteriores
conservan su carácter histórico. Único ajuste posterior: tooltip PrimeVue de
Editar solicitud, [PR #115](https://github.com/jata-imk/kronik/pull/115).
[Integración, pruebas y siguiente paso](qa-recorrido-usabilidad.md).

## Despliegue QA e incidencia documental — 01/12/2026

José confirmó que actualizó la VPS y reportó un error 500 al sustituir un
documento vencido. Se proporcionó el corte `bd24dd3`; el SHA instalado no fue
compartido. El despliegue reportado de la PR #113 queda confirmado y su aceptación
funcional permanece bloqueada por la incidencia, que supera los pendientes de
despliegue de las secciones anteriores.

El ISO `2027-03-01T06:00:00.000Z` llegó sin normalizar a la columna date del
documento. Reproducido en MariaDB 11 local; corrección en
`fix/expediente-vencimiento-fecha-civil`, base `bd24dd3`: envío civil desde el
calendario y normalización de entrada en el modelo. Se conserva recepción,
versionado y auditoría, sin migraciones, seeders operativos ni configuración.
Pruebas y estado de revisión/integración en
[la nota del recorrido](qa-recorrido-usabilidad.md). El arreglo necesita su propia
validación posterior en QA. No se accedió al servidor ni se realizaron envíos.

## Correcciones de QA integradas — 01/12/2026

La [PR #113](https://github.com/jata-imk/kronik/pull/113) quedó integrada en
`feat/comunicaciones-notificaciones`, merge
[158b9df](https://github.com/jata-imk/kronik/commit/158b9dfe0b4e84db4eb24c6919c6e9c902e21c09), después del
[CI #387 completo aprobado](https://github.com/jata-imk/kronik/actions/runs/46717014432)
y de la revisión medium final de `7fe2419..1ef3683` sin pendientes. Incluye los
seis hallazgos iniciales y los tres casos finales del expediente. El árbol del
merge coincide con el HEAD revisado. Detalle de pruebas, límites y capturas en
[la nota del recorrido](qa-recorrido-usabilidad.md).

Las seis observaciones de José del 30/11 ya se recibieron y atendieron en esta
PR; las referencias anteriores a anotaciones aún no recibidas quedan superadas.
El despliegue QA anterior y el lote 19 están confirmados por el usuario; el SHA
instalado no fue compartido. Despliegue y aceptación funcional de la PR #113
siguen pendientes. No acredita envíos externos, recepción ni worker/programador
operativos. Sin migraciones, seeders operativos o configuración nuevas.

## Despliegue QA confirmado por el usuario — 30/11/2026

José confirmó que el despliegue a QA quedó terminado en
`kronik@srv:~/htdocs/kronik.josetejero.com`. Compartió `php artisan migrate:status`:
todas las migraciones listadas figuran como `Ran`; las dos de 2026-11-29,
`add_cliente_solicitudes_menubar_shortcut` y
`add_origen_politica_id_to_originacion_politicas`, están aplicadas en el lote 19.
No volver a tratar este despliegue ni estas migraciones como pendientes.

Evidencia reportada por el usuario, sin acceso directo a la VPS. El corte preparado
en esta sesión fue `7fe2419`; el SHA instalado no se ha compartido y no se infiere
de `migrate:status`. El usuario empezó a probar cambios y tiene anotaciones, aún
no recibidas. La aceptación funcional de las nueve entregas permanece abierta:
registrar cada observación, escenario y resultado cuando los comparta. No se
acreditan casos concretos, recepción de comunicaciones ni worker/scheduler activos
solo por esta confirmación de despliegue.

## Sincronización local — 30/11/2026

Se actualizó `main` mediante avance rápido desde `217aceff` hasta
`c3cb958b` de `origin/main` (19 commits) y se incorporó en
`feat/comunicaciones-notificaciones`, conservando su historia I0–I4.
También se actualizó `fix/clientes-sucursales-actividad` mediante avance rápido
desde `56cc875` hasta `0c320f2`, igual que su remoto.

Los cuatro conflictos se resolvieron conservando los artefactos CI de ambas
ramas, los enlaces de explicación, la cobertura de auditoría SMS/notificaciones
y el contrato actual del Menubar. La prueba de consulta histórica conserva la
espera explícita de guardado y adopta el texto y la ausencia del campo retirado
de la política vigente en main. No se introducen acciones auditables adicionales;
se conserva la matriz de eventos de ambos lados.

La primera selección backend detectó dos supuestos de preparación incompatibles
con las migraciones acumuladas: un catálogo vacío y un menú anterior a la nueva
bandeja del cliente. Se ajustaron únicamente los fixtures de
`MenubarItemsSeederTest` y del caso de actualización en `SolicitudesClienteTest`
para construir expresamente esos escenarios en la BD aislada; no se modificó el
seeder ni el comportamiento de la aplicación.

El checkout principal queda en comunicaciones. Su worktree anterior conserva
`c79e2ff` en HEAD separado para liberar la rama. Los documentos locales de ambas
carpetas se respaldaron en dos stashes identificados con
`respaldo-sincronizacion-2026-11-30`; se restauran en el checkout principal al
terminar. Las capturas, logs y `output/` permanecen fuera del commit.

Validaciones locales sobre el árbol integrado: frontend completo, 295 pruebas
en 87 archivos aprobadas; `npm run build` aprobado; cuatro guardas de preparación
E2E aprobadas; sintaxis de la prueba E2E resuelta y 80 enlaces locales comprobados.
Backend: la selección inicial de comunicaciones/notificaciones, menú, bandeja
del cliente, recorrido, checklist, política y SIC aprobó 166 casos y detectó los
dos fallos de fixtures descritos. Después de corregirlos, la revalidación de
`MenubarItemsSeederTest`, `SolicitudesClienteTest` y la asignación con
notificación aprobó 19 casos / 611 aserciones, incluidos ambos fallos iniciales.
No se ejecutó la suite backend completa.
La suite E2E de navegador no se ejecutó en esta sincronización.

Alcance: integración local de ramas; no acredita publicación, despliegue ni
aceptación funcional. No se ejecutan migraciones ni seeders sobre la BD de
desarrollo. La evidencia de CI y QA anterior corresponde a sus propios SHA.

## Referencias

- [Tarea en Notion](https://app.notion.com/p/3fe61db7db7f81e4af50c4f0f3ab7e41), estado Doing.
- Destino autorizado: `feat/comunicaciones-notificaciones`, rama original de Bryan.
- I4: [PR #97](https://github.com/jata-imk/kronik/pull/97), rama `feat/comunicaciones-i4-cierre` desde I3 `82c7756`.
- PR: [#91 original](https://github.com/jata-imk/kronik/pull/91), [#93 I0](https://github.com/jata-imk/kronik/pull/93), [#94 I1](https://github.com/jata-imk/kronik/pull/94), [#95 I2](https://github.com/jata-imk/kronik/pull/95), [#96 I3](https://github.com/jata-imk/kronik/pull/96).
- [Plan de incrementos](../explanation/plan-incrementos-sms.md), [ADR 0049](../explanation/adr-0049-orquestacion-comunicaciones-externas.md), [ADR 0050](../explanation/adr-0050-proveedor-sms-labsmobile.md), [ADR 0051](../explanation/adr-0051-notificaciones-globales-y-previas-html.md).
- [Guía de VPS y variables](../how-to/preparar-comunicaciones-vps.md), [QA](../how-to/probar-comunicaciones.md), [seguimiento SMS](../reference/seguimiento-sms.md), [auditoría](../reference/auditoria-eventos.md).

## Estado — 27/11/2026

### Preparación de pruebas reales en VPS — 27/11/2026

José confirmó que dispone de las credenciales del correo existente y de
LabsMobile, y solicitó el procedimiento para probar con cuentas y teléfonos
reales. Esto actualiza el pendiente histórico de disponer de cuenta/credenciales;
no acredita saldo, ruta, remitente, conexión, recepción ni despliegue. José
compartió las salidas de la VPS: checkout limpio en `main`, sincronizado con
`origin/main`, SHA `217aceff88e938b9037b8a11990916beb9fe4f19`, directorio
`~/htdocs/kronik.josetejero.com`. Era el checkout inicial, anterior a la
actualización descrita a continuación. Evidencia reportada por el
usuario, sin acceso directo al servidor. No se compartieron ni modificaron secretos.
Se conserva el SMTP existente y ambas barreras cerradas en el repositorio.
La prueba técnica de correo permite un destinatario autorizado; el botón SMS
solo comprueba conexión/saldo. El piloto SMS de la guía sigue condicionado a
resolver autenticidad/recepción externa; disponer de credenciales no completa I2.
No se ejecutaron envíos, compras ni acceso directo a la VPS con esta consulta.
Seguir la [guía VPS](../how-to/preparar-comunicaciones-vps.md).

Después, José reportó `composer install --no-dev --optimize-autoloader`, `npm ci`
y `npm run build` sin errores en la VPS. `migrate:status` muestra nueve pendientes
de Comunicaciones/Notificaciones y calendario ya aplicado. `migrate --pretend`
se detuvo en `register_communications_module` con «Falta el módulo dashboard».
Diagnóstico contra el código instalado del framework: `Connection::select()`
devuelve `[]` en modo pretend; el seeder de módulos no persiste y el del menú
no puede leerlos. No acredita un módulo ausente en la BD real ni un fallo de
ejecución real; SQL mostrado parcial. Guía corregida para esta limitación, sin
recomendar seeders manuales.

José confirmó después que las migraciones reales se ejecutaron correctamente
en la VPS. Resultado reportado por el usuario, sin transcripción de la ejecución
ni `migrate:status` posterior; no volver a tratar su ejecución como pendiente.
Instalación de dependencias, build y migraciones confirmados. Rama/SHA posterior
a la actualización no compartidos todavía. Siguiente: configuración efectiva,
permisos y prueba técnica controlada de correo; conexión LabsMobile sin SMS.
Recepción real, worker/programador y piloto SMS siguen sin validar. El usuario
continúa los pasos; no se atribuye esa validación a los resultados de CI.

### Integración de main consolidada en la original — 27/11/2026

[PR #98](https://github.com/jata-imk/kronik/pull/98) integrada mediante merge en
`feat/comunicaciones-notificaciones`. Código revisado `337704a0a371ec3c2f7bf6409012f64551a0da9e`;
merge del destino `9ab3d2081c713983784c63b65a52b6f258022401`. [CI #320 aprobado](https://github.com/jata-imk/kronik/actions/runs/46047923792)
para el HEAD final de la PR, antes del merge. El SHA y el CI del cierre
documental del destino constan en el [seguimiento final](https://github.com/jata-imk/kronik/pull/98#issuecomment-7225496262).

Este cierre solo modifica la nota, el plan y la guía de VPS. Identidad funcional
con `337704a` comprobada; publicación con la excepción documental del hook tras
revisar UTF-8/LF, enlaces, índices y diff. Su HEAD requiere CI propio del destino,
cuyo resultado por SHA se registra en el seguimiento enlazado.

Main incorporado: `217aceff88e938b9037b8a11990916beb9fe4f19`, sobre el traspaso
local `9d938590664d92a87aaa2fbe0c9a11445af896e5`, conservado sobre `f0485cf`.
I0–I4 y las ramas auxiliares se conservan. Main mantiene su SHA; WhatsApp
separada permanece en `871936207889c0d429cd1d0fe9c0d546f2094997`, excluida.
#91 continúa cerrada sin integrar en main. La rama temporal se conserva.

Resolución conjunta: fechas civiles/reversos con eventos y proyecciones
atómicos; calendario contractual congelado; catálogo único y permisos de lectura
independientes por equipo; guardas de captura en Comunicaciones/Notificaciones y
editor documental; consulta exacta, históricos y previas HTML/PDF explícito;
auditoría, validación española, migraciones/reinicio QA y CI reunidos. Los ADR
0047/0048 de Comunicaciones pasan a 0052/0053 con historia y enlaces; los ADR
0047/0048 de main conservan su identidad. La resolución no añade migraciones,
variables ni API: conserva las adiciones acumuladas de ambos lados.

[Revisión medium final de `337704a`](https://github.com/jata-imk/kronik/pull/98#issuecomment-7225063205)
terminada sin defectos accionables pendientes, delegada con autorización expresa
de José tras agotarse la cuota del CLI. Barrido contra ambos padres originales
`9d93859`/`217acef`, acumulado `bfa0b87..337704a`, base `ecb9d4a` e
iniciativa #91/#93–#97. Se corrigieron y revisaron destinos autorizados del menú,
desafío Meta original/normalizado por PHP, baseline de fixtures y geometría del
editor con sidebar. Ninguna revisión ejecutó PHP simultáneamente con las suites.

Evidencia:

- Pre-push completo de `337704a`: **1219 aprobadas, 2 omisiones
  optativas y 50215 aserciones**, 770.77 s; build aprobado,
  sin omitir el hook. También pasó completo `ba23d13` (1,219/2/50,215).
- Frontend: 225 pruebas / 82 archivos y build aprobados tras el ajuste visual
  `3fa940f`; identidad comprobada hasta `337704a`. Focal integración/Meta:
  10/106; focal de menús: 25/194.
- MariaDB 11 aislada: instalación acumulada y los cinco harness de folios,
  auditoría, Bullet, Comunicaciones y calendario aprobados. PDF real: 9,704 bytes;
  cuatro guardas Node aprobadas. Datos sintéticos, HTTP/correo falsos.
- E2E locales: ocho conjuntos en `09b3d53`; geometría a 1024/1280/1536 y móvil
  repetidos en `3fa940f`; navegación 20 y calendario uno en `ba23d13`;
  siete del menú corregido en `337704a`, Chromium de Playwright/modo CI.
  [Escritorio](../assets/notificaciones-main-desktop.png) y
  [móvil](../assets/notificaciones-main-mobile.png) inspeccionados.
- CI final de la PR aprueba todos sus pasos, incluidos backend/frontend/build,
  cinco harness, PDF real y todos los E2E de ambos trabajos. Pint, UTF-8/LF,
  enlaces locales, índices/temas y diff revisados.
- Contenedor y volumen MariaDB sintéticos propios retirados tras verificar sus
  identificadores; no se hizo limpieza operativa.

Los dos hooks interrumpidos no cuentan como aprobación. La primera suite
completa terminó con once fallos por conteos iniciales de menús; se corrigieron
sin vaciar tablas ni retirar pruebas. [CI #319 fallido](https://github.com/jata-imk/kronik/actions/runs/46042491736)
solo falló en cuatro variantes del menú: se revisaron trazas, capturas, vídeo
y consola; entrada/realineación/autoscroll cerraban el desplegable durante el
click. `337704a` sincroniza ARIA/transición/filtro y separa etiquetas por retry,
con click real y selección/Escape/persistencia intactos. El CI posterior acredita
la corrección; #319 y el antiguo #318 no acreditan el resultado final.

**Integrado en la rama original; Comunicaciones no está integrado en main, ni
desplegado o validado externamente.** Ambas barreras cerradas; correo existente y
flujo Meta preservados. Sin envíos reales, compras, cambios de .env, Integraciones,
limpieza operativa, despliegue, SSH o acceso a VPS. El usuario conserva su
administración exclusiva. I2 externo, autenticidad/recepción SMS, cuenta,
ruta/remitente/tarifas y piloto permanecen pendientes; iniciativa Doing/Done no.

El resto de esta nota conserva la evidencia histórica de I0–I4 y del traspaso.

**Cierre técnico I4 entregado y consolidado en la rama original de Bryan.** José autorizó consolidar #93–#96 e I4 en la
rama original, conservando ramas auxiliares. Sustituye el «sin merge» del
traspaso solo para ese destino. No incluye `main` ni la rama separada de Bryan
`feat/comunicaciones-whatsapp`. Sin despliegue ni validación externa.

Código final I4: `3f62b15f328afc8ae7b86fff13a41ea3d4612b80`, después de `5fe2d88`.
HEAD I4 publicado `ce6eabe306796ccfa2a85ca8b4f4038d476cec63`;
[CI #317 aprobado](https://github.com/jata-imk/kronik/actions/runs/46018325274),
todos los pasos, incluidos los siete E2E de Notificaciones/HTML/históricos.
[Revisión terminada](https://github.com/jata-imk/kronik/pull/97#issuecomment-7221167616)
y [resultado CI previo a integrar](https://github.com/jata-imk/kronik/pull/97#issuecomment-7221402717).
Pre-push completo repetido: **1,168 aprobadas, dos omitidas optativas y 49,778
aserciones**, duración 541.21 s; build Vite aprobado. Primera ejecución
interrumpida sin resultado global, no computada como aprobación.
El cierre posterior solo modifica documentos, con identidad funcional respecto
a `3f62b15` comprobada. Su publicación usa la excepción documental del hook
tras verificar UTF-8/LF, enlaces, índices y diff; conserva la pasada completa
anterior y requiere CI propio del HEAD final de la PR.

## Barrido conjunto y revisiones

Se revisó todo `ecb9d4a..3f62b15` y el antecedente original
`bfa0b87..ecb9d4a`, incluyendo #91 y las interacciones I0–I3. #91 continúa
cerrada sin integrar en main; su revisión inicial solicitada no acreditaba
resultado, por lo que se incluyó expresamente en el barrido I4.

| Incremento | Código revisado | HEAD previo a I4 / CI por SHA |
| --- | --- | --- |
| I0 / #93 | `3095384` | API PR `213a4b6`, [CI #309 aprobado](https://github.com/jata-imk/kronik/actions/runs/45646122948); ref Git real `9d0473d`, corrección documental sin CI propio |
| I1 / #94 | `cacf89f` | `85d2db6`, [CI #311 aprobado](https://github.com/jata-imk/kronik/actions/runs/45696230037) |
| I2 / #95 | `c7a31bd` | `2c865b1`, [CI #314 aprobado](https://github.com/jata-imk/kronik/actions/runs/45709799131) |
| I3 / #96 | `6a48765` | `82c7756`, [CI #316 aprobado](https://github.com/jata-imk/kronik/actions/runs/45895167209) |

Las revisiones medium terminadas constan en las PR; los cierres posteriores
solo cambian documentación, con identidad funcional comprobada. Sin hilos
pendientes al retomar. La discrepancia API/ref de I0 fue histórica: después de
consolidar, GitHub muestra `9d0473d` y #93 integrada. Ese HEAD es ancestro de
I1–I4 y su corrección documental queda conservada.

Revisión medium acumulada inicial de `82c7756`: cuatro hallazgos. Revisión de
`5fe2d88`: seis correcciones confirmadas y un hallazgo adicional de bloqueos.
**Revisión final de `3f62b15`, Codex CLI 0.172.0, medium: sin otros defectos
accionables, todos los hallazgos resueltos.** Revisión estática, sin ejecutar
PHP/pruebas concurrentes. Los informes ignorados están en
`storage/framework/testing/i4-review-{inicial,final,release}-result.txt`.

## Correcciones I4

- Serializar el cupo diario por cliente entre créditos/canales y contar el día
  en la zona de los timestamps almacenados, incluida la madrugada no UTC.
- Abrir la lectura consistente después de bloquear crédito/cliente para observar
  reversos confirmados antes de reservar el intento. Orden común crédito →
  plantilla → regla → cliente → salida; preparación también bloquea crédito
  primero y revalida el evento, evitando inversión por la FK.
- Derivar `effective_status` del consentimiento con el contacto actual: vigente,
  contacto cambiado o revocado, sin exponer hash/evidencia ni mutar al consultar.
- Serializar las lecturas de campana, deduplicar clics y descartar respuestas o
  trabajos tardíos tras cambiar contexto; el resumen no recupera no leídos.
- Revertir la FK I3 con nombre MariaDB y columnas SQLite; reinstalar I1–I3 sin
  perder correo/Meta ni duplicar permisos.

Son siete defectos corregidos, con regresiones. No se crean acciones auditables
nuevas: se mantienen eventos, actor/iniciador, contexto original y privacidad.
El [contrato de canales](../reference/canales-comunicacion.md) y la matriz
explican las transacciones y la ausencia justificada de eventos adicionales.
CI incluye ahora el harness de concurrencia de comunicaciones y el push al destino.

## Evidencia local del código final

- Focal backend: 25 pruebas / 545 aserciones; casos posteriores incluidos en la suite completa.
- Frontend completo: 188 pruebas / 71 archivos; build Vite aprobado.
- Harness MariaDB 11 aislada: cupo compartido entre créditos/canales, reverso
  confirmado antes del intento y cruce prepare/send sin deadlock, aprobados.
  HTTP/Mail falsos, BD `kronik_test`, sin tráfico de proveedor.
- Esquema: ciclo SQLite aislado de reversión/reinstalación I1–I3 aprobado,
  preservando filas correo/Meta y sin duplicar módulos/permisos.
- E2E: primera pasada conjunta, seis aprobados y uno fallido en política por
  espera anterior al POST/redirección. Se conservaron traza, captura y vídeo;
  se añadió espera de respuesta y mocks/consola compartidos sin omitir pasos.
  Repetición aislada de política: una aprobada. No se presenta la pasada fallida
  como aprobación global. CI #317 repitió y aprobó los siete sobre `ce6eabe`.
- PDF real: 9,704 bytes. Guardas Node E2E: cuatro aprobadas. Pint, diff --check,
  UTF-8/LF, enlaces locales, índices y cobertura temática comprobados.
- Pruebas PHP secuenciales por checkout; revisión estática en paralelo sin PHP.
  No se modificó `.env`, ni se ejecutaron migraciones o limpieza operativas.

## Integración en la rama original

Los merges conservan cada HEAD y su autoría, sin rebase/squash ni borrado de ramas:

| PR | HEAD incorporado | Merge en original |
| --- | --- | --- |
| #93 / I0 | `9d0473d` real, incluye `213a4b6` | `02a5c669e8dcef4d03c316ced87b69e78b766087` |
| #94 / I1 | `85d2db6` | `be75a625d89931e7b68362baa9275367535f5e54` |
| #95 / I2 | `2c865b1` | `d0f6ac3a78b7a03229e5e90ebd7104b16ab275b9` |
| #96 / I3 | `82c7756` | `7a89da34fd7a1a01cb6dc850dce74ba82a2a57b0` |
| #97 / I4 | `ce6eabe` | `13f33272f52c6ea6f5089773e3da31f844f43af7` |

La API rechazó #93 con 409 tanto para su HEAD publicado como para el ref real,
con mensajes de rama desactualizada/modificada. Se volvió a comprobar que el
destino seguía `547d9e5` y se consolidaron secuencialmente los cinco HEAD mediante
Git. El árbol completo de `13f3327` es **idéntico** al de I4 aprobado `ce6eabe`
(`0a8b3bebdd40207f09d2b51aec9bb24ad216fbfe`), incluida la corrección documental
I0. No hay resolución de conflictos ni modificaciones funcionales al integrar.

Este cierre documental solo actualiza la nota. La publicación conserva el código
`3f62b15` probado/revisado y usa la excepción del hook después de comprobar esa
identidad y los enlaces. La confirmación de refs/PR y el CI por SHA del HEAD final
del destino se registran en la tarea Notion y el comentario de cierre de #97,
sin atribuir a ese SHA el CI #317 de otra revisión. El propio historial de esta
nota identifica su commit documental; no requiere escribir su SHA dentro de sí.

## Límites de integración y despliegue

Antes de consolidar: destino `547d9e5`, main `217acef`, ancestro común `bfa0b87`;
main/I3 divergían 89/32 commits. Main conserva cambios independientes de pagos,
navegación, permisos, auditoría, rutas, editor, CI e índices. Hay colisión de
numeración ADR 0047/0048. No se acredita ejecución combinada con main. El
[plan](../explanation/plan-incrementos-sms.md#compatibilidad-observada-en-i0)
registra los cruces que una integración posterior debe conservar.

La rama WhatsApp separada sigue `8719362`; su preparación de piloto no forma
parte de I4. Si la VPS usa main, evaluar integración antes de cambiar ramas.
El correo reutiliza el mailer Laravel existente: si la VPS usa SMTP ZeptoMail,
usa sus mismas credenciales `MAIL_*`, con remitente autorizado. Esto describe
el código; no confirma los secretos ni la ejecución de la VPS.

## Pendientes reales y siguiente paso

I4 está cerrado técnicamente. José confirmó preparar una nueva sesión para
**integrar main en la rama original de Comunicaciones**, conservando ambos
trabajos; no ejecutar esa integración durante este traspaso. Después se podrá
preparar la validación VPS según la guía, con rama/SHA reales del servidor.

Después del cierre técnico quedan recepción SMS externa autenticada,
cuenta/ruta mexicana/remitente/tarifas, presupuesto y piloto con números aprobados.
I2 solo acredita núcleo interno sintético; no hay endpoint SMS, ackurl, firma o
consulta inventados. No hay cuenta/saldo LabsMobile confirmados por José.
Ambas barreras permanecen cerradas; sin envíos reales, compras, Integraciones,
limpieza operativa, despliegue, SSH ni acceso a VPS. La iniciativa permanece
Doing y no se cierra por integrar PR. El usuario ejecutará los comandos de la
guía de VPS y compartirá sus resultados para registrar el QA posterior.

## Traspaso — integrar main en Comunicaciones, 27/11/2026

Esta sesión solo prepara el traspaso. No se ha ejecutado merge de main, modificado
código funcional ni iniciado despliegue. La integración siguiente está pendiente;
el CI de I4 no acredita todavía una ejecución combinada con main.

Estado comprobado al preparar el traspaso:

- Remoto original: `f0485cf1539a42800304da2068507d7450772856`,
  [CI #318 aprobado](https://github.com/jata-imk/kronik/actions/runs/46020691744).
- Main: `217aceff88e938b9037b8a11990916beb9fe4f19`. Ancestro común `bfa0b87`;
  89 commits exclusivos de main y 41 de Comunicaciones, antes del commit
  exclusivamente documental de este traspaso. No son ramas en una sola línea.
- WhatsApp separada: `871936207889c0d429cd1d0fe9c0d546f2094997`, excluida.
- #93–#97 integradas en original; #91 cerrada sin integrar en main. La evidencia
  de revisión/CI consolidada está en el
  [comentario final de #97](https://github.com/jata-imk/kronik/pull/97#issuecomment-7221737172).
- El commit local de este traspaso solo cambia esta nota y no se publica en esta
  sesión. Preservarlo al crear la rama de integración; no atribuirle CI propio.
  Revalidar HEAD locales/remotos, PR, revisiones e integración al retomar.

### Siguiente sesión: integrar main en la rama original de Bryan

Traspaso histórico ejecutado mediante la PR #98; consultar el cierre de integración
al principio de esta nota. El prompt se conserva como evidencia del alcance.

> Continuemos Kronik con la integración de main en Comunicaciones.
>
> Worktree: C:\Users\jose.tejero\Documents\Proyectos\kronik\storage\framework\testing\comunicaciones-worktree
>
> Lee AGENTS.md y ejecuta este traspaso de
> docs/agent-notes/comunicaciones-notificaciones.md. Consulta docs/index.md,
> la tarea Notion 3fe61db7db7f81e4af50c4f0f3ab7e41, el plan de incrementos,
> contratos de canales/seguimiento SMS, Notificaciones, consulta/históricos,
> auditoría, tablero financiero y renderizado documental.
>
> Objetivo autorizado: incorporar los cambios vigentes de origin/main en
> feat/comunicaciones-notificaciones, la rama original de Bryan, conservando
> íntegramente el trabajo de main y Comunicaciones I0–I4. No incorporar
> feat/comunicaciones-whatsapp ni otras ramas de trabajo. No integrar
> Comunicaciones en main, reabrir #91, reescribir historia ni borrar ramas.
>
> Primero verifica estado limpio, refs reales y cualquier cambio posterior;
> actualiza refs remotos sin sobrescribir trabajo local. Preserva el commit
> documental de este traspaso aunque esté por delante del remoto. Referencia
> funcional de Comunicaciones: f0485cf, CI #318 aprobado; main al traspasar:
> 217acef. Si han avanzado, inspecciona y registra el alcance vigente. No uses
> el CI anterior para acreditar la combinación pendiente.
>
> Crea una rama temporal de integración desde la original con el traspaso y
> fusiona origin/main mediante merge, sin rebase/squash ni force push. Revisa
> la divergencia completa y las interacciones, no solo conflictos textuales.
> Conserva ambas implementaciones al resolver cada cruce, sin sustituir
> archivos completos por una rama ni eliminar pruebas para hacerlos pasar.
>
> Revisar especialmente PagoService y fechas civiles/reversos, transacciones y
> ProyeccionCreditoService, eventos de comunicación y contexto original,
> cupos/bloqueos I4, navegación/catálogos/seeders/permisos por equipo, rutas y
> mensajes españoles, enum/matriz de auditoría, editor documental/previas HTML
> y PDF explícito, históricos/versiones/consulta inmutable, migraciones y
> rollback/reinicio QA, CI e índices. Resolver la colisión de numeración ADR
> 0047/0048 conservando las decisiones históricas y todos los enlaces.
>
> Validar contra ambos padres y la base funcional ecb9d4a: demostrar que se
> mantienen los cambios de main y toda la iniciativa #91/#93–#97. Ejecutar
> regresiones específicas de los cruces, suite backend completa, frontend/build,
> harness MariaDB de concurrencia, PDF real y E2E aplicables en BD/HTTP aislados.
> Un único proceso PHP de pruebas por checkout, también durante review.
> Revisar trazas/capturas/vídeo/consola ante fallos; no presentar pasadas fallidas
> o CI de otro SHA como aprobaciones del resultado final.
>
> Publicar una PR de integración hacia feat/comunicaciones-notificaciones,
> completar /review medium de todo el resultado, resolver hallazgos y comprobar
> CI del HEAD final. Integrarla en la rama original después de esas validaciones,
> conservar todas las ramas y verificar también el CI del destino consolidado.
> No mover main. Si aparecen decisiones de producto no resueltas, documentarlas
> y preguntar solo por ellas, continuando el trabajo independiente posible.
>
> Mantener ambas barreras cerradas, credenciales de correo existentes y flujo
> Meta; no añadir recepción SMS/ackurl/firmas provisionales ni declarar completo
> I2 externo. Sin envíos reales, compras, Integraciones, limpieza operativa,
> cambios de .env, despliegue, SSH o acceso a VPS. No habilitar SIC productivo
> ni operaciones con dinero real. El usuario conserva la administración de VPS.
>
> Actualizar documentación/índices, matriz de auditoría, esta Agent Note, guía
> de VPS y Notion. La guía deberá reflejar la integración efectivamente validada;
> no conservar como pendiente un cruce ya resuelto ni prometer despliegue.
> Separar integrado en original, integrado en main, desplegado y validado
> externamente. La iniciativa sigue Doing mientras subsistan los pendientes
> externos de SMS/cuenta/ruta/piloto. Entregar SHA/PR/CI finales y pendientes.
