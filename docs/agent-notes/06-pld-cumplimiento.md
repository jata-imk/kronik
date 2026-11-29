# Backlog 06 - PLD y cumplimiento

## Referencias

- Notion: https://app.notion.com/p/3a061db7db7f8157b516e7f47aabb241
- Rama: feat/solicitudes-aprobacion (continuación sobre feat/solicitudes-resolucion)
- PR: [#19](https://github.com/jata-imk/kronik/pull/19), borrador sobre #18.
- Continuación: [#20](https://github.com/jata-imk/kronik/pull/20), comprobaciones para aprobación sobre #19.
- ADR relacionados: 0010 y 0013.

## Objetivo

Conectar revisión humana reservada al expediente de solicitud. Alcance completo en Notion.

## Estado actual

- 28/11/2026: la captura breve de PLD (Resultado, Riesgo y Comentario; comentario
  obligatorio solo en Bloqueada) se sigue en la
  [Entrega 2 del backlog 04](04-originacion-solicitudes.md#entrega-2--evaluación-y-pld-con-captura-breve).
- Actualización 10/10/2026: revisión manual y aprobación integradas en P3 y revalidadas por P4–P6. Usuario aprueba revisión manual y 2FA. Cumplimiento ampliado sigue pendiente; el perfil institucional requiere configuración explícita. Evidencia siguiente histórica.

## Seguimiento histórico

- Estado: en progreso
- Última actualización: 2026-09-20
- Dictámenes cifrados/inmutables por revisión, lectura/escritura diferenciadas.
- Bandeja de Cumplimiento conduce al mismo detalle. No consulta listas automáticamente.
- Reenvío conserva dictámenes anteriores como históricos, no aplicables a nueva revisión.
- La aprobación condicionada requiere el último PLD sin observaciones, evidencia
  vigente y política explícita. Dictámenes sin huella o con expediente cambiado bloquean.
- Habilitación de aprobación cerrada por defecto; sin certificación legal, notificación externa ni dinero.

## Decisiones pendientes

- Perfil/metodología/fuentes aplicables del operador y requisitos para habilitación real.
- Completar configuración explícita de aprobación; no resolver mediante defaults permisivos.

## Evidencia

- Pruebas: 18 de solicitudes / 250 aserciones; suite backend 188 / 1240; frontend 56.
- E2E: 9 aprobados, incluyendo evaluación/PLD y obsolescencia tras nueva revisión.
- Aprobación e573a37: 196 backend / 1341 aserciones, 60 frontend y 9 E2E aprobados.
- Revisión manual: Notion y ADR 0013 cotejados; ver referencia de solicitudes.
- Migraciones: solicitud_resoluciones y solicitud_dictamenes, aditivas, solo BD aisladas.
- Seeder: nuevos permisos sin asignación automática de roles.

## Siguiente paso

Verificar controles de aprobación y continuar P4 con revalidación de evidencia antes de formalizar.

## Cierre

- Commit o merge: c8cff6f y 2c401ad; no integrado en main.
- Pendientes diferidos: listas/proveedor, seguimiento periódico, avisos y perfiles regulatorios específicos.
