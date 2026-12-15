<?php

namespace App\Services\Communications;

use App\Enums\ActivityEvent;
use App\Models\CommunicationChannel;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CommunicationChannelService
{
    public function __construct(
        private ActivityLogService $activity,
        private ChannelRegistry $channels,
    ) {}

    public function configure(array $data, User $actor): CommunicationChannel
    {
        $teamId = $actor->current_team_id;
        $driver = $this->channels->get((string) $data['channel']);

        return DB::transaction(function () use ($data, $teamId, $actor, $driver) {
            $key = ['team_id' => $teamId, 'channel' => $driver->key()];
            $item = CommunicationChannel::where($key)->lockForUpdate()->first() ?? new CommunicationChannel($key);
            $enabled = $data['enabled'] ?? $item->enabled ?? false;
            if ($enabled && $data['eligibility'] !== 'approved') {
                throw ValidationException::withMessages(['enabled' => 'Aprueba el uso del canal antes de activarlo.']);
            }

            $driver->applyConfiguration($item, $data);
            $item->eligibility = $data['eligibility'];
            $item->eligibility_reference = $data['eligibility_reference'] ?? null;
            $item->enabled = $enabled;

            if ($item->enabled) {
                $driver->validateActivation($item);
            }

            $this->persist($item, $actor);

            return $item;
        });
    }

    public function setEnabled(string $channel, bool $enabled, User $actor): void
    {
        $driver = $this->channels->get($channel);

        DB::transaction(function () use ($driver, $enabled, $actor) {
            $item = CommunicationChannel::where('team_id', $actor->current_team_id)
                ->where('channel', $driver->key())->lockForUpdate()->firstOrFail();
            if ($enabled) {
                if ($item->eligibility !== 'approved' || ! filled($item->eligibility_reference)) {
                    throw ValidationException::withMessages(['enabled' => 'Aprueba el uso del canal antes de activarlo.']);
                }
                $driver->validateActivation($item);
            }
            if ($item->enabled !== $enabled) {
                $item->enabled = $enabled;
                $this->persist($item, $actor);
            }
        });
    }

    private function persist(CommunicationChannel $item, User $actor): void
    {
        $isNew = ! $item->exists;
        $changedFields = array_values(array_diff(array_keys($item->getDirty()), ['created_at', 'updated_at']));
        if (! $isNew && $changedFields === []) {
            return;
        }
        $item->save();
        $metadata = [
            'state' => $item->enabled ? 'enabled' : 'disabled',
            'provider' => $item->provider,
        ];
        if ($changedFields !== []) {
            $metadata['changed_fields'] = $changedFields;
        }
        $this->activity->log(
            ActivityEvent::CommunicationChannelConfigured,
            'Canal de comunicación configurado',
            $item,
            $metadata,
            causer: $actor,
            teamId: $item->team_id,
            sucursalId: $actor->current_sucursal_id,
            inheritActorContext: false,
        );
    }
}
