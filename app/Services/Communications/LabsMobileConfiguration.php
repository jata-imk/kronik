<?php

namespace App\Services\Communications;

final class LabsMobileConfiguration
{
    public function configured(): bool
    {
        return $this->credentialsConfigured() && $this->senderConfigured();
    }

    public function senderConfigured(): bool
    {
        $sender = config('comunicaciones.sms.sender');

        return is_string($sender) && filled($sender)
            && preg_match('/\A(?:[0-9]{1,16}|[a-zA-Z0-9 ]{1,11})\z/', $sender) === 1;
    }

    public function credentialsConfigured(): bool
    {
        return is_string(config('comunicaciones.sms.username')) && filled(config('comunicaciones.sms.username'))
            && is_string(config('comunicaciones.sms.token')) && filled(config('comunicaciones.sms.token'))
            && config('comunicaciones.sms.base_url') === 'https://api.labsmobile.com/json';
    }

    public function sendingEnabled(): bool
    {
        return config('comunicaciones.send_enabled') === true && config('comunicaciones.sms_send_enabled') === true;
    }

    public function testModeEnabled(): bool
    {
        return config('comunicaciones.sms_test.enabled') === true;
    }

    /**
     * Normalized E.164 test phone whitelist with opaque HMAC keys and masked labels.
     *
     * @return array<int, array{key: string, e164: string, mask: string, last4: string}>
     */
    public function authorizedTestRecipients(): array
    {
        $raw = config('comunicaciones.sms_test.recipients');
        $entries = is_array($raw)
            ? $raw
            : (is_string($raw) && trim($raw) !== '' ? preg_split('/[,;\r\n]+/', $raw) : []);

        if (! is_array($entries)) {
            return [];
        }

        $appKey = (string) config('app.key');
        if ($appKey === '') {
            return [];
        }
        $seen = [];
        $recipients = [];

        foreach ($entries as $entry) {
            if (! is_string($entry)) {
                continue;
            }
            $normalized = preg_replace('/[\s\-().]+/', '', trim($entry));
            if (! is_string($normalized) || preg_match('/\A\+[1-9][0-9]{7,14}\z/', $normalized) !== 1) {
                continue;
            }
            if (isset($seen[$normalized])) {
                continue;
            }
            $seen[$normalized] = true;
            $last4 = substr($normalized, -4);
            $recipients[] = [
                'key' => substr(hash_hmac('sha256', 'sms-test-recipient:'.$normalized, $appKey), 0, 16),
                'e164' => $normalized,
                'mask' => '•••• '.$last4,
                'last4' => $last4,
            ];
        }

        return $recipients;
    }

    /**
     * @return array{key: string, e164: string, mask: string, last4: string}|null
     */
    public function findAuthorizedTestRecipient(?string $key): ?array
    {
        if (! is_string($key) || preg_match('/\A[a-f0-9]{16}\z/', $key) !== 1) {
            return null;
        }

        foreach ($this->authorizedTestRecipients() as $recipient) {
            if (hash_equals($recipient['key'], $key)) {
                return $recipient;
            }
        }

        return null;
    }

    public function isAuthorizedTestRecipient(string $e164): bool
    {
        foreach ($this->authorizedTestRecipients() as $recipient) {
            if (hash_equals($recipient['e164'], $e164)) {
                return true;
            }
        }

        return false;
    }

    /** Only presence indicators may leave the server. */
    public function presence(): array
    {
        return ['configured' => $this->configured(), 'credentials' => $this->credentialsConfigured(),
            'sender' => $this->senderConfigured(), 'sending_enabled' => $this->sendingEnabled()];
    }
}
