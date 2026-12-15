<?php

namespace App\Services\Communications;

use App\Enums\ActivityEvent;
use App\Mail\CommunicationMail;
use App\Models\CommunicationChannel;
use App\Models\User;
use App\Services\ActivityLogService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Isolated manual email test mode aligned with SmsTestService (ADR 0056 / ADR 0057).
 * Allows controlled tests in local/qa when the email channel is in testing or approved eligibility
 * without requiring the channel to be enabled for automated rules.
 */
final class EmailTestService
{
    public function __construct(
        private EmailConfiguration $configuration,
        private CommunicationTestPreviewService $previewService,
        private ActivityLogService $activity,
    ) {}

    public function authorizedRecipient(): ?string
    {
        $raw = config('comunicaciones.test_recipient');
        if (! is_string($raw)) {
            return null;
        }

        $recipient = trim($raw);
        if (
            $recipient === ''
            || mb_strlen($recipient) > 255
            || preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $recipient) === 1
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        ) {
            return null;
        }

        return $recipient;
    }

    /**
     * Read-only state for the Pruebas tab. Never performs SMTP/HTTP or DB writes.
     *
     * @return array<string, mixed>
     */
    public function stateForTeam(int $teamId, bool $canTest): array
    {
        $channel = CommunicationChannel::where('team_id', $teamId)->where('channel', 'email')->first();
        $presence = $this->configuration->presence();
        $controlledTestsEnabled = ! app()->isProduction() && config('comunicaciones.controlled_tests_enabled') === true;
        $authorizedRecipient = $this->authorizedRecipient();
        $hasRecipient = $authorizedRecipient !== null;

        $blockers = [];
        $channelSetupRequired = false;

        if ($channel === null) {
            $blockers[] = 'Primero guarda el canal de correo en la pestaña Canales.';
            $channelSetupRequired = true;
        } elseif ($channel->eligibility === 'rejected') {
            $blockers[] = 'El uso del canal de correo está rechazado; no se permiten envíos de prueba.';
        } elseif (! in_array($channel->eligibility, ['testing', 'approved'], true)) {
            $blockers[] = 'Marca el canal de correo como «En preparación para pruebas» o «Aprobado» en la pestaña Canales antes de enviar un correo de prueba.';
            $channelSetupRequired = true;
        }

        if (! $presence['service']) {
            $blockers[] = 'Falta conectar el servicio de correo.';
        }
        if (! $presence['sender']) {
            $blockers[] = 'Falta configurar una dirección de envío válida para el correo.';
        }
        if (! $controlledTestsEnabled) {
            $blockers[] = 'Las pruebas de correo están desactivadas en el sistema.';
        } elseif (! $hasRecipient) {
            $blockers[] = 'Falta configurar un destinatario autorizado para pruebas de correo.';
        }

        return [
            'can_send' => $blockers === [],
            'blockers' => $blockers,
            'channel_setup_required' => $channelSetupRequired,
            'controlled_tests_enabled' => $controlledTestsEnabled,
            'recipient' => $canTest && $controlledTestsEnabled && $hasRecipient ? $authorizedRecipient : null,
            'default_subject' => CommunicationTestPreviewService::EMAIL_DEFAULT_SUBJECT,
            'default_body' => CommunicationTestPreviewService::EMAIL_DEFAULT_BODY,
            'from_name' => $this->configuration->resolveFromName($channel),
            'reply_to' => $this->configuration->resolveReplyTo($channel),
        ];
    }

    /**
     * Execute a controlled email test to the authorized test recipient.
     *
     * @return array{result: string, source: string, template_name: ?string}
     */
    public function execute(User $actor, string $recipient, ?int $templateId = null, string $renderMode = 'sample'): array
    {
        if (app()->isProduction() || config('comunicaciones.controlled_tests_enabled') !== true) {
            throw ValidationException::withMessages([
                'recipient' => 'Las pruebas de correo están desactivadas en el sistema.',
            ]);
        }

        $configuredRecipient = $this->authorizedRecipient();
        if (
            $configuredRecipient === null
            || ! hash_equals(mb_strtolower($configuredRecipient), mb_strtolower(trim($recipient)))
            || ! $this->configuration->configured()
        ) {
            throw ValidationException::withMessages([
                'recipient' => 'Falta configurar el servicio de correo y el destinatario de prueba autorizado antes de enviar.',
            ]);
        }

        $channel = CommunicationChannel::where('team_id', $actor->current_team_id)
            ->where('channel', 'email')
            ->first();

        if ($channel === null) {
            throw ValidationException::withMessages([
                'channel' => 'Primero guarda el canal de correo en la pestaña Canales.',
            ]);
        }

        if ($channel->eligibility === 'rejected') {
            throw ValidationException::withMessages([
                'channel' => 'El uso del canal de correo está rechazado; no se permiten envíos de prueba.',
            ]);
        }

        if (! in_array($channel->eligibility, ['testing', 'approved'], true)) {
            throw ValidationException::withMessages([
                'channel' => 'Marca el canal de correo como «En preparación para pruebas» o «Aprobado» en la pestaña Canales antes de enviar un correo de prueba.',
            ]);
        }

        $resolved = $this->previewService->resolveForEmail($templateId, $renderMode);

        try {
            Mail::to(trim($recipient))->send(new CommunicationMail(
                $resolved['subject'],
                $resolved['body'],
                (string) $this->configuration->fromAddress(),
                $resolved['format'],
                $this->configuration->resolveFromName($channel),
                $this->configuration->resolveReplyTo($channel),
            ));
            $result = 'accepted';
        } catch (Throwable) {
            $result = 'uncertain';
        }

        $metadata = [
            'state' => $resolved['source'] === 'template' ? 'test_template' : 'test',
            'result' => $result,
        ];
        if ($resolved['template_version_id'] !== null) {
            $metadata['related'] = [
                'type' => 'notification_template_version',
                'id' => $resolved['template_version_id'],
            ];
        }

        $this->activity->log(
            ActivityEvent::CommunicationTestSent,
            'Prueba técnica de canal realizada',
            $channel,
            $metadata,
            causer: $actor,
            teamId: $channel->team_id,
            sucursalId: $actor->current_sucursal_id,
            inheritActorContext: false,
        );

        return [
            'result' => $result,
            'source' => $resolved['source'],
            'template_name' => $resolved['template_name'],
        ];
    }
}
