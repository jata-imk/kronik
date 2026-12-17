# Validar la experiencia unificada de Comunicaciones

Recorrido de uso para José después de la entrega. Emplear un entorno QA (`APP_ENV=qa`) con
datos sintéticos y el envío automático cerrado (`COMMUNICATIONS_SEND_ENABLED=false`). La preparación corresponde
al responsable técnico; el recorrido no requiere conocer la configuración del servidor.
No ejecutar conexiones a proveedores ni envíos reales para completarlo.

## Recorrido

1. Abre **Comunicaciones**. Debe existir una sola entrada en la navegación
   principal. Las pestañas disponibles dependen de tus permisos.
2. En **Canales**, elige SMS. Revisa el **Stepper** de 4 pasos (**Conexión**,
   **Aprobación**, **Activación** y **Envíos**) y explica con tus propias
   palabras en qué paso se detiene el canal y qué falta. Comprueba que se
   muestra una sola acción clara para el paso actual, sin menciones a roles ni
   jerga técnica o de entorno. Si puedes gestionar, abre **Configurar canal**,
   modifica una referencia sintética y cambia de pestaña. Cancela el descarte:
   deben conservarse captura, errores y selección. Guardar configuración no
   activa el canal.
3. En **Plantillas**, consulta una plantilla y una versión anterior. Debe quedar
   claro que el contenido es compartido por todos los equipos y que esa versión
   concreta conserva su redacción. En consulta no se puede escribir, pegar ni
   insertar variables. La previa usa datos de ejemplo y no genera un envío.
4. En **Reglas**, elige evento y canal. Identifica qué aviso prepara, qué
   plantilla utilizará, su horario y límite. Si tienes permiso, prepara y guarda
   una regla sintética desactivada. Activarla es una acción diferente y confirmada.
5. En **Consentimientos**, revisa el estado de una autorización. Si puedes
   gestionar clientes, busca uno por nombre en la sucursal actual. Escribe solo
   una referencia sintética del comprobante; no pegues documentos ni datos
   reservados. El contacto cambiado debe indicar que requiere nueva autorización.
6. En **Pruebas**, distingue **Correo de prueba**, **Comprobar conexión**
   SMS/WhatsApp y **Prueba de envío SMS** (**Simular envío** sin costo frente a
   **Enviar SMS a mi teléfono de prueba**). Cuando no hay destinatarios de prueba
   autorizados o el canal no está listo, **Simular envío** funciona sin salir al
   proveedor y el envío real debe permanecer deshabilitado explicando con claridad
   qué falta, sin textos internos ni menciones a roles; en `production` las pruebas
   controladas quedan bloqueadas por completo.
7. En **Historial**, filtra por canal y fecha. Un listado vacío debe explicarlo.
   Cuando haya registros sintéticos, distingue aceptación del proveedor, entrega
   y lectura. Abre la versión exacta enlazada, sin sustituirla por la versión actual.
8. Repite en móvil y tema oscuro. Usa Tab para recorrer controles, flechas para
   enfocar pestañas, Enter para abrirlas y Escape para cerrar diálogos. Verifica
   foco visible, textos completos y ausencia de desbordamiento de página.

## Registrar el resultado

Anotar fecha, entorno, navegador, tamaño aproximado de pantalla y persona que
realizó el recorrido. Para cada paso registrar resultado, ayuda que necesitó y
texto o acción que resultó confuso. Un recorrido automatizado no sustituye esta
evidencia humana. Registrar el resultado en la tarea y en la
[Agent Note](../agent-notes/comunicaciones-notificaciones.md), sin datos personales
de clientes ni secretos. Esta validación queda pendiente hasta el reporte de José.

La [guía de pruebas técnicas](probar-comunicaciones.md) conserva comandos y
aislamiento. La [propuesta visual](../explanation/comunicaciones-experiencia-unificada.md)
registra referencias y decisiones.
