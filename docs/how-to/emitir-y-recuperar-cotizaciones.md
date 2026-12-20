# Emitir, consultar y recuperar cotizaciones informativas

Procedimiento operativo y de validación QA para el módulo de **Cotizaciones**
([contrato técnico](../reference/cotizaciones.md), [ADR 0063](../explanation/adr-0063-cotizaciones-pdf-informativo.md)).

## Requisitos previos

1. Aplicar migraciones pendientes (`php artisan migrate`) en el entorno confirmado.
2. Registrar el módulo y sus permisos en instalaciones existentes:
   - `php artisan db:seed --class=ModulesAndPermissionsSeeder`
   - `php artisan db:seed --class=MenubarItemsSeeder`
3. Asignar `read cotizaciones`, `create cotizaciones` y `download cotizaciones` al rol correspondiente en el equipo de trabajo.
4. Verificar que la **Empresa** esté en estatus **Activa** con datos documentales completos (RFC, razón social/nombre, régimen fiscal, domicilio y correo) y que exista al menos una **versión activa y vigente** de producto crediticio.
5. Confirmar que el worker de colas cuente con Browsershot (Node + Chrome) configurado conforme a [documentos y plantillas](../reference/documentos-y-plantillas.md).

## Configurar folio `COT` y plantilla opcional

1. En **Configuración → Sucursales → Folios**, revisar el prefijo y el siguiente consecutivo de **cotización** (`COT`, ejemplo `MTZ-COT-000001`). La vista previa no reserva números.
2. Opcionalmente, en **Configuración → Documentos y plantillas**, crear y activar una plantilla de tipo **Cotización informativa** (`cotizacion`). Si se selecciona al emitir, aportará encabezado, introducción, pie, marca de agua e imágenes PNG institucionales; sin plantilla seleccionada, Kronik utiliza su encabezado institucional con los datos de Empresa y Sucursal.

## Emitir una cotización informativa

1. Ingresar a **Cotizaciones → Nueva cotización**, o acceder con datos precargados desde:
   - El **Simulador de crédito simple** en **Productos crediticios** (*Emitir cotización informativa*).
   - Una ficha confirmada en **Prospectos** (*Nueva cotización*).
   - El detalle o expediente de un **Cliente** (*Nueva cotización*).
   - Una cotización histórica existente (*Nueva basada en esta*, enlazada como antecedente).
2. Seleccionar la versión activa del producto y, si se desea, una plantilla activa de tipo `cotizacion`.
3. Definir el destinatario (opcional):
   - **Sin persona / nombre libre:** capturar opcionalmente un nombre visible y `Atención a`, sin crear prospectos ni clientes.
   - **Vincular persona existente:** buscar un cliente o prospecto confirmado de la sucursal activa y elegir si su nombre aparece en el PDF.
4. Ajustar monto, fecha estimada, periodicidad, plazo, método, comisiones opcionales, proyección fiscal (si la versión tiene fiscalidad completa) y condiciones efectivas opcionales.
5. Pulsar **Calcular vista previa** para validar el cálculo en el servidor y luego **Emitir cotización y generar PDF**.

## Consultar, descargar y recuperar por folio

- En **Cotizaciones**, usar el filtro de sucursal (`Sucursal activa` o `Todas las asignadas`), búsqueda general, filtro por estado del PDF o el buscador **Abrir por folio exacto** (p. ej. `MTZ-COT-000001`).
- La consulta histórica muestra el folio, antecedente (si existe), resumen de obligaciones y CAT, aviso fiscal, comparación interna `base vs efectiva`, tabla completa de amortización y huellas SHA-256.
- Usar **Ver PDF** (permiso `read cotizaciones`) para abrir el visor privado o **Descargar PDF** (permiso `download cotizaciones`) para obtener los bytes originales verificados contra `archivo_hash`.

## Recuperar ante fallo del worker

Si el worker de PDF falla (por ejemplo, timeout o indisponibilidad temporal de Chrome/almacenamiento):

1. La cotización conserva su folio `COT`, su `escenario_snapshot` cifrado y sus huellas; el documento queda en estado **Generación fallida** con un mensaje sanitizado y auditoría `cotizacion.pdf_failed` (actor sistema, contexto original preservado).
2. Una vez resuelta la incidencia operativa y verificando que la empresa siga activa con datos documentales, un usuario con `create cotizaciones` en la sucursal de la cotización pulsa **Reintentar PDF**.
3. El sistema registra `cotizacion.pdf_retried` y vuelve a despachar `GenerarDocumentoPdf` sobre el mismo registro y el mismo `escenario_snapshot`, conservando el folio original. Si el original ya tiene `archivo_hash`, el reintento se rechaza para proteger la inmutabilidad.

## Lista de comprobación QA manual en VPS

- [ ] Emisión sin persona (anónima y con nombre libre) y con persona vinculada (PF y PM con `Atención a`, alternando visibilidad en PDF); comprobar que no se crean prospectos ni clientes.
- [ ] Emisión con plantilla `cotizacion` activa y sin plantilla (formato propio Kronik); comprobar PDF multipágina (48 periodos) con encabezado/pie repetido, aviso no vinculante, fecha de emisión, folio y huella corta.
- [ ] Modificar nombre de persona, versión del producto y plantilla después de emitir; comprobar que la consulta y los bytes del PDF descargado permanecen idénticos (mismo SHA-256).
- [ ] Probar fiscalidad sin determinar / anterior a impuestos (sin columna de ceros) y proyección fiscal completa (columna, totales, desglose y aviso `prueba`/`institucional`).
- [ ] Probar escenario con `cat_aplica = false` o CAT indisponible y confirmar leyenda `CAT no disponible` sin bloqueo.
- [ ] Verificar permisos diferenciados (`read` sin descargar/reintentar/crear, `download` separado, bloqueo por otra sucursal y bloqueo con empresa inactiva).
- [ ] Comprobar en Bitácora de actividad los seis eventos `cotizacion.*` sin datos personales, importes ni contenido documental en metadatos.

## Preparar una oferta para persona física

1. En Productos crediticios, abre la política de originación de la versión y crea una nueva con **Reserva de condiciones en días**. Si se deja vacía, siguen disponibles las cotizaciones informativas y solicitudes ordinarias. La vigencia de aprobación tiene su propio campo.
2. Abre una nueva cotización o deriva una existente. Selecciona una persona física confirmada de la sucursal y captura las condiciones.
3. En **Preparar oferta**, ajusta los plazos y pulsa **Vista previa de oferta**. Comprueba destinatario, comparación, impuestos, CAT y fechas estimadas de emisión y primer envío a revisión.
4. Pulsa **Guardar propuesta**. Si cambió la política, revisa la nueva vista previa. Si falta configuración fiscal, solicita su actualización y emite solo una cotización informativa sin proyección fiscal.
5. Recupera la propuesta por nombre en **Cotizaciones → Propuestas de oferta**. Usa **Preparar nueva revisión** para conservar el original. La leyenda «Propuesta en preparación. No reserva condiciones ni autoriza el crédito» aplica a todas las revisiones.

## Comprobar oferta PF en QA

1. Elegir una PF confirmada y preparar una propuesta con impuestos y política de reserva. Comparar tasa y cargos.
2. Autorizar, emitir y descargar OFE. Revisar aviso de prueba, vencimiento y reserva. Confirmar que el reintento conserva el original.
3. Crear solicitud, completar expediente y confirmar aceptación al enviar. Verificar la reserva. Devolver y reenviar sin ampliarla.
4. Aprobar y formalizar. Devolver para cambiar la fecha, comprobar la nueva tabla y firmar otro paquete. Suspender antes de desembolsar y comprobar el bloqueo. Reanudar y verificar el desembolso QA y primer pago.
5. Para una oferta vencida, preparar otra revisión y elegir sustituir en el borrador o devolución. Verificar el historial y nuevo ejercicio.

Consultar [condiciones y permisos](../reference/cotizaciones.md#oferta-vinculante-pf).
