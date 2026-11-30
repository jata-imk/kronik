# Entrega 9 · Accesos contextuales del menú

## Referencias

- Notion: [Menú contextual — solicitudes del cliente y quitar un acceso de la pantalla](https://app.notion.com/p/42761db7db7f8187b211ec6d908652b8)
- Rama 9A: `feat/menubar-solicitudes-cliente` (worktree aislado desde `origin/main` `f762df0`).
- PR 9A: pendiente de abrir.
- ADR relacionados: [ADR 0047](../explanation/adr-0047-menubar-contextual-compartido.md). Sin ADR nuevo: 9A reutiliza catálogo, resolvedor y autorización existentes.

## Objetivo

9A: destino «Solicitudes del cliente» que reutiliza la bandeja de solicitudes con
filtro en servidor por ID exacto. 9B: «Quitar de esta pantalla» en su propia PR.
La tarea 9 queda abierta hasta completar ambos incrementos.

## Estado actual

- Estado: en progreso (9A implementada en la rama; 9B por iniciar).
- Ultima actualizacion: 2026-11-29
- Ultimo punto estable: `origin/main` `f762df0` (entregas 7 y 8 integradas).
- Integración y despliegue: pendientes. Nada integrado, desplegado ni validado en QA.

## Decisiones

- Ruta anidada `GET /clientes/{cliente}/solicitudes` (`clientes.solicitudes.index`)
  sobre `SolicitudController::index`, en lugar de `solicitudes.index?cliente_id=`: el
  resolvedor solo detecta contexto faltante en parámetros de ruta y el catálogo usa
  nombres de ruta únicos.
- El ID de la ruta filtra `cliente_id`; `buscar` solo reduce. Se conserva `ConsultaSucursal`.
- Listados `.index` con parámetros de ruta muestran «Regresar» en lugar de «Inicio».
- Migración `2026_11_29_000000_add_cliente_solicitudes_menubar_shortcut` instala solo
  el nuevo acceso (Ver información, Editar y Expediente) sin reaplicar los anteriores.
- Sin eventos de auditoría nuevos (consulta sin mutación); justificado en la matriz.

## Evidencia

- Pruebas locales 2026-11-30 en el worktree (Windows, PHP 8.3.37, SQLite aislada), antes del commit:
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
- Revision manual: capturas E2E de escritorio y móvil revisadas.
- Confirmación de QA/usuario: pendiente.
- Migraciones o seeders: migración de datos del menú indicada arriba; `ClienteAccesosMenubarSeeder::instalar()`.

## Siguiente paso

Ejecutar Pest completo y build, abrir la PR de 9A con `/review medium` y QA manual.
Después, 9B · Quitar de esta pantalla en PR propia, con pruebas de permisos
(perfil de lectura, última asociación, grupo con descendiente visible) y auditoría
(`menubar_item.updated`).

## Cierre

- Commit o merge: pendiente.
- Pendientes diferidos: 9B completo.
