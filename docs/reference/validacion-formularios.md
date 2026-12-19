# Validacion de Formularios

## Regla obligatoria

Ninguna clave interna de Laravel como `validation.required`, `validation.integer` o `validation.in` puede mostrarse al usuario. La aplicacion usa espanol como locale y fallback en `config/app.php`; las traducciones generales viven en `lang/es/validation.php`.

## Responsabilidades

- Toda regla nueva debe tener una traduccion general o un mensaje especifico del `FormRequest`.
- Los nombres tecnicos y anidados deben mapearse en `attributes` cuando aparezcan en el mensaje.
- Los mensajes de negocio deben explicar como corregir el dato, por ejemplo seleccionar una colonia valida o reasignar una garantia.
- El frontend debe mostrar los errores devueltos por Inertia y solo emitir un mensaje de exito desde `onSuccess`.
- Los formularios largos deben desplazar el foco o la vista al primer campo invalido y mostrar un resumen mediante toast.

## Verificacion

Las pruebas de flujos visibles deben comprobar el texto relevante con `assertSessionHasErrors`. Durante QA manual, provocar al menos un error por formulario y confirmar que no aparece ninguna cadena que empiece con `validation.`.

## Notificaciones globales

Guardar plantillas y previsualizar texto/HTML conservan errores y captura del mismo borrador. Las claves de versión, plantilla, formato y selección global tienen nombres en español; las reglas usan los mensajes generales de integer/in y mensajes de dominio para variables, formato y estado. Regresión: NotificationTemplateTest y Communications/Notifications.test.js; ver [contrato](plantillas-notificaciones.md).

## Clientes empresariales

[Campos y etapas PM](expediente-clientes.md#expediente-de-persona-moral). Aplicar reglas según el tipo persistido en edición parcial. Conservar validaciones PF aunque las columnas personales admitan nulos. Los errores de representante, vigencia, titular y razón social deben mostrarse en español.
