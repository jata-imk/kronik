# Calidad y mantenimiento: optimización de CI

## Referencias

- Notion: [Optimizar el CI](https://app.notion.com/p/42861db7db7f81ddb367e4fe24c7f98b).
- Rama: `perf/ci-calidad-mantenimiento` desde `origin/feat/comunicaciones-notificaciones`, base `b4de52ab6206858c203a6b58ec0bacecd4164bd9`.
- PR: [#116](https://github.com/jata-imk/kronik/pull/116), borrador contra Comunicaciones.
- Contrato: [CI](../reference/ci.md).

## Estado — 05/12/2026

En progreso en el worktree independiente `output/pr-116` sobre
`perf/ci-calidad-mantenimiento`. José aprobó evolucionar el diseño hacia
**E2E híbrido fail-safe** (escenarios selectivos por módulo en PRs acotadas;
22 specs habituales en 6 particiones paralelas ante archivos compartidos,
modelos centrales, rutas no mapeadas o `push` a rama base; 44 specs con
`ci:completo`), además de reforzar la regla de revisión incremental en
`AGENTS.md` y `docs/reference/flujo-tareas-pruebas-pr.md`.

### Hallazgos corregidos respecto a `0f89b22` ([CI #46983351867](https://github.com/jata-imk/kronik/actions/runs/46983351867))

- **`build` fallido (19 s):** `resources/js/app.js` importa `../../vendor/tightenco/ziggy`
  y `tailwind.config.js` escanea `vendor/laravel/*`. Se añadió `./.github/actions/php`
  (con caché Composer) al job `build` antes de `npm run build`.
- **`concurrency` fallido (47 s):** el job aislado usaba una MariaDB vacía sin
  esquema migrado. Se añadió `php artisan migrate --force` previo a los cinco
  harness de concurrencia.
- **Ruta crítica y caché:** `e2e` corre en paralelo con `pdf` tras `build`
  (`needs: [changes, build]`), y se añadió caché de `~/.cache/ms-playwright`
  conservando `npx playwright install --with-deps chromium --only-shell`.
- **Colisión de ADR:** `adr-0054-ci-por-cambios-y-aislamiento.md` se renumeró a
  [ADR 0055](../explanation/adr-0055-ci-por-cambios-y-aislamiento.md) para no
  chocar con `adr-0054-identidad-ofertas-condiciones.md` (PR #117).
- **Flake `historico-ciclo.spec.js`:** se añadió espera explícita de apertura y
  fin de transición (`p-connected-overlay-enter`) del desplegable PrimeVue
  `<Select filter>` antes de hacer clic en `Producto y versión`, `Periodicidad`
  y `Amortización`.
- **Contratos locales:** `node --test tests/CI/*.test.mjs` — **13/13 aprobados** (incluye contrato que impide helpers globales compartidos entre archivos `*Test.php`).

### Primera ejecución paralela en GitHub Actions (`5ce083e`, [CI #47586446305](https://github.com/jata-imk/kronik/actions/runs/47586446305))

- **Tiempo de reloj total:** 4 min 47 s (`00:11:47Z` → `00:16:34Z`) sobre los 22 specs habituales en 6 particiones paralelas.
- **Jobs aprobados en el primer intento:** `changes` (11 s), `documentation` (13 s), `build` (47 s), `concurrency` (48 s), `frontend` (68 s), `pdf` (43 s), `e2e (1)` (2 m 54 s), `e2e (2)` (2 m 38 s), `e2e (3)` (2 m 55 s), `e2e (4)` (1 m 59 s, incluye `historico-ciclo.spec.js`), `e2e (5)` (2 m 01 s), `e2e (6)` (3 m 38 s).
- **Dos hallazgos descubiertos en particiones backend y corregidos en el siguiente commit:**
  1. `backend (1)` aprobó sus 643 pruebas / 43,631 aserciones en 104 s (0 fallos), pero `backend-shard.php` falló al parsear el JUnit porque Pest truncó un nombre español largo a mitad de un carácter UTF-8 (`inter\xC3`). Se sanitiza el XML con `mb_convert_encoding(..., 'UTF-8', 'UTF-8')` antes de `simplexml_load_string`.
  2. `backend (2)` tuvo 35 fallos por helpers globales declarados dentro de otros archivos `*Test.php` que cayeron en la partición 1 (`communicationReadyPayment`, `sicQaFixture`, `historicalSicQuery`). Se movieron a `tests/Support/NotificationFixtures.php` y `tests/Support/SicFixtures.php` (cargados desde `tests/Pest.php`) y se añadió contrato en `tests/CI/contracts.test.mjs` para impedir dependencias cruzadas entre `*Test.php`.

### Estado histórico — 02/12/2026

En progreso. José prioriza Calidad y mantenimiento; confirmó terminada la limpieza
de ramas. No repetir eliminaciones. El checkout original conserva cambios locales
y archivos sin seguimiento; esta entrega usa un worktree independiente.

Se conserva la cobertura de 22 specs E2E por PR. Los 44 existentes estarán
disponibles bajo demanda y se ejecutarán durante esta entrega. No se exige un
commit nuevo por cada fallo: se permiten reejecuciones manuales, manteniendo el
primer fallo y su diagnóstico. Objetivos: documentación <2 minutos y CI habitual
completo ≤6 minutos; medir la suite ampliada por separado.

## Medición inicial

Medición previa: commit documental `7ec35f800adfaf7e8a19be62f2770b4870b213b6`,
[CI #395](https://github.com/jata-imk/kronik/actions/runs/46977319034), intento 1,
aprobado. Job `test`: 934 s (15:34), desde 21:43:04Z hasta 21:58:38Z el 02/12.
Pest 226 s, build 16 s, Vitest 34 s. El workflow aún era el secuencial original.
Las duraciones finales y del runner se añadirán con sus SHA/artefactos propios.

Antecedentes comprobados en la API de GitHub:

| Ejecución / SHA | Resultado | Duración del job | Evidencia |
| --- | --- | --- | --- |
| #393 intento 1 / `eaaada004a924e00297144c2783194cac5ebedc9` | Fallo histórico | 594 s | [Primer intento](https://github.com/jata-imk/kronik/actions/runs/46908027025/attempts/1) |
| #393 intento 2 / mismo SHA | Aprobado | 1168 s | [Segundo intento](https://github.com/jata-imk/kronik/actions/runs/46908027025/attempts/2) |
| #394 / `b1b3910b5300707b3fe15d9753b83e4f801d972c` | Fallo dual; incompleto | 743 s | [CI de la base](https://github.com/jata-imk/kronik/actions/runs/46929317643) |

En #393 intento 2: Pest 318 s, build 19 s, Vitest 46 s y los quince pasos E2E
674 s. Son tiempos de pasos/jobs, sin atribuirles esperas de cola. La tarea de
Notion conserva su referencia histórica de main `48eabfd`; no representa la base
vigente de esta entrega.

## Inestabilidad observada

#393: el clic en `Bullet QA al_vencimiento` terminó sin seleccionar producto;
Periodicidad quedó deshabilitada. Log, contexto, traza, captura y fotogramas del
vídeo revisados; la traza no registra errores de consola. Repetir el mismo SHA
aprobó el histórico y el pipeline completo, sin resolver por sí solo la causa.

#394: dual alcanzó el límite de 300 s y mostró el cierre del contexto; su
reintento automático partió de datos modificados y falló antes de la aprobación.
La traza del primer intento muestra el timeout de 15 s al hacer scroll nativo
hasta el segundo reverso móvil (el navegador deja de producir fotogramas); el
cierre lo oculta hasta agotar 300 s. Captura/contexto/traza revisados y último
fotograma del vídeo inspeccionado, sin errores de consola. Se conserva el primer
reverso por clic, se comprueba el segundo por teclado y se acota el cierre para
conservar cualquier error original.
Revisar también los antecedentes de apariencia y menú ya corregidos.

## Siguiente paso

Abrir PR borrador contra Comunicaciones, medir este commit sin optimizaciones e
implementar el plan aprobado: clasificación compartida, check `test`, un build,
jobs aislados, diagnósticos y selección habitual/ampliada. Actualizar esta nota,
Notion, documentación e índices con resultados por SHA y revisión medium.

Integración, despliegue y validación VPS: no realizados. No hay migraciones
operativas ni nuevas acciones de negocio auditables en este registro documental.
