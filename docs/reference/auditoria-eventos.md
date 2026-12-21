# Eventos de auditoría

## Estado y contrato

Pruebas SMS desde la interfaz (07/12/2026): el modo de prueba SMS aislado
añade `communication.sms_test_executed` para registrar pruebas simuladas (sin
HTTP), envíos reales a teléfonos autorizados en lista blanca y bloqueos por
límite de intentos/exclusión compartida. Conserva actor, canal SMS, equipo y
sucursal originales con `inheritActorContext: false` y referencia de
correlación en `related`, sin registrar teléfonos, texto del mensaje, usuario,
token ni remitente técnico. La lectura del estado de pruebas no crea actividad
ni expone teléfonos sin `send test comunicaciones`.
`LabsMobileSmsTestInterfaceTest` verifica emisión, contexto, aislamiento,
rollback y ausencia de datos sensibles.

Rediseño de Comunicaciones (04/12/2026): las pestañas, estados explicativos y
la búsqueda autorizada de clientes son consultas sin escritura, sin HTTP a
proveedores ni eventos auditables adicionales. Configurar/habilitar canales,
guardar/activar reglas, consentimientos, pruebas y versiones conservan sus
eventos y emisores existentes, con actor y contexto original. No se registran
doblemente acciones por mostrarlas en una pestaña nueva. La búsqueda devuelve
solo nombre e identificador, sin registrar términos, contactos ni evidencias.
`CommunicationExperienceTest` cubre consulta sin actividad, privacidad y permisos;
las suites de gestión, plantillas, transportes y concurrencia conservan sus
regresiones de emisión y rollback. La Agent Note identifica la evidencia por commit.

Incremento de días de gracia de Empresa (10/11/2026): conserva `empresa.updated`
y `producto_crediticio.*`; prellenar no es una acción auditable nueva.
`ProductoDiasGraciaTest` verifica persistencia única, actor/contexto y preservación
de condiciones e históricos. El parámetro no se copia como valor al log.

Reconciliación técnica del 05/11/2026, continuidad `80b2f92`, base funcional
`0707ce9`. Esta es la única matriz de eventos. El inventario parte del catálogo vigente de
módulos de `ModulesAndPermissionsSeeder` y añade autenticación, perfil, API y
procesos automáticos. No presupone el catálogo de una instalación desplegada.
La [Agent Note](../agent-notes/auditoria-actividad.md) acredita pruebas, commit,
PR/revisión y límites; implementación, integración, despliegue y QA son estados
separados. El [plan integral](https://app.notion.com/p/21461db7db7f80d5b813c2899522a72b)
conserva el alcance aprobado.

Los eventos se declaran en `App\Enums\ActivityEvent` y se persisten mediante
`App\Services\ActivityLogService`. Dominio y actividad de una mutación comparten
transacción; un fallo de auditoría revierte la mutación. Las peticiones rechazadas
no emiten éxito. Cambios sin efecto y reentregas no duplican un resultado ya
persistido; fallos de acceso, bloqueos operativos e invitaciones tienen sus propios
resultados auditables. Cada nueva exportación constituye una acción explícita.

Se guardan código estable, descripción fija en español, actor/sujeto cuando aplican,
equipo/sucursal e IP, user agent y request ID disponibles. La lista funcional
permitida es `changed_fields` (solo nombres), `related` (tipo e ID), `state`,
`provider`, `product` y `result`. Las filas indican los metadatos pertinentes;
no autorizan claves adicionales. No copiar nombres personalizados, correos,
teléfonos, RFC/CURP, domicilios, contraseñas/hashes, tokens, enlaces, secretos,
respuestas SIC, contenido documental, motivos reservados, importes ni snapshots.
Las evidencias y fundamentos conservan sus permisos de dominio.

`inheritActorContext: false` conserva IDs capturados, incluido `null`. No reconstruir
historia desde preferencias actuales. Los eventos automáticos tienen causer null;
el iniciador permanece en el recurso o en `related`. Los intentos no autenticados
son anónimos: sin actor, sujeto ni equipo/sucursal inferidos del correo. La interfaz
los presenta como **Anónimo**; **Sistema** corresponde a ejecución sin actor de
usuario. Un desafío 2FA no acredita acceso completado. La revocación de tokens por
desactivación de cuenta queda representada por la desactivación, sin duplicarla
como revocación manual. El cierre de otras sesiones acredita renovación del
marcador de autenticación y eliminación de filas si el driver es database, sin
afirmar cierre físico de navegadores. No representa un cambio de contraseña.
El cambio explícito de equipo conserva el contexto original y referencia el
destino; crear un equipo no duplica este evento de preferencia.

### Leyenda de la matriz

- **U:** usuario autorizado/titular; incluye Super Admin y delegados según el dominio.
- **S/I:** sistema ejecutor e iniciador separados; **S:** sistema sin iniciador conocido;
  **A:** intento anónimo sin identidad atribuida.
- **C:** contexto del actor capturado antes de mutaciones de preferencias.
- **T:** equipo afectado/seleccionado y sucursal original del actor, incluido null.
- **R:** equipo de la operación y sucursal responsable/original del recurso.
- **J:** contexto persistido de la solicitud/recurso, incluso desconocido; nunca heredado.
- **P:** contexto de la cuenta que prueba identidad al establecer/restablecer contraseña.
- **Q:** pertenencia y `read activity-log` del equipo consultado; excepción global de
  Super Admin. **G:** solo consulta global autorizada de Super Admin.

## Matriz por acción


El tablero financiero mantiene los eventos de desembolso/pago/reverso y cierre
de captura histórica en su
transacción, junto con las lecturas derivadas. Consulta y avance temporal no
emiten actividad adicional. La reconstrucción administrativa usa el evento
específico incluido a continuación; no publica importes ni evidencia cifrada.

La evidencia es una prueba de comportamiento con actividad persistida; declarar
un caso del enum o despachar un evento Jetstream no acredita cobertura. Los nombres
de suites son rutas relativas a `tests/Feature/`. Las filas compartidas conservan
un solo código por acción, sin crear catálogos paralelos.

| Módulo | Acción/disparador | Código | Actor/iniciador | Sujeto | Resultado | Equipo/sucursal | Metadatos permitidos | Consulta | Estado | Emisor | Prueba |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `plantillas-notificaciones` | Crear plantilla global | `notification_template.created` | U | Plantilla global; versión en related | Aplicado una vez | Equipo/sucursal originales del actor; recurso global | related, state, result | Q/G | Implementado I3; integración y QA por SHA en Agent Note | NotificationTemplateService::create | NotificationTemplateTest |
| `plantillas-notificaciones` | Guardar cambios efectivos en borrador | `notification_template.updated` | U | Plantilla global; versión en related | Aplicado una vez | Equipo/sucursal originales del actor; recurso global | related, state, result | Q/G | Implementado I3; integración y QA por SHA en Agent Note | NotificationTemplateService::update | NotificationTemplateTest |
| `plantillas-notificaciones` | Duplicar una versión exacta en borrador | `notification_template.versioned` | U | Plantilla global; versión en related | Aplicado una vez | Equipo/sucursal originales del actor; recurso global | related, state, result | Q/G | Implementado I3; integración y QA por SHA en Agent Note | NotificationTemplateService::duplicate | NotificationTemplateTest |
| `plantillas-notificaciones` | Activar borrador y sustituir activa anterior | `notification_template.activated` | U | Plantilla global; versión en related | Aplicado una vez | Equipo/sucursal originales del actor; recurso global | related, state, result | Q/G | Implementado I3; integración y QA por SHA en Agent Note | NotificationTemplateService::activate | NotificationTemplateTest |
| `plantillas-notificaciones` | Retirar versión activa explícita o sustituida | `notification_template.retired` | U | Plantilla global; versión en related | Aplicado una vez | Equipo/sucursal originales del actor; recurso global | related, state, result | Q/G | Implementado I3; integración y QA por SHA en Agent Note | NotificationTemplateService::retireLocked | NotificationTemplateTest |
| `Notificaciones internas` | Operador marca como leído un aviso propio | `operator_notification.read` | U | Aviso interno | Leído una vez | Contexto original del aviso | result | Q | Implementado; integración y QA por SHA en Agent Note | OperatorNotificationService::markRead | OperatorNotificationsTest |
| `comunicaciones` | Pago QA, desembolso vivo, liquidación/cierre o vencimiento elegible prepara candidato | `communication.event_prepared` | S; operación iniciadora acreditada por evento del crédito | Evento candidato | Preparado | Equipo estable del crédito o null histórico; sucursal del crédito (`inheritActorContext: false`) | related, state (`payment_received`/`upcoming_due`/`credit_disbursed`/`credit_settled`) | Q/G | Implementado; ampliado a `credit_disbursed`/`credit_settled` en Entrega 3 | CommunicationEventService::paymentRecorded/creditDisbursed/creditSettled/reconcileCreditReminders | CreditoPagosTest, CommunicationReadinessTest, CommunicationCreditEventsTest |
| `comunicaciones` | Reverso de pago/liquidación o lectura desactualizada cancela candidato | `communication.event_cancelled` | S; reverso iniciador acreditado por evento del crédito | Evento candidato | Cancelado | Equipo estable del crédito o null histórico; sucursal del crédito (`inheritActorContext: false`) | related, state | Q/G | Implementado; ampliado a reverso de `credit_settled` en Entrega 3 | CommunicationEventService::paymentReversed/reconcileCreditReminders | CreditoPagosTest, CommunicationCreditEventsTest |
| `comunicaciones` | Operador registra autorización de contacto (4 finalidades: `operational`, `preventive`, `security`, `service_updates`) | `communication.consent_granted` | U | Consentimiento | Registrado | Equipo seleccionado y sucursal del cliente | state | Q | Implementado; ampliado a 4 finalidades en Entrega 2 | CommunicationOrchestrator::grantConsent | CommunicationManagementTest, CommunicationExtensibleBaseTest |
| `comunicaciones` | Operador revoca autorización y cancela pendientes de los eventos de la finalidad vía catálogo | `communication.consent_revoked` | U | Consentimiento | Revocado | Equipo original y sucursal del cliente | state | Q | Implementado; revocación vía `CommunicationEventCatalog` en Entrega 2 | CommunicationOrchestrator::revokeConsent | CommunicationManagementTest, CommunicationExtensibleBaseTest |
| `comunicaciones` | Operador configura un canal o cambia su estado | `communication.channel_configured` | U | Canal | Habilitado/deshabilitado; omite registro no-op sin cambios efectivos | Equipo seleccionado y sucursal del actor (`inheritActorContext: false`) | state, provider, changed_fields (solo nombres de campo, sin valores de correo, nombre ni secretos) | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationChannelService::configure/setEnabled | CommunicationManagementTest, LabsMobileConfigurationTest, CommunicationEmailIdentityTest |
| `comunicaciones` | Operador configura regla y plantilla o cambia el estado de la regla | `communication.rule_configured` | U | Regla | Habilitada/deshabilitada; versión conservada para un cambio de estado | Equipo seleccionado y sucursal del actor | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationRuleService::save/setEnabled | CommunicationManagementTest |
| `comunicaciones` | Operador solicita prueba de correo (fija o con plantilla activa) o consulta de conexión SMS/WhatsApp | `communication.test_sent` | U | Canal | Aceptado/incierto/fallido; consulta de API no equivale a entrega | Equipo seleccionado y sucursal del actor (`inheritActorContext: false`) | state (`test`/`test_template`/`connection_check`), result, related (`notification_template_version` opcional) | Q | Implementado; comprobación delegada en `ChannelDriver::checkConnection` (Entrega 2) | EmailTestService::execute, CommunicationController::checkConnection → ChannelDriver::checkConnection | CommunicationManagementTest, LabsMobileConfigurationTest, CommunicationEmailIdentityTest, CommunicationUnifiedPreviewTest, CommunicationExtensibleBaseTest |
| `comunicaciones` | Operador ejecuta prueba SMS simulada o real (fija o con plantilla activa) a teléfono autorizado, o alcanza límite de intentos | `communication.sms_test_executed` | U | Canal SMS | Simulado, aceptado por proveedor, fallido, incierto o limitado por frecuencia; aceptación no equivale a entrega física | Equipo seleccionado y sucursal del actor (`inheritActorContext: false`) | state (`simulated`/`simulated_template`/`real`/`real_template`), provider, result, related | Q | Implementado Paso 2 y ampliado en Previsualización unificada; evidencia en Agent Note | SmsTestService::execute | LabsMobileSmsTestInterfaceTest, CommunicationUnifiedPreviewTest |
| `comunicaciones` | Regla, canal y consentimiento preparan salida | `communication.delivery_prepared` | S | Salida | Preparada | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::prepare | CommunicationDeliveryTest, LabsMobileSmsTest |
| `comunicaciones` | Salida pasa a cola | `communication.delivery_queued` | S | Salida | En cola | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::process | CommunicationDeliveryTest, LabsMobileSmsTest |
| `comunicaciones` | Trabajo retrasado vuelve a cola | `communication.delivery_requeued` | S | Salida | Preparada para nuevo intento de cola, sin reenviar si ya salió | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::requeueStale/send | CommunicationDeliveryTest, LabsMobileSmsTest |
| `comunicaciones` | Worker inicia contacto | `communication.delivery_sending` | S | Salida | Intento iniciado | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::send | CommunicationDeliveryTest, LabsMobileSmsTest |
| `comunicaciones` | Proveedor acepta solicitud | `communication.delivery_accepted` | S | Salida | Aceptado, no entregado | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::send | CommunicationDeliveryTest, LabsMobileSmsTest |
| `comunicaciones` | Proveedor rechaza solicitud | `communication.delivery_failed` | S | Salida | Fallido | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::send | CommunicationTransportTest, LabsMobileSmsTest |
| `comunicaciones` | Timeout o interrupción | `communication.delivery_uncertain` | S | Salida | Incierto, sin reintento ciego | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::send/markInterruptedUncertain | CommunicationDeliveryTest, LabsMobileSmsTest |
| `comunicaciones` | Revalidación previa detecta requisito incumplido, revocación de consentimiento, cambio/retiro de plantilla o limpieza SMS invalida una salida pendiente | `communication.delivery_cancelled` | S / U (al cambiar/retirar plantilla o revocar) | Salida | Cancelada | Equipo/sucursal del evento | state | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationOrchestrator::sendDelivery/revokeConsent; NotificationTemplateService::cancelPending; SmsTestDataCleanup::run | CommunicationDeliveryTest, LabsMobileSmsTest, NotificationTemplateTest, SmsTestDataCleanupTest |
| `comunicaciones` | Webhook Meta firmado confirma entrega/lectura/fallo | `communication.delivery_status_updated` | S | Salida | Estado nuevo sin retroceso | Equipo/sucursal del evento | state, provider | Q | Implementado; integración y QA por SHA en Agent Note | CommunicationWebhookService::promote | CommunicationWebhookTest |
| `comunicaciones` | Núcleo interno concilia avance de acuse SMS sintético; sin recepción pública | `communication.delivery_status_updated` | S; sin atribuir al operador actual | Salida | Avance de estado o nivel, sin lectura SMS | Equipo/sucursal originales del evento | state, provider, result (nivel) | Q | Implementado I2 interno; autenticación externa pendiente | LabsMobileAcknowledgementService::reconcileLocked | LabsMobileAcknowledgementTest (Feature) |
| `comunicaciones` | CLI retira configuración, jobs o callbacks SMS de prueba | `communication.sms_test_data_cleaned` | S; invocación CLI explícita, sin atribuir usuario de negocio | Canal, salida de job o contexto de callbacks | Retirado; idempotente | Equipo original; sucursal de salida/job o null para configuración/callbacks | state, result | Q | Implementado I1; integración y QA por SHA en Agent Note | SmsTestDataCleanup::run | SmsTestDataCleanupTest |
| `creditos` | Reconstrucción administrativa de lecturas | `credito.projections_rebuilt` | S; iniciador CLI desconocido explícito | — | completada/incompleta | Equipo/sucursal null explícitos; no heredar sesión | result | G | Implementado, pendiente integración/QA | ProyectarCreditos | TableroFinancieroTest |
| `teams` | Equipo creado | `team.created` | U | Equipo | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | TeamManagementService::create | AuditCoverageTest |
| `teams` | Equipo actualizado | `team.updated` | U | Equipo | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | TeamManagementService::update | AuditCoverageTest |
| `teams` | Equipo desactivado | `team.deactivated` | U | Equipo | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | TeamManagementService::update | AuditCoverageTest |
| `teams` | Equipo reactivado | `team.reactivated` | U | Equipo | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | TeamManagementService::update | AuditCoverageTest |
| `roles` | Rol creado | `role.created` | U / S (comando) | Rol | Cambio aplicado | T / desconocido en CLI | changed_fields, result | Q | Implementado; validar entrega en Agent Note | CreateRole::handle; RoleManagementService::create | AuditCoverageTest |
| `roles` | Rol actualizado | `role.updated` | U | Rol | Cambio aplicado | T | changed_fields, result | Q | Implementado; validar entrega en Agent Note | RoleManagementService::update | AuditCoverageTest |
| `roles` | Rol eliminado | `role.deleted` | U | Rol | Cambio aplicado | T | changed_fields, result | Q | Implementado; validar entrega en Agent Note | RoleManagementService::delete | AuditCoverageTest |
| `roles` | Permisos del rol actualizados | `role.permissions.updated` | U / S (comando) | Rol | Cambio aplicado | T / desconocido en CLI | changed_fields, result | Q | Implementado; validar entrega en Agent Note | CreateRole::handle; RoleManagementService::update | AuditCoverageTest |
| `roles` | Permiso creado | `permission.created` | S (comando) | Permiso | Cambio aplicado | Equipo explícito del comando o null; sucursal null | changed_fields, result | Q / G si null | Implementado; validar entrega en Agent Note | CreatePermission::handle; CreateRole::handle | AuditCoverageTest |
| `Autenticación` | Sesión cerrada | `logout` | U | Usuario | Cierre completado | C | result | Q | Implementado; validar entrega en Agent Note | FortifyServiceProvider::boot → AccessAuditService/ActivityLogService | AuditCoverageTest |
| `Autenticación` | Credenciales de acceso rechazadas | `login.failed` | A | — | Rechazado/limitado | Desconocido explícito | result | G | Implementado; validar entrega en Agent Note | FortifyServiceProvider::boot → AccessAuditService/ActivityLogService | AuditCoverageTest |
| `Autenticación` | Acceso limitado por frecuencia | `login.throttled` | A | — | Rechazado/limitado | Desconocido explícito | result | G | Implementado; validar entrega en Agent Note | FortifyServiceProvider::boot → AccessAuditService/ActivityLogService | AuditCoverageTest |
| `Autenticación` | Acceso rechazado por estado de cuenta | `login.rejected` | A | — | Rechazado/limitado | Desconocido explícito | result | G | Implementado; validar entrega en Agent Note | EnsureUserIsActive::handle; TwoFactorSessionController::store | AuditCoverageTest |
| `Acceso/perfil` | Configuración de segundo factor iniciada | `user.2fa.enabled` | U | Usuario | Cambio aplicado | C | result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Acceso/perfil` | Segundo factor confirmado | `user.2fa.confirmed` | U | Usuario | Cambio aplicado | C | result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Acceso/perfil` | Segundo factor deshabilitado | `user.2fa.disabled` | U | Usuario | Cambio aplicado | C | result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Acceso/perfil` | Códigos de recuperación regenerados | `user.2fa.recovery_codes_regenerated` | U | Usuario | Cambio aplicado | C | result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Autenticación` | Segundo factor rechazado | `login.2fa_failed` | A | — | Rechazado/limitado | Desconocido explícito | result | G | Implementado; validar entrega en Agent Note | TwoFactorSessionController::store | AuditCoverageTest |
| `Autenticación` | Segundo factor limitado por frecuencia | `login.2fa_throttled` | A | — | Rechazado/limitado | Desconocido explícito | result | G | Implementado; validar entrega en Agent Note | FortifyServiceProvider::boot → AccessAuditService/ActivityLogService | AuditCoverageTest |
| `Acceso/perfil` | Token API creado | `user.api_token.created` | U | Usuario | Cambio aplicado | C | result, related (token) | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Acceso/perfil` | Capacidades del token API actualizadas | `user.api_token.updated` | U | Usuario | Cambio aplicado | C | result, related (token) | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Acceso/perfil` | Token API revocado | `user.api_token.revoked` | U | Usuario | Cambio aplicado | C | result, related (token) | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `Acceso/perfil` | Correo verificado | `user.email_verified` | U | Usuario | Cambio aplicado | C | result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle | AuditCoverageTest |
| `activity-log` | Archivo CSV de actividad generado | `activity_log.exported` | U | — | Archivo generado | Equipo consultado / sucursal original; global explícito null | result | Q | Implementado; validar entrega en Agent Note | UserController::exportActivity | AuditCoverageTest |
| `productos-crediticios` | Activación de producto programada | `producto_crediticio.activation_scheduled` | U | Producto; versión en related | Programada | C | changed_fields, state, result, related | Q | Implementado; validar entrega en Agent Note | ProductoVersionService::activar | ProductosCrediticiosTest; VersionMotorCreditoTest |
| `circulo-credito` | Intento SIC solicitado | `sic.requested` | U | Intento SIC; iniciador en related | Cambio aplicado | J | state, result, related, provider, product | Q | Implementado; validar entrega en Agent Note | SicOperacionService::preparar | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Envío SIC iniciado | `sic.sending` | S/I | Intento SIC; iniciador en related | Cambio aplicado | J | state, result, related, provider, product | Q | Implementado; validar entrega en Agent Note | SicOperacionService::transicion | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Intento SIC cancelado antes del envío | `sic.cancelled` | S/I | Intento SIC; iniciador en related | Cambio aplicado | J | state, result, related, provider, product | Q | Implementado; validar entrega en Agent Note | SicOperacionService::transicion | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Intento SIC marcado incierto | `sic.uncertain` | S/I | Intento SIC; iniciador en related | Cambio aplicado | J | state, result, related, provider, product | Q | Implementado; validar entrega en Agent Note | SicOperacionService::transicion | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Respuesta SIC tardía conservada | `sic.late_response` | S/I | Intento SIC; iniciador en related | Cambio aplicado | J | state, result, related, provider, product | Q | Implementado; validar entrega en Agent Note | SicOperacionService::ejecutar | SicQaTest; ConsultaSucursalTest (lectura) |
| `users` | Equipo activo cambiado | `user.active_team_changed` | U | Usuario; destino en related | Cambio aplicado | Equipo/sucursal originales | related, result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle (current-team.update) | AuditCoverageTest |
| `users` | Otras sesiones invalidadas | `user.sessions.invalidated` | U | Usuario | Marcador de autenticación renovado | C | result | Q | Implementado; validar entrega en Agent Note | AuditSecurityChanges::handle (other-browser-sessions.destroy) | AuditCoverageTest |
| `users` | Sucursal activa cambiada | `user.active_branch_changed` | U | Usuario | Cambio aplicado | Equipo iniciador / sucursal anterior | related, result | Q | Implementado; validar entrega en Agent Note | CurrentSucursalController::update | ConsultaSucursalTest |
| `users` | Cuenta pendiente creada | `user.created` | U | Usuario | Cambio aplicado | C | changed_fields, state, result | Q | Implementado; validar entrega en Agent Note | UserManagementService::create | AccountAdministrationAuditTest |
| `users` | Cuenta actualizada | `user.updated` | U | Usuario | Cambio aplicado | C | changed_fields, state, result | Q | Implementado; validar entrega en Agent Note | UserManagementService::update | AccountAdministrationAuditTest |
| `users` | Cuenta desactivada | `user.deactivated` | U | Usuario | Cambio aplicado | C | changed_fields, state, result | Q | Implementado; validar entrega en Agent Note | UserManagementService::update | AccountAdministrationAuditTest |
| `users` | Cuenta reactivada | `user.reactivated` | U | Usuario | Cambio aplicado | C | changed_fields, state, result | Q | Implementado; validar entrega en Agent Note | UserManagementService::update | AccountAdministrationAuditTest |
| `teams` | Integrante agregado al equipo | `team.member.added` | U | Usuario | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | UserAccessAuditService::recordChanges | AccountAdministrationAuditTest |
| `teams` | Integrante retirado del equipo | `team.member.removed` | U | Usuario | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | UserAccessAuditService::recordChanges | AccountAdministrationAuditTest |
| `teams` | Rol genérico de membresía actualizado | `team.member.legacy_role_updated` | U | Usuario | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | UpdateTeamMemberRole::update | AccountAdministrationAuditTest |
| `users` | Roles del integrante actualizados | `user.team_roles.updated` | U | Usuario | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | UserAccessAuditService::recordChanges | AccountAdministrationAuditTest |
| `users` | Invitación aceptada por el transporte | `user.invitation.sent` | U / S | Usuario | Aceptado por transporte | Contexto capturado del actor o de cuenta en sistema | state, result | Q | Implementado; validar entrega en Agent Note | UserInvitationService::send | AccountAdministrationAuditTest |
| `users` | Reenvío de invitación aceptado por el transporte | `user.invitation.resent` | U / S | Usuario | Aceptado por transporte | Contexto capturado del actor o de cuenta en sistema | state, result | Q | Implementado; validar entrega en Agent Note | UserInvitationService::send | AccountAdministrationAuditTest |
| `users` | Envío de invitación fallido | `user.invitation.failed` | U / S | Usuario | Fallido / rechazado | Contexto capturado del actor o de cuenta en sistema | state, result | Q | Implementado; validar entrega en Agent Note | UserInvitationService::send | AccountAdministrationAuditTest |
| `users` | Reenvío de invitación limitado por frecuencia | `user.invitation.throttled` | U / S | Usuario | Limitado por frecuencia | Contexto capturado del actor o de cuenta en sistema | state, result | Q | Implementado; validar entrega en Agent Note | UserInvitationService::send | AccountAdministrationAuditTest |
| `users` | Cuenta activada con contraseña inicial | `user.activated` | Titular con identidad probada | Usuario | Cambio aplicado | P | state, result | Q | Implementado; validar entrega en Agent Note | ResetUserPassword::reset | AccountAdministrationAuditTest |
| `users` | Contraseña recuperada | `user.password.recovered` | Titular con identidad probada | Usuario | Cambio aplicado | P | state, result | Q | Implementado; validar entrega en Agent Note | ResetUserPassword::reset | AccountAdministrationAuditTest |
| `users` | Contraseña cambiada | `user.password.changed` | Titular con identidad probada | Usuario | Cambio aplicado | P | state, result | Q | Implementado; validar entrega en Agent Note | UpdateUserPassword::update | AccountAdministrationAuditTest |
| `teams` | Responsable del equipo transferido | `team.responsible_transferred` | U | Equipo | Cambio aplicado | T | changed_fields, related, result | Q | Implementado; validar entrega en Agent Note | TeamManagementService::transfer | SelectedTeamManagementTest |
| `circulo-credito` | Intento SIC conciliado | `sic.attempt_reconciled` | U | Cliente (conciliación) / intento SIC | Cambio aplicado | J | state, result, related; proveedor/producto si aplica | Q | Implementado; validar entrega en Agent Note | SicOperacionService::conciliar | SicQaTest; ConsultaSucursalTest (lectura) |
| `Autenticación` | Inicio de sesión | `login` | U | Usuario | Autenticación completada | C | result | Q | Implementado; validar entrega en Agent Note | JetstreamServiceProvider::boot → AccessAuditService::authenticated | AuditCoverageTest |
| `solicitudes` | Primera solicitud propia | `persona.convertida` | U | Persona | Cliente | R | related (solicitud) | Q | Implementado | SolicitudService::crear | BorradorPersonaTest |
| `solicitudes` | Alta de participante | `solicitud.participante_alta` | U | Solicitud | Cambio aplicado | R | related (ID de participación), result | Q | Implementado | ParticipantesService::cambiar | ParticipantesTest |
| `solicitudes` | Retiro de participante | `solicitud.participante_retiro` | U | Solicitud | Cambio aplicado | R | related (ID de participación), result | Q | Implementado | ParticipantesService::cambiar | ParticipantesTest |
| `solicitudes` | Sustitución de participante | `solicitud.participante_sustitucion` | U | Solicitud | Cambio aplicado | R | related (ID de participación), result | Q | Implementado | ParticipantesService::cambiar | ParticipantesTest |
| `solicitudes` | Vincular expediente al borrador | `solicitud.expediente_vinculado` | U | Solicitud | Vinculado | R | state | Q | Implementado | SolicitudService::vincular | BorradorPersonaTest |
| `solicitudes` | Solicitud creada | `solicitud.created` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::crear | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Borrador de solicitud actualizado | `solicitud.updated` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::guardar | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Solicitud enviada a revisión | `solicitud.submitted` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::enviar | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Responsable de solicitud asignado | `solicitud.assigned` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::asignar | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Solicitud devuelta para corrección | `solicitud.returned` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::resolver | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Solicitud rechazada | `solicitud.rejected` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::resolver | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Solicitud cancelada | `solicitud.cancelled` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::resolver | AuditDomainCoverageTest; SolicitudesTest |
| `evaluacion-solicitudes / cumplimiento` | Revisión especializada registrada | `solicitud.assessment_recorded` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::dictaminar | AuditDomainCoverageTest; SolicitudesTest |
| `productos-crediticios` | Política de originación versionada (perfil, alta sin antecedente o nueva en la misma versión) | `originacion.politica_created` | U | Producto | Cambio aplicado | C | related (política creada) | Q | Implementado; validar entrega en Agent Note | OriginacionPoliticaService::crear | AuditDomainCoverageTest; SolicitudesTest; OriginacionPoliticaProductoTest |
| `productos-crediticios` | Política de originación heredada de una versión anterior (Entrega 4) | `originacion.politica_inherited` | U | Producto | Cambio aplicado; se emite en lugar de `politica_created` | C | related (política creada; el origen queda en `origen_politica_id` del registro de dominio) | Q | Implementado; integración y QA en Agent Note 04 | OriginacionPoliticaService::crear | OriginacionPoliticaProductoTest |
| `solicitudes` | Solicitud aprobada | `solicitud.approved` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudService::aprobar | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Copia firmada recibida | `solicitud.signature_received` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudFirmaService::recibir | AuditDomainCoverageTest; SolicitudesTest |
| `solicitudes` | Firma revisada | `solicitud.signature_reviewed` | U | Solicitud | Cambio aplicado | R | state / related (política, firma) | Q | Implementado; validar entrega en Agent Note | SolicitudFirmaService::revisar | AuditDomainCoverageTest; SolicitudesTest |
| `creditos` | Desembolso QA registrado | `credito.disbursed` | U | Solicitud; crédito en related | Cambio aplicado | R | related | Q | Implementado; validar entrega en Agent Note | DesembolsoService::registrar | AuditDomainCoverageTest; CreditoPagosTest; CreditoAnticiposTest |
| `creditos` | Completar captura histórica | `credito.historical_capture_completed` | U | Crédito; captura en related | Completa | R; equipo real del cierre y sucursal responsable | state, related | Q | Implementado en rama; evidencia en Agent Note | CapturaHistoricaService::completar | CapturaHistoricaTest |
| `creditos` | Pago QA registrado | `credito.payment_recorded` | U | Crédito | Cambio aplicado | R | related | Q | Implementado; validar entrega en Agent Note | PagoService::registrar | AuditDomainCoverageTest; CreditoPagosTest; CreditoAnticiposTest; BulletPagosTest (evidencia sintética) |
| `creditos` | Pago QA revertido | `credito.payment_reversed` | U | Crédito | Cambio aplicado | R | related | Q | Implementado; validar entrega en Agent Note | PagoService::reversar | AuditDomainCoverageTest; CreditoPagosTest; CreditoAnticiposTest; BulletPagosTest (evidencia sintética) |
| `Autenticación` | Autenticación de dos factores completada | `login.2fa_completed` | U | Usuario | Autenticación completada | C | result | Q | Implementado; validar entrega en Agent Note | TwoFactorSessionController::store | AuditCoverageTest |
| `Perfil` | Perfil de usuario actualizado | `user.profile.updated` | U | Usuario | Cambio aplicado | C | changed_fields | Q | Implementado; validar entrega en Agent Note | UpdateUserProfileInformation::update | AuditCoverageTest |
| `menubar-items` | Elemento de menú creado | `menubar_item.created` | U | Elemento de menú | Cambio aplicado | C | changed_fields, result | Q | Implementado; validar entrega en Agent Note | MenubarItemService::guardar | Admin/ConsultaEmpresaMenuTest; Admin/MenubarConfiguracionTest |
| `menubar-items` | Elemento de menú actualizado | `menubar_item.updated` | U | Elemento de menú | Cambio aplicado | C | changed_fields, result | Q | Implementado; validar entrega en Agent Note | MenubarItemService::guardar; MenubarItemService::quitarDePantalla (Quitar de esta pantalla) | Admin/ConsultaEmpresaMenuTest; Admin/MenubarConfiguracionTest; Admin/MenubarQuitarPantallaTest |
| `menubar-items` | Elemento de menú eliminado | `menubar_item.deleted` | U | Elemento de menú | Cambio aplicado | C | changed_fields, result | Q | Implementado; validar entrega en Agent Note | MenubarItemService::eliminar | Admin/ConsultaEmpresaMenuTest; Admin/MenubarConfiguracionTest |
| `configuracion-empresa` | Publicar versión | `expediente.configuracion.publicada` | U | Configuración | Cambio aplicado | C | related | Q | Implementado en QA | ConfiguracionExpedienteService::publicar | Clientes/ConfiguracionExpedienteTest |
| `configuracion-empresa` | Crear tipo institucional | `expediente.tipo.creado` | U | Configuración | Cambio aplicado | C | related, state | Q | Implementado en QA | ConfiguracionExpedienteService::publicar | Clientes/ConfiguracionExpedienteTest |
| `configuracion-empresa` | Retirar tipo | `expediente.tipo.retirado` | U | Configuración | Cambio aplicado | C | related, state | Q | Implementado en QA | ConfiguracionExpedienteService::publicar | Clientes/ConfiguracionExpedienteTest |
| `configuracion-empresa` | Reactivar tipo | `expediente.tipo.reactivado` | U | Configuración | Cambio aplicado | C | related, state | Q | Implementado en QA | ConfiguracionExpedienteService::publicar | Clientes/ConfiguracionExpedienteTest |
| `documentos` | Sustituir y aceptar nueva versión | `cliente.documento.renovado` | U | Cliente | Cambio aplicado | R | related, state | Q | Implementado en QA | ClienteDocumentoService::upload | Clientes/ConfiguracionExpedienteTest |
| `clientes` | Confirmar revisión sin cambios | `cliente.perfil.confirmado` | U | Cliente | Cambio aplicado | R | related | Q | Implementado en QA | RenovacionEconomicaService::confirmar | Clientes/ConfiguracionExpedienteTest |
| `clientes` | Confirmar revisión con cambios | `cliente.perfil.renovado` | U | Cliente | Cambio aplicado | R | related | Q | Implementado en QA | RenovacionEconomicaService::confirmar | Clientes/ConfiguracionExpedienteTest |
| `solicitudes` | Confirmar versión para participante | `solicitud.documento.confirmado` | U | Solicitud | Cambio aplicado | R | related | Q | Implementado en QA | PendientesExpedienteService::confirmar | ParticipantesTest |
| `configuracion-empresa` | Empresa actualizada | `empresa.updated` | U | Configuración | Cambio aplicado | C | changed_fields | Q | Implementado; validar entrega en Agent Note | EmpresaConfiguracionController::update | Admin/EmpresaConfiguracionTest; ProductoDiasGraciaTest |
| `configuracion-empresa` | Operación bloqueada por el estado de la empresa | `empresa.operacion_bloqueada` | U / S/I | Recurso de la operación | blocked | C / J | state, product, result, related | Q | Implementado; validar entrega en Agent Note | OperacionEmpresaBloqueada::registrar | EmpresaOperacionTest; SicQaTest |
| `sucursales` | Sucursal creada | `sucursal.created` | U | Sucursal | Cambio aplicado | Equipo iniciador / sucursal afectada | changed_fields | Q | Implementado; validar entrega en Agent Note | SucursalController::store | Admin/SucursalTest; Admin/ActivityLogTest |
| `sucursales` | Sucursal actualizada | `sucursal.updated` | U | Sucursal | Cambio aplicado | Equipo iniciador / sucursal afectada | changed_fields | Q | Implementado; validar entrega en Agent Note | SucursalController::update | Admin/SucursalTest; Admin/ActivityLogTest |
| `sucursales` | Numeración de sucursal actualizada | `sucursal.folios.updated` | U | Sucursal | Cambio aplicado | Equipo iniciador / sucursal afectada | changed_fields | Q | Implementado; validar entrega en Agent Note | FolioService::configurar | FoliosTest |
| `sucursales` | Folio asignado a registro histórico | `folio.historical_assigned` | S | Registro con folio | Cambio aplicado | Equipo desconocido / sucursal original | related | Q | Implementado; validar entrega en Agent Note | FolioService::completarHistoricos | FoliosTest |
| `sucursales` | Sucursal desactivada | `sucursal.deactivated` | U | Sucursal | Cambio aplicado | Equipo iniciador / sucursal afectada | state | Q | Implementado; validar entrega en Agent Note | SucursalController::destroy | Admin/SucursalTest; Admin/ActivityLogTest |
| `clientes` | Cliente creado | `cliente.created` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteService::store | AuditDomainCoverageTest; Clientes/RfcGenericoTest |
| `clientes` | Cliente actualizado | `cliente.updated` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteService::update | AuditDomainCoverageTest; Clientes/RfcGenericoTest |
| `clientes` | Cliente eliminado | `cliente.deleted` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteService::destroy | AuditDomainCoverageTest |
| `clientes` | Cliente trasladado de sucursal | `cliente.sucursal.transferred` | U | Cliente | Cambio aplicado | Equipo iniciador / sucursal origen | changed_fields, related, state | Q | Implementado; validar entrega en Agent Note | ClienteService::transferir | ConsultaSucursalTest |
| `clientes` | Lote de enlace o sincronización de identidades | `cliente.identidad.lote` | S; ejecución Artisan | Ejecución en related | Aplicado, sin cambios, con incidencias o fallido | Global, sin equipo ni sucursal | related, state (rango de IDs), result | G | Implementado; evidencia en Agent Note | RellenarIdentidadClientes | Clientes/IdentidadClienteTest |
| `clientes` | Captura o comparación de referencia privada | `cliente.identidad.conciliada` | S; ejecución Artisan | Ejecución en related | Capturada, coincide, con diferencias, referencia incompatible o fallida | Global, sin equipo ni sucursal | related, state (modalidad y UUID de referencia), result | G | Implementado; evidencia en Agent Note | ConciliarIdentidadClientes | Clientes/IdentidadClienteTest |
| `clientes` | Edición que sincroniza una identidad con el expediente intacto | `cliente.identidad.reparada` | U | Cliente, persona en related | Cambio aplicado | R | related, result | Q | Implementado; evidencia en Agent Note | ClienteService::update | Clientes/IdentidadClienteTest |
| `clientes` | Guardar ficha comercial | `prospecto.capturado` | Capturista | Captura | Registrada, vinculada o pendiente | Equipo y sucursal de atención | state, related persona si existe | Q | Implementado | CapturaComercialService::crear | CapturaComercialTest |
| `clientes` | Primera vinculación comercial a otra sucursal | `prospecto.vinculado` | Capturista facultado | Captura | Vinculada | Equipo y sucursal de atención | state, related persona | Q | Implementado | CapturaComercialService::confirmar | CapturaComercialTest |
| `clientes` | Confirmar persona distinta | `prospecto.identidad.distinta` | Capturista facultado | Captura | Registrada | Equipo y sucursal de atención | state, related persona | Q | Implementado | CapturaComercialService::confirmar | CapturaComercialTest |
| `clientes` | Confirmar identidad pendiente | `prospecto.vinculacion.resuelta` | Resolutor facultado | Captura | Vinculada o registrada | Equipo y sucursal de resolución | state, related persona | Q | Implementado | CapturaComercialService::resolver | CapturaComercialTest |
| `clientes` | Guardar constitución y declaración de composición | `cliente.constitucion.actualizada` | U | Cliente PM | Cambio aplicado | R | related ID de constitución | Q | Implementado en 04 | ClienteMoralService::constitucion | ExpedienteMoralTest |
| `clientes` | Incorporar representante o accionista | `cliente.participacion.creada` | U | Cliente PM | Cambio aplicado | R | related ID de participación | Q | Implementado en 04 | ClienteMoralService::participacion | ExpedienteMoralTest |
| `clientes` | Finalizar relación societaria | `cliente.participacion.finalizada` | U | Cliente PM | Cambio aplicado | R | related ID de participación | Q | Implementado en 04 | ClienteMoralService::finalizar | ExpedienteMoralTest |
| `clientes` | Acreditar representación | `cliente.poder.creado` | U | Cliente PM | Cambio aplicado | R | related ID de poder | Q | Implementado en 04 | ClienteMoralService::poder | ExpedienteMoralTest |
| `clientes` | Finalizar poder | `cliente.poder.finalizado` | U | Cliente PM | Cambio aplicado | R | related ID de poder | Q | Implementado en 04 | ClienteMoralService::finalizar | ExpedienteMoralTest |
| `clientes` | Perfil KYC actualizado | `cliente.kyc.updated` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::updateProfile | AuditDomainCoverageTest |
| `clientes` | Referencia de cliente creada | `cliente.referencia.created` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::storeReferencia | AuditDomainCoverageTest |
| `clientes` | Referencia de cliente actualizada | `cliente.referencia.updated` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::updateReferencia | AuditDomainCoverageTest |
| `clientes` | Referencia de cliente eliminada | `cliente.referencia.deleted` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::deleteReferencia | AuditDomainCoverageTest |
| `clientes` | Persona vinculada al expediente | `cliente.vinculo.created` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::storeVinculo | AuditDomainCoverageTest |
| `clientes` | Persona desvinculada del expediente | `cliente.vinculo.deleted` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::deleteVinculo | AuditDomainCoverageTest |
| `clientes` | Garantía creada | `cliente.garantia.created` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::storeGarantia | AuditDomainCoverageTest |
| `clientes` | Garantía actualizada | `cliente.garantia.updated` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::updateGarantia | AuditDomainCoverageTest |
| `clientes` | Garantía eliminada | `cliente.garantia.deleted` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteExpedienteService::deleteGarantia | AuditDomainCoverageTest |
| `documentos` | Primera recepción y aceptación desde el expediente o el checklist | `cliente.documento.received` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteDocumentoService::upload | AuditDomainCoverageTest; SolicitudChecklistDocumentalTest |
| `documentos` | Estado documental actualizado desde el expediente o el checklist | `cliente.documento.status_updated` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteDocumentoService::changeLockedStatus | AuditDomainCoverageTest; SolicitudChecklistDocumentalTest |
| `documentos` | Documento de cliente descargado | `cliente.documento.downloaded` | U | Cliente | Acceso autorizado | R | related | Q | Implementado; validar entrega en Agent Note | ClienteDocumentoController::download | AuditDomainCoverageTest |
| `clientes` | Consentimiento SIC registrado | `cliente.consentimiento_sic.created` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteConsentimientoSicService::store | AuditDomainCoverageTest; Clientes/ClienteConsentimientoSicTest |
| `clientes` | Consentimiento SIC revocado | `cliente.consentimiento_sic.revoked` | U | Cliente | Cambio aplicado | R | changed_fields, related, state, result | Q | Implementado; validar entrega en Agent Note | ClienteConsentimientoSicService::revoke | AuditDomainCoverageTest; Clientes/ClienteConsentimientoSicTest |
| `clientes` | Evidencia de consentimiento SIC descargada | `cliente.consentimiento_sic.evidence_downloaded` | U | Cliente | Acceso autorizado | R | related | Q | Implementado; validar entrega en Agent Note | ClienteConsentimientoSicController::download | AuditDomainCoverageTest; Clientes/ClienteConsentimientoSicTest |
| `circulo-credito` | Consulta SIC FICO Score v2 | `cliente.sic.fico_score_v2.queried` | S/I | Cliente (conciliación) / intento SIC | Cambio aplicado | J | state, result, related; proveedor/producto si aplica | Q | Implementado; validar entrega en Agent Note | SicOperacionService::ejecutar | SicQaTest; ConsultaSucursalTest (lectura) |
| `historial-crediticio` | Resultado SIC visualizado | `cliente.sic.evidence_viewed` | U | Cliente (conciliación) / intento SIC | Cambio aplicado | J | state, result, related; proveedor/producto si aplica | Q | Implementado; validar entrega en Agent Note | HistorialCrediticioController::detalle | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Consulta SIC Fintech Score | `cliente.sic.fintech_score.queried` | S/I | Cliente (conciliación) / intento SIC | Cambio aplicado | J | state, result, related; proveedor/producto si aplica | Q | Implementado; validar entrega en Agent Note | SicOperacionService::ejecutar | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Consulta de reporte de crédito con FICO Score | `cliente.sic.credit_report_fico.queried` | S/I | Cliente (conciliación) / intento SIC | Cambio aplicado | J | state, result, related; proveedor/producto si aplica | Q | Implementado; validar entrega en Agent Note | SicOperacionService::ejecutar | SicQaTest; ConsultaSucursalTest (lectura) |
| `circulo-credito` | Respuesta RCC PM v2 | `cliente.sic.rcc_pm_v2.queried` | S/I | Intento SIC | Éxito o error | J | provider, related, result | Q | Implementado | SicOperacionService::ejecutar | ExpedienteMoralTest |
| `solicitudes` | Aprobar con reporte de revisión anterior | `sic.report_reused` | U | Solicitud | Aprobada | J | related (consulta) | Q | Implementado | SolicitudService | ExpedienteMoralTest |
| `productos-crediticios` | Guardar un borrador de calendario nuevo o con cambios | `calendario_crediticio.draft_saved` | U con gestión de calendario | Versión del calendario | Cambio aplicado | C | changed_fields, result | Q | Implementado | CalendarioCrediticioService::guardar | CalendarioCrediticioTest |
| `productos-crediticios` | Publicar una versión institucional | `calendario_crediticio.published` | Super Admin global | Versión del calendario | Publicación aplicada; reintento idéntico sin duplicar | C | changed_fields, result | Q | Implementado | CalendarioCrediticioService::publicar | CalendarioCrediticioTest |
| `productos-crediticios` | Producto crediticio creado | `producto_crediticio.created` | U / S/I | Producto; versión en ejecución automática | Cambio aplicado | C / J | changed_fields, state, result, related | Q | Implementado; validar entrega en Agent Note | ProductoVersionService::crear | ProductosCrediticiosTest; VersionMotorCreditoTest |
| `productos-crediticios` | Producto crediticio actualizado | `producto_crediticio.updated` | U / S/I | Producto; versión en ejecución automática | Cambio aplicado | C / J | changed_fields, state, result, related | Q | Implementado; validar entrega en Agent Note | ProductoVersionService::actualizar | ProductosCrediticiosTest; VersionMotorCreditoTest |
| `productos-crediticios` | Producto crediticio versionado | `producto_crediticio.versioned` | U / S/I | Producto; versión en ejecución automática | Cambio aplicado | C / J | changed_fields, state, result, related | Q | Implementado; validar entrega en Agent Note | ProductoVersionService::nuevaVersion | ProductosCrediticiosTest; VersionMotorCreditoTest; ProductoDiasGraciaTest |
| `productos-crediticios` | Versión de producto activada | `producto_crediticio.activated` | U / S/I | Producto; versión en ejecución automática | Activa | C / J | changed_fields, state, result, related | Q | Implementado; validar entrega en Agent Note | ProductoVersionService::activar / activarProgramadas | ProductosCrediticiosTest; VersionMotorCreditoTest |
| `productos-crediticios` | Versión de producto retirada | `producto_crediticio.retired` | U / S/I | Producto; versión en ejecución automática | Retirada | C / J | changed_fields, state, result, related | Q | Implementado; validar entrega en Agent Note | ProductoVersionService::retirar / retirarActivaAnterior | ProductosCrediticiosTest; VersionMotorCreditoTest |
| `plantillas-documentos` | Plantilla documental creada | `documento_plantilla.created` | U | Plantilla | Cambio aplicado | C | result, related | Q | Implementado; validar entrega en Agent Note | DocumentoPlantillaVersionService::create | Documentos/DocumentoPlantillaTest |
| `plantillas-documentos` | Imagen documental incorporada | `documento_recurso.created` | U | —; UUID en related | Cambio aplicado | C | result, related | Q | Implementado; validar entrega en Agent Note | DocumentoRecursoService::upload | Documentos/DocumentoEditorTest |
| `plantillas-documentos` | Borrador de plantilla actualizado | `documento_plantilla.updated` | U | Plantilla | Cambio aplicado | C | result, related | Q | Implementado; validar entrega en Agent Note | DocumentoPlantillaVersionService::update | Documentos/DocumentoPlantillaTest |
| `plantillas-documentos` | Plantilla documental versionada | `documento_plantilla.versioned` | U | Plantilla | Cambio aplicado | C | result, related | Q | Implementado; validar entrega en Agent Note | DocumentoPlantillaVersionService::duplicate | Documentos/DocumentoPlantillaTest |
| `plantillas-documentos` | Versión de plantilla activada | `documento_plantilla.activated` | U | Plantilla | Cambio aplicado | C | result, related | Q | Implementado; validar entrega en Agent Note | DocumentoPlantillaVersionService::activate | Documentos/DocumentoPlantillaTest |
| `plantillas-documentos` | Versión de plantilla retirada | `documento_plantilla.retired` | U | Plantilla | Cambio aplicado | C | result, related | Q | Implementado; validar entrega en Agent Note | DocumentoPlantillaVersionService::activate / retire | Documentos/DocumentoPlantillaTest |
| `documentos` | Generación de documento solicitada | `documento.generacion.requested` | U | Cliente; UUID del documento en related | Solicitado | J | related, state | Q | Implementado; validar entrega en Agent Note | SolicitudPaqueteService::registrar; DocumentoGeneracionService::request | Documentos/DocumentoPlantillaTest; SolicitudesTest (paquete) |
| `documentos` | Documento generado | `documento.generated` | S/I | Cliente; UUID del documento en related | Generado | J | related, state | Q | Implementado; validar entrega en Agent Note | GenerarDocumentoPdf::handle | Documentos/DocumentoPlantillaTest; SolicitudesTest (paquete) |
| `documentos` | Generación de documento fallida | `documento.generacion.failed` | S/I | Cliente; UUID del documento en related | Fallido | J | related, state | Q | Implementado; validar entrega en Agent Note | GenerarDocumentoPdf::failed | Documentos/DocumentoPlantillaTest; SolicitudesTest (paquete) |
| `cotizaciones` | Guardar revisión de oferta PF | `propuesta.prepared` | U | Propuesta | Preparada una vez por clave, con rollback conjunto | R | related si hay revisión previa | Q | Incremento 10. Vista previa y consulta sin eventos por ser lecturas sin documentos. Se conservan eventos de creación y herencia de política | PropuestaService::preparar | CotizacionesTest |
| `cotizaciones` | Autorizar revisión | `oferta.authorized` | U | Oferta | Confirmado | R | Sin metadatos | Q | QA, incremento 11 | OfertaService::ejecutar | CotizacionesTest |
| `cotizaciones` | Emitir OFE | `oferta.issued` | U | Cotización OFE | Confirmado | R | related, state, product, result | Q | QA, incremento 11 | CotizacionService::emitir | CotizacionesTest |
| `cotizaciones` | Vincular solicitud | `oferta.linked` | U | Oferta | Confirmado | R | related | Q | QA, incremento 11 | OfertaService::vincular | CotizacionesTest |
| `cotizaciones` | Aceptar y ejercer | `oferta.exercised` | U | Oferta | Confirmado | R | Sin metadatos | Q | QA, incremento 11 | OfertaService::ejercer | CotizacionesTest |
| `cotizaciones` | Sustituir oferta | `oferta.replaced` | U | Oferta anterior | Confirmado | R | related | Q | QA, incremento 11 | OfertaService::vincular | CotizacionesTest |
| `cotizaciones` | Cerrar al cancelar o rechazar | `oferta.closed` | U | Oferta | Confirmado | R | Sin metadatos | Q | QA, incremento 11 | SolicitudService::resolver | CotizacionesTest |
| `productos-crediticios` | Suspender | `oferta.suspended` | U | Producto o versión | Confirmado | Equipo institucional | related | Q | QA, incremento 11 | OfertaService::suspension | CotizacionesTest |
| `productos-crediticios` | Reanudar | `oferta.resumed` | U | Producto o versión | Confirmado | Equipo institucional | related | Q | QA, incremento 11 | OfertaService::suspension | CotizacionesTest |
| `cotizaciones` | Cotización informativa emitida | `cotizacion.issued` | U | Cotización; UUID de `documento_generado` en related | Emitida una vez (idempotente por `clave_creacion`) | R | related, state, product, result | Q | Implementado en 08; integración y QA por SHA en Agent Note | CotizacionService::emitir | CotizacionesTest |
| `cotizaciones` | PDF original de cotización generado | `cotizacion.pdf_generated` | S/I | Cotización; UUID de `documento_generado` en related (iniciador conservado en `documentos_generados.creado_por`) | Generado una vez (nunca sobrescribe `archivo_hash`) | J (`inheritActorContext: false`) | related, state, result | Q | Implementado en 08; integración y QA por SHA en Agent Note | GenerarDocumentoPdf::handle | CotizacionesTest |
| `cotizaciones` | Generación de PDF de cotización fallida | `cotizacion.pdf_failed` | S/I | Cotización; UUID de `documento_generado` en related | Fallido o bloqueado por empresa/datos documentales (conserva folio y snapshot) | J (`inheritActorContext: false`) | related, state, result | Q | Implementado en 08; integración y QA por SHA en Agent Note | GenerarDocumentoPdf::handle; GenerarDocumentoPdf::failed | CotizacionesTest |
| `cotizaciones` | Reintento de PDF de cotización solicitado | `cotizacion.pdf_retried` | U | Cotización; UUID de `documento_generado` en related | Encolado nuevamente solo desde estado fallido sin original | R | related, state, result | Q | Implementado en 08; integración y QA por SHA en Agent Note | CotizacionService::reintentar | CotizacionesTest |
| `cotizaciones` | PDF original de cotización visualizado | `cotizacion.pdf_viewed` | U | Cotización; UUID de `documento_generado` en related | Acceso autorizado (integridad SHA-256 verificada) | J (`inheritActorContext: false`) | related, result | Q | Implementado en 08; integración y QA por SHA en Agent Note | CotizacionController::viewPdf; DocumentoGeneradoController::view | CotizacionesTest |
| `cotizaciones` | PDF original de cotización descargado | `cotizacion.pdf_downloaded` | U | Cotización; UUID de `documento_generado` en related | Acceso autorizado (integridad SHA-256 verificada) | J (`inheritActorContext: false`) | related, result | Q | Implementado en 08; integración y QA por SHA en Agent Note | CotizacionController::downloadPdf; DocumentoGeneradoController::download | CotizacionesTest |
| `documentos` | Documento visualizado | `documento.viewed` | U | Cliente; UUID del documento en related | Acceso autorizado | J | related | Q | Implementado; validar entrega en Agent Note | DocumentoGeneradoController::view; SolicitudFirmaController::file | Documentos/DocumentoPlantillaTest; SolicitudesTest (paquete) |
| `documentos` | Documento descargado | `documento.downloaded` | U | Cliente; UUID del documento en related | Acceso autorizado | J | related | Q | Implementado; validar entrega en Agent Note | DocumentoGeneradoController::download; SolicitudFirmaController::file | Documentos/DocumentoPlantillaTest; SolicitudesTest (paquete) |
| `documentos` | Documento de cliente visualizado desde el expediente o el checklist | `cliente.documento.viewed` | U | Cliente | Acceso autorizado | R | related | Q | Implementado; validar entrega en Agent Note | ClienteDocumentoController::view | AuditDomainCoverageTest; SolicitudChecklistDocumentalTest |
| `clientes` | Evidencia SIC visualizada | `cliente.consentimiento_sic.evidence_viewed` | U | Cliente | Acceso autorizado | R | related | Q | Implementado; validar entrega en Agent Note | ClienteConsentimientoSicController::view | AuditDomainCoverageTest; Clientes/ClienteConsentimientoSicTest |


## Acciones sin evento adicional

Claridad del recorrido tras QA (30/11/2026): explicar la devolución antes de editar,
simplificar Evaluación, consultar el resumen autorizado de reglas del producto y
ajustar superficies del expediente no agregan operaciones de negocio ni eventos.
El ajuste posterior del 01/12 cambia el `title` nativo de Editar solicitud por
Tooltip de PrimeVue; conserva botón deshabilitado, permisos y explicación visible,
sin añadir acciones auditables.
Se conservan los emisores de documentos, dictámenes y políticas de esta matriz.
`OriginacionPoliticaProductoTest` comprueba consulta por lector sin actividad nueva;
`SolicitudChecklistDocumentalTest` cubre recepción, validación y actor originales.
El diagnóstico de fecha documental fue una lectura de estado, sin corrección de
datos ni cambios de regla. [Evidencia y alcance](../agent-notes/qa-recorrido-usabilidad.md).

El cierre de revisión de la PR #113 refresca permisos y evidencia al paginar,
conserva la página en redirecciones y serializa la vigencia como fecha civil.
Son consultas sin nuevas acciones auditables: `SolicitudChecklistDocumentalTest`
comprueba ausencia de actividad y de escrituras documentales en las recargas,
incluidas sustitución, devolución y retirada del permiso. Las operaciones que
originan esos cambios conservan sus emisores existentes.

La corrección del vencimiento al sustituir documentos (01/12/2026) normaliza la
fecha de entrada, sin agregar una acción de negocio ni otro evento. La recepción
conserva `cliente.documento.received` dentro de la misma transacción que la nueva
versión y el retiro de la anterior. `SolicitudChecklistDocumentalTest` comprueba
actor, cliente, un único evento y ausencia de fecha/nombre de archivo en sus
metadatos desde ambas rutas; `Clientes/ClienteDocumentoTest` verifica que una
fecha inválida no escribe datos, archivos ni actividad.

Punto 4 autorizado el mismo día: el checklist abre el expediente completo con el
documento destacado; vigencias, alineación y orientación de revisión son de
presentación. Abrir el expediente no abre el archivo ni genera actividad de
archivo. Ver/descargar, recibir y revisar conservan sus eventos y emisores
existentes, sin duplicarlos. `SolicitudChecklistDocumentalTest` comprueba que la
navegación no emite lecturas de archivo y mantiene la evidencia de recepción y
revisión con su actor; concurrencia y revisiones archivadas siguen protegidas.

Entrega 7 del expediente de clientes: los cambios de tema, foco, distribución y
etiquetas de estado son de presentación. Estas interacciones no generan actividad.
El guardado de perfil, la recepción y revisión de documentos, el acceso al visor
y el registro, acceso a evidencia y revocación de consentimientos corresponden
a los emisores existentes de la matriz. La regresión se cubre con
`AuditDomainCoverageTest`, `SolicitudChecklistDocumentalTest` y
`ClienteConsentimientoSicTest`.


RFC genéricos en Clientes (10/11/2026): se conservan `cliente.created` y
`cliente.updated`; el aviso derivado no es una acción auditable. La regresión
comprueba alta, corrección, idempotencia y contexto sin RFC/CURP en metadatos.

Bullet mantiene los emisores reales de Productos, Solicitudes, Documentos,
firmas y Créditos de la matriz anterior. La habilitación del ciclo no añade un
evento por seleccionar política/base, resolver capacidades, calcular ni consultar.
BulletCondicionesTest verifica creación/copia/edición, activación/programación,
uso y consulta sin escrituras; los rechazos de combinaciones no crean actividad.
BulletPagosTest y las unitarias conservan cobertura sintética de obligaciones,
mora, anticipos y reversos.

BulletCicloQaTest origina productos y contratos mediante los servicios reales:
condiciones, tabla, firma, desembolso, anticipo y liquidación/reapertura. Comprueba
actor, sujeto, equipo/sucursal y emisión única de pago/reverso ante reintentos,
sin referencias, motivos reservados, importes ni condiciones en actividad.
Concurrency/bullet.php añade carreras multiconexión en MariaDB aislada para
desembolsos, pagos, anticipos/liquidación y reversos: la operación perdedora
revierte sus escrituras y sus eventos; un reintento no duplica auditoría.
E2E/bullet-ciclo.spec.js recorre ambas políticas con PDF real. La ejecución
aprobada y su commit se acreditan en la Agent Note; una prueba declarada no
demuestra por sí sola ejecución ni despliegue.

| Superficie | Decisión y justificación | Evidencia |
| --- | --- | --- |
| `dashboard`, `admin` y bandejas | Consulta, navegación, filtros, búsqueda y paginación no mutan negocio ni generan actividad adicional. | ConsultaSucursalTest, Admin/ActivityLogTest, SelectedTeamManagementTest |
| Sidebar | Expandir/contraer solo modifica presentación en memoria del navegador. No cambia recursos, permisos ni evidencia reservada; no requiere ActivityEvent ni emisión mediante ActivityLogService. La navegación conserva los eventos propios de sus destinos. | AppMenuItem.test.js; E2E/sidebar.spec.js; [Agent Note](../agent-notes/sidebar-desplegables.md) |
| `activity-log` listado | Se conserva lectura sin evento; el CSV sí registra generación. | AuditCoverageTest, Admin/ActivityLogTest, E2E auditoria-actividad |
| Productos, plantillas, políticas, catálogos y simulación | Consulta histórica y cálculo puro, incluso con condiciones efectivas, no añaden eventos. No hay uso persistido, oferta, obligación ni proyección financiera. Evidencia en ProductosCrediticiosTest. Previews sintéticos no crean evidencia de negocio. | ConsultaProductosTest, ConsultaPlantillasTest, ConsultaPoliticasTest, CapacidadesCreditoTest |
| Cotizaciones: bandeja, consulta histórica, vista previa y búsqueda de personas | Listar/filtrar cotizaciones, recuperar por folio, consultar `Show.vue`, sondear `/estado`, calcular vista previa (`/cotizaciones/simular`) y buscar personas confirmadas (`/cotizaciones/personas`) son lecturas puras sin escritura ni acceso a bytes del PDF; no emiten actividad adicional. Los accesos al archivo privado sí auditan `cotizacion.pdf_viewed` / `cotizacion.pdf_downloaded`, y los bloqueos por estatus de empresa reutilizan `empresa.operacion_bloqueada`. | CotizacionesTest, E2E/cotizaciones.spec.js |
| Perfiles e instrucciones de política (Entrega 4) | Elegir «Individual · revisión manual» o «Dual · SIC integrado» solo prepara el formulario en el navegador y no persiste nada; el campo opcional «Instrucciones de evaluación» forma parte de las condiciones de la política creada. Ninguno es una acción nueva: el alta ya emite `politica_created` o `politica_inherited` y el texto no se copia a la actividad. | OriginacionPoliticaProductoTest, PoliticaOriginacion.test.js |
| Recorrido de la solicitud (Entrega 5) | El encabezado se deriva en lectura de estados y evidencias existentes; preseleccionar la revisión SIC, abrir una pestaña del expediente o enfocar una sección no persiste nada. Cada destino conserva sus eventos (`solicitud.*`, documentos, `sic.requested`, `credito.disbursed`). | SolicitudRecorridoTest (consultar no crea actividad), SolicitudRecorrido.test.js, E2E recorrido-solicitud |
| Resumen y detalle del reporte SIC almacenado (Entrega 8) | La lectura de `consultas-sic.show` conserva su evento existente `cliente.sic.evidence_viewed` (`SicEvidenceViewed`) con procedencia y sin payloads. Alternar entre modelos de score, abrir tarjetas de cuentas/domicilios/consultas, filtrar por moneda, paginar y volver al resumen operan en memoria sobre el resultado ya almacenado y no persisten ni emiten nuevas consultas al proveedor; el enlace contextual hacia y desde la solicitud es lectura pura. | SicResumenDetalleTest, SicEscalaScoreTest, HistorialCrediticio/Show.test.js, E2E sic-resumen-detalle |
| Biblioteca de imágenes | Consultar recursos de configuración no equivale a acceder a evidencia privada de clientes; el alta tiene su evento. | Documentos/DocumentoEditorTest |
| Autorregistro y eliminación física de cuenta | Deshabilitados en Fortify/Jetstream; no se habilitan para instrumentar auditoría. | AuditCoverageTest, RegistrationTest, DeleteAccountTest |
| Métodos de permisos sin ruta | createPermission/assignPermission del controlador no están expuestos; no crear rutas nuevas. Las rutas CRUD y comandos operativos sí se auditan. | routes/web.php, AuditCoverageTest, RoleManagementTest |
| Seeders y mantenimiento técnico | Los catálogos/fixtures no acreditan acciones de usuarios. Cache, compilación, migraciones, importación pública SAT/Sepomex y cifrado de SIC histórico son mantenimiento; no producir actividad de negocio por cada fila. E2E usa únicamente fixtures sintéticas en BD aislada. | Seeders, pruebas Console, SicSafetyTest |
| Laboratorio SIC | sic:probar-sandbox usa casos sintéticos, no clientes ni evidencia operativa; no sustituye el flujo SIC auditable. No se ejecuta al validar esta entrega. | SicQaTest, SicSafetyTest |
| Folios/programador | folios:completar audita asignaciones efectivas; productos:activar-versiones y sic:marcar-inciertas auditan transiciones efectivas, sin un evento duplicado por invocación. | FoliosTest, ProductosCrediticiosTest, SicQaTest, Concurrency/auditoria.php |
| Retención, resguardo, integridad y alertas | Seguimiento separado aprobado. No cambiar plazos, habilitar limpieza automática ni acreditar políticas inexistentes. | Plan integral de Notion |

## Consulta, históricos y exportación

Se conserva [ADR 0031](../explanation/adr-0031-consulta-actividad-equipo-sucursal.md):
equipo autorizado, sucursal como filtro e históricos de sucursales no asignadas o
inactivas. Consultar/exportar no cambia preferencias. Los intentos anónimos sin
equipo permanecen fuera de las consultas de equipos. Se conserva la sanitización
CSV de valores interpretables como fórmulas.

El CSV se genera por completo en un stream temporal antes de persistir
`activity_log.exported` y preparar la respuesta. No incluye su propio evento ni
registra filas, búsqueda o filtros sensibles en metadatos. `generated` acredita
archivo generado; no recepción ni descarga efectiva por el usuario.

Los registros cuyo event es null se muestran como `legacy.unclassified` (**Sin
clasificar (histórico)**). Se conservan códigos desconocidos; no reclasificar,
reescribir ni completar contexto antiguo por inferencia.

## Automatismos, esquema y despliegue

La migración `2026_11_05_000000` añade `programada_por`, `programada_team_id` y
`programada_sucursal_id` a `producto_versiones`. Son nullable y conservan IDs sin
borrado en cascada. Históricos quedan desconocidos. Programar captura contexto;
el worker revalida estado y fecha bajo bloqueo del producto y versión, y registra
activación/retiro en la misma transacción. La fecha se interpreta en zona empresarial.

PDF comparte transacción en solicitud/evento, generación/evento y fallo/evento.
El presupuesto compartido de medición y renderizado conserva esos emisores,
reintentos y resultados; no introduce otra acción auditable. El preflight PDF
solo genera bytes sintéticos y no crea documentos de dominio. Evidencia:
`Documentos/DocumentoRendererIntegrationTest` y `tests/E2E/support/pdf.php`.
El archivo privado se escribe antes de confirmar el resultado en BD; un fallo no
se anuncia como generación completada. Se preserva la política de no regenerar
originales contractuales con huella existente. La eliminación de evidencias de un
cliente se pospone hasta confirmar su eliminación; rollback conserva sus archivos.
SIC registra estados y resultados sin copiar payloads ni excepciones del proveedor.

Aplicar la migración antes de reanudar workers/programador de la nueva versión,
con el procedimiento de despliegue y entorno confirmado. No requiere seeder ni
variables nuevas. Las pruebas usan SQLite en memoria y MariaDB aislada; E2E usa
su base dedicada y proveedores simulados. No habilita SIC productivo ni operaciones
con dinero real. Véase [ADR 0037](../explanation/adr-0037-cobertura-tecnica-auditoria.md).

## Mantener la cobertura

### Inventario técnico SMS — I0, 25/11/2026

`InventariarSms` y `SmsMigrationInventory::collect` solo leen agregados de
conexiones, salidas, callbacks y almacenamiento de colas. No consultan contenido
documental ni descifran credenciales, ejecutan envíos o cambian estado de negocio.
No requieren un evento nuevo ni agregan filas por observación; los emisores de
comunicaciones anteriores permanecen vigentes. Acceso técnico CLI, sin sujeto,
actor funcional ni permisos web nuevos. `SmsMigrationInventoryTest` comprueba
ausencia de nuevas actividades y escrituras, privacidad, repetición y cero HTTP.

La compatibilidad del reinicio QA clasifica las siete tablas de comunicaciones
sin añadir otra acción de mantenimiento: conserva el registro existente en
`development_data_resets` y sus conteos. El reinicio exige sus barreras previas y
no contacta proveedores; `ResetDevelopmentDataMinimalTest` comprueba limpieza del
ciclo y comunicaciones con claves foráneas habilitadas. No se audita el contenido
de conexiones, mensajes o consentimientos eliminados.

Toda nueva acción debe añadir/ajustar emisor y prueba en la misma entrega y actualizar
esta matriz. Cubrir permisos, actor/sujeto, contexto original, resultado, privacidad,
rechazos y rollback; añadir reintento/concurrencia cuando corresponda. Los cálculos
puros del core conservan sus eventos de producto/crédito existentes y no generan
actividad por cada estrategia o proyección. La trazabilidad técnica no acredita
por sí sola conformidad legal.

## Escenarios SIC QA

La presentación de actividad muestra nombres y distingue ejecución automática del
usuario iniciador. No modifica eventos persistidos ni agrega una acción de negocio;
se conserva `SicEvidenceViewed` al leer el detalle. Regresión de exposición mínima
(solo nombre) en `SicActividadPresentacionTest`.

La modalidad por escenario conserva los emisores y eventos SIC de la matriz. `provider` distingue `cdc_sandbox` y `simulacion_interna`; el intento referenciado conserva escenario y evidencia cifrada. No se agrega un evento por elegir un control del formulario ni se duplican finalizaciones. Actor/iniciador y contexto originales siguen vigentes. Evidencia: SicEscenariosQaTest y SicQaTest. Las simulaciones internas no representan comunicaciones con CDC.

## Captura histórica QA — ADR 0045

El inicio se conserva en el evento existente credito.disbursed con state captura_historica_pendiente; no duplicar el desembolso con otro evento de inicio. La activación histórica conserva el evento existente de activación y producto como sujeto y versión en related. Fechas efectivas y referencias se consultan en evidencia protegida, sin ampliar la lista de metadatos permitidos. Consultas/cotizaciones no requieren eventos nuevos. Reintento y fallo de auditoría se prueban con persistencia real.

### SMS I1: alcance de auditoría

Configuración LabsMobile, comprobación técnica y transiciones reutilizan los eventos
de comunicaciones existentes; no se duplica un evento por cambiar de proveedor.
Proveedor/correlación quedan en la salida de dominio. `communication.test_sent`
con `state=connection_check` describe consulta técnica, sin afirmar un SMS enviado.
La limpieza utiliza el evento específico anterior, cancelaciones y desactivación
de reglas, dentro de la misma transacción. Su diagnóstico no emite actividad.
El inventario I0 sigue siendo consulta y no requiere eventos nuevos. La UI de
presencia tampoco añade una acción auditable. No se persisten secretos, teléfono,
texto, payloads de job ni respuestas crudas. El seguimiento autenticado SMS queda
para I2; solo Meta emite actualización por webhook en I1.

La configuración del canal de correo (nombre visible opcional `from_name`,
correo de respuestas opcional `reply_to` y aprobación) reutiliza
`communication.channel_configured` sin añadir códigos nuevos al enum; registra
solo `state`, `provider` y nombres de columnas modificadas (`changed_fields`),
omite registros duplicados cuando no hay cambios efectivos y nunca persiste
valores de `from_name`, `reply_to`, `MAIL_FROM_ADDRESS` ni secretos.

### Seguimiento interno SMS I2

Reutiliza `CommunicationDeliveryStatusUpdated`; no necesita código adicional.
Acuse, aplicación, salida y actividad comparten transacción. El actor es sistema,
con contexto original e `inheritActorContext: false`. Solo avances efectivos
emiten actividad; duplicados y desorden sin avance conservan evidencia sin
actividad adicional. No hay evento de recepción externa porque no existe entrada
pública autenticada. El [contrato](seguimiento-sms.md) y las pruebas cubren datos
permitidos, cambios de preferencias, ausencia de teléfono/texto/secretos y rollback.

## Notificaciones globales I3

El módulo `plantillas-notificaciones` incorpora cinco eventos de gestión en la
matriz anterior; leer catálogo/versiones y previsualizar texto/HTML (incluidas las previsualizaciones de `Pruebas` vía `POST /comunicaciones/prueba/previsualizar` y de `Correos del sistema` vía `GET /comunicaciones/notificaciones/sistema/{key}/previsualizar`, ambas con datos sintéticos sin mutaciones ni acceso a clientes/usuarios reales) no son lecturas
expresamente auditables y no crean actividad adicional. La gestión usa actor y
contexto capturados, sujeto plantilla global y versión por `related`.
Las cancelaciones derivadas reutilizan `communication.delivery_cancelled` con
contexto original de cada salida y el operador iniciador cuando corresponde.
Los snapshots cifrados permanecen en dominio, nunca en metadatos.
Estado, versión, cancelaciones y actividad se confirman o revierten juntos.
Pruebas: NotificationTemplateTest y DocumentoEditorTest; no acredita integración
ni cumplimiento legal. No se modifica la auditoría de correo, Meta o PDF.

## Cierre conjunto I4

La revisión acumulada incluye #91 y #93–#96 contra `ecb9d4a`, con el antecedente
original `bfa0b87..ecb9d4a`. I4 mantiene los emisores de la matriz: serializar
crédito/cliente antes del intento, corregir los límites horarios, coordinar
lecturas de campana y resolver el estado efectivo de consentimiento no incorpora
acciones de negocio nuevas. Consultar vigencia no revoca ni concede autorización
y no necesita actividad adicional. Rollback/reinstalación de esquema y CI tampoco
generan eventos de negocio nuevos.

El harness `tests/Concurrency/comunicaciones.php` comprueba una sola transición
`communication.delivery_sending` para el cupo diario compartido de dos créditos
y canales, además de cancelar sin intento después de un reverso confirmado.
También cruza preparación/envío, preservando una salida por evento/canal sin
deadlock ni emisiones adicionales por disputar un bloqueo.
`CommunicationManagementTest` comprueba que calcular `effective_status` no emite
actividad ni devuelve contacto/hash/evidencia. La campana conserva la única
emisión backend de `operator_notification.read`; su cola frontend no crea otro
evento. Se mantienen las regresiones de rollback, actor/contexto originales y
privacidad de las suites I0–I3. Evidencia final por SHA en la Agent Note.

La previsualización, consulta y apertura de grupos del Menubar no generan eventos adicionales: no persisten configuración ni ejecutan destinos. Abrir «Solicitudes del cliente» (`clientes.solicitudes.index`) es una consulta filtrada sin mutación y tampoco genera eventos; la migración que instala ese acceso es un ajuste del sistema sin actor, como la de los accesos de cliente de 2026-09-26. La retirada de activaciones, incluida «Quitar de esta pantalla» desde la barra, usa el evento de actualización existente (`changed_fields: ["modules"]`, sin pantallas ni etiquetas); elegir un grupo se rechaza con el motivo (su visibilidad depende de sus descendientes) sin mutar ni auditar. Véase [el contrato del Menubar](../menubar-items.md).

El ajuste visual y la confirmación de descarte no ejecutan operaciones de negocio
ni persisten datos; no generan actividad adicional. Una navegación aceptada conserva
los eventos de lectura o gestión que correspondan al destino.

## Integración de main y Comunicaciones — 27/11/2026

La integración reúne los eventos y emisores de calendario, menú, pagos y
Comunicaciones; no crea acciones auditables nuevas. Los cambios de catálogo,
renumeración ADR y guardas de captura no persisten operaciones de negocio ni
duplican actividad. Pagos, reversos, proyecciones y candidatos conservan su
transacción y contexto original. `ComunicacionesIntegracionMainTest` cubre
cancelación tras cambiar equipo y rollback completo al fallar su auditoría;
se conservan las regresiones de identidad, privacidad y concurrencia de I0–I4.
El resolvedor contextual clasifica también ambos destinos nuevos con sus permisos
independientes de lectura. Su regresión verifica el menú renderizado y su
desaparición al cambiar a un equipo sin permisos, sin exigir gestión.
La corrección del desafío de verificación Meta no añade una acción auditable:
es una comprobación técnica GET sin persistencia; token y desafío no se registran.
`CommunicationWebhookTest` cubre nombres normalizados/originales, rechazo del
token incorrecto y ausencia de actividad/acuses. POST firmado mantiene sus eventos.
El estado de revisión, PR y CI por SHA está en la Agent Note.

## Base extensible de Comunicaciones (Entrega 2) — 15/12/2026

La refactorización hacia `ChannelRegistry` + `ChannelDriver` (`EmailChannelDriver`,
`LabsMobileSmsChannelDriver` y `MetaWhatsAppChannelDriver`), `CommunicationEventCatalog`
y las cuatro finalidades tipadas de consentimiento (`CommunicationConsentPurpose`:
`operational`, `preventive`, `security`, `service_updates`) no introduce eventos de
auditoría nuevos ni nuevas acciones de negocio mutables:

- Las pruebas de conexión (`communication.test_sent`) conservan el mismo evento, actor,
  sujeto (`CommunicationChannel`), contexto (`team_id`/`sucursal_id`, `inheritActorContext: false`)
  y metadatos (`state: connection_check`, `result`), ahora delegando el contacto HTTP al driver.
- El registro y revocación de cualquiera de las cuatro finalidades reutilizan
  `communication.consent_granted` y `communication.consent_revoked`; cuando una finalidad
  aún no tiene eventos registrados en el catálogo (`security`, `service_updates`), revocar
  persiste y audita `communication.consent_revoked` sin cancelar entregas de otras finalidades.
- Las nuevas variables de plantillas por `(evento, canal)` (`{fecha_pago}`, `{folio_credito}`
  y `{monto}` restringido a Correo en eventos transaccionales) nunca se registran en
  `activity_log`; los metadatos mantienen la lista blanca sin montos, folios, correos ni texto.
- Evidencia de pruebas: `CommunicationExtensibleBaseTest` y suites existentes de Comunicaciones.

## Eventos de crédito (`credit_disbursed`/`credit_settled`) y UX multicanal de Reglas (Entrega 3) — 16/12/2026

La incorporación de `credit_disbursed` y `credit_settled` y el rediseño agrupado de Reglas
(`RulePanel.vue`) junto con la alternancia `Editor | Vista previa` en Plantillas no agregan
nuevos códigos a `ActivityEvent`:

- `DesembolsoService::registrar()` (cuando no es captura histórica pendiente) y
  `PagoService::registrar()` (cuando `estado_operativo === 'liquidado'` con historia completa)
  emiten `communication.event_prepared` vía `CommunicationEventService::creditDisbursed()` /
  `creditSettled()` dentro de la misma transacción y bajo bloqueo de crédito, con actor sistema
  (`causer_id = null`), `team_id`/`sucursal_id` estables del crédito (`inheritActorContext: false`)
  y únicamente `related: {type: credito, id}` + `state`. Un fallo de auditoría o de
  `ProyeccionCreditoService` revierte toda la operación.
- `PagoService::reversar()` cancela tanto `payment:{id}` (`payment_reversed`) como `settlement:{id}`
  (`settlement_reversed`) mediante `CommunicationEventService::paymentReversed()` y audita
  `communication.event_cancelled` en la misma transacción; las salidas ya encoladas se cancelan
  al revalidar bajo el bloqueo I4 (`communication.delivery_cancelled`).
- La revocación de consentimiento `operational` cancela pendientes de `payment_received`,
  `credit_disbursed` y `credit_settled` vía `CommunicationEventCatalog`, sin tocar `upcoming_due`.
- La habilitación uniforme de `{monto}` en Correo, SMS y WhatsApp para eventos transaccionales
  (`payment_received`, `credit_disbursed`, `credit_settled`) conserva intacta la lista blanca de
  auditoría: `activity_log` nunca registra montos, folios, contactos ni contenido renderizado.
- La vista agrupada por Evento de `RulePanel.vue` y las pestañas `Editor | Vista previa` en
  `Notifications.vue` / WhatsApp reutilizan `communication.rule_configured` sin añadir mutaciones
  en consulta ni eventos de lectura adicionales.
- Evidencia de pruebas: `CommunicationCreditEventsTest`, `CommunicationExtensibleBaseTest`,
  `CreditoPagosTest`, `CommunicationReadinessTest` y `tests/Concurrency/comunicaciones.php`.

## Continuidad financiera del 09

Se mantienen las filas de solicitudes, generación, firma, desembolso y pagos con sus permisos, resultados y contexto. Seleccionar opcionales se guarda junto con el alta o actualización del borrador en SolicitudService (ApplicationCreated y ApplicationUpdated). La revisión y la resolución identifican la evidencia protegida. El evento de desembolso referencia el crédito y los de pago su operación. No se registran precios ni fotografías en metadatos. Consultar la comparación y calcular el aviso no generan actividad adicional. Evidencia en SolicitudesTest, BulletCicloQaTest y AuditDomainCoverageTest.

## Incremento 12 · Crédito PM y respaldos PF/PM

Se mantienen los emisores y permisos de consulta de los eventos de política, cotización, participantes, solicitud, contrato y crédito. Las confirmaciones son parte de la transición y no generan un registro duplicado. Contexto del actor y sucursal de operación. Solo identificadores, resultado y estado en actividad. Evidencia protegida en el dominio.

| Acción y código existente | Actor, sujeto y resultado | Emisor y prueba |
| --- | --- | --- |
| Política creada o heredada, originacion.politica_created / politica_inherited | Gestor y producto, nueva versión | OriginacionPoliticaService, ParticipantesTest |
| Confirmar representación y atender respaldos, solicitud.submitted | Operador y solicitud, revisión enviada | SolicitudService, ExpedienteMoralTest |
| Pedir respaldos o corrección libre, solicitud.returned | Revisor y solicitud devuelta, responsable en resolución | SolicitudService, ParticipantesTest |
| Evaluar y aprobar, solicitud.assessment_recorded y solicitud.approved | Evaluación, Cumplimiento y aprobador sobre la solicitud | SolicitudService, ExpedienteMoralTest |
| Recibir y comprobar copia, solicitud.signature_received y solicitud.signature_reviewed | Receptor y revisor, solicitud y referencia de copia | SolicitudFirmaService, ExpedienteMoralTest |
| Desembolsar, credito.disbursed | Operador, solicitud y crédito registrado | DesembolsoService, ExpedienteMoralTest |

Se conservan las restricciones de consulta de dictámenes y documentos. Abrir las opciones o consultar los pendientes no genera acciones nuevas. No trasladar facultades, motivos, nombres ni documentos al registro técnico.
