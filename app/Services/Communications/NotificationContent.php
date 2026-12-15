<?php

namespace App\Services\Communications;

use App\Services\Documentos\CompiladorPlantillaDocumento;
use Illuminate\Validation\ValidationException;

final class NotificationContent
{
    public function __construct(
        private CompiladorPlantillaDocumento $compiler,
        private CommunicationEventCatalog $events,
        private ChannelRegistry $channels,
    ) {}

    public function content(string $channel, array $data, ?string $eventType = null): array
    {
        $format = $data['format'] ?? 'text';
        $body = (string) ($data['body'] ?? '');
        $subject = $channel === 'email' ? (string) ($data['subject'] ?? '') : null;
        if (
            ! in_array($channel, $this->channels->templateChannelKeys(), true)
            || ! in_array($format, ['text', 'html'], true)
            || ($channel === 'sms' && $format !== 'text')
        ) {
            throw ValidationException::withMessages(['format' => 'Seleccione un formato válido para este canal. SMS solo admite texto plano.']);
        }

        $resolvedEvent = $eventType ?? (isset($data['event_type']) && is_string($data['event_type']) ? $data['event_type'] : null);

        foreach (['body' => $body, 'subject' => $subject ?? ''] as $field => $text) {
            $this->events->assertValidPlaceholders($text, $resolvedEvent, $channel, $field);
        }

        if ($format === 'html') {
            // Notification mail supports rich text, not private document images or pagination.
            if (preg_match('/<img\b|document-page-break/i', $body)) {
                throw ValidationException::withMessages(['body' => 'El correo admite formato de texto, sin imágenes ni saltos de página.']);
            }
            $body = $this->compiler->sanitize($body);
        }

        $visible = $format === 'html' ? html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8') : $body;
        if (trim(str_replace(["\xc2\xa0", "\xe2\x80\x8b"], '', $visible)) === '' || mb_strlen($body) > ($format === 'html' ? 200000 : 2000)) {
            throw ValidationException::withMessages(['body' => 'Escriba un contenido válido dentro de la longitud permitida.']);
        }
        if ($channel === 'email' && (trim($subject ?? '') === '' || mb_strlen($subject) > 160)) {
            throw ValidationException::withMessages(['subject' => 'Escriba el asunto del correo, de hasta 160 caracteres.']);
        }

        return [
            'format' => $format,
            'subject' => $subject,
            'body' => $body,
            'content_hash' => hash('sha256', json_encode([$format, $subject, $body], JSON_THROW_ON_ERROR)),
        ];
    }

    public function render(array $content, array $variables, ?string $channel = null, ?string $eventType = null): array
    {
        $subject = (string) ($content['subject'] ?? '');
        $body = (string) $content['body'];
        $allowedKeys = $channel !== null
            ? $this->events->allowedVariableKeys($eventType, $channel)
            : $this->events->allVariableKeys();

        if ($channel !== null) {
            foreach (['body' => $body, 'subject' => $subject] as $field => $text) {
                $this->events->assertValidPlaceholders($text, $eventType, $channel, $field);
            }
        }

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

        $tokens = [];
        $htmlTokens = [];
        foreach ($allowedKeys as $key) {
            $tokens['{'.$key.'}'] = (string) ($filteredVariables[$key] ?? '');
            $htmlTokens['{'.$key.'}'] = '{{'.$key.'}}';
        }

        if (($content['format'] ?? 'text') === 'html') {
            $html = strtr($body, $htmlTokens);
            $body = $this->compiler->render($html, $filteredVariables);
        } else {
            $body = strtr($body, $tokens);
        }

        return [
            'subject' => strtr($subject, $tokens),
            'body' => $body,
            'format' => $content['format'] ?? 'text',
            'variables' => $filteredVariables,
        ];
    }

    public function preview(string $channel, array $data, ?string $eventType = null): array
    {
        $resolvedEvent = $eventType ?? (isset($data['event_type']) && is_string($data['event_type']) ? $data['event_type'] : null);
        $rendered = $this->render(
            $this->content($channel, $data, $resolvedEvent),
            $this->events->sampleVariables($resolvedEvent, $channel),
            $channel,
            $resolvedEvent,
        );

        return [
            ...$rendered,
            'measurement' => $channel === 'sms' ? app(SmsText::class)->measure($rendered['body'], true) : null,
            'notice' => 'Vista previa estimada con datos de ejemplo. No genera envíos ni documentos.',
        ];
    }
}
