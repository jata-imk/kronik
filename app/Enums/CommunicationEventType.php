<?php

namespace App\Enums;

enum CommunicationEventType: string
{
    case PaymentReceived = 'payment_received';
    case UpcomingDue = 'upcoming_due';

    public function label(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Pago recibido',
            self::UpcomingDue => 'Próximo vencimiento',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Confirmación enviada al cliente cuando se registra un pago en su crédito.',
            self::UpcomingDue => 'Recordatorio enviado con anticipación antes de la fecha programada de pago.',
        };
    }

    public function purpose(): CommunicationConsentPurpose
    {
        return match ($this) {
            self::PaymentReceived => CommunicationConsentPurpose::Operational,
            self::UpcomingDue => CommunicationConsentPurpose::Preventive,
        };
    }

    public function supportsLeadDays(): bool
    {
        return match ($this) {
            self::PaymentReceived => false,
            self::UpcomingDue => true,
        };
    }

    public function isTransactional(): bool
    {
        return match ($this) {
            self::PaymentReceived => true,
            self::UpcomingDue => false,
        };
    }

    public function triggerSummary(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Al registrar el pago.',
            self::UpcomingDue => 'Antes del vencimiento contractual.',
        };
    }

    public function defaultRuleSubject(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Pago recibido',
            self::UpcomingDue => 'Recordatorio de vencimiento',
        };
    }

    public function defaultRuleBody(): string
    {
        return match ($this) {
            self::PaymentReceived => 'Hola {nombre}, registramos tu pago.',
            self::UpcomingDue => 'Hola {nombre}, tu próximo vencimiento es el {fecha_vencimiento}.',
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $event): string => $event->value, self::cases());
    }
}
