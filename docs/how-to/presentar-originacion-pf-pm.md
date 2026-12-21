# Cómo presentar la originación de crédito PF y PM

Utiliza una instalación de pruebas con datos ficticios. Muestra primero una solicitud directa. Después compara la oferta y enseña qué ocurre cuando falta una firma. Los ejemplos ayudan a discutir el proceso con la financiera y no certifican cumplimiento normativo.

## 1. ¿Quién recibe el crédito?

| Ejemplo | Acreditada | Quién interviene |
| --- | --- | --- |
| Ana solicita un préstamo personal | Ana, persona física (PF) | Ana firma por sí misma |
| Transportes del Sureste solicita un crédito | Transportes del Sureste, persona moral (PM) | Juan actúa por la empresa |
| La empresa requiere firma conjunta | La misma empresa | Juan y María firman por la empresa |
| Juan también ofrece un aval personal | La empresa | Se comprueban las dos funciones de Juan |
| Juan pide después un crédito propio | Juan | Se conserva su identidad y la empresa queda fuera del préstamo personal |

La persona que contesta el teléfono puede aparecer en la oferta como contacto. La empresa decide quién la representa. Un accionista puede tener el 60 % sin intervenir en el crédito. La financiera revisa el poder y decide si alcanza para esta operación. Kronik comprueba el documento, su vigencia y quién confirmó la revisión.

## 2. Abrir la solicitud

**Entrada habitual.** En Solicitudes selecciona la empresa, el producto, el importe, el plazo y la fecha. Guarda el borrador. Abre su expediente para completar lo pendiente.

**Desde una oferta.** Selecciona la empresa en Cotizaciones, prepara las condiciones, autoriza, emite y descarga el PDF. Crea la solicitud. Al enviar por primera vez confirma la aceptación de la oferta exacta. La reserva empieza con ese envío válido. Una devolución no devuelve días al plazo.

Ambas entradas pasan por revisión → aprobación → contrato → firma → desembolso de prueba → cartera.

## 3. Elegir quién participa

En Participantes elige Representante firmante y el instrumento de Juan. Agrega a María si ambos deben intervenir. Confirma las facultades antes del envío. Si basta cualquiera de los dos, elige únicamente a quien va a intervenir. Que Juan represente a otra empresa no permite usar el poder de esa otra empresa.

| Situación | Qué hacer |
| --- | --- |
| El poder no alcanza para la operación | Deja la confirmación pendiente. Solicita un instrumento suficiente o elige otro representante |
| Venció, fue revocado o se sustituyó | Finaliza el poder cuando proceda, registra la nueva evidencia y vuelve a elegir |
| Cambió el representante después de aprobar | Devuelve, actualiza, reenvía, renueva dictámenes y aprobación. Genera otro contrato y recoge las firmas |
| Pedro aporta un vehículo | Registra el bien y al propietario. Su aportación por sí sola no le atribuye deuda personal |
| Roberto acepta respaldar el crédito | Regístralo como aval o como obligado solidario según el compromiso documentado |

[Ver la selección conjunta y la confirmación de facultades en móvil](../assets/originacion-12/representantes.png).

## 4. Mostrar una devolución

Usa una política que exija aval. Envía sin Roberto. Se puede revisar, pero falta el aval para aprobar. Devuelve al asesor con motivo y marca Aval. Esta vez Kronik exige registrarlo con evidencia antes del reenvío. El mismo aval cubre ambos requisitos. Para solicitar un segundo aval o una sustitución usa el comentario y comprueba personalmente la corrección al recibirla.

Si solo quieres aclarar el destino del crédito, devuelve con texto libre y deja las casillas vacías. Los requisitos expresos de devoluciones anteriores se conservan.

## 5. Revisar y aprobar

Muestra los documentos pendientes del producto. La composición societaria se pide si el producto la exige. La falta de porcentajes genera un aviso. Reutiliza los documentos validados, disponibles y vigentes del titular correcto.

Evaluación fundamenta su decisión manual y Cumplimiento registra su revisión de prevención de lavado de dinero (PLD). Si la política es dual, un usuario distinto de quien capturó o envió debe aprobar. Una consulta personal de Juan nunca cubre una consulta de la empresa.

## 6. Firmar y conciliar

Genera el contrato con una plantilla compatible con empresa. Revisa razón social, importes, calendario y funciones. Recibe una sola copia digitalizada. Si falta María, rechaza la copia indicando la corrección. Al recibir la completa, comprueba cada función antes de aceptar. Esta comprobación es humana.

Registra el desembolso QA. Busca la empresa en Cartera, compara la primera cuota con la tabla, aplica un pago y su reverso. Verifica que ningún participante tenga un crédito adicional por esta operación.

## 7. Presentar RCC PM v2 en QA

Si la política exige SIC empresarial, la vía manual y una consulta personal del representante no sustituyen el reporte de la empresa.

1. En Financiera Horizonte configura el producto con SIC para empresas y selecciona el criterio sin historial. Mantén independientes los servicios PF.
2. Registra a Transportes del Sureste con Juan y María. En Consentimientos SIC selecciona el poder acreditado de Juan y adjunta la copia firmada de prueba. Ambos pueden firmar el contrato si sus facultades lo requieren.
3. Envía una solicitud directa y abre la consulta desde la revisión. Compara el ejemplo oficial con Simulación interna · Reporte completo. El primero envía la identidad publicada al sandbox. El segundo se resuelve en Kronik.
4. Muestra saldo por moneda y tramos de vencimiento. Abre créditos, accionistas y avales, despliega un elemento y vuelve al resumen. Repite con una fuente indisponible. Explica que la financiera decide el riesgo.
5. Devuelve para agregar un aval y reenvía. Comprueba el reporte de la primera revisión sin otro envío. Repite con Ana en PF. Si consultas de nuevo, revisa el resultado antes del dictamen.
6. Demuestra empresa sin cuentas bajo las dos políticas en solicitudes separadas. Comprueba la identidad en el expediente si no se encontró. Documenta el fundamento cuando corresponda.
7. Repite desde oferta vinculante. Completa Evaluación y PLD, aprobación, contrato conjunto, firmas, desembolso QA, calendario y cartera. Distingue la evidencia interna de la consulta efectiva al sandbox.

Ejemplo sintético del reporte en [escritorio](../assets/originacion-13/rcc-1280.png) y [móvil](../assets/originacion-13/rcc-390.png). Las capturas corresponden a la simulación interna.

## 8. Qué queda para las siguientes entregas

- El 14 permitirá configurar documentos generales, vigencias y renovación del perfil económico. Hoy cada archivo puede tener una fecha de vencimiento y el producto establece sus requisitos.
- Los campos personalizados y las operaciones reales quedan fuera de esta demostración.

[Contrato de originación](../reference/originacion-solicitudes.md#crédito-empresarial-manual-y-respaldos) · [Expediente de empresa](../reference/expediente-clientes.md#expediente-de-persona-moral).
