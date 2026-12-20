<?php

namespace App\Http\Requests;

use App\Models\Solicitud;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        $solicitud = $this->route('solicitud');

        return $solicitud ? $this->user()->can('update', $solicitud) : $this->user()->can('create', Solicitud::class);
    }

    public function rules(): array
    {
        return [
            'cliente_id' => $this->isMethod('post') ? 'nullable|required_without:captura_id|prohibits:captura_id|integer|exists:clientes,id' : 'prohibited',
            'captura_id' => $this->isMethod('post') ? 'nullable|integer|min:1' : 'prohibited',
            'persona_id' => 'prohibited',
            'clave_creacion' => $this->isMethod('post') ? 'required|uuid' : 'prohibited',
            'lock_version' => $this->isMethod('post') ? 'prohibited' : 'required|integer|min:0',
            'comisiones_opcionales' => ['sometimes', 'array', 'list'],
            'comisiones_opcionales.*' => ['integer', 'min:1', 'distinct'],
            'condiciones_personalizadas' => 'prohibited',
            'producto_version_id' => 'nullable|integer|exists:producto_versiones,id',
            'monto' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/', 'numeric', 'gt:0'],
            'plazo' => 'nullable|integer|min:1|max:600',
            'periodicidad' => ['nullable', Rule::in(\App\Services\Credito\CatalogoCapacidadesCredito::valores('periodicidades'))],
            'metodo' => ['nullable', Rule::in(\App\Services\Credito\CatalogoCapacidadesCredito::valores('metodos_amortizacion', \App\Enums\VersionMotorCredito::actual()))],
            'destino' => 'nullable|string|max:2000',
            'fecha_estimada' => 'nullable|date_format:Y-m-d',
        ];
    }

    public function messages(): array
    {
        return [
            'comisiones_opcionales.*.*' => 'Selecciona comisiones válidas sin repetirlas.',
            'comisiones_opcionales.array' => 'Selecciona una lista de comisiones.',
            'comisiones_opcionales.list' => 'Selecciona una lista de comisiones.',
            'condiciones_personalizadas.prohibited' => 'No puedes negociar condiciones desde la solicitud.',
            'cliente_id.required_without' => 'Selecciona un cliente o una captura confirmada.',
            'cliente_id.prohibits' => 'Usa solo una entrada para la solicitud.',
            'captura_id.*' => 'Selecciona una captura válida.',
            'persona_id.*' => 'No se puede sustituir la identidad.',
            'monto.regex' => 'Escribe un monto positivo con máximo dos decimales.',
            'cliente_id.prohibited' => 'No se puede cambiar el cliente de una solicitud.',
            'lock_version.required' => 'Actualiza la solicitud antes de guardar.',
        ];
    }
}
