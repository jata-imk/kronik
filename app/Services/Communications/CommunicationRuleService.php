<?php

namespace App\Services\Communications;

use App\Enums\ActivityEvent;
use App\Models\CommunicationDelivery;
use App\Models\CommunicationRule;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CommunicationRuleService
{
    public function __construct(
        private ChannelRegistry $channels,
        private CommunicationEventCatalog $events,
    ) {}

    public function save(array $data, User $actor): void
    {
        $driver = $this->channels->get((string) $data['channel']);

        DB::transaction(function () use ($data, $actor, $driver) {
            $lookup = ['team_id' => $actor->current_team_id, 'event_type' => $data['event_type'], 'channel' => $driver->key()];
            $prior = CommunicationRule::where($lookup)->first();
            // All paths acquire template locks before rule/delivery locks.
            $ids = array_filter([$prior?->notification_template_id, $data['notification_template_id'] ?? null]);
            $locked = NotificationTemplate::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $rule = CommunicationRule::where($lookup)->lockForUpdate()->first() ?? new CommunicationRule($lookup);
            $data['enabled'] ??= $rule->enabled ?? false;
            $old = $rule->exists ? $rule->only(['subject', 'body', 'external_template_name', 'external_template_locale', 'notification_template_id']) : null;

            if ($driver->usesGlobalTemplates()) {
                $template = $locked->get($data['notification_template_id'] ?? null);
                if (
                    ($template && ($template->channel !== $driver->key() || $template->event_type !== $data['event_type']))
                    || ($data['enabled'] && (! $template || ! $template->activeVersion()->lockForUpdate()->first()))
                ) {
                    throw ValidationException::withMessages(['notification_template_id' => 'Seleccione una plantilla global compatible con una versión activa.']);
                }
                $data = Arr::except($data, ['body', 'subject', 'external_template_name', 'external_template_locale', 'external_template_status']);
                $data['body'] = '';
                $data['subject'] = null;
            } else {
                foreach (['subject' => (string) ($data['subject'] ?? ''), 'body' => (string) ($data['body'] ?? '')] as $field => $text) {
                    $this->events->assertValidPlaceholders($text, $data['event_type'], $driver->key(), $field, strictBraces: false);
                }
                $data['notification_template_id'] = null;
            }

            if (! $this->events->supportsLeadDays($data['event_type'])) {
                $data['lead_days'] = config('comunicaciones.default_lead_days');
            }

            $rule->fill($data);
            $changed = $old && $old !== $rule->only(array_keys($old));
            if ($changed) {
                $rule->template_version++;
            }
            $rule->save();
            if ($changed && $driver->usesGlobalTemplates()) {
                app(NotificationTemplateService::class)->cancelPending(
                    CommunicationDelivery::where('team_id', $rule->team_id)
                        ->where('channel', $rule->channel)
                        ->whereHas('event', fn ($q) => $q->where('event_type', $rule->event_type)),
                );
            }
            $this->audit($rule, $actor);
        });
    }

    public function setEnabled(string $event, string $channel, bool $enabled, User $actor): void
    {
        $driver = $this->channels->get($channel);

        DB::transaction(function () use ($event, $driver, $enabled, $actor) {
            $lookup = ['team_id' => $actor->current_team_id, 'event_type' => $event, 'channel' => $driver->key()];
            $needsTemplate = $enabled && $driver->usesGlobalTemplates();
            $templateId = $needsTemplate ? CommunicationRule::where($lookup)->value('notification_template_id') : null;
            $template = $templateId ? NotificationTemplate::lockForUpdate()->find($templateId) : null;
            $rule = CommunicationRule::where($lookup)->lockForUpdate()->firstOrFail();
            if ($needsTemplate && (! $template || $template->id !== (int) $rule->notification_template_id
                || $template->channel !== $driver->key() || $template->event_type !== $event
                || ! $template->activeVersion()->lockForUpdate()->first())) {
                throw ValidationException::withMessages(['notification_template_id' => 'Selecciona una plantilla global compatible con una versión activa.']);
            }
            if ($rule->enabled !== $enabled) {
                $rule->update(['enabled' => $enabled]);
                $this->audit($rule, $actor);
            }
        });
    }

    private function audit(CommunicationRule $rule, User $actor): void
    {
        app(ActivityLogService::class)->log(
            ActivityEvent::CommunicationRuleConfigured,
            'Regla de comunicación configurada',
            $rule,
            ['state' => $rule->enabled ? 'enabled' : 'disabled'],
            $actor,
            $rule->team_id,
            $actor->current_sucursal_id,
            inheritActorContext: false,
        );
    }
}
