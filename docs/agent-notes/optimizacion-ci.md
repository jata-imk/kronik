# Calidad y mantenimiento: optimización de CI

## Referencias

- Notion: [Optimizar el CI](https://app.notion.com/p/42861db7db7f81ddb367e4fe24c7f98b).
- Rama: `perf/ci-calidad-mantenimiento` desde `origin/feat/comunicaciones-notificaciones`, base `b4de52ab6206858c203a6b58ec0bacecd4164bd9`.
- PR: [#116](https://github.com/jata-imk/kronik/pull/116), borrador contra Comunicaciones.
- Contrato: [CI](../reference/ci.md).

## Estado — 02/12/2026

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
