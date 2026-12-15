# QA del recorrido: claridad y orientación

## Tooltip integrado en Comunicaciones — 02/12/2026

José solicita una PR de `fix/solicitud-tooltip-primevue` contra
`feat/comunicaciones-notificaciones` y autoriza integrarla en cuanto apruebe CI.
Base `6c95ab2`; [PR #115](https://github.com/jata-imk/kronik/pull/115), HEAD
`eaaada0`. Revisión medium estática de `6c95ab2..eaaada0` terminada sin hallazgos
accionables (`storage/framework/testing/tooltip-review-medium.log`).
Integrada mediante merge
[`b1b3910`](https://github.com/jata-imk/kronik/commit/b1b3910b5300707b3fe15d9753b83e4f801d972c)
inmediatamente después del
[CI #393 completo aprobado, intento 2](https://github.com/jata-imk/kronik/actions/runs/46908027025/attempts/2).
Sin hilos de revisión ni solicitudes de cambios pendientes; ambas ramas se
conservan. El árbol integrado coincide con el HEAD revisado.

El primer intento del CI #393 falló
en el histórico `al_vencimiento`: la selección del producto quedó vacía tras un
clic durante el desplazamiento del menú; no llegó a la captura de periodicidad.
Se revisaron log, error-context, traza, captura y vídeo, sin errores de consola.
Se reintentó el mismo commit, sin cambios de código; el histórico y todos los
pasos restantes aprobaron. El cierre solo actualiza evidencia y enlaces locales:
113 destinos revisados, sin archivos faltantes. No requiere repetir suites
funcionales. La aceptación de QA del 01/12 corresponde a las entregas anteriores;
el tooltip posterior sigue pendiente de su propio despliegue y aceptación en la
VPS. Siguiente: actualizar y compilar el frontend en QA, sin migraciones,
seeders ni configuración nueva. No se accedió a la VPS.

## Aceptación funcional de QA confirmada — 01/12/2026

José confirma que terminó de validar en la VPS QA todas las tareas del recorrido
y autoriza darlas por confirmadas. Quedan aceptadas las entregas 1–9, los ajustes
de la PR #113 y la corrección de sustitución/vencimiento de la PR #114. Esta
confirmación supera los pendientes de despliegue y el bloqueo documental de las
entradas anteriores, que se conservan como historial. No compartió el SHA
instalado ni una matriz individual de casos; se registra aceptación general
reportada por el usuario, sin atribuirle pruebas o escenarios adicionales.

Único ajuste posterior solicitado: cambiar el `title` HTML de Editar solicitud
por Tooltip de PrimeVue. Rama local `fix/solicitud-tooltip-primevue`, base
`6c95ab2` de Comunicaciones. Se conserva el botón deshabilitado, la explicación
visible y los permisos. Cambio de presentación, sin eventos auditables nuevos.
Este ajuste posterior todavía no está desplegado ni validado por José en QA.

Validación local del tooltip: 19 pruebas de `Solicitudes/Show.test.js` aprobadas,
incluidos tooltip real, actualización por permisos y ausencia de `title`; build
aprobado. Exploración Playwright MCP en SQLite/archivos aislados del recorrido:
botón deshabilitado y Tooltip PrimeVue visible al pasar el cursor.
[Captura sintética](../assets/qa-recorrido-usabilidad/solicitud-tooltip-primevue.png).
Sin migraciones ni cambios de lógica, permisos o configuración.

## Corrección del vencimiento integrada — 01/12/2026

[PR #114](https://github.com/jata-imk/kronik/pull/114) integrada mediante merge
[8d2049f](https://github.com/jata-imk/kronik/commit/8d2049f2696caed9adb2a1418a5b1697c518c384) en
`feat/comunicaciones-notificaciones`, tras el
[CI #391 completo aprobado](https://github.com/jata-imk/kronik/actions/runs/46748077101)
del HEAD `48c558a` y la revisión medium final de `bd24dd3..48c558a` cerrada
sin hallazgos accionables. No había solicitudes de cambios ni hilos abiertos.
El árbol integrado coincide con el revisado y se conservan ambas ramas.

El CI aprobó todos los pasos, incluidos backend MariaDB, 311 pruebas frontend,
concurrencia, PDF, históricos, checklist anterior y sustitución nueva en Tokio.
El hook local completo aprobó 1,353 pruebas Laravel, dos omisiones optativas y
52,555 aserciones, seguido del build. Producción permanece idéntica a `c5e1752`;
los dos commits posteriores ajustan el harness y su evidencia. Revisión final:
`storage/framework/testing/fecha-documento-review-48c558a.log`.

Los dos escenarios del checklist aprobaron juntos también en Chromium local, incluida la sustitución en Tokio. La primera corrida conjunta se detuvo en la navegación por teclado del lector del escenario anterior; se inspeccionaron sus diagnósticos y la repetición con otra SQLite pasó sin cambiar código.

José confirmó posteriormente la validación completa en la VPS QA, incluida esta
corrección; el despliegue y la aceptación manual quedan confirmados por su reporte
del 01/12. Sin migraciones, seeders operativos,
configuración nueva ni acceso a la VPS. Notion conserva el seguimiento del caso.
Este cierre solo actualiza documentación: se verifican enlaces, formato y diff;
no requiere repetir suites funcionales sobre el mismo código.

## Sustitución con vencimiento ISO tras desplegar — 01/12/2026

José confirma que actualizó la VPS QA y reporta un error 500 al sustituir un
documento vencido por otro reciente. El log registra SQLSTATE 22007/1292 por
`2027-03-01T06:00:00.000Z` en `cliente_documentos.vence_en`. El corte facilitado
para desplegar fue `bd24dd3`; no compartió el SHA instalado. El despliegue
reportado queda confirmado, con aceptación funcional bloqueada por este caso.

Reproducido en MariaDB 11 local, BD temporal `kronik_test_pr113_fecha`, con el
mismo ISO. El cambio `date:Y-m-d` de `a57fe01` conserva la salida civil, pero
Laravel no aplica su conversión de entrada al cast con formato personalizado.
El navegador enviaba un `Date` como ISO. SQLite permitía ese texto y las pruebas
anteriores no comprobaban el valor bruto entregado a SQL. La regresión nueva
falla antes del arreglo, tanto en el valor bruto como en el POST con MariaDB.

Corrección en `fix/expediente-vencimiento-fecha-civil`, base `bd24dd3`: reutiliza
`formatDateOnly` al preparar el multipart y añade un mutador de entrada al modelo.
Normaliza fechas válidas a `YYYY-MM-DD`, sin convertir la zona expresada ni
cambiar la salida. Mantiene `null`, el versionado, el archivo anterior y el único
evento transaccional de recepción. Fechas inválidas devuelven validación en
español sin efectos. No hay migraciones, seeders operativos, nuevas variables ni
modificaciones de datos en la VPS. La compatibilidad ISO no recupera la zona
original de un navegador que ya convirtió el día a UTC; la entrada civil evita
esa ambigüedad. Ver [contrato del expediente](../reference/expediente-clientes.md).

Evidencia inicial: MariaDB, 47 pruebas/894 aserciones aprobadas, incluidos ambos
endpoints, historia y auditoría; Vitest completo, 311 pruebas/87 archivos;
dirigido de expediente/fechas en Tokio, 18 pruebas/2 archivos; SQLite, 60 pruebas
y 1,311 aserciones con auditoría/rollback; build y Pint de cuatro archivos
aprobados. El primer SQLite obtuvo un 409 en recarga parcial mientras el build
cambiaba el manifiesto de assets; la repetición con el build terminado pasó.
Logs y artefactos en
`storage/framework/testing/fecha-documento-*`. Chromium aprobó la sustitución en
Tokio (1 caso, 1.6 min), comprobando el multipart civil, respuesta de guardado,
vigencia nueva e historial del archivo vencido. Los primeros intentos del harness
leyeron el ID y después la URL antes de completar la navegación; se corrigieron
las esperas, sin cambiar producción ni retirar aserciones. Se revisaron trazas,
capturas y consola; el segundo intento conserva también vídeo revisado. El
primero usó un contexto manual sin vídeo; la prueba final usa el fixture de
Playwright con su captura de artefactos habitual.

Revisión medium estática de `bd24dd3..c5e1752` cerrada sin hallazgos accionables,
informe `storage/framework/testing/fecha-documento-review-c5e1752-final.log`.
La espera adicional del harness y esta evidencia conservan el código correctivo.
Publicación, integración y nueva validación de QA mantienen su seguimiento en PR
y Notion; el despliegue reportado corresponde a la versión anterior al arreglo.

[PR #114](https://github.com/jata-imk/kronik/pull/114), HEAD inicial `0568003`.
Hook real completo: 1,353 casos Laravel aprobados, dos omisiones optativas y
52,555 aserciones (794.61 s), seguido de build aprobado (44.84 s). No se omitió.
Revisión final medium de `bd24dd3..0568003` también cerrada sin hallazgos, con
identidad de producción respecto de `c5e1752` verificada.
El [CI #390](https://github.com/jata-imk/kronik/actions/runs/46745014215) aprobó
backend, frontend, concurrencia, PDF e históricos y el checklist anterior, pero
la prueba nueva asumió que la INE aún tendría una acción en el checklist tras
validarla en el caso anterior. Se revisaron traza, captura, vídeo y consola;
falló antes de subir el nuevo archivo. El harness entra ahora por el enlace
permanente del expediente y selecciona INE, conservando las aserciones de fecha,
respuesta e historia. La corrección de producción permanece idéntica. La
publicación del ajuste exclusivo de harness/documentación usa `SKIP_PRE_PUSH=1`
tras el hook completo anterior; el nuevo HEAD exige CI completo propio.

## Integración de la PR #113 — 01/12/2026

[PR #113](https://github.com/jata-imk/kronik/pull/113) integrada mediante merge
[158b9df](https://github.com/jata-imk/kronik/commit/158b9dfe0b4e84db4eb24c6919c6e9c902e21c09) en
`feat/comunicaciones-notificaciones`, después del
[CI #387 completo aprobado](https://github.com/jata-imk/kronik/actions/runs/46717014432)
y de cerrar la revisión medium sobre `7fe2419..1ef3683` sin hallazgos accionables.
No había hilos de revisión ni solicitudes de cambios abiertos. Se conservan las
ramas. El árbol integrado coincide exactamente con el HEAD revisado `1ef3683`.

Evidencia final por commit: el hook completo de `d16dfa5` aprobó 1,341 casos
Laravel, con dos omisiones optativas y 52,300 aserciones, y el build. En `1ef3683`
aprobaron ocho casos Node de guardas/oráculo y la revisión estática final
(`storage/framework/testing/pr113-review-1ef3683.log`). Su CI completo aprobó
Vitest (309 casos/87 archivos), build, cinco harness MariaDB, PDF real, ambos
históricos y todos los pasos de navegador, incluido el checklist concurrente.
El resumen Laravel de CI fue 1,230 warnings y 113 passed, 52,298 aserciones,
sin fallos; se distingue del resultado local anterior.

Los 13 E2E locales dirigidos de checklist/menú/recorrido aprobaron. El sondeo
histórico adicional aprobó `al_vencimiento` y falló antes del oráculo al seleccionar
el producto de `periodicos`; se inspeccionaron traza, captura, vídeo y consola,
sin errores de consola. La repetición de `periodicos` con otra SQLite nueva y sin
cambiar código aprobó completa (3.8 min). Ambos históricos también aprobaron en CI.
Logs: `storage/framework/testing/pr113-historico{,-periodicos-final}.log`.

Este cierre solo actualiza evidencia documental; conserva producción y pruebas.
No requiere nuevas pruebas funcionales: se revisan enlaces, formato y diff.
José confirmó después la actualización de la VPS el 01/12; la aceptación
funcional queda bloqueada por la incidencia de vencimiento descrita arriba.
La confirmación del 30/11 corresponde al corte anterior.

## Correcciones y validación previa a integrar — 01/12/2026

Retomada desde `2e98504`, conservando los seis hallazgos iniciales corregidos.
Se atienden los tres pendientes finales: recargas parciales con evidencia y
permisos actuales, página conservada al fijar el documento y vencimiento como
fecha civil en las dos representaciones del expediente. Las regresiones cubren
sustitución, devolución, pérdida de permiso, enlaces con/sin placeholder y fechas
en UTC, Tokio y Ciudad de México; las consultas no escriben ni añaden actividad.

Validación local inicial: Pest dirigido de checklist/expediente, 40 casos y
657 aserciones; Vitest completo, 309 casos en 87 archivos; build, Pint de tres
archivos y cuatro guardas E2E aprobados. Chromium aprobó el ciclo documental con
sustitución desde otra sesión, paginación, selección histórica, regreso al folio,
lector, teclado y móvil. La primera corrida agotó los 180 segundos durante el
último retorno, después de las acciones documentales; se revisaron traza, capturas,
vídeo y consola y la repetición completa pasó con 240 segundos para el escenario
ampliado. Menú: dos casos aprobados, incluido catálogo y lector/403. Recorrido y
tema: diez casos aprobados, incluidos 390/768/1024/1440 px en claro y oscuro.
Total local: 13 E2E aprobadas; logs y artefactos en
`storage/framework/testing/pr113-{checklist-final,menubar,recorrido}*`.

Revisión acumulada medium de `7fe2419..a57fe01` y revisión final de
`7fe2419..abcd94a`: cerradas sin defectos accionables pendientes. Codex CLI
0.172.0, nivel medium, revisión exclusivamente estática sin ejecutar pruebas.
Informes conservados en `storage/framework/testing/pr113-review-a57fe01.log` y
`storage/framework/testing/pr113-review-abcd94a.log`. El cierre documental
posterior conserva el código revisado y requiere CI propio del HEAD publicado.

El CI de `2e98504` falló al cerrar el panel de apariencia: se espera ahora el fin
de su apertura antes de cambiar la paleta. El E2E del catálogo usa el parámetro
admitido `buscar`, corrigiendo el fallo anterior de menú. CI incorpora el ciclo
documental con sustitución desde otra sesión y conserva sus artefactos.
La condición de CI completo verde y revisión cerrada se cumplió antes de integrar.
El [CI #386 de `d16dfa5`](https://github.com/jata-imk/kronik/actions/runs/46714257425)
aprobó backend/frontend, cinco harness MariaDB y PDF real, pero se detuvo en el
oráculo del E2E histórico al cambiar al primer día del mes: sumaba una cuota
exigible hoy al interés vencido. La traza conserva `98.00` vencido y `340.65`
exigible, conforme al [contrato financiero](../reference/tablero-financiero.md).
Se corrige exclusivamente el oráculo independiente del harness, con regresiones
para ese día, el siguiente, reverso y el corte anterior; no cambia el motor ni
sus proyecciones. Traza, captura, vídeo y consola se revisan en los artefactos
aislados `storage/framework/testing/pr113-ci386-historico/`.
Sin migraciones, seeders operativos ni configuración nuevas; despliegue y
aceptación funcional de estas correcciones en QA siguen pendientes.

## Referencias

- [Roadmap y reporte QA en Notion](https://app.notion.com/p/42761db7db7f815e9f63ed56c8c4598b).
- Rama: `fix/qa-recorrido-usabilidad`, base `7fe2419` de comunicaciones.
- Publicación solicitada para retomar desde casa: `origin/fix/qa-recorrido-usabilidad`.
- [PR #113](https://github.com/jata-imk/kronik/pull/113) y [corrección #114](https://github.com/jata-imk/kronik/pull/114) integradas en `feat/comunicaciones-notificaciones`; despliegue y aceptación QA confirmados por José el 01/12.
- Contratos: [consulta](../reference/consulta-edicion-historicos.md), [originación](../reference/originacion-solicitudes.md), [expediente](../reference/expediente-clientes.md).

## Estado — 30/11/2026

José reportó seis observaciones tras desplegar a la VPS QA, probando como
Super Admin. El despliegue y las migraciones en lote 19 ya están confirmados;
la aceptación funcional sigue abierta. SHA instalado no compartido.

1. **Edición poco descubrible:** monto y plazo solo se modifican en borrador o
   devolución, como ya exigían servicio y controlador antes del sprint. En revisión,
   el enlace desaparecía. Ajuste local: acción visible y deshabilitada con motivo
   y explicación de devolución; el detalle conserva la consulta. No se habilita
   edición directa de revisiones enviadas ni se cambian permisos.
2. **Evaluación:** textos breves, «Datos de la solicitud», resumen e historial
   de evaluaciones en lenguaje sencillo, sin huella técnica en la tabla guardada.
   Se distinguen editar y actualizar información. Se conservan reglas, permisos,
   comentarios reservados, antecedentes y la renovación tras cambiar evidencia.
   La explicación propia de PLD se conserva; no se amplía su rediseño.
3. **Originación del producto:** tarjeta con estado, quién aprueba, límite,
   consulta de crédito, vigencia y documentos; sin breadcrumb ni números repetidos.
   El resumen backend expone una lista explícita de campos, sin referencia histórica
   ni instrucciones. Consulta sigue abriendo en modo consulta y no ofrece escritura.
4. **Navegación/documentos:** José autorizó la propuesta posteriormente el mismo
   día. Implementación local: el checklist abre la ruta normal del expediente en
   Documentos con el requisito destacado, foco y regreso. Se muestran los demás
   documentos y la navegación lateral. El visor se abre solo mediante Ver.
   Vigencia completa, aviso de revisión pendiente, acciones con texto y columna
   estable de estado. Se conservan revisión y versión exactas, incluidos enlaces
   anteriores, faltantes archivados, permisos y comprobaciones bajo bloqueo.
   En contexto de solicitud, otros documentos se consultan; su gestión libre
   usa Gestionar otros documentos del cliente y conserva el regreso al folio.
   Los avisos de tareas no se aplican a versiones históricas ni revisiones archivadas.
5. **Comprobante que pide sustitución:** diagnóstico con salida de solo lectura
   proporcionada por José. Documento 47 del cliente 11: `validado`, archivo
   disponible, `vence_en=2026-02-28`, fecha empresarial `2026-11-30`, acción
   `sustituir`. Está vencido; validación y vigencia son condiciones independientes.
   Tres meses posteriores corresponderían a febrero de 2027. No se conoce por qué
   se capturó ese año y no se atribuye un fallo al selector de fechas sin evidencia.
   No se modificó el dato ni la VPS. El reemplazo es la acción esperada también
   para un recibido vencido, por lo que no ofrece revisión. La regresión local
   verifica que un recibido con tres meses futuros ofrece revisión y que validarlo
   lo retira de pendientes, con operador y Super Admin y auditoría existente.
6. **Tema del expediente:** tinte de color primario del 5 % en cabecera y 3 %
   en lateral sobre la superficie del tema. Se conserva el padding del contenido:
   se eligió la primera alternativa propuesta. La distribución documental se
   ajustó después dentro del punto 4 autorizado.

## Evidencia previa al punto 4 y límites

- Pest ampliado final: 35 casos / 831 aserciones, incluidos comprobante futuro con
  dos perfiles, consulta de productos/políticas, listados y resumen de política
  con lector sin gestión, sin actividad por consultar.
- Vitest completo final: 297 casos / 87 archivos aprobados; build final aprobado.
- Playwright: `politica-originacion.spec.js`, 4/4 aprobadas; tarjeta pendiente y
  configurada, perfiles y herencia, lector sin gestión y 390/768/1440 en ambos temas.
  La primera corrida dejó una expectativa con la copia anterior; se actualizó y
  la repetición completa pasó. Recorrido/tema: seis casos funcionales aprobados.
  La matriz visual monolítica agotó 240 s tras 31 capturas; se separó por ancho
  conservando las 48 combinaciones y todas sus aserciones. Repetición: 4/4 aprobadas
  a 390/768/1024/1440 px, en claro y oscuro, sin desbordamiento horizontal.
  Total: 14 E2E aprobadas en ejecuciones dirigidas (4 política, 6 funcionales y
  4 de tamaños). Logs en `storage/framework/testing/qa-usabilidad-*.log`.
- Exploración con Playwright MCP sobre SQLite/archivos aislados del fixture del
  recorrido (puerto local 8015): edición deshabilitada y motivo visible, Evaluación,
  consulta de reglas y expediente. Capturas inspeccionadas:
  [Evaluación](../assets/qa-recorrido-usabilidad/evaluacion-1440.png),
  [reglas en oscuro](../assets/qa-recorrido-usabilidad/originacion-1440-oscuro.png),
  [reglas a 390 px](../assets/qa-recorrido-usabilidad/originacion-390-oscuro.png),
  [expediente claro](../assets/qa-recorrido-usabilidad/expediente-1440-claro.png),
  [oscuro](../assets/qa-recorrido-usabilidad/expediente-1440-oscuro.png) y
  [390 px oscuro](../assets/qa-recorrido-usabilidad/expediente-390-oscuro.png).
- Auditoría: sin acciones de negocio ni eventos nuevos. Se conservan los emisores
  de documentos, dictámenes y políticas; la consulta del resumen no crea actividad.
- Sin migraciones, seeders operativos ni nuevas variables de entorno.
- Pint dirigido y `git diff --check` aprobados. Consola del navegador exploratorio
  sin errores ni advertencias.

## Siguiente paso

Desplegar el corte correctivo de la PR #114 mediante los pasos ejecutados por
el usuario y repetir la sustitución del documento vencido en QA.
Registrar SHA instalado, escenarios y resultados; la integración no cierra la
aceptación del recorrido ni la iniciativa de canales.

## Seguimiento de la revisión de la PR #113 — 30/11/2026

- El requisito y la página de documentos finales se conservan al recargar la
  URL. El regreso al folio está disponible desde cualquier sección del expediente.
- Una sola fecha empresarial por carga determina el vencimiento del requisito
  y el de las demás versiones. El fixture cubre una fecha futura relativa.
- El aviso de edición indica quién puede devolver la solicitud. La prueba de
  reenvío verifica por separado los historiales de Evaluación y PLD.
- Se conservan los emisores de auditoría y los permisos de las operaciones
  existentes. Los nuevos datos de paginación pertenecen al fixture E2E aislado.
- Build de producción, Vitest (304 pruebas), Pest dirigido con SQLite (144
  pruebas, 2 491 aserciones) y Pint (4 archivos) aprobados. Chromium con SQLite
  aislada aprobó reenvío, checklist con paginación y recarga, tema del expediente
  y acceso desde el recorrido. Se actualizaron las capturas del requisito.
- La segunda revisión precisó el máximo de aprobación, el cómputo inclusivo de
  la vigencia, el aviso de archivo faltante y quién puede consultar comentarios.
  Ninguno de estos textos agrega permisos, movimientos ni eventos de auditoría.
  La nueva compilación y las 306 pruebas de Vitest pasaron. Chromium aprobó
  los cuatro escenarios de originación y el checklist documental. Se actualizaron
  las vistas de la tarjeta en escritorio y móvil.
- [CI de `984dce8`](https://github.com/jata-imk/kronik/actions/runs/46570697974/job/142380825810)
  falló al buscar «Acción única E2E» en el catálogo de menús. Se reprodujo en
  Chromium con SQLite aislada en `a0b04c8`. Corregido y aprobado posteriormente
  en el CI #387 y en las dos regresiones locales de menú.

## Evidencia adicional del punto 4 — 30/11/2026

- Backend dirigido final: 46 pruebas / 812 aserciones aprobadas, incluyendo expediente,
  documentos, checklist y recorrido. GET sin eventos de archivo; IDs inválidos,
  pertenencia, lector, versión histórica, revisión archivada y concurrencia.
- Frontend final: 10 pruebas de expediente aprobadas; aislamiento de editores, acceso
  interno de lector, fecha de calendario, selección exacta y limpieza al cambiar
  cliente. Build aprobado y Pint de los cuatro PHP modificados aprobado.
- Navegador: 3 E2E dirigidas aprobadas con SQLite y almacenamiento aislados:
  ciclo documental final (incluida salida de gestión general y regreso al folio),
  tema del expediente y entrada desde el stepper. Carga con fecha futura, revisión,
  cumplimiento del requisito, lector sin escritura, teclado y 390/768/1440 en ambos
  temas. Las primeras corridas del ciclo detectaron datos de fixture insuficientes
  y un selector ambiguo entre Cargar y Descargar; se corrigieron y el ciclo pasó.
- Capturas del requisito destacado: [escritorio oscuro](../assets/qa-recorrido-usabilidad/documentos-desde-solicitud-1440-oscuro.png)
  y [móvil claro](../assets/qa-recorrido-usabilidad/documentos-desde-solicitud-390-claro.png).
- Build final, Pint de cinco archivos PHP y revisión de enlaces/diff aprobados.
  Sin migraciones ni configuración nuevas. El único seeder modificado es el
  fixture E2E protegido; no es un paso de despliegue.
