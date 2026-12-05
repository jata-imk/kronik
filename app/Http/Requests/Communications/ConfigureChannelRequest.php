<?php

namespace App\Http\Requests\Communications;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConfigureChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage comunicaciones') && $this->user()?->current_team_id !== null;
    }

    public function rules(): array
    {
        if ($this->isMethod('PATCH')) {
            return [
                'channel' => ['required', Rule::in(['email', 'sms', 'whatsapp'])],
                'enabled' => ['required', 'boolean'],
            ];
        }

        return [
            'channel' => ['required', Rule::in(['email', 'sms', 'whatsapp'])],
            'sender' => $this->input('channel') === 'sms' ? ['prohibited'] : ['required', 'string', 'max:255'],
            'secret' => $this->input('channel') === 'sms' ? ['prohibited'] : ['nullable', 'string', 'max:2000'],
            'enabled' => ['sometimes', 'required', 'boolean'],
            'eligibility' => ['required', Rule::in(['unverified', 'testing', 'approved', 'rejected'])],
            'eligibility_reference' => ['required_if:eligibility,approved', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['sender.prohibited' => 'El remitente SMS se configura en el entorno.',
            'secret.prohibited' => 'Las credenciales SMS se configuran en el entorno.'];
    }
}
