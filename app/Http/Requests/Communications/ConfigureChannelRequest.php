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
        if ($this->isMethod('PATCH')) {
            return [
                'team_id' => ['required', 'integer', Rule::in([$this->user()->current_team_id])],
                'channel' => ['required', Rule::in(['email', 'sms', 'whatsapp'])],
                'enabled' => ['required', 'boolean'],
            ];
        }

        $channel = $this->input('channel');
        $isEmail = $channel === 'email';
        $isWhatsapp = $channel === 'whatsapp';

        return [
            'channel' => ['required', Rule::in(['email', 'sms', 'whatsapp'])],
            'sender' => $isWhatsapp ? ['required', 'string', 'max:255'] : ['prohibited'],
            'secret' => $isWhatsapp ? ['nullable', 'string', 'max:2000'] : ['prohibited'],
            'from_name' => $isEmail ? ['nullable', 'string', 'max:120', 'regex:/\A[^\p{Cc}\p{Zl}\p{Zp}]+\z/u'] : ['prohibited'],
            'reply_to' => $isEmail ? ['nullable', 'string', 'max:255', 'email'] : ['prohibited'],
            'enabled' => ['sometimes', 'required', 'boolean'],
            'eligibility' => ['required', Rule::in(['unverified', 'testing', 'approved', 'rejected'])],
            'eligibility_reference' => ['required_if:eligibility,approved', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        $channel = $this->input('channel');

        return [
            'sender.prohibited' => match ($channel) {
                'email' => 'La dirección de envío de correo se configura fuera de este formulario.',
                'sms' => 'El remitente SMS no se modifica desde este formulario.',
                default => 'El remitente no se modifica desde este formulario.',
            },
            'secret.prohibited' => match ($channel) {
                'email' => 'La conexión del servicio de correo no se modifica desde este formulario.',
                'sms' => 'La conexión SMS no se modifica desde este formulario.',
                default => 'La conexión del proveedor no se modifica desde este formulario.',
            },
            'from_name.prohibited' => 'El nombre visible del remitente solo aplica al canal de correo.',
            'from_name.regex' => 'El nombre visible del remitente no puede contener saltos de línea ni caracteres de control.',
            'reply_to.prohibited' => 'El correo para respuestas solo aplica al canal de correo.',
            'reply_to.email' => 'Indica un correo para respuestas válido o deja el campo vacío.',
            'eligibility_reference.required_if' => 'Indica la referencia de aprobación para marcar este canal como aprobado.',
            'team_id.in' => 'Cambió el equipo activo. Recarga la página antes de cambiar el estado.',
        ];
    }
}
