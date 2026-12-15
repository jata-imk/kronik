# ADR 0049: política de originación dentro del producto, perfiles y herencia

- Estado: aceptado para la Entrega 4 del roadmap de QA (implementado; integración, despliegue y QA se registran en la [Agent Note 04](../agent-notes/04-originacion-solicitudes.md#entrega-4--política-de-originación-dentro-del-producto))
- Fecha: 2026-11-29
- Sustituye parcialmente: [ADR 0014](adr-0014-politicas-y-aprobacion-originacion.md) en la referencia de validación obligatoria y el criterio de capacidad con mínimo de 20 caracteres.

## Contexto

ADR 0014 exige referencia de validación del operador y criterio de capacidad
de al menos 20 caracteres en cada política. El QA del recorrido Bullet mostró que
ambos campos obligaban a inventar texto y no aportaban control: la confirmación,
el permiso específico, el autor y la fecha ya identifican la decisión. Además, la
primera política de cada versión nueva repetía manualmente condiciones de la
versión anterior.

## Decisión

- Las altas nuevas no capturan referencia interna ni folio. Laravel deja de
  validar `referencia_validacion`; el campo no se persiste aunque llegue en la
  petición. Las políticas históricas conservan su valor en `condiciones` y la
  consulta lo muestra como «Referencia interna (histórica)».
- `condiciones.criterio_capacidad` se conserva como clave y se presenta como
  «Instrucciones de evaluación»: opcional, sin mínimo, máximo 1000 caracteres;
  vacío se guarda como `null`. Cuando existe, Evaluación y el checklist lo muestran
  como ayuda de lectura. La aprobación y el dictamen no lo requieren.
- Perfiles «Individual · revisión manual» y «Dual · SIC integrado» solo preparan
  modalidad y SIC en Vue; no se persisten. Límite, vigencia, documentos y, para
  SIC integrado, servicios y tratamiento sin score se seleccionan explícitamente
  hasta que operación apruebe valores iniciales.
- «Heredar política anterior» está disponible solo para la primera política de
  una versión y copia como borrador editable la política vigente de la versión
  anterior más reciente del mismo producto. La nueva fila registra
  `origen_politica_id`; el servicio valida bajo bloqueo que el origen sea la
  vigente de una versión anterior del mismo producto y comprueba el límite contra
  el rango de la nueva versión con un mensaje específico. Una política nueva en la
  misma versión parte de la vigente y no registra origen.
- Cada alta sigue siendo inmutable, numerada por versión, con `creada_por`, fecha,
  confirmación obligatoria y hash. La herencia emite
  `originacion.politica_inherited` en lugar de `originacion.politica_created`.
- El editor de la versión del producto muestra una pestaña «Originación» de solo
  lectura con el estado `pendiente`/`vigente` y el enlace autorizado. El estado
  se publica desde `OriginacionPoliticaService::resumen()` para reutilizarlo en la
  captura de solicitudes y en el futuro stepper.

Se mantienen sin cambio: permisos `read` y `manage origination`, rechazo en
versiones retiradas, consulta por `politica_id` exacto, captura y envío sin
política, devolución y reenvío para incorporarla, y la evidencia de aprobación.

## Consecuencias

- Migración aditiva `origen_politica_id` (nullable, FK restrictiva). Los registros
  previos quedan con origen nulo y no se reinterpretan.
- La ausencia de instrucciones no se presenta como bloqueo ni como texto vacío.
- La aplicabilidad de los valores sigue siendo responsabilidad de la institución;
  los perfiles no recomiendan límites ni acreditan cumplimiento.
