# Backlog 04 - Originación y solicitudes

## Referencias

- Notion: https://app.notion.com/p/3a061db7db7f81948d4ae8fa9118ac1d
- Coordinación: https://app.notion.com/p/3e161db7db7f817a8c89ec30767d4666
- Rama de entrega P4a: feat/formalizacion-paquete (base main c3a0170; PR #22 integrado).
- P4a: [PR #23](https://github.com/jata-imk/kronik/pull/23), implementación 35ab336.
  El estado de integración y los checks se consultan en el PR y en Notion.
- Configuración fiscal previa a P4b: [PR #24](https://github.com/jata-imk/kronik/pull/24),
  implementación ab99185. El estado de integración y CI se conserva en el PR y Notion.
- Proyección fiscal del simulador: [PR #25](https://github.com/jata-imk/kronik/pull/25),
  implementación 7f5a489. Consultar integración y CI en el PR y la iniciativa de Notion.
- PR: [P0 #17](https://github.com/jata-imk/kronik/pull/17), [P1 #16](https://github.com/jata-imk/kronik/pull/16), [P2 #18](https://github.com/jata-imk/kronik/pull/18).
- P3 parcial: [PR #19](https://github.com/jata-imk/kronik/pull/19), integrado.
- P3 aprobación: [PR #20](https://github.com/jata-imk/kronik/pull/20), integrado.
- ADR relacionados: 0010–0015, 0005–0009

## Objetivo

Ejecutar los incrementos aprobados del recorrido de solicitud a primer pago.
El alcance completo y las decisiones de producto permanecen en Notion.

## Estado actual

### Aceptación QA del roadmap — 01/12/2026

José confirma validadas en la VPS QA todas las entregas del recorrido, incluidas
las entregas 1–6, los ajustes de la PR #113 y la corrección documental de la PR
#114. Esta aceptación general reportada supera los pendientes de validación de
esas entregas en las entradas históricas. No se conoce el SHA instalado ni una
matriz individual nueva. Único ajuste posterior solicitado: tooltip PrimeVue del
botón Editar solicitud, todavía local. [Cierre y seguimiento](qa-recorrido-usabilidad.md).

### Despliegue QA de las entregas 1–6 — 30/11/2026

El usuario confirmó el despliegue a la VPS QA y compartió todas las migraciones
listadas como `Ran`, incluidas las dos de 2026-11-29 en el lote 19. La herencia
de políticas ya no tiene pendiente su migración. [Evidencia del despliegue y
límites](comunicaciones-notificaciones.md#despliegue-qa-confirmado-por-el-usuario--30112026).
El SHA instalado aún no fue compartido. Las referencias posteriores a despliegue
pendiente son históricas; queda revisar las anotaciones del usuario y validar
los escenarios concretos de las entregas, sin cerrar su aceptación por este reporte.

### Entrega 5 · Recorrido de solicitud a desembolso (stepper)

- Corte del 29/11/2026. Rama `feat/solicitudes-recorrido`, base `origin/main` `f6e3ed5`
  (Entregas 1–4 y 6 integradas), worktree aislado `output/recorrido-solicitud/worktree`.
  Commits `0e1af55` (implementación) y `1c86568` (revisión).
  [PR #105](https://github.com/jata-imk/kronik/pull/105). [Ficha de Notion](https://app.notion.com/p/42761db7db7f815e9f63ed56c8c4598b).
- Implementado: `SolicitudRecorridoService` deriva en el servidor las cinco etapas,
  el aviso único (devolución, bloqueo, vencimiento, cierre), la acción principal
  autorizada y «Quién lo resuelve»; en revisión publica los frentes paralelos de
  Documentos, SIC, Evaluación y PLD. Distingue aprobada, firma recibida, firma
  aceptada y desembolso registrado, y la etapa de origen de devoluciones y cierres.
  La política de la revisión sale de `evaluar()` (política conservada); `resumen()`
  solo orienta el enlace de configuración. `SolicitudRecorrido.vue` se integra en
  `PageHeader` (nuevo espacio inferior) de captura, detalle, contrato y desembolso.
  El detalle acepta `?enfocar=` con lista cerrada y enfoca checklist, dictámenes,
  resolución, resoluciones, revisión o estado. Se retiraron duplicados: «Siguiente
  paso» y aviso de vencimiento del detalle, CTA documental repetido, enlaces de
  crédito/desembolso y la lista «Tu siguiente paso» del contrato.
  Accesos nuevos: consulta SIC con la revisión exacta preseleccionada y pestaña de
  consentimientos del expediente con regreso a la solicitud.
  Contrato en [originación](../reference/originacion-solicitudes.md#recorrido-de-la-solicitud-entrega-5)
  y casos de QA en [la guía](../how-to/qa-credito-simple.md#51-comprobar-el-recorrido-de-la-solicitud).
- Auditoría: sin eventos nuevos; la derivación, la preselección y la pestaña son
  lecturas. Justificado en la [matriz](../reference/auditoria-eventos.md#acciones-sin-evento-adicional).
- Sin migraciones ni variables de entorno. Seeder E2E nuevo `E2eRecorridoSolicitudSeeder`
  (bandera `E2E_RECORRIDO_SOLICITUD`, base propia, incompatible con otros fixtures de
  originación) y paso de CI.
- Pruebas locales del 29/11/2026 en el worktree:
  - Pest: `SolicitudRecorridoTest` (16 casos tras la revisión: matriz de estados, dictamen adverso, lector, sucursal
    ajena, dual, revisión sin política aunque el producto ya la tenga, SIC y
    expediente, `enfocar`, sin actividad al consultar). Pest completo: 1063 pasadas
    y 2 omitidas (49 125 aserciones).
  - Vitest completo: 260 pasadas. `npm run build` y `vendor/bin/pint` correctos.
  - Playwright (`E2E_PORT=8018`): `recorrido-solicitud` 6/6 (acción documental y
    regreso al checklist con teclado, foco de dictámenes, vencida/devuelta/cierres,
    contrato→desembolso→crédito, cambios sin guardar, lector y matriz 390/768/1024/1440
    claro/oscuro sin desbordes). Regresiones: `solicitudes`, `solicitudes-dual`,
    `politica-originacion`, `bullet-ciclo`, `historico-ciclo` y
    `solicitudes-checklist-documental` en verde. `solicitudes-dual` ahora comprueba
    «Aprobada · firma pendiente» en el encabezado del contrato.
  - Capturas: [revisión 1440](../assets/recorrido-solicitud/recorrido-revision-1440-claro.png),
    [revisión 1024 con sidebar](../assets/recorrido-solicitud/recorrido-revision-1024-claro.png),
    [revisión 768 oscuro](../assets/recorrido-solicitud/recorrido-revision-768-oscuro.png),
    [revisión 390](../assets/recorrido-solicitud/recorrido-revision-390-claro.png),
    [vencida 390 oscuro](../assets/recorrido-solicitud/recorrido-vencida-390-oscuro.png),
    [devuelta 1440 oscuro](../assets/recorrido-solicitud/recorrido-devuelta-1440-oscuro.png),
    [contrato 1440](../assets/recorrido-solicitud/recorrido-paquete-1440-claro.png),
    [contrato 390 oscuro](../assets/recorrido-solicitud/recorrido-paquete-390-oscuro.png),
    [desembolso 768](../assets/recorrido-solicitud/recorrido-desembolso-768-claro.png) y
    [cancelada 1440](../assets/recorrido-solicitud/recorrido-cancelada-1440-claro.png).
- Observaciones del entorno local (Windows/XAMPP): `variables_order=GPCS` impide que
  `php -S` reciba `LARAVEL_STORAGE_PATH`, por lo que el fixture del checklist documental
  solo pasa con un ini adicional `variables_order=EGPCS` (`PHP_INI_SCAN_DIR`); es
  previo a esta entrega. Una corrida de la matriz mostró una página en blanco
  transitoria del servidor embebido; la repetición pasó completa.
- Límites: los perfiles reales de QA (capturista, revisor, especialistas) se cubren con
  permisos sintéticos; las etiquetas del recorrido son textos de producto pendientes
  de validación con operación.
- `/review medium` sobre `0e1af55` contra `origin/main`: 1 hallazgo importante y 6 menores,
  todos corregidos. Importante: un dictamen desfavorable (o PLD bloqueada) se mostraba como
  faltante y ofrecía registrar otro; ahora bloquea Revisión y orienta a devolver o rechazar.
  Menores: sin enlace al desembolso con aprobación vencida; tipo de acción documental
  explícito (`tipo`) en lugar de comparar la etiqueta; el enlace SIC exige también
  `viewAny` de clientes; «Administrador de la empresa» cuando falla `empresa`; ids sin
  `useId` (el rango de Vue admite < 3.5); se retiró `creditoId` sin uso del detalle y del
  contrato. Pest dirigido 143 casos, Vitest 260, build y E2E `recorrido-solicitud`,
  `solicitudes-dual` y `solicitudes-checklist-documental` reejecutados en verde.
- Ajustes de diseño pedidos por el usuario el 29/11/2026 tras revisar las capturas:
  banda propia a todo el ancho dentro de `PageHeader` (superficie de la tarjeta con
  borde superior); estado breve sin repetir la etapa ni el número de revisión
  («Faltan N tareas para aprobar»); «Siguiente paso» como enlace compacto con
  indicador; estados de una palabra y títulos más pequeños (una línea a 1024 px con
  sidebar); tareas como tarjetas con borde y sombra, estado solo con ícono y tooltip;
  colores unificados; avisos con `Message` de PrimeVue y textos cortos (sin
  variables de entorno); más área de hover en las etapas e íconos menores en móvil.
  Se retiraron los nombres de puestos fijos («Quién lo resuelve») del recorrido, del
  checklist de aprobación y del expediente, y el pendiente del checklist pasó a gris.
  Commit `0ed4436`. Pruebas tras los ajustes: Pest completo (hook pre-push) 1065 pasadas y
  2 omitidas, Vitest 262, E2E `recorrido-solicitud` 6/6,
  `solicitudes-dual` y `solicitudes-checklist-documental` en verde. La matriz recarga una
  vez si el servidor PHP local pierde un recurso (`ERR_NO_BUFFER_SPACE` en Windows).
- Integrado en `main` el 29/11/2026 mediante el
  [commit `bf1c17d`](https://github.com/jata-imk/kronik/commit/bf1c17d)
  (squash de la [PR #105](https://github.com/jata-imk/kronik/pull/105), head revisado `24340e6`),
  con [CI aprobado](https://github.com/jata-imk/kronik/actions/runs/46320136033). `main` no había
  avanzado desde `f6e3ed5`, así que no hubo rebase. Sin migraciones. Despliegue y validación en QA pendientes.
- Siguiente paso: desplegar (`npm run build` en el servidor; sin migraciones) y seguir la sección 5.1
  de la guía de QA registrando fecha, folio, perfil y resultado.

### Entrega 6 · Fechas editables del recorrido

- Corte del 29/11/2026. Rama `feat/solicitudes-fechas-captura`, base rebasada sobre
  `origin/main` `6aa6254` (Entregas 1–4 integradas, incluida PR #102).
  [PR #103](https://github.com/jata-imk/kronik/pull/103).
  [Tarea de Notion](https://app.notion.com/p/41361db7db7f81f5ad52d7df919dee99)
  (permanece en `Doing` por la QA manual pendiente de captura histórica).
- Implementado:
  - **Solicitud nueva y edición (`fecha_estimada`):** `SolicitudController::create()`
    propone `fechaEstimadaInicial` calculada en servidor con `FechaEmpresa::hoy()`
    (zona horaria de la Empresa, independiente del navegador). `SolicitudController::edit()`
    no propone fecha alguna. `Solicitudes/Form.vue` (tocado únicamente en el campo de
    fecha estimada y su valor inicial, conservando intacto Destino opcional) usa
    `InputText` de PrimeVue (`type="date"`) con error en línea (`aria-invalid` y
    `aria-describedby`), conserva lo seleccionado al editar, reabrir un borrador
    (con fecha o vacío) y ante errores de validación, sin activar falsos cambios sin guardar.
  - **Copia firmada (`fecha_firma` y PDF):** prevalece la especificación vigente;
    la fecha de firma inicia vacía para captura explícita desde el documento y limpia
    sus valores predeterminados al abrir/completar recepción (evitando que Inertia
    reutilice la fecha de un intento previo). `SolicitudPaqueteController::show()` expone
    `fechaFirmaMin` (`generado_en` en zona de la Empresa) y `fechaFirmaMax`
    (`FechaEmpresa::hoy()`), incluidos en el `router.reload` parcial de `Paquete.vue` al
    terminar el PDF. `SolicitudFirmaPanel.vue` muestra la indicación visible de cotejo,
    reutiliza `DocumentFileInput` en modo exclusivo PDF respetando `DOCUMENTOS_MAX_UPLOAD_KB`
    y muestra los errores de `archivo`, `fecha_firma` y `confirmacion_qa` junto a cada
    campo. `SolicitudFirmaService::recibir()` asigna el error de fecha fuera de rango a
    `fecha_firma` y el de PDF igual al original a `archivo`; `RecibirSolicitudFirmaRequest`
    expone atributos y mensajes claros en español sin `validation.*`.
  - **Desembolso (`fecha_desembolso`):** `Creditos/Desembolso.vue` conserva la fecha
    efectiva de la tabla firmada en modo lectura (`readonly`, `aria-readonly="true"`),
    añade ayuda explícita separando fecha efectiva y registro/auditoría reales, y
    presenta errores en línea por campo (incluida `confirmacion_historica`). Se
    conservan intactos los vencimientos opcionales del expediente (`vence_en: null`),
    la sincronización de proyecciones con `ProyeccionCreditoService` y las decisiones
    del [ADR 0045](../explanation/adr-0045-fechas-efectivas-captura-historica.md) (sin cambios).
  - Contratos y guías: [originación](../reference/originacion-solicitudes.md#fechas-editables-del-recorrido),
    [guía de crédito simple](../how-to/qa-credito-simple.md#3-crear-y-completar-la-solicitud),
    [guía de firma digitalizada](../how-to/qa-firma-digitalizada.md),
    [guía operativa de desembolsos históricos](../how-to/qa-desembolsos-historicos.md)
    y [Agent Note de desembolsos históricos](desembolsos-historicos.md).
- Auditoría: sin eventos nuevos. Proponer un valor inicial en `GET /solicitudes/create`
  es una lectura sin mutación de negocio (verificado en Pest). Se mantienen
  `solicitud.created`, `solicitud.updated`, `solicitud.signature_received`,
  `solicitud.signature_reviewed` y `credito.disbursed` con timestamps reales en
  `created_at`, actor, sujeto, sucursal y sin fugas de fechas civiles, referencias o
  contenido documental en metadatos generales. La matriz no cambia.
- Sin migraciones, seeders operativos ni nuevas variables de entorno.
- Pruebas locales del 29/11/2026 sobre el worktree aislado `output/fechas-captura/worktree`
  (puerto E2E `8017`, SQLite nueva por corrida):
  - Regresiones Pest iniciales confirmaron 4 fallos esperados antes de implementar
    (`fechaEstimadaInicial`, `fechaFirmaMin`/`fechaFirmaMax`, clave `fecha_firma` y clave
    `archivo`) y cobertura del desembolso día 10 registrado el día 15.
  - Pest completo antes del rebase: 1039 pasadas y 2 omitidas (48 667 aserciones);
    revalidado tras rebase sobre `6aa6254` junto con `OriginacionPoliticaProductoTest`.
    `vendor/bin/pint --test` aprobado.
  - Vitest completo y `npm run build` aprobados tras la revisión y el rebase sobre `6aa6254`.
  - Playwright E2E (`E2E_PORT=8017`): `solicitudes.spec.js` (zona horaria en día distinto a
    `America/Mexico_City`, conservación ante error de validación y reapertura de borrador
    vacío/editado, teclado y 390 px), `contexto-sucursal.spec.js` (3/3),
    `historico-ciclo.spec.js` (ambas políticas Bullet con PDF real, firma vacía con cotejo
    y errores junto al campo, desembolso histórico `readonly` y 390 px),
    `bullet-ciclo.spec.js` y `solicitudes-dual.spec.js` aprobados.
  - Capturas móviles sintéticas (390 px):
    [nueva solicitud](../assets/fechas-captura/solicitud-fecha-captura-mobile.png),
    [recepción de firma con cotejo](../assets/fechas-captura/firma-cotejo-mobile.png) y
    [desembolso histórico](../assets/fechas-captura/desembolso-historico-drawer-mobile.png).
- `/review medium` contra `origin/main` (`062da45`): 0 hallazgos P0/P1, 2 P2 y 3 P3, todos
  resueltos antes de integrar: `aria-invalid` y `aria-describedby` en `DocumentFileInput`,
  selección dinámica de zona horaria distinta las 24 horas en `solicitudes.spec.js`
  (`Pacific/Kiritimati` o `Pacific/Pago_Pago`), `aria-describedby` en checkboxes de firma y
  desembolso, limpieza/validación inmediata de `referencia` en `Desembolso.vue` y prueba de
  promoción de `defaults` de Inertia + rotación de `idempotency_key` en `SolicitudFirmaPanel.test.js`.
  Vitest, build, `solicitudes.spec.js` e `historico-ciclo.spec.js` reejecutados en verde
  tras las correcciones.
- Límites: la aceptación financiera de captura histórica, pagos, mora, reversos y ambas
  políticas Bullet mantiene su seguimiento propio; el despliegue en VPS y la QA manual
  quedan pendientes tras integrar.
- Integrado en `main` el 29/11/2026 mediante el
  [commit `e454374`](https://github.com/jata-imk/kronik/commit/e454374578c7deacf798afd07b33005cbd897f33)
  (squash de la [PR #103](https://github.com/jata-imk/kronik/pull/103), rama
  `feat/solicitudes-fechas-captura`, head revisado `938c6b6`), con
  [CI aprobado](https://github.com/jata-imk/kronik/actions/runs/46244968661).
  Despliegue en VPS y validación manual en QA pendientes.
- Siguiente paso: tras desplegar en QA, verificar en navegador la propuesta de fecha
  empresarial (`FechaEmpresa::hoy()`), la conservación al editar/reabrir/fallar validación,
  la firma con fecha anterior a hoy y cotejo explícito con errores junto al campo, y el
  desembolso histórico día 10 registrado el día 15 siguiendo
  [qa-credito-simple](../how-to/qa-credito-simple.md#3-crear-y-completar-la-solicitud) y
  [qa-desembolsos-historicos](../how-to/qa-desembolsos-historicos.md). La ficha de Notion
  permanece en `Doing` hasta completar la QA manual de la captura histórica.

### Entrega 4 · Política de originación dentro del producto

- Corte del 29/11/2026. Rama `feat/originacion-politica-producto`, base `origin/main`
  `062da45` (Entregas 1–3 integradas). [Tarea de Notion](https://app.notion.com/p/41361db7db7f811e8bbec7b48ca23e58),
  sección «Especificación vigente · Entrega 4». Se trabajó en paralelo con la Entrega 6
  (otro worktree); no se tocaron sus archivos.
- Implementado: pestaña «Originación» de solo lectura en el editor de la versión
  (`ProductoOriginacionTab`), con estado pendiente/vigente y enlace autorizado.
  En la página de la política, perfiles «Individual · revisión manual» y «Dual · SIC
  integrado» que solo preparan modalidad y SIC; «Heredar política anterior» para la
  primera política de una versión, con aviso de límite fuera de rango antes de
  guardar y confirmación propia que identifica origen y destino. Sin campo de
  referencia en altas; la referencia histórica se consulta. «Instrucciones de
  evaluación» opcional en «Opciones avanzadas» con `FieldHelp`. Aviso de envío sin
  política en la captura (mensaje de `resumen()`, sin editar `Form.vue`) y en el
  detalle junto a «Enviar a revisión». Contrato en
  [originación](../reference/originacion-solicitudes.md#política-de-originación-dentro-del-producto-entrega-4);
  decisión en [ADR 0049](../explanation/adr-0049-politica-originacion-en-producto.md).
- Laravel y Vue aceptan los mismos datos: `referencia_validacion` fuera de las
  reglas (no se persiste), `criterio_capacidad` `nullable|max:1000` y vacío como
  `null`, `origen_politica_id` validado bajo bloqueo en el servicio.
- Migración aditiva `2026_11_29_000000_add_origen_politica_id_to_originacion_politicas`
  (nullable, FK restrictiva). Seeder E2E aislado `E2ePoliticaOriginacionSeeder` con
  la bandera `E2E_POLITICA_ORIGINACION` y paso propio en CI. Sin variables nuevas.
- Auditoría: nuevo `originacion.politica_inherited`, emitido en lugar de
  `politica_created` al heredar (un evento por alta, `related` a la política creada,
  sin condiciones ni textos). Perfiles e instrucciones no son acciones nuevas;
  justificado en la [matriz](../reference/auditoria-eventos.md).
- Estado para el stepper (Entrega 5): `OriginacionPoliticaService::resumen()` publica
  `estado`, `politica_id`, `version_retirada` y `herencia_disponible`, además de los
  campos previos; ver la tabla del contrato en la referencia.
- Pruebas locales del 29/11/2026 sobre el árbol de trabajo: las regresiones de Pest
  nuevas (`OriginacionPoliticaProductoTest`, 10 casos) cubren perfiles con
  instrucciones vacías, permiso para confirmar, herencia v1/P2 → v2/P1 con tope
  fuera de rango, orígenes inválidos, política nueva en la misma versión, versión
  retirada, y envío sin política → configuración → devolución → reenvío →
  aprobación sin instrucciones. Pest completo tras la revisión: 1046 pasadas y 2 omitidas
  (48 738 aserciones; en serie, como el hook pre-push). Vitest completo: 244 pasadas. Build correcto.
- Playwright con SQLite aislada y `E2E_PORT=8016`: `politica-originacion` (3 casos:
  pestaña y perfil dual con teclado y ayuda «?», herencia con tope fuera de rango y
  referencia histórica, lector sin gestión a 390/768/1440 px en claro y oscuro).
  `consulta-versiones`, `productos-crediticios` y `solicitudes` pasan (7 casos);
  se ajustaron porque capturaban los campos retirados. Capturas:
  [pestaña pendiente](../assets/politica-originacion/pestana-originacion-pendiente.png),
  [herencia con tope fuera de rango](../assets/politica-originacion/herencia-tope-fuera-de-rango.png)
  y [consulta a 390 px oscuro](../assets/politica-originacion/politica-consulta-390-oscuro.png).
- `/review medium` sobre `953f2f3` contra `origin/main`: 5 hallazgos menores. Corregidos
  4: la consulta del producto enlaza la política solo en modo consulta (la página
  ofrece «Crear política» a quien gestiona); `resumen()` calcula la herencia
  disponible con una sola consulta `exists()`; el servidor acepta como origen solo
  la vigente de la versión anterior más reciente con política (nueva prueba v1/v2/v3);
  el detalle de una solicitud con versión retirada sin política orienta a elegir otra
  versión. No se cambia el quinto: la actividad de herencia no guarda el ID de origen
  porque la lista de metadatos permitidos admite un solo `related` (la política creada);
  el origen queda en `origen_politica_id` del registro de dominio, como indica la matriz.
- Límites: los perfiles no traen valores operativos hasta que operación los apruebe.
  La herencia ofrece y acepta solo la versión anterior más reciente con política. El
  aviso de tope compara en el navegador con el rango de la versión; el servidor decide.
- [PR #102](https://github.com/jata-imk/kronik/pull/102), commits `953f2f3` y `d869013`.
- CI de `d869013`: falló solo la medición de desborde a 390 px en Linux, tomada mientras
  el sidebar animaba el cambio a móvil (la captura lo muestra a medio cerrar). La prueba
  ahora espera el layout estable con `expect.poll`; si el desborde fuera real, seguiría fallando.
- Integrado en `main` el 29/11/2026 mediante el
  [commit `6aa6254`](https://github.com/jata-imk/kronik/commit/6aa6254)
  (squash de la PR #102), con [CI aprobado](https://github.com/jata-imk/kronik/actions/runs/46242995345)
  sobre `1fa93ae`. `main` no había avanzado desde `062da45`, así que no hubo rebase.
  La migración `origen_politica_id` se aplica en el despliegue. Despliegue y
  validación en QA pendientes.
- Siguiente paso: desplegar con `php artisan migrate` y seguir
  [los casos de QA](../how-to/qa-credito-simple.md#13-política-de-originación-dentro-del-producto),
  registrando fecha, entorno y resultado. La Entrega 5 · Stepper puede comenzar y
  debe consumir el estado de `OriginacionPoliticaService::resumen()` según
  [el contrato](../reference/originacion-solicitudes.md#contrato-de-estado-para-el-stepper-entrega-5).

### Entrega 3 · Destino del crédito opcional

- Corte del 29/11/2026. Rama `feat/solicitudes-destino-opcional`, base `origin/main`
  `4e1b774` (Entregas 1 y 2 integradas). [Tarea de Notion](https://app.notion.com/p/42761db7db7f8158b124e6dcd1bfc36f).
  Commits `29ba68d` y revisión posterior. [PR #101](https://github.com/jata-imk/kronik/pull/101).
- Implementado: `SolicitudService::enviar()` exige `REQUERIDOS_ENVIO` (sin destino).
  `CAMPOS` conserva destino para guardar, para el hash de idempotencia y para
  `snapshot.condiciones`, donde la clave existe con `null` si falta. La validación
  `nullable|string|max:2000` y su mensaje en español no cambian. El detalle cuenta
  6/6 datos obligatorios y muestra «Destino: …» solo con valor. El anexo QA omite
  la línea vacía. El formulario mantiene la etiqueta, añade «Opcional» y la ayuda
  `FieldHelp`. Contrato en [originación](../reference/originacion-solicitudes.md#destino-del-crédito).
- Auditoría: sin eventos nuevos. Envío y reenvío siguen emitiendo `solicitud.submitted`.
  Captura y corrección emiten `solicitud.updated`; devolución, `solicitud.returned`.
  La opcionalidad no crea una acción ni cambia los metadatos, y el destino no llega
  a la bitácora. La matriz no cambia.
- Sin migraciones, seeders ni configuración.
- Pruebas locales del 29/11/2026 sobre el árbol de trabajo de la rama. Las
  regresiones de Pest fallaban antes del cambio del servicio: recorrido sin
  destino, destino tras devolución, dato requerido faltante y anexo. Pest completo:
  1036 pasadas y 2 omitidas (48 533 aserciones). Vitest completo: 228 pasadas
  (229 tras la revisión).
  Build correcto. Playwright con SQLite aislada pasó `solicitudes`, `contexto-sucursal`,
  `bullet-ciclo` y `historico-ciclo`.
- Cobertura de Playwright: revisión 1 sin destino, 6/6, ayuda con Enter y Escape
  y retorno del foco. A 390 px usa un contexto táctil: toque en «?» sin desplazamiento
  horizontal. Tras la devolución, captura el destino y lo muestra en el detalle.
  `bullet-ciclo` e `historico-ciclo` usan ahora `exact: true` porque «Ayuda: Destino
  del crédito» también coincide con la etiqueta. [Escritorio](../assets/destino-opcional/solicitud-captura-desktop.png)
  y [móvil](../assets/destino-opcional/solicitud-destino-ayuda-mobile.png).
- `/review medium` contra `origin/main` dejó 4 hallazgos menores, todos corregidos.
  El contexto táctil del E2E ahora usa los stubs externos y la verificación de
  consola, y se cierra en `finally`. Se reforzó una aserción de Vitest que no podía
  fallar. El indicador trata como pendientes los valores ausentes o con solo espacios,
  igual que `blank()`. El error de longitud aparece junto al campo con `aria-invalid`
  y `aria-describedby`. La lista de campos obligatorios del detalle sigue duplicando
  la del servidor, que es el que decide al enviar; queda señalado en el código.
- Límites: el exceso de 2000 caracteres solo se prueba en el servidor y en el
  componente, porque el `maxlength` del navegador impide escribirlo. El toque usa
  emulación táctil de Chromium, no un dispositivo físico.
- Coordinación: la Entrega 6 · Fechas retoma `Solicitudes/Form.vue` después de
  integrar esta entrega.
- Integrado en `main` el 29/11/2026 mediante el
  [commit `c3e12c2`](https://github.com/jata-imk/kronik/commit/c3e12c2)
  (squash de la PR #101), con [CI aprobado](https://github.com/jata-imk/kronik/actions/runs/46235536489)
  sobre `28656aa`. Despliegue y validación en QA pendientes.
- Siguiente paso: después de desplegar en QA, seguir los casos de destino de
  [la guía](../how-to/qa-credito-simple.md#3-crear-y-completar-la-solicitud): sin destino
  con devolución y reenvío, destino capturado tras una devolución, dato faltante,
  teclado y teléfono. La Entrega 6 · Fechas puede retomar `Solicitudes/Form.vue`
  desde `c3e12c2`.

### Entrega 2 · Evaluación y PLD con captura breve

- Corte del 28/11/2026. Rama `feat/dictamenes-captura-breve`, base `origin/main`
  `8cc1852` (Entrega 1 integrada). [Tarea de Notion](https://app.notion.com/p/42761db7db7f8119bf52c48d59d524ab).
  Commits `ce01576` y `763b842` (revisión). [PR #100](https://github.com/jata-imk/kronik/pull/100).
- Implementado: Evaluación captura Resultado y Comentario; PLD, Resultado, Riesgo
  y Comentario. El comentario se recorta y solo es obligatorio para Desfavorable
  o Bloqueada, sin mínimo y con máximo de 4000. PLD Sin observaciones conserva
  la exigencia de riesgo determinado. Metodología y Fuentes salen de la captura y
  el servidor las ignora; los históricos las conservan y muestran con permiso.
- El formulario parte vacío, muestra el antecedente en lectura con autor, fecha
  y revisión, y la ayuda «?» de `FieldHelp`. La sugerencia cambia con el resultado
  sin tocar lo escrito. Si la política conserva criterio de capacidad, Evaluación
  lo muestra como ayuda. Contrato en [originación](../reference/originacion-solicitudes.md#captura-del-dictamen).
- Auditoría: sin eventos nuevos. La acción sigue siendo `solicitud.assessment_recorded`
  con `dictamen_id` y revisión; las pruebas confirman que el comentario, la
  metodología y las fuentes no llegan a la bitácora ni a las props operativas.
- Sin migraciones, seeders operativos ni configuración. El seeder E2E dual y los
  fixtures dejaron de enviar metodología y fuentes.
- Pruebas locales del 28/11/2026 sobre el árbol de trabajo de la rama: Pest completo,
  1031 pasadas y 2 omitidas (48 425 aserciones); Vitest completo, 223 pasadas
  (15 del panel). Build correcto. Playwright con SQLite aislada pasó
  `solicitudes`, `bullet-ciclo`, `historico-ciclo`, `solicitudes-dual` y
  `solicitudes-checklist-documental`. Cubre comentario vacío y solo espacios,
  ayuda con Enter y Escape, ancho de 390 px sin desplazamiento horizontal y
  antecedente sin selección. [Escritorio](../assets/dictamenes-captura-breve/dictamen-captura-desktop.png)
  y [móvil](../assets/dictamenes-captura-breve/dictamen-antecedente-mobile.png).
- `/review medium` contra `origin/main` sin hallazgos bloqueantes. Se corrigieron
  errores que seguían visibles tras corregir el campo, el recorte Unicode del
  servidor, una consulta innecesaria y los nombres globales de atributos. No se
  añadió mínimo al comentario obligatorio: la especificación pide aceptar una
  explicación breve sin mínimo artificial.
- Límites: en móvil la ayuda se abrió con puntero emulado, no con un dispositivo
  táctil. `pest --parallel` falla en pruebas SIC que usan helpers de otro archivo;
  la ejecución secuencial pasa. En Windows, el servidor E2E no aplica
  `LARAVEL_STORAGE_PATH` y el checklist documental exige que la imagen sintética
  del fixture exista en `storage/framework/testing/dual/checklist`. Ninguno de
  estos límites procede de esta entrega.
- Integrado en `main` el 29/11/2026 mediante el
  [commit `e9e6396`](https://github.com/jata-imk/kronik/commit/e9e6396d3f46946166777734e07c43b1a29ac911)
  (squash de la PR #100) con [CI aprobado](https://github.com/jata-imk/kronik/actions/runs/46231527293).
  Despliegue y validación en QA pendientes.
- Siguiente paso: después de desplegar en QA, recorrer con
  roles separados de Evaluación y PLD: Favorable y Sin observaciones sin comentario,
  Desfavorable y Bloqueada con explicación breve, sustitución de un documento y
  nueva revisión con consulta del antecedente, en escritorio y móvil.

### Entrega 1 · Checklist accionable para documentos requeridos

- Corte del 28/11/2026. Rama `feat/solicitudes-checklist-documental`, base
  `217acef`, código verificado en `61d9879`. [Tarea de Notion](https://app.notion.com/p/42761db7db7f815e9f63ed56c8c4598b).
  [PR #99](https://github.com/jata-imk/kronik/pull/99).
- Implementado el acceso desde la revisión a cualquier tipo requerido por la
  política conservada, con carga, revisión o consulta según estado y permiso.
  El regreso solicita el mismo folio al servidor y enfoca los requisitos.
- Se reutilizan los eventos de recepción, visualización y validación. El regreso
  y la apertura de la sección por sí solos no representan nuevos actos de negocio.
- Pest dirigido en `61d9879` pasó 6 casos y 282 aserciones. Cubre carga,
  autorización, documento ajeno, vigencia, versiones sustituidas, revisión
  archivada, auditoría y conservación de ambos dictámenes. La suite completa
  en `706892e` pasó 1023 pruebas, 2 omitidas y 48 267 aserciones.
- Vitest pasó 211 pruebas en `6af70bc`. Build en `1f795bd` y Playwright en
  `61d9879` pasaron con SQLite y archivos aislados, folio sintético `MTZ-SOL-000001`,
  operador y lector, teclado y móvil a 390 px. Playwright MCP confirmó la lectura
  y el foco de retorno en el escenario móvil. [Escritorio](../assets/checklist-documental/checklist-escritorio.png)
  y [móvil](../assets/checklist-documental/comprobante-validado-movil.png).
- La revisión `medium` contra `217acef` motivó correcciones de permisos y
  versiones bajo bloqueo, anclaje a la revisión de origen, aislamiento E2E
  y consulta de faltantes históricos. La revisión final de `61d9879` no dejó
  hallazgos abiertos. La sustitución concurrente se verificó
  por intercalado en SQLite. Queda la comprobación con dos sesiones en MySQL
  de QA.
- Integrado en `main` el 28/11/2026 mediante el
  [commit `91ced4a`](https://github.com/jata-imk/kronik/commit/91ced4a3107f4893164e1f6af960d0d060c4d6fe).
  [CI de la PR #99 aprobado](https://github.com/jata-imk/kronik/actions/runs/46226611389).
- Despliegue y validación en QA pendientes. La entrega no requiere migraciones,
  seeders operativos ni configuración de producción.
- Tras desplegar en QA, probar con una solicitud sintética en revisión con
  INE recibida y comprobante de domicilio faltante. Repetir con operador y
  lector, incluida la sustitución desde otra sesión. Registrar fecha, folio
  sintético y resultado en esta nota y en Notion.
- Continuidad del roadmap. La [Entrega 2 · Evaluación y PLD con captura breve](https://app.notion.com/p/42761db7db7f8119bf52c48d59d524ab)
  parte del `main` remoto con la Entrega 1 integrada.

### Seguimiento previo del backlog

- Actualización 10/10/2026: P0–P6 integrados (P5 PR #28, P6 PR #29). Base main b988273. Continúa P7 SIC QA y P8 anticipos/liquidación; 2FA y revisión manual aprobadas. Las entradas siguientes son históricas.

## Seguimiento histórico

- Estado: en progreso
- Última actualización: 2026-09-29
- Último punto estable: main 78f3cd5, PR #27 integrado y CI aprobado.
- Continuación actual P5: `feat/creditos-desembolso`; ejecución registrada en
  [Agent Note 07](07-amortizacion-pagos-cobranza.md). Firma P4b entregada.
- Entrega anterior: `feat/formalizacion-firma`, recepción PDF privada y revisión
  manual independiente. Aceptar conserva formalización QA inmutable; rechazar
  permite otra copia sin borrar evidencia. ADR 0018 y guion
  `docs/how-to/qa-firma-digitalizada.md`. La interfaz lo llama «Contrato y tabla
  de pagos». P5/P6 aún pendientes; no se habilita dinero ni se toca la VPS.
  Migración aditiva `2026_09_29_000000_create_solicitud_firmas_table`, permisos
  `receive signature solicitudes` / `review signature solicitudes` sin asignación
  automática y `ORIGINACION_FIRMAS_QA_HABILITADAS=false` por defecto.
  Verificación local: 262 backend / 2044 aserciones / 1 omitida preexistente,
  78 frontend; E2E dual completo con PDF real, rechazo, nueva copia y aceptación.
  Corregido reinicio de dictamen/confirmaciones entre copias; cubierto por E2E.
  Build, Pint y diff-check aprobados. Capturas escritorio/móvil inspeccionadas;
  no desbordamiento horizontal. Evidencia en `docs/assets/firma-qa-*`.
- Entrega anterior: `feat/paquetes-fiscalidad`. Nuevos paquetes QA congelan
  la proyección fiscal de la revisión/version aprobada; históricos conservan
  formato y reintentos. Actualización de ADR 0015 y guion del paquete. Sin nuevas
  migraciones, permisos o banderas; firma y formalización siguen pendientes.
  Verificación: 248 backend / 1816 aserciones / 1 omitida preexistente, 74 frontend,
  E2E dual con PDF real aprobado; build, Pint y diff-check aprobados. Playwright MCP
  confirmó ajuste móvil sin desbordamiento tras transición del layout. Capturas
  en `docs/assets/paquete-fiscal-*`; sin VPS ni base de datos predeterminada.
- Continuación fiscal: main 3e1377c, PR #24 integrado. Rama
  `feat/simulacion-impuestos`: proyección fiscal explícita del simulador;
  ADR 0017 y guion con lista profesional `docs/how-to/qa-simulacion-fiscal.md`.
  No cambia paquetes QA, no firma ni habilita dinero. Verificación local:
  245 backend / 1759 aserciones / 1 omitida existente; 73 frontend; 3 E2E Productos;
  build, Pint y diff-check aprobados. Capturas Playwright headless escritorio/móvil,
  sin desbordamiento. MCP no pudo iniciar Chrome; se usó el navegador del runner.
- Continuación: feat/productos-fiscalidad, configuración fiscal previa a P4b.
  ADR 0016 y `docs/how-to/configurar-fiscalidad-productos.md`. Configuración
  independiente por interés/comisión, uso QA/institucional, validación y snapshots.
  No calcula impuestos, no firma y no habilita dinero; paquetes QA sin cambios.
- P4a implementado y verificado localmente en #23: paquete QA por aprobación, snapshot cifrado, contrato/anexo
  informativo, PDF privado, revalidación e idempotencia. ADR 0015 y guion
  `docs/how-to/qa-paquete-contractual.md`. Cálculo fiscal aún no implementado: no
  asumir exención/tasa cero ni promover estos PDF QA a contratos operativos.
- Usuario autoriza merge autónomo de los próximos PR una vez verificados.
- P0: Notion ampliado y ADR registrados (6359c99).
- P1: SIC saneado/navegación (c29af31), rama fix/sic-navegacion-segura.
- P2: borrador/revisión/asignación implementados y verificados (`c4b5770` más seguimiento); PR #18 integrado.
- P3 parcial: devolución/reenvío, cierres y dictámenes humanos por revisión;
  bandejas de Evaluación y Cumplimiento reutilizan el detalle de solicitud.
- P3 completado: políticas versionadas, requisitos y aprobación individual/dual;
  huellas de identidad/documentos, vigencia y evidencia. Habilitación por defecto cerrada.
- P4b (firma) integrado; P5 en verificación, P6–P9 pendientes. Sin dinero real habilitado.
- Se preserva `.playwright-mcp/` local ajeno.

## Decisiones pendientes

- Cerradas funcionalmente: fiscalidad configurable por concepto, responsabilidad
  contractual institucional y gracia A por defecto/B configurable. Especificación
  en Notion y `docs/reference/decisiones-fiscales-contractuales-mora.md`.
- Continuación aprobada: V1 con ambos intereses o moratorio que sustituye al
  ordinario, según producto/contrato. Pagos pasados solo sin movimientos posteriores;
  en otro caso bloquear. Excedentes fuera del sistema inicialmente.
- Diferidos: límites especiales del motor y recálculo por inserción de pagos históricos.
- Pendientes de detalle: combinación con gracia, controles de periodos cerrados y
  otros cálculos no especificados. No inferir desembolsos retroactivos.
- Habilitación real sigue exigiendo configuración fiscal y contratos validados
  por cada institución, además de las puertas financieras y de cumplimiento vigentes.

## Evidencia

- Prerrequisito fiscal: 227 backend / 1655 aserciones / 1 omitida existente;
  71 frontend; 3 E2E Productos crediticios; build, Pint y diff-check aprobados.
  Playwright MCP verificó consulta de escritorio/móvil (sin desbordamiento),
  tasa de ocho decimales y campos deshabilitados. Capturas en `docs/assets/fiscalidad-producto-*`.
  Migración aditiva probada en SQLite aislado; CI MariaDB y checks remotos en PR #24.
  No se modificó la VPS ni se sembraron datos en su base.

- P4a: 12 pruebas específicas / 168 aserciones, 3 nuevas pruebas frontend;
  E2E dual extendido hasta preparar/abrir PDF real aprobado. Playwright MCP:
  escritorio 1440 y móvil 390 sin overflow; capturas sintéticas en docs/assets.
  PDF de dos páginas verificado: aviso QA en ambas, anexo/fiscalidad pendiente.
  Descarga HTTP 200 application/pdf con caché privada/no-store. Build y Pint
  aprobados. Chromium requirió salir del sandbox para crear su perfil temporal;
  no se modificaron reglas para sortearlo. Los errores de etiqueta accesible del
  selector se corrigieron antes de repetir E2E. Suite final: 211 backend / 1584
  aserciones / 1 omitida; 68 frontend. El hook de publicación repitió backend/build
  satisfactoriamente. Los resultados CI están en los checks de #23.
- Migración P4a: `2026_09_27_000000_create_solicitud_paquetes_table`; permiso nuevo
  `prepare package solicitudes`, sin asignación automática. No se modificó `.env`
  ni se ejecutaron migraciones en la BD configurada por el usuario.
- P2 final: 181 pruebas / 1092 aserciones, CI 35498852504 aprobado.
- P3 parcial: 188 backend / 1240 aserciones / 1 omitida; 56 frontend; build y Pint aprobados.
- Continuación aprobación: 196 backend / 1341 aserciones / 1 omitida; 60 frontend;
  build y Pint aprobados. Regresión E2E de 9 aprobada, incluyendo política y bloqueos.
- E2E ampliado con dictámenes, devolución, revisión 2 y rechazo: 9 aprobados.
- QA encontró y corrigió etiquetas accesibles, sincronización del plazo y fallo
  de orientación en Select de PrimeVue 4.3.1; guard temporal documentado y probado.
- Se conserva regresión de fecha empresarial y separación de permisos reservados.
- GitHub reportó alertas de dependencias en main al publicar; no se remediaron en estos incrementos.
- Revisión manual: fuentes Notion y arquitectura existente inspeccionadas.
- Migraciones o seeders: 2026_09_20_000000_create_solicitudes_tables; ModulesAndPermissionsSeeder
  agrega cuatro permisos, sin asignarlos a roles. Solo se ejecutó en BD de pruebas aisladas.
- Continuación: 000300 agrega políticas/evidencia/vigencia; permisos `approve solicitudes`
  y `manage origination productos-crediticios`. `.env` real no modificado; bandera false por defecto.
- Correcciones de QA: 197 backend / 1385 aserciones / 1 omitida; 65 frontend;
  build, Pint y diff-check aprobados. 9 E2E de regresión aprobados y 1 escenario
  dual separado aprobado con capturista/aprobador normales y notas reservadas ocultas.
  Capturas de captura, política, detalle escritorio/móvil y aprobación inspeccionadas.
  Ejecutar backend y E2E secuencialmente: una ejecución simultánea tuvo fallos
  transitorios de render/login; repetición aislada completa pasó sin cambios de aplicación.
  Sin migraciones nuevas ni cambios en la VPS. Seeder dual exclusivo del runner E2E.

## Siguiente paso

Continuar P5 desembolso sobre formalización QA vigente siguiendo Agent Note 07.
Firma P4b integrada en PR #27, main 78f3cd5. No recalcular ni promover paquetes
P4a existentes. La revisión del contador no bloquea QA con configuraciones de
prueba; la lista concreta está en `docs/how-to/qa-simulacion-fiscal.md`.
P5 desembolso y P6 primer pago completarán después la primera vertical. No promover
PDF QA a contrato válido ni avanzar SIC real o dinero sin políticas validadas.
VPS exclusivamente QA; no modificar la solicitud manual.

QA P3 corregido en 7933920: tarjetas/contexto, importes MXN, accesos desde cliente,
búsqueda de responsables, dictámenes resumidos, pendientes explicados y recarga
con confirmación. CI aprobado (35550769722, MariaDB/build/backend/frontend).
Usuario autoriza integrar esta ronda; #17, #16, #18 y #19 ya están en main.
#20 queda como último PR de integración; verificar su estado remoto al retomar.

### Continuación 2026-09-26

- La integración anterior ya terminó; las referencias a PR borrador/sin merge
  de los párrafos históricos anteriores quedan superadas por main `9a563f7`.
- Petición nueva: no rediseñar pantallas de P2/P3; usar Documentos y Productos
  como referencia visual en los siguientes incrementos, con orientación contextual.
- Corrección previa a P4: quitar ambos botones del encabezado de Clientes y
  ubicar Expediente y Nueva solicitud en el menubar; conservar rótulos existentes,
  precargar el cliente y verificar sucursal también al abrir la URL directamente.
- Migración aditiva de menús; no ejecutar el seeder general sobre QA para aplicarla.
  Guion: `docs/how-to/accesos-contextuales-clientes.md`.
- Verificación: 199 backend / 1416 aserciones / 1 omitida, 65 frontend,
  3 E2E de Clientes aprobados; build, Pint y diff-check aprobados.
- P4 todavía no implementado: preparar primero paquete contractual trazable
  revalidando aprobación y congelando condiciones; separar la firma digitalizada
  en otro incremento. No representar un PDF generado como contrato firmado.

## Cierre

- Entrega P4a: 35ab336, PR #23, ADR 0015 y guion QA con capturas sintéticas.
  No se cierra la iniciativa 04–07. No se desplegó en la VPS ni se modificó la
  solicitud manual. Las referencias históricas siguientes describen entregas
  anteriores; #16–#22 ya están integrados.
- Actualización 2026-09-27: #21 confirmado integrado en 67cb6ee. Esta entrega solo
  documenta decisiones del usuario en iniciativa/Backlogs 04 y 07 y referencia local;
  precisa ADR 0012 sin cambiar arquitectura. No hay cambios de código, BD, estados,
  versiones existentes, banderas ni VPS. P4–P6 siguen pendientes de implementación.
- Verificación de esta entrega: coherencia documental, enlaces relativos y diff-check.
  El hook de publicación pasó 199 pruebas / 1416 aserciones / 1 omitida y build;
  las pruebas de las nuevas reglas siguen pendientes de su implementación en P4–P6.
- Commit o merge: P3 parcial c8cff6f y corrección visual 2c401ad; PR apilados 17 → 16 → 18 → 19, sin merge.
- Aprobación: e573a37, PR #20 apilado sobre #19, sin merge.
- Pendientes diferidos: 02.5 sigue diferido; producción SIC en P7.
