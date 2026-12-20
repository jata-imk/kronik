# ADR 0064 · Preparación de ofertas PF

Aceptado el 20/12/2026. Complementa el [ADR 0054](adr-0054-identidad-ofertas-condiciones.md).

## Contexto

Una cotización puede ser anónima y carecer de impuestos. Para preparar una oferta hace falta identificar al destinatario y comprobar el cálculo que requerirá la formalización.

## Decisión

Guardar revisiones inmutables, vinculadas opcionalmente a una cotización y a una revisión previa. Conservar evidencia financiera del motor existente y referencias exactas de identidad, versión y política. Contrastar la huella de la vista previa al guardar bajo bloqueo. Usar los permisos de Cotizaciones.

## Consecuencias

El historial conserva estimaciones incluso tras reemplazar la política. Cada revisión vuelve a validar la configuración. Preparar no altera cartera ni genera obligaciones. La autorización, emisión y ejercicio corresponden al 11. Véase el [contrato](../reference/cotizaciones.md#preparación-de-ofertas-pf).
