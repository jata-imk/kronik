# QA del recorrido: claridad y orientación

## Cierre de revisión de la PR #113 — 01/12/2026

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
La integración sigue condicionada a CI completo verde y revisión sin pendientes.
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
- [PR #113](https://github.com/jata-imk/kronik/pull/113) contra `feat/comunicaciones-notificaciones`. Integración y despliegue pendientes.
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

Completar la revisión de la PR #113 y validar estos cambios con el usuario tras
su despliegue en QA.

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
  Chromium con SQLite aislada en `a0b04c8`. El paso de menú sigue pendiente.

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
