# Experiencia unificada de Comunicaciones

Propuesta e investigación del 04/12/2026 para la [tarea de rediseño](https://app.notion.com/p/42c61db7db7f815c8184cdbad0c3bba6).
Público: operadores sin conocimientos técnicos. El objetivo es localizar un canal,
comprender qué falta y avanzar con una acción concreta, conservando PrimeVue y Kronik.

## Referencias y decisiones

Capturas públicas mediante Playwright MCP, 04/12/2026. Son referencias de patrones;
no acreditan una prueba de sus productos ni una validación con usuarios.

| Referencia | Patrón adoptado | Captura |
| --- | --- | --- |
| [respond.io: Connecting Channels](https://respond.io/help/quick-start/connecting-channels) | Elección de canal y recorrido específico de preparación. | [respond.io](../assets/comunicaciones-ux/reference-respondio.png) |
| [Front: inbox and channel settings](https://help.front.com/en/articles/2076) | Separar configuración del canal, reglas y contenido compartido. | [Front](../assets/comunicaciones-ux/reference-front.png) |
| [Notion: conexiones](https://www.notion.com/help/add-and-manage-connections-with-the-api) | Explicar preparación y permisos por separado. | [Notion](../assets/comunicaciones-ux/reference-notion.png) |
| [Vercel Geist](https://vercel.com/geist/introduction) | Jerarquía, bordes discretos y componentes consistentes. | [Geist](../assets/comunicaciones-ux/reference-geist.png) |

## Propuesta

Una entrada «Comunicaciones» y pestañas Canales, Plantillas, Reglas,
Consentimientos, Historial y Pruebas, adaptadas a lectura autorizada.
Plantillas muestra «compartidas por todos los equipos»; las demás superficies
conservan su contexto operativo. La campana continúa independiente.

Escritorio: cabecera y pestañas; lista de canales de 260 px y detalle flexible.
Móvil: lista y detalle apilados, pestañas desplazables, formularios de una columna.
El detalle reemplaza la cuadrícula 2×2 y el aviso amarillo redundante por un
**Stepper** de cuatro etapas ordenadas (**Conexión**, **Aprobación**,
**Activación** y **Envíos**), horizontal en escritorio y vertical desplegable en
móvil siguiendo el patrón de `SolicitudRecorrido.vue`, con una sola acción clara
para el paso actual. Todos los textos visibles usan lenguaje no técnico, sin
mencionar nombres de roles ni jerga de entorno.

Los controles compartidos de PrimeVue reciben etiquetas, calendarios, búsquedas
y paginación en español mediante su configuración existente; no se cambia el tema
ni se instala otra biblioteca.

Se reutilizan Inter, Aura/Kronik y sus tokens semánticos. Referencia inicial:
superficie blanca #ffffff, fondo #f8fafc, texto #334155, primario #047857,
primario oscuro #34d399 y advertencia semántica del tema. Los tokens conservan
las preferencias de apariencia; estos valores no se fijan sobre el configurador.
Títulos 24/20 px, cuerpo 14/16 px, ayuda 12 px; alineación izquierda.

El rasgo central es el estado explicado y su siguiente paso. Consulta primero;
editar, guardar, habilitar, activar reglas y probar son acciones explícitas.
Los detalles técnicos se despliegan cuando hacen falta. Las animaciones se
limitan a las interacciones de los componentes existentes.

## Validación y límites

Primera propuesta capturada antes de extender Reglas, Consentimientos, Historial
y Pruebas: [escritorio](../assets/comunicaciones-ux/propuesta-desktop.png),
[móvil](../assets/comunicaciones-ux/propuesta-mobile.png),
[escritorio oscuro](../assets/comunicaciones-ux/propuesta-desktop-dark.png) y
[móvil oscuro](../assets/comunicaciones-ux/propuesta-mobile-dark.png).
La crítica de esa propuesta llevó a plegar la configuración consultable para
priorizar estado y siguiente paso. La revisión posterior con nombres accesibles
detectó que Select necesitaba etiquetas ARIA explícitas; se corrigieron y se
conservaron los E2E con búsquedas por rol y nombre.

La propuesta se captura en escritorio/móvil y claro/oscuro antes de extender
el resto de la implementación. El pulido UX posterior del Stepper de Canales se
verifica con capturas sintéticas:
[escritorio claro](../assets/comunicaciones-ux/stepper-sms-desktop.png),
[escritorio oscuro](../assets/comunicaciones-ux/stepper-sms-desktop-dark.png),
[móvil claro](../assets/comunicaciones-ux/stepper-sms-mobile.png) y
[móvil oscuro](../assets/comunicaciones-ux/stepper-sms-mobile-dark.png). La
evidencia final y los resultados pertenecen al commit registrado en la
[Agent Note](../agent-notes/comunicaciones-notificaciones.md).

José realizará la prueba de uso tras la entrega. No se acredita esa validación
con las pruebas automáticas. No se incorporan envío de prueba SMS, Integraciones,
secretos nuevos, activación de tráfico ni despliegue.
