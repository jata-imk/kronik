# Eventos candidatos de comunicación

La [nota de requisitos](comunicaciones-por-canales-envios-y-seguimiento.md) permanece como copia literal. Este contrato describe los eventos de negocio; el [controlador de canales](canales-comunicacion.md) es una capa separada.

## Catálogo tipado y eventos de negocio

`App\Enums\CommunicationEventType` y `App\Services\Communications\CommunicationEventCatalog` son la fuente única de verdad en backend para los eventos de negocio (clave, etiqueta no técnica, finalidad de consentimiento, soporte de `lead_days`, variables permitidas uniformes por evento en todos los canales con consumo aproximado, resolución de datos desde evidencia original y verificación de vigencia), alimentando tanto validación PHP como las props de Inertia (ver [ADR 0058](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md)).

| Evento | Finalidad | Anticipación (`lead_days`) | Llave única (`event_key`) | Variables permitidas (Correo, SMS y WhatsApp) |
| --- | --- | --- | --- | --- |
| `payment_received` (Pago recibido) | `operational` | No | `payment:{pago_id}` | `{nombre}`, `{fecha_pago}`, `{folio_credito}`, `{monto}` |
| `upcoming_due` (Próximo vencimiento) | `preventive` | Sí (1–30 días por canal) | `due:{credito_id}:{fecha_vencimiento}` | `{nombre}`, `{fecha_vencimiento}`, `{folio_credito}` |
| `credit_disbursed` (Crédito desembolsado) | `operational` | No | `disbursement:{desembolso_id}` | `{nombre}`, `{fecha_desembolso}`, `{folio_credito}`, `{monto}` |
| `credit_settled` (Crédito liquidado) | `operational` | No | `settlement:{pago_id}` | `{nombre}`, `{fecha_liquidacion}`, `{folio_credito}`, `{monto}` |

La anticipación del recordatorio (`upcoming_due`) se configura por regla y canal; tres días es solo el valor inicial. `communication_events` conserva una ocurrencia de negocio con crédito, cliente, equipo estable y sucursal de origen; no guarda contacto, texto, canal ni estado de entrega. Un evento cancelado conserva su historia y no se reactiva automáticamente.

- **`credit_disbursed`:** `DesembolsoService::registrar` prepara el evento tras sincronizar la lectura financiera (`ProyeccionCreditoService`), dentro de la misma transacción, solo para desembolsos vivos (se omiten capturas históricas pendientes `captura_historica_pendiente`). Reintentar por `idempotency_key` no duplica el evento. `{fecha_desembolso}` y `{monto}` provienen estrictamente de la evidencia original `credito_desembolsos` (`fecha_efectiva` e `importe` efectivo desembolsado, nunca sustituido por `capital_inicial`).
- **`payment_received` y `credit_settled`:** `PagoService::registrar` prepara `payment_received` tras sincronizar la lectura financiera y, cuando el estado operativo resultante en el snapshot es `liquidado` (tanto por `operacion=liquidacion` como por pago ordinario final con saldo cero) y la captura histórica está completa (`CapturaHistoricaService::permiteAvisosFinancieros`), prepara también `credit_settled` (`settlement:{pago_id}`) dentro de la misma transacción. Reintentar el pago no crea otra ocurrencia. `PagoService::reversar` cancela tanto `payment:{pago_id}` (`payment_reversed`) como `settlement:{pago_id}` (`settlement_reversed`) dentro de la misma transacción. Antes del despacho, `CommunicationEventCatalog::isEventCurrent()` revalida `credit_settled` contra la evidencia original mediante `LecturaCreditoService::estado()` (fallando cerrado si la evidencia fue alterada o el crédito volvió a `activo`), sin crear un motor financiero paralelo. No se afirma que un comprobante esté disponible ni que se haya enviado.

`comunicaciones:preparar-vencimientos` revisa la lectura del día institucional con la frecuencia configurada. Prepara `upcoming_due` para cada anticipación distinta de las reglas activas del equipo; si aún no hay reglas, usa el valor inicial configurable para conservar candidatos sin habilitar envíos. Exige crédito activo, lectura de la versión actual del proyector, sin liquidación ni atraso, y obligación **programada** positiva en la fecha correspondiente. No calcula saldos propios ni toma un corte faltante como cero. Una lectura faltante o no disponible deja el candidato futuro sin cambios hasta verificar la fuente. La pasada cancela candidatos vencidos o cuya obligación ya no conste en una lectura vigente; pagos y reversos reconcilian el crédito en su transacción. El despacho comprueba de nuevo que cada canal esté exactamente en su día configurado.

Los créditos nuevos conservan `team_id` desde el desembolso. La migración lo recupera para históricos solamente cuando el evento auditado de desembolso tiene un equipo único; el resto no habilita salida externa. El evento no selecciona destinatario ni canal. El ejecutor vuelve a verificar lectura, consentimiento, contacto y conexión en el momento del despacho. La aceptación técnica del proveedor no se interpreta como entrega o lectura.

## Auditoría y operación

Cada creación/cancelación escribe `communication.event_prepared` o `communication.event_cancelled` con el evento como sujeto, crédito relacionado y equipo/sucursal de origen. El actor es el sistema (también si lo desencadena una operación de pago); el pago conserva por separado su actor en `credito.payment_recorded` o `credito.payment_reversed`. No se hereda una sesión ni se atribuye equipo incierto. Un fallo de auditoría revierte la transacción financiera.

Migración del evento: `2026_11_14_190000_create_communication_events_table.php`; migración de anticipación: `2026_11_20_100300_add_lead_days_to_communication_rules.php`. Comando manual: `php artisan comunicaciones:preparar-vencimientos`. La programación requiere que el scheduler del entorno esté ejecutándose; registrar el comando no acredita su ejecución en otro servidor.
