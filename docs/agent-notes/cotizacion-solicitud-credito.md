# Cotización a crédito · Agent Note transversal

## Estado vigente · 21/12/2026

Los catorce incrementos están integrados en `feat/comunicaciones-notificaciones`. El [barrido acumulado](#barrido-acumulado-del-21122026) distingue integración y QA. Las secciones por entrega conservan la evidencia y las previsiones de cada fecha.

**VPS de QA · 21/12/2026.** José confirmó el despliegue de 04–14 en la VPS de QA el 21/12/2026. Reportó diez migraciones pendientes antes de aplicarlas y completó los pasos de actualización y reapertura. Corte previsto 1ad3b35. El SHA instalado queda por anotar. Desde PC informó una primera revisión favorable de Cotizaciones. El cierre funcional sigue abierto. El operador conserva el acceso exclusivo. No se recibieron salidas de consola. Queda comprobar la generación de PDF y la ejecución periódica real.

**Siguiente paso.** Continuar con la [lista manual en Notion](https://app.notion.com/p/43c61db7db7f81e19f10d9171e1aba92), las [pruebas de Cotizaciones](../how-to/emitir-y-recuperar-cotizaciones.md#lista-de-comprobación-qa-manual-en-vps) y los [tres créditos](../how-to/presentar-originacion-pf-pm.md#8-ejecutar-y-conciliar-los-tres-créditos). Registrar evidencia por caso y diferencias.

## Referencias

- [Roadmap de 14 incrementos](../explanation/roadmap-cotizacion-solicitud-credito.md) y [ADR 0054 de identidad y condiciones particulares](../explanation/adr-0054-identidad-ofertas-condiciones.md).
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
| Despliegue | El 14/12/2026 el operador confirmó el esquema, el relleno, la activación y la conciliación final en QA. |

## Comprobación del incremento 02 · 14/12/2026

- **VPS QA.** José compartió el diagnóstico de `feat/comunicaciones-notificaciones` en `a99f15e`. Laravel 11.45.1 y PHP 8.4.27, entorno `qa`, depuración y envíos automáticos desactivados, auditoría activa. Las migraciones de personas y del remitente institucional constan aplicadas en los lotes 20 y 21. La escritura de identidad seguía desactivada.
- **Corte previo al relleno.** Los siete expedientes estaban sin vincular. Había cero personas, contactos de identidad y lotes auditados. José ejecutó `clientes:identidad-conciliar --capturar` en la VPS QA y obtuvo una referencia privada con cero archivos faltantes.
- **Relleno y comparación en la VPS.** José reportó siete cambios sin incidencias. El último ID confirmado fue 12, igual al tope de ejecución. El cotejo informó cero archivos faltantes, cero expedientes sin conciliar y cero personas de origen sin enlace válido. José confirmó el resultado final de Artisan que acredita la coincidencia de la identidad, los titulares y los archivos con la referencia previa al relleno.
- **Estación local.** Actualizada de `1a24118` a `8e16462` sin conflictos. Frente a la VPS solo cambia una nota de Comunicaciones. La PC comparte MySQL con QA y tiene almacenamiento privado local. José confirmó en la VPS la conexión de cola `database` con nombre `default`. La PC usa `database` con `DB_QUEUE=kronik_local`. Se verificó el aislamiento entre ambas colas con trabajos sintéticos en SQLite.
- **Activación coordinada.** Después del cotejo inicial, José confirmó en la VPS el entorno `qa`, la escritura de identidad activa y los envíos automáticos desactivados. Se activó y verificó la misma configuración de escritura y envíos en la PC con `APP_ENV=local`. La pasada final en la VPS alcanzó el ID 12 con cero cambios y cero incidencias. Comparada con la referencia original, conservó identidad, titulares y archivos, sin faltantes, expedientes sin conciliar ni enlaces inválidos.
- **Comprobaciones locales en `8e16462`.** Pasaron 67 pruebas focales de entorno, correo, identidad y reinicio con 804 aserciones en SQLite en memoria, 357 pruebas de Vitest y la compilación de Vite. Sin cambios de datos en QA ni acciones nuevas de negocio que auditar.
- **Pruebas locales tras la activación.** Tres casos de identidad dependían de la bandera local al preparar expedientes antiguos. Se desactivó la escritura explícitamente en esa preparación sin cambiar las reglas de negocio ni los eventos auditables. En SQLite en memoria pasaron los ocho casos de identidad con 158 aserciones por configuración (activa e inactiva) y las 59 pruebas de Clientes con 834 aserciones con la escritura activa.

## Incremento 03 · Captura comercial y coincidencias

- Rama `feat/cotizacion-prospectos-03`, desde `8e16462`. [PR #125](https://github.com/jata-imk/kronik/pull/125) integrada. El seguimiento del 02 se conserva en [PR #124](https://github.com/jata-imk/kronik/pull/124), commit `2b4a15c`.
- Captura PF/PM y revisión entre sucursales según el [ADR 0059](../explanation/adr-0059-identidad-revision-comercial.md). La sucursal solicitante conserva los datos que capturó. La revisión por origen propuesta hasta `869bfe0` queda sustituida por decisión directa.
- Migración aditiva `2026_12_15_120000_create_capturas_comerciales`. Nueva migración aditiva de persona_sucursal y menú bajo Clientes. [Contrato y despliegue](../reference/expediente-clientes.md#captura-comercial).
- La revisión medium de `8e16462...0f2f78f` identificó ajustes de privacidad de categoría, contactos compartidos, reintentos, cambio de sucursal y validación. El siguiente commit agrupa sus correcciones para revisión incremental.
- En `0cb97e5` pasaron 46 pruebas focales con 479 aserciones en SQLite, tres pruebas de Vitest y la compilación. La concurrencia en MariaDB pasó en CI. El caso móvil pasó en Chromium sobre SQLite y almacenamiento dedicados. La [CI del 03](https://github.com/jata-imk/kronik/actions/runs/49467896974) detectó que el archivo E2E nuevo quedaba fuera del inventario fijo de las suites. El escenario se incorpora a la suite existente de Clientes.
- Sobre la base `8044638`, la [CI de `3eb50df`](https://github.com/jata-imk/kronik/actions/runs/49705747596) pasó completa. La revisión incremental precisó la política de lectura de Solicitudes, el reinicio de contexto en la misma pestaña y la confirmación de candidatos bajo concurrencia. El caso móvil pasó al escenario habitual de Clientes.
- La verificación focal posterior cubre ambas variantes de la URL al cambiar de sucursal y una confirmación válida que queda obsoleta al registrarse otra coincidencia. Pasaron siete pruebas de backend con 49 aserciones y el caso móvil habitual en Chromium, con correo distinto por intento.
- Estado: integrado el 15/12/2026. La validación manual del 02 y el despliegue del 03 siguen pendientes en QA.

### 15/12/2026 · Ajuste de política previo a integración

Base remota `8044638`, última revisión incremental sin bloqueantes y [CI completa en 869bfe0](https://github.com/jata-imk/kronik/actions/runs/49707989229). La #124 se revisó por separado en `2b4a15c`. José confirmó activación y conciliación del 02 en QA. La comprobación manual PF/PM sigue pendiente.

Vinculación directa, identidad por confirmar y alta con contacto compartido. Se reutilizan permisos de Clientes. Todas y los accesos directos respetan sucursales asignadas. El borrador se mantiene en 05. Sin envíos.

Evidencia local del delta. En SQLite en memoria pasaron los casos de captura, API, filtros y acceso directo, incluida la recuperación de evidencia SIC sin sucursal. Último grupo focal de PDF, restricciones, historial, rollback y vínculo con 5 pruebas y 108 aserciones. Vitest de captura y compilación aprobados. Chromium pasó los tres casos de clientes-rfc-genericos con SQLite dedicada, incluida la ficha móvil pendiente y su confirmación. El lanzador npm incluyó también los dos casos RFC.

La revisión incremental medium de \`869bfe0..945715c\` detectó cinco ajustes. Se preserva la conciliación SIC y el PDF contractual por sucursal de origen tras traslado. La bandeja general SIC se acota por sucursal y el historial del cliente conserva la evidencia autorizada. El selector de solicitudes del cliente muestra una sola oficina. El relleno toma fecha e ID de una misma confirmación. Pasaron las tres regresiones de SIC y alcance en SQLite con 76 aserciones.

En \`5e0f062\` pasaron las regresiones del PDF contractual y la fecha de la primera atención, así como ambos E2E de solicitudes del cliente en Chromium. La revisión medium de \`945715c..5e0f062\` pidió conservar la selección visible y omitir enlaces SIC al expediente sin autorización.

La revisión medium incremental de `5e0f062..c0dd9bd` quedó sin hallazgos. En `c0dd9bd` pasaron dos pruebas de SIC con 53 aserciones y el escenario Chromium de homónimos, selección tras búsqueda, paginación, recarga, teclado y móvil. Compilación aprobada. Enlaces locales verificados. Sin despliegue.

La [CI de 5a132e9](https://github.com/jata-imk/kronik/actions/runs/49723063171) aprobó concurrencia MariaDB, compilación, documentación, frontend y PDF. Dos pruebas de backend suponían lectura sin asignación y el E2E del menú perdió foco al abrir el diálogo. Se ajustaron únicamente las pruebas. Pasaron ambos casos en SQLite en memoria (37 aserciones) y los dos escenarios del menú en Chromium aislado. Sin nuevas acciones auditables.

### Integración del 15/12/2026

- [PR #124](https://github.com/jata-imk/kronik/pull/124) integrada en `feat/comunicaciones-notificaciones` mediante [5d7c18f](https://github.com/jata-imk/kronik/commit/5d7c18f462225dcc1457cf14376159efb6ba135f). Revisión medium de `2b4a15c` sin hallazgos y [CI aprobada](https://github.com/jata-imk/kronik/actions/runs/49466232282).
- [PR #125](https://github.com/jata-imk/kronik/pull/125) integrada a continuación mediante [fe636f7](https://github.com/jata-imk/kronik/commit/fe636f7d2d6f63f66e4b7c8ea23fb64dd7eb0617). Revisión medium de `c0dd9bd..adba4ba` sin hallazgos y [CI completa aprobada](https://github.com/jata-imk/kronik/actions/runs/49725731174), incluida concurrencia en MariaDB. El árbol integrado coincide con la unión calculada de ambas PR.
- La comprobación manual del 02 y el despliegue y validación del 03 siguen pendientes. José opera la VPS. El siguiente incremento es el 04.

## Incremento 04 · 18/12/2026

- Siete capturas recibidas. José validó la [matriz de integración](../reference/expediente-clientes.md#expediente-de-persona-moral). [ADR 0060](../explanation/adr-0060-expediente-persona-moral.md). No publicar datos del material de referencia.
- Rama `feat/04-expediente-personas-morales` desde `9cab8eb`, destino `feat/comunicaciones-notificaciones`. Alta y consulta PM, constitución, relaciones societarias, poderes, versiones, integración, auditoría y selectores. Correcciones de relaciones por finalización y nuevo registro.
- [Migración compatible y recorrido](../how-to/validar-expediente-pm.md). Sin seeders ni variables nuevas. José opera la VPS. Sin evidencia de despliegue ni QA de negocio.
- En el árbol local del 04 pasaron 208 pruebas focales Pest con 3462 aserciones en SQLite en memoria y 54 pruebas Vitest de Clientes y Solicitudes. Compilación Vite y dos recorridos Chromium de alta PF/PM con SQLite temporal. Se corrigió el desbordamiento móvil detectado en la primera pasada. La concurrencia del alta de socios se añadió al escenario MariaDB de CI.

### Revisión del 04

- Revisión completa medium de `9cab8eb...a35a99a`. Los ajustes en `4f79371` cubren escritura institucional desactivada, prefijo internacional, clasificación obligatoria de archivos nuevos, régimen compatible y comparación semántica de constitución. Se añadieron regresiones focales y clasificación de las tablas en el reinicio aislado. Captura del [expediente sintético en móvil](../assets/expediente-pm/sociedad-movil.png). En `4f79371` pasaron 245 pruebas backend (3776 aserciones) y el recorrido PM ampliado en base nueva.
- Primera revisión incremental medium (`a35a99a..4f79371`): detectó tres casos (migración aditiva para `codigo_pais` en bases que ya aplicaron `2026_12_18_120000_expediente_personas_morales`, validación `string` de teléfonos numéricos en JSON y normalización de `null` en ambos lados al comparar constitución). Corregidos en `1bdb50b` con `2026_12_18_121000_prefijo_participaciones`.
- Segunda revisión incremental independiente (`4f79371..1bdb50b`, realizada con subagente revisor de Antigravity por límite de cuota de Codex): confirmó la resolución de los tres hallazgos sin defectos bloqueantes (`0` P0/P1/P2; dos notas cosméticas menores no bloqueantes). En `1bdb50b` pasaron 46 pruebas focales Pest (511 aserciones en `ExpedienteMoralTest` y `ResetDevelopmentDataMinimalTest`), 17 pruebas Vitest (`ExpedienteNavigation.test.js`), 13 pruebas de contratos CI y la compilación de Vite. En `e972fc4` el pre-push completo aprobó 1487 pruebas Pest (2 omitidas, 54577 aserciones), 375 pruebas Vitest y Vite.
- Primera ejecución de CI de la [PR #130](https://github.com/jata-imk/kronik/pull/130) sobre `e972fc4` ([run `50447781385`](https://github.com/jata-imk/kronik/actions/runs/50447781385), intento 1): aprobaron `documentation`, `frontend`, `concurrency` (MariaDB), `build`, `pdf`, `backend (1/2)` y `e2e (2/3/4/5/6)`. Falló `e2e (1)` en `expediente-tema.spec.js` porque al ocultar `Guardar perfil` para lectores (`v-if="can.update"`) el spec seguía buscando ese botón deshabilitado. Se amplió el estilo de contraste de controles deshabilitados a los campos del perfil en `Expediente.vue` y se actualizó el spec para verificar ausencia del botón y contraste ≥ 4.5 en `Actividad económica` deshabilitada; `expediente-tema.spec.js` aprobó en Chromium aislado (58.3 s) y `ExpedienteNavigation.test.js` (17/17). Sin acciones nuevas auditables.
- Tercera revisión incremental independiente (`e972fc4..aeacff3`, subagente revisor de Antigravity): aprobada sin hallazgos bloqueantes (`0` P0/P1/P2; dos notas cosméticas menores no bloqueantes).

### Integración del 19/12/2026

- [PR #130](https://github.com/jata-imk/kronik/pull/130) integrada en `feat/comunicaciones-notificaciones` mediante [e96d9f6](https://github.com/jata-imk/kronik/commit/e96d9f6c8e9035eb6db3e0b0cd06d6e9b1f34df0) (head final `aeacff3`, base `9cab8eb`). [CI final aprobada 15/15](https://github.com/jata-imk/kronik/actions/runs/50451518232) (2 particiones backend MariaDB, concurrencia MariaDB, frontend, build, PDF, documentación y 6 particiones E2E).
- Casilla de integración marcada en el checklist transversal de Notion y evidencia registrada en el ítem 04.
- Pendientes: validación manual PF/PM del 02, y despliegue y validación QA en VPS del 03 y del 04 (José opera la VPS). Siguiente incremento: 05 · Borrador mínimo y primera conversión.

## Incremento 05 · 19/12/2026

Rama `feat/05-borrador-minimo-conversion` desde `8a5381a` hacia `feat/comunicaciones-notificaciones`. Borrador desde captura, primera conversión y alta o vínculo de expediente. José confirmó envío PM con integración incluso con avisos y RFC genérico PF/PM con aviso. [Contrato y migración](../reference/originacion-solicitudes.md#borrador-por-identidad-y-envío-del-incremento-05). Sin cambios financieros, seeders operativos ni variables nuevas.

Chromium local con SQLite dedicada aprobó los tres casos de clientes-rfc-genericos, con creación y recarga del borrador móvil. Sin despliegue ni QA del 05 en VPS.

Revisión completa medium independiente de Antigravity sobre `8a5381a...e0ae872`. Sesión nueva en modo plan con el diff completo de 34 archivos y contratos en un archivo local de lectura. La CLI no permitió ejecutar comandos en modo no interactivo. Se corrigieron la regresión de Super Admin, guardias y errores de vinculación, nombre móvil, etiqueta del evento, alta en contexto y pruebas de autorización y actividad. También se protegió el acceso al paquete sin expediente. [Captura móvil sintética](../assets/borrador-05-movil.png).

El primer recorrido de Pest completo comenzó antes de terminar los ajustes y pasó 1489 pruebas con dos omitidas. Tras las correcciones pasaron 8 casos focales con 87 aserciones. El escenario Chromium de captura y recarga móvil se repitió tras proteger el paquete. Validación con el harness Playwright y SQLite dedicada.

### Integración del 05 · 19/12/2026

- [PR #131](https://github.com/jata-imk/kronik/pull/131) integrada en `feat/comunicaciones-notificaciones` mediante [b3b8d29](https://github.com/jata-imk/kronik/commit/b3b8d29c4cc63bc40ce6c87d9e59930b1d19418b). Implementación en `e0ae872` y correcciones en `67163c3`.
- Revisión incremental independiente de Antigravity en sesión limpia, esfuerzo medium, diff `e0ae872..67163c3` y contratos afectados. Sin bloqueantes. Sugerencia cosmética opcional sobre claves de mensajes en Vue.
- Pre-push de `67163c3` con 1495 pruebas Pest aprobadas, 2 omitidas y 54664 aserciones, 376 Vitest y compilación Vite. [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/50515527539) aprobada al primer intento, 15 controles incluidos los seis grupos E2E y concurrencia MariaDB con conversión única.
- Despliegue y QA manual pendientes. José opera la VPS. La integración no habilita aprobación PM, ofertas ni operaciones reales.

## Incremento 06 · 19/12/2026

Rama feat/06-participantes-operacion desde dec32ff hacia feat/comunicaciones-notificaciones. [Decisiones](../explanation/adr-0061-participantes-operacion.md) y [operación](../reference/originacion-solicitudes.md#participantes-por-operación). Migración aditiva de participantes y garantías. Sin seeders ni variables adicionales. Integrado, sin despliegue ni QA manual. José opera la VPS. [Captura sintética](../assets/participantes-06.png). Pasaron cinco escenarios Pest de participantes con 44 aserciones en SQLite y almacenamiento aislado, incluido el desembolso QA. Vite y la prueba Vitest de lectura histórica aprobados.

Revisión independiente Antigravity medium de dec32ff...855c659 en sesión limpia de planificación con diff textual y contratos en archivo local. Se corrigen la conservación de identidad al eliminar un expediente, la autorreferencia en reinicio de desarrollo, la autorización con actor explícito y el retorno desde una revisión histórica. Chromium con SQLite aislada aprobó solicitudes.spec.js tras ajustar el mensaje del 05, el selector de rol y la elección de una PF sintética. En la primera pasada completa de Pest faltó el manifiesto y dos procesos compartieron archivos de prueba. Se separan las ejecuciones.

[PR #132](https://github.com/jata-imk/kronik/pull/132). Incremental independiente de Antigravity medium 855c659..0fb1b25 sin bloqueantes en sesión nueva con diff y contratos locales. Pasaron 58 pruebas focales de Pest (606 aserciones) y dos Vitest de participantes. El pre-push iniciado sobre 855c659 aprobó Vite, 377 Vitest y 1501 pruebas Pest con 2 omitidas. [CI ampliada de 0fb1b25](https://github.com/jata-imk/kronik/actions/runs/50549346240) con concurrencia MariaDB aprobada. Falló equipo-bitacora a 320 px en la partición 4. La traza muestra la tarjeta oculta durante el cambio de ancho. Chromium local aislado pasó al esperar la geometría con la tolerancia original de 2 px. Ajuste exclusivo de prueba, sin eventos nuevos.

Antigravity medium 0fb1b25..018cd98 señaló que una caja nula o de tamaño cero no acredita el ajuste. La prueba espera dimensiones positivas antes de comparar.

### Integración del 06 · 19/12/2026

La [PR #132](https://github.com/jata-imk/kronik/pull/132) quedó integrada en feat/comunicaciones-notificaciones mediante [fa30f05](https://github.com/jata-imk/kronik/commit/fa30f058c600769e50ecf1623ccdff267c7ed27f), árbol idéntico al head 67f70ed. Revisión incremental independiente Antigravity medium 018cd98..67f70ed sin bloqueantes, con archivo local de lectura y contexto limpio. Chromium aislado aprobó de nuevo el escenario de Equipos. La segunda pasada de pre-push aprobó 1506 Pest (2 omitidas, 54742 aserciones), 378 Vitest y Vite.

[CI completa de 67f70ed](https://github.com/jata-imk/kronik/actions/runs/50550892369) y [CI habitual posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50551527192) aprobadas, ambas 15/15 en su primer intento, incluida concurrencia MariaDB. Migración 2026_12_19_130000_participantes_operacion pendiente en VPS. El operador conserva el despliegue y la validación manual. La comprobación automatizada de representación PM no habilita formalización PM.

## 07 · Condiciones efectivas · 19/12/2026

Rama feat/07-condiciones-efectivas desde 0f53735. Contrato transitorio en
[productos](../reference/productos-crediticios.md#condiciones-efectivas-del-simulador).
Sin migraciones, seeders ni configuración nueva. En 1d2be91 pasaron Vite, Vitest (379), Pest (1516, 2 omitidas, 54843 aserciones) y Chromium aislado (5).
Revisión completa Antigravity medium en modo plan con diff local 0f53735...1d2be91 y contratos.
Se precisan mensajes por regla con pruebas exactas, presentación de opcionales y cobertura de CAT.
La revisión incremental independiente agy plan medium 1d2be91..9c34783 con diff y contratos locales cerró sin P0/P1/P2.
En 9c34783 pasaron 10 focales (108 aserciones), pre-push Vite, 379 Vitest y 1516 Pest (2 omitidas, 54850 aserciones).
[PR #133](https://github.com/jata-imk/kronik/pull/133) integrada en [759e361](https://github.com/jata-imk/kronik/commit/759e3617b0aadc8c89cc9dbba3cf83439b47c18e), árbol idéntico al head revisado.
[CI ampliada](https://github.com/jata-imk/kronik/actions/runs/50563188212) y [posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50564137162) aprobadas 15/15, incluidas concurrencia y seis particiones E2E.
Pendientes despliegue y QA manual de comparación, ceros, opcionales, contingentes, fiscalidad incompleta, Bullet y experiencia móvil.

## 08 · Cotizaciones y PDF informativo original · 19/12/2026

- **Rama y base:** `feat/08-cotizaciones-pdf` creada en worktree aislado `../crysis-08` desde `origin/feat/comunicaciones-notificaciones` (`3c7ab12650258d9a89ee1fe8796b39467965b941`).
- **Decisiones aprobadas (A1–A6):** registradas en [ADR 0063](../explanation/adr-0063-cotizaciones-pdf-informativo.md) y [referencia de cotizaciones](../reference/cotizaciones.md). Plantilla opcional `cotizacion` o formato institucional propio; PDF con solo condiciones efectivas (sin `formula_debug` ni tabla comparativa); consulta interna con comparación `base vs efectiva`; aviso no vinculante y solo fecha de emisión; fiscalidad anterior a impuestos sin columna en cero cuando está incompleta y proyección con desglose cuando es completa; `CAT no disponible` con motivo explícito sin bloquear la emisión; folio `COT` por sucursal; destinatario opcional (persona o nombre libre sin crear prospectos ni clientes); conservación de bytes originales verificados por SHA-256; empresa activa con datos documentales; permisos `read/create/download cotizaciones`.
- **Migración, seeders y configuración:** migración aditiva `2026_12_20_120000_create_cotizaciones_tables` (vuelve anulables `documentos_generados.documento_plantilla_version_id` y `cliente_id`, crea `cotizaciones` e inicializa la secuencia `cotizacion` en ámbitos existentes). En instalaciones existentes ejecutar `ModulesAndPermissionsSeeder` y `MenubarItemsSeeder` para registrar el módulo `cotizaciones`, sus tres permisos y accesos. Sin variables de entorno nuevas (reutiliza `config/documentos.php` / Browsershot).
- **Compatibilidad con 07 y 09:** `SimuladorCreditoSimple::simular()` únicamente añade `bool $permitirCatIndisponible = false` al final; no cambia `CondicionesSimulacion`, `SimularCreditoRequest` ni `condicionesSimulacion.js`.
- **Verificación local previa a revisión (SQLite y almacenamiento exclusivos del worktree):** Vite compilado (`25.96s`); Vitest completo (`102` archivos, `382` pruebas aprobadas); Pest completo (`1525` aprobadas, `2` omitidas, `55063` aserciones); PDF real Browsershot (`tests/E2E/support/pdf.php` aprobado: cotización multipágina `233300` bytes, `3` páginas); E2E Chromium (`8/8` aprobadas entre `cotizaciones`, `documentos`, `folios` y `productos-crediticios`, incluyendo captura en escritorio, modo oscuro y móvil 390px); contratos CI (`13/13` aprobados). Escenario de concurrencia `tests/Concurrency/cotizaciones.php` integrado al workflow de MariaDB aislada en CI.
- **Evidencia visual sintética:** [escritorio](../assets/cotizaciones-08/show-desktop.png), [modo oscuro](../assets/cotizaciones-08/show-dark.png) y [móvil](../assets/cotizaciones-08/create-mobile.png).
- **Revisiones independientes (`agy --mode plan --effort medium`, contexto limpio, archivos locales):**
  - Revisión completa `3c7ab12...eeb260e`: `0` P0, `2` P1 (`P1-1` autorización de búsqueda/precarga de personas y capturas; `P1-2` aislamiento de `antecedente` y `derivadas` entre sucursales), `7` P2 (`P2-1` captura de `ValidationException` por datos documentales en worker, `P2-2` orden de locks en `reintentar`, `P2-3` coherencia `cat_leyenda` en `SimuladorCreditoSimple`, `P2-4` manejo de 404 en búsqueda por folio exacto, `P2-5` descarte de polling tardío en `Show.vue`, `P2-6` activación de `mostrar_nombre_pdf` en modo libre, `P2-7` alineación de `auditoria-eventos.md` y `cotizaciones.md`) y `4` cosméticos (`C-1`..`C-4`). Todo resuelto en `1b6d4c6`.
  - Primera revisión incremental `eeb260e..1b6d4c6`: confirmó los 13 puntos resueltos (`0` P0, `0` P1) y detectó `P2-N1` (autorizar `retry` antes de `EmpresaOperacionService::exigir()` para responder `403` sin registrar bloqueo sobre cotización ajena). Corregido en `f87e351` con regresión en `CotizacionesTest` (`12` pruebas, `269` aserciones) y `Cotizaciones.test.js` (`4` pruebas).
  - Segunda revisión incremental `1b6d4c6..f87e351`: **Aprobada** (`0` P0, `0` P1, `0` P2); se aplicó el ajuste menor de prueba (`$teamOrig`/`$sucOrig`) en `dc33e69`.
- **CI de la PR #135 (intento 1, `dc33e69`):** [run `50583954082`](https://github.com/jata-imk/kronik/actions/runs/50583954082) aprobó `documentation`, `build`, `frontend`, `backend (1/2)`, `pdf` y `e2e (1/3/4/5)`, además de `cotizaciones.spec.js` (`22.9s`). Detectó dos ajustes reales (`Cotizaciones` entre `Clientes` y `Originación` en `NavigationService` rompiendo `Tab` de `sidebar.spec.js`, y `attempts: 5` agotado en MariaDB `HY000/1020` con 6 usuarios simultáneos en `tests/Concurrency/cotizaciones.php`); `sic-qa.spec.js` aprobó localmente en `22.8s`. Corregidos ambos en el siguiente commit (`sidebar.spec.js` verificado `7/7` en Chromium).
- **Revisión incremental** de `f87e351..3f2dbcc` sin bloqueantes. Se preservan el contexto de prueba, los permisos del menú y la transacción de emisión con reintentos. Al incorporar `62f3121` se reserva ADR 0062 para continuidad financiera y ADR 0063 para cotizaciones. Sin nuevas acciones auditables.
- **Integración verificada el 20/12/2026.** José integró el 19/12/2026 (hora de Ciudad de México) la [PR #135](https://github.com/jata-imk/kronik/pull/135) en [8ce2af9](https://github.com/jata-imk/kronik/commit/8ce2af90d459f5ba40d894baf542ee30b93d2ea4). [CI ampliada](https://github.com/jata-imk/kronik/actions/runs/50587184262) y [CI posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50588250189) aprobadas 15/15 cada una. El árbol integrado coincide con `8c4bd3e`. Pasaron las pruebas de concurrencia en MariaDB y navegación lateral.
- **Pendientes del operador.** Despliegue en VPS y QA manual de emisión, recuperación por folio, descarga del original y reintento. El [incremento 10](https://app.notion.com/p/42c61db7db7f81b59108fa63c0c5e449) ya cuenta con 07 y 08 integrados.

## 09 · Continuidad financiera · 19/12/2026

[PR #134](https://github.com/jata-imk/kronik/pull/134) integrada en feat/comunicaciones-notificaciones mediante [9f7e01d](https://github.com/jata-imk/kronik/commit/9f7e01d70ff527e1a8bbc31409462ad03f518bd1). Rama feat/09-continuidad-financiera desde 3c7ab12, head e48bd60. [Decisiones](../explanation/adr-0062-continuidad-financiera.md) y [captura sintética](../assets/opcionales-09.png). Migración aditiva de solicitudes.comisiones_opcionales, sin seeders ni configuración nueva.

- Revisión independiente Antigravity plan medium 3c7ab12...7b20a95 sin P0/P1. Se atendieron los cuatro P2 (orientación, aviso fiscal, modalidad histórica y regresiones). Incrementales Codex medium autorizadas por José por cuota de Antigravity, 7b20a95..74a7455 y 74a7455..e48bd60 sin bloqueantes. Se corrigió el P3 documental.
- MariaDB 11.4.10 aislada en 7b20a95, 20 competencias y 10 créditos reconstruidos y diagnosticados sin incidencias. Pre-push de 74a7455 con Vite, 380 Vitest, 1523 Pest, dos omitidas y 54919 aserciones. Chromium verificó la opcional en revisión. El [primer CI](https://github.com/jata-imk/kronik/actions/runs/50582865126) detectó una lectura de fecha incompleta del reloj E2E durante contexto-operativo. e48bd60 reemplaza el archivo atómicamente y pasó ambos ciclos Bullet. Sin eventos auditables nuevos por este ajuste de pruebas.
- [CI ampliada](https://github.com/jata-imk/kronik/actions/runs/50584117666) y [posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50585117829) aprobadas 15/15 tras repetir la partición 6 por tiempos de espera en SIC sintético y sustitución documental en Tokio respectivamente.

Pendientes despliegue exclusivo de José y QA manual de opcionales, aviso y bloqueo fiscal, anexo, pagos y reversos. Vigilar intermitencias de E2E y reforzar aserciones de orientación ante evidencia alterada. El 11 integrará la entrada comercial con sus dependencias. No se habilitaron ofertas, aprobación PM ni operaciones reales.

## 10 · Preparación de ofertas PF · 20/12/2026

Rama `feat/10-politica-reserva-ofertas` desde e640dae de feat/comunicaciones-notificaciones. [Tarea](https://app.notion.com/p/42c61db7db7f81b59108fa63c0c5e449) y [ADR 0064](../explanation/adr-0064-preparacion-ofertas.md). Migración aditiva de propuestas, sin seeders operativos ni configuración nueva. Reserva opcional, dos plazos personalizables de 1 a 365 días, permisos existentes, vista previa en pantalla y CAT ausente con motivo. Solo se guardan propuestas completas.

Pest focal PF en SQLite pasó 56 aserciones con reemplazo de política, fiscalidad insuficiente, reintentos, historial y rollback. El 11 habilitará autorización, PDF de oferta y ejercicio.

Revisión Codex medium e640dae...c56bc21. Se atienden P1 de orden del JSON en MySQL con longText y P2 de identidad en revisiones, aviso de fiscalidad QA y mensajes de validación. Vite y 13 Vitest focales aprobados. Chromium aislado aprobó preparación, guardado, consulta a 390 px y precarga de nueva revisión con PF sintética confirmada. [Preparación](../assets/propuestas-10/propuesta.png) y [consulta móvil](../assets/propuestas-10/consulta.png). Concurrencia añadida a la prueba MariaDB de CI.

Incremental medium c56bc21..c67f5cd. El aviso sobre propuestas anteriores sin moneda o fiscalidad no aplica a la base e640dae, donde aún no existe la tabla. El pre-push detectó la tabla sin clasificar en el reinicio QA. Se incluye antes de cotizaciones, sin desactivar claves foráneas. Pasaron 34 pruebas de reinicio con 301 aserciones en SQLite. El reinicio mantiene su registro propio sin emitir eventos de preparación.

### Integración del 10

Integrado el 20/12/2026 mediante [PR #136](https://github.com/jata-imk/kronik/pull/136) en [f772973](https://github.com/jata-imk/kronik/commit/f772973c01ed9b987f6b567af837f7af50414dc9). [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/50644141296) y [posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50644834763) aprobadas, incluida concurrencia en MariaDB. Despliegue y QA manual en VPS pendientes.

En 47a8f2a pasó el pre-push con Vite, 385 Vitest y 1536 Pest (dos omitidas, 55260 aserciones). Incremental medium c67f5cd..47a8f2a sin hallazgos. Confirmar en QA el alta de política, la propuesta, la recuperación por nombre y la consulta del historial. No se emiten ofertas vinculantes en este incremento.

## 11 · Oferta PF, ejercicio y crédito · 20/12/2026

Rama `feat/11-oferta-pf-ejercicio-credito` desde `504a5ea`. [Tarea](https://app.notion.com/p/42c61db7db7f813ab024da6b5baf40e6) y [ADR 0065](../explanation/adr-0065-oferta-pf.md). Migración aditiva y actualización de ModulesAndPermissionsSeeder. Sin variables nuevas. Chromium aislado verificó autorización, emisión, creación y ejercicio móvil. La continuación hasta firma, cambio de fecha, desembolso, primer pago y reverso se probó mediante integración de servicios y HTTP con evidencia sintética.

Revisión medium completa `504a5ea...80f6c9e`. Se corrigieron el control de Empresa en sustitución, la validación estricta de la aceptación y el permiso de actualización independiente de creación. Pest focal de esta corrección verificó 4 pruebas y 67 aserciones, incluidas renovación, devolución tras firma, pago y reverso. El anexo muestra el CAT efectivo o su motivo y la referencia de la oferta.

### Integración del 11

Integrado el 20/12/2026 mediante [PR #137](https://github.com/jata-imk/kronik/pull/137) en [4611be6](https://github.com/jata-imk/kronik/commit/4611be61af1e1f3d459ebbb7192083bb51106bc2). [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/50672640453) y [CI posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50673226497) aprobadas, incluida concurrencia en MariaDB. Despliegue y QA manual en VPS pendientes.

Revisión incremental medium `80f6c9e..9e715b0` sin hallazgos nuevos. En `9e715b0` el pre-push aprobó Vite, 385 Vitest y 1540 Pest (2 omitidas, 55327 aserciones). Las dos CI completaron los seis grupos E2E. Las pruebas concurrentes nuevas cubren autorización, emisión y creación del borrador. El resto de controles comerciales se ejercitó con pruebas focales, sin simular en MariaDB todas las carreras entre cambios de estado.

Siguiente incremento independiente [12 · Oferta y crédito PM](https://app.notion.com/p/42c61db7db7f81a1b0c1ee9929496807). Revisar dependencias 04, 06 y 11 y actualizar la base remota. Conservar la exclusión de SIC productivo y dinero real. Para VPS, José mantiene el acceso exclusivo. [Guía de QA](../how-to/emitir-y-recuperar-cotizaciones.md#comprobar-oferta-pf-en-qa).

## 12 · Crédito PM manual · 20/12/2026

Rama `feat/12-oferta-credito-pm-manual` desde `cb310cb`. [Tarea](https://app.notion.com/p/42c61db7db7f81a1b0c1ee9929496807) · [ADR 0066](../explanation/adr-0066-originacion-pm-manual.md) · [Guía de presentación](../how-to/presentar-originacion-pf-pm.md). Solicitud directa y oferta, representación conjunta, una copia, documentos del producto y respaldos para PF y PM. Sin migraciones, variables ni seeders operativos. El 13 conserva RCC PM y se añadió el [14 documental](https://app.notion.com/p/43c61db7db7f81e19f10d9171e1aba92).

Revisión medium completa `cb310cb...381885e`. En `21d34b8` se corrigieron los datos PF legados en plantillas PM y la comprobación de firmantes al reintentar. La incremental `381885e..21d34b8` detectó un cambio en la comparación de expedientes antiguos. En `9025d7b` se preservó la comparación original y se probó que un cambio real de razón social sigue detectándose. El aviso de la incremental `21d34b8..9025d7b` sobre el formato empresarial sin marcador solo afecta al commit local intermedio. Se contrastó con `cb310cb`, donde ese formato no existía. No se publicó ni se desplegó el commit intermedio por separado.

En `9025d7b` pasaron Vite, 386 pruebas Vitest, 1546 Pest (55 630 aserciones, dos omitidas en local) y 12 escenarios de Chromium aislado, incluidos el ejercicio móvil PF y el de PM con dos representantes. [Captura móvil sintética](../assets/originacion-12/representantes.png). Las pruebas HTTP y de servicios cubrieron la vía directa y desde oferta hasta contrato conjunto, desembolso QA, pago, reverso y reconstrucción de proyecciones. La omisión local de PDF se cubre en CI. La medición opcional de capacidad del tablero no se ejecutó.

### Integración del 12

Integrado el 20/12/2026 mediante [PR #138](https://github.com/jata-imk/kronik/pull/138) en [2d56203](https://github.com/jata-imk/kronik/commit/2d56203be22d617fae69e3eb8bf1c8b95af836c8). [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/50705129742) y [CI posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50705823623) aprobadas, incluida concurrencia en MariaDB. Despliegue y QA manual en VPS pendientes.

Para QA, José conserva el acceso exclusivo a la VPS. En una nueva política habilitar la evaluación manual de empresas y verificar los requisitos al aprobar y al reenviar. La suficiencia del poder y la presencia de todas las firmas requieren comprobación humana. Siguen abiertos los insumos de negocio del [04](https://app.notion.com/p/40561db7db7f81f684fef6872bff0641).

Siguiente entrega independiente [13 · RCC PM v2 en QA](https://app.notion.com/p/42c61db7db7f81ba8fbcf01ea2d15c4e). Actualizar la rama funcional antes de empezar. Sin SIC productivo ni operaciones con dinero real.

## 13 · RCC PM v2 · 21/12/2026

Rama feat/13-rcc-pm-v2-credito-empresarial desde 70062e5. [Tarea](https://app.notion.com/p/42c61db7db7f81ba8fbcf01ea2d15c4e). Activación confirmada por el usuario. Diagnóstico local contra CDC el 21/12 UTC con HTTP 200, historial y cuentas financieras y comerciales. Pruebas internas directas y desde oferta hasta cartera. Pendientes despliegue y QA manual en VPS. [ADR 0067](../explanation/adr-0067-rcc-pm-reutilizacion.md).

En 1a656ac se verificó el escenario oficial 01 con transporte local autorizado y una oferta sintética en SQLite en memoria. HTTP 200, dictamen, reutilización tras devolución, contrato, desembolso QA, pago, reverso y reconstrucción (140 aserciones, ejecución puntual separada de la suite sin red). No acredita coincidencia de identidad propia. Chromium aislado pasó 14 casos. Revisión medium 70062e5...1a656ac con cinco hallazgos sobre identidad, dictamen, vigencia histórica, incertidumbre y moneda. Corrección focal con 94 pruebas aprobadas.

Revisión 1a656ac..9fa2d22: se exige lectura de evidencia al dictaminar y se conserva el aviso y borrador si cambia el reporte. La prueba PF cubre reenvío, cambio de ingresos, cambio de identidad, fallo técnico y resultado posterior sin score. Focales PF y PM con 59 pruebas aprobadas. Suite local iniciada en 1a656ac durante la corrección con 1 557 aprobadas y dos omisiones (PDF Chromium y capacidad optativa), sin atribuir ese conteo al SHA final.

Revisión 9fa2d22..adf23a4: se vincula el borrador de Evaluación y PLD al ID de revisión actual y se prueban denegaciones de historial y de acceso al cliente al presentar el ID correcto. Pasaron ambas pruebas HTTP y los 16 casos del panel.

Incremental adf23a4..d962a4f sin hallazgos. En la segunda ejecución de Chromium el escenario RCC pasó y la oferta PF agotó la espera del folio. Ambos casos pasaron al repetirlos en SQLite nueva. Se excluyó la barra fija solo de la captura del componente para evitar superposición. [Escritorio](../assets/originacion-13/rcc-1280.png) y [móvil](../assets/originacion-13/rcc-390.png).

[PR #139](https://github.com/jata-imk/kronik/pull/139) en d094e51. Incremental limpia, 387 pruebas frontend y 1 560 backend aprobadas localmente (56 025 aserciones, dos omisiones). La [primera CI](https://github.com/jata-imk/kronik/actions/runs/50818193090) detectó un caso omitido en el grupo 1. Se activa el transporte SIC aislado junto al escenario de recorrido.

Integrado el 21/12/2026 mediante [PR #139](https://github.com/jata-imk/kronik/pull/139) en [dc105bd](https://github.com/jata-imk/kronik/commit/dc105bd2f8d04346a8abf32fb0b0b42b6aac7af0). [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/50822307469) y [CI posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50824253253) aprobadas con 15 trabajos cada una. En ef7f5e1, revisión incremental sin hallazgos, 13 pruebas de configuración de CI, 387 frontend y 1 560 backend aprobadas (56 025 aserciones, dos omisiones locales). Chromium local aprobó 13 de 14 y el caso de 768 px pasó al repetirlo tras ERR_NO_BUFFER_SPACE. Los seis grupos E2E y PDF pasaron en ambas CI.

Para QA aplicar la migración aditiva y SicsSeeder, actualizar la caché de configuración y reiniciar los workers. Sin variables nuevas. [Guía de presentación](../how-to/presentar-originacion-pf-pm.md). El incremento 14 y el barrido acumulado de los tres recorridos siguen pendientes. La VPS queda a cargo del usuario.

## 14 · Configuración documental y renovación económica · 21/12/2026

Rama `feat/14-configuracion-documental-perfil-economico` desde `6aec3ee`. [Tarea](https://app.notion.com/p/43c61db7db7f81e19f10d9171e1aba92) y [ADR 0068](../explanation/adr-0068-expediente-renovacion.md). Migración aditiva, sin variables ni seeders propios de instalación. En SQLite aislado pasaron 107 pruebas focales con 2 876 aserciones. Incluyen tres créditos sintéticos, confirmaciones, renovación documental, devolución y reconstrucción. Chromium local validó publicación, histórico y confirmación móvil. Se conserva por separado el resultado de sandbox del 13. No hubo conexión al proveedor para el 14.

La [presentación](../how-to/presentar-originacion-pf-pm.md) y el [despliegue y QA manual](../how-to/desplegar-originacion-pf-pm-qa.md) quedan a cargo del operador. La iniciativa sigue abierta.

Revisión manual de severidad media sobre `6aec3ee...7317d11`. Se detectaron avisos desactualizados al recargar parcialmente, sustitución involuntaria en la primera carga concurrente y admisión del modo de vigencia legado en requisitos nuevos. Se corrigieron junto con la lectura del participante bajo bloqueo y la consulta repetida del expediente al evaluar. Pasaron 22 pruebas backend (365 aserciones) y 17 de navegación. La revisión automática se ejecutó después mediante `codex review` en nivel medio.

[PR #140](https://github.com/jata-imk/kronik/pull/140). En `2347819` pasaron 1 570 pruebas backend con dos omisiones locales (PDF Chromium y capacidad optativa) y 387 de frontend. Tras reanudar la sesión se completó la revisión medium `6aec3ee...2347819`. Hallazgos corregidos en este cambio: un reenvío legado debe aplicar los nuevos requisitos del producto, la recepción automática debe conservar la opción de marcar vencimiento manual y la búsqueda de fechas desconocidas debe distinguir titular y tipo. Se añadieron pruebas de reserva agotada y pago y reverso con política posterior al desembolso. Los saltos del reloj de prueba requieren ejecutar la sincronización diaria antes de pagar. Pasaron en Chromium la configuración y el vencimiento manual, el checklist y la verificación visual de temas con sus respectivos datos aislados.

En `6f9f7a1` pasaron 1 574 pruebas backend, 56 432 aserciones y dos omisiones, más 387 pruebas frontend. La revisión incremental `2347819..6f9f7a1` encontró que el filtro no incluía poderes previos asociados a un representante de la empresa. Se alinearon listado y detalle y se comprobó que solo el instrumento elegido sirve al operar. Pasaron las 32 pruebas de configuración y expediente PM (1 141 aserciones), incluido el representante compartido por dos empresas.

[PR #140](https://github.com/jata-imk/kronik/pull/140) integrada en [7415d23](https://github.com/jata-imk/kronik/commit/7415d230fb248007b37893be30592856787748de). [CI de la PR](https://github.com/jata-imk/kronik/actions/runs/50897654500) y [CI posterior al merge](https://github.com/jata-imk/kronik/actions/runs/50898926186) aprobadas con 15 trabajos cada una, incluidos los dos grupos backend, la concurrencia en MariaDB, el PDF con Chromium y los seis grupos E2E. La revisión incremental medium `6f9f7a1..aafd824` no encontró defectos adicionales. La CI intermedia en `6f9f7a1` se canceló al actualizar la rama. En `aafd824` pasaron 1 575 pruebas backend con 56 468 aserciones y se ejecutaron aparte las dos optativas de PDF y capacidad (24 aserciones). También pasaron las 13 pruebas del contrato de CI.

### Barrido acumulado del 21/12/2026

Corte `b4de52ab6206858c203a6b58ec0bacecd4164bd9..7415d230fb248007b37893be30592856787748de` en `feat/comunicaciones-notificaciones`. Son 160 commits y 518 archivos de la rama compartida. El árbol del merge coincide con `aafd824` y `git diff --check` terminó sin incidencias. Se revisaron los padres de los merges y se contrastaron tareas 01–14, checklist, ADR 0054–0068, código y pruebas.

| Incremento | Integración en la rama funcional | Evidencia y verificación pendiente |
| --- | --- | --- |
| 01 · Arquitectura | [#117](https://github.com/jata-imk/kronik/pull/117) · bfc1b11 | ADR 0054, roadmap y seguimiento documental. Sin despliegue propio. |
| 02 · Identidad | [#121](https://github.com/jata-imk/kronik/pull/121) · 2000698 y [#124](https://github.com/jata-imk/kronik/pull/124) · 5d7c18f | José confirmó en VPS siete expedientes conciliados y escritura activa. Faltan altas, ediciones y consultas manuales PF/PM. |
| 03 · Captura comercial | [#125](https://github.com/jata-imk/kronik/pull/125) · fe636f7 | Incluido por ascendencia en el corte de Comunicaciones 9cd75a2 comunicado para QA. Falta validación funcional de prospectos, coincidencias y permisos. |
| 04 · Empresa | [#130](https://github.com/jata-imk/kronik/pull/130) · e96d9f6 | Expediente PM y controles de representación. Contrastar los cinco insumos solicitados al equipo al recibirlos. |
| 05 · Solicitud mínima | [#131](https://github.com/jata-imk/kronik/pull/131) · b3b8d29 | Conversión al crear el primer borrador, vinculación de expediente e identidad completa al enviar. |
| 06 · Participantes | [#132](https://github.com/jata-imk/kronik/pull/132) · fa30f05 | Aval reutilizado, garantías, roles y versión por revisión. |
| 07 · Simulación | [#133](https://github.com/jata-imk/kronik/pull/133) · 759e361 | Condiciones efectivas, opcionales, comisiones, impuestos y comparación. |
| 08 · Cotizaciones | [#135](https://github.com/jata-imk/kronik/pull/135) · 8ce2af9 | Folio, permisos, instantánea y recuperación del PDF privado. Queda contrastar el formato externo ofrecido si se recibe. |
| 09 · Continuidad financiera | [#134](https://github.com/jata-imk/kronik/pull/134) · 9f7e01d | Se integró antes del 08. Evidencia financiera, anexo, fiscalidad, calendario y cartera. |
| 10 · Preparación de oferta | [#136](https://github.com/jata-imk/kronik/pull/136) · f772973 | Política de reserva, propuesta y autorización exacta. |
| 11 · Oferta PF | [#137](https://github.com/jata-imk/kronik/pull/137) · 4611be6 | Ejercicio, reserva, versión retirada, cambio de fecha y nueva firma. |
| 12 · PM manual | [#138](https://github.com/jata-imk/kronik/pull/138) · 2d56203 | Empresa acreditada, política explícita, revisión de poderes y firma conjunta. |
| 13 · PM con SIC | [#139](https://github.com/jata-imk/kronik/pull/139) · dc105bd | Reutilización compatible por solicitud y consulta empresarial. HTTP 200 de sandbox con identidad oficial sintética, en la sesión del 13. |
| 14 · Expediente | [#140](https://github.com/jata-imk/kronik/pull/140) · 7415d23 | Requisitos generales y de producto, confirmaciones por rol, vigencia, renovación económica y avisos. |

**Validación del merge.** En `7415d23` pasaron 1 577 pruebas backend con 56 492 aserciones en 390,11 segundos, incluidas las dos optativas de Chromium y capacidad, y 387 de frontend en 102 archivos. En la primera ejecución con almacenamiento temporal faltaba el directorio `app/public` y fallaron tres pruebas de `ResetDevelopmentDataMinimalTest`. Se completaron los directorios del entorno aislado y se repitió toda la suite backend con SQLite en memoria, sin cambios de código.

**Interacciones.** De los 26 merges de primera línea, 15 pertenecen a la iniciativa, incluido el seguimiento #124. También entraron CI #116, Comunicaciones #118–120, #123 y #126–129, entornos #122 y la sincronización de main `e24f56e`. Se localizaron 47 archivos compartidos entre ambos grupos fuera de documentación, contando scripts y pruebas. Los puntos revisados fueron la derivación de QA desde APP_ENV, la consulta por razón social, los permisos por equipo y sucursal, los eventos de desembolso y pago, privacidad de SIC, la conservación de capturas históricas, catálogo y menú, las particiones de CI y el aislamiento E2E. El expediente no dispara envíos externos. Desembolso comprueba revisión, paquete y firma y sincroniza la proyección en su transacción. El barrido no cambia el motor financiero.

**Recorridos automatizados en QA aislada.** `CotizacionesTest` comprueba oferta PF con versión retirada, devolución por fecha, nuevo contrato, pago, reverso y comparación de las lecturas reconstruidas. La prueba de reserva agotada comprueba que renovar el perfil no la prolonga. `Clientes/ExpedienteMoralTest` ejecuta PM manual y PM RCC en variantes directa y desde oferta, con empresa acreditada, dos representantes, devolución por aval, Evaluación, PLD, firma conjunta, desembolso y cartera. La variante RCC usa simulación interna y comprueba reutilización tras reenvío. Cada caso se crea en su propia prueba y no deja crédito persistente en la VPS.

`ExpedienteHorizonte` publica reglas, renueva el archivo y confirma dos veces el perfil. `ParticipantesTest` cubre identidad de aval usada después como solicitante y reenvío de revisión legada. `SicQaTest` prueba reutilización PF compatible y descarte al cambiar la identidad. `TableroFinancieroTest` mantiene la lectura no disponible para un contrato sin política y prueba pagos y reversos con pendientes posteriores al desembolso. El PDF de los ciclos usa un renderizador de prueba. El renderizado real de Chromium, el PDF original y la concurrencia MariaDB tienen verificaciones separadas. No se repitió la llamada externa a Círculo.

**Rendimiento local.** Medición puntual en `aafd824` con SQLite en memoria, 1 000 clientes PF sintéticos sin ficha fiscal asociada y 750 metadatos de archivos. Con todos los expedientes incluidos, `ClienteListadoService::pagina` ejecutó ocho consultas para cada filtro de faltantes, próximos, vencidos, vigencia desconocida y perfil, en páginas de 10, 25 y 50. La medición cubre el servicio, no el tiempo total de navegador o MariaDB. La prueba optativa de tablero verificó por separado 100 créditos sintéticos de 12 cuotas, avance de día y reconstrucción.

**Pendientes de cierre funcional.** Tras el despliegue comunicado por José faltan los tres recorridos manuales completos en la VPS. Usar la [guía operativa](../how-to/desplegar-originacion-pf-pm-qa.md) y la [demostración](../how-to/presentar-originacion-pf-pm.md). Conservar los insumos de negocio del 04 y la muestra del 08 como contraste pendiente. Las casillas antiguas sobre la alternativa comercial y la futura emisión de PDF se interpretan con los ADR y pruebas ya integrados. La [tarea PF con FICO y PLD Check](https://app.notion.com/p/43d61db7db7f81b3b98bf013398582aa) sigue independiente. No se agregó otra entrega ni se habilitaron campos personalizados, SIC productivo o dinero real.
