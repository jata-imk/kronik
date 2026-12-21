# Documentos digitales y plantillas

## Alcance

El catálogo administra plantillas globales de consentimiento SIC, garantías, contratos y cotizaciones informativas (`cotizacion`, opcionales). Cada plantilla conserva versiones borrador, activas y retiradas. Los contratos no generan archivo final hasta que exista el contexto de originación; las plantillas `cotizacion` se utilizan exclusivamente en el módulo de [Cotizaciones](cotizaciones.md) y no están habilitadas en el generador KYC de clientes.

## Estados y reglas

- Borrador: editable si todavía no se utilizó.
- Activa: disponible para generar y completamente inmutable.
- Retirada: no genera documentos nuevos; conserva historial y archivos existentes.
- Pendiente/procesando/generado/fallido: estados operativos de un documento solicitado a la cola.

Activar una versión retira la activa anterior. Para cambiar una versión activa debe duplicarse. El hash de contenido identifica exactamente la redacción utilizada.

## Variables

Las variables usan sintaxis `{{clave.tecnica}}`. El panel permanece visible durante la edición en escritorio, permite buscar por nombre, clave u origen y agrupa las claves por Documento, Empresa, Cliente y Garantía. Solo muestra las aplicables al tipo seleccionado. Una clave desconocida o incompatible impide guardar o activar. Los valores se escapan como texto y una variable obligatoria sin dato impide generar con un mensaje legible.

«Obligatoria» significa que necesita un dato si se utiliza, no que deba insertarse en todas las redacciones. El cuerpo exige texto visible; no admite únicamente espacios, imágenes o saltos de página.

## Edición y presentación

Quill admite títulos 1–3, fuentes locales sans/serif/monoespaciada, tamaños discretos de 8 a 36 pt, énfasis, alineación, sangrías, listas, citas, color y resaltado. Encabezado y pie se editan por separado. El cuerpo admite saltos manuales; el PDF usa A4 vertical y rechaza encabezados o pies superiores a 60 mm.

La presentación por versión contiene `formato: 2` y `marca_agua` (texto opcional, máximo 80 caracteres, sin variables). Los nuevos hashes incluyen esa presentación y los hashes de los recursos; la migración no recalcula hashes históricos.

La biblioteca global recibe imágenes privadas PNG/JPEG de hasta 2 MB y 2048 × 2048 px, recodificadas por GD a PNG. Recursos UUID inmutables y referencias por versión evitan cambios retroactivos de logotipos. Se permite ancho de 24–650 px y texto alternativo de hasta 160 caracteres. No hay URLs externas, SVG ni eliminación de recursos desde la aplicación. La carga registra un evento de auditoría sin contenido ni rutas del archivo.

Las previsualizaciones guardada y sin guardar ofrecen HTML continuo con datos sintéticos, sin crear registros de generación ni invocar el renderer PDF. PDF real queda como acción explícita opcional. PDF.js presenta todas las páginas en scroll continuo y conserva navegación por página, zoom y ajuste al ancho. Cada solicitud exige permiso de lectura; previsualizar cambios y cargar recursos exige además creación o actualización. Ambos endpoints de trabajo tienen límite de 10 solicitudes/minuto/usuario. Ver [guía de edición y despliegue](../how-to/editar-plantillas-documentales.md).

## Archivos privados

PDF, JPG y PNG permanecen en el disco privado. Las rutas de vista y descarga autentican y autorizan cada solicitud, resuelven el archivo desde el modelo, impiden recorridos de ruta y vuelven a verificar MIME y extensión. Las respuestas no se almacenan en caché y no exponen la ruta física.

El visor obtiene un blob de una ruta autenticada y descarta su URL al cerrarse. Abrir el visor y descargar son eventos distintos; nunca se registra el contenido.

## Operación

La generación usa la cola configurada de Laravel. Un identificador UUID de idempotencia evita repetir una misma solicitud técnica. Para la misma combinación de cliente, versión y garantía, una generación pendiente o en proceso bloquea otra; un PDF terminado exige confirmación explícita antes de crear una copia nueva. Cada copia conserva su propio snapshot, hash, archivo y auditoría. Los intentos y archivos no se eliminan, y el expediente los pagina de diez en diez del más reciente al más antiguo. Los errores visibles no incluyen HTML, datos personales, paths ni salida del proceso.

La configuración relacionada se encuentra en `config/documentos.php` y usa `DOCUMENTOS_DISK`, `DOCUMENTOS_PDF_RENDERER`, `DOCUMENTOS_PDF_TIMEOUT` y `DOCUMENTOS_MAX_UPLOAD_KB`.

Medición de encabezado/pie y generación comparten el presupuesto de
`DOCUMENTOS_PDF_TIMEOUT`, con reloj monotónico. Se acota a 50 segundos en total
para reservar persistencia dentro del job existente de 55, y a 35 por subproceso.
La medición no sustituye ese presupuesto por 10 segundos fijos. El preflight de
CI y la integración real comprueban encabezado, pie y fuentes locales; no crean
registros de dominio ni actividad adicional. Se conservan eventos, reintentos,
snapshots y errores sanitizados del flujo documental.

## Identificadores conservados

Los contratos nuevos admiten `solicitud.folio` y `contrato.folio`, congelados al preparar. El anexo los imprime también. Los PDF históricos no se reescriben al completar folios. [Contrato de folios](folios.md).

Las plantillas de tipo `cotizacion` admiten variables `empresa.*`, `documento.*`, `cotizacion.folio`, `cotizacion.fecha_emision`, `cotizacion.destinatario` y `cotizacion.sucursal` (sin variables `cliente.*` ni `garantia.*`). Para cotizaciones informativas, `documentos_generados` permite `documento_plantilla_version_id` y `cliente_id` nulos (formato institucional propio de Kronik y cotizaciones sin cliente vinculado), conservando `documentable` hacia `Cotizacion` y verificación de integridad SHA-256 en visor y descarga. Ver [Cotizaciones informativas](cotizaciones.md).

## Consulta y paginación

El [contrato transversal de contexto y listados](contexto-sucursal-consultas.md)
describe parámetros de consulta, paginadores y selección independiente de la
página, conservando los permisos y la naturaleza global o por equipo del módulo.

## Consulta del editor

Ver versión abre el editor completo de la versión seleccionada en consulta,
con encabezado, cuerpo, pie, variables y presentación. Quill queda deshabilitado,
sin biblioteca, inserciones ni envío. Las vistas HTML y PDF usan GET del ID guardado;
la previsualización de cambios sigue reservada a edición. Estado de plantilla y
estado de versión se identifican por separado.

Actualizar/activar/retirar serializan por plantilla y revalidan la versión
persistida, rechazando instancias desactualizadas. Ver [contrato transversal](consulta-edicion-historicos.md).

La vista HTML reutiliza compilador, saneamiento, recursos verificados y estilos/fuentes locales del PDF, en un iframe aislado. Los cambios sin guardar usan una ruta propia autorizada por creación o edición efectiva; la consulta usa el ID exacto. Ver [previas compartidas](plantillas-notificaciones.md#previsualización).

## Crédito empresarial en QA

En empresa, cliente.nombre_completo resuelve la razón social. El anexo contractual conserva funciones y espacios de firma. Conservar exactamente la razón social. Las variables cliente.curp y cliente.fecha_nacimiento se resuelven vacías incluso cuando existen datos personales legados. [Contrato de originación](originacion-solicitudes.md#crédito-empresarial-manual-y-respaldos).
