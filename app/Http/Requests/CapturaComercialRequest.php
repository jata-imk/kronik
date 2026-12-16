<?php

namespace App\Http\Requests;

use App\Services\ContactoComercial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CapturaComercialRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $codigo = $this->input('codigo_pais');
        if (is_string($codigo) && str_starts_with($codigo, '+')) {
            $this->merge(['codigo_pais' => substr($codigo, 1)]);
        }
    }

    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\Cliente::class);
    }

    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:511'],
            'tipo_persona' => ['required', 'in:fisica,moral'],
            'atendio' => ['nullable', 'prohibited_unless:tipo_persona,moral', 'string', 'max:255'],
            'email' => ['nullable', 'required_without:telefono', 'email', 'max:255'],
            'telefono' => ['nullable', 'required_without:email', 'string', 'max:15'],
            'codigo_pais' => ['nullable', 'required_with:telefono', 'regex:/^[1-9]\d{0,3}$/'],
            'persona_id' => ['nullable', 'integer', 'min:1'],
            'pendiente' => ['nullable', 'boolean'],
            'confirmar_distinta' => ['nullable', 'boolean'],
            'revision' => ['nullable', 'string', 'size:64'],
            'operacion' => [$this->routeIs('prospectos.store') ? 'required' : 'nullable', 'uuid'],
            'contexto' => ['sometimes', 'array', 'size:2'],
            'contexto.*' => ['integer', 'min:1'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->has('email') && filled($this->input('email'))
                && ContactoComercial::clave('email', $this->input('email')) === null) {
                $validator->errors()->add('email', 'Ingresa un correo electrónico válido.');
            }
            if (! $validator->errors()->hasAny(['telefono', 'codigo_pais']) && filled($this->input('telefono'))
                && ContactoComercial::clave('telefono', $this->input('telefono'), $this->input('codigo_pais')) === null) {
                $validator->errors()->add('telefono', 'Ingresa un teléfono válido con su código de país.');
            }
        }];
    }

    public function attributes(): array
    {
        return ['nombre' => 'nombre o razón social', 'email' => 'correo electrónico', 'codigo_pais' => 'código de país',
            'persona_id' => 'identidad seleccionada', 'atendio' => 'persona que atiende'];
    }

    public function messages(): array
    {
        return [
            'email.required_without' => 'Ingresa un correo electrónico o un teléfono.',
            'telefono.required_without' => 'Ingresa un teléfono o un correo electrónico.',
            'operacion.uuid' => 'La referencia de la captura es inválida. Abre el formulario de nuevo.',
        ];
    }
}
