<?php

namespace App\Services\Communications;

use App\Models\CommunicationChannel;
use App\Models\EmpresaConfiguracion;
use Illuminate\Support\Facades\Schema;

final class EmailConfiguration
{
    public function __construct(private EmailTransport $transport) {}

    public function configured(): bool
    {
        return $this->serviceConfigured() && $this->senderConfigured();
    }

    public function serviceConfigured(): bool
    {
        return $this->transport->configured();
    }

    public function senderConfigured(): bool
    {
        return $this->fromAddress() !== null;
    }

    public function fromAddress(): ?string
    {
        $address = config('mail.from.address');
        if (! is_string($address)) {
            return null;
        }

        $address = trim($address);
        if (
            $address === ''
            || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $address) === 1
            || mb_strtolower($address) === 'hello@example.com'
            || filter_var($address, FILTER_VALIDATE_EMAIL) === false
        ) {
            return null;
        }

        return $address;
    }

    public function defaultFromName(): string
    {
        $empresa = Schema::hasTable('empresa_configuraciones')
            ? EmpresaConfiguracion::query()
                ->where('singleton_key', 'default')
                ->first(['nombre_comercial', 'razon_social'])
            : null;

        $mailFromName = config('mail.from.name');
        if (is_string($mailFromName) && mb_strtolower(trim($mailFromName)) === 'example') {
            $mailFromName = null;
        }

        foreach ([
            $empresa?->nombre_comercial,
            $empresa?->razon_social,
            $mailFromName,
            config('app.name'),
        ] as $candidate) {
            $sanitized = $this->sanitizeName($candidate);
            if ($sanitized !== null) {
                return $sanitized;
            }
        }

        return 'Kronik';
    }

    public function resolveFromName(?CommunicationChannel $channel = null): string
    {
        if ($channel !== null) {
            $custom = $this->sanitizeName($channel->from_name);
            if ($custom !== null) {
                return $custom;
            }
        }

        return $this->defaultFromName();
    }

    public function resolveReplyTo(?CommunicationChannel $channel = null): ?string
    {
        $replyTo = $channel?->reply_to;
        if (! is_string($replyTo)) {
            return null;
        }

        $replyTo = trim($replyTo);
        if (
            $replyTo === ''
            || mb_strlen($replyTo) > 255
            || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $replyTo) === 1
            || filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false
        ) {
            return null;
        }

        return mb_strtolower($replyTo);
    }

    /** Lightweight technical readiness without querying company profile. */
    public function readiness(): array
    {
        $service = $this->serviceConfigured();
        $sender = $this->senderConfigured();

        return [
            'configured' => $service && $sender,
            'service' => $service,
            'sender' => $sender,
        ];
    }

    /** Only non-sensitive readiness indicators and default display name may leave the server. */
    public function presence(): array
    {
        return [
            ...$this->readiness(),
            'default_from_name' => $this->defaultFromName(),
        ];
    }

    private function sanitizeName(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $cleaned = trim((string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $value));
        if ($cleaned === '') {
            return null;
        }

        $truncated = trim(mb_substr($cleaned, 0, 120));

        return $truncated === '' ? null : $truncated;
    }
}
