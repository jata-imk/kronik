<?php

namespace App\Http\Requests\Communications;

use App\Services\Communications\ChannelRegistry;
use App\Services\Communications\CommunicationEventCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewCommunicationTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('read comunicaciones') && $this->user()?->current_team_id !== null;
    }

    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::in(app(ChannelRegistry::class)->keys())],
            'source_mode' => ['nullable', Rule::in(['default', 'template'])],
            'notification_template_id' => ['nullable', 'integer', 'min:1'],
            'render_mode' => ['nullable', Rule::in(['sample', 'placeholders'])],
            'event_type' => ['nullable', Rule::in(app(CommunicationEventCatalog::class)->values())],
        ];
    }

    public function messages(): array
    {
        return [
            'channel.in' => 'Selecciona un canal válido para la vista previa.',
            'source_mode.in' => 'Selecciona si deseas usar el mensaje fijo o una plantilla activa.',
            'notification_template_id.integer' => 'Selecciona una plantilla activa válida.',
            'notification_template_id.min' => 'Selecciona una plantilla activa válida.',
            'render_mode.in' => 'Selecciona cómo mostrar los campos de la plantilla.',
            'event_type.in' => 'Selecciona un evento válido para la vista previa.',
        ];
    }
}
