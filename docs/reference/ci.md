# CI

## Recorridos compartidos E2E

El preflight PDF verifica medición y generación con encabezado/pie reales. Ambas
fases comparten el presupuesto configurado del renderer (hasta 50 segundos en
total, 35 por subproceso), conservando el job de 55 segundos y su persistencia.

El helper de consola responde localmente a la geolocalización IP con México;
los recorridos de captura no dependen de disponibilidad o tiempos de ese proveedor.

Los escenarios ejecutados juntos comparten los datos aislados del seeder. Un
recorrido que añade una política debe abrir explícitamente **Crear política** o
**Nueva versión de política** y comprobar el número resultante desde la versión
vigente, sin asumir que es la primera. Los filtros duplicados por la disposición
responsive se localizan por su rol y visibilidad.
En móvil, Sucursales y Clientes muestran tarjetas: se comprueban su búsqueda
y acceso de consulta, conservando la comprobación de tablas y filtros en escritorio.

Los recorridos largos de documentos e integrantes tienen un presupuesto total
de 180 segundos; la solicitud que captura, configura política y registra dos
revisiones tiene 240. Las aserciones generales conservan 15 segundos; el inicio
de sesión permite 30 para recibir el contexto y Bullet separa la navegación
(30 segundos, DOM listo) de las acciones (15). No se omiten pasos ni se espera
la descarga de recursos opcionales para comprobar los controles de cada página.
Una espera sobre un control deshabilitado se corrige siguiendo el modo de la UI,
sin convertir consulta en edición dentro de la aplicación.

## Decision

El proyecto debe tener CI real en GitHub Actions ademas de hooks locales.

## Diferencia con Githooks

`.githooks` corre en la maquina local antes de commit o push. CI corre en GitHub al hacer push o actualizar una PR, en un entorno limpio y reproducible.

## Workflow y comprobaciones por tipo de cambio

`CI` se ejecuta en PR y pushes a `main`, `devjatejero` y
`feat/comunicaciones-notificaciones`. No hay `paths-ignore`: el check final `test`
siempre evalúa los resultados previstos. Los cambios de etiquetas también
actualizan la selección; `ci:completo` fuerza la suite ampliada y todas las
comprobaciones. El resto conserva la selección por rutas.

| Cambio | Comprobaciones |
| --- | --- |
| Documentación y Markdown | Contratos del selector/hook/check/manifiesto, cobertura documental y enlaces locales afectados (`e2e_mode=none`) |
| Spec E2E habitual aislado (`tests/E2E/<spec>.spec.js`) | Documentación, build, PDF real, guardas y solo el escenario E2E afectado (`e2e_mode=selective`) |
| Vue, JS, CSS o recursos de un módulo mapeado (en PR) | Documentación, build, Vitest, PDF real, guardas y solo los escenarios E2E de ese módulo (`e2e_mode=selective`) |
| PHP/tests de un módulo mapeado (en PR) | Documentación, build, Pest completo, concurrencias MariaDB, PDF real, guardas y solo los escenarios E2E de ese módulo (`e2e_mode=selective`) |
| Archivos compartidos/transversales, modelos centrales, rutas no mapeadas o `push` a rama base | Documentación, build, suites aplicables (o todas), PDF real, guardas y 24 specs E2E en 6 particiones (`e2e_mode=habitual`) |
| Etiqueta `ci:completo` | Todas las comprobaciones y los 44 specs E2E en 6 particiones (`e2e_mode=full`) |

El clasificador de `.github/scripts/changes.mjs` compara la PR acumulada contra su
base y los pushes contra el SHA anterior. Incluye eliminaciones y ambos lados de
renombres, sin separar nombres por espacios. Un diff irresoluble ejecuta todas
las comprobaciones habituales; no interpreta un error como ausencia de cambios.
`.env.example` es configuración. La presencia de documentación no exime de pruebas.
Cualquier ruta de código no mapeada explícitamente en `moduleScenarioRules` cae
de forma conservadora (`fail-safe`) a los 24 specs E2E habituales.

El job `test` exige éxito de clasificación, documentación y cada dependencia
seleccionada, y verifica coherencia entre `e2e_mode`, `e2e_scenarios` y
`e2e_shards`; solo permite `skipped` para jobs excluidos por rutas. Fallos,
cancelaciones, outputs ausentes y omisiones causadas por una dependencia fallida
impiden aprobar. Si GitHub cancela toda la ejecución antes de lanzar el job final,
conserva su estado cancelado: no se publica un éxito sustituto. Se conserva el
nombre anterior `test`; no se modifica la protección de ramas desde el código.

### Jobs, dependencias y cachés

- Build único con PHP 8.3 (Composer en caché para `vendor/tightenco/ziggy` y
  vistas de Tailwind) y Node 22. `public/build` se comparte dentro del mismo run y
  se comprueba su SHA antes de Pest, PDF y E2E; no se usa un build de otra
  ejecución.
- Vitest independiente. El modo `test` de Vite omite `laravel-vite-plugin` para no
  iniciar HMR. Frontend no inicia MariaDB ni ejecuta Pest.
- Pest se divide por archivos ordenados en dos particiones disjuntas. Cada una
  corre secuencialmente con PHP 8.3 y MariaDB 11 en un runner propio. No se activa
  `--parallel` dentro del runner ni se comparte `kronik_test` entre jobs.
- Las seis concurrencias corren en orden en otro job MariaDB tras ejecutar
  `php artisan migrate --force` sobre la BD aislada `kronik_test`: folios,
  auditoría, Bullet, Comunicaciones, calendario e identidad de clientes. Conservan
  procesos y barreras reales.
- El preflight PDF usa Chrome real con encabezado/pie y sandbox y corre en
  paralelo con E2E tras el build. E2E usa una matriz dinámica de 1 a 6
  particiones según `e2e_shards`, con un worker por servidor.
- Cachés de descargas npm, Composer y binarios de Playwright (`~/.cache/ms-playwright`)
  por lockfile/plataforma. `npm ci` sigue verificando el lockfile. Puppeteer no
  descarga otro navegador: PDF resuelve el Chrome instalado. Playwright instala
  sus dependencias del sistema y reutiliza el binario Chromium headless en caché.
- Una ejecución nueva cancela la superada de la misma PR/ref, sin afectar otras
  ramas. Las matrices usan `fail-fast: false` para conservar diagnósticos de
  particiones independientes cuando una falla.

### Cobertura habitual y ampliada

`tests/E2E/suites.mjs` es el manifiesto ejecutable. La suite habitual tiene 24 archivos en 17 grupos con datos aislados.

| Partición | Escenarios habituales |
| --- | --- |
| 1 | Recorrido/apariencia y calendario |
| 2 | Menubar/sidebar, cotizaciones y días de gracia |
| 3 | Bullet/productos Bullet y política de originación |
| 4 | Histórico, tablero y configuración de expedientes |
| 5 | Originación dual y RFC genéricos |
| 6 | Notificaciones/comunicaciones/editor/versiones, checklist, resumen SIC, solicitudes del cliente y quitar pantalla |

Una partición reutiliza dependencias y build, pero cada escenario prepara una
base/servidor propios. Se mantienen únicamente los grupos de specs ya utilizados;
no se combinan relojes o fixtures adicionales ni se clonan bases sembradas.

```bash
npm run test:ci
npm run test:e2e:ci
npm run test:e2e:all
node tests/E2E/suite.mjs --suite=ci --shard=1/6
node tests/E2E/suite.mjs --suite=full --list
```

La suite `full` incluye los 46 archivos existentes, con los 24 habituales más
administración, auditoría, autenticación, clientes, consulta administrativa,
contexto de sucursal, documentos QA y plantillas, estatus de empresa, bitácora,
folios, invitaciones, portada, permisos, productos, responsive, roles, SIC QA y
seguridad, captura de solicitudes, equipos e integrantes. Cada archivo adicional
recibe base propia. SIC QA habilita exclusivamente su gateway sintético;
`sic-safety.spec.js` conserva SIC deshabilitado. No se mezclan esos perfiles.
Los contratos verifican cobertura única y unión de las seis particiones.

Para solicitar `full` en GitHub, añadir `ci:completo` a la PR; retirarla vuelve a
los 24 habituales. No se necesita una acción programada ni habilitar un workflow
nuevo en `main` para comprobar esta rama. Las duraciones de `full` se informan
separadas del objetivo de seis minutos del CI habitual.

### Evidencia y reintentos

Cada escenario conserva un directorio propio bajo `test-results-e2e/`: reporte
JSON/HTML, traza, captura/vídeo de fallos, consola, log PHP y tiempos de preparación,
arranque y ejecución. Los artefactos distinguen partición e intento y se conservan
siete días. No se sobrescriben los resultados de otro escenario. El reporte debe
contener casos ejecutados y no puede aprobar con omisiones inesperadas.

La mayoría de E2E conserva un reintento automático en CI. Los ciclos histórico,
Bullet y dual consumen sus fixtures y tienen `retries: 0`; repetirlos requiere
preparar nuevamente la base. Se permite repetir manualmente el pipeline sin un
commit nuevo. Un segundo intento aprobado no borra el defecto observado: registrar
el primer resultado y su diagnóstico. Los casos que pasan tras reintento se
muestran explícitamente; no se endurece el check con `failOnFlakyTests`.

Antecedentes: #393 perdió la selección de producto histórico durante un clic y
pasó al repetir el mismo SHA (y volvió a observarse en corridas posteriores de
otras PR). El test ahora espera la apertura estable del desplegable PrimeVue
(`aria-expanded="true"` y fin de la transición `p-connected-overlay-enter`) y
confirma el producto seleccionado y Periodicidad habilitada antes de continuar.
En #394 el navegador se detuvo al
hacer scroll nativo hasta el segundo reverso móvil y el cierre ocultó ese error;
se conserva el primer reverso por clic y el segundo por teclado, con cierre
acotado que no sustituye el error original. Ver SHA, artefactos y resultados en
la [Agent Note de optimización](../agent-notes/optimizacion-ci.md).

### Pre-push

El hook comparte clasificación y enlaces con CI, usando todas las refs recibidas
por stdin. Para refs existentes compara SHA remoto y local; para primeras
publicaciones inspecciona todos los commits aún no presentes en las refs de ese
remoto. Un rango no disponible exige la ruta completa. El checkout sin confirmar
no determina qué pruebas omitir.

| Diff publicado | Comprobaciones locales |
| --- | --- |
| Documental | Documentación y enlaces; sin build ni Pest |
| Frontend | Build y Vitest |
| Backend | Pest; construir antes si falta el manifest |
| Transversal o desconocido | Build, Vitest y Pest |

`SKIP_PRE_PUSH=1` conserva su función de escape explícito; no equivale a un CI
aprobado. El orden build → Pest permite renderizar Inertia en un worktree limpio.
No usar `[skip ci]` para acreditar la nueva ruta documental: esa ruta debe publicar
su propio check `test`.

### Qué conviene mantener en navegador

Las pruebas unitarias PHP comprueban reglas/cálculos; las de componente Vue,
interacciones y estados aislados; las Feature, rutas/permisos/transacciones; E2E,
la integración visible en navegador. No toda repetición entre capas añade valor.
Esta entrega no retira los 24 specs aprobados ni declara migraciones no realizadas.

| Candidato a consolidar | Sustitución a evaluar y límite |
| --- | --- |
| Explicación RFC en `clients.spec.js` | El recorrido específico RFC ya cubre captura/repetición/corrección; llevar el texto a componente y conservar el recorrido de negocio |
| Combinaciones de producto/periodicidad | Ampliar `Solicitudes/Form.test.js` para reglas; conservar selección real, guardado y una regresión de clic/teclado |
| Visitas generales de `administration.spec.js` | Feature para respuestas/autorización; mantener E2E de navegación y acciones que no cubran otros recorridos |
| Validaciones y numeración de folios | PHP/Feature para reglas; conservar configuración/persistencia visible y concurrencia MariaDB |
| Matrices repetidas de apariencia | Componente para estados; mantener muestras reales de móvil, tema, foco y desbordamiento |

Una reducción futura debe identificar las aserciones sustitutas y la cobertura
visual/integrada que permanece; no convertir 44 archivos en obligación por PR ni
eliminar recorridos solo para conseguir una cifra de tiempo.

## Playwright local

La regresión de RFC genéricos corre también en CI con
`npm run test:e2e -- clientes-rfc-genericos.spec.js --output=test-results-rfc`.
Su evidencia se conserva aparte de los otros recorridos E2E.

Playwright también se puede ejecutar localmente. No ejecutar el harness sobre la
BD operativa de la VPS: usa exclusivamente sus bases y fixtures aislados.

La primera vez se instala Chromium con:

```bash
npx playwright install chromium
```

Despues de construir el frontend, estan disponibles estos modos:

```bash
npm run build
npm run test:e2e
npm run test:e2e:headed
npm run test:e2e:ui
```

El lanzador prepara la base, inicia un servidor PHP temporal en
`http://127.0.0.1:8015`, ejecuta las pruebas en serie y detiene el servidor. Los
recursos externos de mapas, geocodificacion, fuentes y Twemoji se sustituyen por
respuestas deterministas; un fallo de esos proveedores no vuelve inestable la
suite ni oculta errores internos de consola.

Las expectativas esperan hasta 15 segundos por su condición observable; cada
recorrido dispone de 90 segundos salvo que declare otro límite. El recorrido dual
completo (PDF, firmas, desembolso, pagos, anticipos, liquidación y reversos) dispone
de 300 segundos; mantiene los mismos límites por condición. Estos límites
permiten completar redirecciones y recargas Inertia en desarrollo sin pausas
fijas. Una condición incorrecta sigue haciendo fallar la prueba. Revisar traza,
captura, vídeo y consola ante fallos.

### Protección de datos E2E

SQLite usa por defecto una base nueva `storage/framework/testing/kronik-e2e-<UUID>.sqlite`,
creada exclusivamente sin truncar un archivo existente. Su almacenamiento es el
hermano `<base>.files`: documentos, sesiones, caché, logs, reloj y fixtures se
resuelven desde ese almacenamiento. No se borran bases ni evidencias anteriores.
`public/hot` existente provoca un rechazo antes de preparar la base, sin eliminarlo.

El modo MySQL explícito conserva `E2E_DB_*`, exige base exacta `kronik_e2e` y no
admite perfiles que requieren SQLite nueva. La suite habitual/ampliada no hereda
una conexión del proceso llamador: prepara siempre su SQLite propia. El seeder
exige simultáneamente `APP_ENV=e2e` y `E2E_DATABASE=true`.

El puerto predeterminado es 8015, configurable con `E2E_PORT`. `E2E_BASE_URL` debe
coincidir con `http://127.0.0.1:<puerto>`. Un puerto ocupado se rechaza antes de
migraciones y no se reutiliza ni se detiene el servidor ajeno. Los procesos propios
se detienen al terminar o recibir SIGINT/SIGTERM; sus logs conservan fallos de inicio.
Los jobs independientes pueden usar el mismo número de puerto porque no comparten
runner. No lanzar dos escenarios simultáneos en el mismo puerto local.

Nunca apuntar E2E a desarrollo, VPS o producción. Las migraciones y seeders de
este harness actúan exclusivamente sobre datos descartables autorizados por sus
guardas; no son instrucciones de preparación de un entorno operativo.

## Politica

Una PR no debe considerarse lista si CI falla. Si un cambio de codigo no requiere documentacion, debe quedar justificado en la PR.

## Concurrencia de folios

En su job aislado, `php tests/Concurrency/folios.php` ejecuta ocho procesos independientes sobre la MariaDB aislada `kronik_test`; exige `APP_ENV=testing`. Comprueba 40 creaciones paralelas y otras dos con barreras que fuerzan un cruce de bloqueos de actor y numeración, con 42 folios consecutivos únicos y reservas persistidas. Después comprueba una creación directa con fechas explícitas y el folio 43, fuera de una transacción de Pest. No utilizar la base de `.env` para esta prueba.

## Concurrencia de auditoría

`php tests/Concurrency/auditoria.php` exige también `APP_ENV=testing`, driver
MySQL y base `kronik_test`. Tres procesos leen los mismos candidatos antes de
competir por los bloqueos: deben producir exactamente dos activaciones y dos
retiros, sin eventos duplicados y con una sola versión final vigente. No consulta
proveedores ni usa datos de la aplicación. Ver el
[contrato de auditoría](auditoria-eventos.md) y la evidencia del commit en su
[Agent Note](../agent-notes/auditoria-actividad.md).

## Concurrencia de identidad de clientes

`php tests/Concurrency/identidad-clientes.php` exige `APP_ENV=testing`, driver
MySQL y base aislada `kronik_test`. Coordina un alta, una edición y dos rellenos
en procesos independientes. Verifica que cada expediente conserve su propia
persona y que los contactos reflejen la edición final. [Guía de migración](../how-to/migrar-identidad-clientes.md).

## Concurrencia financiera y E2E Bullet

Después de las verificaciones anteriores, CI ejecuta
`php tests/Concurrency/bullet.php`. Exige `APP_ENV=testing`, driver MySQL,
base `kronik_test` y servidor MariaDB; falla antes de escribir si no coinciden.
Los productos, solicitudes, firmas y desembolsos se preparan mediante los
servicios reales, con PDF sintético solo en este harness financiero.

Cada política prueba ocho competencias con procesos/conexiones independientes:
desembolsos con igual/distinta idempotencia, anticipo y reverso idempotentes,
anticipo frente a liquidación, referencia única entre créditos, pagos con previa
común y reverso frente a pago. El coordinador retiene las filas mientras ambos
trabajadores alcanzan su consulta bloqueante. Se comprueban estados, rollback,
calendarios originales y actividad sin duplicación ni datos reservados.
El desembolso se audita sobre la solicitud; pagos y reversos sobre el crédito.
El harness verifica el sujeto real de cada emisor y su contexto original.
El reloj transmitido conserva el instante y el nombre IANA de la zona de testNow:
convertirlo a la zona de la aplicación, o conservar solo el offset de enero,
alteraría casts de fechas históricas y sus huellas. La fecha de nacimiento de la
fixture cae en horario de verano histórico para comprobar también ese límite.

Playwright instala Chromium para la interfaz; PDF usa el Google Chrome del
runner, resuelto con `command -v google-chrome`, y conserva su sandbox. Antes de
los recorridos, `php tests/E2E/support/pdf.php` exige `APP_ENV=testing` y renderiza
contenido sintético sin acceder a datos de dominio; un fallo conserva la causa
operativa en CI. No se habilita `--no-sandbox` ni se cambia el renderer de QA.
Los binarios descargados pueden estar restringidos por AppArmor en Ubuntu; ver
la [referencia de Chromium](https://chromium.googlesource.com/chromium/src/+/main/docs/security/apparmor-userns-restrictions.md).
Con
`E2E_BULLET_FIXTURES=true`, el runner aislado ejecuta `bullet-ciclo.spec.js` y
`productos-bullet.spec.js`. El reloj está exclusivamente en los archivos de
pruebas, con fecha controlada por escenario y guardas de base/entorno; las
sesiones del escenario usan la tabla aislada con duración suficiente para sus
saltos de fecha. No se cambia el reloj de la aplicación desplegada ni se
desactiva CSRF. La regresión dual existente se ejecuta en otra preparación,
con su configuración habitual. CI conserva artefactos de navegador siete días.
El ciclo Bullet consume borradores y no tiene reintento automático: repetirlo
requiere preparar de nuevo su base aislada. Un fallo conserva su primer punto
de error, sin intentar editar una versión que el recorrido anterior ya activó.

Guion para despliegue y validación compartida: [Bullet QA](../how-to/qa-bullet.md).

Para E2E que generan PDF puede indicarse `DOCUMENTOS_CHROME_PATH` con la ruta
del Chrome instalado; preparación y servidor conservan ese valor. No se fija
una versión ni ruta del equipo de desarrollo en el repositorio.
