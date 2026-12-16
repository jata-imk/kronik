<?php

namespace App\Services\Communications\Drivers;

use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;
use App\Services\Communications\EmailConfiguration;
use App\Services\Communications\EmailTransport;
use Illuminate\Validation\ValidationException;

final class EmailChannelDriver implements ChannelDriver
{
    public function __construct(
        private EmailConfiguration $configuration,
        private EmailTransport $transport,
    ) {}

    public function key(): string
    {
        return 'email';
    }

    public function provider(): string
    {
        return 'smtp';
    }

    public function label(): string
    {
        return 'Correo';
    }

    public function description(): string
    {
        return 'Avisos de pago y recordatorios por correo.';
    }

    public function icon(): string
    {
        return 'pi-envelope';
    }

    public function usesGlobalTemplates(): bool
    {
        return true;
    }

    public function supportsConnectionCheck(): bool
    {
        return false;
    }

    public function capabilities(): array
    {
        return $this->transport->capabilities();
    }

    public function serializeChannel(CommunicationChannel $channel): array
    {
        return $channel->only([
            'id',
            'channel',
            'provider',
            'enabled',
            'eligibility',
            'eligibility_reference',
            'checked_at',
            'from_name',
            'reply_to',
        ]) + ['has_secret' => filled($channel->secret)];
    }

    public function configurationRules(): array
    {
        return [
            'sender' => ['prohibited'],
            'secret' => ['prohibited'],
            'from_name' => ['nullable', 'string', 'max:120', 'regex:/\A[^\p{Cc}\p{Zl}\p{Zp}]+\z/u'],
            'reply_to' => ['nullable', 'string', 'max:255', 'email'],
        ];
    }

    public function configurationMessages(): array
    {
        return [
            'sender.prohibited' => 'La dirección de envío de correo se configura fuera de este formulario.',
            'secret.prohibited' => 'La conexión del servicio de correo no se modifica desde este formulario.',
            'from_name.regex' => 'El nombre visible del remitente no puede contener saltos de línea ni caracteres de control.',
            'reply_to.email' => 'Indica un correo para respuestas válido o deja el campo vacío.',
        ];
    }

    public function applyConfiguration(CommunicationChannel $channel, array $data): void
    {
        if (($data['sender'] ?? null) !== null) {
            throw ValidationException::withMessages([
                'sender' => 'La dirección de envío de correo se configura fuera de este formulario.',
            ]);
        }
        if (($data['secret'] ?? null) !== null) {
            throw ValidationException::withMessages([
                'secret' => 'La conexión del servicio de correo no se modifica desde este formulario.',
            ]);
        }

        $rawFromName = $data['from_name'] ?? null;
        if ($rawFromName !== null && ! is_string($rawFromName)) {
            throw ValidationException::withMessages([
                'from_name' => 'El campo nombre visible del remitente debe ser texto.',
            ]);
        }
        $fromName = is_string($rawFromName) ? trim($rawFromName) : null;
        $fromName = $fromName === '' ? null : $fromName;
        if ($fromName !== null && (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $fromName) === 1 || mb_strlen($fromName) > 120)) {
            throw ValidationException::withMessages([
                'from_name' => 'El nombre visible del remitente no puede contener saltos de línea, caracteres de control ni exceder 120 caracteres.',
            ]);
        }

        $rawReplyTo = $data['reply_to'] ?? null;
        if ($rawReplyTo !== null && ! is_string($rawReplyTo)) {
            throw ValidationException::withMessages([
                'reply_to' => 'El campo correo para respuestas debe ser texto.',
            ]);
        }
        $replyTo = is_string($rawReplyTo) ? mb_strtolower(trim($rawReplyTo)) : null;
        $replyTo = $replyTo === '' ? null : $replyTo;
        if ($replyTo !== null && (mb_strlen($replyTo) > 255 || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $replyTo) === 1 || filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false)) {
            throw ValidationException::withMessages([
                'reply_to' => 'Indica un correo para respuestas válido o deja el campo vacío.',
            ]);
        }

        $channel->provider = $this->provider();
        $channel->sender = null;
        $channel->from_name = $fromName;
        $channel->reply_to = $replyTo;
    }

    public function validateActivation(CommunicationChannel $channel): void
    {
        if (! $this->configuration->configured()) {
            throw ValidationException::withMessages([
                'channel' => 'Completa la conexión y la dirección de envío del servicio de correo antes de activar el canal.',
            ]);
        }
    }

    public function connectionStatus(?CommunicationChannel $channel): ChannelConnectionStatus
    {
        $email = $this->configuration->readiness();
        $blockers = [];
        if (! $email['service']) {
            $blockers[] = 'Falta conectar el servicio de correo.';
        }
        if (! $email['sender']) {
            $blockers[] = 'Falta configurar una dirección de envío válida para el correo.';
        }

        $stepDetail = match (true) {
            $email['configured'] => 'Servicio listo',
            ! $email['service'] && ! $email['sender'] => 'Falta servicio y dirección de envío',
            ! $email['service'] => 'Falta conectar el servicio',
            default => 'Falta dirección de envío válida',
        };

        $headline = ! $email['service']
            ? 'Falta conectar el servicio de correo'
            : 'Falta una dirección de envío de correo válida';

        return new ChannelConnectionStatus(
            configured: $email['configured'],
            blockedWhenUnconfigured: true,
            stepDetail: $stepDetail,
            headline: $headline,
            blockers: $blockers,
        );
    }

    public function extractContact(Cliente $client): ?string
    {
        return $client->email ? mb_strtolower(trim($client->email)) : null;
    }

    public function canPrepare(CommunicationChannel $channel): bool
    {
        return true;
    }

    public function generateCorrelationId(): ?string
    {
        return null;
    }

    public function isSendingAllowed(): bool
    {
        return true;
    }

    public function canAttemptSend(): bool
    {
        return true;
    }

    public function validateQueuedDelivery(CommunicationDelivery $delivery, CommunicationChannel $channel, CommunicationRule $rule): ?string
    {
        return null;
    }

    public function validateBeforeRender(CommunicationChannel $channel, CommunicationRule $rule): ?string
    {
        return null;
    }

    public function preSendCheck(CommunicationChannel $channel, string $contact, array $message): string
    {
        return $this->configuration->senderConfigured() ? 'ok' : 'defer';
    }

    public function runWithRateLimit(callable $callback): ?bool
    {
        return (bool) $callback();
    }

    public function rateLimitReason(): ?string
    {
        return null;
    }

    public function send(
        CommunicationChannel $channel,
        CommunicationRule $rule,
        string $recipient,
        string $subject,
        string $body,
        array $variables = [],
        ?string $correlationId = null,
        string $format = 'text',
    ): array {
        return $this->transport->send($channel, $rule, $recipient, $subject, $body, $variables, $correlationId, $format);
    }

    public function reconcileLateReceipt(CommunicationDelivery $delivery, array $receipt): ?array
    {
        return null;
    }

    public function reconcileAfterSend(CommunicationDelivery $delivery, array $receipt): void {}

    public function checkConnection(CommunicationChannel $channel): bool
    {
        throw ValidationException::withMessages([
            'channel' => 'El canal de correo no admite comprobación manual de conexión.',
        ]);
    }

    public function clearsCheckedAtOnFailure(): bool
    {
        return false;
    }
}
