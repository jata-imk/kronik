# Entrega 8 · Resumen y detalle del reporte SIC almacenado

## Aceptación QA — 01/12/2026

José confirma validadas en la VPS QA todas las tareas del recorrido, incluida
la lectura del reporte SIC almacenado de esta entrega. Se registra aceptación
general reportada, sin inferir consultas nuevas al proveedor ni un SHA instalado.
Esta confirmación supera los pendientes de aceptación de las entradas históricas.
[Seguimiento conjunto](qa-recorrido-usabilidad.md).

## Despliegue QA — 30/11/2026

Despliegue confirmado por el usuario en la VPS QA; [evidencia y límites](comunicaciones-notificaciones.md#despliegue-qa-confirmado-por-el-usuario--30112026).
SHA instalado aún no compartido. Falta recibir las anotaciones del usuario y
validar los escenarios SIC concretos; no se acreditan consultas al proveedor por
la confirmación de despliegue. Esta actualización supera los pendientes de
despliegue de las entradas históricas.

## Referencias

- Notion: [Kronik · Resumen SIC — medidor semicircular y detalle del reporte](https://app.notion.com/p/42761db7db7f81849c5dfb0ba3755dfe)
- Roadmap QA: [Kronik · Solicitud a desembolso](https://app.notion.com/p/42761db7db7f815e9f63ed56c8c4598b)
- Rama: `feat/sic-resumen-detalle` (base de trabajo `4799650`, integrada limpiamente sobre `0299a01`)
- PR integrada: [PR #107](https://github.com/jata-imk/kronik/pull/107) (squash en `main`: `96b0c4d`, commits previos `273a702`, `a8ce244`, `b91062e`, `58ede3c`)
- CI aprobado: [ejecución 46340991684](https://github.com/jata-imk/kronik/actions/runs/46340991684/job/141592357010) sobre `58ede3c`
- ADR relacionados: [ADR 0011](../explanation/adr-0011-integracion-sic-segura.md), [ADR 0022](../explanation/adr-0022-sic-qa-evidencia.md), [ADR 0043](../explanation/adr-0043-escenarios-sic-qa.md)
- Contratos y guías actualizados: [estado de la integración SIC](../reference/sic-estado-integracion.md#resumen-y-detalle-del-reporte-almacenado-entrega-8), [guía QA SIC](../how-to/qa-sic.md), [matriz de auditoría](../reference/auditoria-eventos.md)

## Objetivo

Rediseñar la lectura del reporte SIC almacenado con Vue, PrimeVue y el tema Kronik: priorizar estado, procedencia, fecha, modelo y score; trazar un medidor semicircular únicamente para modelos con escala documentada y selector cuando existan varios scores; habilitar tarjetas para abrir cuentas, domicilios y consultas con saldos por moneda, paginación y recuperación de posición y foco al volver al resumen; e integrar el recorrido desde la solicitud sin emitir nuevas consultas al proveedor.

## Estado actual

- Estado: integrado en `main` mediante PR #107 (`96b0c4d`) con CI completo aprobado; despliegue y aceptación QA confirmados por el usuario.
- Última actualización: 2026-12-01.
- Base comprobada: `origin/main` en `4799650` (integrado sobre `0299a01` sin conflictos).
- Escalas verificadas contra fichas oficiales de Círculo de Crédito antes de añadir el medidor:
  - **FICO Score** (`FICO`, `FICO Score`, `FICO Score v2`, `FICO Score 4`, `FICOSCORE`): escala documentada **300–850** (`SicEscalaScore`), sin bandas automáticas de riesgo inventadas; la aprobación sigue el flujo de originación.
  - **Fintech Score**, históricos de procedencia no verificada (`ambiente = null`) y modelos sin escala pública documentada: muestran valor numérico y nombre del modelo sin medidor.
- Cambios principales:
  - Backend: `SicEscalaScore` (catálogo de escalas documentadas), enriquecimiento de `SicResumen` (`scores`, `secciones_estado`, `saldo_actual_cero`, `saldo_vencido_cero` conservando claves previas), relación `SolicitudRevision::solicitud()` y `SicQuery::solicitudRevision()`, resolución de `volverSolicitud` validada por cliente y permiso en `HistorialCrediticioController`, y enlace directo «Ver resultado SIC» al `consulta_id` exacto desde `SolicitudRecorridoService::pistaSic()` cuando el frente SIC está cumplido y el actor tiene `read historial-crediticio`.
  - Frontend: `SicScoreGauge.vue`, `SicSectionCards.vue`, `SicSectionDetail.vue`, `resources/js/Utils/sicPresentacion.js`, rediseño de `HistorialCrediticio/Show.vue`, mejoras de contraste/estados en `ResumenSic.vue`, enlaces contextuales en `HistorialCrediticio/Index.vue` y `Solicitudes/Show.vue`, y estilos `.k-sic-*` en `resources/css/kronik.css` con tokens semánticos Kronik y soporte `@media (prefers-reduced-motion: reduce)`.
  - Auditoría: sin eventos nuevos; `consultas-sic.show` conserva `cliente.sic.evidence_viewed` (`SicEvidenceViewed`) sin payloads, y la navegación interna de secciones/modelos/paginación opera en memoria sobre evidencia almacenada. Justificado en [la matriz de auditoría](../reference/auditoria-eventos.md).

## Decisiones pendientes

- Si en el futuro un contrato productivo con Círculo de Crédito documenta una escala numérica formal o bandas aprobadas para Fintech Score u otro modelo, incorporarlas explícitamente en `SicEscalaScore` con pruebas.

## Evidencia

- Revisión independiente `/review medium` del 29/11/2026 contra `origin/main` (`4799650`) sobre `a8ce244`:
  - Detectó 5 hallazgos importantes y 5 menores: (1) medidor semicircular habilitado en históricos de procedencia no verificada (`ambiente = null`) que mencionaran `FICO`; (2) pérdida de códigos de bloqueo en multi-score cuando aparecían fuera del primer score y cruce de razones entre modelos; (3) renumeración e índices/keys inestables al filtrar cuentas por moneda; (4) ocultamiento de cobertura de cuentas en saldos en cero y resumen erróneo cuando todo el saldo vencido era ausente; (5) persistencia de paginación en `ResumenSic` al cambiar de consulta; (6) tarjetas de secciones visibles en estado `error` o `formato_desconocido`; (7) cadenas en blanco o arrays/objetos vacíos en campos del detalle y en `SicResumen`; (8) saldos vencidos negativos etiquetados como «Con saldo vencido»; (9) banner temporal omitido cuando todas las consultas carecen de fecha válida y `outline-none` en `#sic-detalle-titulo`; (10) pérdida del modelo de score seleccionado al entrar al detalle y volver al resumen.
  - Todos resueltos en `b91062e` con pruebas de regresión en backend, frontend y E2E.
  - Segunda pasada `/review medium` del 29/11/2026 sobre `b91062e` contra `origin/main` (`4799650`): los 10 hallazgos confirmados como resueltos y **cero hallazgos nuevos accionables**.
- Pruebas del 29/11/2026 (locales en `b91062e`/`58ede3c` y CI en GitHub):
  - **CI en GitHub ([ejecución 46340991684](https://github.com/jata-imk/kronik/actions/runs/46340991684/job/141592357010)):** aprobado (`success`) sobre MariaDB 11 — build, Vitest, guardas E2E, Pest completo, 4 pruebas de concurrencia, PDF real y 10 suites Playwright (incluida `sic-resumen-detalle.spec.js`).
  - **Pest completo local:** 1 089 pasadas, 2 omitidas (49 421 aserciones). Incluye 17 casos en `SicEscalaScoreTest`, 3 en `SicResumenTest` y 5 en `SicResumenDetalleTest` (ID exacto, histórico `ambiente = null` sin medidor aunque diga FICO, cero peticiones HTTP/cola al leer, recorrido desde solicitud, permisos y estados `sin_score`, `bloqueado` e `incierta`), además de `SicQaTest`, `SicEscenariosQaTest`, `SicActividadPresentacionTest`, `SicSafetyTest` y `SolicitudRecorridoTest`.
  - **Vitest completo local:** 79 archivos, 268 pruebas pasadas (incluye `HistorialCrediticio/Show.test.js` con 7 pruebas y `Solicitudes/Show.test.js`).
  - **Build, formato y guardas:** `npm run build` correcto; `vendor/bin/pint --test` aprobado en los 11 archivos PHP modificados/nuevos; `node --test tests/E2E/prepare-guards.mjs` 4/4 aprobadas; 196 documentos locales verificados sin enlaces rotos.
  - **Playwright E2E local (BD SQLite aislada y escenarios sintéticos, sin llamadas externas):**
    - `sic-resumen-detalle.spec.js` (`E2E_SIC_RESUMEN=true`): **3/3 pasadas** — recorrido integrado desde la solicitud al reporte voluminoso (14 cuentas en MXN/USD/UDI, 8 domicilios, 12 consultas, 3 modelos `FICO Score`/`FICO Score 4`/`Fintech Score`), paginación y filtro por moneda preservando `Cuenta 11`/`Cuenta 12`/`Cuenta 13`, recuperación de posición y foco al volver al resumen, regreso al checklist de la solicitud sin emitir peticiones `POST` al proveedor; estados `cero_registros`, `sin_score`, `bloqueado` (`E2`), `incierta` (operador vs lector), histórico de escala desconocida e histórico `ambiente = null` con payload `FICO` sin medidor por ID exacto, usuario sin permiso SIC (`403`); teclado, 390/768/1440 px, tema claro y oscuro y `prefers-reduced-motion: reduce` (`transitionDuration: 0s`) sin desborde horizontal.
    - `sic-qa.spec.js` (`E2E_SIC_FIXTURES=true`): **1/1 pasada**.
    - `recorrido-solicitud.spec.js` (`E2E_RECORRIDO_SOLICITUD=true`): **6/6 pasadas**.
- Capturas sintéticas de Playwright guardadas en `docs/assets/sic-resumen-detalle/`:
  - [resumen 1440 claro](../assets/sic-resumen-detalle/sic-resumen-1440-claro.png) · [resumen 1440 oscuro](../assets/sic-resumen-detalle/sic-resumen-1440-oscuro.png) · [cuentas paginadas 1440 claro](../assets/sic-resumen-detalle/sic-cuentas-detalle-1440-claro.png)
  - [resumen 390 claro](../assets/sic-resumen-detalle/sic-resumen-390-claro.png) · [resumen 390 oscuro](../assets/sic-resumen-detalle/sic-resumen-390-oscuro.png) · [cuentas 390 oscuro](../assets/sic-resumen-detalle/sic-cuentas-390-oscuro.png)
  - [bloqueado E2](../assets/sic-resumen-detalle/sic-bloqueado-1440-claro.png) · [incierto](../assets/sic-resumen-detalle/sic-incierta-1440-claro.png) · [histórico escala desconocida](../assets/sic-resumen-detalle/sic-historico-desconocido-1440-claro.png) · [sin score 390](../assets/sic-resumen-detalle/sic-sin-score-390-claro.png)
- Revisión visual de capturas: corregido icono `pi-cog` en etiqueta de simulación interna QA y `scroll-margin-top: 5.5rem` en la cabecera de detalle para despejar la barra superior fija al enfocar en móvil.
- Confirmación del usuario: despliegue QA terminado el 30/11/2026; validación de escenarios pendiente de sus anotaciones.
- Migraciones o seeders: sin migraciones ni variables de entorno nuevas. Se añadió el seeder aislado `E2eSicResumenSeeder` (solo bajo `APP_ENV=e2e` y `E2E_SIC_RESUMEN=true`) y su paso en `.github/workflows/ci.yml`.

## Siguiente paso

Revisar las anotaciones del usuario y validar en el entorno QA ya desplegado los escenarios de la sección «Consultar y revisar» de `docs/how-to/qa-sic.md`; registrar fecha, caso y resultado en esta nota y en Notion.

## Cierre

- Integrado en `main`: [PR #107](https://github.com/jata-imk/kronik/pull/107), squash `96b0c4d` (CI aprobado en `58ede3c`).
- Pendientes diferidos: validación manual de escenarios en el entorno QA desplegado; contratación y habilitación de SIC productivo siguen fuera de alcance.
