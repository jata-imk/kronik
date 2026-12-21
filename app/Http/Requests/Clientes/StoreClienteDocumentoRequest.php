<?php

namespace App\Http\Requests\Clientes;

use App\Enums\ClienteDocumentoTipo;
use App\Rules\ArchivoDocumentoSeguro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClienteDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('cliente')) ?? false;
    }

    public function rules(): array
    {
        return [
            'espera_vacio' => 'sometimes|boolean',
            'operacion' => 'sometimes|nullable|uuid', 'configuracion' => 'sometimes|nullable|integer|min:0',
            'fecha_recepcion' => 'nullable|date_format:Y-m-d', 'tipo_institucional' => 'nullable|string|max:64',
            'participante_id' => 'nullable|integer|min:1', 'solicitud_id' => 'nullable|integer|min:1',
            'tipo' => ['required', Rule::enum(ClienteDocumentoTipo::class)],
            'clase_pm' => ['nullable', 'in:acta,poder,reforma,identificacion,domicilio,fiscal,composicion,financiero,otro'],
            'participacion_id' => ['nullable', 'integer', 'min:1'],
            'nombre' => ['nullable', 'required_if:tipo,adicional', 'string', 'max:127'],
            'archivo' => ['required', 'file', new ArchivoDocumentoSeguro, 'max:'.config('documentos.max_upload_kb', 10240)],
            'reemplaza_documento_id' => ['nullable', 'integer', 'exists:cliente_documentos,id'],
            'vence_en' => ['nullable', 'date'],
            'notas' => ['nullable', 'string', 'max:2000'],
            'accion_documental' => $this->routeIs('solicitudes.documentos.store') ? ['required', Rule::in(['cargar', 'sustituir'])] : ['exclude'],
        ];
    }

    public function messages(): array
    {
        return [
            'accion_documental.required' => 'Selecciona la acción documental desde la solicitud.',
            'accion_documental.in' => 'La acción documental debe ser cargar o sustituir.',
        ];
    }

    public function attributes(): array
    {
        return ['vence_en' => 'fecha de vencimiento'];
    }
}
