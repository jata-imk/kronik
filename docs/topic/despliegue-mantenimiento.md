# Despliegue y mantenimiento QA

Preparación de VPS, instalación, actualización, configuración, catálogos y
reinicio de datos exclusivamente QA. El procedimiento de reset tiene controles
y recuperación de archivos independientes del despliegue habitual.

## Operación

- [Desplegar en una VPS Debian 12](../how-to/desplegar-vps-nuevo.md).
- [Migrar el `.env` de la VPS QA a `APP_ENV=qa`](../how-to/migrar-env-qa-app-env.md).
- [Migrar VPS](../how-to/migrar-vps.md).
- [Restaurar catálogos](../how-to/restaurar-catalogos.md).
- [Reiniciar datos de desarrollo o QA](../how-to/reset-datos-desarrollo.md).
- [Cargar el menú después del reinicio](../how-to/configurar-menu-contextual.md).
- [Comprobar correos tras desplegar](../how-to/probar-correos-acceso.md).

## Referencia y decisiones

- [Comandos Artisan](../reference/comandos-artisan.md).
- [Seeders](../reference/seeders.md).
- [Variables de entorno](../reference/variables-entorno.md).
- [ADR 0001: instalación por financiera](../explanation/adr-0001-configuracion-por-instalacion.md).
- [ADR 0024: reinicio integral QA](../explanation/adr-0024-reinicio-integral-qa.md).
- [ADR 0057: estandarización de entornos con `APP_ENV`](../explanation/adr-0057-estandarizacion-entornos-app-env.md).

## Seguimiento y temas relacionados

- [Nota del reinicio QA](../agent-notes/mantenimiento-reset-qa.md).
- [Empresa](empresa-sucursales.md), [correos](correos-acceso.md) y [calidad](calidad-documentacion.md).
