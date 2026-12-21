# Solicitudes, evaluación y aprobación — P2/P3

## Reglas documentales por operación

La [configuración del expediente](expediente-clientes.md#configuración-institucional) se combina por tipo y titular con la política de originación. Un opcional general exigido por el producto es obligatorio para esa operación. El producto conserva los requisitos PF y PM existentes y permite añadir pares de titular y tipo. No se exige el expediente de todas las personas vinculadas. Los respaldos y facultades conservan sus validaciones independientes.

| Momento | Comportamiento |
| --- | --- |
| Prospecto, alta, simulación, cotización, oferta, ejercicio y borrador | Sin restricciones nuevas. El borrador puede anticipar los pendientes. |
| Primer envío y reenvío | Se fija la versión institucional al primer envío. Se revisan requisitos de envío y se conservan sus IDs. Las revisiones previas sin versión siguen el contrato anterior. Al reenviar una de ellas se registra la versión institucional inicial (0) y se aplican los requisitos de la política de producto capturada en esa nueva revisión. |
| Dictámenes y aprobación | La identidad incluye datos económicos. La huella nueva incluye documentos relevantes para aprobar, representación y participantes. La aprobación verifica el producto y los controles exigibles hasta esa etapa. |
| Contrato y firma | Se vuelve a comprobar la evidencia aprobada. Un cambio material exige corregir la solicitud y renovar los dictámenes correspondientes. No se reemplaza el original. |
| Desembolso QA | Se agregan los requisitos de desembolso y se vuelven a comprobar vigencia y evidencia previa. |
| Cartera | Pagos, cobranza, reversos, liquidación y reconstrucción no consultan esta política. |

Un aviso sin bloqueo no modifica la fecha reservada ni la vigencia de la oferta. El producto sigue siendo exigible al aprobar. Una confirmación económica idéntica no sustituye la decisión, el consentimiento ni la consulta SIC. El expediente abierto desde la solicitud muestra su contexto. Se exige acceso al recurso y a la sucursal para actuar.

## Orientación en el detalle y en el producto

El detalle permite consultar los datos de una solicitud ya enviada. Con permiso
de actualización, «Editar solicitud» permanece visible pero deshabilitado durante
revisión, aprobación o formalización. Quien puede revisar recibe la indicación de
devolverla; el resto recibe la indicación de pedir la devolución a un revisor.
En borrador se edita y en devolución se corrige. En solicitudes cerradas se explica
la consulta sin ofrecer devolución. No se amplían permisos ni estados editables.
El motivo aparece como texto visible y Tooltip de PrimeVue sobre el contenedor
enfocable del botón deshabilitado; no usa el `title` nativo del navegador.
«Actualizar información» recarga los requisitos; no edita la solicitud ni renueva
evaluaciones. Los endpoints conservan la autorización y el bloqueo de estado.

Evaluación usa «Datos de la solicitud», un resultado y comentario, el resumen de
la última evaluación y «Evaluaciones anteriores». Los textos de presentación no
modifican el registro reservado, la inmutabilidad de antecedentes ni la necesidad
de evaluar otra vez si cambia el expediente. La tabla de una revisión se presenta
como «Datos enviados en la revisión N» y no muestra su huella técnica.

La pestaña Originación del producto muestra una tarjeta con las reglas guardadas:
modalidad, monto máximo de aprobación, consulta SIC, vigencia y documentos.
El día de aprobación cuenta como el primero de la vigencia. El
resumen de lectura `originacion.condiciones_resumen` solo incluye `modalidad`,
`sic`, `monto_maximo`, `vigencia_dias` y `documentos`; no publica referencias
históricas ni instrucciones. Los datos ausentes no se reconstruyen con defaults.
Las condiciones completas de la relación `politica_actual` permanecen ocultas en
el catálogo. La consulta del producto enlaza a consulta de la política, y los
estados pendiente/retirada mantienen sus límites existentes.

[Casos de QA](../how-to/qa-credito-simple.md) y [evidencia de la corrección](../agent-notes/qa-recorrido-usabilidad.md).

## Alcance disponible

Crear borrador PF/MXN, reanudar captura, asignar responsable y enviar a revisión.
También permite devolver, corregir, reenviar, rechazar, cancelar y registrar
dictámenes humanos de evaluación y PLD, y aprobación condicionada por política.
La aprobación se entrega deshabilitada por configuración. No habilita validación
automática de cumplimiento, contratos ni dinero real. P4–P6 completarán la primera vertical. Alcance aprobado
en [Notion](https://app.notion.com/p/3e161db7db7f817a8c89ec30767d4666).

## Operación

1. Seleccionar sucursal activa. En **Solicitudes → Nueva solicitud**, buscar un
   cliente de esa sucursal; desde el expediente se puede precargar el cliente.
2. Guardar solo el cliente para crear borrador o capturar las condiciones disponibles.
   Desde el detalle, **Editar solicitud** reanuda un borrador; una solicitud
   devuelta muestra **Corregir solicitud**. Ambas acciones requieren permiso de
   edición y conservan las restricciones del estado.
3. Completar versión vigente de producto, monto, periodicidad, número de pagos,
   método y fecha estimada. El destino es opcional (ver [Destino del crédito](#destino-del-crédito)).
   Este incremento usa solo comisiones obligatorias;
   la selección de opcionales sigue disponible en el simulador de productos.
4. Enviar a revisión. El servidor verifica condiciones con el simulador existente,
   fotografía cliente/términos/producto y conserva el uso de producto por revisión.
5. Asignar responsable autorizado de la sucursal. **Mi trabajo** muestra las
   solicitudes asignadas; aún no se emiten notificaciones externas.
6. Desde **Evaluación** o **Cumplimiento**, abrir la misma solicitud y registrar
   el dictamen con captura breve (ver [Captura del dictamen](#captura-del-dictamen)).
   PLD exige riesgo; no permite concluir sin observaciones con riesgo sin determinar.
7. Devolver con motivo operativo y responsable activo con permiso de edición.
   El responsable corrige y reenvía: se genera otra revisión, sin alterar la previa.
   Los dictámenes anteriores quedan históricos, no aplicables a la nueva revisión.
8. Rechazar únicamente durante revisión; cancelar borrador, devolución o revisión.
   Cierres conservan evidencia, impiden edición/reasignación/reenvío y salen de
   Mi trabajo por defecto. Se recuperan mediante filtro de estado, no se reabren.
   Un cierre no muestra los dictámenes históricos como tareas pendientes.
9. En **Productos → versión → Política**, configurar modalidad, SIC, límite,
   vigencia, documentos, criterio de capacidad y referencia de validación interna.
   No modifica las condiciones financieras ni revisiones anteriores. Requiere
   `read productos-crediticios` + `manage origination productos-crediticios`.
10. En la solicitud, consultar **Requisitos para aprobación**. Cuando se habilite
    expresamente la instalación y todos se cumplan, un usuario con `approve solicitudes`
    podrá confirmar con motivo operativo. En dual no puede haber capturado/enviado.
    La acción guarda evidencias y fecha de vigencia; no transfiere dinero.

Solo se aprueban personas físicas con identidad fiscal registrada. La política
debe existir al enviar: solicitudes previas necesitan devolución/reenvío. La
evaluación manual solo satisface SIC cuando la política la permite expresamente;
`requerido` permanece bloqueado hasta P7. Dictámenes nuevos sustituyen operativamente
los anteriores; el último desfavorable/pendiente/bloqueado impide aprobar.

Cambiar identidad, fiscalidad o domicilio exige nueva revisión; cambiar documentos
exige nuevos dictámenes. El servidor verifica documento validado, versión actual,
fecha no vencida y archivo disponible. Si el almacén falla, se bloquea sin revelar rutas.
La huella es de metadatos, no una firma del contenido binario: conservar controles
de escritura del almacén. La aprobación vencida se señala; debe devolverse/reenviarse.

La captura 0/6–6/6 cuenta solo los datos obligatorios para enviar y no representa
aprobación ni cumplimiento documental. El
expediente y las consultas SIC tienen enlaces propios. La tabla de revisión es
informativa, sin IVA; no constituye formalización ni saldo real.

### Destino del crédito

- Dato complementario: crear, editar, enviar, devolver y reenviar no lo exigen.
  El formulario muestra la etiqueta «Destino del crédito», la indicación «Opcional»
  y la ayuda «?» (`FieldHelp`), que abre con clic, toque o Enter y cierra con Escape.
- Validación sin cambios: texto de hasta 2000 caracteres. El servidor recorta
  espacios y guarda `null` si queda vacío; el exceso muestra «El campo destino del
  crédito no debe exceder 2000 caracteres.».
- Cada envío congela `snapshot.condiciones.destino`. La clave siempre existe y vale
  `null` cuando no se capturó. Las revisiones anteriores conservan su valor; un
  destino capturado, editado o quitado tras una devolución solo afecta a la nueva revisión.
- El detalle y el anexo del contrato QA muestran «Destino: …» solo cuando hay valor.
  Los paquetes ya generados no se regeneran.
- Auditoría sin eventos nuevos: siguen `solicitud.created`, `solicitud.updated`,
  `solicitud.submitted` (envío y reenvío) y `solicitud.returned`; el texto del destino
  no entra en la bitácora.
- La opcionalidad corresponde a la captura actual. Los requisitos por tipo de
  operación se siguen en el backlog de PLD y en la futura captura configurable.

### Fechas editables del recorrido

- **Solicitud nueva y edición (`fecha_estimada`):** `SolicitudController::create()`
  calcula en el servidor la fecha inicial con `FechaEmpresa::hoy()` (zona horaria
  de la Empresa, independiente del navegador) y la pasa como `fechaEstimadaInicial`.
  El campo `#sol-fecha` usa `InputText` de PrimeVue (`type="date"`) con error en
  línea (`aria-invalid` y `aria-describedby`). Al editar o reabrir un borrador no se
  propone fecha alguna: se conserva la guardada (o vacío si quedó sin fecha). Ante un
  error de validación se conserva la captura editada sin sobrescribirla.
- **Copia firmada (`fecha_firma` y PDF):** la fecha de firma nunca se prellena; se
  captura explícitamente desde el documento físico o digitalizado. El formulario
  muestra la indicación visible de cotejo y los límites vigentes en servidor
  (`fechaFirmaMin` desde `generado_en` en zona de la Empresa hasta `fechaFirmaMax`
  igual a `FechaEmpresa::hoy()`), y registra la fecha real de recepción por separado
  (`created_at`). El selector PDF reutiliza `DocumentFileInput` en modo exclusivo PDF
  con el límite del servidor (`DOCUMENTOS_MAX_UPLOAD_KB`). Los errores de fecha y PDF
  (incluidos fecha anterior a generación y archivo idéntico al original) se devuelven
  bajo `fecha_firma` y `archivo` y aparecen junto a cada campo. Al reabrir la
  recepción tras un envío previo se limpian los valores predeterminados para mantener
  la captura explícita.
- **Desembolso (`fecha_desembolso`):** la pantalla muestra en solo lectura
  (`readonly`) la fecha efectiva congelada en la tabla firmada (`preparacion.resumen.fecha`)
  y aclara que el momento real de registro y auditoría se guarda por separado. Cuando
  la tabla firmada indica una fecha pasada (por ejemplo, día 10 registrado el día 15),
  se conserva esa fecha efectiva, se exige `confirmacion_historica` y las fechas
  reales de registro y auditoría reflejan el día de captura (día 15). Los vencimientos
  opcionales del expediente permanecen vacíos hasta capturar una fecha real.
  Ver [contrato de captura histórica](captura-historica-creditos.md),
  [guía operativa QA](../how-to/qa-desembolsos-historicos.md) y
  [Agent Note de desembolsos históricos](../agent-notes/desembolsos-historicos.md).
- **Auditoría:** sin eventos nuevos. Proponer un valor inicial al abrir
  `/solicitudes/create` es una lectura de presentación sin mutación de negocio.
  Se mantienen `solicitud.created`, `solicitud.updated`, `solicitud.signature_received`,
  `solicitud.signature_reviewed` y `credito.disbursed` con sus actores, sujetos,
  sucursal, timestamps reales y metadatos permitidos.

## Acceso

### Bandeja de solicitudes del cliente

`GET /clientes/{cliente}/solicitudes` (`clientes.solicitudes.index`) reutiliza
`SolicitudController::index` y la vista `Solicitudes/Index`. El ID numérico de la
ruta filtra en servidor `solicitudes.cliente_id`; nunca se resuelve por nombre, de
modo que los homónimos no se mezclan y `buscar` solo puede reducir el resultado.

- **Autorización:** `viewAny` de solicitudes (lectura de solicitudes y clientes) y
  `view` del cliente. Sin permiso responde 403; cliente inexistente o ID no numérico, 404.
- **Alcance:** el mismo `ConsultaSucursal` de la bandeja general. Por defecto, sucursal
  activa; «Consulta institucional» permite todas o una sucursal. Sin sucursal activa
  no se amplía la consulta.
- **Filtros, orden y paginación:** `estado`, `buscar`, `orden` y `por_pagina` validados
  como en la bandeja general. Paginación con `withQueryString()` sobre la ruta del cliente.
- **Acciones:** «Volver al cliente», «Todas las solicitudes» y «Nueva solicitud»
  precargada con `cliente_id` solo cuando `MenubarDestinoService` lo permite
  (creación y sucursal del cliente seleccionada).
- **Menú contextual:** destino «Solicitudes del cliente» del catálogo `config/menubar.php`
  (módulo Clientes). Se ofrece en pantallas con `{cliente}` cuando el usuario puede
  consultar sus solicitudes; sin cliente identificado aparece deshabilitado con su
  motivo. Instalación en [accesos del cliente](../how-to/accesos-contextuales-clientes.md).
- **Auditoría:** sin eventos nuevos; es una consulta sin mutación de negocio.

Las bandejas general, Mi trabajo, Evaluación y Cumplimiento no cambian e ignoran
parámetros `cliente` o `cliente_id` en la consulta.

### Retroalimentación y navegación de QA

La URL canónica `/solicitudes/create?cliente_id=ID` precarga el cliente. Hay
accesos desde expediente, detalle y edición del cliente para perfiles autorizados;
detalle y edición requieren además tener seleccionada su sucursal.
El cliente se busca por AJAX (mínimo dos letras, sugerencias y error recuperable);
los responsables disponibles tienen filtro por nombre sobre la lista autorizada.
Los importes reutilizan InputNumber MXN/es-MX y se envían como decimales sin máscara.

Guardar borrador no habilita Evaluación/PLD: primero se envía a revisión. Después
de registrar un dictamen se muestra su resumen y el formulario se abre mediante
«Registrar nuevo dictamen»; no se modifica ni elimina el registro anterior.
Los requisitos distinguen ausencia de dictamen, evidencia antigua y expediente
modificado, e indican quién resuelve cada pendiente. Validar un documento también
cambia la evidencia: conviene validar documentos antes de emitir ambos dictámenes.

### Captura del dictamen

| Especialidad | Campos | Comentario obligatorio |
| --- | --- | --- |
| Evaluación | Resultado · Comentario | Solo con resultado Desfavorable |
| PLD | Resultado · Riesgo · Comentario | Solo con resultado Bloqueada |

- «Comentario» es el único texto libre y se guarda cifrado en `contenido.fundamento`.
  Se eliminan espacios antes de validar; vacío se guarda como ausente. Máximo
  4000 caracteres, sin mínimo. Favorable, Pendiente y Sin observaciones admiten
  comentario vacío.
- PLD exige seleccionar riesgo en todos sus resultados. Sin observaciones con
  riesgo «Sin determinar» se rechaza en servidor y en el formulario.
- La captura nueva ya no pide ni guarda Metodología y Fuentes; si se envían, el
  servidor las ignora. Los dictámenes históricos conservan y muestran esos textos
  a quienes pueden consultar su especialidad.
- Cada dictamen nuevo parte con Resultado, Riesgo y Comentario vacíos. El
  antecedente más reciente de la especialidad se muestra en lectura con autor,
  fecha y revisión, sin copiar ningún valor.
- La sugerencia junto a Comentario cambia según especialidad y resultado. No
  modifica lo ya escrito. El botón «?» ofrece ayuda con teclado, puntero o toque.
- Si la política conservada en la revisión tiene criterio de capacidad, Evaluación
  lo muestra como ayuda de lectura. No es requisito para registrar.
- El comentario sigue separado del motivo operativo de aprobación. El evento
  `solicitud.assessment_recorded` conserva solo `dictamen_id` y número de revisión.

### Resolver documentos desde el checklist

En revisión, el checklist ofrece **Cargar**, **Revisar** o **Sustituir** para
los tipos requeridos por la política conservada en la revisión. La primera
acción disponible aparece también en el frente **Documentos** del
[recorrido de la solicitud](#recorrido-de-la-solicitud-entrega-5) y, si es la
primera resoluble, como su acción principal. La consulta
autorizada ofrece **Ver** cuando hay archivo, sin nombrar puestos. Las acciones de gestión usan el permiso existente de actualización
del cliente en su sucursal.

El enlace abre la sección **Documentos del expediente completo**, mediante
`clientes.expediente.show` con `pestana=documentos`, `solicitud`, `revision`,
`tipo` y el ID exacto de `documento` cuando existe. Destaca el requisito y le
da foco, conservando los demás documentos y la navegación lateral. El visor
se abre únicamente al elegir Ver. Los enlaces previos siguen siendo compatibles.
La carga usa ese tipo y regresa al expediente con la versión recibida destacada.
La fecha de vencimiento y el aviso de revisión pendiente ayudan a distinguir
Cargar, Revisar y Sustituir; ver [el contrato documental](expediente-clientes.md#entrada-desde-una-solicitud).
Si ya se recibió un archivo
al abrir un enlace de carga de la revisión activa, el servidor fija su versión
en la URL de consulta. Si alguien sustituyó el documento mientras estaba abierto, el enlace
conserva la versión anterior en lectura. Una revisión archivada conserva la
consulta de la versión enlazada. Un enlace de carga de esa revisión conserva el
faltante original. La gestión exige que la revisión siga activa.
**Volver a la solicitud** carga otra vez el mismo folio, recalcula sus
requisitos y enfoca su encabezado. Los dictámenes conservan su vigencia según
la huella de la evidencia revisada.

Para reproducir el recorrido local, compilar con `npm run build`, activar
`E2E_CHECKLIST_DOCUMENTAL=true` y ejecutar
`npm run test:e2e -- solicitudes-checklist-documental.spec.js`. El harness
crea una SQLite E2E y un almacén de archivos por ejecución, con un operador,
un lector, una INE sintética recibida y un comprobante de domicilio faltante.

### Actualización de requisitos

«Actualizar información» recarga y comprueba requisitos, muestra carga
y confirma el resultado; no edita captura ni renueva dictámenes. La habilitación
operativa corresponde al administrador técnico: no se resuelve cambiando PLD.
La VPS actual es exclusivamente QA con datos ficticios, según confirmación del
usuario. Allí puede probarse expresamente la bandera de aprobación; esto no
habilita SIC, dinero ni acredita políticas aptas para operación real.

La prueba de navegador de separación dual utiliza usuarios normales dedicados y
una base E2E desechable, sin modificar usuarios o solicitudes de la VPS:

```powershell
$env:E2E_ORIGINACION_DUAL = 'true'
try { npm run test:e2e -- solicitudes-dual.spec.js } finally { Remove-Item Env:\E2E_ORIGINACION_DUAL }
```

El ejecutor normal fuerza aprobación deshabilitada. Solo el escenario dual
explícito la habilita y añade sus fixtures; el almacén de evidencia sintética
queda bajo `storage/framework/testing/dual`, disponible únicamente en entorno E2E.

- `read solicitudes` + `read clientes`: bandeja, detalle e historial operativo.
- `create solicitudes`: crear, además de lectura anterior.
- `update solicitudes`: editar/enviar en la sucursal actual responsable.
- `assign solicitudes`: asignar responsable en la sucursal actual responsable.
- `review solicitudes`: devolver o rechazar; `cancel solicitudes`: cancelar.
- `read evaluacion-solicitudes` / `read cumplimiento`: leer dictámenes reservados
  y acceder a la bandeja especializada, además de la lectura de solicitudes/clientes.
- `create evaluacion-solicitudes` / `create cumplimiento`: registrar dictámenes
  en revisión, además de lectura especializada y sucursal actual responsable.
- Las notas PLD no se envían como props a quien solo tiene lectura operativa.
  Los motivos de devolución/cierre sí son operativos y visibles en la solicitud;
  no deben contener detalles reservados de PLD o respuestas SIC.
- El responsable debe estar activo, tener membresía en sucursal y permisos de
  lectura en el contexto de equipo que está realizando la asignación.
- Lectura institucional global, siguiendo ClientePolicy; escritura contextual por
  sucursal. Incluso Super Admin selecciona la sucursal correspondiente antes de operar.
- No se conceden permisos automáticamente a roles operativos al desplegar.

## Persistencia y concurrencia

`solicitudes`: borrador, responsable, sucursal histórica, versión de edición.
`solicitud_revisiones`: fotografía inmutable y hash SHA-256.
`solicitud_eventos`: actividad inmutable; vista muestra los últimos 30 eventos.
`producto_version_usos`: referencia `solicitud_revisiones` con ID de revisión.
`solicitud_resoluciones`: acción, revisión (opcional al cancelar borrador), actor,
responsable y motivo cifrado; inmutable.
`solicitud_dictamenes`: especialidad, resultado, revisión, actor y contenido cifrado;
inmutable. El nuevo dictamen reemplaza operativamente al previo, sin borrarlo.
`originacion_politicas`: versiones inmutables por versión de producto.
La resolución de aprobación añade `evidencia` y `vigente_hasta`; preserva referencias
a política, revisión, dictámenes y documentos sin copiar notas reservadas.
La pantalla muestra últimos 20 por especialidad y últimas 30 resoluciones.
Respaldar la clave de cifrado de Laravel de forma segura: cambiarla sin estrategia
de rotación vuelve ilegibles las evidencias cifradas. No copiarla a documentación.

Creación usa UUID por actor y verifica payload; reintento idéntico no duplica.
Escrituras bloquean la solicitud y comparan `lock_version`; cambios concurrentes
devuelven mensaje español y requieren recargar. Doble envío no genera otra revisión.
Un cliente con solicitudes no puede eliminarse: se comprueba antes de tocar archivos
y las claves foráneas restringen borrado. Traslado de cliente no mueve solicitudes.
No hay ruta de eliminación ni edición de revisiones/eventos. La aplicación no
pretende impedir escrituras SQL privilegiadas: conservar controles de acceso a BD.

## Despliegue

Tras respaldo y revisión del PR, ejecutar en la instalación objetivo:

```shell
php artisan migrate --force
php artisan db:seed --class=ModulesAndPermissionsSeeder --force
php artisan permission:cache-reset
npm run build
```

No ejecutar `DevelopmentSeeder`, `E2eSeeder` ni `migrate:fresh` en una instalación
con datos reales. El nuevo seeder de permisos es idempotente y no reasigna roles.
La migración crea tablas aditivas con FK restrictivas; su rollback elimina esas
tablas y sus datos: respaldar y verificar ausencia de operaciones antes de revertir.

## Verificación

Pest: creación/idempotencia, validación española, producto retirado/rangos, locks,
permisos, sucursal, snapshot, asignación y protección del cliente.
Vitest: acciones por permisos, progreso y estado enviado.
Playwright: borrador incompleto → corregir → revisión; escritorio/móvil y capturas.
El cambio de orientación reveló un fallo de PrimeVue 4.3.1 al posicionar un overlay
inexistente. `primeVueSelectOverlay` protege únicamente esa llamada en Select
(también Paginator), sin modificar dependencias. Pruebas unitarias y E2E cubren la
protección; retirarla cuando una actualización supere esa regresión sin ella.
SQLite local valida comportamiento; MariaDB en CI valida compatibilidad. Prueba
simultánea multi-conexión de contención queda pendiente; no inferirla de SQLite.

## Límites siguientes

Las [decisiones funcionales del 27/09/2026](decisiones-fiscales-contractuales-mora.md)
cierran el diseño de fiscalidad configurable, responsabilidad contractual y gracia
de mora A/B para P4–P6. No cambian el comportamiento implementado descrito aquí;
la formalización, desembolso y pagos QA se completaron en P4–P6; P7/P8 agregan
SIC sandbox, anticipos, liquidación y cierre. Las operaciones reales siguen cerradas.

La mecánica de aprobación está implementada, no habilitada en la instalación real.
`ORIGINACION_APROBACIONES_HABILITADAS=false` debe conservarse hasta validar perfil,
políticas y documentos del operador. La referencia escrita en un formulario no
acredita por sí misma validación jurídica. P4 debe revalidar aprobación/expediente
antes de formalizar. Esa revalidación está implementada en el paquete QA y sus
etapas de firma/desembolso; véanse las guías QA correspondientes.
El criterio de capacidad se evalúa por una persona; no hay cálculo automático de
umbral ni score. El dictamen no adjunta evidencia: la huella del expediente
identifica los datos y documentos evaluados.
Pendientes: tareas por especialidad/asignación independiente, requisitos calculados,
consulta paginada de toda la historia y prueba concurrente multi-conexión.
Sin SIC productivo, exportación, acción masiva,
alertas externas ni movimientos monetarios en este incremento.

## Alcance de consulta por sucursal

Consultar el [contrato transversal de contexto y consultas](contexto-sucursal-consultas.md)
para alcance actual/institucional, paginación en servidor y conservación del
contexto histórico. La revisión transversal está integrada por PR #66; su
[Agent Note](../agent-notes/contexto-sucursal-transversal.md) conserva la evidencia
y distingue integración, despliegue y QA.

## Consulta y orientación de política

La consulta requiere `read productos-crediticios`; crear otra revisión requiere
además `manage origination productos-crediticios` y una versión de producto no
retirada. La creación vuelve a comprobar el estado bajo bloqueo. Cada revisión es
inmutable; incluso Super Admin consulta las políticas de versiones retiradas.

El catálogo muestra el número real de política actual, independiente del número
de versión del producto. El formulario permite seleccionar por `politica_id`
exacto dentro de la versión, fuera de la página de historia; no lo sustituye por
la actual. `modo=nueva` solo inicia captura cuando el servidor lo autoriza.
Crear una revisión parte de la política actual y exige nueva confirmación; desde
la Entrega 4 ya no pide referencia interna (ver la sección siguiente). La ayuda explica los campos y sus restricciones existentes;
no prescribe umbrales financieros.

El producto activo y vigente puede seleccionarse sin política: captura y envío
siguen permitidos; la aprobación exige política y demás requisitos vigentes.
El catálogo, la captura y los requisitos muestran ubicación y enlace autorizado.
Sin lectura de productos se indica pedir ayuda al administrador sin conceder acceso.
Ver [contrato de consulta](consulta-edicion-historicos.md).

## Política de originación dentro del producto (Entrega 4)

Decisión: [ADR 0049](../explanation/adr-0049-politica-originacion-en-producto.md),
que sustituye parcialmente [ADR 0014](../explanation/adr-0014-politicas-y-aprobacion-originacion.md).

### Pestaña «Originación» del editor de versión

El editor de cada versión del producto incluye la pestaña **Originación**, de solo
lectura: muestra «Política pendiente» o «Política vigente N», el mensaje y la
ubicación, y el enlace autorizado: `Configurar política` al editar un borrador si
el actor puede gestionarla y la versión no tiene política; `Consultar política` en
la consulta del producto, que no ofrece mutaciones (la página de la política muestra
«Crear política» a quien puede gestionarla), y en los demás casos con lectura. Sin `read productos-crediticios` no hay enlace. Un producto
nuevo indica que primero debe guardarse el borrador. Las versiones retiradas solo
se consultan. La pestaña no modifica el formulario del producto: la política se
captura y versiona en su página propia.

### Alta de una política

| Situación | Inicio del formulario | Registro |
| --- | --- | --- |
| Primera política de la versión | Perfil **Individual · revisión manual** (`individual` + `manual_permitido`) o **Dual · SIC integrado** (`dual` + `requerido`). Límite, vigencia, documentos, servicios SIC y tratamiento sin score quedan vacíos y se seleccionan explícitamente. | `origen_politica_id = null`; evento `originacion.politica_created`. |
| Primera política con antecedente en una versión anterior del mismo producto | Además, **Heredar política anterior**: copia como borrador editable la vigente de la versión anterior más reciente con política, identificada como «Producto vN · Política M». | `origen_politica_id` = política de origen; evento `originacion.politica_inherited`. |
| Nueva política en la misma versión | Precarga la vigente (sin perfiles ni herencia). | `origen_politica_id = null`; evento `originacion.politica_created`. |

- El servidor valida el origen bajo bloqueo: debe ser la vigente de la versión
  anterior más reciente con política (la misma que ofrece la página) y la versión
  destino no debe tener política.
- Un límite fuera del rango de la versión se señala en Vue antes de guardar y
  Laravel lo rechaza con «El límite heredado (…) está fuera del rango de esta
  versión (…). Ajústalo antes de guardar.»
- Cada alta exige su propia confirmación, conserva número, `creada_por`, fecha y
  hash, y es inmutable. La consulta muestra autor, fecha, «confirmada al
  registrar» y el origen cuando es heredada.
- **Referencia interna/folio**: no se captura en altas nuevas; si llega en la
  petición no se persiste. Las políticas anteriores la conservan y la consulta la
  muestra como «Referencia interna (histórica)».
- **Instrucciones de evaluación** (`condiciones.criterio_capacidad`): opcional en
  «Opciones avanzadas», sin mínimo, hasta 1000 caracteres, con ayuda «?» operable
  con teclado y toque. Vacío se guarda como `null`. Cuando existe, se muestra en
  el dictamen de Evaluación y en el checklist de aprobación; la aprobación y el
  dictamen aceptan políticas sin ese texto.

### Envío sin política

Capturar y enviar una solicitud sin política sigue permitido. La captura
(`OriginacionAyuda`) y el detalle de la solicitud, junto a «Enviar a revisión»,
advierten que después de configurar la política habrá que devolver y reenviar la
solicitud para incorporarla a una nueva revisión antes de aprobar. Si la versión
está retirada, el detalle indica elegir una versión vigente, porque no admite
políticas nuevas. La revisión
enviada conserva `politica_originacion = null`; el requisito `politica` orienta al
enlace autorizado.

### Contrato de estado para el stepper (Entrega 5)

`OriginacionPoliticaService::resumen(ProductoVersion, User)` es la única fuente del
estado de la política de una versión. Se expone como `originacion` en cada versión
del catálogo de productos (`CatalogoListadoService`), en las versiones ofrecidas
por la captura de solicitudes y como prop `originacion` de `Solicitudes/Show`.

| Clave | Contenido |
| --- | --- |
| `estado` | `pendiente` (sin política) o `vigente`. |
| `existe`, `numero`, `politica_id` | Política vigente de la versión, si existe. |
| `version_retirada` | La versión solo admite consulta. |
| `herencia_disponible` | El actor puede gestionar y existe una política de una versión anterior para heredar. |
| `mensaje`, `ubicacion`, `siguiente` | Textos en español para el usuario; `siguiente` depende del permiso. |
| `accion` | Ruta y parámetros autorizados (`originacion-politicas.show`, `modo` `nueva` o `consulta`) o `null` sin lectura. |

El stepper debe distinguir este estado del producto del estado de la revisión: la
política aplicable a una solicitud es la conservada en su revisión
(`snapshot.politica_originacion`) y los requisitos `politica` y
`politica_vigente` de `SolicitudRequisitosService` indican si hay que devolver y
reenviar. No debe inferir la política de la revisión desde `resumen()`.

Implementado por `SolicitudRecorridoService` (Entrega 5): consume `evaluar()` con
la política conservada y no lee `resumen()` para la revisión; ver la sección siguiente.

## Recorrido de la solicitud (Entrega 5)

Encabezado compartido **Solicitud → Revisión → Aprobación → Formalización y firma →
Desembolso** en captura (`Solicitudes/Form`), detalle (`Solicitudes/Show`), contrato
(`Solicitudes/Paquete`) y desembolso (`Creditos/Desembolso`). Lo calcula
`App\Services\SolicitudRecorridoService` (`nueva()` y
`construir($solicitud, $actor, $pagina, $evaluacion)`) y lo dibuja
`Components/Solicitudes/SolicitudRecorrido.vue` en una banda propia de `PageHeader`
(debajo del título, a todo el ancho, con la superficie de la tarjeta y borde
superior). Es una lectura derivada: no persiste nada ni emite actividad.

### Contrato del prop `recorrido`

| Clave | Contenido |
| --- | --- |
| `etapas[]` | `clave`, `titulo`, `icono` (PrimeIcons), `estado` (`completada`, `en_curso`, `pendiente`, `devuelta`, `bloqueada`, `cerrada`, `vencida`), `actual` (una sola etapa), `detalle` y `destino`. |
| `actual` | `etapa`, `estado_label` (texto breve que no repite la etapa, por ejemplo «Faltan 3 tareas para aprobar» o «Firma por revisar»), `aviso` (`devolucion`, `bloqueo`, `vencida`, `cierre`, `info`, con `accion` opcional) y `accion_principal`. |
| `revision` | Solo en revisión: `pistas` **Documentos**, **SIC**, **Evaluación** y **PLD** (`cumplido`, `pendiente`, `bloqueado`, `no_aplica`), cada una con `detalle` corto, `accion` y `tipo_accion` (`resolver` o `consultar`). |

No se muestran nombres de puestos («quién lo resuelve»): cada empresa nombra sus
roles distinto. Sin permiso para actuar solo se ven el estado y su ícono. Tampoco
se muestra el número de revisión; se consulta en «Revisión N conservada».

Un `destino` es `{ruta, parametros, etiqueta}` o, en el detalle, `{ancla, etiqueta}`.
Fuera del detalle, las anclas se convierten en `solicitudes.show?enfocar=…`.
`enfocar` admite solo `estado`, `envio`, `requisitos`, `evaluacion`, `pld`,
`resolucion`, `resoluciones` y `revision`; cualquier otro valor se ignora y, si la
sección no está disponible para el usuario, el foco vuelve al estado.

### Derivación

| Estado persistido y hechos | Etapa actual | Acción principal (si está autorizada) |
| --- | --- | --- |
| Nueva o `borrador` | Solicitud · en curso | Completar captura o ir al envío. |
| `devuelta` | Solicitud · devuelta; el aviso indica desde qué etapa se devolvió (último evento de estado previo). | Ir a corregir la captura; «Consultar motivo». |
| `en_revision` con requisito que exige reenviar (`financiera`, `politica`, `politica_vigente`, `producto`, `cliente`, `persona_fisica`, `monto`, `fecha`) | Revisión · bloqueada | Devolver para corrección. |
| `en_revision` con Evaluación desfavorable o PLD bloqueada en la revisión | Revisión · bloqueada; el frente queda «Bloqueado» | Devolver o rechazar (no registrar otro dictamen). |
| `en_revision` con tareas pendientes | Revisión · en curso («Faltan N tareas para aprobar») | Primera tarea resoluble: documentos → SIC → evaluación → PLD. |
| `en_revision` con tareas completas | Aprobación · en curso (bloqueada si falla `empresa` o `habilitacion`, con aviso breve) | Ir a la aprobación; en modalidad dual, quien capturó no recibe la acción. |
| `aprobada` | Formalización y firma: sin contrato, generando, contrato con error (bloqueada), firma pendiente o firma por revisar. | Preparar, ver avance, reintentar, recibir o revisar la firma en la página del contrato. |
| `aprobada` o `formalizada` con aprobación vencida | Aprobación · vencida y la etapa siguiente bloqueada (sin enlace al desembolso); el vencimiento se avisa una sola vez. | Devolver para nueva revisión. |
| `formalizada` | Desembolso · en curso («Firma aceptada»). | Registrar desembolso QA. |
| `desembolsada` | Todas completadas («Desembolso registrado»). | Abrir crédito. |
| `rechazada` / `cancelada` | Cerrada en la etapa donde se detuvo (rechazo en Revisión; cancelación según el último estado previo). | Solo «Consultar motivo». |

Después de aprobar, la derivación usa hechos de dominio (última resolución y su
vigencia, contrato de esa resolución, estado de su PDF, última firma y crédito); no
ejecuta las comprobaciones contractuales costosas, que siguen en cada página.

### Permisos y destinos

- Las acciones principales exigen la sucursal responsable y la habilidad de la
  política (`update`, `review`, `approve`, `evaluate`, `compliance`,
  `preparePackage`, `receiveSignature`, `reviewSignature`, `disburse`), igual que
  los indicadores `can` del detalle. Sin permiso no se ofrece acción.
- Las etapas pendientes no son interactivas. Las demás enlazan solo destinos de
  consulta autorizados (`viewPackage`, `viewAny` de créditos, `viewEvaluation`,
  `viewCompliance`) y nunca la página actual.
- SIC requerido: con `create circulo-credito`, actualización del cliente y su
  sucursal, ofrece `circulo-credito.create` con `solicitud_revision_id` de la
  revisión exacta si hay consentimiento vigente, o el expediente con
  `pestana=consentimientos&solicitud=…` si falta. Con solo lectura enlaza el
  historial SIC.
- `CirculoCreditoController::create` preselecciona `solicitud_revision_id` solo si
  es la última revisión de una solicitud del cliente. `ClienteExpedienteController::show`
  acepta `pestana` de una lista cerrada y `solicitud` del mismo cliente con
  permiso de consulta para mostrar «Volver a la solicitud» (`enfocar=requisitos`).
- La protección de cambios sin guardar de `useGuardedForm` cubre los enlaces del
  recorrido en la captura.

### Presentación

Escritorio: estado breve y **Siguiente paso** (enlace compacto con indicador) en
una línea; debajo, cinco etapas conectadas con detalle. Tableta y escritorio con
sidebar (contenedor de 36 a 60 rem): fila compacta sin detalle, títulos de una
línea. Móvil (menos de 36 rem): etapa actual y siguiente paso primero; «Ver las 5
etapas» despliega la lista vertical (`aria-expanded`, `aria-controls`). Cada
etapa indica su estado con una palabra (Completada, Actual, Pendiente, Devuelta,
Bloqueada, Vencida, Cerrada). Las tareas para aprobar son tarjetas cuyo estado se
indica solo con ícono, tooltip y texto para lector de pantalla. Los colores
coinciden en etapas y tareas: verde completado, gris pendiente, ámbar bloqueo o
devolución, rojo cierre; el primario se reserva para la etapa actual en curso y el
siguiente paso. Los avisos usan `Message` de PrimeVue (`size="small"`). Semántica:
`nav` con título, `ol` y `aria-current="step"`. Funciona en tema claro y oscuro,
con foco visible y transiciones solo sin movimiento reducido.

Pruebas: `SolicitudRecorridoTest`, `SolicitudRecorrido.test.js` y
`tests/E2E/recorrido-solicitud.spec.js` (`E2E_RECORRIDO_SOLICITUD=true` y
`E2E_SIC_FIXTURES=true` para incluir RCC PM v2 sin red, seeder
`E2eRecorridoSolicitudSeeder` con un folio sintético por estado y los usuarios
`operador.recorrido@example.test` y `lector.recorrido@example.test`).

## Borrador por identidad y envío del incremento 05

Desde Prospectos, «Nueva solicitud» guarda el borrador para la captura confirmada de la sucursal activa vinculada. El POST de solicitudes recibe la clave de creación y una sola referencia, sea captura o cliente legado. La repetición por el mismo actor recupera el mismo folio. La solicitud conserva su sucursal incluso si otra oficina tiene el expediente.

En el detalle, completar el expediente mediante el alta de Clientes o vincular el existente. La vinculación usa POST a `solicitudes/{solicitud}/expediente` con `cliente_id` y `lock_version`. La persona permanece fija. Sin expediente se permite guardar o cancelar. El contador de seis condiciones describe el escenario y se consulta junto con los faltantes de expediente.

Al enviar o reenviar, el servidor comprueba identidad, datos fiscales, domicilio y condiciones. El RFC genérico válido permite enviar con aviso de identidad fiscal propia pendiente. Una PM requiere [expediente integrado](expediente-clientes.md#expediente-de-persona-moral), con o sin avisos. Enviar a revisión no habilita la aprobación PM. Las condiciones de evaluación por política manual y los participantes por operación quedan en sus incrementos respectivos.

La migración `2026_12_19_120000_solicitudes_persona` conserva referencias y revisiones anteriores. Verificar respaldo, entorno y conciliación de identidades antes del despliegue. El retroceso de esquema se bloquea si existen solicitudes sin expediente. Se reutiliza la bandera de escritura institucional. No requiere seeders ni variables nuevas.

## Participantes por operación

En el detalle del borrador o devolución con expediente, elegir **Agregar participante**. La acreditada queda fijada por la solicitud. Un aval u obligado solidario debe ser PF confirmada en la sucursal, incluso sin expediente. Elegir representante es opcional y exige relación activa con instrumento vigente de la PM. La representación por sí sola no compromete personalmente al firmante.

El aportante conserva la propiedad del bien del expediente o aporta una garantía exclusiva de esta solicitud. Para esta última elegir a la solicitante o una identidad PF/PM confirmada en la sucursal. Cada compromiso requiere seleccionar evidencia privada validada, disponible y vigente de la solicitante. Las facultades se acreditan con su instrumento.

La ruta web de participantes bajo la solicitud ofrece opciones mediante GET, alta y sustitución mediante POST y retiro mediante DELETE con ID. Requiere edición en sucursal activa, lectura del expediente y versión vigente. En política dual estas acciones cuentan como captura. Si cambia la selección o vence la evidencia, devolver, sustituir o retirar y reenviar antes de continuar hasta desembolso.

La consulta GET de `solicitudes/{solicitud}/revisiones/{revision}/participantes` usa lectura de solicitud y el ID exacto. Verificar dos revisiones tras modificar el expediente. Las versiones anteriores sin registro conservan ese estado. El anexo QA muestra la selección aprobada y el crédito guarda referencias. No genera saldos adicionales.

Aplicar la migración aditiva de participantes tras verificar entorno y respaldo. Mantener la escritura institucional del 02 y las migraciones del 05. Sin permisos, seeders ni configuración adicionales. Para reversión conservar ambas tablas si existen participaciones. [ADR 0061](../explanation/adr-0061-participantes-operacion.md).

## Condiciones financieras del incremento 09

Al crear o guardar, `comisiones_opcionales` admite IDs distintos de inicio o cada pago de la versión seleccionada. Una lista vacía quita la selección. Omitir el campo conserva la selección al editar la misma versión. Cambiar de producto limpia la selección anterior. Las obligatorias se aplican automáticamente. No se admiten precios negociados desde el formulario.

La revisión 2 conserva la comparación interna y la resolución guarda su huella. La falta de impuestos permite aprobar con aviso. Para el paquete 3 se requieren los tratamientos de intereses, cargos aplicados y posibles eventos habilitados, incluidas opcionales de liquidación. Corregir mediante otra versión y reenviar para aprobación. El anexo QA muestra los precios efectivos. Los paquetes fiscales 2 se mantienen y los previos a impuestos siguen sin habilitar firma.

La migración aditiva de `solicitudes.comisiones_opcionales` no requiere relleno ni seeder. Revertir la columna pierde la selección del borrador. Conservar lectores de evidencia nueva mientras existan operaciones con ella.

## Solicitudes con oferta PF

El primer envío válido requiere PDF íntegro, confirmación explícita del operador para la oferta exacta y coincidencia de expediente, sucursal, identidad y condiciones. Registra aceptación y ejercicio en la transacción de la revisión. La reserva empieza ese día. Devolver o reenviar no la extiende. Una sustitución cuenta como captura en modalidad dual. Los controles vigentes de riesgo y el tope de aprobación siguen aplicando.

Tras aprobar rige el vencimiento de la aprobación. Para cambiar disposición, devolver, guardar la fecha, comparar pagos, reenviar, dictaminar, aprobar y generar otro paquete. El vencimiento original limita la nueva aprobación. Los originales y firmas anteriores siguen disponibles para consulta. Solo el paquete vigente permite formalizar y desembolsar.

La [oferta](cotizaciones.md#oferta-vinculante-pf) conserva precios, opcionales y calendario. Revisar la [suspensión](productos-crediticios.md#suspensión-expresa) antes de continuar.

## Crédito empresarial manual y respaldos

En desarrollo, E2E y QA, crear una revisión de política con `pm_manual` y `sic=manual_permitido`. La lista `documentos` corresponde a PF. La lista independiente `documentos_pm` admite fiscal, domicilio, composicion, financiero e identificacion (por cada representante). La vigencia es la del archivo. Elegir una política sin habilitación conserva el envío directo anterior, sin aprobación PM. Si se exige consulta empresarial, aplica la política del incremento 13 descrita a continuación.

Al enviar la solicitud directa o ejercer la oferta, seleccionar representantes en Participantes y confirmar `facultades`. Se conserva responsable, fecha, acta, huella de constitución e instrumentos. El cambio de representantes o poderes exige devolución y nueva revisión. La composición accionaria incompleta solo avisa. Cuando falta un respaldo al aprobar, el recorrido indica la devolución. El historial muestra las opciones que se pidieron en cada devolución. Los dictámenes se renuevan al cambiar el expediente. Evaluación favorable PM requiere fundamento. PLD y separación de funciones conservan sus controles.

La política y las devoluciones admiten `respaldos` con aval, obligado_solidario y aportante. Se exige al menos uno por rol al aprobar y, para los pedidos expresos acumulados, al reenviar. El texto libre no añade condiciones automáticas. Comprobar el titular y la evidencia por participación, incluso si una misma persona interviene en dos funciones.

El contrato PM conserva la lista de firmantes. Revisar una copia única requiere enviar en `firmantes` los IDs exactos de las participaciones del paquete, sin omisiones, duplicados ni suplencias. Un rechazo permite corregir la copia. Se revalida la evidencia hasta desembolsar. La solicitud directa no crea reserva. Las ofertas conservan los límites del 11.

Las nuevas revisiones PM guardan formato_expediente_pm = 2. Las anteriores se comparan con la identidad y huella originales sin exigir datos societarios nuevos. Sin migraciones, seeders operativos ni variables nuevas. Conservar los lectores de evidencia durante cualquier reversión. [Guía funcional](../how-to/presentar-originacion-pf-pm.md) · [ADR 0066](../explanation/adr-0066-originacion-pm-manual.md).

## Incremento 13 · Política empresarial

La vía pm_via permite ninguna, manual o sic independientemente del requisito PF. La anterior pm_manual conserva su significado. Con SIC se exige elegir pm_sin_historial entre bloquear y evaluacion_manual con fundamento. Se aplica a la vía directa y desde oferta. [Suficiencia, evidencia y reutilización PF/PM](sic-estado-integracion.md).

El dictamen favorable de una revisión con evidencia SIC debe indicar el identificador presentado (reporte_sic_id). Si llega un resultado diferente antes de guardar, se pide actualizar la solicitud. Las aprobaciones históricas conservan su evidencia. Los dictámenes previos sin referencia se renuevan antes de aprobar.
