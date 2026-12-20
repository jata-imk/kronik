<?php

namespace App\Http\Requests;

use App\Enums\VersionMotorCredito;
use App\Services\Credito\CatalogoCapacidadesCredito;
use App\Services\Credito\CondicionesSimulacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SimularCotizacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', \App\Models\Cotizacion::class);
    }

    public function rules(): array
    {
        return [
            ...CondicionesSimulacion::reglas(),
            'producto_version_id' => ['required', 'integer', 'min:1', 'exists:producto_versiones,id'],
            'monto' => ['required', 'decimal:0,4', 'gt:0'],
            'periodicidad' => ['required', Rule::in(CatalogoCapacidadesCredito::valores('periodicidades'))],
            'plazo' => ['required', 'integer', 'min:1', 'max:600'],
            'metodo' => ['required', Rule::in(CatalogoCapacidadesCredito::valores('metodos_amortizacion', VersionMotorCredito::actual()))],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comisiones_opcionales' => ['sometimes', 'array'],
            'comisiones_opcionales.*' => ['integer', 'distinct'],
            'incluir_impuestos' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            ...CondicionesSimulacion::mensajes(),
            'producto_version_id.required' => 'Selecciona una versión de producto para simular.',
            'producto_version_id.exists' => 'La versión de producto seleccionada no existe.',
        ];
    }

    public function attributes(): array
    {
        return [
            'producto_version_id' => 'versión del producto',
            'condiciones_personalizadas.version_id' => 'versión del producto',
            'condiciones_personalizadas.comisiones.*.importe' => 'importe de comisión',
            'condiciones_personalizadas.comisiones.*.id' => 'comisión del escenario',
            'condiciones_personalizadas.tasa_ordinaria_anual' => 'tasa ordinaria anual',
            'condiciones_personalizadas.tasa_moratoria_anual' => 'tasa moratoria anual',
            'monto' => 'monto',
            'periodicidad' => 'periodicidad',
            'plazo' => 'plazo',
            'metodo' => 'método de amortización',
            'fecha' => 'fecha de disposición',
            'comisiones_opcionales' => 'comisiones opcionales',
            'incluir_impuestos' => 'proyección de impuestos',
        ];
    }
}
