# ADR 0054 · Identidad compartida y condiciones comerciales conservadas

**Fecha de decisión** · 03/12/2026. **Estado** · Diseño aprobado para desarrollo incremental. Los acuerdos de negocio se distinguen a continuación de los detalles de implementación propuestos y las decisiones diferidas. El estado de ejecución se mantiene en la [Agent Note](../agent-notes/cotizacion-solicitud-credito.md) y el [roadmap](roadmap-cotizacion-solicitud-credito.md).

## Contexto y consumidores en la base funcional

| Evidencia en la rama de integración | Consecuencia |
| --- | --- |
| [Alta de cliente](../../app/Http/Requests/Clientes/StoreClienteRequest.php), [cliente](../../app/Models/Cliente.php), [vínculos](../../app/Models/ClienteVinculo.php) y [garantías](../../app/Models/ClienteGarantia.php) | Identidad, datos fiscales y dirección se capturan para el alta existente. Los dos extremos del vínculo y el propietario de una garantía apuntan a clientes. El nuevo mínimo comercial requiere persistencia y autorización por etapa. |
| [Solicitud](../../app/Services/SolicitudService.php), [huella del expediente](../../app/Services/SolicitudExpedienteService.php) y [requisitos de aprobación](../../app/Services/SolicitudRequisitosService.php) | El borrador referencia cliente. Al enviar se valida versión, se calcula el escenario y se crea una revisión. La aprobación revisa política, huellas, dictámenes y tipo PF. Al asignar o devolver se publica la notificación existente. |
| [Simulación](../../app/Services/Credito/SimuladorCreditoSimple.php), [opcionales](../../app/Services/Credito/ResolverComisionesCreditoSimple.php) y [paquete](../../app/Services/SolicitudPaqueteService.php) | El simulador toma tasas de la versión y acepta comisiones opcionales. La solicitud y el recálculo fiscal del paquete necesitan transportar las condiciones particulares. Conservar el snapshot de producto permite verificar su integridad. |
| [Generación](../../app/Services/Documentos/DocumentoGeneracionService.php), [estilos compartidos](../../app/Services/Documentos/DocumentoEstilos.php), [desembolso](../../app/Services/Credito/DesembolsoService.php) y [lectura](../../app/Services/Credito/LecturaCreditoService.php) | El generador documental habitual requiere cliente. El crédito conserva condiciones del paquete y cronograma firmado. Extender el origen del documento y el formato de evidencia conservando los lectores anteriores. |

## Decisión de dominio

La **persona** es la identidad reutilizable en la institución. La categoría comercial distingue prospecto y cliente. Guardar un prospecto requiere nombre o razón social y teléfono o correo. La primera solicitud propia, desde su borrador, confiere la categoría cliente, que persiste tras rechazo, cancelación o solicitudes posteriores. En una migración se conserva la ausencia de categoría acreditada cuando el único hecho conocido es un vínculo. Aval, obligado, representante, accionista y propietario describen relaciones cuya evidencia y efectos dependen del contexto.

Se puede negociar tasa ordinaria, moratoria y valor de toda comisión existente, incluido cero. Cada una conserva unidad, concepto, aplicabilidad, momento y tratamiento fiscal del producto. La selección de opcionales se conserva. Los valores se validan en el motor sin bandas comerciales en esta entrega. Toda oferta exige autorización explícita, incluida la que copia el producto estándar. Un preparador facultado puede autorizarse. La resolución de crédito conserva los controles de separación de funciones de su política.

### Tres fechas distintas

| Hecho | Fuente, cómputo y efecto |
| --- | --- |
| Emisión autorizada | Vigencia de oferta de 30 días por defecto, personalizable por el emisor sin facultad adicional por cambiarla. Guardar destinatario, días y vencimiento. El nombre visible en el PDF es opcional. Sin destinatario se puede emitir una simulación informativa. |
| Primer envío válido a revisión | Ejerce la oferta y abre la reserva. La duración proviene de un campo propio de la política de la versión base, personalizable y congelado al emitir con ID y huella de política. Si falta esa configuración solo se emite informativa. Crear el borrador o recibir aceptación verbal no ejerce la oferta. |
| Aprobación del crédito | Si se resuelve durante la reserva, empieza la vigencia propia de la resolución según el campo existente `vigencia_dias`. Durante firma y desembolso se aplican los controles de aprobación vigentes. |

Usar días civiles inclusivos en la zona de Empresa. Antes del hecho que inicia cada plazo, mostrar la duración y la fecha estimada si se realiza hoy. Al emitir, fijar fecha de emisión y vencimiento de oferta contando desde ese día. El PDF original y la validación del envío leen esos valores, incluso si el PDF se renderiza al día siguiente. Al primer envío válido, fijar inicio y fin de reserva bajo el mismo bloqueo que ejerce la oferta. Durante la evaluación, devolución y reenvío mantienen ese vencimiento. Si la reserva vence antes de aprobar, se requiere otra oferta. Rechazo o cancelación cierran su uso. Un cambio posterior de política conserva el plazo comercial ya fijado. Las revisiones y controles de riesgo siguen aplicando su política y evidencia correspondiente.

Para emitir una oferta ejercitable, comprobar con el motor que la versión exacta y sus condiciones efectivas permiten generar la tabla fiscal contractual que requerirá el paquete. Si falta configuración fiscal y el motor solo admite un escenario previo a impuestos, permitir la simulación informativa, identificar esa limitación y explicar qué debe configurarse para una oferta nueva. El texto fiscal y la presentación del CAT se validan con negocio en los incrementos 08 y 10.

### Matriz por etapa

| Etapa común | Persona física | Persona moral | Evidencia y transición |
| --- | --- | --- | --- |
| Captura y simulación | Nombre y al menos un contacto para guardar prospecto. | Razón social o nombre y contacto comercial. Registrar por separado a quien atiende. | Sin persona se permite PDF informativo. El [ADR 0059](adr-0059-identidad-revision-comercial.md) permite confirmar candidatos mínimos desde la oficina de atención. |
| Oferta y borrador | Vincular a la PF destinataria. Reutilizar identidad, incluso de un aval anterior. | La destinataria es la empresa. Habilitar ofertas cuando exista una vía comprobada para tramitarlas. | Autorizar y después emitir vinculando la evidencia a su destinatario. El primer borrador convierte a cliente. Hacer idempotente la creación y mostrar qué falta para enviar. |
| Envío y revisión | Completar identidad PF, fiscalidad, domicilio y escenario. | Completar identidad, fiscalidad y domicilio de empresa con evidencia de participantes aplicables. | Guardar revisión, identidad y condiciones efectivas, participantes seleccionados y política de evaluación. Ejercer bajo bloqueo de oferta y solicitud, con verificación de destinatario, estado, vigencia y uso. |
| Aprobación | Evaluación, PLD, documentos y SIC según política. | Evaluar a la entidad y a quienes corresponda. Primera vía manual y segunda vía con RCC PM v2 según política. | Conservar dictámenes, suficiencia de evidencia y resolución fechada. Una consulta PF del representante no acredita la consulta empresarial de la política PM. |
| Firma y desembolso | Acreditada y participantes seleccionados para la operación. | Identificar empresa acreditada y representación vigente para la firma. Un compromiso personal adicional requiere su propia evidencia. | Vincular resolución, tabla, original privado y copia firmada. Desembolsar en QA con fecha compatible con la tabla firmada. Operar sobre condiciones efectivas y cronograma conservados. |

## Diseño de persistencia e interfaces

Al autorizar, guardar la revisión inmutable de propuesta, su huella, el autorizador y el contexto original. La revisión identifica al destinatario, versión base, condiciones completas, selección de opcionales y duración de los plazos. Emitir desde esa misma revisión bajo bloqueo. Un cambio de destinatario, opcionales o valores origina otra revisión y requiere autorización explícita antes de comprometerla. El emisor puede elegir una vigencia particular sin permiso especial. Una reimpresión recupera el original emitido.

Para un borrador creado desde persona sin expediente, fijar la sucursal operativa seleccionada por el actor al crear, tras comprobar en servidor que está activa y autorizada en su contexto. Persistir `solicitudes.sucursal_id` junto con la conversión y la auditoría. Reutilizar una identidad, completar el expediente o cambiar después de equipo o sucursal no transfiere el borrador. En el 05, también con expediente existente, la sucursal operativa autorizada y vinculada conserva el borrador.

- **Identidad y compatibilidad.** Crear `personas` y contactos separados con procedencia. Enlazar `clientes.persona_id` conservando expediente y claves previas. Empezar con una persona por registro legado. Relleno por lotes reanudable y conciliación previa a la activación. Mantener referencias históricas de documentos generados y cargados, consentimiento SIC, propietarios, garantías y vinculados. Una coincidencia de contacto sugiere revisión humana. Registrar un teléfono no autoriza comunicaciones ni consultas SIC.
- **Conversión y roles.** `solicitudes.persona_id` permite enlazar un nuevo borrador con expediente pendiente. `cliente_id` conserva su función en expedientes existentes y se exige para el nuevo envío. Mantener altas anteriores y lectores por ID. La conversión y la creación se confirman juntas. En la revisión persistir persona, rol, operación y referencia de evidencia, preservando el historial aunque el expediente se actualice. Tomar los permisos del equipo operativo y de la sucursal correspondiente. Los equipos representan departamentos de una misma financiera.
- **Cotización.** Reutilizar el formulario y el motor desde Cotizaciones, simulador y persona/cliente. Conservar en cada emisión folio, antecedente, producto y versión exacta, fotografía base, entradas, valores efectivos y huella, resultado, visibilidad del nombre, destinatario cuando exista, plantilla, archivo privado y huella del original. Descargar por ID exacto. Para corregir o renovar generar una emisión enlazada y mantener accesibles los originales. Renderizar desde el cálculo conservado del servidor, con tabla y resumen, sin fórmulas de diagnóstico. Reintentar el mismo trabajo fallido sin duplicar ni sobrescribir el original.
- **Condiciones y calendario.** Versionar las condiciones efectivas sin alterar la versión base. Monto, plazo, periodicidad, método o valores negociados diferentes requieren nueva propuesta. Una nueva fecha estimada permite recalcular y mostrar cuotas y calendario conservando la autorización. Si existe firma, conservar el paquete previo y obtener firma sobre la nueva tabla. Al trasladar a solicitud y revisión, tomar los datos desde la emisión y mostrar diferencias. Honrar retiros ordinarios solo por la vía vinculada a la oferta. El camino ordinario sigue requiriendo versión disponible.
- **Evidencia financiera.** Conservar referencias y huellas hasta desembolso. Pagos, anticipos, liquidación, mora y comisiones contingentes usan el formato efectivo de ese crédito. Leer formatos anteriores por su evidencia original. Una simulación o una reserva comercial no crea obligaciones financieras. Aplicar el [contrato del tablero](../reference/tablero-financiero.md) y la [matriz de auditoría](../reference/auditoria-eventos.md).

### Comprobaciones transaccionales del recorrido

1. Al vincular el expediente y de nuevo al enviar, comprobar en servidor que su persona coincide con la del borrador y, cuando exista, con la destinataria de la emisión. Ante un cruce de identidades rechazar y conservar intactos solicitud, revisión y oferta. La autorización de sucursal se comprueba por separado.
2. Hacer única la emisión de una revisión autorizada. Bajo transacción, si ya existe, devolver su folio, fechas y referencia al original, incluido un reintento en otro día. Renovar requiere otra revisión autorizada. Un ejercicio pertenece a una única solicitud y el reintento no crea una segunda reserva ni extiende su vencimiento.
3. Si cambia la fecha con contrato ya generado, incluso pendiente de firma, conservar el paquete anterior como antecedente y retirarlo de las acciones de firma y desembolso. Devolver, recalcular, revisar y aprobar la nueva tabla con las condiciones autorizadas aplicables. Solo el paquete de la nueva resolución puede formalizarse. Una firma anterior sigue disponible para consulta histórica.

## Casos de contraste de arquitectura

| Entrada | Resultado esperado en las entregas futuras |
| --- | --- |
| PF que cotiza sin identificarse y luego solicita | La simulación original es recuperable e informativa. Una nueva oferta vinculada y autorizada permite pasar al borrador y ejercer al enviar. |
| Empresa con representante que también pide un crédito propio | La firma de la empresa conserva a la PM como acreditada. La identidad de la representante se reutiliza para su solicitud PF y se distingue de cualquier aval expreso. |
| Registro antiguo usado solo para avalar | Se conserva el expediente y su relación original. No se infiere solicitud propia, categoría cliente, deuda ni participación en una nueva operación. |
| Oferta o reserva vencida | Borrador creado en plazo y enviado después del vencimiento no ejerce. Si el primer envío fue oportuno, rige la reserva y una devolución no prolonga su fecha. Vencida la reserva antes de aprobar, hace falta nueva oferta. |

## Consecuencias y decisiones diferidas

El modelo comparte motor y recorrido PF/PM. Exige compatibilidad de lectura y escritura durante la migración y probar cada formato de evidencia, incluso cuando la versión se retire. Un expediente de aval independiente duplicaría identidades y exigiría reconciliar historiales al solicitar crédito propio. Sobrescribir condiciones en el producto afectaría a otras operaciones. Ambos riesgos se resuelven mediante identidad compartida y evidencia particular inmutable.

- **03** · Decisión de vinculación registrada en el ADR 0059.
- **04 y 12** · Validar campos, documentos, alcance y vigencia de facultades, firmantes y matriz PF/PM por etapa antes de habilitar los tramos correspondientes. Completar expediente PM y validar el desembolso PM tienen aceptaciones separadas.
- **08 y 10** · Aprobar muestra de Kronik, contenido y presentación, textos informativo/de compromiso, visibilidad de impuestos y CAT indisponibles y conservación del original. Identificar fiscalidad sin determinar de manera explícita. La impresión y descarga funcionan independientemente de canales.
- **11** · Definir tratamiento de una suspensión expresa del producto además del retiro ordinario acordado.
- **13** · Verificar acceso de la aplicación de desarrollo al producto RCC PM y el criterio institucional de suficiencia del reporte. El proveedor publica `POST /v2/rcc-pm` y seis ejemplos de éxito en su colección de simulación. Esta verificación documental no acredita una consulta ejecutada. Mantener datos sintéticos en QA y excluir SIC productivo. [Producto oficial](https://developer.circulodecredito.com.mx/producto/rcc_pm-v2-simulacion) · [Contrato de simulación](https://developer.circulodecredito.com.mx/sites/default/files/swagger/1747075528/CCMX-Reporte-Credito-PM-V2_Sandbox.yaml) · [Cliente oficial](https://github.com/APIHub-CdC/rcc-pm-v2-simulacion-client-php).

## Precisión aprobada del 19/12/2026 para el 05

La integración del expediente PM del 04 permite enviar a revisión tanto Integrado como Integrado con avisos. El RFC genérico válido permite el envío PF y PM con aviso de identidad fiscal propia pendiente. El 06 seleccionará participantes y el 12 incorporará la política manual PM y la aprobación. La primera conversión se deriva de la solicitud persistida y se audita una vez en su transacción. No se crea un saldo ni una obligación. [Contrato de envío](../reference/originacion-solicitudes.md#borrador-por-identidad-y-envío-del-incremento-05).

## Incremento 07 · Comparación informativa

La personalización se resuelve en memoria sobre la versión exacta. Para conservar
la referencia original y comparar los cargos negociados, se mantiene el CAT base
del ADR 0007 y se añade el CAT efectivo con el mismo servicio. El [contrato del
simulador](../reference/productos-crediticios.md#condiciones-efectivas-del-simulador)
separa selección y valor. Los textos de emisión siguen diferidos a 08 y 10.

## Incremento 10

El [ADR 0064](adr-0064-preparacion-ofertas.md) concreta la preparación y la evidencia previa a la autorización.
