# ADR 0066 · Representación y evaluación manual empresarial

Aceptado para QA el 20/12/2026. Complementa [expediente PM](adr-0060-expediente-persona-moral.md), [participantes](adr-0061-participantes-operacion.md) y [ofertas](adr-0065-oferta-pf.md).

## Contexto

Una empresa puede pedir crédito directamente o ejercer una oferta. La persona que atendió una llamada puede ser distinta de quien celebra el contrato. La integración de Clientes acredita un instrumento vigente y sus documentos, pero el alcance de las facultades necesita comprobación humana.

## Decisión

Conservar la empresa como titular. La política versionada activa expresamente la vía manual PM. Un envío de esa vía selecciona a los representantes de la operación y recoge una confirmación humana de suficiencia. Comprobar de nuevo la selección, los instrumentos y los documentos hasta el desembolso. Una copia conjunta requiere revisión individual por participación. El alcance de cada obligación queda en la revisión.

La política de producto y la devolución expresan requisitos independientes de aval, obligado solidario o garantía. La primera se verifica al aprobar y la segunda al reenviar. Se conserva la devolución libre para peticiones que requieren juicio humano.

## Consecuencias

Se reutilizan la evidencia JSON de la resolución y las fotografías de política, revisión, paquete y formalización. No hay migración ni relleno. Las políticas anteriores carecen de habilitación PM. Los originales y resoluciones históricas no se recalculan. Los cambios materiales requieren devolución y otra revisión. Los dictámenes se vinculan al expediente empresarial. La consulta empresarial corresponde al 13 y la renovación periódica al 14.

[Contrato operativo](../reference/originacion-solicitudes.md#crédito-empresarial-manual-y-respaldos).
