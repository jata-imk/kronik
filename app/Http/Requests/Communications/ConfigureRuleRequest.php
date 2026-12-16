<?php

namespace App\Http\Requests\Communications;

use App\Services\Communications\ChannelRegistry;
use App\Services\Communications\CommunicationEventCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfigureRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage comunicaciones') && $this->user()?->current_team_id !== null;
    }

    public function attributes(): array
    {
        return ['notification_template_id' => 'plantilla global'];
    }

    public function rules(): array
    {
        $channels = app(ChannelRegistry::class);
        $events = app(CommunicationEventCatalog::class);

        if ($this->isMethod('PATCH')) {
            return [
                'team_id' => ['required', 'integer', Rule::in([$this->user()->current_team_id])],
                'event_type' => ['required', Rule::in($events->values())],
                'channel' => ['required', Rule::in($channels->keys())],
                'enabled' => ['required', 'boolean'],
            ];
        }

        $channelKey = $this->input('channel');
        $usesGlobalTemplates = is_string($channelKey) && $channels->has($channelKey)
            && $channels->get($channelKey)->usesGlobalTemplates();
        $usesLocalTemplates = is_string($channelKey) && $channels->has($channelKey)
            && ! $channels->get($channelKey)->usesGlobalTemplates();

        return [
            'event_type' => ['required', Rule::in($events->values())],
            'channel' => ['required', Rule::in($channels->keys())],
            'enabled' => ['sometimes', 'required', 'boolean'],
            'lead_days' => [
                Rule::requiredIf(fn () => $events->supportsLeadDays($this->input('event_type'))),
                'nullable',
                'integer',
                'between:1,'.config('comunicaciones.max_lead_days'),
            ],
            'timezone' => ['required', 'timezone'],
            'window_start' => ['required', 'date_format:H:i'],
            'window_end' => ['required', 'date_format:H:i', 'after:window_start'],
            'daily_limit' => ['required', 'integer', 'between:1,'.config('comunicaciones.max_daily_limit')],
            'notification_template_id' => [
                Rule::requiredIf(fn () => $this->boolean('enabled') && $usesGlobalTemplates),
                'nullable',
                'integer',
                'exists:notification_templates,id',
            ],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => [Rule::requiredIf(fn () => $usesLocalTemplates), 'nullable', 'string', 'max:2000'],
            'external_template_name' => [
                Rule::requiredIf(fn () => $usesLocalTemplates),
                'nullable',
                'string',
                'max:120',
                'regex:/\A[a-z0-9_]+\z/',
            ],
            'external_template_locale' => [Rule::requiredIf(fn () => $usesLocalTemplates), 'nullable', 'string', 'max:20'],
            'external_template_status' => ['nullable', Rule::in(['draft', 'submitted', 'approved', 'rejected'])],
        ];
    }

    public function messages(): array
    {
        return ['team_id.in' => 'Cambió el equipo activo. Recarga la página antes de cambiar el estado.'];
    }
}
