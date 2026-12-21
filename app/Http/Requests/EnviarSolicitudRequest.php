<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EnviarSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('solicitud'));
    }

    public function rules(): array
    {
        return [
            'lock_version' => 'required|integer|min:0',
            'facultades' => 'sometimes|boolean',
            'aceptacion' => ['nullable', 'integer', 'min:1', 'regex:/^[1-9][0-9]*$/D', function ($campo, $valor, $fallar) {
                if (! is_int($valor) && ! is_string($valor)) {
                    $fallar('Confirma la aceptación de la oferta indicada.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return ['aceptacion.*' => 'Confirma la aceptación de la oferta indicada.'];
    }
}
