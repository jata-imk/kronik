<?php

namespace App\Services\Communications;

use App\Enums\CommunicationConsentPurpose;
use App\Enums\CommunicationEventType;
use App\Models\Cliente;
use App\Models\CommunicationEvent;
use App\Models\CommunicationRule;
use App\Models\Credito;
use App\Models\CreditoPago;
use App\Services\Credito\CapturaHistoricaService;
use App\Services\Credito\LecturaCreditoService;
use App\Services\Credito\ProyectorLecturaCredito;
use App\Services\FechaEmpresa;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Fuente única de verdad para eventos de comunicación, sus finalidades de consentimiento,
 * variables permitidas por evento (uniformes en todos los canales), resolución de datos
 * desde evidencia original y verificación de vigencia.
 */
final class CommunicationEventCatalog
{
    /**
     * @var array<string, array{clave: string, nombre: string, origen: string, formato: string, requerida: bool, ejemplo: string, consumo_aproximado: string}>
     */
    private const VARIABLE_DEFINITIONS = [
        'nombre' => [
            'clave' => 'nombre',
            'nombre' => 'Primer nombre',
            'origen' => 'Cliente titular',
            'formato' => 'Texto',
            'requerida' => true,
            'ejemplo' => 'María',
            'consumo_aproximado' => '~6–15 caracteres',
        ],
        'fecha_pago' => [
            'clave' => 'fecha_pago',
            'nombre' => 'Fecha del pago',
            'origen' => 'Pago registrado',
            'formato' => 'dd/mm/aaaa',
            'requerida' => true,
            'ejemplo' => '30/11/2026',
            'consumo_aproximado' => '10 caracteres',
        ],
        'fecha_vencimiento' => [
            'clave' => 'fecha_vencimiento',
            'nombre' => 'Fecha de vencimiento',
            'origen' => 'Calendario del crédito',
            'formato' => 'dd/mm/aaaa',
            'requerida' => true,
            'ejemplo' => '30/11/2026',
            'consumo_aproximado' => '10 caracteres',
        ],
        'fecha_desembolso' => [
            'clave' => 'fecha_desembolso',
            'nombre' => 'Fecha de desembolso',
            'origen' => 'Desembolso confirmado',
            'formato' => 'dd/mm/aaaa',
            'requerida' => true,
            'ejemplo' => '30/11/2026',
            'consumo_aproximado' => '10 caracteres',
        ],
        'fecha_liquidacion' => [
            'clave' => 'fecha_liquidacion',
            'nombre' => 'Fecha de liquidación',
            'origen' => 'Liquidación confirmada',
            'formato' => 'dd/mm/aaaa',
            'requerida' => true,
            'ejemplo' => '30/11/2026',
            'consumo_aproximado' => '10 caracteres',
        ],
        'folio_credito' => [
            'clave' => 'folio_credito',
            'nombre' => 'Folio del crédito',
            'origen' => 'Crédito',
            'formato' => 'Texto',
            'requerida' => true,
            'ejemplo' => 'CR-2026-0001',
            'consumo_aproximado' => '~12–16 caracteres',
        ],
        'monto' => [
            'clave' => 'monto',
            'nombre' => 'Monto de la operación',
            'origen' => 'Operación confirmada',
            'formato' => 'Moneda',
            'requerida' => true,
            'ejemplo' => '$1,500.00',
            'consumo_aproximado' => '~8–14 caracteres',
        ],
    ];

    public function __construct(
        private FechaEmpresa $fecha,
        private CapturaHistoricaService $capturaHistorica,
        private LecturaCreditoService $lecturas,
    ) {}

    /** @return array<int, CommunicationEventType> */
    public function all(): array
    {
        return CommunicationEventType::cases();
    }

    /** @return array<int, string> */
    public function values(): array
    {
        return CommunicationEventType::values();
    }

    public function find(?string $eventType): ?CommunicationEventType
    {
        return is_string($eventType) ? CommunicationEventType::tryFrom($eventType) : null;
    }

    public function purposeFor(?string $eventType): ?CommunicationConsentPurpose
    {
        return $this->find($eventType)?->purpose();
    }

    /** @return array<int, string> */
    public function eventTypesForPurpose(CommunicationConsentPurpose|string $purpose): array
    {
        $target = $purpose instanceof CommunicationConsentPurpose
            ? $purpose
            : CommunicationConsentPurpose::tryFrom($purpose);

        if ($target === null) {
            return [];
        }

        return array_values(array_map(
            static fn (CommunicationEventType $event): string => $event->value,
            array_filter(
                CommunicationEventType::cases(),
                static fn (CommunicationEventType $event): bool => $event->purpose() === $target,
            ),
        ));
    }

    public function supportsLeadDays(?string $eventType): bool
    {
        return $this->find($eventType)?->supportsLeadDays() ?? false;
    }

    /** @return array<int, string> */
    public function leadDaysEventValues(): array
    {
        return array_values(array_map(
            static fn (CommunicationEventType $event): string => $event->value,
            array_filter(
                CommunicationEventType::cases(),
                static fn (CommunicationEventType $event): bool => $event->supportsLeadDays(),
            ),
        ));
    }

    /** @return array<int, string> */
    public function allowedVariableKeys(?string $eventType, string $channel): array
    {
        $event = $this->find($eventType);
        if ($event === null) {
            return $this->allowedVariableKeysForChannel($channel);
        }

        $keys = match ($event) {
            CommunicationEventType::PaymentReceived => ['nombre', 'fecha_pago', 'folio_credito'],
            CommunicationEventType::UpcomingDue => ['nombre', 'fecha_vencimiento', 'folio_credito'],
            CommunicationEventType::CreditDisbursed => ['nombre', 'fecha_desembolso', 'folio_credito'],
            CommunicationEventType::CreditSettled => ['nombre', 'fecha_liquidacion', 'folio_credito'],
        };

        // {monto} está disponible de forma uniforme en todos los canales para eventos transaccionales.
        if ($event->isTransactional()) {
            $keys[] = 'monto';
        }

        return $keys;
    }

    /**
     * Intersección fail-closed de variables seguras comunes a todos los eventos del canal
     * cuando no se especifica un evento concreto (nunca incluye {monto} ni fechas exclusivas).
     *
     * @return array<int, string>
     */
    public function allowedVariableKeysForChannel(string $channel): array
    {
        $sets = array_map(
            fn (CommunicationEventType $event): array => $this->allowedVariableKeys($event->value, $channel),
            CommunicationEventType::cases(),
        );

        if ($sets === []) {
            return [];
        }

        return array_values(count($sets) === 1 ? $sets[0] : array_intersect(...$sets));
    }

    /**
     * Valida que el texto solo contenga marcadores permitidos para el par (evento, canal).
     * Con $strictBraces=true (plantillas globales Correo/SMS) rechaza además cualquier llave suelta o vacía.
     * Con $strictBraces=false (reglas locales WhatsApp) conserva el contrato histórico de llaves vacías `{}`
     * mientras rechaza variables no permitidas, `{monto}` y doble llave `{{...}}`.
     */
    public function assertValidPlaceholders(
        string $text,
        ?string $eventType,
        string $channel,
        string $field = 'body',
        bool $strictBraces = true,
    ): void {
        $allowedKeys = $this->allowedVariableKeys($eventType, $channel);

        if (! in_array('monto', $allowedKeys, true) && preg_match('/\{monto\}/u', $text) === 1) {
            throw ValidationException::withMessages([
                $field => 'La variable {monto} solo está disponible en eventos con operación confirmada (pago recibido, crédito desembolsado o crédito liquidado).',
            ]);
        }

        $allowedList = implode(', ', array_map(static fn (string $key): string => '{'.$key.'}', $allowedKeys));
        $invalidMessage = $allowedList !== ''
            ? "La plantilla contiene una variable no permitida para este evento y canal. Use {$allowedList}."
            : 'La plantilla contiene una variable no permitida para este evento y canal.';

        if (! $strictBraces) {
            if (preg_match('/\{\{[^{}]*\}\}/u', $text) === 1) {
                throw ValidationException::withMessages([$field => $invalidMessage]);
            }
            preg_match_all('/\{([^{}]+)\}/u', $text, $matches);
            if (array_diff($matches[1], $allowedKeys) !== []) {
                throw ValidationException::withMessages([$field => $invalidMessage]);
            }

            return;
        }

        $rest = str_replace(
            array_map(static fn (string $key): string => '{'.$key.'}', $allowedKeys),
            '',
            $text,
        );

        if (str_contains($rest, '{') || str_contains($rest, '}')) {
            throw ValidationException::withMessages([$field => $invalidMessage]);
        }
    }

    /** @return array<int, string> */
    public function allVariableKeys(): array
    {
        return array_keys(self::VARIABLE_DEFINITIONS);
    }

    /**
     * @return array<int, array{clave: string, nombre: string, origen: string, formato: string, requerida: bool, ejemplo: string, consumo_aproximado: string}>
     */
    public function allowedVariables(?string $eventType, string $channel): array
    {
        return array_values(array_map(
            static fn (string $key): array => self::VARIABLE_DEFINITIONS[$key],
            $this->allowedVariableKeys($eventType, $channel),
        ));
    }

    public function isAmountRestrictedFor(?string $eventType, string $channel): bool
    {
        $event = $this->find($eventType);

        return $event === null || ! $event->isTransactional();
    }

    /** @return array<string, string> */
    public function sampleVariables(?string $eventType = null, ?string $channel = null): array
    {
        $keys = $channel !== null
            ? $this->allowedVariableKeys($eventType, $channel)
            : $this->allVariableKeys();

        $values = [];
        foreach ($keys as $key) {
            $values[$key] = self::VARIABLE_DEFINITIONS[$key]['ejemplo'];
        }

        return $values;
    }

    /** @return array<string, string> */
    public function placeholderVariables(?string $eventType = null, ?string $channel = null): array
    {
        $keys = $channel !== null
            ? $this->allowedVariableKeys($eventType, $channel)
            : $this->allVariableKeys();

        $values = [];
        foreach ($keys as $key) {
            $values[$key] = '{'.$key.'}';
        }

        return $values;
    }

    /** @return array<string, string> */
    public function resolveVariables(CommunicationEvent $event, Cliente $client, ?Credito $credit = null): array
    {
        $credit ??= $event->credito_id ? Credito::find($event->credito_id) : null;
        $variables = [
            'nombre' => trim((string) ($client->esMoral() ? $client->datosFiscales->razon_social : $client->primer_nombre)),
            'folio_credito' => trim((string) ($credit?->folio ?? '')),
        ];

        $type = $this->find($event->event_type);
        if ($type === CommunicationEventType::PaymentReceived) {
            $pago = $event->source_pago_id
                ? CreditoPago::whereKey($event->source_pago_id)
                    ->when($credit !== null, fn ($query) => $query->where('credito_id', $credit->id))
                    ->first()
                : null;
            $variables['fecha_pago'] = $pago?->fecha_efectiva?->format('d/m/Y') ?? '';
            $variables['monto'] = $pago !== null ? '$'.number_format((float) $pago->importe, 2, '.', ',') : '';
        } elseif ($type === CommunicationEventType::UpcomingDue) {
            $variables['fecha_vencimiento'] = $event->due_date?->format('d/m/Y') ?? '';
        } elseif ($type === CommunicationEventType::CreditDisbursed) {
            $desembolso = $credit?->desembolso()->first();
            $variables['fecha_desembolso'] = $desembolso?->fecha_efectiva?->format('d/m/Y') ?? '';
            $variables['monto'] = $desembolso !== null ? '$'.number_format((float) $desembolso->importe, 2, '.', ',') : '';
        } elseif ($type === CommunicationEventType::CreditSettled) {
            $pago = $event->source_pago_id
                ? CreditoPago::whereKey($event->source_pago_id)
                    ->when($credit !== null, fn ($query) => $query->where('credito_id', $credit->id))
                    ->first()
                : null;
            $variables['fecha_liquidacion'] = $pago?->fecha_efectiva?->format('d/m/Y') ?? '';
            $variables['monto'] = $pago !== null ? '$'.number_format((float) $pago->importe, 2, '.', ',') : '';
        }

        return $variables;
    }

    public function isEventCurrent(CommunicationEvent $event, Credito $credit): bool
    {
        $type = $this->find($event->event_type);
        if ($type === null) {
            return false;
        }

        if ($type === CommunicationEventType::PaymentReceived) {
            return $event->created_at?->greaterThanOrEqualTo(now()->subHours(config('comunicaciones.payment_event_validity_hours')))
                && $this->capturaHistorica->permiteAvisosFinancieros($credit)
                && $event->source_pago_id
                && CreditoPago::whereKey($event->source_pago_id)->where('credito_id', $credit->id)->exists()
                && ! CreditoPago::where('reversa_de', $event->source_pago_id)->exists();
        }

        if ($type === CommunicationEventType::CreditDisbursed) {
            if (! $event->created_at?->greaterThanOrEqualTo(now()->subHours(config('comunicaciones.payment_event_validity_hours')))
                || ! $this->capturaHistorica->permiteAvisosFinancieros($credit)
                || $credit->estado !== 'activo') {
                return false;
            }

            $desembolso = $credit->desembolso()->first();
            if (! $desembolso || ! $desembolso->fecha_efectiva || Decimal::compare((string) $desembolso->importe, '0') <= 0) {
                return false;
            }

            if (preg_match('/\Adisbursement:(\d+)\z/', (string) $event->event_key, $matches) === 1
                && (int) $matches[1] !== (int) $desembolso->id) {
                return false;
            }

            return true;
        }

        if ($type === CommunicationEventType::CreditSettled) {
            if (! $event->created_at?->greaterThanOrEqualTo(now()->subHours(config('comunicaciones.payment_event_validity_hours')))
                || ! $this->capturaHistorica->permiteAvisosFinancieros($credit)
                || ! $event->source_pago_id) {
                return false;
            }

            $pago = CreditoPago::whereKey($event->source_pago_id)
                ->where('credito_id', $credit->id)
                ->first();
            if (! $pago || ! in_array($pago->tipo, ['pago', 'liquidacion'], true)
                || CreditoPago::where('reversa_de', $event->source_pago_id)->exists()) {
                return false;
            }

            try {
                $estado = $this->lecturas->estado($credit);
            } catch (ValidationException) {
                return false;
            }

            return ($estado->estado['estado_operativo'] ?? null) === 'liquidado'
                && $estado->ultimoPagoId === (int) $pago->id;
        }

        if ($credit->estado !== 'activo' || ! $event->due_date
            || ! $this->capturaHistorica->permiteAvisosFinancieros($credit)) {
            return false;
        }

        $today = $this->fecha->hoy()->toDateString();
        $due = $event->due_date->toDateString();
        if ($due <= $today) {
            return false;
        }

        $reading = DB::table('credito_lecturas')
            ->where('credito_id', $credit->id)
            ->where('corte', $today)
            ->where('proyector_version', ProyectorLecturaCredito::VERSION)
            ->first();

        if (! $reading || $reading->estado === 'no_disponible' || $reading->estado === 'liquidado'
            || $reading->dias_atraso === null || (int) $reading->dias_atraso !== 0) {
            return false;
        }

        return DB::table('credito_lectura_obligaciones')
            ->where('lectura_id', $reading->id)
            ->where('fecha', $due)
            ->where('naturaleza', 'programada')
            ->where('total', '>', 0)
            ->exists();
    }

    public function ruleMatchesEvent(CommunicationEvent $event, CommunicationRule $rule): bool
    {
        if (! $this->supportsLeadDays($event->event_type)) {
            return true;
        }

        return $event->due_date?->toDateString() === $this->fecha->hoy()->addDays($rule->lead_days)->toDateString();
    }

    /**
     * @param  array<int, string>  $channels
     * @return array<int, array<string, mixed>>
     */
    public function forFrontend(array $channels): array
    {
        return array_map(function (CommunicationEventType $event) use ($channels): array {
            $variablesByChannel = [];
            foreach ($channels as $channel) {
                $variablesByChannel[$channel] = $this->allowedVariables($event->value, $channel);
            }

            return [
                'value' => $event->value,
                'label' => $event->label(),
                'description' => $event->description(),
                'purpose' => $event->purpose()->value,
                'purpose_label' => $event->purpose()->label(),
                'supports_lead_days' => $event->supportsLeadDays(),
                'is_transactional' => $event->isTransactional(),
                'trigger_summary' => $event->triggerSummary(),
                'default_subject' => $event->defaultRuleSubject(),
                'default_body' => $event->defaultRuleBody(),
                'variables_by_channel' => $variablesByChannel,
            ];
        }, CommunicationEventType::cases());
    }
}
