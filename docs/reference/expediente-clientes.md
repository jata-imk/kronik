# Expediente de Clientes

## Superficies del tema

La cabecera y el lateral usan un tinte sutil del primario del tema (5 % y 3 %)
sobre la superficie de tarjeta, separado del contenido por el borde semántico.
El contenido conserva su padding y su superficie. Este ajuste funciona en claro
y oscuro. La navegación documental desde solicitudes se describe abajo.
[Evidencia y alcance](../agent-notes/qa-recorrido-usabilidad.md).

## Flujo

1. Crear el cliente con identidad, datos fiscales y domicilio. Para empresa consultar [expediente PM](#expediente-de-persona-moral).
2. El sistema redirige a `clientes/{cliente}/expediente`.
3. Completar perfil economico, documentos, referencias, vinculados, garantias y consentimiento SIC por secciones independientes.

El alta admite [RFC genéricos](validacion-rfc.md#genéricos-en-clientes) repetibles
con aviso de identidad fiscal propia pendiente, para física y moral. Esto no
amplía los tipos de persona que pueden aprobarse ni habilita integraciones.

## Expediente de persona moral

El alta web y API requiere tipo moral, razón social, RFC, teléfono, correo y domicilio fiscal. El nombre comercial y el domicilio operativo son opcionales. Copiar toma una fotografía editable de los valores. El domicilio operativo usa el tipo de entrada `operativo` y conserva la clave física histórica `personal`. Identificar direcciones por tipo. La razón social identifica a la empresa en consulta. CURP, nacimiento, nombres personales, sexo y ocupación se excluyen de las escrituras PM. Conservar las columnas antiguas como evidencia. El tipo no cambia en edición. Una contradicción fiscal requiere conciliación.

### Integración calculada

| Área | Requisito o aviso |
| --- | --- |
| Alta | Identidad, contacto y domicilio fiscal. Los RFC genéricos siguen admitidos y generan aviso. |
| Constitución | Fecha, lugar (país, entidad y localidad) y acta validada. Figura, nacionalidad, giro, objeto, escritura, inscripción y fedatario son opcionales. |
| Representación | Al menos una PF activa con facultades y vigencia acreditadas por acta o poder. Se admiten varios representantes e instrumentos. Fin programado inclusivo, terminación explícita inmediata. |
| Socios | PF o PM directa por declaración. Sin socios, avisar salvo «No aplica». Porcentaje opcional mayor que cero y hasta 100. Suma distinta de 100 o porcentaje ausente avisan sin bloquear. |
| Perfil | Régimen compatible, actividad económica, ingresos, egresos y origen de recursos informativos. |

Mostrar Incompleto si falta un requisito, Integrado con avisos si solo hay pendientes informativos e Integrado si no los hay. No habilita aprobación, firma, desembolso, consulta SIC ni evaluación de PLD. Mantener el flujo PF y su checklist.

### Relaciones y documentos

En Constitución y socios seleccionar tipo y nombre o razón social. RFC propio y contacto son opcionales. Conservar el prefijo internacional del teléfono. La incorporación requiere escritura institucional activa. Buscar antes de confirmar una persona existente o crear una diferente. El resultado mínimo no da acceso al expediente personal. La relación conserva identidad y declaraciones del momento. Para correcciones de participación o poderes finalizar la anterior y registrar la nueva. Los avales y obligados siguen en Vinculados. No se asumen obligaciones por ser representante o accionista.

La ruta web `POST clientes/{cliente}/expediente/moral/{accion}` admite `buscar`, `constitucion`, `participacion`, `poder`, `finalizar-participacion` y `finalizar-poder`. La búsqueda devuelve candidatos mínimos y revisión. El servidor vuelve a comprobarla bajo bloqueo. La consulta autorizada recibe `sociedad` por Inertia. La pestaña directa es `?pestana=sociedad`.

Los documentos PM nuevos usan la serie adicional con clase empresarial o tipo institucional y participación cuando aplica. Las sustituciones de documentos anteriores y los requisitos desde solicitudes conservan su contrato. El acta pertenece a la empresa. Un poder puede ser común o de un representante concreto. Los filtros generales incluyen poderes vinculados a representantes activos de esa misma empresa. En una solicitud un poder vinculado solo cuenta si se eligió como instrumento de representación para esa operación. La identificación corresponde a PF. Reformas, composición, comprobantes, constancias y financieros son complementarios. Las sustituciones conservan contexto y cadena por ID. Solo acredita una versión actual, disponible, validada y vigente. Los archivos antiguos sin titular no se asignan por inferencia. No se comparten evidencias entre empresas. Los tipos base del apartado Documentos corresponden al flujo PF.

[ADR 0060](../explanation/adr-0060-expediente-persona-moral.md) · [Migración y QA](../how-to/validar-expediente-pm.md).

## Identidad compartida durante la migración

`clientes.persona_id` enlaza internamente la persona del expediente. Cada
expediente legado tiene su propia identidad, incluso si comparte teléfono,
correo o RFC con otro. `personas.cliente_origen_id` conserva el ID de procedencia.
El nombre PF proviene del expediente y el nombre PM de la razón social fiscal.
El tipo queda indeterminado si falta evidencia o si es contradictoria. Una PM
sin razón social inequívoca conserva el nombre de identidad vacío. Los contactos
con origen `expediente_cliente` reflejan el teléfono y el correo registrados;
conservar un contacto no autoriza comunicaciones ni consultas SIC.

La categoría cliente de una identidad migrada se acredita por una solicitud
propia legada, incluso en borrador o cerrada. Se consulta por `cliente_id` para
seguir la evidencia vigente sin denormalizarla durante la convivencia. Los
vínculos de aval y los propietarios de garantías conservan sus IDs y roles.
Los datos fiscales, el expediente, sus permisos y las evidencias se consultan
mediante los contratos de Clientes existentes. Las altas, ediciones y bajas
permitidas conservan sus eventos; la copia interna forma parte de la operación.
Si una edición sincroniza la identidad y el expediente queda igual, se audita
la sincronización por separado. Los lotes y la conciliación tienen
[sus propios eventos](auditoria-eventos.md).
[Preparar, conciliar y activar la migración](../how-to/migrar-identidad-clientes.md).

## Captura comercial

**Clientes → Prospectos** registra nombre PF o razón social PM y teléfono con
código de país o correo. Puede identificar por separado a quien atiende por la
empresa. El contacto exacto solo sugiere identidades.

- `create clientes` permite alta, búsqueda por contacto, captura y consulta de fichas propias. Se muestran solo ID, nombre y tipo compatible. Elegir una identidad para vincularla, confirmar persona distinta para compartir contacto o guardar con identidad por confirmar. Retomar desde la misma oficina. Ante candidatos cambiados, volver a consultar.
- `read clientes` permite consultar fichas de la sucursal activa, abrir el expediente vinculado y ver o descargar archivos KYC, evidencias y PDF del expediente. Paquetes, firmas y resultados SIC conservan controles específicos.
- `update clientes` incluye crear y generar documentos del expediente. Editar requiere operar en la responsable. Baja y traslado conservan permisos independientes. El vínculo comercial no cambia la responsabilidad.
- El filtro de Clientes incluye la responsable y las vinculadas. Todas reúne las asignadas, sin duplicados. El superusuario global consulta todas. Solicitudes y créditos se filtran por la sucursal de la operación.

En QA José aplicará las migraciones aditivas de captura y `2026_12_15_130000_create_persona_sucursal` y actualizará el catálogo con `MenubarItemsSeeder`. Mantener activa la escritura de identidad del 02. No asignar permisos de Prospectos. Revisar qué perfiles leen y editan Clientes antes del despliegue. Los vínculos históricos sin fecha acreditada conservan fecha nula. Probar contacto compartido y pendientes en móvil, acceso directo y traslado. Para revertir, retirar el flujo comercial y conservar esquema, capturas y auditoría.

[Decisión y contrato del borrador del 05](../explanation/adr-0059-identidad-revision-comercial.md)

## Perfil economico

- `ocupacion`
- `actividad_economica`
- `ingresos_mensuales`
- `egresos_mensuales`
- `origen_recursos`

Los importes son declaraciones mensuales en la moneda configurada para la instalacion. El flujo mostrado en UI es informativo y no es un dictamen de capacidad de pago.

## Configuración institucional

En Configuración de empresa, un lector autorizado puede abrir la versión exacta con `expediente_version`. Publicar con `update configuracion-empresa` requiere una empresa guardada, el número vigente y confirmación. El catálogo base se conserva. Al agregar un nombre propio se crea un tipo de archivo, sin campos nuevos en el cliente. Retirar y reactivar conservan el identificador. Un requisito se identifica por tipo y titular. No se deduce un participante por coincidencia de nombre.

Sin publicación se conservan las cuatro referencias PF, con fecha opcional, avisos sin bloqueo adicional y revisión económica desactivada. Las filas faltantes se calculan al consultar. No se generan eventos de actualización, fechas ni incumplimientos masivos por migración. En el [ADR 0068](../explanation/adr-0068-expediente-renovacion.md) se explica cómo conviven estas reglas con el producto.

| Modo | Fecha que se conserva en la nueva versión |
| --- | --- |
| Sin vencimiento | Ninguna |
| Fecha del archivo | Fecha civil indicada por el operador |
| Desde recepción | Recepción declarada o día de carga en la zona de la financiera, más el plazo entero de días, meses o años |

No se permite recepción futura. El último día cuenta completo. El plazo de un mes desde el 31 de enero de 2028 termina el 29 de febrero. El aviso comienza cuando quedan como máximo los días configurados. Vacío desactiva el aviso anticipado y cero avisa el último día. Un archivo anterior a la migración sin fecha ante una regla fechada muestra «Vigencia por confirmar». No se altera su aceptación. Sustituir conserva el archivo y las fechas anteriores y deja una nueva versión actual. La revisión pendiente o el rechazo de un recibido previo no lo hacen utilizable.

La recepción con permiso de actualización deja el archivo aceptado por el operador, con responsable y hora. Se conserva la revisión para los recibidos antiguos. En el expediente general, «Marcar como vencido» permite al operador retirar la validez de un archivo aceptado sin exigir un sustituto inmediato. El filtro de vigencia por confirmar distingue tipo y titular. La acción desde el expediente de una solicitud para un aval u otro participante usa el rol y persona de ese expediente. Se confirma la versión para la participación concreta. La identificación PM anterior sigue vinculada por participación. No se toma un poder de otra empresa ni una identificación de un expediente personal externo.

En el listado, los filtros de pendientes consultan metadatos de versiones actuales. Faltante busca requisitos obligatorios generales. El filtro económico incluye revisiones próximas, vencidas y sin referencia. Quien puede consultar operaciones puede ampliar la selección inicial de solicitudes abiertas y créditos activos. Para los demás lectores se aplica directamente su alcance de expedientes. El detalle verifica además la disponibilidad del archivo. No se envían mensajes al cliente.

### Renovación económica

PF y PM admiten periodicidad independiente y opcional. Guardar cambios mantiene la fecha anterior. Confirmar exige algún dato informado y guarda una versión cifrada, fecha civil, actor y plazo vigente. Se admite confirmar sin cambios. No usar la fecha de alta ni la última edición como revisión. Si se deshabilita la periodicidad, una solicitud anterior con plazo obligatorio puede aplicar su plazo conservado a una confirmación posterior. El historial tiene el mismo acceso autorizado que el perfil. Se comprueba la versión del perfil al guardar desde la interfaz y se identifica la operación para evitar duplicar la renovación. La comparación con una decisión anterior se hace sobre los valores utilizados. Se mantienen independientes las revisiones de PLD y SIC.

## Documentos

Tipos base: INE, comprobante de domicilio, constancia fiscal y comprobante de ingresos. Tambien se admiten documentos adicionales con nombre libre.

Estados: `pendiente`, `recibido`, `validado`, `rechazado` y `vencido`.

- Formatos permitidos: PDF, JPG y PNG.
- Tamano maximo: 10 MB.
- Disco: `local`, cuya raiz es `storage/app/private`.
- Las rutas fisicas no se exponen en props Inertia ni recursos API.
- Reemplazar un documento crea una nueva version y conserva la anterior.
- Rechazar requiere motivo y registra fecha y usuario revisor.

### Entrada desde una solicitud

El checklist abre la ruta habitual `clientes/{cliente}/expediente` en Documentos,
con `pestana=documentos`, `solicitud`, `revision`, `tipo` y, cuando existe,
`documento`. El servidor verifica permisos y pertenencia entre todos esos recursos.
La navegación lateral y el resto de documentos siguen disponibles. El requisito
de origen se destaca y recibe foco; el visor solo se abre al elegir Ver. La
paginación de documentos finales conserva esta selección en la URL, incluso al
recargar. «Volver a la solicitud» está disponible en todas las secciones.

La fila muestra estado en una columna estable, versión y fecha de vencimiento
completa, sin convertir la fecha de calendario a otra zona. Si no se registró
fecha, lo indica explícitamente. Un recibido vigente indica que falta revisarlo
y ofrece Revisar documento al gestor; un vencido explica que debe sustituirse.
Estado y vigencia son independientes: Validado no vuelve vigente un vencido.
Si el archivo registrado falta, la fila lo indica y orienta a sustituirlo cuando
la acción está autorizada en el contexto actual.

Desde ese contexto solo se ofrecen cargas/revisiones para el requisito exacto
que el servidor habilite. Las mutaciones conservan los endpoints de solicitud y
verifican la revisión y el documento bajo bloqueo. Otros documentos se consultan;
para gestionarlos libremente se usa Gestionar otros documentos del cliente,
que conserva el regreso al folio sin fijar una revisión documental.
El modo lector no ofrece ni ejecuta cargas o revisiones.

La paginación y la actualización automática de documentos finales refrescan
también el requisito, los documentos del cliente y sus permisos. Si otra persona
sustituye la evidencia o devuelve la solicitud, desaparecen las acciones anteriores;
la versión enlazada conserva su ID. Al perder autorización se cierran y limpian
los formularios documentales abiertos. La redirección que fija el documento de
un enlace al faltante conserva `documentos_page` cuando es un entero positivo.

Una versión sustituida se muestra junto a las actuales y no se reemplaza por la
última. Una revisión archivada conserva su versión o su faltante original, sin
acciones de gestión. Los enlaces antiguos de `solicitudes/.../documentos/...`
siguen siendo compatibles y muestran este mismo expediente completo.
Volver a la solicitud recalcula los requisitos y enfoca su encabezado.

## Permisos

`ClientePolicy` reutiliza los permisos Spatie del modulo clientes:

- `read clientes`: abrir expediente y descargar documentos/evidencias.
- `update clientes`: modificar perfil, documentos, referencias, vinculados, garantias y consentimientos.
- `create clientes` y `delete clientes`: alta y baja del cliente.

Los endpoints anidados validan que cada recurso pertenezca al cliente de la URL.

La interfaz oculta todas las acciones de escritura a quienes solo tienen `read clientes`. Los mensajes de exito se muestran unicamente despues de que el backend confirma la operacion.

## Relaciones y garantias

- Una relacion es visible desde ambos clientes y el listado muestra el total de relaciones entrantes y salientes.
- El nombre y la accion de cada cliente relacionado abren su expediente KYC.
- El propietario de una garantia puede ser el titular o un cliente relacionado en cualquiera de las dos direcciones.
- No se puede eliminar un vinculo mientras alguno de los dos clientes lo use como propietario de una garantia; primero debe reasignarse esa garantia.
- Esta visibilidad no amplia permisos: abrir el expediente relacionado sigue sujeto a `read clientes`.

## Fechas y validacion

Los campos de fecha muestran `DD-MM-YYYY` y se envian al backend como `YYYY-MM-DD`, sin conversion UTC que cambie el dia. Los errores visibles deben cumplir [Validacion de formularios](validacion-formularios.md).

El vencimiento documental `vence_en` también se devuelve como `YYYY-MM-DD` o
`null`, tanto en el requisito seleccionado como en los documentos del cliente.
Es una fecha civil: no se convierte a un instante UTC al serializarla. El día de
vencimiento conserva su vigencia completa según la fecha empresarial.

Al recibir o sustituir un documento, el formulario convierte el valor del
calendario a `YYYY-MM-DD` con sus componentes locales antes de crear el multipart.
El modelo normaliza la entrada antes de escribir la columna `date`, tanto al
completar un faltante como al crear otra versión. También acepta entradas ISO
válidas conservando el día expresado en ellas, sin convertirlas a la zona del
servidor; un ISO heredado no permite reconstruir el día original del navegador
si este ya lo convirtió a UTC. La entrada canónica evita esa pérdida. Ausencia
de vencimiento sigue siendo `null`; las fechas inválidas producen un error de
validación en español, sin modificar documentos ni archivos.

## Consentimiento SIC

Registra fecha, usuario capturista, medio, evidencia, vencimiento opcional y revocacion.
La fecha y hora de otorgamiento representa un instante: el navegador puede enviarla
en ISO 8601 con `Z` u otro desplazamiento. Antes de persistirla se convierte a
`APP_TIMEZONE`, porque la columna `datetime` no conserva la zona horaria; al
serializarla se devuelve el mismo instante en UTC. El vencimiento sigue siendo
una fecha de calendario, sin ese ajuste de hora.

Se rechazan otorgamientos futuros. Para consultar se exige además consentimiento
no revocado, no vencido y con evidencia disponible; ver
[acceso y evidencia SIC](sic-estado-integracion.md#acceso-y-evidencia).

## Evidencia visual

Perfil económico, Documentos y Consentimientos SIC siguen el tema seleccionado
en Kronik, incluidos los diálogos de carga y revisión. Los campos tienen bordes
contrastados y los controles deshabilitados tienen una superficie diferenciada.
La sección actual se indica visualmente y se anuncia al navegar con teclado.
Los selectores de tipo documental y medio de consentimiento exponen su etiqueta.
Los documentos muestran su estado con texto e icono en la lista y en la versión
abierta desde una solicitud. Los consentimientos registrados y revocados tienen
iconos distintos. Los nombres de archivo y motivos largos se ajustan al ancho.
El motivo de rechazo y el foco por teclado se verifican también con Lara y Nora.

La Entrega 7 se revisó localmente en claro y oscuro a 390, 768 y 1440 px con
datos sintéticos. [Matriz de capturas y pruebas de la Entrega 7](../agent-notes/expediente-tema-oscuro.md#evidencia-local).

Evidencia histórica del Backlog 02:

- [Workspace de consentimiento en escritorio](../assets/backlog-02/expediente-consentimiento-desktop.png)
- [Perfil economico en viewport movil](../assets/backlog-02/expediente-mobile.png)

Las capturas se generaron con Chrome local mediante Playwright. La revision cubrio todas las secciones, el guardado del perfil, los dialogos y la ausencia de errores o advertencias de consola.

## Alcance de consulta por sucursal

Consultar el [contrato transversal de contexto y consultas](contexto-sucursal-consultas.md)
para alcance actual/institucional, paginación en servidor y conservación del
contexto histórico. La entrega transversal sigue en progreso; su
[Agent Note](../agent-notes/contexto-sucursal-transversal.md) distingue implementación,
regresión local y pendientes, sin acreditar integración ni despliegue.

## Primera solicitud propia

Una captura confirmada permite iniciar un [borrador por identidad](originacion-solicitudes.md#borrador-por-identidad-y-envío-del-incremento-05). La categoría cliente se acredita por solicitud propia de la persona o por la referencia legada de su expediente. Rechazar o cancelar conserva la categoría y el historial. Completar desde la solicitud reutiliza la identidad y mantiene las atenciones confirmadas. La vinculación no reasigna la responsabilidad del expediente.

## Antecedentes de una operación

Los vínculos y propietarios no se incorporan automáticamente a [Participantes por operación](originacion-solicitudes.md#participantes-por-operación). Las garantías exclusivas no modifican el expediente. Una participación no cambia la categoría comercial ni concede acceso a otro expediente.

## Crédito empresarial en QA

Constitución y poderes vigentes se vuelven a comprobar al originar. La participación de una persona en la empresa no la convierte en aval. [Contrato de originación](originacion-solicitudes.md#crédito-empresarial-manual-y-respaldos).

El consentimiento SIC de PM asocia los poderes seleccionados a la evidencia firmada. Una copia puede cubrir varias firmas. Ver [ADR 0067](../explanation/adr-0067-rcc-pm-reutilizacion.md).
