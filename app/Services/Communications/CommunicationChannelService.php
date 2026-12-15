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
    public function __construct(private ActivityLogService $activity) {}

    public function configure(array $data, User $actor): CommunicationChannel
    {
        $teamId = $actor->current_team_id;
        $this->validateSender($data['channel'], $data['sender'] ?? null);
        if ($data['channel'] === 'email') {
            if (($data['sender'] ?? null) !== null) {
                throw ValidationException::withMessages(['sender' => 'La dirección de envío de correo se configura fuera de este formulario.']);
            }
            if (($data['secret'] ?? null) !== null) {
                throw ValidationException::withMessages(['secret' => 'La conexión del servicio de correo no se modifica desde este formulario.']);
            }
        }
        if ($data['channel'] === 'sms') {
            if (($data['sender'] ?? null) !== null) {
                throw ValidationException::withMessages(['sender' => 'El remitente SMS no se modifica desde este formulario.']);
            }
            if (($data['secret'] ?? null) !== null) {
                throw ValidationException::withMessages(['secret' => 'La conexión SMS no se modifica desde este formulario.']);
            }
        }
        [$fromName, $replyTo] = $this->normalizeEmailIdentity($data['channel'], $data);

        return DB::transaction(function () use ($data, $teamId, $actor, $fromName, $replyTo) {
            $key = ['team_id' => $teamId, 'channel' => $data['channel']];
            $item = CommunicationChannel::where($key)->lockForUpdate()->first() ?? new CommunicationChannel($key);
            $enabled = $data['enabled'] ?? $item->enabled ?? false;
            if ($enabled && $data['eligibility'] !== 'approved') {
                throw ValidationException::withMessages(['enabled' => 'Aprueba el uso del canal antes de activarlo.']);
            }
            if ($data['channel'] === 'sms' && $item->exists && ($item->provider !== 'labsmobile' || $item->getRawOriginal('secret') !== null)) {
                throw ValidationException::withMessages(['channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.']);
            }
            $previousSender = $item->sender;
            $item->provider = match ($data['channel']) {
                'email' => 'smtp', 'sms' => 'labsmobile', 'whatsapp' => 'meta_cloud'
            };
            $item->sender = $data['channel'] === 'whatsapp' ? $data['sender'] : null;
            $item->from_name = $fromName;
            $item->reply_to = $replyTo;
            $item->eligibility = $data['eligibility'];
            $item->eligibility_reference = $data['eligibility_reference'] ?? null;
            $item->enabled = $enabled;
            if ($data['channel'] === 'whatsapp' && filled($data['secret'] ?? null)) {
                $json = json_decode($data['secret'], true);
                $valid = is_array($json) && filled($json['token'] ?? null) && filled($json['api_version'] ?? null)
                    && filled($json['phone_number_id'] ?? null) && filled($json['waba_id'] ?? null) && filled($json['app_secret'] ?? null)
                    && filled($json['verify_token'] ?? null) && (string) $json['phone_number_id'] === $data['sender'];
                if (! $valid) {
                    throw ValidationException::withMessages(['secret' => 'La configuración del proveedor está incompleta o no coincide con el remitente.']);
                }
                if ($data['channel'] === 'whatsapp' && (! preg_match('/\Av\d+\.\d+\z/', $json['api_version'])
                    || ! ctype_digit((string) $json['waba_id']) || ! ctype_digit((string) $json['phone_number_id']))) {
                    throw ValidationException::withMessages(['secret' => 'Los datos de conexión de WhatsApp no tienen un formato válido.']);
                }
                $item->secret = $data['secret'];
                $item->checked_at = null;
            }
            if ($previousSender !== $item->sender && $item->channel === 'whatsapp') {
                if (filled($item->secret)) {
                    $this->validateMetaSender($item);
                }
                $item->checked_at = null;
            }
            if ($item->enabled) {
                $this->validateActivation($item);
            }
            $this->persist($item, $actor);

            return $item;
        });

    }

    public function setEnabled(string $channel, bool $enabled, User $actor): void
    {
        DB::transaction(function () use ($channel, $enabled, $actor) {
            $item = CommunicationChannel::where('team_id', $actor->current_team_id)
                ->where('channel', $channel)->lockForUpdate()->firstOrFail();
            if ($enabled) {
                if ($item->eligibility !== 'approved' || ! filled($item->eligibility_reference)) {
                    throw ValidationException::withMessages(['enabled' => 'Aprueba el uso del canal antes de activarlo.']);
                }
                if ($channel === 'sms' && ($item->provider !== 'labsmobile' || $item->getRawOriginal('secret') !== null)) {
                    throw ValidationException::withMessages(['channel' => 'Hay una configuración SMS anterior que debe retirarse antes de continuar.']);
                }
                $this->validateSender($channel, $item->sender);
                $this->validateActivation($item);
            }
            if ($item->enabled !== $enabled) {
                $item->enabled = $enabled;
                $this->persist($item, $actor);
            }
        });
    }

    private function validateSender(string $channel, ?string $sender): void
    {
        if ($channel === 'whatsapp' && ! ctype_digit($sender ?? '')) {
            throw ValidationException::withMessages(['sender' => 'Indica el ID numérico del teléfono de WhatsApp Business.']);
        }
    }

    /** @return array{0: ?string, 1: ?string} */
    private function normalizeEmailIdentity(string $channel, array $data): array
    {
        if ($channel !== 'email') {
            if (($data['from_name'] ?? null) !== null && $data['from_name'] !== '') {
                throw ValidationException::withMessages(['from_name' => 'El nombre visible del remitente solo aplica al canal de correo.']);
            }
            if (($data['reply_to'] ?? null) !== null && $data['reply_to'] !== '') {
                throw ValidationException::withMessages(['reply_to' => 'El correo para respuestas solo aplica al canal de correo.']);
            }

            return [null, null];
        }

        $rawFromName = $data['from_name'] ?? null;
        if ($rawFromName !== null && ! is_string($rawFromName)) {
            throw ValidationException::withMessages(['from_name' => 'El campo nombre visible del remitente debe ser texto.']);
        }
        $fromName = is_string($rawFromName) ? trim($rawFromName) : null;
        $fromName = $fromName === '' ? null : $fromName;
        if ($fromName !== null && (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $fromName) === 1 || mb_strlen($fromName) > 120)) {
            throw ValidationException::withMessages(['from_name' => 'El nombre visible del remitente no puede contener saltos de línea, caracteres de control ni exceder 120 caracteres.']);
        }

        $rawReplyTo = $data['reply_to'] ?? null;
        if ($rawReplyTo !== null && ! is_string($rawReplyTo)) {
            throw ValidationException::withMessages(['reply_to' => 'El campo correo para respuestas debe ser texto.']);
        }
        $replyTo = is_string($rawReplyTo) ? mb_strtolower(trim($rawReplyTo)) : null;
        $replyTo = $replyTo === '' ? null : $replyTo;
        if ($replyTo !== null && (mb_strlen($replyTo) > 255 || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $replyTo) === 1 || filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false)) {
            throw ValidationException::withMessages(['reply_to' => 'Indica un correo para respuestas válido o deja el campo vacío.']);
        }

        return [$fromName, $replyTo];
    }

    private function validateActivation(CommunicationChannel $item): void
    {
        if ($item->channel === 'email' && ! app(EmailConfiguration::class)->configured()) {
            throw ValidationException::withMessages(['channel' => 'Completa la conexión y la dirección de envío del servicio de correo antes de activar el canal.']);
        }
        if ($item->channel === 'whatsapp') {
            if (! $item->secret) {
                throw ValidationException::withMessages(['secret' => 'Faltan las credenciales del proveedor.']);
            }
            $this->validateMetaSender($item);
        }
        if ($item->channel === 'sms' && ! app(LabsMobileConfiguration::class)->configured()) {
            throw ValidationException::withMessages(['channel' => 'Completa la conexión y el remitente del servicio SMS antes de activar el canal.']);
        }
    }

    private function validateMetaSender(CommunicationChannel $item): void
    {
        if (! $item->metaSenderMatchesCredentials()) {
            throw ValidationException::withMessages([
                'sender' => 'El número remitente de WhatsApp debe coincidir con la cuenta conectada.',
            ]);
        }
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
        $this->activity->log(ActivityEvent::CommunicationChannelConfigured, 'Canal de comunicación configurado', $item,
            $metadata,
            causer: $actor, teamId: $item->team_id, sucursalId: $actor->current_sucursal_id, inheritActorContext: false);
    }
}
