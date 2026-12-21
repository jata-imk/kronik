# Desplegar y verificar originación PF y PM en la VPS de QA

Solo el operador de la VPS ejecuta estos pasos. Usar una ventana controlada, datos sintéticos y el árbol de la aplicación QA. Anotar fecha, SHA inicial y final, entorno, versión de PHP y responsable. Guardar respaldo recuperable de base, almacenamiento privado, configuración y claves. Conservar los originales privados si se necesita restaurar. No pegar secretos ni respuestas SIC en el informe.

## 1. Identificar el corte

```bash
git status --short --branch
git rev-parse HEAD
git fetch origin feat/comunicaciones-notificaciones
git log --first-parent --oneline HEAD..origin/feat/comunicaciones-notificaciones
php -v
node -v
php artisan about --only=environment
php artisan migrate:status
```

Continuar solo sobre la rama correcta, con árbol limpio y el corte previsto ya integrado y probado. Verificar por separado que el destino de la conexión y los discos corresponden a QA. Comprobar si la identidad institucional ya está conciliada. Para una instalación antigua seguir [la secuencia de migración de identidad](migrar-identidad-clientes.md). No repetir el relleno para siete identidades ya conciliadas.

## 2. Actualizar y comprobar requisitos

Detener entradas de trabajo y drenar los workers mediante el gestor de procesos instalado. Conservar el valor de APP_KEY. Confirmar `APP_ENV=qa`, `APP_DEBUG=false`, `COMMUNICATIONS_SEND_ENABLED=false`, almacenamiento privado y auditoría habilitada en la misma conexión. Conservar `CLIENTES_IDENTIDAD_ESCRITURA_HABILITADA=true` únicamente tras la conciliación. Mantener el renderizador y Chrome de la [instalación en la VPS](desplegar-vps-nuevo.md). No activar un proveedor productivo.

```bash
php artisan down
git pull --ff-only origin feat/comunicaciones-notificaciones
git rev-parse HEAD
composer install --no-dev --optimize-autoloader
npm ci
npm run build
./node_modules/.bin/puppeteer browsers list
php artisan config:clear
php artisan route:clear
php artisan migrate:status
php artisan migrate --pretend
```

Verificar que el usuario del worker tenga acceso a Chrome, mediante la instalación de Puppeteer o la ruta configurada en `DOCUMENTOS_CHROME_PATH`. Contrastar las migraciones con el código. La simulación puede omitir resultados de consultas, como se explica en [Comunicaciones](preparar-comunicaciones-vps.md). Para el incremento 14 se espera `2026_12_21_180000_configurar_expedientes`. La migración es aditiva y deja sin rellenar fechas desconocidas. No ejecutar reinicios de desarrollo, seeders E2E ni migraciones destructivas.

## 3. Aplicar los cambios pendientes

```bash
php artisan migrate --force
php artisan migrate:status
```

Si faltan las altas de permisos, menú de cotizaciones y servicios de los incrementos 08, 11 o 13, ejecutar los seeders correspondientes en este orden. El 14 aislado no requiere seeder ni nuevas variables.

```bash
php artisan db:seed --class=ModulesAndPermissionsSeeder --force
php artisan db:seed --class=MenubarItemsSeeder --force
php artisan db:seed --class=SicsSeeder --force
```

Verificar permisos del equipo para originación, ofertas, clientes, configuración de empresa, documentos, cumplimiento y cartera. Comprobar las plantillas vigentes y los servicios de simulación. Si fallan migraciones o catálogos, detener la apertura, conservar diagnósticos y recuperar el respaldo coherente cuando corresponda. La migración 14 protege evidencia registrada de un retroceso de esquema.

## 4. Cachés, cola y ejecución periódica

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan route:list --name=admin.configuracion-empresa.expediente
php artisan route:list --name=solicitudes.participantes.confirmar
php artisan about --only=environment,drivers
php artisan queue:restart
php artisan queue:failed
php artisan schedule:list
crontab -l
php artisan up
```

Reanudar el gestor de procesos y comprobar que los workers asíncronos arrancaron con el nuevo código. Si la instalación usa cola asíncrona sin worker activo, para una prueba en primer plano con la cola predeterminada y trabajos QA controlados se puede ejecutar `php artisan queue:work --stop-when-empty`. Confirmar que la cotización genera su PDF original y que el contrato sale de la cola. Revisar después `php artisan queue:failed`. Con conexión síncrona comprobar el resultado en la propia petición.

Comprobar el cron o temporizador real y sus ejecuciones. Para obtener la línea del cron desde el directorio de la aplicación ejecutar `printf '* * * * * cd "%s" && %s artisan schedule:run >> /dev/null 2>&1\n' "$PWD" "$(command -v php)"`. No duplicar una entrada existente. El comando `php artisan schedule:run` ejecuta tareas vencidas y puede despachar comunicaciones si estuvieran habilitadas. Revisar el aislamiento antes de usarlo. Confirmar actividad real en dos intervalos y comprobar las lecturas diarias. Productos y proyecciones se programan cada cinco minutos. Los avisos del expediente se calculan al consultar y no necesitan worker ni cron adicionales.

## 5. Validar y registrar

Realizar [los tres recorridos de presentación](presentar-originacion-pf-pm.md). Probar también un lector y otra sucursal mediante enlaces directos. Registrar por caso folios sintéticos, ID de crédito, versión de política y expediente, resultado de firma, importe de la primera cuota, saldos previos y posteriores, fecha local de operación y origen de la evidencia SIC. Omitir nombres reales y archivos.

Tras el pago y reverso de cada crédito de prueba, verificar el identificador interno y ejecutar en QA. Reconstruir escribe lecturas derivadas y auditoría. Conservar el diagnóstico inicial y detener la comprobación si hay discrepancias.

```bash
read -r -p 'ID numérico del crédito sintético: ' credito
if [[ "$credito" =~ ^[1-9][0-9]*$ ]]; then
    php artisan creditos:proyectar --credito="$credito" --diagnosticar &&
    php artisan creditos:proyectar --credito="$credito" --reconstruir &&
    php artisan creditos:proyectar --credito="$credito" --diagnosticar
fi
```

Volver a abrir calendario, cartera y movimientos. Los importes deben coincidir con la evidencia original. Una lectura incompleta requiere diagnóstico. Registrar por separado despliegue, QA manual del operador, simulación interna y cualquier interacción autorizada con sandbox.
