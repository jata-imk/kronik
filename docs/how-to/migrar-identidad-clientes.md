# Migrar y conciliar la identidad de los clientes

El operador ejecuta estos pasos primero sobre una copia aislada y representativa
con expedientes y archivos sintéticos. Usar el mismo motor de la instalación,
con una copia consistente de base y discos privados. Confirmar qué base y discos
usa la configuración efectiva. Los comandos modifican identidades y escriben
auditoría. Requieren acceso operativo a Artisan. El relleno y las escrituras
en línea deben compartir la conexión de clientes con la auditoría para
confirmar o revertir la operación completa. Si Artisan señala un problema con
`ACTIVITY_LOGGER_ENABLED` o `ACTIVITY_LOGGER_DB_CONNECTION`, corregir la
configuración efectiva antes de volver a ejecutar el comando.

1. Con el código del incremento desplegado y
   `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA=false`, confirmar el respaldo y aplicar
   `php artisan migrate`. El esquema añade tablas y un enlace opcional; el
   relleno se ejecuta mediante Artisan.
2. Mantener estable la copia durante el cotejo. Ejecutar
   `php artisan clientes:identidad-conciliar --capturar` y guardar el UUID de la
   referencia. La captura sintetiza por tabla la secuencia ordenada de claves,
   titulares, referencias y huellas de los archivos privados. Guardar la
   referencia en su almacén privado y usar la misma clave de aplicación al
   comparar. Si cambia el formato de conciliación, volver a capturar desde la
   copia original anterior al relleno. Los resultados operativos muestran
   conteos y tablas afectadas.
3. Ejecutar `php artisan clientes:identidad-rellenar`. Cada lote confirma su ID
   final después del commit. Ante una interrupción, copiar el último ID
   confirmado y el tope al comando siguiente. El rango comienza después del
   primer ID y termina incluyendo el segundo.

   ```bash
   php artisan clientes:identidad-rellenar --desde-id=100 --hasta-id=850
   ```

4. Ejecutar `php artisan clientes:identidad-conciliar --comparar=UUID` con el
   UUID del paso 2. Revisar el código de salida. Cotejar cualquier diferencia
   por clave y titular con el respaldo protegido. Un archivo apuntado que
   falta, enlace ajeno o identidad con contactos desfasados se reporta como
   incidencia. Verificar que los IDs, titulares y archivos permanezcan
   conciliados antes de activar la escritura. Registrar las diferencias
   históricas y su resolución en la entrega.
5. En el entorno autorizado, repetir la preparación con la bandera apagada.
   Activar `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA=true` y renovar el caché de
   configuración y los procesos que lo carguen. Ejecutar una pasada completa de
   relleno para cubrir altas y ediciones ocurridas durante la transición.
   Volver a conciliar con un corte estable. Si durante la convivencia hubo
   operaciones legítimas, explicar primero las diferencias del corte anterior
   y capturar una referencia actual para comprobar la pasada final.

Para revertir la activación, volver a `false` y renovar la configuración. Las
altas y ediciones siguen guardándose en el expediente. El esquema, los enlaces y
las identidades sincronizadas se conservan. Al reactivar, repetir el relleno
completo y la conciliación. La migración impide retirar las tablas si contienen
identidades. Conservar respaldo, datos y archivos juntos al recuperar un entorno.

[Contrato del expediente](../reference/expediente-clientes.md#identidad-compartida-durante-la-migración) ·
[Comandos](../reference/comandos-artisan.md#identidad-legada-de-clientes) ·
[Auditoría](../reference/auditoria-eventos.md).
