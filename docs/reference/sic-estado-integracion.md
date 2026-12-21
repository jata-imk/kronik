# Estado de la integración SIC

Actualización 21/12/2026. P7 recuperó lectura histórica y tres servicios de
simulación mediante adaptador nuevo. Los seis puntos de entrada del SDK antiguo
siguen cerrados por los motivos de [ADR 0011](../explanation/adr-0011-integracion-sic-segura.md).
Véase [ADR 0022](../explanation/adr-0022-sic-qa-evidencia.md).

## Servicios QA

| Clave | Ruta sandbox | Resumen |
| --- | --- | --- |
| `fico_score_v2` | `/sandbox/v2/ficoscore` | Score, modelo, razones y fecha. |
| `fintech` | `/sandbox/v1/fintechscore/` | Score, modelo, razones y fecha. |
| `rc_fico_score` | `/sandbox/v1/rcficoscore` | Base común y secciones presentes de cuentas, consultas, domicilios, empleos, identidad y mensajes. |
| `rcc_pm_v2` | `/sandbox/reporte-pm/v2/rcc-pm` | Reporte empresarial sin score. |

El catálogo conserva ocho APIs. Estas cuatro tienen adaptador. La respuesta
original se conserva cifrada aunque un campo no tenga gráfica. Las gráficas
separan monedas MX/US/UD, distinguen cero de dato ausente y no inventan rangos de
score ni umbrales de riesgo. La evolución compara el mismo servicio, modelo
identificado y ambiente.

Fintech usa el folio externo del escenario oficial configurado en
`sic.servicios.fintech.folio_sandbox` (inicialmente `20210304`), separado del ID
interno único de cada consulta. No requiere otra variable de entorno. Al
desplegar, reconstruir configuración y reiniciar workers para incorporar el valor.
La petición conserva los datos del cliente seleccionado; la pantalla explica que
es una simulación. Véase la [aclaración de ADR0022](../explanation/adr-0022-sic-qa-evidencia.md#aclaración-del-escenario-fintech--25102026).

El estado de transporte se interpreta por separado del valor numérico del score:
un score `404` en una consulta **Completada** no es un error HTTP404. Si el
proveedor no informa modelo, no se inventa su interpretación. La
[validación por interfaz](../agent-notes/sic-folio-fintech.md) conserva evidencia
fechada del escenario y sus límites; no acredita riesgo real ni habilitación productiva.

## Acceso y evidencia

El domicilio enviado incluye la ciudad de `codigos_postales.datos_adicionales.nombre_ciudad`.
FICO v2 y Reporte de Crédito + FICO la requieren; si falta o supera 65 caracteres,
la consulta se rechaza en español antes de conservar un intento o enviar al proveedor.
No se sustituye por el municipio o el estado. Fintech admite omitirla cuando el
catálogo no dispone de ese dato.

En la petición, los textos del domicilio se convierten a mayúsculas sin acentos,
se reemplazan los paréntesis por espacios y se compactan los espacios. Esto permite
enviar colonias como `Centro (Área 1)`; el expediente y el catálogo conservan su
nombre original. No se alteran las respuestas históricas.

- Dictamen favorable con reporte: se exige acceso al cliente y lectura del historial. Si el reporte cambia durante la captura se conserva el borrador y se solicita revisar la consulta actual.
- Historial/detalle: lectura de historial y clientes; política de acceso al cliente.
- Consulta: permiso de creación SIC, actualización del cliente, equipo/sucursal
  activos, consentimiento vigente con archivo y revisión actual si corresponde.
  La [fecha de otorgamiento](expediente-clientes.md#consentimiento-sic) conserva
  el instante enviado por el navegador aunque la aplicación use una zona distinta de UTC.
- Conciliación: permiso adicional `reconcile circulo-credito`.
- Intento: actor, equipo, sucursal, consentimiento, revisión opcional, hashes e
  idempotencia. Petición/respuesta/resultado/conciliación cifrados e inmutables.
- SIC requerido: APIs y regla sin score explícitas en política versionada; revisión,
  identidad y consentimiento vigentes. Evaluación manual y PLD siguen exigidos.
- Históricos de procedencia desconocida y datos demo no acreditan aprobación.
  QA no habilita originación productiva.

## Estados y operación

`preparada → enviando → completada/error/incierta`. Cambios de requisitos antes
del envío cancelan el intento. Un timeout/interrupción no se reintenta. El
scheduler marca envíos interrumpidos tras dos minutos. Conciliación documentada
cierra como `conciliada_sin_resultado`, sin fabricar score ni consultar de nuevo.

TLS verificado; `SIC_CA_BUNDLE` opcional configura autoridades confiables de PHP.
Guard de QA/sandbox/host/key y redirecciones rechazadas. Firma nativa P384/SHA256
probada; transporte productivo cerrado. Migración conserva respuestas existentes.
`sic:cifrar-historico` archiva y verifica; retirar texto plano requiere respaldo.
[Guía SIC QA](../how-to/qa-sic.md).

## Alcance de consulta por sucursal

Consultar el [contrato transversal de contexto y consultas](contexto-sucursal-consultas.md)
para alcance actual/institucional, paginación en servidor y conservación del
contexto histórico. La entrega transversal sigue en progreso; su
[Agent Note](../agent-notes/contexto-sucursal-transversal.md) distingue implementación,
regresión local y pendientes, sin acreditar integración ni despliegue.

## Modalidad de escenarios

El listado ofrece «Ver» en cada fila y conserva el número de consulta en su nombre
accesible. La actividad muestra nombres y distingue los pasos automáticos del
sistema de la persona que solicitó la consulta; los IDs originales se conservan.

Con la habilitación explícita, la petición usa el caso publicado elegido por intento. El expediente original se conserva; el resultado pertenece al escenario sintético. Véase [contrato de escenarios QA](sic-escenarios-qa.md), que amplía la modalidad anterior de envío con datos del cliente.

## Resumen y detalle del reporte almacenado (Entrega 8)

Al abrir `consultas-sic/{consulta}`, el servidor resuelve el ID exacto de la consulta autorizada sin sustituirla por la última y lee únicamente evidencia almacenada (sin emitir consultas nuevas al proveedor). La vista prioriza estado, procedencia, fecha de consulta, modelo y score:

- **Escalas y medidor semicircular (`SicEscalaScore`):** solo los modelos **FICO Score** con escala pública documentada por Círculo de Crédito (**300 a 850 puntos**) dibujan un medidor semicircular en Kronik. No se inventan bandas automáticas de riesgo ni umbrales de aprobación; la aprobación sigue el flujo de originación. **Fintech Score**, históricos de procedencia no verificada y modelos sin escala documentada muestran el valor numérico y el nombre del modelo sin medidor. Cuando un resultado incluye varios scores, un selector permite alternar entre ellos dentro del mismo bloque.
- **Estados diferenciados:** se presentan de forma explícita y sin medidor los estados `sin_score` (ausencia de score positivo), `bloqueado` (razón bloqueante como `E2`), `incierta` (con formulario de conciliación solo para perfiles autorizados), `conciliada_sin_resultado`, `error`, `cancelada`, en proceso y formato desconocido.
- **Tarjetas de detalle y agregados (`SicResumen`):** debajo del score se muestran tarjetas para abrir **Cuentas de crédito**, **Domicilios reportados** y **Consultas reportadas** (más secciones adicionales presentes como empleos, mensajes, identidad y declaraciones). Se distinguen **dato ausente** (`No informada`), **cero registros** (`0 registros`) y **saldo cero** (`0.00` separado de `Sin dato`). El detalle conserva saldos por moneda, filtro por moneda y paginación sobre el resultado ya cargado; «Volver al resumen» recupera posición de desplazamiento y foco en la tarjeta de origen.
- **Integración con la solicitud:** cuando una solicitud en revisión ya cuenta con evidencia SIC válida y el operador tiene `read historial-crediticio`, el recorrido enlaza al ID exacto de la consulta y conserva un enlace contextual de regreso a la solicitud (verificando que pertenezca al mismo cliente y que el actor pueda consultarla). La procedencia sintética de QA permanece visible tanto en el resumen como al abrir el detalle de una sección. Véase [la nota de entrega](../agent-notes/sic-resumen-detalle.md).

## RCC PM v2 y consultas reutilizables · Incremento 13

El catálogo incorpora rcc_pm_v2. El [contrato de simulación](https://developer.circulodecredito.com.mx/sites/default/files/swagger/1747075528/CCMX-Reporte-Credito-PM-V2_Sandbox.yaml) usa POST /sandbox/reporte-pm/v2/rcc-pm con x-api-key. Se mantienen los controles de entorno, transporte y credenciales. Se exige folio, nombre, RFC y domicilio con ciudad, colonia, municipio, estado, CP y país. El mapa de estados difiere del personal.

Para acreditar SIC empresarial basta una cuenta con importe y moneda o evidencia interpretable de pago, atraso o cierre. Cobertura parcial o ambigua con historial útil genera aviso. La ausencia explícita de cuentas y la empresa no encontrada, previa comprobación de identidad por el operador, siguen el criterio del producto. Respuestas incompletas o vacías no prueban ausencia. No se deduce riesgo, FICO o PLD. Las cadenas de historia se presentan sin interpretación hasta confirmar la codificación.

Para PF y PM se busca el último resultado completado de cada servicio compatible en la misma solicitud. La comprobación excluye cambios de ingresos, documentos, avales, importe y domicilios secundarios. Un cambio de nombre, RFC, CURP, nacimiento o domicilio usado obliga a consultar de nuevo. Un error técnico posterior permite conservar evidencia compatible con aviso. Se conservan revisión de origen y consentimiento vigente. Véase [ADR 0067](../explanation/adr-0067-rcc-pm-reutilizacion.md).
