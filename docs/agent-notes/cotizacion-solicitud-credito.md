# Cotización a crédito · Agent Note transversal

## Referencias

- [Roadmap de 13 incrementos](../explanation/roadmap-cotizacion-solicitud-credito.md) y [ADR 0054 de identidad y condiciones particulares](../explanation/adr-0054-identidad-ofertas-condiciones.md).
- [Checklist de Notion](https://app.notion.com/p/3fe61db7db7f8103a39dc48d310b981f) · [Entrega documental 01](https://app.notion.com/p/42c61db7db7f81c3a49deba4c185c614) · [Identidad y migración 02](https://app.notion.com/p/42c61db7db7f8175a326ff5ccab3523e).
- Rama funcional y destino de integración: `feat/comunicaciones-notificaciones`. Rama del incremento 01: `docs/roadmap-cotizacion-credito`.
- Base funcional para el barrido acumulado y base de 01: `b4de52ab6206858c203a6b58ec0bacecd4164bd9`. Usar el remoto actualizado al iniciar cada incremento.

## Traspaso del incremento 01 · 03/12/2026

| Campo | Registro |
| --- | --- |
| Objetivo | Dejar diseño verificable, decisiones y puntos de entrada compartidos para las siguientes sesiones. |
| Decisiones | Aprobados el recorrido PF/PM, identidad reutilizable, conversión al borrador, plazos separados, negociación sin bandas y autorización explícita. El ADR contiene la matriz y responsables por incremento de las decisiones aún abiertas. |
| Implementación | Documentación de arquitectura y seguimiento. Los incrementos funcionales 02–13 siguen por iniciar. |
| Evidencia | Contraste de las fuentes de la rama funcional, cuatro casos de diseño del ADR y trece ítems vinculados con el proyecto Kronik. Los resultados funcionales se probarán en sus propias PR. |
| PR y commits | [PR #117](https://github.com/jata-imk/kronik/pull/117), diseño en `b338750`. El registro de la PR conserva el head revisado y el SHA de integración. |
| Comprobaciones documentales | Se verificaron los 159 destinos locales de los seis documentos, los 13 ítems de Notion, UTF-8/LF de los documentos nuevos y cobertura temática. `git diff --cached --check` limpio. |
| Revisión e integración | El 04/12/2026 la revisión medium de `3dfecb5` señaló la tabla fiscal necesaria para comprometer condiciones y la diferencia entre una fecha estimada y la que se fija al emitir o enviar. Corregidos en el ADR y en las aceptaciones 10–11. El resultado final y el SHA de integración se registran en la [PR #117](https://github.com/jata-imk/kronik/pull/117) y el ítem 01. |
| Segunda revisión | La revisión medium de `fdc30a2` identificó la sucursal de un borrador sin expediente y la vinculación de la autorización con la revisión exacta de propuesta. Se precisaron ambos en el ADR y en las aceptaciones 05 y 11. |
| Tercera revisión | Sobre `b71a832` se precisaron tres casos de integridad para 05 y 11: expediente de distinta persona, reintento de emisión de la misma revisión y cambio de fecha con paquete aún sin firmar. |
| Datos y auditoría | Entrega documental. Sin migraciones, seeders, variables, cambios de aplicación ni eventos nuevos. |
| Despliegue y QA | No aplica despliegue funcional a 01. Sin ejecución de migración, consulta al sandbox o desembolso atribuible a la iniciativa. |

## Siguiente sesión

Después del merge de 01, abrir el ítem 02, comprobar el SHA remoto de la base funcional y crear la rama de identidad desde él. Inventariar por clave las referencias de cliente, propietario, vínculos y evidencias que se van a conciliar antes del relleno. La primera sesión de implementación se limita al incremento 02.

Al terminar cada incremento registrar aquí fecha, decisiones, rama, SHA base, commits, PR y merge, migraciones/configuración, pruebas y entorno, revisión medium y resolución de hallazgos, estado de despliegue y QA, pendientes y una sola acción siguiente. Actualizar también el ítem de Notion y la casilla de integración. Al finalizar el 13 ejecutar y registrar el barrido acumulado descrito en el roadmap.
