<?php

namespace App\Enums;

enum CommunicationConsentPurpose: string
{
    case Operational = 'operational';
    case Preventive = 'preventive';
    case Security = 'security';
    case ServiceUpdates = 'service_updates';

    public function label(): string
    {
        return match ($this) {
            self::Operational => 'Avisos de operación y pagos',
            self::Preventive => 'Recordatorios de vencimiento',
            self::Security => 'Alertas de seguridad',
            self::ServiceUpdates => 'Novedades del servicio',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Operational => 'Confirmaciones de pagos y movimientos importantes de tus créditos.',
            self::Preventive => 'Avisos anticipados antes de tu próxima fecha de pago.',
            self::Security => 'Avisos importantes sobre cambios o accesos relacionados con tu cuenta.',
            self::ServiceUpdates => 'Información opcional sobre mejoras, beneficios o comunicados del servicio.',
        };
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(static fn (self $purpose): string => $purpose->value, self::cases());
    }

    /** @return array<int, array{value: string, label: string, description: string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $purpose): array => [
                'value' => $purpose->value,
                'label' => $purpose->label(),
                'description' => $purpose->description(),
            ],
            self::cases(),
        );
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        $labels = [];
        foreach (self::cases() as $purpose) {
            $labels[$purpose->value] = $purpose->label();
        }

        return $labels;
    }
}
