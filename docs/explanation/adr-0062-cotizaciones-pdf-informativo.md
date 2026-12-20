# ADR 0062 · Cotizaciones informativas y conservación del PDF original

- **Estado:** Aceptada (implementada en Incremento 08; despliegue y QA manual en VPS pendientes)
- **Fecha:** 2026-12-19
- **Contexto:** Iniciativa de cotización a crédito ([roadmap](roadmap-cotizacion-solicitud-credito.md), [ADR 0054](adr-0054-identidad-ofertas-condiciones.md), [ADR 0059](adr-0059-identidad-revision-comercial.md)). Dependencias cumplidas: Incrementos 03 y 07.

## Contexto

El Incremento 07 incorporó el cálculo de condiciones efectivas por escenario en el simulador de crédito simple, manteniendo el cálculo puro sin persistencia ni evidencia. Antes de habilitar reservas comerciales, autorización de ofertas vinculantes (Incrementos 10–11) o formalización en cartera (Incremento 09), el área comercial necesita emitir cotizaciones estrictamente informativas que conserven folio, versión exacta del producto, condiciones base y efectivas, resultados completos y los bytes exactos del PDF original entregado al interesado, con o sin persona vinculada.

## Decisiones aprobadas (A1–A6)

1. **Presentación y plantilla institucional opcional (A1):** Se incorpora el tipo de plantilla `cotizacion` en **Plantillas documentales** (`DocumentoPlantillaTipo::Cotizacion`) como complemento opcional. Si se elige una versión activa de plantilla `cotizacion`, esta aporta encabezado, introducción, pie, marca de agua y recursos PNG embebidos en base64; si no se selecciona ninguna, Kronik renderiza el formato institucional propio con la identidad de Empresa y Sucursal. En ambos casos, el resumen financiero estructurado y la tabla completa de amortización se renderizan del lado del servidor mediante el mismo `DocumentoPdfRenderer` (Browsershot) y `DocumentoEstilos` compartidos.
2. **Separación entre PDF externo y consulta interna (A2):** El PDF informativo muestra exclusivamente las **condiciones efectivas cotizadas** (tasa ordinaria efectiva, tasa moratoria efectiva informativa, comisiones aplicadas y una subsección informativa separada para comisiones contingentes/por evento sin sumarlas en la tabla). No expone `formula_debug` ni fórmulas de diagnóstico. La consulta interna histórica (`/cotizaciones/{id}`) conserva y exhibe la comparación completa `base vs efectiva` y las huellas criptográficas.
3. **Textos informativos, fechas y entorno (A3):** Toda cotización incluye un aviso explícito de carácter no vinculante (*no constituye oferta vinculante, autorización de crédito, reserva de condiciones ni compromiso de otorgamiento*), distintivo `COTIZACIÓN INFORMATIVA` y únicamente la fecha de emisión en la zona horaria de la empresa (sin fecha de vigencia ni vencimiento vinculante en 08). En entornos no productivos se imprime un aviso discreto de entorno de prueba, distinto de la marca de agua del paquete contractual QA.
4. **Impuestos y CAT (A4):** Si la versión del producto tiene fiscalidad sin determinar o el operador emite sin proyección fiscal, el escenario y el PDF presentan importes anteriores a impuestos con aviso destacado, sin columna de impuestos en cero y sin asumir exención ni tasa cero. Si se incluye proyección fiscal completa, el PDF agrega columna de impuestos, totales, desglose conciso por concepto/tratamiento, resumen fiscal inicial y aviso del uso configurado (`prueba` vs `institucional`). Para CAT se muestra el CAT efectivo informativo del escenario (o el CAT base si no hay ajustes); si `cat_aplica = false` o no es matemáticamente determinable para los flujos del escenario, se muestra **`CAT no disponible`** con el motivo explícito sin bloquear la emisión informativa.
5. **Folio, antecedente y destinatario opcional (A5):** Se registra el tipo de folio `TipoFolio::Cotizacion` (`COT`) por sucursal en `FolioService` (p. ej. `MTZ-COT-000001`), configurable desde **Sucursales → Folios**. Una cotización derivada puede enlazar `antecedente_id`, visible en la consulta interna y como referencia discreta en el PDF. Con persona vinculada (cliente o prospecto confirmado de la sucursal activa) se ofrece control para mostrar u ocultar el nombre en el PDF (visible por defecto; en PM muestra razón social y `Atención a` opcional). Sin persona se admite nombre libre opcional sin crear prospectos ni convertir a cliente.
6. **Conservación del original, estatus de empresa y permisos (A6):** El PDF original se almacena en el disco privado (`cotizaciones/{sucursal_id}/{cotizacion_id}/{documento_id}.pdf`) vinculado mediante `DocumentoGenerado` (ahora con `documento_plantilla_version_id` y `cliente_id` anulables para admitir cotizaciones sin plantilla o sin cliente). El pie incluye folio, fecha de emisión, huella corta (`escenario_hash` de 12 hex) y paginación. Tanto la emisión como el worker exigen empresa activa con datos documentales (`OperacionEmpresa::Documentar` + `exigirDatosDocumentales()`). Una vez generado el archivo (`archivo_hash` presente), el worker nunca sobrescribe el original. El módulo dedicado `cotizaciones` expone los permisos `read cotizaciones`, `create cotizaciones` y `download cotizaciones` en el equipo actual, combinados con el acceso a la sucursal de la cotización.

## Compatibilidad con Incrementos 07 y 09

- No se modifican las firmas obligatorias ni los contratos compartidos de `CondicionesSimulacion`, `SimularCreditoRequest` ni `condicionesSimulacion.js`.
- `SimuladorCreditoSimple::simular()` únicamente añade el parámetro opcional al final `bool $permitirCatIndisponible = false`, manteniendo comportamiento idéntico para todos los invocadores actuales (07 y 09).
- Las rutas y pantallas de cotizaciones son aditivas y no crean ofertas vinculantes, reservas, aprobaciones ni registros en cartera.

## Consecuencias

- Las modificaciones posteriores a la persona, el producto crediticio, su versión o la plantilla documental nunca alteran la consulta histórica ni los bytes descargados del PDF original (verificados por SHA-256).
- Los fallos del worker conservan folio, snapshot cifrado y estado `fallido`, permitiendo reintentar de forma idempotente únicamente mientras el original no haya sido generado y auditando cada transición sin exponer datos sensibles.
- `ResetDevelopmentDataService` y `ResetDataFiles` clasifican la tabla `cotizaciones` y el patrón de archivos privados `cotizaciones/{sucursal}/{cotizacion}/{doc}.pdf` para mantener el reinicio QA íntegro.

## Documentación relacionada

- [Referencia de cotizaciones](../reference/cotizaciones.md)
- [Cómo emitir, consultar y recuperar cotizaciones](../how-to/emitir-y-recuperar-cotizaciones.md)
- [Folios de negocio](../reference/folios.md)
- [Documentos digitales y plantillas](../reference/documentos-y-plantillas.md)
- [Eventos de auditoría](../reference/auditoria-eventos.md)
