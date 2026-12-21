<?php

namespace App\Http\Requests\Clientes;

use App\Enums\ConsentimientoSicMedio;
use App\Rules\ArchivoDocumentoSeguro;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClienteConsentimientoSicRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('cliente')) ?? false;
    }

    public function rules(): array
    {
        return [
            'medio' => ['required', Rule::enum(ConsentimientoSicMedio::class)],
            'poderes' => ['sometimes', 'array'], 'poderes.*' => ['integer', 'distinct'],
            'otorgado_en' => ['required', 'date', 'before_or_equal:now'],
            'vence_en' => ['nullable', 'date', 'after_or_equal:otorgado_en'],
            'evidencia' => ['required', 'file', new ArchivoDocumentoSeguro, 'max:'.config('documentos.max_upload_kb', 10240)],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
