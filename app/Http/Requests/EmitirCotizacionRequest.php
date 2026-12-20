<?php

namespace App\Http\Requests;

use App\Enums\VersionMotorCredito;
use App\Services\Credito\CatalogoCapacidadesCredito;
use App\Services\Credito\CondicionesSimulacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmitirCotizacionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('create', \App\Models\Cotizacion::class);
    }

    public function rules(): array
    {
        return [
            ...CondicionesSimulacion::reglas(),
            'clave_creacion' => ['required', 'uuid'],
            'antecedente_id' => ['nullable', 'integer', 'min:1', 'exists:cotizaciones,id'],
            'persona_id' => ['nullable', 'integer', 'min:1', 'exists:personas,id'],
            'cliente_id' => ['nullable', 'integer', 'min:1', 'exists:clientes,id'],
            'captura_comercial_id' => ['nullable', 'integer', 'min:1', 'exists:capturas_comerciales,id'],
            'mostrar_nombre_pdf' => ['sometimes', 'boolean'],
            'nombre_visible_pdf' => ['nullable', 'string', 'max:200'],
            'atendio_visible_pdf' => ['nullable', 'string', 'max:160'],
            'producto_version_id' => ['required', 'integer', 'min:1', 'exists:producto_versiones,id'],
            'documento_plantilla_version_id' => ['nullable', 'integer', 'min:1', 'exists:documento_plantilla_versiones,id'],
            'monto' => ['required', 'decimal:0,4', 'gt:0'],
            'periodicidad' => ['required', Rule::in(CatalogoCapacidadesCredito::valores('periodicidades'))],
            'plazo' => ['required', 'integer', 'min:1', 'max:600'],
            'metodo' => ['required', Rule::in(CatalogoCapacidadesCredito::valores('metodos_amortizacion', VersionMotorCredito::actual()))],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comisiones_opcionales' => ['sometimes', 'array'],
            'comisiones_opcionales.*' => ['integer', 'distinct'],
            'incluir_impuestos' => ['sometimes', 'boolean'],
            'contexto' => ['sometimes', 'array', 'size:2'],
            'contexto.*' => ['integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            ...CondicionesSimulacion::mensajes(),
            'clave_creacion.required' => 'Falta el identificador único de emisión. Recarga el formulario e inténtalo de nuevo.',
            'clave_creacion.uuid' => 'El identificador único de emisión no es válido.',
            'producto_version_id.required' => 'Selecciona una versión de producto activa para cotizar.',
            'producto_version_id.exists' => 'La versión de producto seleccionada no existe.',
            'documento_plantilla_version_id.exists' => 'La plantilla seleccionada no existe.',
            'antecedente_id.exists' => 'La cotización de referencia seleccionada no existe.',
        ];
    }

    public function attributes(): array
    {
        return [
            'clave_creacion' => 'clave de emisión',
            'antecedente_id' => 'cotización de referencia',
            'persona_id' => 'persona',
            'cliente_id' => 'cliente',
            'captura_comercial_id' => 'captura comercial',
            'mostrar_nombre_pdf' => 'mostrar nombre en el PDF',
            'nombre_visible_pdf' => 'nombre visible en el PDF',
            'atendio_visible_pdf' => 'persona que atiende',
            'producto_version_id' => 'versión del producto',
            'documento_plantilla_version_id' => 'plantilla documental',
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
