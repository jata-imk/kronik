<?php

namespace App\Http\Requests\Communications;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendEmailTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('send test comunicaciones') && $this->user()?->current_team_id !== null;
    }

    public function rules(): array
    {
        return [
            'team_id' => ['nullable', 'integer', Rule::in([$this->user()->current_team_id])],
            'channel' => ['required', Rule::in(['email'])],
            'recipient' => ['required', 'email'],
            'notification_template_id' => ['nullable', 'integer', 'min:1'],
            'render_mode' => ['nullable', Rule::in(['sample', 'placeholders'])],
        ];
    }

    public function messages(): array
    {
        return [
            'team_id.in' => 'Cambió el equipo activo. Recarga la página antes de enviar la prueba de correo.',
            'channel.in' => 'El canal seleccionado no corresponde a una prueba de correo.',
            'recipient.required' => 'Indica el destinatario autorizado para el correo de prueba.',
            'recipient.email' => 'El destinatario de prueba debe ser una dirección de correo válida.',
            'notification_template_id.integer' => 'Selecciona una plantilla activa válida.',
            'notification_template_id.min' => 'Selecciona una plantilla activa válida.',
            'render_mode.in' => 'Selecciona cómo mostrar los campos de la plantilla.',
        ];
    }
}
