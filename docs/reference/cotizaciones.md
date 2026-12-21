# Cotizaciones informativas y PDF original

Contrato técnico y funcional del módulo `cotizaciones` introducido en el
Incremento 08 conforme al [ADR 0063](../explanation/adr-0063-cotizaciones-pdf-informativo.md).

## Alcance y límites

- Emite cotizaciones estrictamente informativas a partir de una versión activa y vigente del catálogo de productos crediticios, con o sin ajustes de condiciones efectivas del Incremento 07.
- Permite vincular opcionalmente una persona confirmada (cliente o prospecto con persona asignada a la sucursal activa) o emitir sin persona con nombre libre opcional. Emitir una cotización **no crea prospectos ni convierte un prospecto en cliente**.
- **Fuera de alcance en 08:** no constituye oferta vinculante, autorización de crédito, reserva de condiciones, envío por canales externos ni continuidad financiera hacia cartera.

## Permisos y autorización

Módulo Spatie: `cotizaciones` (registrado en `ModulesAndPermissionsSeeder` y `PermissionCatalog`).

| Permiso | Capacidades |
| --- | --- |
| `read cotizaciones` | Consultar listado por alcance de sucursal (`current` / `all`), abrir consulta histórica por ID o folio exacto, consultar estado asíncrono del PDF y visualizar el PDF en el visor privado (`view`). |
| `create cotizaciones` | Acceder al formulario de emisión, previsualizar el escenario en el servidor (`/cotizaciones/simular`), buscar personas confirmadas de la sucursal activa, emitir nuevas cotizaciones, crear derivadas desde un antecedente y reintentar la generación del PDF cuando falló. |
| `download cotizaciones` | Descargar el archivo PDF original privado (`download`). |

Reglas de acceso (`CotizacionPolicy` y `DocumentoGeneradoPolicy`):

- Evaluados en el contexto del equipo actual de Spatie (con acceso global explícito para `is_super_admin`).
- Lectura, visor y descarga validan que la sucursal de la cotización sea accesible para el actor.
- Emisión, búsqueda de destinatarios y reintento exigen que la sucursal activa sea operable y coincida con la sucursal de la cotización (para reintentos) y que la empresa cumpla `OperacionEmpresa::Documentar` junto con datos documentales completos (`exigirDatosDocumentales()`).

## Rutas web

| Método y ruta | Nombre | Autorización | Propósito |
| --- | --- | --- | --- |
| `GET /cotizaciones` | `cotizaciones.index` | `read cotizaciones` o `create cotizaciones` (solo propias si carece de `read`) | Listado paginado en servidor (`scope`, `buscar`, `folio`, `estado_pdf`, `cliente_id`, `persona_id`, `sucursal_id`). |
| `GET /cotizaciones/nueva` | `cotizaciones.create` | `create cotizaciones` | Formulario de emisión con precarga opcional desde simulador, cliente, captura comercial o `antecedente_id` (validando acceso sobre el directorio de clientes/capturas). |
| `GET /cotizaciones/personas` | `cotizaciones.personas` | `create cotizaciones` + `read clientes` o `create clientes` | Búsqueda remota de clientes (con `read clientes`) y prospectos confirmados de la sucursal activa (propios si solo cuenta con `create clientes`; máx. 20 resultados). |
| `POST /cotizaciones/simular` | `cotizaciones.simular` | `create cotizaciones` | Cálculo puro del escenario en el servidor con condiciones efectivas, fiscalidad opcional y tolerancia controlada para CAT indisponible. |
| `POST /cotizaciones` | `cotizaciones.store` | `create cotizaciones` | Emisión transaccional e idempotente (`clave_creacion`), asignación de folio `COT`, persistencia del snapshot cifrado y despacho de `GenerarDocumentoPdf`. |
| `GET /cotizaciones/{cotizacion}` | `cotizaciones.show` | `view` sobre `Cotizacion` | Consulta histórica inmutable: comparación interna `base vs efectiva`, tabla completa, huellas SHA-256 y estado del PDF. |
| `GET /cotizaciones/{cotizacion}/estado` | `cotizaciones.status` | `view` sobre `Cotizacion` | Estado ligero para polling mientras el PDF está `pendiente` o `procesando`. |
| `POST /cotizaciones/{cotizacion}/reintentar` | `cotizaciones.retry` | `retry` sobre `Cotizacion` | Reintento controlado cuando el documento está `fallido` y aún no posee `archivo_hash`. |
| `GET /cotizaciones/{cotizacion}/pdf/ver` | `cotizaciones.pdf.view` | `view` sobre `Cotizacion` | Stream inline privado con verificación SHA-256 contra `archivo_hash` y auditoría `cotizacion.pdf_viewed`. |
| `GET /cotizaciones/{cotizacion}/pdf/descargar` | `cotizaciones.pdf.download` | `download` sobre `Cotizacion` | Descarga adjunta privada con verificación SHA-256 contra `archivo_hash` y auditoría `cotizacion.pdf_downloaded`. |

## Modelo de datos, inmutabilidad e idempotencia

- Migración aditiva: `database/migrations/2026_12_20_120000_create_cotizaciones_tables.php`.
- Hace anulables `documentos_generados.documento_plantilla_version_id` y `documentos_generados.cliente_id` para soportar cotizaciones con formato institucional propio y cotizaciones sin cliente vinculado.
- Crea la tabla `cotizaciones` con:
  - Folio de sucursal (`folio`, `folio_asignado_en`, `folio_historico`) con código `COT` (`TipoFolio::Cotizacion`), inicializando automáticamente la secuencia `cotizacion` en los `folio_ambitos` existentes.
  - Vínculo opcional a `antecedente_id`, `persona_id`, `cliente_id`, `captura_comercial_id`, `producto_crediticio_id`, `producto_version_id`, `documento_plantilla_version_id` y `documento_generado_id`.
  - Presentación nominal en PDF: `mostrar_nombre_pdf`, `nombre_visible_pdf` y `atendio_visible_pdf`.
  - `escenario_snapshot` cifrado en reposo (`encrypted:array`) con identidad de empresa/sucursal, destinatario, versión del producto, condiciones base/efectivas, tabla completa, resumen fiscal, CAT y plantilla resuelta.
  - Huellas criptográficas SHA-256: `condiciones_hash`, `escenario_hash` y `creacion_hash`.
  - Clave de idempotencia `clave_creacion` única por usuario (`unique(['creada_por', 'clave_creacion'])`). Reenviar la misma `clave_creacion` con la misma huella `creacion_hash` devuelve la cotización existente sin duplicar folio ni documento; reutilizarla con una carga distinta se rechaza con error de validación en español.
- `Cotizacion` impide mutaciones posteriores (solo permite enlazar `documento_generado_id` inicial desde `null`) y bloquea la eliminación física.
- En la consulta histórica, `derivadas` se filtra por autorización de lectura (`CotizacionPolicy::view`) y `antecedente` solo ofrece enlace cuando el actor puede consultar su sucursal (de lo contrario muestra únicamente la referencia textual discreta del folio).
- `GenerarDocumentoPdf` valida empresa activa con datos documentales, comprueba la integridad de `escenario_hash`, nunca sobrescribe un PDF si `archivo_hash` ya existe, escribe en `cotizaciones/{sucursal_id}/{cotizacion_id}/{documento_id}.pdf` y persiste tamaño y `archivo_hash` SHA-256 en transacción junto con la auditoría.

## Reglas de contenido del PDF

- **Plantilla opcional:** tipo `cotizacion` (`DocumentoPlantillaTipo::Cotizacion`) en **Plantillas documentales**. Variables permitidas: `empresa.*`, `documento.*`, `cotizacion.folio`, `cotizacion.fecha_emision`, `cotizacion.destinatario` y `cotizacion.sucursal` (sin variables `cliente.*` ni `garantia.*`). Las plantillas `cotizacion` se rechazan en el generador KYC de clientes.
- **Condiciones visibles:** solo condiciones efectivas cotizadas (sin tabla comparativa `base vs efectiva` y sin `formula_debug`). Las comisiones contingentes/por evento aparecen en una subsección informativa separada sin sumarse a la tabla.
- **Impuestos:** sin proyección fiscal o con fiscalidad sin determinar, no se muestra columna de impuestos ni ceros simulados y se imprime aviso destacado anterior a impuestos. Con proyección fiscal completa se muestran columna, totales, desglose conciso por concepto/tratamiento, impuestos iniciales y aviso de uso (`prueba` vs `institucional`).
- **CAT:** muestra el CAT efectivo informativo (o CAT base sin ajustes); si `cat_aplica = false` o los flujos no permiten determinarlo, muestra `CAT no disponible` con motivo legible sin bloquear la emisión.
- **Pie de página:** folio, fecha de emisión, huella corta (`escenario_hash` de 12 caracteres hexadecimales) y numeración de páginas.

## Auditoría

Los seis eventos del módulo (`cotizacion.issued`, `cotizacion.pdf_generated`, `cotizacion.pdf_failed`, `cotizacion.pdf_retried`, `cotizacion.pdf_viewed`, `cotizacion.pdf_downloaded`) están registrados en la [matriz única de eventos](auditoria-eventos.md). Los bloqueos operativos por estatus o datos documentales de empresa reutilizan `empresa.operacion_bloqueada` con la cotización como sujeto cuando existe.

## Configuración, migración y seeders

- **Migración:** `php artisan migrate` (aditiva; inicializa la secuencia `cotizacion` para ámbitos de folio existentes).
- **Seeders:** ejecutar `php artisan db:seed --class=ModulesAndPermissionsSeeder` y `php artisan db:seed --class=MenubarItemsSeeder` (o `SystemSeeder`) para registrar el módulo `cotizaciones`, sus tres permisos (`read/create/download cotizaciones`) y los accesos de menú, luego asignar los permisos a los roles deseados.
- **Variables de entorno:** no añade variables nuevas; reutiliza `config/documentos.php` (`DOCUMENTOS_DISK`, `DOCUMENTOS_PDF_RENDERER`, `DOCUMENTOS_PDF_TIMEOUT`, `DOCUMENTOS_NODE_BINARY`, `DOCUMENTOS_NODE_MODULES_PATH`, `DOCUMENTOS_CHROME_PATH`).
- **Cola:** el worker que procese `GenerarDocumentoPdf` debe contar con Node y Chrome configurados conforme a [documentos y plantillas](documentos-y-plantillas.md).

## Evidencia visual sintética

- [Consulta histórica en escritorio](../assets/cotizaciones-08/show-desktop.png)
- [Consulta histórica en modo oscuro](../assets/cotizaciones-08/show-dark.png)
- [Formulario de emisión desde cliente en móvil (390px)](../assets/cotizaciones-08/create-mobile.png)

## Preparación de ofertas PF

`create cotizaciones` permite preparar en la sucursal operativa y consultar las propuestas propias. `read cotizaciones` permite consultar las de las sucursales accesibles. Seleccionar destinatario conserva los permisos de clientes y capturas.

| Ruta web | Efecto |
| --- | --- |
| `GET /cotizaciones/propuestas` | Consulta paginada por nombre con `buscar` |
| `GET /cotizaciones/propuestas/{id}` | Revisión exacta, estimaciones originales y enlaces autorizados |
| `POST /cotizaciones/propuestas/previa` | Verifica identidad, política y proyección contractual y devuelve la vista con huella |
| `POST /cotizaciones/propuestas` | Revalida y guarda una revisión con la huella y clave de creación por autor |
| `GET /cotizaciones/nueva?anterior_id={id}` | Precarga la revisión para preparar otra |

La migración aditiva crea `propuestas`. Los plazos civiles inclusivos se estiman con la fecha de Empresa y admiten de 1 a 365 días. La vigencia parte de 30 y la reserva de `reserva_dias` en la política vigente. La falta de CAT se explica en pantalla. Se distingue la configuración fiscal de prueba. Un cambio de destinatario requiere una propuesta independiente para evitar mezclar historiales. Se exige fiscalidad suficiente para el escenario, la mora y cargos contingentes aplicables. El guardado no crea folio de oferta, PDF, solicitud ni reserva. [Decisión](../explanation/adr-0064-preparacion-ofertas.md).

## Oferta vinculante PF

El [ADR 0065](../explanation/adr-0065-oferta-pf.md) delimita la operación de prueba. La migración `2026_12_20_140000_create_ofertas_pf` agrega `ofertas` y `producto_suspensiones` sin reinterpretar solicitudes directas. Aplicar `ModulesAndPermissionsSeeder` y asignar por equipo las facultades necesarias. Sin variables nuevas. No revertir eliminando tablas con operaciones.

Desde la revisión exacta, `POST /cotizaciones/propuestas/{id}/{accion}` valida equipo, sucursal y huella. Exige lectura de Cotizaciones. `autorizar` requiere `authorize cotizaciones` incluso si se conservan precios base. Permite autorizar la propia. `emitir` exige `issue cotizaciones` y autorización anterior. La política reemplazada antes de emitir requiere nueva revisión. El importe debe poder expresarse en centavos. Superar el tope de riesgo genera una advertencia también en el PDF, sin publicar el límite.

El PDF OFE usa el archivo privado, huella y recuperación de Cotizaciones. La fecha de emisión determina el vencimiento incluso si falla el trabajo. Los reintentos recuperan el mismo folio. La vigencia predeterminada es 30 días. Ambas duraciones admiten entre 1 y 365 días naturales inclusivos según Empresa.

`solicitud` recupera el borrador o lo crea con permisos de Solicitudes. Puede crearse con PDF pendiente. La sustitución requiere referencia y versión de un borrador o devolución de la misma persona y oficina, con permiso de edición. Mantiene historial y requiere ejercer la nueva oferta. Rechazo y cancelación cierran el uso.

[Emisión de prueba](../assets/ofertas-11/oferta.png) · [Reserva en móvil](../assets/ofertas-11/reserva.png) · [Continuidad](originacion-solicitudes.md#solicitudes-con-oferta-pf).

## Crédito empresarial en QA

La oferta PM requiere política manual habilitada en pruebas y razón social visible. El contacto comercial es opcional. La representación se confirma al ejercer. [Contrato de originación](originacion-solicitudes.md#crédito-empresarial-manual-y-respaldos).
