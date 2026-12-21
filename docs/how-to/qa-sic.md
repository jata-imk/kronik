# Probar Círculo de Crédito en simulación

## Preparar QA

1. Respaldar base y archivos privados. Aplicar migraciones con `php artisan migrate`.
   No usar `migrate:fresh` en una instalación existente.
2. Configurar `APP_ENV=qa` (o `APP_ENV=local`), host
   `https://services.circulodecredito.com.mx` y API key sandbox autorizada en `.env`
   (sandbox es obligatorio y los flujos QA permanecen bloqueados en `production`, ver [ADR 0057](../explanation/adr-0057-estandarizacion-entornos-app-env.md)).
3. Si PHP carece de autoridades confiables, configurar `SIC_CA_BUNDLE` con un
   archivo confiable. Nunca desactivar verificación TLS.
4. Limpiar/reconstruir configuración y reiniciar workers. Mantener worker y
   scheduler activos. Asignar permisos a operadores: la migración no concede
   conciliación automáticamente a todos los roles.

## Modalidad por escenarios

Con `APP_ENV=qa` o `APP_ENV=local`, los escenarios QA (catálogo oficial CDC sandbox y simulaciones internas) y su aceptación en aprobación QA quedan activos automáticamente sin banderas adicionales. Elegir servicio y escenario; el positivo viene preseleccionado. Los casos internos se identifican y no consultan CDC. Véase [contrato y catálogo](../reference/sic-escenarios-qa.md).

La guía siguiente describe la modalidad anterior con datos del cliente, aplicable cuando escenarios está desactivado.

## Consultar y revisar

1. Cliente sintético de la sucursal actual con nombre, nacimiento y domicilio
   mexicano completos, incluidos municipio y colonia. FICO v2 y RC + FICO requieren
   además ciudad en el [catálogo postal](../reference/sic-estado-integracion.md#acceso-y-evidencia).
   Consentimiento vigente y
   evidencia privada en expediente.
2. **Consultas SIC → nueva consulta**: servicio, consentimiento y revisión vigente
   si será evidencia de originación. Confirmar sandbox. Desde el frente SIC del
   [recorrido de la solicitud](../reference/originacion-solicitudes.md#recorrido-de-la-solicitud-entrega-5)
   la revisión vigente llega preseleccionada; sin consentimiento vigente, el
   enlace abre la pestaña de consentimientos del expediente con regreso a la solicitud.
3. Revisar estado, procedencia, fecha, servicio, modelo, score y razones. Cuando el
   modelo corresponde a FICO Score (escala documentada 300–850), se muestra el
   medidor semicircular sin bandas automáticas de riesgo; si existen varios modelos,
   el selector alterna el contenido del bloque. Los modelos sin escala pública
   documentada (como Fintech o históricos heredados) presentan el valor y el modelo
   sin medidor. Comprobar que ausencia de score, bloqueo (`E2`) e incertidumbre se
   muestran diferenciados y sin medidor.
4. En reportes con secciones (como RC + FICO), usar las tarjetas de **Cuentas de
   crédito**, **Domicilios reportados** y **Consultas reportadas** para abrir el
   detalle almacenado con paginación y filtro por moneda, comprobando que
   «Volver al resumen» recupera posición y foco sin repetir consultas al proveedor.
   Verificar la distinción entre sección no informada, cero registros y saldo cero,
   además de los saldos agregados por moneda y tablas alternativas de cada gráfica.
   Desde una solicitud con SIC válido, confirmar la navegación al resultado exacto y
   el enlace de regreso al checklist.
5. Un intento incierto no se reenvía. Revisar con proveedor y conciliar con permiso,
   referencia y motivo; después se puede preparar una consulta nueva.

Una respuesta «No se encontró a la persona» del sandbox no fabrica un score ni
acredita por sí sola una política que lo exige. Para documentar un resultado
positivo de simulación, usar un caso sintético publicado por el proveedor y
mantener su identidad, consentimiento y revisión vinculados; no sustituir solo
el cuerpo enviado ni reutilizar evidencia de otra persona.

Conectividad con casos sintéticos oficiales, sin crear evidencia de aprobación:

```powershell
php artisan sic:probar-sandbox fico_score_v2 --confirmar-qa
php artisan sic:probar-sandbox fintech --confirmar-qa
php artisan sic:probar-sandbox rc_fico_score --confirmar-qa
```

Las tres pruebas explícitas del 10/10/2026 devolvieron HTTP 200. Los comandos no
imprimen respuesta/key; las pruebas automatizadas usan fakes.

## Cifrar histórico

Con respaldo recuperable y en mantenimiento:

```powershell
php artisan sic:cifrar-historico --dry-run
php artisan sic:cifrar-historico
php artisan sic:cifrar-historico --retirar-texto-plano
```

El último paso verifica lectura cifrada, hash y equivalencia antes de retirar
JSON plano. Conserva registros/IDs. No consulta al proveedor ni acredita
históricos para aprobación. Conservar de forma segura la clave Laravel y respaldo.

Capturas **demostrativas aisladas**:
[escritorio](../assets/sic-qa-reporte-desktop.png),
[móvil](../assets/sic-qa-reporte-mobile.png),
[tema oscuro](../assets/sic-qa-reporte-dark.png).

Capturas **sintéticas aisladas de Entrega 8 (resumen y detalle SIC)**:
[resumen 1440 claro](../assets/sic-resumen-detalle/sic-resumen-1440-claro.png),
[resumen 1440 oscuro](../assets/sic-resumen-detalle/sic-resumen-1440-oscuro.png),
[cuentas paginadas 1440](../assets/sic-resumen-detalle/sic-cuentas-detalle-1440-claro.png),
[resumen 390 claro](../assets/sic-resumen-detalle/sic-resumen-390-claro.png),
[resumen 390 oscuro](../assets/sic-resumen-detalle/sic-resumen-390-oscuro.png),
[cuentas 390 oscuro](../assets/sic-resumen-detalle/sic-cuentas-390-oscuro.png),
[bloqueado E2](../assets/sic-resumen-detalle/sic-bloqueado-1440-claro.png),
[incierto](../assets/sic-resumen-detalle/sic-incierta-1440-claro.png),
[histórico escala desconocida](../assets/sic-resumen-detalle/sic-historico-desconocido-1440-claro.png),
[sin score 390](../assets/sic-resumen-detalle/sic-sin-score-390-claro.png).

## RCC PM v2

Confirmar entorno local o QA y respaldo antes de migrar. Aplicar la migración aditiva de firmantes mediante `php artisan migrate`, actualizar el catálogo con `php artisan db:seed --class=SicsSeeder`, reconstruir configuración y reiniciar workers. Sin variables nuevas. Para una única petición sintética autorizada ejecutar `php artisan sic:probar-sandbox rcc_pm_v2 --confirmar-qa`. Verificar estado HTTP, clasificación y secciones. No registrar cuerpos ni credenciales. Ante fallo comprobar CA, conectividad y asociación del producto antes de decidir otro envío.
