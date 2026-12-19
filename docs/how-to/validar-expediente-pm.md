# Migrar y validar el expediente de persona moral

## Preparación

José opera la VPS. Confirmar entorno, respaldo recuperable de BD y archivos privados, migraciones previas, escritura de identidad del 02 y auditoría transaccional en la misma conexión. Revisar el [procedimiento de identidad](migrar-identidad-clientes.md).

1. Revisar `php artisan migrate:status` y el alcance del despliegue. Reservar ventana para cambios de nulabilidad de Clientes y datos fiscales.
2. Aplicar `php artisan migrate --force` en el entorno autorizado antes de activar escrituras nuevas. Aplicar en orden `2026_12_18_120000_expediente_personas_morales` y `2026_12_18_121000_prefijo_participaciones`. El segundo cambio conserva los participantes anteriores sin atribuirles un país. No requiere seeders ni variables nuevas.
3. Desplegar los recursos compilados de la misma revisión. Comparar recuentos de clientes, identidades, documentos y expedientes legados con el respaldo. Confirmar que las versiones antiguas abren por ID. No reclasificar CURP, INE ni nacimientos heredados.
4. Ante incidencias detener nuevas escrituras y conservar el esquema y la evidencia. La migración rechaza una reversión con pérdida de datos. Evitar desplegar lectores que requieran nombres personales si ya hay empresas con nulos.

## Recorrido con datos sintéticos

- Crear una PF de control y una PM sin CURP. Usar RFC genérico y copiar el domicilio fiscal al operativo. Modificar solo uno, recargar y verificar ambos.
- Registrar fecha y lugar, subir acta, validar y acreditar dos representantes con la misma versión. Reutilizar uno en otra empresa y como accionista. Verificar los avisos y el [contrato](../reference/expediente-clientes.md#expediente-de-persona-moral).
- Sustituir un documento, consultar la versión anterior, finalizar una relación y registrar su sustitución. Verificar el día de vencimiento y el siguiente.
- Verificar lectura desde una sucursal vinculada, denegación desde una ajena y edición en la responsable. Probar teclado, móvil, recarga parcial y enlaces directos. Revisar la auditoría sin contenido sensible.
- Usar exclusivamente SQLite temporal o MariaDB de pruebas. Ejecutar Pest para Clientes, Vitest de Clientes y el recorrido E2E de RFC genéricos. Registrar SHA, entorno, resultado y límites en la [Agent Note](../agent-notes/cotizacion-solicitud-credito.md).
