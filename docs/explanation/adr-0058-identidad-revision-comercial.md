# ADR 0058 · Identidad y revisión comercial entre sucursales

## Contexto

La identidad de un expediente legado puede corresponder a un aval que vuelve como prospecto. Un teléfono o buzón puede pertenecer a varias personas o empresas. Cada oficina necesita capturar sus propios datos sin obtener acceso implícito al expediente de otra oficina.

## Decisión

La captura comercial mantiene nombre, tipo, contacto y contexto originales. Referencia a `personas` cuando se confirma el vínculo. Los contactos de origen del expediente se indexan para coincidencia exacta y conservan su procedencia. Los datos aportados al reutilizar una identidad permanecen en la ficha comercial de la oficina solicitante.

Una coincidencia externa impide crear otra identidad en el acto. La ficha pendiente conserva la captura. Una sola sucursal de origen puede resolver con permiso explícito. La revisión institucional cubre varios orígenes, sucursales inactivas y cambios de evidencia. Confirmar un vínculo o autorizar otra identidad requiere acción humana.

Las decisiones de búsqueda al guardar, los cambios de contacto legado y las resoluciones se serializan con un bloqueo transaccional breve para la institución. Así, dos guardados concurrentes del mismo contacto ven el resultado de la operación anterior. El costo es la serialización de escrituras de identidad. Los contactos compartidos siguen siendo válidos.

## Consecuencias

La baja permitida de un expediente retira su copia de contactos y conserva la persona con referencias comerciales. La auditoría de captura y resolución se guarda con la operación. La conversión al borrador se incorpora en el incremento 05.

[Contrato del expediente y captura comercial](../reference/expediente-clientes.md) · [ADR 0054](adr-0054-identidad-ofertas-condiciones.md)
