<?php

namespace App\Enums;

enum CommunicationEventType: string
{
    case PaymentReceived = 'payment_received';
    case UpcomingDue = 'upcoming_due';
    case CreditDisbursed = 'credit_disbursed';
    case CreditSettled = 'credit_settled';

    public function label(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Pago recibido',
            self::UpcomingDue => 'Próximo vencimiento',
            self::CreditDisbursed => 'Crédito desembolsado',
            self::CreditSettled => 'Crédito liquidado',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Confirmación enviada al cliente cuando se registra un pago en su crédito.',
            self::UpcomingDue => 'Recordatorio enviado con anticipación antes de la fecha programada de pago.',
            self::CreditDisbursed => 'Confirmación enviada al cliente cuando se confirma el desembolso de su crédito.',
            self::CreditSettled => 'Confirmación enviada al cliente cuando su crédito queda liquidado y cerrado.',
        };
    }

    public function purpose(): CommunicationConsentPurpose
    {
        return match ($this) {
            self::PaymentReceived, self::CreditDisbursed, self::CreditSettled => CommunicationConsentPurpose::Operational,
            self::UpcomingDue => CommunicationConsentPurpose::Preventive,
        };
    }

    public function supportsLeadDays(): bool
    {
        return match ($this) {
            self::UpcomingDue => true,
            self::PaymentReceived, self::CreditDisbursed, self::CreditSettled => false,
        };
    }

    public function isTransactional(): bool
    {
        return match ($this) {
            self::PaymentReceived, self::CreditDisbursed, self::CreditSettled => true,
            self::UpcomingDue => false,
        };
    }

    public function triggerSummary(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Al registrar el pago.',
            self::UpcomingDue => 'Antes del vencimiento contractual.',
            self::CreditDisbursed => 'Al confirmar el desembolso.',
            self::CreditSettled => 'Al confirmar la liquidación del crédito.',
        };
    }

    public function defaultRuleSubject(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Pago recibido',
            self::UpcomingDue => 'Recordatorio de vencimiento',
            self::CreditDisbursed => 'Crédito desembolsado',
            self::CreditSettled => 'Crédito liquidado',
        };
    }

    public function defaultRuleBody(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Hola {nombre}, registramos tu pago.',
            self::UpcomingDue => 'Hola {nombre}, tu próximo vencimiento es el {fecha_vencimiento}.',
            self::CreditDisbursed => 'Hola {nombre}, confirmamos el desembolso de tu crédito {folio_credito} el {fecha_desembolso}.',
            self::CreditSettled => 'Hola {nombre}, confirmamos que tu crédito {folio_credito} quedó liquidado el {fecha_liquidacion}.',
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $event): string => $event->value, self::cases());
    }
}
