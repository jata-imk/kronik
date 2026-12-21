# ADR 0068 · Requisitos de expediente y revisión económica PF/PM

Decisión aceptada e integrada mediante la [PR #140](https://github.com/jata-imk/kronik/pull/140) del [incremento 14](roadmap-cotizacion-solicitud-credito.md). Ámbito de desarrollo y QA.

## Contexto

Una misma PF puede ser acreditada, aval y representante de varias empresas. La identidad común no acredita facultades ni autoriza a tomar un archivo de otra empresa. Las políticas de producto, la revisión humana de poderes, los consentimientos SIC y el contrato tienen sus propios controles. El expediente necesita mostrar pendientes sin cambiar esos contratos ni reconstruir el pasado con la política de hoy.

## Decisión

Versionar reglas en la configuración institucional de la instalación, común a sus sucursales. Reutilizar las clases existentes y permitir nombres propios. Publicar una nueva versión conserva el catálogo anterior, actor y fecha. Un retiro impide nuevas selecciones y permite atender la política que aún lo exige. Conservar las claves de reglas anteriores del producto y sumar requisitos por titular. La solicitud toma la versión institucional al primer envío. Las revisiones anteriores a esta funcionalidad mantienen su contrato original. Un reenvío de una solicitud antigua registra la versión inicial de expediente y aplica la política de producto que se incorpora a la nueva revisión.

La fecha civil de la empresa determina el día de recepción predeterminado, el aviso y el último día válido inclusive. Conservar la fecha registrada al recibir una versión. Una revisión posterior de reglas no mueve esa fecha. La recepción autorizada acepta el archivo y conserva al responsable. Se mantiene la revisión de recibidos anteriores. Para los nuevos requisitos de participantes, confirmar el archivo exacto dentro de la solicitud y el rol. Los poderes conservan el vínculo con su participación.

Una confirmación económica explícita escribe una fotografía cifrada incluso sin cambios. Una edición ordinaria no renueva el plazo. La evidencia de evaluación incluye datos económicos y archivos relevantes para esa decisión. Una confirmación idéntica no cambia por sí sola la evaluación. El control documental y el económico se configuran por separado. Ninguno altera proyecciones, precios, reservas ni operaciones en cartera.

## Consecuencias

- El expediente vigente y la solicitud pueden mostrar exigencias diferentes. El expediente abierto desde la operación muestra las de esa operación. La vigencia se comprueba al actuar.
- No se crean recordatorios externos, procesos programados ni indicadores de riesgo. La búsqueda consulta metadatos y el detalle comprueba la existencia del archivo.
- El historial económico necesita la clave de la instalación. Respaldar juntos base, claves y almacenamiento privado. La reversión del esquema se detiene cuando ya hay evidencia nueva.
- Se mantienen las decisiones de [expediente PM](adr-0060-expediente-persona-moral.md) y [SIC](adr-0067-rcc-pm-reutilizacion.md). El [contrato operativo](../reference/expediente-clientes.md) describe fechas, permisos y excepciones.
