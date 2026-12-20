<?php

namespace App\Http\Requests;

use App\Services\Credito\CondicionesSimulacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimularCreditoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            ...CondicionesSimulacion::reglas(),
            'monto' => ['required', 'decimal:0,4', 'gt:0'],
            'periodicidad' => ['required', Rule::in(\App\Services\Credito\CatalogoCapacidadesCredito::valores('periodicidades'))],
            'plazo' => ['required', 'integer', 'min:1', 'max:600'],
            'metodo' => ['required', Rule::in(\App\Services\Credito\CatalogoCapacidadesCredito::valores('metodos_amortizacion', \App\Enums\VersionMotorCredito::actual()))],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comisiones_opcionales' => ['sometimes', 'array'],
            'comisiones_opcionales.*' => ['integer', 'distinct'],
            'incluir_impuestos' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return CondicionesSimulacion::mensajes();
    }

    public function attributes(): array
    {
        return [
            'condiciones_personalizadas.version_id' => 'versión del producto',
            'condiciones_personalizadas.comisiones.*.importe' => 'importe de comisión',
            'condiciones_personalizadas.comisiones.*.id' => 'comisión del escenario',
            'condiciones_personalizadas.tasa_ordinaria_anual' => 'tasa ordinaria anual',
            'condiciones_personalizadas.tasa_moratoria_anual' => 'tasa moratoria anual',
            'monto' => 'monto', 'periodicidad' => 'periodicidad', 'plazo' => 'plazo', 'metodo' => 'método de amortización', 'fecha' => 'fecha de disposición', 'comisiones_opcionales' => 'comisiones opcionales'];
    }
}
