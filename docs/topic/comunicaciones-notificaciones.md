# Comunicaciones y notificaciones

Avisos internos a operadores y comunicaciones externas controladas a acreditados.
La rama incluye la bandeja contextual, eventos de pago/vencimiento y orquestación de correo, SMS y WhatsApp; la activación real depende del entorno y de los proveedores.

## Requisitos y comportamiento

- [Experiencia unificada: referencias y propuesta visual](../explanation/comunicaciones-experiencia-unificada.md).
- [Validar Comunicaciones con una persona nueva](../how-to/validar-comunicaciones-unificadas.md).

- [Contenido de la nota de Notion copiado en Markdown](../reference/comunicaciones-por-canales-envios-y-seguimiento.md).
- [Contrato de notificaciones internas](../reference/notificaciones-internas.md).
- [Contrato de eventos candidatos](../reference/eventos-comunicacion.md).
- [Contrato de canales externos, consentimiento y seguimiento](../reference/canales-comunicacion.md).
- [Matriz de auditoría](../reference/auditoria-eventos.md).
- [ADR 0052: bandeja interna contextual](../explanation/adr-0052-bandeja-interna-contextual.md).
- [ADR 0053: eventos candidatos antes de seleccionar canal](../explanation/adr-0053-eventos-candidatos-comunicacion.md).
- [ADR 0049: orquestación de comunicaciones externas](../explanation/adr-0049-orquestacion-comunicaciones-externas.md).
- [ADR 0058: arquitectura extensible de Comunicaciones (`ChannelDriver`, catálogo de eventos y finalidades)](../explanation/adr-0058-arquitectura-extensible-comunicaciones.md).

## Seguimiento

- [Seguimiento interno SMS: niveles de acuse y frontera de autenticación](../reference/seguimiento-sms.md).
- [Plan SMS por incrementos y sesiones, con matriz de compatibilidad](../explanation/plan-incrementos-sms.md).
- [Inventario previo al corte SMS: comando, alcance y límites](../reference/inventario-sms.md).
- [Tarea posterior: catálogo de Integraciones por entorno](https://app.notion.com/p/42361db7db7f81e6b747c5ea0241cbb4).

- [Evaluación de editor, variables y categoría de notificaciones](../explanation/editor-plantillas-notificaciones.md).
- [Investigación de LabsMobile: API, estados, OMV y caducidad](../explanation/integracion-sms-labsmobile.md).
- [ADR 0050: elección de LabsMobile para SMS](../explanation/adr-0050-proveedor-sms-labsmobile.md).
- [ADR 0056: modo de prueba SMS aislado desde la interfaz](../explanation/adr-0056-modo-prueba-sms-aislado.md).
- [ADR 0057: estandarización de entornos con `APP_ENV`](../explanation/adr-0057-estandarizacion-entornos-app-env.md).
- [Comparación inicial de proveedores SMS para México](../explanation/evaluacion-proveedores-sms-mexico.md).
- [Set de pruebas y revisión manual](../how-to/probar-comunicaciones.md).
- [Preparar la VPS: variables, SMTP existente y activación controlada](../how-to/preparar-comunicaciones-vps.md).
- [Limpieza selectiva de configuraciones y jobs SMS anteriores de prueba](../how-to/limpiar-sms-prueba.md).
- [Agent Note de la implementación](../agent-notes/comunicaciones-notificaciones.md).
- [Nota original en Notion](https://app.notion.com/p/Kronik-Comunicaciones-por-canales-env-os-y-seguimiento-3fe61db7db7f81e4af50c4f0f3ab7e41).

- [Catálogo global de Notificaciones y sus versiones](../reference/plantillas-notificaciones.md).
- [Editar SMS/correo y comprobar las previas](../how-to/editar-notificaciones.md).
- [ADR 0051: catálogo global y previas de texto/HTML](../explanation/adr-0051-notificaciones-globales-y-previas-html.md).
