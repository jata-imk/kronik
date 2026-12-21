# Roadmap de cotización a crédito para personas físicas y morales

Este roadmap coordina catorce incrementos para que una cotización pueda recorrerse hasta solicitud, contrato, desembolso y cartera con las condiciones autorizadas. El primer resultado comercial utilizable es el PDF informativo. La reserva de condiciones se habilita después de comprobar la continuidad financiera. Los números identifican incrementos y cada uno tiene su propia PR y sesión.

- [ADR 0054 · Modelo, acuerdos, etapas y decisiones pendientes](adr-0054-identidad-ofertas-condiciones.md).
- [Agent Note · Integraciones, barrido y pendientes de QA](../agent-notes/cotizacion-solicitud-credito.md).
- [Checklist del proyecto en Notion](https://app.notion.com/p/3fe61db7db7f8103a39dc48d310b981f). Los ítems 04 y 08 reutilizan las tareas de expediente PM y PDF.
- [Base funcional examinada](https://github.com/jata-imk/kronik/tree/b4de52ab6206858c203a6b58ec0bacecd4164bd9). El 03/12/2026 la rama remota `feat/comunicaciones-notificaciones` estaba en `b4de52a`. Comparada con `main` en `48eabfd`, contenía 67 commits exclusivos y `main` tenía dos de pruebas/documentación del menú. Conservar las notificaciones de devolución y asignación, las correcciones de expediente y los estilos PDF compartidos de la base funcional.

## Cómo trabajar un incremento

1. En una sesión nueva, leer AGENTS.md, el ADR, esta ficha, la Agent Note y el ítem de Notion. Verificar el último merge y el SHA remoto de la base funcional. Crear una rama corta y limpia desde ese SHA. Registrar cualquier cambio de destino con fecha y commit antes de usarlo.
2. Confirmar las dependencias y resolver con negocio las decisiones señaladas para ese incremento. Ejecutar únicamente su alcance. Los IDs indican orden recomendado y las dependencias permiten preparar entregas independientes.
3. Usar cambios de datos compatibles antes de activar escrituras. Para cambios funcionales cubrir backend, concurrencia, permisos en el equipo y la sucursal, errores en español y auditoría. Para pantallas, cubrir Vue, acceso directo, históricos por ID, consulta sin mutaciones, teclado, cambios de selección, recargas y móvil. Ejecutar E2E críticos con BD y datos aislados.
4. Abrir PR hacia la base funcional. Registrar pruebas, migraciones, seeders y configuración aplicables, efectos y capturas si cambia la UI. Ejecutar `/review medium` contra el diff final, resolver hallazgos y registrar commit y resultado antes de integrar.
5. Registrar en la Agent Note y en Notion base, commits, PR, merge, migraciones, pruebas, revisión, decisiones, pendientes y siguiente paso. Distinguir implementado en rama, integrado en destino, desplegado en un entorno y validado con un caso y evidencia. Tras el merge verificar el SHA remoto que consumirá la siguiente sesión.

En cualquier operación que cambie crédito, pagos, saldos, obligaciones o calendarios, mantener operaciones, movimientos, auditoría y `ProyeccionCreditoService` en la misma transacción. Probar consistencia, rollback, reversos, idempotencia y reconstrucción. Las previas usan evidencia original. El transcurso del tiempo no contabiliza devengos y un corte incompleto se identifica como tal. Usar `ActivityEvent` y `ActivityLogService` con actor, iniciador y contexto original. Excluir del log técnico datos personales, respuestas SIC, contenido documental y valores sensibles. [Contrato financiero](../reference/tablero-financiero.md) · [Matriz de auditoría](../reference/auditoria-eventos.md) · [Flujo de entregas](../reference/flujo-tareas-pruebas-pr.md).

## Incrementos

### 01. Arquitectura, roadmap y seguimiento

**Dependencias** · Inicial. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f81c3a49deba4c185c614).

- **Resultado, datos y alcance.** Publicar ADR, mapa de datos y consumidores, matriz por etapa, roadmap y traspaso. Enlazar las tareas existentes y los trece incrementos en Notion. Entrega solo documental.
- **Compatibilidad, pruebas y aceptación.** Contrastar el SHA remoto y recorrer los cuatro casos de diseño del ADR. Comprobar enlaces de sección y tema, dependencias y correspondencia de los trece ítems con el repositorio.
- **Auditoría, documentación e integración.** Sin eventos de aplicación ni migraciones. Integrar cuando cada decisión pendiente identifique la sesión responsable y cada incremento especifique su aceptación.

### 02. Identidad y migración compatible

**Dependencias** · 01. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f8175a326ff5ccab3523e).

- **Resultado, datos y alcance.** Añadir personas y contactos y enlazar los expedientes. Mantener altas y ediciones existentes durante la transición. El relleno por lotes conserva identificadores, archivos, consentimientos, referencias, vínculos, consultas y propietarios de garantías. Excluir deduplicación automática y obligaciones contractuales.
- **Compatibilidad, pruebas y aceptación.** Ensayar en copia representativa, conciliar antes/después por clave y titular, interrumpir y reanudar el relleno, repetirlo y simular altas concurrentes. La reversión de activación debe conservar datos capturados durante la convivencia.
- **Auditoría, documentación e integración.** Auditar lote, resultado y conciliación con metadatos permitidos. Documentar fuentes, recuperación y activación. Integrar solo con diferencias explicadas y sin cambios de titular.

### 03. Captura comercial y coincidencias

**Dependencias** · 02. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f81bd9b3ae72e15a94673).

- **Resultado, datos y alcance.** Guardar nombre o razón social y teléfono o correo. Buscar y reutilizar la identidad. Vincular directamente, confirmar persona distinta o continuar pendiente en la sucursal de atención. El alta completa sigue disponible. Excluir envío de comunicaciones, fusiones automáticas y acceso implícito al expediente.
- **Compatibilidad, pruebas y aceptación.** Probar contacto compartido, aval que regresa, usuario de varias sucursales, cambio de equipo, acceso directo y móvil. Exponer solo candidatos mínimos en HTTP. Denegar lectura o reutilización de datos reservados sin autorización.
- **Auditoría, documentación e integración.** Auditar captura y resolución de la vinculación. Documentar facultades y mensajes en español. Aplicar el [ADR 0059](adr-0059-identidad-revision-comercial.md).

### 04. Expediente diferenciado PM

**Dependencias** · 02. [Ítem de Notion](https://app.notion.com/p/40561db7db7f81f684fef6872bff0641).

- **Resultado, datos y alcance.** Entregar la tarea existente de personas morales. Alta, edición y consulta de constitución, representación, accionistas, documentos y vigencias. Reutilizar personas y preservar expedientes legados PF/PM. La aprobación y el desembolso corresponden a otros incrementos.
- **Compatibilidad, pruebas y aceptación.** Validar la matriz PM con negocio antes de implementar. Probar empresa sin CURP de PF, representante de varias empresas, sustitución con consulta histórica, documentos por titular, permisos y regresión del expediente PF.
- **Auditoría, documentación e integración.** Auditar cambios de expediente y relaciones por identificador. Documentar campos, evidencias y etapas. Integrar al cumplir la aceptación de la tarea PM con su propio alcance.

### 05. Borrador mínimo y primera conversión

**Dependencias** · 02, 03. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f817d9f8cd0987c77319e).

- **Resultado, datos y alcance.** Enlazar solicitud con persona y admitir expediente pendiente en el nuevo borrador. Registrar solicitud y conversión inicial en la misma transacción. Adaptar rutas, listados, permisos y conteos. Completar identidad, fiscalidad y domicilio aplicables antes de enviar. Conservar entrada por cliente legado.
- **Compatibilidad, pruebas y aceptación.** Probar doble clic, concurrencia, fallo entre conversión y alta, acceso por ID y solicitud anterior. Validar datos en servidor y mostrar faltantes. Rechazo y cancelación preservan categoría e historial. Las etapas PM dependen de su matriz.
- **Auditoría, documentación e integración.** Emitir una conversión y reutilizar el evento de solicitud creada. Actualizar contratos de clientes y originación. Integrar cuando todos los consumidores del borrador toleren el expediente pendiente.
- **Caso entre sucursales.** Crear el borrador mínimo en una sucursal activa autorizada reutilizando una identidad confirmada y vinculada, incluso si el expediente pertenece a otra oficina. Completar expediente, cambiar de sucursal y verificar propiedad original, contexto de auditoría y permisos de la solicitud.
- **Pertenencia del expediente.** Intentar vincular un expediente de otra persona y repetir el cruce al enviar una solicitud. Verificar rechazo en servidor, borrador intacto y ausencia de revisión nueva.

### 06. Participantes por operación

**Dependencias** · 02, 05 y 04 para roles societarios. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f8160810cd4a698f4a1f3).

- **Resultado, datos y alcance.** Seleccionar persona, rol, garantía y evidencia para la solicitud concreta. Congelar participantes por revisión y referenciarlos desde contrato y crédito. Los vínculos de expediente quedan disponibles como antecedentes.
- **Compatibilidad, pruebas y aceptación.** Demostrar un aval legado sin participación automática, un representante que firma sin obligación personal y una misma persona aval de A y acreditada de B. Cambiar el expediente y reconstruir ambas revisiones por ID.
- **Auditoría, documentación e integración.** Auditar alta, retiro y sustitución por identificador. Documentar roles, propietarios y lectura histórica. Integrar cuando cada obligación contractual tenga procedencia expresa.

### 07. Condiciones efectivas en el simulador

**Dependencias** · 01. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f81a49795d8395cf24105).

- **Resultado, datos y alcance.** Extender el motor existente con versión base y valores efectivos. Negociar tasas y valor de comisiones existentes. Identificar opcionales y contingentes, incluyendo su valor futuro sin cobrarlas antes de su evento. Este incremento no habilita ofertas.
- **Compatibilidad, pruebas y aceptación.** Probar paridad sin cambios y fixtures independientes para cero, fijo, porcentaje, modalidad, métodos, redondeo, impuestos y CAT. Rechazar valores incompatibles y comisiones ajenas. Mantener elegibilidad de las opcionales del escenario.
- **Auditoría, documentación e integración.** Documentar contrato de cálculo. Justificar en la matriz la cobertura del cálculo transitorio. Integrar al conciliar los importes con las referencias independientes.

### 08. Cotizaciones y PDF informativo original

**Dependencias** · 03, 07. [Ítem de Notion](https://app.notion.com/p/3fe61db7db7f81de9eb2f65c889a35ac).

- **Resultado, datos y alcance.** Abrir Cotizaciones desde simulador y persona. Listar, consultar, emitir, descargar y reintentar con o sin persona y con nombre opcional. Guardar escenario y archivo privados. Reutilizar renderer y estilos también para el nuevo origen. Excluir compromiso de reserva y canales de envío.
- **Compatibilidad, pruebas y aceptación.** Validar muestra propia de Kronik con resumen y tabla completa. Probar renderer real, multipágina, impuestos sin determinar, CAT indisponible, fallo del worker, duplicación y descarga de bytes idénticos tras cambiar persona, plantilla o producto. Mantener generaciones anteriores.
- **Auditoría, documentación e integración.** Auditar emisión, generación, fallo, reintento y acceso conforme al contrato. Documentar recuperación por folio. Integrar con textos, conservación e importes validados y sin datos de diagnóstico.

### 09. Continuidad financiera hasta cartera

**Dependencias** · 06, 07. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f8146a4f3ca29f8ea3896).

- **Resultado, datos y alcance.** Conservar valores base y efectivos desde revisión y aprobación hasta paquete fiscal, firma, desembolso y operación. Incluir pagos, mora, anticipos y liquidación. Las revisiones y créditos antiguos se leen según su formato original.
- **Compatibilidad, pruebas y aceptación.** Probar tasas distintas de las base, opcionales y comisión de evento negociada, cuota firmada frente a cuota operada y métodos aplicables. Probar rollback, reversos, idempotencia y reconstrucción con evidencia anterior y posterior al cambio.
- **Auditoría, documentación e integración.** Reutilizar eventos financieros con la referencia de evidencia autorizada. Actualizar originación, cartera y tablero. Integrar solo con proyecciones conciliadas en la transacción de cada operación.

### 10. Política de reserva y preparación de ofertas

**Dependencias** · 07, 08. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f81b59108fa63c0c5e449).

- **Resultado, datos y alcance.** Añadir días de reserva a nuevas políticas inmutables. Preparar propuesta desde versión exacta con destinatario, plazo personalizable, comparación base/particulares y vista previa de oferta. No se asume compromiso durante la preparación.
- **Compatibilidad, pruebas y aceptación.** Conservar hash y contenido de políticas antiguas. Probar política reemplazada, falta de plazo y personalización de ambas duraciones. Probar una versión con política de reserva pero fiscalidad insuficiente para la tabla contractual: el mismo escenario admite PDF informativo y bloquea la emisión de una oferta. La vista previa indica qué fechas dependen del día de emisión o envío.
- **Auditoría, documentación e integración.** Auditar política y propuesta persistida. Documentar administración y textos. Integrar cuando se muestren destinatario, diferencias y límites de fecha concretos.

### 11. Oferta PF, ejercicio y crédito

**Dependencias** · 05, 08, 09, 10. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f813ab024da6b5baf40e6).

- **Resultado, datos y alcance.** Autorizar y emitir toda oferta explícitamente, incluso valores estándar y autorización propia facultada. Crear borrador desde la emisión y ejercer al enviar a revisión. Cubrir renovación, retiro ordinario, devolución, rechazo, cancelación y cambio de fecha.
- **Compatibilidad, pruebas y aceptación.** Probar último día y día siguiente, dos envíos, reserva agotada, reenvío sin extensión y versión retirada. Autorizar antes de medianoche y emitir al día siguiente en la zona de Empresa: comparar fecha de emisión y vencimiento persistidos con el PDF y el control al enviar. En una previa de envío que cruza medianoche, la reserva empieza en la fecha del primer envío válido. Probar cambio de fecha después de firma con nueva tabla y paquete. Mantener validaciones de riesgo actuales y notificaciones del recorrido. Completar PF desde PDF hasta desembolso y operación.
- **Auditoría, documentación e integración.** Auditar autorización, emisión, ejercicio, sustitución y cierre con antecedente. Documentar el compromiso y las causas de interrupción. Antes de activar, distinguir con negocio retiro ordinario y suspensión expresa.
- **Integridad de la autorización.** Intentar emitir tras cambiar destinatario u opcionales aun conservando las mismas tasas e importes. Exigir que la nueva revisión tenga su propia autorización y verificar que la emisión referencia la revisión exacta autorizada.
- **Reintentos y formalización.** Dos emisiones concurrentes de la misma revisión y un reintento al día siguiente recuperan un único folio y vencimiento. Cambiar fecha con paquete generado pendiente de firma, conservarlo como histórico y probar que solo el paquete de la nueva resolución admite firma y desembolso.
- **Ejercicio con expediente ajeno.** Repetir la prueba de pertenencia del incremento 05 con una oferta válida vinculada al borrador. Verificar rechazo sin ejercicio, sin reserva y sin crear revisión de solicitud.

### 12. Oferta y crédito PM por política manual

**Dependencias** · 04, 06, 11. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f81a1b0c1ee9929496807).

- **Resultado, datos y alcance.** Habilitar oferta, revisión y aprobación PM bajo política que permita evaluación manual. Identificar empresa acreditada y firmantes con facultades acreditadas. Formalizar y desembolsar en QA. Conservar el requisito de SIC cuando la política lo pida.
- **Compatibilidad, pruebas y aceptación.** Validar matriz de representación y firma. Probar poder insuficiente o vencido según matriz, cambio de representante, firma incorrecta y crédito PM positivo reconciliado hasta cartera. Repetir PF de control.
- **Auditoría, documentación e integración.** Conservar evidencia de empresa, Evaluación, PLD, representación, firma y desembolso. Actualizar guía PM y enlazar su expediente. Integrar tras completar el caso sintético manual.

### 13. RCC PM v2 y crédito PM con SIC en QA

**Dependencias** · 04, 06; aceptación integral tras 12. [Ítem de Notion](https://app.notion.com/p/42c61db7db7f81ba8fbcf01ea2d15c4e).

- **Resultado, datos y alcance.** Agregar RCC PM v2 de simulación al catálogo y servicios SIC actuales. Ligar empresa, consentimiento aplicable, revisión, consulta y resultado protegido. Presentar el reporte a Evaluación bajo política que lo exija. Excluir producción.
- **Compatibilidad, pruebas y aceptación.** Pruebas deterministas con fixtures oficiales: éxito, insuficiencia, error, reintento, consentimiento inválido y evidencia de otra empresa o revisión. Separar prueba de conexión real al sandbox con aplicación habilitada y segundo desembolso PM QA. No inferir FICO, PLD ni autorización del proveedor a partir de la simulación.
- **Auditoría, documentación e integración.** Evento específico RCC PM, historial protegido y logs sin RFC, secretos o respuesta. Documentar configuración y criterios institucionales de suficiencia. Integrar con contrato comprobado y distinguir fixture, consulta al sandbox y ejecución integral.

### 14. Configuración documental y perfil económico PF/PM

[Ítem de Notion](https://app.notion.com/p/43c61db7db7f81e19f10d9171e1aba92). PR independiente después del 13. Configurar catálogo por titular, obligatoriedad, vencimientos, renovación del perfil, avisos y acceso al pendiente. Combinar expediente y producto reutilizando evidencia vigente y conservando las versiones anteriores. Auditar cambios y renovaciones. Consultar [ADR 0068](adr-0068-expediente-renovacion.md) y el [contrato de expediente](../reference/expediente-clientes.md#configuración-institucional). Campos personalizados fuera del alcance.

Repetir PF, PM manual y PM con SIC y actualizar la [guía de presentación](../how-to/presentar-originacion-pf-pm.md).

## Cierre funcional

Los 14 incrementos se integraron en la rama funcional hasta [7415d23](https://github.com/jata-imk/kronik/commit/7415d230fb248007b37893be30592856787748de) el 21/12/2026. Consultar el [balance por entrega](../agent-notes/cotizacion-solicitud-credito.md#barrido-acumulado-del-21122026) y la [guía para la VPS de QA](../how-to/desplegar-originacion-pf-pm-qa.md). El 21/12/2026 José confirmó el despliegue en la VPS de QA y comunicó una primera revisión favorable de Cotizaciones desde PC. El cierre funcional sigue abierto hasta completar las [comprobaciones manuales](https://app.notion.com/p/43c61db7db7f81e19f10d9171e1aba92).

Revisar el diff acumulado desde `b4de52ab6206858c203a6b58ec0bacecd4164bd9` hasta el último merge, identificando las PR propias y las interacciones con otros cambios de la rama. Conciliar cotización, PDF original, revisión, resolución, contrato, firma, desembolso, cronograma y cartera para un crédito PF, un crédito PM manual y otro PM con RCC PM v2 en QA. Incluir aval reutilizado, versión retirada, devolución, reserva agotada, cambio de fecha y crédito legado. Registrar entorno, fecha y evidencia real de cada caso. El despliegue corresponde al operador con acceso a la VPS. Los resultados sintéticos de QA no habilitan dinero real ni SIC productivo.
