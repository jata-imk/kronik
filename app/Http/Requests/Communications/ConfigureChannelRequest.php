<?php

namespace App\Http\Requests\Communications;

use App\Services\Communications\ChannelRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfigureChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage comunicaciones') && $this->user()?->current_team_id !== null;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['from_name', 'reply_to'] as $field) {
            if ($this->has($field) && is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $normalized[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    public function rules(): array
    {
        $channels = app(ChannelRegistry::class);

        if ($this->isMethod('PATCH')) {
            return [
                'team_id' => ['required', 'integer', Rule::in([$this->user()->current_team_id])],
                'channel' => ['required', Rule::in($channels->keys())],
                'enabled' => ['required', 'boolean'],
            ];
        }

        $channelKey = $this->input('channel');
        $driverRules = is_string($channelKey) && $channels->has($channelKey)
            ? $channels->get($channelKey)->configurationRules()
            : [
                'sender' => ['prohibited'],
                'secret' => ['prohibited'],
                'from_name' => ['prohibited'],
                'reply_to' => ['prohibited'],
            ];

        return [
            'channel' => ['required', Rule::in($channels->keys())],
            ...$driverRules,
            'enabled' => ['sometimes', 'required', 'boolean'],
            'eligibility' => ['required', Rule::in(['unverified', 'testing', 'approved', 'rejected'])],
            'eligibility_reference' => ['required_if:eligibility,approved', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        $channels = app(ChannelRegistry::class);
        $channelKey = $this->input('channel');
        $driverMessages = is_string($channelKey) && $channels->has($channelKey)
            ? $channels->get($channelKey)->configurationMessages()
            : [
                'sender.prohibited' => 'El remitente no se modifica desde este formulario.',
                'secret.prohibited' => 'La conexión del proveedor no se modifica desde este formulario.',
                'from_name.prohibited' => 'El nombre visible del remitente solo aplica al canal de correo.',
                'reply_to.prohibited' => 'El correo para respuestas solo aplica al canal de correo.',
            ];

        return [
            ...$driverMessages,
            'eligibility_reference.required_if' => 'Indica la referencia de aprobación para marcar este canal como aprobado.',
            'team_id.in' => 'Cambió el equipo activo. Recarga la página antes de cambiar el estado.',
        ];
    }
}
