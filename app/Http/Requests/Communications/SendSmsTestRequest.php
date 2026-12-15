<?php

namespace App\Http\Requests\Communications;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SendSmsTestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('send test comunicaciones') && $this->user()?->current_team_id !== null;
    }

    public function rules(): array
    {
        return [
            'team_id' => ['required', 'integer', Rule::in([$this->user()->current_team_id])],
            'mode' => ['required', Rule::in(['simulated', 'real'])],
            'recipient_key' => ['nullable', 'string', 'regex:/\A[a-f0-9]{16}\z/'],
            'notification_template_id' => ['nullable', 'integer', 'min:1'],
            'render_mode' => ['nullable', Rule::in(['sample', 'placeholders'])],
        ];
    }

    public function messages(): array
    {
        return [
            'team_id.in' => 'Cambió el equipo activo. Recarga la página antes de ejecutar la prueba SMS.',
            'mode.in' => 'Selecciona si deseas simular el envío o enviar un SMS real.',
            'recipient_key.regex' => 'El teléfono seleccionado no está autorizado para pruebas SMS.',
            'notification_template_id.integer' => 'Selecciona una plantilla activa válida.',
            'notification_template_id.min' => 'Selecciona una plantilla activa válida.',
            'render_mode.in' => 'Selecciona cómo mostrar los campos de la plantilla.',
        ];
    }
}
