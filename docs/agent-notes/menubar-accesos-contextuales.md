# Entrega 9 · Accesos contextuales del menú

## Aceptación QA — 01/12/2026

José confirma validadas en la VPS QA todas las tareas del recorrido, incluidos
9A y 9B. La tarea 9 queda aceptada; esta confirmación general supera los pendientes
de validación de las entradas históricas. Sin SHA instalado ni matriz individual
nueva. [Seguimiento conjunto](qa-recorrido-usabilidad.md).

## Despliegue QA — 30/11/2026

El usuario confirmó el despliegue en la VPS QA. `migrate:status` acredita el
acceso «Solicitudes del cliente» aplicado en lote 19. [Evidencia y límites](qa-recorrido-usabilidad.md#estado--30112026).
SHA instalado aún no compartido; las anotaciones de las primeras pruebas todavía
no se han recibido. La aceptación de 9A y 9B sigue abierta.

## Referencias

- Notion: [Menú contextual — solicitudes del cliente y quitar un acceso de la pantalla](https://app.notion.com/p/42761db7db7f8187b211ec6d908652b8)
- Rama 9A: `feat/menubar-solicitudes-cliente` (worktree aislado desde `origin/main` `f762df0`).
- PR 9A: [#108](https://github.com/jata-imk/kronik/pull/108), integrada en `main` por squash como `6bc861e` (2026-11-30). Commits de la rama: `73a0279` (implementación) y `ad00158` (correcciones de `/review medium`).
- Rama 9B: `feat/menubar-quitar-pantalla` (worktree aislado `crysis-entrega-9b` desde `origin/main` `0daa961`, `.env` sintético con SQLite).
- PR 9B: [#109](https://github.com/jata-imk/kronik/pull/109), integrada en `main` por squash como `c3cb958` (2026-11-30). Commits de la rama: `86a54ff` (implementación), `f5a4d63` (correcciones de `/review medium` y CI), `dc39b69` (registro) y `2116fa6` (estabilidad del E2E). Estabilidad adicional del E2E de teclado en PR [#111](https://github.com/jata-imk/kronik/pull/111) (`5e8a168`).
- ADR relacionados: [ADR 0047](../explanation/adr-0047-menubar-contextual-compartido.md). Sin ADR nuevo: 9A y 9B reutilizan catálogo compartido, resolvedor y autorización existentes.

## Objetivo

9A: destino «Solicitudes del cliente» que reutiliza la bandeja de solicitudes con
filtro en servidor por ID exacto. 9B: «Quitar de esta pantalla» en su propia PR.
Ambos incrementos están integrados y aceptados en QA por el usuario.

## Estado actual

- Estado: 9A y 9B integradas en `main` (`6bc861e`, `c3cb958` y `5e8a168`) e incluidas en la consolidación de comunicaciones; despliegue y aceptación QA confirmados por el usuario.
- Ultima actualizacion: 2026-12-01
- Ultimo punto estable preparado para QA: consolidación `7fe2419`; el SHA instalado aún no fue compartido.
- Integración y despliegue: 9A y 9B integradas; despliegue QA confirmado y migración 9A aplicada en lote 19 según `migrate:status`. 9B no requiere migraciones, seeders ni configuración. Aceptación de ambas confirmada el 01/12.

## Decisiones

- Ruta anidada `GET /clientes/{cliente}/solicitudes` (`clientes.solicitudes.index`)
  sobre `SolicitudController::index`, en lugar de `solicitudes.index?cliente_id=`: el
  resolvedor solo detecta contexto faltante en parámetros de ruta y el catálogo usa
  nombres de ruta únicos.
- El ID de la ruta filtra `cliente_id`; `buscar` solo reduce. Se conserva `ConsultaSucursal`.
- Listados `.index` con parámetros de ruta muestran «Regresar» en lugar de «Inicio».
  Si el referer es el mismo listado (filtros o paginación) o no existe, vuelve al
  registro padre (`clientes.show`).
- Migración `2026_11_29_000000_add_cliente_solicitudes_menubar_shortcut` instala solo
  el nuevo acceso (Ver información, Editar y Expediente) sin reaplicar los anteriores.
- Sin eventos de auditoría nuevos (consulta sin mutación); justificado en la matriz.

- 9B: Configurar → «Quitar de esta pantalla» con `update menubar-items` y elementos del
  catálogo en la barra. Diálogo propio de confirmación (no editor): pantalla con etiqueta
  del catálogo, aviso de configuración compartida, Listbox de grupos/acciones visibles.
- 9B: `DELETE /admin/menubar-items/{id}/pantalla` → `MenubarItemService::quitarDePantalla`
  (transacción, bloqueo del catálogo, Gate en el equipo del actor y contexto restaurado
  mediante el helper común de `guardar`/`eliminar`). Retira la ruta exacta de todo vínculo
  que la contenga, incluidas activaciones históricas bajo otro módulo; un vínculo vacío se
  elimina y el elemento queda sin asignación, nunca borrado. Borrado global intacto.
- 9B: un grupo se muestra solo por sus descendientes visibles; su activación propia no
  controla la visibilidad. Elegir un grupo explica qué acciones lo mantienen visible y no
  permite confirmar; el servidor responde 422 con el motivo, sin cambios ni auditoría.
  Un elemento ya retirado (vista desactualizada) → 422 en español y recarga del menú.
- 9B: auditoría con el `menubar_item.updated` existente (`changed_fields: ["modules"]`,
  `result: applied`); sin pantallas ni etiquetas en metadatos. Sin migraciones ni permisos.

## Evidencia

- 9B · pruebas locales 2026-11-30 en `crysis-entrega-9b` (Windows, PHP 8.3.37, SQLite aislada):
  - `86a54ff`: Pest completo 1113 aprobadas y 2 omitidas; Vitest 81 archivos/277; E2E
    `menubar-quitar-pantalla.spec.js` 2/2; regresión `solicitudes-cliente.spec.js` 2/2,
    `menubar.spec.js` y `menubar-navegacion.spec.js` 13/13; build y guardas aprobados.
  - CI de `86a54ff` ([ejecución 46430549634](https://github.com/jata-imk/kronik/actions/runs/46430549634))
    falló en el paso E2E nuevo: midió el botón (42,37 px) durante la animación de entrada
    del diálogo y el reintento partió de la base ya modificada. Corregido: espera a que
    terminen las animaciones y seeder idempotente sembrado antes de cada prueba.
  - `/review medium` de PR #109: corregido (importante) que quitar un grupo «tenía éxito»
    sin efecto visible ni sentido auditable, porque el resolvedor muestra grupos solo por
    sus descendientes; ahora se explica y se rechaza. También: `flash` se fusiona con
    entradas previas y el E2E usa el ID sembrado para el 403. Se mantiene `env()` en el
    seeder E2E (patrón vigente de los seeders E2E, como en 9A). Un primer `/review` se
    ejecutó por error sobre cambios locales ajenos del checkout principal y se descartó.
  - Tras las correcciones: `MenubarQuitarPantallaTest` 11/11 (dos pantallas y persistencia
    para otro usuario, última asociación sin borrar, grupo con y sin activación propia
    con 422 sin auditoría, acción descendiente que oculta el grupo, elemento ya retirado y
    validación en español, activación histórica, lectura con 403, actualización sin
    borrado global, auditoría sin datos de configuración y `flash` previo conservado,
    rollback y contexto de equipo); Vitest 81 archivos/278; E2E 2/2 repetido dos veces
    (teclado, otra sesión, última asociación, grupo explicado y su acción quitada, 390 px
    y objetivos de 44 px, lectura con 403). Capturas de escritorio y móvil revisadas.
- CI de PR #109 sobre `f5a4d63` ([ejecución 46434024535](https://github.com/jata-imk/kronik/actions/runs/46434024535)):
  aprobado tras relanzar el trabajo fallido. El primer intento falló en
  `expediente-tema.spec.js` (panel de apariencia que no se cerró), paso que aprobó sobre
  `86a54ff` y cuyo código no cambia en `f5a4d63`; se trató como intermitente ajeno a 9B.
- CI del registro documental `dc39b69` ([ejecución 46439048827](https://github.com/jata-imk/kronik/actions/runs/46439048827))
  falló en el E2E de 9B: `animation.finished` rechaza con `AbortError` cuando otra
  transición se cancela. Corregido midiendo con `expect.poll` la geometría estable del
  diálogo. Localmente la medición pasó 3/3; dos ejecuciones locales posteriores quedaron
  en blanco por `net::ERR_NO_BUFFER_SPACE` de Windows (agotamiento de sockets del servidor
  PHP integrado), ajeno al código.
- CI de la PR documental #110 ([ejecución 46449731245](https://github.com/jata-imk/kronik/actions/runs/46449731245))
  falló en el E2E de 9B al navegar el Listbox con teclado: tras cada `ArrowDown` la prueba
  leía `data-p-focused` antes del nuevo render y se pasaba de la opción. Corregido
  esperando a que cambie la opción enfocada antes de la siguiente tecla. PR
  [#111](https://github.com/jata-imk/kronik/pull/111) con CI aprobado
  ([ejecución 46452585731](https://github.com/jata-imk/kronik/actions/runs/46452585731)),
  integrada en `main` como `5e8a168` (2026-11-30) a petición del usuario.
- Barrido conjunto 9A + 9B (2026-11-30) sobre la rama 9B (`f5a4d63`, contiene `6bc861e`),
  contra la base funcional `f762df0` y la aceptación de Notion:
  - 9A: homónimos con varias páginas, cliente sin solicitudes, acceso directo sin permiso,
    alcance de sucursal, teclado y 390 px → `SolicitudesClienteTest` y
    `solicitudes-cliente.spec.js` aprobados en el mismo commit (local y CI).
  - 9B: dos pantallas y persistencia para otro usuario, última asociación, grupo con
    descendiente visible, perfil de lectura con 403, auditoría, teclado y 390 px →
    `MenubarQuitarPantallaTest` y `menubar-quitar-pantalla.spec.js` aprobados (local y CI).
  - Conjunto: suites de menú, consulta del menú y solicitudes del cliente 63/63 en local;
    menú contextual y navegación E2E 13/13. Sin conflictos entre incrementos: el acceso
    «Solicitudes del cliente» es un elemento más del catálogo y se puede quitar de una
    pantalla con 9B; `menubarAdmin.canUpdate` no altera Configurar para perfiles de 9A.
  - Pendiente para cerrar la tarea 9: desplegar ambos incrementos en QA y registrar el
    resultado del usuario. Seguimiento separado: ninguno.
- CI de PR #109 sobre `2116fa6` ([ejecución 46443946949](https://github.com/jata-imk/kronik/actions/runs/46443946949)):
  aprobado al primer intento, incluidos los pasos E2E de 9A y 9B. Integrada por squash
  como `c3cb958` el 2026-11-30 a petición del usuario.
- 9A · pruebas locales 2026-11-30 en el worktree (Windows, PHP 8.3.37, SQLite aislada), antes del commit:
  - Pest completo: 1103 aprobadas, 2 omitidas, 49 731 aserciones. Incluye
    `tests/Feature/SolicitudesClienteTest.php` (14 pruebas: homónimos con tres
    páginas, estado/orden/búsqueda, cliente sin solicitudes, acceso directo sin
    permiso, 404, alcance de sucursal, Nueva solicitud por sucursal, bandejas
    generales intactas, menú contextual con ID exacto, oculto sin permiso,
    deshabilitado sin cliente, Regresar y migración).
  - Vitest completo: 80 archivos, 270 pruebas (incluye `Solicitudes/Index.test.js`).
  - E2E `solicitudes-cliente.spec.js` con `E2E_SOLICITUDES_CLIENTE=true`: 2 aprobadas
    (teclado con flechas y Enter, 10 por página y página 2, consulta institucional,
    homónima, cliente sin solicitudes desde expediente, 390 px sin desplazamiento
    horizontal, perfil de solo lectura sin acceso y URL directa 403). Paso añadido a CI.
  - `npm run build` y guardas `prepare-guards.mjs` aprobados.
- `/review medium` de PR #108 (2026-11-30): corregidos «Regresar» tras paginar
  (importante), estado vacío sin sucursal activa, ID duplicado en la consulta y
  migración 2026-09-26 fijada a sus dos accesos originales. Documentado que una
  instalación nueva no activa los accesos de cliente sin su seeder (comportamiento
  previo, sin cambio). No se cambió el uso de `env()` en seeders E2E: sigue el patrón
  vigente de los demás seeders E2E. Tras las correcciones: pruebas de menú y bandeja
  48/48, Vitest de la bandeja 3/3, E2E 2/2 y build aprobados; Pest completo en el hook pre-push.
- CI en GitHub sobre `ad00158` ([ejecución 46366690573](https://github.com/jata-imk/kronik/actions/runs/46366690573)):
  aprobado (`success`), incluido el paso E2E `solicitudes-cliente.spec.js`.
- Revision manual: capturas E2E de escritorio y móvil revisadas.
- Confirmación de QA/usuario: pendiente.
- Migraciones o seeders: migración de datos del menú indicada arriba; `ClienteAccesosMenubarSeeder::instalar()`.

## Siguiente paso

1. Desplegar `main` en QA con `php artisan migrate` (lo requiere la migración de 9A; 9B no
   añade migraciones).
2. Registrar el QA del usuario con los guiones de
   [accesos del cliente](../how-to/accesos-contextuales-clientes.md#solicitudes-del-cliente) y
   [validación del menú](../how-to/validar-menu-contextual.md#revisar-la-experiencia) (paso 7).
3. Con el QA confirmado, cerrar la tarea 9 en Notion y condensar esta nota.

## Cierre

- Commit o merge: 9A integrada en `6bc861e`; 9B integrada en `c3cb958`; estabilidad del
  E2E de 9B en `5e8a168` (#111).
- Pendientes diferidos: ninguno de implementación. Queda el despliegue y QA de 9A y 9B.
