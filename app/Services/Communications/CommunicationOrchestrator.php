<?php

namespace App\Services\Communications;

use App\Enums\ActivityEvent;
use App\Jobs\SendCommunicationDelivery;
use App\Models\Cliente;
use App\Models\CommunicationChannel;
use App\Models\CommunicationConsent;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationEvent;
use App\Models\CommunicationRule;
use App\Models\Credito;
use App\Models\NotificationTemplate;
use App\Models\NotificationTemplateVersion;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CommunicationOrchestrator
{
    public function __construct(
        private ActivityLogService $activity,
        private ChannelRegistry $channels,
        private CommunicationEventCatalog $events,
    ) {}

    public function contact(Cliente $client, string $channel): ?string
    {
        if (! $this->channels->has($channel)) {
            return null;
        }

        return $this->channels->get($channel)->extractContact($client);
    }

    public function contactHash(string $contact): string
    {
        return hash_hmac('sha256', $contact, config('app.key'));
    }

    public function consentStatus(CommunicationConsent $consent, ?Cliente $client = null): string
    {
        if ($consent->revoked_at) {
            return 'revoked';
        }
        $client ??= $consent->cliente;
        $contact = $client ? $this->contact($client, $consent->channel) : null;

        return $contact && hash_equals($consent->contact_hash, $this->contactHash($contact)) ? 'current' : 'contact_changed';
    }

    public function grantConsent(Cliente $client, int $teamId, array $data, User $actor): CommunicationConsent
    {
        $contact = $this->contact($client, $data['channel']);
        if (! $contact) {
            throw new RuntimeException('El cliente no tiene contacto para este canal.');
        }

        return DB::transaction(function () use ($client, $teamId, $data, $actor, $contact) {
            CommunicationConsent::where('team_id', $teamId)->where('cliente_id', $client->id)
                ->where('channel', $data['channel'])->where('purpose', $data['purpose'])
                ->whereNull('revoked_at')->update(['revoked_at' => now()]);
            $consent = CommunicationConsent::create([
                'team_id' => $teamId, 'cliente_id' => $client->id, 'channel' => $data['channel'],
                'purpose' => $data['purpose'], 'contact_hash' => $this->contactHash($contact),
                'source' => $data['source'], 'evidence_reference' => $data['evidence_reference'],
                'recorded_by' => $actor->id, 'granted_at' => now(),
            ]);
            $this->audit(ActivityEvent::CommunicationConsentGranted, $consent, $teamId, $client->sucursal_id, $actor);

            return $consent;
        });
    }

    public function revokeConsent(CommunicationConsent $consent, User $actor): void
    {
        DB::transaction(function () use ($consent, $actor) {
            $consent = CommunicationConsent::lockForUpdate()->findOrFail($consent->id);
            if ($consent->revoked_at) {
                return;
            }
            $consent->update(['revoked_at' => now()]);
            $eventTypes = $this->events->eventTypesForPurpose($consent->purpose);
            if ($eventTypes !== []) {
                $pending = CommunicationDelivery::where('team_id', $consent->team_id)
                    ->where('cliente_id', $consent->cliente_id)
                    ->where('channel', $consent->channel)
                    ->whereHas('event', fn ($query) => $query->whereIn('event_type', $eventTypes))
                    ->whereIn('status', ['prepared', 'queued'])
                    ->lockForUpdate()
                    ->get();
                foreach ($pending as $delivery) {
                    $delivery->update(['status' => 'cancelled', 'reason' => 'consent_revoked']);
                    $event = CommunicationEvent::find($delivery->communication_event_id);
                    $this->audit(ActivityEvent::CommunicationDeliveryCancelled, $delivery, $delivery->team_id, $event?->sucursal_id);
                }
            }
            $this->audit(
                ActivityEvent::CommunicationConsentRevoked,
                $consent,
                $consent->team_id,
                Cliente::find($consent->cliente_id)?->sucursal_id,
                $actor,
            );
        });
    }

    public function prepare(): int
    {
        $count = 0;
        CommunicationEvent::whereNotNull('team_id')->whereNull('cancelled_at')->select('id')->chunkById(100, function ($events) use (&$count) {
            foreach ($events as $item) {
                $event = CommunicationEvent::find($item->id);
                if (! $event || ! $this->eventCurrent($event)) {
                    continue;
                }
                $client = Cliente::find($event->cliente_id);
                foreach (CommunicationRule::where('team_id', $event->team_id)->where('event_type', $event->event_type)
                    ->where('enabled', true)->get() as $rule) {
                    if (! $this->channels->has($rule->channel)) {
                        continue;
                    }
                    $driver = $this->channels->get($rule->channel);
                    $channel = CommunicationChannel::where('team_id', $event->team_id)->where('channel', $rule->channel)
                        ->where('enabled', true)->where('eligibility', 'approved')->first();
                    $contact = $client ? $driver->extractContact($client) : null;
                    if (! $channel || ! $contact || ! $this->hasConsent($event, $rule->channel, $contact)
                        || ! $driver->canPrepare($channel)
                        || ! $this->events->ruleMatchesEvent($event, $rule)) {
                        continue;
                    }
                    if (DB::transaction(function () use ($event, $rule, $contact, $channel, $driver) {
                        // Match the sender's order, including FK locks acquired by INSERT.
                        Credito::whereKey($event->credito_id)->lockForUpdate()->first();
                        $event = CommunicationEvent::find($event->id);
                        if (! $event || ! $this->eventCurrent($event)) {
                            return false;
                        }
                        $version = null;
                        if ($driver->usesGlobalTemplates()) {
                            $template = NotificationTemplate::lockForUpdate()->find($rule->notification_template_id);
                            $rule = CommunicationRule::lockForUpdate()->find($rule->id);
                            if (! $template || ! $rule?->enabled || $template->id !== $rule->notification_template_id
                                || $template->channel !== $rule->channel || $template->event_type !== $rule->event_type) {
                                return false;
                            }
                            $version = $template->activeVersion()->lockForUpdate()->first();
                            if (! $version) {
                                return false;
                            }
                        }
                        $delivery = CommunicationDelivery::firstOrCreate(
                            ['communication_event_id' => $event->id, 'channel' => $rule->channel],
                            [
                                'team_id' => $event->team_id,
                                'cliente_id' => $event->cliente_id,
                                'credito_id' => $event->credito_id,
                                'recipient_hash' => $this->contactHash($contact),
                                'template_version' => $rule->template_version,
                                'notification_template_version_id' => $version?->id,
                                'status' => 'prepared',
                                'provider' => $channel->provider,
                                'provider_correlation_id' => $driver->generateCorrelationId(),
                            ],
                        );
                        if ($delivery->wasRecentlyCreated) {
                            $this->audit(ActivityEvent::CommunicationDeliveryPrepared, $delivery, $event->team_id, $event->sucursal_id);

                            return true;
                        }

                        return false;
                    })) {
                        $count++;
                    }
                }
            }
        });

        return $count;
    }

    public function process(): int
    {
        $processed = 0;
        if (config('comunicaciones.send_enabled') !== true) {
            return 0;
        }
        CommunicationDelivery::where('status', 'prepared')->select('id')->chunkById(100, function ($items) use (&$processed) {
            foreach ($items as $item) {
                if (DB::transaction(function () use ($item) {
                    $delivery = CommunicationDelivery::lockForUpdate()->find($item->id);
                    if (! $delivery || $delivery->status !== 'prepared' || ! $this->channels->has($delivery->channel)) {
                        return false;
                    }
                    $driver = $this->channels->get($delivery->channel);
                    if (! $driver->isSendingAllowed()) {
                        return false;
                    }
                    $event = CommunicationEvent::find($delivery->communication_event_id);
                    $rule = CommunicationRule::where('team_id', $delivery->team_id)
                        ->where('event_type', $event?->event_type)->where('channel', $delivery->channel)
                        ->where('enabled', true)->first();
                    if ($event && $rule && $this->eventCurrent($event) && ! $this->events->ruleMatchesEvent($event, $rule)) {
                        return false;
                    }
                    $delivery->update(['status' => 'queued', 'queued_at' => now()]);
                    $this->audit(ActivityEvent::CommunicationDeliveryQueued, $delivery, $delivery->team_id, $event?->sucursal_id);
                    SendCommunicationDelivery::dispatch($delivery->id)->afterCommit();

                    return true;
                })) {
                    $processed++;
                }
            }
        });

        return $processed;
    }

    public function send(int $id): bool
    {
        $channelName = CommunicationDelivery::whereKey($id)->value('channel');
        if (! is_string($channelName) || ! $this->channels->has($channelName)) {
            return false;
        }

        $driver = $this->channels->get($channelName);
        if (! $driver->canAttemptSend()) {
            return false;
        }

        $result = $driver->runWithRateLimit(fn () => $this->sendDelivery($id));
        if ($result === null) {
            DB::transaction(function () use ($id, $driver) {
                $delivery = CommunicationDelivery::lockForUpdate()->find($id);
                if ($delivery?->status === 'queued') {
                    $delivery->update([
                        'status' => 'prepared',
                        'reason' => $driver->rateLimitReason() ?? 'rate_limited',
                        'queued_at' => null,
                    ]);
                    $this->audit(ActivityEvent::CommunicationDeliveryRequeued, $delivery, $delivery->team_id, $delivery->event?->sucursal_id);
                }
            });
        }

        return $result === true;
    }

    private function sendDelivery(int $id): bool
    {
        // Resolve only lock identities outside the transaction. A consistent read here
        // would pin an InnoDB snapshot before waiting for payments or another worker.
        $initial = CommunicationDelivery::with(['notificationVersion', 'event'])->find($id);
        if (! $initial || ! $this->channels->has($initial->channel)) {
            return false;
        }
        $driver = $this->channels->get($initial->channel);

        $payload = DB::transaction(function () use ($id, $initial, $driver) {
            // Financial operations also acquire the credit first. Revalidate only
            // after owning it, so a committed reversal/projection cannot be missed.
            $credit = Credito::whereKey($initial->credito_id)->lockForUpdate()->first();
            if ($driver->usesGlobalTemplates()) {
                $templateId = $initial->notificationVersion?->notification_template_id;
                if ($templateId) {
                    NotificationTemplate::whereKey($templateId)->lockForUpdate()->first();
                }
            }
            $lockedRule = CommunicationRule::where('team_id', $initial->team_id)
                ->where('event_type', $initial->event?->event_type)
                ->where('channel', $initial->channel)
                ->where('enabled', true)
                ->lockForUpdate()
                ->first();
            // This row is shared by all channels and credits of the same recipient.
            $client = Cliente::whereKey($initial->cliente_id)->lockForUpdate()->first();
            $delivery = CommunicationDelivery::lockForUpdate()->find($id);
            if (! $delivery || $delivery->status !== 'queued') {
                return null;
            }
            if (config('comunicaciones.send_enabled') !== true || ! $driver->isSendingAllowed()) {
                return null;
            }
            $event = CommunicationEvent::find($delivery->communication_event_id);
            $rule = $lockedRule;
            $channel = CommunicationChannel::where('team_id', $delivery->team_id)->where('channel', $delivery->channel)
                ->where('enabled', true)->where('eligibility', 'approved')->first();
            $contact = $client ? $driver->extractContact($client) : null;
            $invalid = ! $event || $event->team_id !== $delivery->team_id || ! $this->eventCurrent($event)
                || ! $rule || ! $channel || ! $contact || ! hash_equals($delivery->recipient_hash, $this->contactHash($contact))
                || ! $this->hasConsent($event, $delivery->channel, $contact)
                || $rule->template_version !== $delivery->template_version;
            $version = null;
            if ($driver->usesGlobalTemplates()) {
                $version = NotificationTemplateVersion::whereKey($delivery->notification_template_version_id)->lockForUpdate()->first();
                $invalid = $invalid || ! $version || $version->state !== 'active'
                    || $version->notification_template_id !== $rule?->notification_template_id;
            }
            $queuedCancellation = (! $invalid && $channel && $rule)
                ? $driver->validateQueuedDelivery($delivery, $channel, $rule)
                : null;
            if ($invalid || $queuedCancellation !== null) {
                $delivery->update(['status' => 'cancelled', 'reason' => $queuedCancellation ?? 'eligibility_changed']);
                $this->audit(ActivityEvent::CommunicationDeliveryCancelled, $delivery, $delivery->team_id, $event?->sucursal_id);

                return null;
            }
            if (! $this->events->ruleMatchesEvent($event, $rule)) {
                $delivery->update(['status' => 'prepared', 'reason' => 'timing_changed']);
                $this->audit(ActivityEvent::CommunicationDeliveryRequeued, $delivery, $delivery->team_id, $event->sucursal_id);

                return null;
            }
            $local = now()->timezone($rule->timezone);
            $time = $local->format('H:i:s');
            if ($time < $rule->window_start || $time >= $rule->window_end) {
                return null;
            }
            $dayStart = $local->copy()->startOfDay()->setTimezone(config('app.timezone'));
            $dayEnd = $local->copy()->endOfDay()->setTimezone(config('app.timezone'));
            // No consistent read precedes the shared client lock. This view already
            // contains prior reservations; receipt transitions need not be locked.
            $dailyCount = CommunicationDelivery::where('team_id', $delivery->team_id)->where('cliente_id', $delivery->cliente_id)
                ->whereIn('status', ['sending', 'accepted', 'delivered', 'read', 'uncertain'])
                ->whereBetween('attempted_at', [$dayStart, $dayEnd])->count();
            if ($dailyCount >= $rule->daily_limit) {
                return null;
            }
            $beforeRenderReason = $driver->validateBeforeRender($channel, $rule);
            if ($beforeRenderReason !== null) {
                $delivery->update(['status' => 'cancelled', 'reason' => $beforeRenderReason]);
                $this->audit(ActivityEvent::CommunicationDeliveryCancelled, $delivery, $delivery->team_id, $event->sucursal_id);

                return null;
            }
            try {
                $message = $this->render($rule, $event, $client, $version, $credit);
            } catch (ValidationException) {
                $delivery->update(['status' => 'cancelled', 'reason' => 'notification_content_invalid']);
                $this->audit(ActivityEvent::CommunicationDeliveryCancelled, $delivery, $delivery->team_id, $event->sucursal_id);

                return null;
            }
            $preSend = $driver->preSendCheck($channel, $contact, $message);
            if ($preSend === 'defer') {
                return null;
            }
            if ($preSend !== 'ok') {
                $delivery->update(['status' => 'cancelled', 'reason' => $preSend]);
                $this->audit(ActivityEvent::CommunicationDeliveryCancelled, $delivery, $delivery->team_id, $event->sucursal_id);

                return null;
            }
            $delivery->update([
                'status' => 'sending',
                'attempted_at' => now(),
                'message_snapshot' => $driver->usesGlobalTemplates() ? $message : null,
            ]);
            $this->audit(ActivityEvent::CommunicationDeliverySending, $delivery, $delivery->team_id, $event->sucursal_id);

            return [$delivery->id, $channel, $rule, $contact, $message['subject'], $message['body'], $message['variables'], $event->sucursal_id, $delivery->provider_correlation_id, $message['format'] ?? 'text'];
        });
        if (! $payload) {
            return false;
        }
        [$id, $channel, $rule, $contact, $subject, $body, $variables, $sucursalId, $correlationId, $format] = $payload;
        try {
            $receipt = $driver->send($channel, $rule, $contact, $subject, $body, $variables, $correlationId, $format);
        } catch (\Throwable) {
            // Transport exceptions, including timeouts, can follow an actual send.
            $receipt = ['status' => 'uncertain', 'message_id' => null];
        }
        DB::transaction(function () use ($id, $receipt, $sucursalId, $driver) {
            $delivery = CommunicationDelivery::lockForUpdate()->findOrFail($id);
            if ($delivery->status !== 'sending') {
                $reconciled = $driver->reconcileLateReceipt($delivery, $receipt);
                if ($reconciled !== null) {
                    $delivery->update($reconciled['update']);
                    $this->audit($reconciled['event'], $delivery, $delivery->team_id, $sucursalId);
                }

                return;
            }
            $delivery->update([
                'status' => $receipt['status'],
                'provider_message_id' => $receipt['message_id'],
                'accepted_at' => $receipt['status'] === 'accepted' ? now() : null,
            ]);
            $activity = match ($receipt['status']) {
                'accepted' => ActivityEvent::CommunicationDeliveryAccepted,
                'failed' => ActivityEvent::CommunicationDeliveryFailed,
                default => ActivityEvent::CommunicationDeliveryUncertain,
            };
            $this->audit($activity, $delivery, $delivery->team_id, $sucursalId);
        });
        $driver->reconcileAfterSend(CommunicationDelivery::findOrFail($id), $receipt);

        return true;
    }

    public function markInterruptedUncertain(): int
    {
        $count = 0;
        CommunicationDelivery::where('status', 'sending')->where('attempted_at', '<', now()->subMinutes(config('comunicaciones.sending_uncertain_minutes')))
            ->select('id')->chunkById(100, function ($items) use (&$count) {
                foreach ($items as $item) {
                    DB::transaction(function () use ($item, &$count) {
                        $delivery = CommunicationDelivery::lockForUpdate()->find($item->id);
                        if (! $delivery || $delivery->status !== 'sending') {
                            return;
                        }
                        $delivery->update(['status' => 'uncertain', 'reason' => 'interrupted']);
                        $event = CommunicationEvent::find($delivery->communication_event_id);
                        $this->audit(ActivityEvent::CommunicationDeliveryUncertain, $delivery, $delivery->team_id, $event?->sucursal_id);
                        $count++;
                    });
                }
            });

        return $count;
    }

    public function requeueStale(): int
    {
        $count = 0;
        CommunicationDelivery::where('status', 'queued')->where('queued_at', '<', now()->subMinutes(config('comunicaciones.queue_stale_minutes')))
            ->select('id')->chunkById(100, function ($items) use (&$count) {
                foreach ($items as $item) {
                    DB::transaction(function () use ($item, &$count) {
                        $delivery = CommunicationDelivery::lockForUpdate()->find($item->id);
                        if (! $delivery || $delivery->status !== 'queued') {
                            return;
                        }
                        $delivery->update(['status' => 'prepared', 'reason' => 'queue_delayed']);
                        $event = CommunicationEvent::find($delivery->communication_event_id);
                        $this->audit(ActivityEvent::CommunicationDeliveryRequeued, $delivery, $delivery->team_id, $event?->sucursal_id);
                        $count++;
                    });
                }
            });

        return $count;
    }

    public function eventCurrent(CommunicationEvent $event): bool
    {
        if ($event->cancelled_at || ! $event->team_id) {
            return false;
        }
        $credit = Credito::find($event->credito_id);
        if (! $credit || (int) $credit->team_id !== (int) $event->team_id || $credit->cliente_id !== $event->cliente_id) {
            return false;
        }

        return $this->events->isEventCurrent($event, $credit);
    }

    private function hasConsent(CommunicationEvent $event, string $channel, string $contact): bool
    {
        $purpose = $this->events->purposeFor($event->event_type);
        if ($purpose === null) {
            return false;
        }

        return CommunicationConsent::where('team_id', $event->team_id)
            ->where('cliente_id', $event->cliente_id)
            ->where('channel', $channel)
            ->where('purpose', $purpose->value)
            ->where('contact_hash', $this->contactHash($contact))
            ->whereNull('revoked_at')
            ->exists();
    }

    public function render(
        CommunicationRule $rule,
        CommunicationEvent $event,
        Cliente $client,
        ?NotificationTemplateVersion $version = null,
        ?Credito $credit = null,
    ): array {
        $variables = $this->events->resolveVariables($event, $client, $credit);
        $driver = $this->channels->get($rule->channel);
        if ($driver->usesGlobalTemplates()) {
            $version ??= $rule->notificationTemplate?->activeVersion;
            if (! $version) {
                throw ValidationException::withMessages(['notification_template_id' => 'Seleccione una plantilla global con una versión activa.']);
            }

            return app(NotificationContent::class)->render($version->toArray(), $variables, $rule->channel, $event->event_type);
        }

        $subject = (string) ($rule->subject ?? '');
        $body = (string) $rule->body;
        foreach (['subject' => $subject, 'body' => $body] as $field => $text) {
            $this->events->assertValidPlaceholders($text, $event->event_type, $rule->channel, $field, strictBraces: false);
        }

        $allowedKeys = $this->events->allowedVariableKeys($event->event_type, $rule->channel);
        $filteredVariables = array_intersect_key($variables, array_flip($allowedKeys));
        if ($allowedKeys !== []) {
            $pattern = '/\{('.implode('|', array_map(static fn (string $key): string => preg_quote($key, '/'), $allowedKeys)).')\}/u';
            preg_match_all($pattern, $subject."\n".$body, $matches);
            foreach (array_unique($matches[1]) as $key) {
                if (! isset($filteredVariables[$key]) || trim((string) $filteredVariables[$key]) === '') {
                    throw ValidationException::withMessages(['body' => 'Falta un dato requerido por la plantilla. Revise los datos del cliente, crédito y evento.']);
                }
            }
        }

        $values = [];
        foreach ($allowedKeys as $key) {
            $values['{'.$key.'}'] = (string) ($filteredVariables[$key] ?? '');
        }

        return ['subject' => strtr($subject, $values), 'body' => strtr($body, $values), 'variables' => $filteredVariables];
    }

    private function audit(ActivityEvent $event, Model $subject, int $teamId, ?int $sucursalId, ?User $actor = null): void
    {
        $this->activity->log(
            $event,
            $event->label(),
            $subject,
            ['state' => $subject->status ?? ($subject->revoked_at ? 'revoked' : 'granted')],
            causer: $actor,
            teamId: $teamId,
            sucursalId: $sucursalId,
            inheritActorContext: false,
        );
    }
}
