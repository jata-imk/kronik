# ADR 0059 · Identidad y atención entre sucursales

## Estado y contexto

Decisión del 15/12/2026 para el incremento 03, integrado mediante la [PR #125](https://github.com/jata-imk/kronik/pull/125). Sustituye la propuesta de aprobación por origen o revisión institucional y precisa los ADR [0005](adr-0005-contextos-equipo-sucursal.md) y [0054](adr-0054-identidad-ofertas-condiciones.md). Una persona puede acudir a varias oficinas y compartir teléfono o correo con otra persona. Exigir autorización de origen demoraba la atención sin demostrar identidad.

## Decisión

Una persona institucional tiene como máximo un expediente y una relación por sucursal. La responsable se conserva en `clientes.sucursal_id`. La relación `persona_sucursal` distingue responsabilidad sola de atención confirmada mediante la referencia a la primera captura. Un traslado retira la responsabilidad anterior y conserva las atenciones confirmadas. Una baja permitida conserva la persona comercial y retira la copia de contactos del expediente.

La decisión humana en la sucursal de atención permite vincular, registrar otra identidad o continuar pendiente. El contacto exacto solo sugiere candidatos. La ficha mantiene lo declarado en esa atención. El bloqueo institucional serializa escrituras cortas y la revisión firmada detecta cambios entre búsqueda y decisión. La operación y la auditoría se confirman juntas. Se acepta el coste de serializar estas escrituras. Una notificación informativa a origen queda para evaluación posterior.

## Consecuencias

El acceso al expediente depende de las sucursales vinculadas. Cada operación conserva su sucursal. En el 05 el borrador reutilizará la persona confirmada en la oficina operativa activa, autorizada y vinculada, aunque otra oficina sea responsable del expediente. Crear y convertir será atómico. Completar el expediente o cambiar de contexto conservará la propiedad original. Validar la misma persona al asociar y enviar.

[Contrato de consulta y captura](../reference/expediente-clientes.md#captura-comercial)
