# Cotización a crédito · Agent Note transversal

## Referencias

- [Roadmap de 13 incrementos](../explanation/roadmap-cotizacion-solicitud-credito.md) y [ADR 0054 de identidad y condiciones particulares](../explanation/adr-0054-identidad-ofertas-condiciones.md).
- [Checklist de Notion](https://app.notion.com/p/3fe61db7db7f8103a39dc48d310b981f) · [Entrega documental 01](https://app.notion.com/p/42c61db7db7f81c3a49deba4c185c614) · [Identidad y migración 02](https://app.notion.com/p/42c61db7db7f8175a326ff5ccab3523e).
- Rama funcional y destino de integración: `feat/comunicaciones-notificaciones`. Rama del incremento 01: `docs/roadmap-cotizacion-credito`.
- Base funcional para el barrido acumulado y base de 01: `b4de52ab6206858c203a6b58ec0bacecd4164bd9`. Usar el remoto actualizado al iniciar cada incremento.

## Traspaso del incremento 01 · Diseño 03/12/2026, integración 04/12/2026

| Campo | Registro |
| --- | --- |
| Objetivo | Dejar diseño verificable, decisiones y puntos de entrada compartidos para las siguientes sesiones. |
| Decisiones | Aprobados el recorrido PF/PM, identidad reutilizable, conversión al borrador, plazos separados, negociación sin bandas y autorización explícita. El ADR contiene la matriz y responsables por incremento de las decisiones aún abiertas. |
| Implementación | Documentación de arquitectura y seguimiento. Los incrementos funcionales 02–13 siguen por iniciar. |
| Evidencia | Contraste de las fuentes de la rama funcional, cuatro casos de diseño del ADR y trece ítems vinculados con el proyecto Kronik. Los resultados funcionales se probarán en sus propias PR. |
| PR y commits | [PR #117](https://github.com/jata-imk/kronik/pull/117). Diseño en `b338750`, head final `20ee90e149071b037a2c7f39ddf9c5dcde2e0fc5`. Integrada en la rama funcional mediante [merge bfc1b11](https://github.com/jata-imk/kronik/commit/bfc1b11675778986800adfd965b94b645a7dbd78). |
| Comprobaciones documentales | Se verificaron los 159 destinos locales de los seis documentos, los 13 ítems de Notion, UTF-8/LF de los documentos nuevos y cobertura temática. `git diff --cached --check` limpio. |
| Primera revisión | La revisión medium de `3dfecb5` señaló la tabla fiscal necesaria para comprometer condiciones y la diferencia entre una fecha estimada y la que se fija al emitir o enviar. Se corrigieron en el ADR y en las aceptaciones 10–11. |
| Segunda revisión | La revisión medium de `fdc30a2` identificó la sucursal de un borrador sin expediente y la vinculación de la autorización con la revisión exacta de propuesta. Se precisaron ambos en el ADR y en las aceptaciones 05 y 11. |
| Tercera revisión | Sobre `b71a832` se precisaron tres casos de integridad para 05 y 11: expediente de distinta persona, reintento de emisión de la misma revisión y cambio de fecha con paquete aún sin firmar. |
| Resultado final | La revisión del diff completo hasta `b0f3c49` pidió ubicar en 05 el rechazo del expediente ajeno y en 11 la prueba del ejercicio de oferta. La revisión medium del delta final `20ee90e` confirmó la resolución. Todos los hallazgos quedaron atendidos. |
| CI | [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/47337530592): en el primer intento Chromium encontró oculto un control en el E2E de política de originación. El segundo intento pasó completo sobre el mismo commit. |
| Datos y auditoría | Entrega documental. Sin migraciones, seeders, variables, cambios de aplicación ni eventos nuevos. |
| Despliegue y QA | No aplica despliegue funcional a 01. Sin ejecución de migración, consulta al sandbox o desembolso atribuible a la iniciativa. |

## Incremento 02 · 10/12/2026

| Campo | Registro |
| --- | --- |
| Rama y base | `feat/cotizacion-identidad-02` desde `71698ca1e6ee9d25cce87926da66de07cb18eb54`, remoto de `feat/comunicaciones-notificaciones`. La rama local avanzó 12 commits por fast-forward antes de iniciar. |
| Implementación | Identidad por expediente, contactos con procedencia, sincronización optativa durante las escrituras actuales, relleno reanudable y cotejo por clave, titular y huella de archivo. La categoría se acredita mediante una solicitud propia legada. |
| Migración y operación | Migración aditiva `2026_12_10_120000_create_personas_for_clientes`. Bandera `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA=false` por defecto. El relleno y la conciliación son comandos operativos auditados. [Guía](../how-to/migrar-identidad-clientes.md). |
| Validación | Ensayo en MariaDB 11.4.10 aislada con PF y PM, contacto compartido, vínculo, propietario y archivo cargado antes de migrar. Cotejo sin diferencias ni archivos faltantes, repetición con cero cambios y concurrencia de alta, edición y dos rellenos. En `8affde6` pasaron 41 pruebas focales con 437 aserciones por motor en SQLite y MariaDB. En `6f865ec` pasaron 1418 pruebas backend, 350 pruebas Vitest y los tres escenarios `clients.spec.js` en Chromium; dos pruebas backend se omitieron por su configuración optativa. |
| Revisión medium | Revisión completa `71698ca...188ad69`. Detectó una sincronización sin auditoría al guardar el expediente intacto y la necesidad de cotejar el destinatario autorizado de comunicaciones. Se agregó el evento de corrección, la huella de contacto al cotejo y pruebas de ambos casos. |
| Revisión incremental | `188ad69..70fa80e` pidió versionar el manifiesto y revertir la sincronización cuando el registrador no escribe actividad. El formato 2 exige una captura desde el respaldo original si el formato previo es incompatible. Se comprueba la reversión ante una auditoría deshabilitada. |
| Segunda incremental | `70fa80e..8bbd763` pidió garantizar la misma conexión para transacción y auditoría, y mostrar el error de auditoría en el flujo web. El servicio verifica la conexión y devuelve un error de expediente legible en web o JSON según el flujo. |
| Tercera incremental | `8bbd763..6f865ec` pidió distinguir una configuración de auditoría incorrecta de un lote interrumpido. El comando muestra el ajuste de configuración correspondiente antes de empezar el relleno. |
| Resultado de revisión | La revisión medium de `6f865ec..8affde6` confirmó la resolución y no dejó hallazgos. Verificación adicional en Chromium del aviso en español ante auditoría desactivada. |
| PR e integración | [PR #121](https://github.com/jata-imk/kronik/pull/121) integrada el 10/12/2026 en `feat/comunicaciones-notificaciones` mediante [merge `2000698`](https://github.com/jata-imk/kronik/commit/20006984e82b966cd97ee13e0afc6effeca67d86). [CI aprobada sobre `8affde6`](https://github.com/jata-imk/kronik/actions/runs/48713486316), con dos particiones backend y seis E2E. Casilla de integración marcada en Notion. |
| Despliegue | Pendiente de aplicar y validar en la instalación QA por el operador. La escritura en línea queda desactivada por defecto. |

## Siguiente paso

Aplicar y conciliar el incremento 02 en la instalación QA mediante la [guía de migración](../how-to/migrar-identidad-clientes.md) y guardar la evidencia antes de registrar la activación como validada.

Al terminar cada incremento registrar aquí fecha, decisiones, rama, SHA base, commits, PR y merge, migraciones/configuración, pruebas y entorno, revisión medium y resolución de hallazgos, estado de despliegue y QA, pendientes y una sola acción siguiente. Actualizar también el ítem de Notion y la casilla de integración. Al finalizar el 13 ejecutar y registrar el barrido acumulado descrito en el roadmap.

## Incremento 03 · Captura comercial y coincidencias

- Rama `feat/cotizacion-prospectos-03`, desde `8e16462`. [PR #125](https://github.com/jata-imk/kronik/pull/125) en borrador. El seguimiento del 02 se conserva en [PR #124](https://github.com/jata-imk/kronik/pull/124), commit `2b4a15c`.
- Captura PF/PM y revisión entre sucursales según el [ADR 0059](../explanation/adr-0059-identidad-revision-comercial.md). La sucursal solicitante conserva los datos que capturó. La revisión por origen propuesta hasta `869bfe0` queda sustituida por decisión directa.
- Migración aditiva `2026_12_15_120000_create_capturas_comerciales`. Nueva migración aditiva de persona_sucursal y menú bajo Clientes. [Contrato y despliegue](../reference/expediente-clientes.md#captura-comercial).
- La revisión medium de `8e16462...0f2f78f` identificó ajustes de privacidad de categoría, contactos compartidos, reintentos, cambio de sucursal y validación. El siguiente commit agrupa sus correcciones para revisión incremental.
- En `0cb97e5` pasaron 46 pruebas focales con 479 aserciones en SQLite, tres pruebas de Vitest y la compilación. La concurrencia en MariaDB pasó en CI. El caso móvil pasó en Chromium sobre SQLite y almacenamiento dedicados. La [CI del 03](https://github.com/jata-imk/kronik/actions/runs/49467896974) detectó que el archivo E2E nuevo quedaba fuera del inventario fijo de las suites. El escenario se incorpora a la suite existente de Clientes.
- Sobre la base `8044638`, la [CI de `3eb50df`](https://github.com/jata-imk/kronik/actions/runs/49705747596) pasó completa. La revisión incremental precisó la política de lectura de Solicitudes, el reinicio de contexto en la misma pestaña y la confirmación de candidatos bajo concurrencia. El caso móvil pasó al escenario habitual de Clientes.
- La verificación focal posterior cubre ambas variantes de la URL al cambiar de sucursal y una confirmación válida que queda obsoleta al registrarse otra coincidencia. Pasaron siete pruebas de backend con 49 aserciones y el caso móvil habitual en Chromium, con correo distinto por intento.
- Estado: PR en borrador. La validación manual del 02 y el despliegue del 03 siguen pendientes en QA.

### 15/12/2026 · Ajuste de política previo a integración

Base remota `8044638`, última revisión incremental sin bloqueantes y [CI completa en 869bfe0](https://github.com/jata-imk/kronik/actions/runs/49707989229). La #124 continúa independiente en `2b4a15c`. José confirmó activación y conciliación del 02 en QA. La comprobación manual PF/PM sigue pendiente.

Vinculación directa, identidad por confirmar y alta con contacto compartido. Se reutilizan permisos de Clientes. Todas y los accesos directos respetan sucursales asignadas. El borrador se mantiene en 05. Sin envíos. PR #125 en borrador, pendiente revisar juntos el flujo.

Evidencia local del delta. En SQLite en memoria pasaron los casos de captura, API, filtros y acceso directo, incluida la recuperación de evidencia SIC sin sucursal. Último grupo focal de PDF, restricciones, historial, rollback y vínculo con 5 pruebas y 108 aserciones. Vitest de captura y compilación aprobados. Chromium pasó los tres casos de clientes-rfc-genericos con SQLite dedicada, incluida la ficha móvil pendiente y su confirmación. El lanzador npm incluyó también los dos casos RFC. La concurrencia MariaDB queda para CI.

La revisión incremental medium de \`869bfe0..945715c\` detectó cinco ajustes. Se preserva la conciliación SIC y el PDF contractual por sucursal de origen tras traslado. La bandeja general SIC se acota por sucursal y el historial del cliente conserva la evidencia autorizada. El selector de solicitudes del cliente muestra una sola oficina. El relleno toma fecha e ID de una misma confirmación. Pasaron las tres regresiones de SIC y alcance en SQLite con 76 aserciones.

En \`5e0f062\` pasaron las regresiones del PDF contractual y la fecha de la primera atención, así como ambos E2E de solicitudes del cliente en Chromium. La revisión medium de \`945715c..5e0f062\` pidió conservar la selección visible y omitir enlaces SIC al expediente sin autorización.

La revisión medium incremental de `5e0f062..c0dd9bd` quedó sin hallazgos. En `c0dd9bd` pasaron dos pruebas de SIC con 53 aserciones y el escenario Chromium de homónimos, selección tras búsqueda, paginación, recarga, teclado y móvil. Compilación aprobada. Enlaces locales verificados. Siguiente paso para la #125 en borrador: revisar juntos la atención comercial antes de integrar. Sin despliegue.

La [CI de 5a132e9](https://github.com/jata-imk/kronik/actions/runs/49723063171) aprobó concurrencia MariaDB, compilación, documentación, frontend y PDF. Dos pruebas de backend suponían lectura sin asignación y el E2E del menú perdió foco al abrir el diálogo. Se ajustaron únicamente las pruebas. Pasaron ambos casos en SQLite en memoria (37 aserciones) y los dos escenarios del menú en Chromium aislado. Sin nuevas acciones auditables.
