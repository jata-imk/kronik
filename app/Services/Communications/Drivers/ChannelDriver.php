<?php

namespace App\Services\Communications\Drivers;

use App\Enums\ActivityEvent;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;

interface ChannelDriver
{
    public function key(): string;

    public function provider(): string;

    public function label(): string;

    public function description(): string;

    public function icon(): string;

    public function usesGlobalTemplates(): bool;

    public function supportsConnectionCheck(): bool;

    /** @return array{templates: bool, attachments: bool, replies: bool, delivery_receipts: bool, read_receipts: bool} */
    public function capabilities(): array;

    /** @return array<string, mixed> */
    public function serializeChannel(CommunicationChannel $channel): array;

    /** @return array<string, mixed> */
    public function configurationRules(): array;

    /** @return array<string, string> */
    public function configurationMessages(): array;

    /** @param  array<string, mixed>  $data */
    public function applyConfiguration(CommunicationChannel $channel, array $data): void;

    public function validateActivation(CommunicationChannel $channel): void;

    public function connectionStatus(?CommunicationChannel $channel): ChannelConnectionStatus;

    public function extractContact(Cliente $client): ?string;

    public function canPrepare(CommunicationChannel $channel): bool;

    public function generateCorrelationId(): ?string;

    public function isSendingAllowed(): bool;

    public function canAttemptSend(): bool;

    public function validateQueuedDelivery(CommunicationDelivery $delivery, CommunicationChannel $channel, CommunicationRule $rule): ?string;

    public function validateBeforeRender(CommunicationChannel $channel, CommunicationRule $rule): ?string;

    /**
     * @param  array<string, mixed>  $message
     * @return string 'ok', 'defer', or a cancellation reason code
     */
    public function preSendCheck(CommunicationChannel $channel, string $contact, array $message): string;

    /**
     * Executes delivery callback within the channel's rate limiter when applicable.
     * Returns null when rate-limited so the orchestrator can requeue safely.
     *
     * @param  callable(): bool  $callback
     */
    public function runWithRateLimit(callable $callback): ?bool;

    public function rateLimitReason(): ?string;

    /**
     * @param  array<string, mixed>  $variables
     * @return array{status: string, message_id: ?string}
     */
    public function send(
        CommunicationChannel $channel,
        CommunicationRule $rule,
        string $recipient,
        string $subject,
        string $body,
        array $variables = [],
        ?string $correlationId = null,
        string $format = 'text',
    ): array;

    /**
     * @param  array{status: string, message_id: ?string}  $receipt
     * @return array{update: array<string, mixed>, event: ActivityEvent}|null
     */
    public function reconcileLateReceipt(CommunicationDelivery $delivery, array $receipt): ?array;

    /** @param  array{status: string, message_id: ?string}  $receipt */
    public function reconcileAfterSend(CommunicationDelivery $delivery, array $receipt): void;

    public function checkConnection(CommunicationChannel $channel): bool;

    public function clearsCheckedAtOnFailure(): bool;
}
