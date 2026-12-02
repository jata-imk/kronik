# ADR 0054: CI por tipo de cambio y particiones aisladas

- Fecha: 2026-12-02.
- Estado: aceptado; implementación/mediciones en la [Agent Note](../agent-notes/optimizacion-ci.md).
- Amplía [ADR 0002: GitHub Actions](adr-0002-ci-github-actions.md).

## Contexto

Un job secuencial ejecuta todas las pruebas incluso para documentación. La base
actual difiere de la referencia histórica de Notion; cada comparación necesita
SHA, intento, runner y cobertura. Los fixtures E2E cambian configuración, archivos
y relojes; paralelizar workers sobre ellos alteraría el comportamiento probado.
Pest también tiene evidencias con rutas compartidas y pruebas de migración.

## Decisión

Clasificación común para CI y pre-push, con fallo conservador. Conservar `test`
como check final que valida todas sus dependencias, sin filtros globales de paths.
Un único build por ejecución alimenta backend y navegador. Separar Vitest, dos
particiones secuenciales de Pest en runners/MariaDB propios, cinco concurrencias
MariaDB, preflight PDF real y seis particiones E2E. Cancelar ejecuciones superadas
por PR/ref y conservar evidencias de las particiones que fallen.

No usar `Pest --parallel` dentro del runner ni clonar SQLite en esta entrega.
Conservar los 22 specs actuales por PR y habilitar 44 bajo demanda. Cada escenario
mantiene BD, almacenamiento, reloj, fixtures y servidor propios; no unir perfiles
por el hecho de que puedan arrancar con iguales flags. Las agrupaciones existentes
se conservan. Los ciclos consumibles no reintentan sobre datos ya modificados.

Conservar reejecución manual sin exigir commit nuevo por todo fallo. El resultado
aprobado posterior no borra el primer fallo. Mostrar pruebas que pasan al repetir,
sin endurecer la aprobación global mediante `failOnFlakyTests`.

## Consecuencias

Más jobs y minutos agregados pueden reducir el tiempo de reloj. Cachés y colas
influyen; informar ambos y comparar la cobertura habitual por separado de la
ampliada. Los objetivos <2 min documental/≤6 min habitual requieren medición, no
se deducen del YAML. No se modifica protección de ramas ni se acredita despliegue.

Mover lógica repetida a PHP/componente puede reducir E2E, pero requiere evidencia
de sustitución: no retirar cobertura de navegador para aparentar la mejora.
Los candidatos y contratos permanentes están en [CI](../reference/ci.md).

La entrega modifica infraestructura/fixtures de prueba; no añade acciones de
negocio, permisos ni eventos auditables de la aplicación. Conserva las pruebas
existentes de auditoría y aislamiento sin generar actividades técnicas duplicadas.
