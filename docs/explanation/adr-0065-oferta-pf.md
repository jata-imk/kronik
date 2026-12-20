# ADR 0065 · Oferta vinculante PF y suspensión de originación

Aceptado para desarrollo y QA el 20/12/2026. Complementa los ADR [0054](adr-0054-identidad-ofertas-condiciones.md), [0062](adr-0062-continuidad-financiera.md) y [0064](adr-0064-preparacion-ofertas.md).

## Contexto

La revisión comercial conserva el precio pero no constituye un compromiso. Cambiar el catálogo durante la evaluación podía impedir honrar una versión retirada o recalcular pagos con otro calendario.

## Decisión

Autorizar y emitir son facultades distintas. La emisión identifica la propuesta exacta, conserva la política comercial y reutiliza la infraestructura de PDF privado con folio OFE y texto vinculante de prueba. El borrador y la confirmación verbal no inician reserva. La aceptación se acredita por el operador junto con el primer envío válido.

Usar la versión de calendario de la oferta incluso al cambiar disposición. Conservar las comprobaciones de riesgo actuales y la vigencia independiente de aprobación, acotando las aprobaciones posteriores al vencimiento original. Una orden expresa de suspensión por producto o versión prevalece sobre la continuidad por retiro ordinario.

## Consecuencias

Se requieren migración y permisos de equipo. Conservar las evidencias anteriores y todas las revisiones por ID. Si falta cobertura del calendario, cambiar la fecha o renovar. Las nuevas operaciones vinculantes quedan restringidas a desarrollo, E2E y QA. Véase el [contrato de oferta](../reference/cotizaciones.md#oferta-vinculante-pf).
