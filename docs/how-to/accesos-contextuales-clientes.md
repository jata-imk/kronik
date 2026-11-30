# Accesos del cliente desde el menubar

En **Clientes → Ver información** y **Clientes → Editar**, la tira superior
contiene los accesos al expediente, a una nueva solicitud y a las solicitudes del
cliente. El encabezado ya no repite esos botones. El expediente también ofrece
«Solicitudes del cliente».

- **Expediente KYC / Abrir expediente:** abre el expediente del cliente visible.
- **Nueva solicitud:** abre `solicitudes.create?cliente_id=ID` con ese cliente
  seleccionado. Requiere lectura de clientes y solicitudes, creación de
  solicitudes y tener seleccionada la sucursal del cliente.
- **Solicitudes del cliente:** abre `/clientes/{ID}/solicitudes`, la misma bandeja
  de solicitudes filtrada en servidor por el ID exacto del cliente. Requiere lectura
  de clientes y de solicitudes. Conserva estado, búsqueda, orden, paginación y el
  alcance de sucursal (activa o «Consulta institucional»); el ID viaja en la ruta,
  así que un cliente homónimo nunca se mezcla. Desde la bandeja, «Regresar» vuelve
  a la pantalla de origen y «Nueva solicitud» precarga al cliente solo si se opera
  en su sucursal. Si filtras o cambias de página, «Regresar» sigue llevando al
  cliente. Contrato en [originación de solicitudes](../reference/originacion-solicitudes.md#bandeja-de-solicitudes-del-cliente).
- Cambiar la sucursal no cambia al cliente de la pantalla. Para crear su solicitud,
  vuelve a seleccionar su sucursal; el servidor también verifica el enlace directo.

Los rótulos e iconos personalizados existentes se conservan. Los accesos se
ubican al nivel principal de la tira, fuera del desplegable Clientes. La lectura
del expediente conserva los permisos actuales; no exige permisos para crear solicitudes.

## Actualización en QA

La migración `2026_09_26_000000_add_cliente_menubar_shortcuts` instala los accesos
sin volver a ejecutar el catálogo completo de menús. Ejecutar las migraciones
habituales del despliegue es suficiente; no se requiere un nuevo permiso ni bandera.
En una instalación nueva las migraciones se ejecutan antes de existir el módulo
Clientes, así que no instalan accesos, y el sembrado base crea las entradas sin
pantallas activas. Para activarlos, ejecuta
`php artisan db:seed --class=ClienteAccesosMenubarSeeder` o asígnalos desde
Administración → Menubar.

La migración `2026_11_29_000000_add_cliente_solicitudes_menubar_shortcut` instala
solo «Solicitudes del cliente» en Ver información, Editar y Expediente. No vuelve a
añadir pantallas que un administrador haya retirado de los accesos anteriores.

El ajuste es idempotente: reutiliza una entrada configurada de tipo `route:name`
con destino `solicitudes.create` o `clientes.expediente.show` y vinculada al módulo
Clientes. Las rutas usan el cliente actual aunque la entrada no tenga parámetros.
Los enlaces estáticos personalizados no se interpretan ni se reescriben.

La reversión de esta migración no elimina menús: se conserva cualquier
personalización posterior. Si se necesita revertir su ubicación, puede editarse
desde Administración → Menubar.

## Guion de comprobación

1. Abre un cliente de tu sucursal. Comprueba que los dos accesos están en la tira
   superior y no se repiten como botones junto al título.
2. Abre su expediente desde la tira; comprueba el nombre del cliente.
3. Regresa y abre Nueva solicitud; comprueba que el cliente está precargado.
4. Repite desde Editar cliente.
5. Con lectura de clientes pero sin creación de solicitudes, confirma que puedes
   abrir el expediente pero no aparece Nueva solicitud.
6. Con otra sucursal seleccionada, confirma que Nueva solicitud desaparece y que
   abrir manualmente su URL devuelve acceso denegado. También aplica a Super Admin.

### Solicitudes del cliente

7. Crea dos clientes con el mismo nombre completo en tu sucursal; al primero dale
   más de diez solicitudes y al segundo pocas. Abre «Solicitudes del cliente» desde
   cada uno: el título indica el número de cliente y solo aparecen sus solicitudes.
8. Con 10 por página, avanza de página, cambia estado y orden, y busca por nombre:
   la ruta conserva `/clientes/{ID}/solicitudes` y el otro homónimo no aparece.
9. Abre un cliente sin solicitudes: la bandeja indica que ese cliente no tiene
   solicitudes con esos filtros.
10. Con un perfil sin lectura de solicitudes, el acceso no aparece y la URL directa
    devuelve acceso denegado.
11. Con solicitudes del cliente en otra sucursal, la sucursal activa solo muestra las
    propias; «Consulta institucional» muestra todas o la sucursal elegida.
12. Recorre la tira con Tab y abre el acceso con Enter; repite en un ancho de móvil
    con el menú contraído.

Esta corrección no implementa formalización, firma ni movimientos monetarios.
