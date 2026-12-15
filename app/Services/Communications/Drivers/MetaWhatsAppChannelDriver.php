<?php

namespace App\Services\Communications\Drivers;

use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;
use App\Services\Communications\CommunicationWebhookService;
use App\Services\Communications\MetaWhatsAppTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

final class MetaWhatsAppChannelDriver implements ChannelDriver
{
    public function __construct(
        private MetaWhatsAppTransport $transport,
        private CommunicationWebhookService $webhooks,
    ) {}

    public function key(): string
    {
        return 'whatsapp';
    }

    public function provider(): string
    {
        return 'meta_cloud';
    }

    public function label(): string
    {
        return 'WhatsApp';
    }

    public function description(): string
    {
        return 'Avisos con plantillas aprobadas de WhatsApp.';
    }

    public function icon(): string
    {
        return 'pi-whatsapp';
    }

    public function usesGlobalTemplates(): bool
    {
        return false;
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
            'sender',
        ]) + ['has_secret' => filled($channel->secret)];
    }

    public function configurationRules(): array
    {
        return [
            'sender' => ['required', 'string', 'max:255'],
            'secret' => ['nullable', 'string', 'max:2000'],
            'from_name' => ['prohibited'],
            'reply_to' => ['prohibited'],
        ];
    }

    public function configurationMessages(): array
    {
        return [
            'from_name.prohibited' => 'El nombre visible del remitente solo aplica al canal de correo.',
            'reply_to.prohibited' => 'El correo para respuestas solo aplica al canal de correo.',
        ];
    }

    public function applyConfiguration(CommunicationChannel $channel, array $data): void
    {
        $sender = $data['sender'] ?? null;
        if (! is_string($sender) || ! ctype_digit($sender)) {
            throw ValidationException::withMessages([
                'sender' => 'Indica el ID numérico del teléfono de WhatsApp Business.',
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

        $previousSender = $channel->sender;
        $channel->provider = $this->provider();
        $channel->sender = $sender;
        $channel->from_name = null;
        $channel->reply_to = null;

        if (filled($data['secret'] ?? null)) {
            $json = json_decode((string) $data['secret'], true);
            $stringFieldsValid = is_array($json)
                && collect(['token', 'api_version', 'app_secret', 'verify_token'])
                    ->every(static fn (string $field): bool => is_string($json[$field] ?? null) && trim($json[$field]) !== '');
            $phoneNumberId = $json['phone_number_id'] ?? null;
            $wabaId = $json['waba_id'] ?? null;
            $idFieldsValid = (is_string($phoneNumberId) || is_int($phoneNumberId))
                && (is_string($wabaId) || is_int($wabaId))
                && trim((string) $phoneNumberId) !== ''
                && trim((string) $wabaId) !== '';
            $valid = $stringFieldsValid && $idFieldsValid && (string) $phoneNumberId === $sender;

            if (! $valid) {
                throw ValidationException::withMessages([
                    'secret' => 'La configuración del proveedor está incompleta o no coincide con el remitente.',
                ]);
            }
            if (
                ! preg_match('/\Av\d+\.\d+\z/', $json['api_version'])
                || ! ctype_digit((string) $wabaId)
                || ! ctype_digit((string) $phoneNumberId)
            ) {
                throw ValidationException::withMessages([
                    'secret' => 'Los datos de conexión de WhatsApp no tienen un formato válido.',
                ]);
            }

            $channel->secret = $data['secret'];
            $channel->checked_at = null;
        }

        if ($previousSender !== $channel->sender) {
            if (filled($channel->secret)) {
                $this->validateMetaSender($channel);
            }
            $channel->checked_at = null;
        }
    }

    public function validateActivation(CommunicationChannel $channel): void
    {
        if (! ctype_digit($channel->sender ?? '')) {
            throw ValidationException::withMessages([
                'sender' => 'Indica el ID numérico del teléfono de WhatsApp Business.',
            ]);
        }
        if (! $channel->secret) {
            throw ValidationException::withMessages([
                'secret' => 'Faltan las credenciales del proveedor.',
            ]);
        }
        $this->validateMetaSender($channel);
    }

    public function connectionStatus(?CommunicationChannel $channel): ChannelConnectionStatus
    {
        $hasCredentials = filled($channel?->secret);
        $mismatch = $hasCredentials && ! $channel->metaSenderMatchesCredentials();
        $configured = $hasCredentials && ! $mismatch;

        $blockers = [];
        if ($mismatch) {
            $blockers[] = 'El número remitente de WhatsApp debe coincidir con la cuenta conectada.';
        } elseif (! $configured) {
            $blockers[] = 'Falta conectar la cuenta de WhatsApp.';
        }

        $stepDetail = match (true) {
            $configured => 'Servicio listo',
            $mismatch => 'El número no coincide',
            default => 'Falta conectar la cuenta',
        };

        $headline = $mismatch
            ? 'El número remitente no coincide'
            : 'Falta conectar WhatsApp';

        return new ChannelConnectionStatus(
            configured: $configured,
            blockedWhenUnconfigured: false,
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
        if ($rule->external_template_status !== 'approved' || ! $channel->metaSenderMatchesCredentials()) {
            return 'provider_not_ready';
        }

        return null;
    }

    public function preSendCheck(CommunicationChannel $channel, string $contact, array $message): string
    {
        return 'ok';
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

    public function reconcileAfterSend(CommunicationDelivery $delivery, array $receipt): void
    {
        if ($receipt['message_id']) {
            $this->webhooks->reconcile($delivery);
        }
    }

    public function checkConnection(CommunicationChannel $channel): bool
    {
        $settings = json_decode($channel->secret ?? '{}', true);
        if (! is_array($settings) || collect(['token', 'api_version', 'waba_id'])->contains(fn ($key) => ! filled($settings[$key] ?? null))) {
            throw ValidationException::withMessages([
                'channel' => 'Configura primero las credenciales del proveedor.',
            ]);
        }

        try {
            $response = Http::timeout(10)
                ->withToken($settings['token'])
                ->get('https://graph.facebook.com/'.$settings['api_version'].'/'.$settings['waba_id'].'/message_templates', ['limit' => 1]);

            return $response->successful() && is_array($response->json('data'));
        } catch (Throwable) {
            return false;
        }
    }

    public function clearsCheckedAtOnFailure(): bool
    {
        return false;
    }

    private function validateMetaSender(CommunicationChannel $channel): void
    {
        if (! $channel->metaSenderMatchesCredentials()) {
            throw ValidationException::withMessages([
                'sender' => 'El número remitente de WhatsApp debe coincidir con la cuenta conectada.',
            ]);
        }
    }
}
