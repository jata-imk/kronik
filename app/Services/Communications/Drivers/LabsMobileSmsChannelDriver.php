<?php

namespace App\Services\Communications\Drivers;

use App\Enums\ActivityEvent;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;
use App\Services\Communications\LabsMobileAcknowledgementService;
use App\Services\Communications\LabsMobileConfiguration;
use App\Services\Communications\LabsMobileRequestLimiter;
use App\Services\Communications\LabsMobileSmsTransport;
use App\Services\Communications\SmsText;
use Illuminate\Validation\ValidationException;

final class LabsMobileSmsChannelDriver implements ChannelDriver
{
    public function __construct(
        private LabsMobileConfiguration $configuration,
        private LabsMobileSmsTransport $transport,
        private LabsMobileRequestLimiter $limiter,
        private LabsMobileAcknowledgementService $acknowledgements,
        private SmsText $smsText,
    ) {}

    public function key(): string
    {
        return 'sms';
    }

    public function provider(): string
    {
        return 'labsmobile';
    }

    public function label(): string
    {
        return 'SMS';
    }

    public function description(): string
    {
        return 'Mensajes breves al teléfono autorizado del cliente.';
    }

    public function icon(): string
    {
        return 'pi-mobile';
    }

    public function usesGlobalTemplates(): bool
    {
        return true;
    }

    public function supportsConnectionCheck(): bool
    {
        return true;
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
        ]) + ['has_secret' => $this->configuration->credentialsConfigured()];
    }

    public function configurationRules(): array
    {
        return [
            'sender' => ['prohibited'],
            'secret' => ['prohibited'],
            'from_name' => ['prohibited'],
            'reply_to' => ['prohibited'],
        ];
    }

    public function configurationMessages(): array
    {
        return [
            'sender.prohibited' => 'El remitente SMS no se modifica desde este formulario.',
            'secret.prohibited' => 'La conexión SMS no se modifica desde este formulario.',
            'from_name.prohibited' => 'El nombre visible del remitente solo aplica al canal de correo.',
            'reply_to.prohibited' => 'El correo para respuestas solo aplica al canal de correo.',
        ];
    }

    public function applyConfiguration(CommunicationChannel $channel, array $data): void
    {
        if (($data['sender'] ?? null) !== null) {
            throw ValidationException::withMessages([
                'sender' => 'El remitente SMS no se modifica desde este formulario.',
            ]);
        }
        if (($data['secret'] ?? null) !== null) {
            throw ValidationException::withMessages([
                'secret' => 'La conexión SMS no se modifica desde este formulario.',
            ]);
        }
        if (($data['from_name'] ?? null) !== null && $data['from_name'] !== '') {
            throw ValidationException::withMessages([
                'from_name' => 'El nombre visible del remitente solo aplica al canal de correo.',
            ]);
        }
        if (($data['reply_to'] ?? null) !== null && $data['reply_to'] !== '') {
            throw ValidationException::withMessages([
                'reply_to' => 'El correo para respuestas solo aplica al canal de correo.',
            ]);
        }
        if ($channel->exists && $this->hasLegacyConfiguration($channel)) {
            throw ValidationException::withMessages([
                'channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.',
            ]);
        }

        $channel->provider = $this->provider();
        $channel->sender = null;
        $channel->from_name = null;
        $channel->reply_to = null;
    }

    public function validateActivation(CommunicationChannel $channel): void
    {
        if ($this->hasLegacyConfiguration($channel)) {
            throw ValidationException::withMessages([
                'channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.',
            ]);
        }
        if (! $this->configuration->configured()) {
            throw ValidationException::withMessages([
                'channel' => 'Completa la conexión y el remitente del servicio SMS antes de activar el canal.',
            ]);
        }
    }

    public function connectionStatus(?CommunicationChannel $channel): ChannelConnectionStatus
    {
        $sms = $this->configuration->presence();
        $legacySms = $this->hasLegacyConfiguration($channel);
        $configured = $sms['configured'] && ! $legacySms;

        $blockers = [];
        if ($legacySms) {
            $blockers[] = 'Hay una configuración SMS anterior que debe retirarse antes de continuar.';
        }
        if (! $sms['credentials']) {
            $blockers[] = 'Falta conectar el servicio de mensajes SMS.';
        }
        if (! $sms['sender']) {
            $blockers[] = 'Falta configurar un remitente válido para los mensajes SMS.';
        }

        $stepDetail = match (true) {
            $configured => 'Servicio listo',
            $legacySms => 'Configuración anterior por retirar',
            ! $sms['credentials'] && ! $sms['sender'] => 'Falta conexión y remitente',
            ! $sms['credentials'] => 'Falta conectar el servicio',
            default => 'Falta remitente válido',
        };

        $headline = match (true) {
            $legacySms => 'Hay una configuración anterior pendiente de retirar',
            ! $sms['credentials'] => 'Falta conectar el servicio SMS',
            default => 'Falta un remitente SMS válido',
        };

        return new ChannelConnectionStatus(
            configured: $configured,
            blockedWhenUnconfigured: true,
            stepDetail: $stepDetail,
            headline: $headline,
            blockers: $blockers,
        );
    }

    public function extractContact(Cliente $client): ?string
    {
        if (! $client->telefono) {
            return null;
        }

        $digits = preg_replace('/\D/', '', ($client->telefono_codigo_pais ?: '52').$client->telefono);

        return is_string($digits) && preg_match('/^\d{8,15}$/', $digits) === 1
            ? '+'.$digits
            : null;
    }

    public function canPrepare(CommunicationChannel $channel): bool
    {
        return $channel->provider === $this->provider();
    }

    public function generateCorrelationId(): ?string
    {
        return bin2hex(random_bytes(10));
    }

    public function isSendingAllowed(): bool
    {
        return $this->configuration->sendingEnabled();
    }

    public function canAttemptSend(): bool
    {
        return $this->configuration->sendingEnabled() && $this->configuration->configured();
    }

    public function validateQueuedDelivery(CommunicationDelivery $delivery, CommunicationChannel $channel, CommunicationRule $rule): ?string
    {
        if (
            $delivery->provider !== $this->provider()
            || $channel->provider !== $this->provider()
            || ! preg_match('/\A[a-f0-9]{20}\z/', $delivery->provider_correlation_id ?? '')
        ) {
            return 'eligibility_changed';
        }

        return null;
    }

    public function validateBeforeRender(CommunicationChannel $channel, CommunicationRule $rule): ?string
    {
        return null;
    }

    public function preSendCheck(CommunicationChannel $channel, string $contact, array $message): string
    {
        $measure = $this->smsText->measure((string) ($message['body'] ?? ''));
        if ($measure['segments'] < 1 || $measure['segments'] > 2 || ! preg_match('/\A\+[1-9][0-9]{7,14}\z/', $contact)) {
            return 'sms_content_invalid';
        }

        return $this->configuration->configured() ? 'ok' : 'defer';
    }

    public function runWithRateLimit(callable $callback): ?bool
    {
        $result = $this->limiter->run($callback);

        return $result === null ? null : (bool) $result;
    }

    public function rateLimitReason(): ?string
    {
        return 'sms_rate_limited';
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
        if ($delivery->provider !== $this->provider()) {
            return null;
        }

        // An early SMS acknowledgement must not discard the later HTTP evidence.
        if (
            in_array($delivery->status, ['uncertain', 'accepted', 'failed', 'delivered'], true)
            && $receipt['status'] === 'accepted'
            && $receipt['message_id'] === $delivery->provider_correlation_id
            && $delivery->accepted_at === null
        ) {
            $update = ['provider_message_id' => $receipt['message_id'], 'accepted_at' => now()];
            if ($delivery->status === 'uncertain') {
                $update['status'] = 'accepted';
            }

            return [
                'update' => $update,
                'event' => ActivityEvent::CommunicationDeliveryAccepted,
            ];
        }

        if (in_array($delivery->status, ['uncertain', 'accepted'], true) && $receipt['status'] === 'failed') {
            return [
                'update' => ['status' => 'failed'],
                'event' => ActivityEvent::CommunicationDeliveryFailed,
            ];
        }

        return null;
    }

    public function reconcileAfterSend(CommunicationDelivery $delivery, array $receipt): void
    {
        $this->acknowledgements->reconcile($delivery);
    }

    public function checkConnection(CommunicationChannel $channel): bool
    {
        if ($channel->provider !== $this->provider()) {
            throw ValidationException::withMessages([
                'channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.',
            ]);
        }
        if (! $this->configuration->credentialsConfigured()) {
            throw ValidationException::withMessages([
                'channel' => 'Falta conectar el servicio de mensajes SMS antes de comprobar la conexión.',
            ]);
        }

        return $this->transport->checkConnection();
    }

    public function clearsCheckedAtOnFailure(): bool
    {
        return true;
    }

    private function hasLegacyConfiguration(?CommunicationChannel $channel): bool
    {
        return $channel !== null && ($channel->provider !== $this->provider() || $channel->getRawOriginal('secret') !== null);
    }
}
