# Entrega 9 · Accesos contextuales del menú

## Referencias

- Notion: [Menú contextual — solicitudes del cliente y quitar un acceso de la pantalla](https://app.notion.com/p/42761db7db7f8187b211ec6d908652b8)
- Rama 9A: `feat/menubar-solicitudes-cliente` (worktree aislado desde `origin/main` `f762df0`).
- PR 9A: [#108](https://github.com/jata-imk/kronik/pull/108), integrada en `main` por squash como `6bc861e` (2026-11-30). Commits de la rama: `73a0279` (implementación) y `ad00158` (correcciones de `/review medium`).
- Rama 9B: `feat/menubar-quitar-pantalla` (worktree aislado `crysis-entrega-9b` desde `origin/main` `0daa961`, `.env` sintético con SQLite).
- PR 9B: pendiente de apertura.
- ADR relacionados: [ADR 0047](../explanation/adr-0047-menubar-contextual-compartido.md). Sin ADR nuevo: 9A y 9B reutilizan catálogo compartido, resolvedor y autorización existentes.

## Objetivo

9A: destino «Solicitudes del cliente» que reutiliza la bandeja de solicitudes con
filtro en servidor por ID exacto. 9B: «Quitar de esta pantalla» en su propia PR.
La tarea 9 queda abierta hasta completar ambos incrementos.

## Estado actual

- Estado: en progreso. 9A integrada en `main` (`6bc861e`), pendiente de despliegue y QA; 9B implementada en su rama, pendiente de revisión e integración.
- Ultima actualizacion: 2026-11-30
- Ultimo punto estable: `origin/main` `0daa961` (9A integrada).
- Integración y despliegue: 9A integrada en `main` (`6bc861e`). Despliegue en QA y validación del usuario pendientes; requiere ejecutar migraciones.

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
- 9B: grupo con activación propia y descendientes asignados → se retira y el aviso los
  nombra; grupo visible solo por descendientes o elemento ya retirado → 422 en español,
  sin cambios ni auditoría, y el diálogo recarga el menú.
- 9B: auditoría con el `menubar_item.updated` existente (`changed_fields: ["modules"]`,
  `result: applied`); sin pantallas ni etiquetas en metadatos. Sin migraciones ni permisos.

## Evidencia

- 9B · pruebas locales 2026-11-30 en `crysis-entrega-9b` (Windows, PHP 8.3.37, SQLite aislada), antes del commit:
  - Pest completo: 1113 aprobadas, 2 omitidas, 49 820 aserciones. Incluye
    `tests/Feature/Admin/MenubarQuitarPantallaTest.php` (10 pruebas: dos pantallas y
    persistencia para otro usuario, última asociación sin borrar, grupo con descendiente
    asignado y aviso, grupo visible solo por descendientes con 422 sin auditoría, elemento
    ya retirado y validación en español, activación histórica en otro módulo, lectura con
    403, actualización sin borrado global, auditoría sin datos de configuración, rollback
    y contexto de equipo restaurado).
  - Vitest completo: 81 archivos, 277 pruebas (incluye `MenubarQuitarPantalla.test.js` y
    `AppMenubar.test.js`).
  - E2E `menubar-quitar-pantalla.spec.js` con `E2E_MENUBAR_PANTALLA=true`: 2 aprobadas
    (teclado: Configurar, opción, Listbox y Enter; persistencia en la sesión de otro
    usuario; última asociación visible en Administrar menú; grupo con aviso y reintento
    con error en español; 390 px sin desplazamiento horizontal y objetivos de 44 px;
    lectura del menú sin la opción y DELETE directo 403). Paso añadido a CI.
  - Regresión E2E: `solicitudes-cliente.spec.js` 2/2, `menubar.spec.js` y
    `menubar-navegacion.spec.js` 13/13. `npm run build` y `prepare-guards.mjs` aprobados.
  - Capturas de escritorio y móvil revisadas manualmente.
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

Desplegar `main` en QA con `php artisan migrate` y registrar el resultado de QA
del usuario (guion en [accesos del cliente](../how-to/accesos-contextuales-clientes.md#solicitudes-del-cliente)).
Después, 9B · Quitar de esta pantalla en PR propia, con pruebas de permisos
(perfil de lectura, última asociación, grupo con descendiente visible) y auditoría
(`menubar_item.updated`).

## Cierre

- Commit o merge: 9A integrada en `6bc861e`; 9B pendiente.
- Pendientes diferidos: 9B completo.
