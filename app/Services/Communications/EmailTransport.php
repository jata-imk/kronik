<?php

namespace App\Services\Communications;

use App\Mail\CommunicationMail;
use App\Models\CommunicationChannel;
use App\Models\CommunicationRule;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ConfigurationUrlParser;
use Illuminate\Support\Facades\Mail;

final class EmailTransport implements ChannelTransport
{
    public function capabilities(): array
    {
        return ['templates' => true, 'attachments' => false, 'replies' => false, 'delivery_receipts' => false, 'read_receipts' => false];
    }

    public function configured(): bool
    {
        $mailer = config('mail.default');

        return is_string($mailer) && $this->usesSendingTransport($mailer);
    }

    private function usesSendingTransport(string $mailer, array $parents = []): bool
    {
        if ($mailer === '' || in_array($mailer, ['log', 'array', ...$parents], true)) {
            return false;
        }
        $options = config("mail.mailers.{$mailer}");
        $transport = $options['transport'] ?? null;
        if (isset($options['url'])) {
            try {
                $options = (new ConfigurationUrlParser)->parseConfiguration($options);
            } catch (\InvalidArgumentException) {
                return false;
            }
            $transport = $options['driver'] ?? null;
        }
        $transport = is_string($transport) ? strtolower($transport) : '';
        if ($transport === '' || in_array($transport, ['log', 'array'], true)) {
            return false;
        }
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $mailers = $options['mailers'] ?? [];

            return is_array($mailers) && $mailers !== []
                && collect($mailers)->every(fn ($child) => is_string($child)
                    && $this->usesSendingTransport($child, [...$parents, $mailer]));
        }

        try {
            (new MailManager(app()))->createSymfonyTransport([...$options, 'transport' => $transport]);
        } catch (\Throwable) {
            return false;
        }

        return true;
    }

    public function send(CommunicationChannel $channel, CommunicationRule $rule, string $recipient, string $subject, string $body, array $variables = [], ?string $correlationId = null, string $format = 'text'): array
    {
        $emailConfiguration = app(EmailConfiguration::class);
        $fromAddress = $emailConfiguration->fromAddress();
        if ($fromAddress === null) {
            throw new \RuntimeException('Falta configurar una dirección de envío válida para el servicio de correo.');
        }

        Mail::to($recipient)->send(new CommunicationMail(
            $subject,
            $body,
            $fromAddress,
            $format,
            $emailConfiguration->resolveFromName($channel),
            $emailConfiguration->resolveReplyTo($channel),
        ));

        // SMTP acceptance is not delivery to the mailbox.
        return ['status' => 'accepted', 'message_id' => null];
    }
}
