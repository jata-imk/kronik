# ADR 0067 · RCC PM v2 y reutilización SIC en QA

Aceptado para QA el 21/12/2026. Complementa ADR 0022, 0043, 0054 y 0066.

## Contexto

Repetir una consulta después de cada devolución añade tiempo y puede generar costes. El producto empresarial informa cuentas y cobertura de dos fuentes en una petición. Carece de FICO y PLD Check.

## Decisión

Extender el circuito SIC y separar las políticas PF y PM. Conservar el consentimiento a nombre de la empresa y una fotografía cifrada de los poderes al registrar las firmas. La financiera determina su alcance y concurrencia. Un representante puede autorizar sin asumir una deuda personal. El operador comprueba las facultades al registrar y Kronik vuelve a comprobar la acreditación antes de enviar.

Vincular el resultado a la solicitud mediante la revisión original. Las nuevas revisiones pueden reutilizarlo con consentimiento compatible, misma identidad SIC y primer domicilio del expediente. No se añade caducidad. La evaluación y la aprobación referencian la evidencia elegida. El paquete y desembolso revalidan la aprobada. Un cambio posterior de representante no anula por sí solo la evidencia histórica.

## Consecuencias

Las consultas independientes quedan en el historial. Las simulaciones internas y los ejemplos de otras identidades se etiquetan para QA y quedan excluidos de la evolución del cliente. Ningún fallo dispara otro envío. Los consentimientos PM antiguos sin firmantes deben completarse mediante un nuevo registro. Las autorizaciones productivas y la retención contractual siguen pendientes de validación institucional.

[Contrato de integración](../reference/sic-estado-integracion.md) · [Escenarios](../reference/sic-escenarios-qa.md)
