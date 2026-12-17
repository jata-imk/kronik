<?php

namespace App\Services\Communications;

use App\Models\CommunicationChannel;
use App\Models\CommunicationRule;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\TemplateHtmlView;
use Illuminate\Validation\ValidationException;

/**
 * Shared read-only preview and content resolution for the Pruebas tab.
 * Uses only fixed defaults, synthetic sample values, or literal placeholders (never real clients).
 */
final class CommunicationTestPreviewService
{
    public const EMAIL_DEFAULT_SUBJECT = 'Correo de prueba de Kronik';

    public const EMAIL_DEFAULT_BODY = 'Este es un correo de prueba enviado desde Kronik. No contiene datos de clientes.';

    public const MAX_SMS_SEGMENTS = 2;

    public function __construct(
        private NotificationContent $content,
        private SmsText $smsText,
        private TemplateHtmlView $htmlView,
        private EmailConfiguration $emailConfiguration,
        private CommunicationEventCatalog $events,
    ) {}

    /**
     * @return array{source: string, subject: string, body: string, format: string, html: string, template_id: ?int, template_version_id: ?int, template_name: ?string, template_version_number: ?int}
     */
    public function resolveForEmail(?int $templateId, string $renderMode = 'sample'): array
    {
        if ($templateId === null) {
            return [
                'source' => 'default',
                'subject' => self::EMAIL_DEFAULT_SUBJECT,
                'body' => self::EMAIL_DEFAULT_BODY,
                'format' => 'text',
                'html' => $this->htmlView->render('<p style="white-space:pre-wrap">'.e(self::EMAIL_DEFAULT_BODY).'</p>'),
                'template_id' => null,
                'template_version_id' => null,
                'template_name' => null,
                'template_version_number' => null,
            ];
        }

        [$template, $version] = $this->findActiveTemplate($templateId, 'email');
        $rendered = $this->content->render(
            $version->toArray(),
            $this->variablesForMode($renderMode, $template->event_type, 'email'),
            'email',
            $template->event_type,
        );
        $format = $rendered['format'] ?? 'text';
        $html = $this->htmlView->render(
            $format === 'html'
                ? $rendered['body']
                : '<p style="white-space:pre-wrap">'.e($rendered['body']).'</p>',
        );

        return [
            'source' => 'template',
            'subject' => (string) ($rendered['subject'] ?? ''),
            'body' => (string) $rendered['body'],
            'format' => $format,
            'html' => $html,
            'template_id' => $template->id,
            'template_version_id' => $version->id,
            'template_name' => $template->name,
            'template_version_number' => $version->number,
        ];
    }

    /**
     * @return array{source: string, body: string, format: string, measurement: array{encoding: string, units: int, segments: int, max_segments: int, exceeds_limit: bool}, template_id: ?int, template_version_id: ?int, template_name: ?string, template_version_number: ?int}
     */
    public function resolveForSms(?int $templateId, string $renderMode = 'sample'): array
    {
        if ($templateId === null) {
            $body = SmsTestService::TEST_MESSAGE;

            return [
                'source' => 'default',
                'body' => $body,
                'format' => 'text',
                'measurement' => $this->measureSms($body),
                'template_id' => null,
                'template_version_id' => null,
                'template_name' => null,
                'template_version_number' => null,
            ];
        }

        [$template, $version] = $this->findActiveTemplate($templateId, 'sms');
        $rendered = $this->content->render(
            $version->toArray(),
            $this->variablesForMode($renderMode, $template->event_type, 'sms'),
            'sms',
            $template->event_type,
        );
        $body = (string) $rendered['body'];

        return [
            'source' => 'template',
            'body' => $body,
            'format' => 'text',
            'measurement' => $this->measureSms($body),
            'template_id' => $template->id,
            'template_version_id' => $version->id,
            'template_name' => $template->name,
            'template_version_number' => $version->number,
        ];
    }

    /**
     * Read-only preview for the team's WhatsApp rules without contacting Meta or querying clients.
     *
     * @return array<string, mixed>
     */
    public function previewForWhatsApp(int $teamId, ?string $eventType = null, string $renderMode = 'sample'): array
    {
        $rules = CommunicationRule::where('team_id', $teamId)
            ->where('channel', 'whatsapp')
            ->orderBy('event_type')
            ->get();

        $availableEvents = $rules->pluck('event_type')->values()->all();
        $rule = $eventType !== null
            ? $rules->firstWhere('event_type', $eventType)
            : $rules->first();

        if ($rule === null) {
            return [
                'channel' => 'whatsapp',
                'available' => false,
                'source' => 'rule',
                'render_mode' => $renderMode,
                'event_type' => $eventType,
                'available_events' => $availableEvents,
                'format' => 'text',
                'subject' => null,
                'body' => '',
                'html' => null,
                'measurement' => null,
                'meta_template' => null,
                'notice' => 'No hay una regla de WhatsApp guardada para mostrar vista previa. Configura una regla en la pestaña Reglas para revisar su texto de ejemplo.',
            ];
        }

        $variables = $this->variablesForMode($renderMode, $rule->event_type, 'whatsapp');
        $tokens = [];
        foreach ($variables as $key => $value) {
            $tokens['{'.$key.'}'] = $value;
        }
        $body = strtr((string) $rule->body, $tokens);

        return [
            'channel' => 'whatsapp',
            'available' => true,
            'source' => 'rule',
            'render_mode' => $renderMode,
            'event_type' => $rule->event_type,
            'available_events' => $availableEvents,
            'format' => 'text',
            'subject' => null,
            'body' => $body,
            'html' => null,
            'measurement' => null,
            'meta_template' => [
                'name' => $rule->external_template_name,
                'locale' => $rule->external_template_locale,
                'status' => $rule->external_template_status,
            ],
            'notice' => 'Vista previa de solo lectura basada en la regla de WhatsApp del equipo, sin datos reales de clientes. No envía mensajes ni consulta Meta.',
        ];
    }

    /**
     * @param  array{channel: string, source_mode?: string, notification_template_id?: ?int, render_mode?: ?string, event_type?: ?string}  $input
     * @return array<string, mixed>
     */
    public function preview(User $actor, array $input): array
    {
        $channel = $input['channel'];
        $renderMode = $input['render_mode'] ?? 'sample';
        $sourceMode = $input['source_mode'] ?? 'default';
        $templateId = $sourceMode === 'template' ? ($input['notification_template_id'] ?? null) : null;

        if ($channel === 'whatsapp') {
            return $this->previewForWhatsApp($actor->current_team_id, $input['event_type'] ?? null, $renderMode);
        }

        if ($sourceMode === 'template' && $templateId === null) {
            throw ValidationException::withMessages([
                'notification_template_id' => 'Selecciona una plantilla activa compatible para mostrar la vista previa.',
            ]);
        }

        if ($channel === 'email') {
            $resolved = $this->resolveForEmail($templateId, $renderMode);
            $channelRecord = CommunicationChannel::where('team_id', $actor->current_team_id)
                ->where('channel', 'email')
                ->first();

            return [
                'channel' => 'email',
                'available' => true,
                'source' => $resolved['source'],
                'render_mode' => $renderMode,
                'format' => $resolved['format'],
                'subject' => $resolved['subject'],
                'body' => $resolved['body'],
                'html' => $resolved['html'],
                'measurement' => null,
                'envelope' => [
                    'from_name' => $this->emailConfiguration->resolveFromName($channelRecord),
                    'reply_to' => $this->emailConfiguration->resolveReplyTo($channelRecord),
                ],
                'template' => $resolved['template_id'] !== null ? [
                    'id' => $resolved['template_id'],
                    'name' => $resolved['template_name'],
                    'version_number' => $resolved['template_version_number'],
                ] : null,
                'notice' => $resolved['source'] === 'template'
                    ? ($renderMode === 'placeholders'
                        ? 'Vista previa con marcadores sin sustituir. No consulta clientes reales ni realiza envíos.'
                        : 'Vista previa con datos de ejemplo ficticios. No consulta clientes reales ni realiza envíos.')
                    : 'Vista previa del mensaje fijo de prueba. No contiene datos de clientes ni activa envíos automáticos.',
            ];
        }

        if ($channel !== 'sms') {
            throw ValidationException::withMessages([
                'channel' => 'Este canal no cuenta con vista previa de pruebas.',
            ]);
        }

        $resolved = $this->resolveForSms($templateId, $renderMode);

        return [
            'channel' => 'sms',
            'available' => true,
            'source' => $resolved['source'],
            'render_mode' => $renderMode,
            'format' => 'text',
            'subject' => null,
            'body' => $resolved['body'],
            'html' => null,
            'measurement' => $resolved['measurement'],
            'envelope' => null,
            'template' => $resolved['template_id'] !== null ? [
                'id' => $resolved['template_id'],
                'name' => $resolved['template_name'],
                'version_number' => $resolved['template_version_number'],
            ] : null,
            'notice' => $resolved['source'] === 'template'
                ? ($renderMode === 'placeholders'
                    ? 'Vista previa con marcadores sin sustituir. Los segmentos definitivos dependen de los datos reales y no pueden superar 2 segmentos.'
                    : 'Vista previa con datos de ejemplo ficticios. No consulta clientes reales ni consume saldo.')
                : 'Vista previa del mensaje fijo de prueba SMS. No contiene datos de clientes ni consume saldo.',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function variablesForMode(string $renderMode, ?string $eventType = null, ?string $channel = null): array
    {
        return $renderMode === 'placeholders'
            ? $this->events->placeholderVariables($eventType, $channel)
            : $this->events->sampleVariables($eventType, $channel);
    }

    /**
     * @return array{0: NotificationTemplate, 1: \App\Models\NotificationTemplateVersion}
     */
    private function findActiveTemplate(int $templateId, string $expectedChannel): array
    {
        $template = NotificationTemplate::with('activeVersion')->find($templateId);
        if (! $template || $template->channel !== $expectedChannel || ! $template->activeVersion) {
            throw ValidationException::withMessages([
                'notification_template_id' => 'Selecciona una plantilla activa compatible con este canal.',
            ]);
        }

        return [$template, $template->activeVersion];
    }

    /**
     * @return array{encoding: string, units: int, segments: int, max_segments: int, exceeds_limit: bool}
     */
    private function measureSms(string $body): array
    {
        $measured = $this->smsText->measure($body, true);
        $segments = (int) $measured['segments'];

        return [
            'encoding' => (string) $measured['encoding'],
            'units' => (int) $measured['units'],
            'segments' => $segments,
            'max_segments' => self::MAX_SMS_SEGMENTS,
            'exceeds_limit' => $segments < 1 || $segments > self::MAX_SMS_SEGMENTS,
        ];
    }
}
