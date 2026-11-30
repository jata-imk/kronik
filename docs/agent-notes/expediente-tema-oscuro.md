# Entrega 7 · Tema oscuro del expediente

## Referencias

- [Especificación y seguimiento en Notion](https://app.notion.com/p/42761db7db7f81c1b765f3088a1bd990).
- Rama `fix/expediente-tema-oscuro`, base remota `4799650`, implementación `49bb602`.
- Worktree local `../crysis-entrega-7`. PR pendiente.

## Estado al 29 de noviembre de 2026

Implementación local de Perfil económico, Documentos, Consentimientos SIC y diálogos de carga y revisión.
[Referencia del expediente](../reference/expediente-clientes.md) · [Revisión de auditoría](../reference/auditoria-eventos.md#acciones-sin-evento-adicional).

Integración, despliegue y validación en QA pendientes. La entrega es de presentación y usa el esquema y la configuración vigentes.

## Evidencia local

- `npm run build` y `npm run test:unit -- resources/js/Pages/Clientes/ExpedienteNavigation.test.js` completados. Vitest pasó 3 pruebas.
- `php artisan test --filter 'Cliente(Expediente|Documento|ConsentimientoSic)|Solicitud(ChecklistDocumental|Recorrido)|AuditDomainCoverage'` pasó 56 pruebas y 1177 aserciones.
- Playwright Chromium pasó 4 pruebas de clientes y flujos documentales, 1 del checklist documental y 6 del recorrido. Se usaron bases SQLite aisladas. En Windows, el checklist usó `variables_order=EGPCS` para que el servidor PHP leyera la ruta aislada de los archivos.
- Exploración con Playwright MCP a 768 px en oscuro. Se comprobó la sección Documentos activa, la apertura de carga por teclado y el ancho de la página.
- La prueba visual pasó los seis pares de tema y ancho con la paleta predeterminada. Se midieron contraste de texto y foco, se comprobó el estado de los controles deshabilitados y el ajuste horizontal, y se abrió la imagen exacta en el visor. Escape cerró el visor y Enter en «Volver a la solicitud» enfocó el checklist del mismo folio.
- Se inspeccionaron 33 capturas sintéticas. La matriz completa quedó en `test-results-expediente-final/` dentro del worktree.

```powershell
$env:E2E_RECORRIDO_SOLICITUD = "true"
node tests/E2E/run.js expediente-tema.spec.js --output=test-results-expediente-final --reporter=list
```

| Ancho | Claro | Oscuro |
| --- | --- | --- |
| 390 px | [Perfil](../assets/expediente-tema-oscuro/perfil-390-claro.png) | [Documentos](../assets/expediente-tema-oscuro/documentos-390-oscuro.png) |
| 768 px | [Consentimientos](../assets/expediente-tema-oscuro/consentimientos-768-claro.png) | [Carga y tipo deshabilitado](../assets/expediente-tema-oscuro/carga-768-oscuro.png) |
| 1440 px | [Revisión](../assets/expediente-tema-oscuro/revision-1440-claro.png) | [Documentos](../assets/expediente-tema-oscuro/documentos-1440-oscuro.png) |

[Visor seguro del recorrido a 390 px en oscuro](../assets/expediente-tema-oscuro/visor-recorrido-390-oscuro.png).

## Siguiente paso

Tras publicar la rama, revisar el diff de la PR con `/review medium`. Después del despliegue, repetir en QA la matriz visual y el regreso de la evidencia al folio. Registrar en esta nota y en Notion el entorno y el resultado observado.
