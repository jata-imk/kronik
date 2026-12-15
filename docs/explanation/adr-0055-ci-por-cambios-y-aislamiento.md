# ADR 0055: CI por tipo de cambio, E2E híbrido fail-safe y particiones aisladas

- Fecha: 2026-12-02 (actualizado 2026-12-05).
- Estado: aceptado; implementación/mediciones en la [Agent Note](../agent-notes/optimizacion-ci.md).
- Amplía [ADR 0002: GitHub Actions](adr-0002-ci-github-actions.md).

## Contexto

Un job secuencial ejecuta todas las pruebas incluso para documentación o cambios
acotados a un único módulo (15–19 minutos). La base actual difiere de la
referencia histórica de Notion; cada comparación necesita SHA, intento, runner y
cobertura. Los fixtures E2E cambian configuración, archivos y relojes;
paralelizar workers sobre ellos alteraría el comportamiento probado. Pest
también tiene evidencias con rutas compartidas y pruebas de migración.

Además, correr los 22 specs E2E ante cada ajuste menor dentro de un solo módulo
aumenta el consumo de minutos de runner y expone la PR a fallos intermitentes
de módulos no tocados.

## Decisión

Clasificación común en `.github/scripts/changes.mjs` para CI y pre-push, con
fallo conservador. Conservar `test` como check final que valida todas sus
dependencias y la coherencia de la clasificación, sin `paths-ignore`.

- **Build único con dependencias PHP y Node:** `build` instala Composer y npm
  (necesarios para resolver `vendor/tightenco/ziggy` y las rutas de Tailwind),
  genera `public/build` una sola vez y verifica su SHA en cada consumidor.
- **Jobs paralelos e independientes:** Vitest en runner propio; Pest dividido en
  dos particiones disjuntas secuenciales con PHP 8.3 y MariaDB 11 propios (sin
  `--parallel` interno); cinco concurrencias MariaDB en su propio runner con
  `php artisan migrate --force` previo; preflight PDF real en paralelo con E2E;
  y matriz E2E de hasta seis particiones con caché del binario Chromium de
  Playwright y sus dependencias de sistema instaladas en cada runner.
- **E2E híbrido fail-safe:**
  - Documentación y Markdown: solo contratos, cobertura documental y enlaces
    afectados (`e2e_mode=none`, `<2 min`).
  - PR acotadas a uno o varios módulos explícitamente mapeados en `changes.mjs`
    (o a un spec E2E habitual concreto): ejecuta únicamente los escenarios y
    particiones afectadas (`e2e_mode=selective`, típicamente 1–2 runners).
  - Cualquier archivo compartido/transversal (`app.js`, `Layouts/` generales,
    `Utils/`, `css/`, `routes/`, `config/`, `database/`, modelos centrales
    compartidos, `tests/E2E/support/*`, `.github/`, dependencias o cualquier ruta
    no mapeada) o cualquier `push` a rama base (`main`, `devjatejero`,
    `feat/comunicaciones-notificaciones`): cae automáticamente a los 22 specs
    habituales en 6 particiones paralelas (`e2e_mode=habitual`).
  - Etiqueta `ci:completo`: ejecuta todas las comprobaciones y los 44 specs E2E
    en 6 particiones (`e2e_mode=full`).
- **Aislamiento y reintentos:** cada escenario mantiene BD SQLite, storage,
  reloj, fixtures y servidor propios. Cancelar ejecuciones superadas por PR/ref
  (`cancel-in-progress: true`) y conservar `fail-fast: false` para diagnósticos.
  Conservar reejecución manual sin exigir commit nuevo por cada fallo; registrar
  el primer fallo y corregir sus causas demostradas.

## Consecuencias

El tiempo de reloj baja drásticamente tanto en cambios documentales (`<2 min`)
como en cambios de módulo (`~3–4 min`, 1–2 runners) y transversales (`≤6 min`
en 6 particiones paralelas), reduciendo consumo de runners y exposición a flakes
ajenos sin perder cobertura al tocar archivos compartidos ni al integrar en rama
base.

Los objetivos de tiempo requieren medición real por SHA en GitHub Actions; las
mediciones de `selective`, `habitual` y `full` se informan por separado. No se
modifica protección de ramas ni se acredita despliegue.

La entrega modifica infraestructura/fixtures de prueba y reglas de flujo
documental; no añade acciones de negocio, permisos ni eventos auditables de la
aplicación. Conserva las pruebas existentes de auditoría y aislamiento sin
generar actividades técnicas duplicadas.
