# Entrega 7 · Tema oscuro del expediente

## Referencias

- [Especificación y seguimiento en Notion](https://app.notion.com/p/42761db7db7f81c1b765f3088a1bd990).
- Rama `fix/expediente-tema-oscuro`, base remota `4799650`, implementación `49bb602`.
- Worktree local `../crysis-entrega-7`. [PR #106](https://github.com/jata-imk/kronik/pull/106).

## Estado al 29 de noviembre de 2026

Implementación local de Perfil económico, Documentos, Consentimientos SIC y diálogos de carga y revisión.
[Referencia del expediente](../reference/expediente-clientes.md) · [Revisión de auditoría](../reference/auditoria-eventos.md#acciones-sin-evento-adicional).

Integrada mediante la PR #106 en `4c6b0c7`. Despliegue y validación en QA pendientes. La entrega es de presentación y usa el esquema y la configuración vigentes.

## Evidencia local

- `npm run build` y `npm run test:unit -- resources/js/Pages/Clientes/ExpedienteNavigation.test.js` completados. Vitest pasó 3 pruebas.
- `php artisan test --filter 'Cliente(Expediente|Documento|ConsentimientoSic)|Solicitud(ChecklistDocumental|Recorrido)|AuditDomainCoverage'` pasó 56 pruebas y 1177 aserciones.
- Playwright Chromium pasó 4 pruebas de clientes y flujos documentales, 1 del checklist documental y 6 del recorrido. Se usaron bases SQLite aisladas. El servidor E2E usa `variables_order=EGPCS` para que el servidor PHP leyera la ruta aislada de los archivos.
- Exploración con Playwright MCP a 768 px en oscuro. Se comprobó la sección Documentos activa, la apertura de carga por teclado y el ancho de la página.
- La prueba visual pasó los seis pares de tema y ancho con la paleta predeterminada. Se midieron contraste de texto y foco, se comprobó el estado de los controles deshabilitados y el ajuste horizontal, y se abrió la imagen exacta en el visor. Escape cerró el visor y Enter en «Volver a la solicitud» enfocó el checklist del mismo folio.
- Se inspeccionaron 33 capturas sintéticas. La matriz completa quedó en `test-results-expediente-merge/` dentro del worktree.

```powershell
$env:E2E_RECORRIDO_SOLICITUD = "true"
node tests/E2E/run.js expediente-tema.spec.js --output=test-results-expediente-merge --reporter=list
```

| Ancho | Claro | Oscuro |
| --- | --- | --- |
| 390 px | [Perfil](../assets/expediente-tema-oscuro/perfil-390-claro.png) | [Documentos](../assets/expediente-tema-oscuro/documentos-390-oscuro.png) |
| 768 px | [Consentimientos](../assets/expediente-tema-oscuro/consentimientos-768-claro.png) | [Carga y tipo deshabilitado](../assets/expediente-tema-oscuro/carga-768-oscuro.png) |
| 1440 px | [Revisión](../assets/expediente-tema-oscuro/revision-1440-claro.png) | [Documentos](../assets/expediente-tema-oscuro/documentos-1440-oscuro.png) |

[Visor seguro del recorrido a 390 px en oscuro](../assets/expediente-tema-oscuro/visor-recorrido-390-oscuro.png).

## Revisión de la PR

El primer `/review medium` comparó `cc970e9` con `4799650` y encontró
tres regresiones. El motivo de rechazo ahora usa el texto de la superficie en
Lara y Nora. El anillo de foco sigue visible con Lara, incluido el enlace de
regreso a la solicitud. Playwright crea un caso exclusivo por intento mediante un
seeder protegido de E2E, lo que permite ejecutar la matriz junto al recorrido.

El segundo `/review medium` revisó `149e22e` contra la misma base. Se
reforzó el contraste de las etiquetas con Lara y Nora y de los metadatos con el\nfondo Soho. También se validó la conexión
SQLite resuelta antes de sembrar y se añadió la prueba del expediente al paso
de CI del recorrido. La prueba espera a que el diálogo de revisión coloque el
foco antes de moverlo por teclado.

El tercer `/review medium` pidió aislar el almacenamiento de la solicitud y
mantener legible el icono de garantías. El entorno del recorrido ahora
reserva archivos y sesiones junto a su SQLite dedicada. El icono de garantías
usa el color de texto de la tarjeta.

La revisión de `12f1473` reprodujo una carrera al activar «Guardar archivo»
antes de que PrimeVue colocara el foco inicial. Las pruebas esperan ese
foco en carga y revisión antes de interactuar con el diálogo.

La revisión final `/review medium` evaluó `e0bffc6` contra `4799650` y
cerró sin hallazgos pendientes. La prueba visual pasó dos ejecuciones seguidas
sobre la misma base E2E, con una solicitud nueva en cada ejecución.
[CI de la PR](https://github.com/jata-imk/kronik/actions/runs/46339763025)
completó backend en MariaDB, frontend y Playwright, incluido el expediente
junto al recorrido. La repetición local de la suite completa en Windows
pasó 1062 pruebas y dejó tres fallos en ResetDevelopmentDataMinimalTest.

## Estabilidad del E2E (2026-11-30)

Entre el 29 y el 30 de noviembre, `expediente-tema.spec.js` falló de forma
intermitente en CI en `selectAppearance`: el panel de apariencia seguía visible
(ejecuciones 46338692812, 46342442120, 46434024535 y 46439048827). La causa es que
PrimeVue StyleClass ignora el clic de cierre mientras dura la animación de entrada
(`animate-scalein`) y además retira el cierre por clic exterior. En un runner lento,
la prueba cerraba antes de que terminara la animación. El helper ahora espera a que
terminen las animaciones antes de cada clic. Se aplicó la misma espera al panel de
`tablero.spec.js`. En local, `expediente-tema.spec.js` pasó 1/1 y `tablero.spec.js` 2/2.
El comportamiento del producto no cambia.

## Siguiente paso

Después del despliegue, repetir en QA la matriz visual y el regreso de la evidencia al folio. Registrar en esta nota y en Notion el entorno y el resultado observado.
