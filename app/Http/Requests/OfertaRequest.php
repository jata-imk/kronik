<?php

namespace App\Http\Requests;

class OfertaRequest extends \Illuminate\Foundation\Http\FormRequest
{
    public function rules(): array
    {
        return ['huella' => 'required|string|size:64', 'contexto' => 'required|array|list|size:2', 'contexto.*' => 'integer', 'mostrar_nombre_pdf' => 'boolean', 'solicitud_id' => 'nullable|integer|min:1', 'lock_version' => 'required_with:solicitud_id|integer|min:0'];
    }

    public function messages(): array
    {
        return ['huella.*' => 'Actualiza la revisión de la propuesta.', 'contexto.*' => 'Verifica tu equipo y sucursal.', 'lock_version.*' => 'Actualiza la solicitud.', 'solicitud_id.*' => 'Selecciona una solicitud válida.', 'mostrar_nombre_pdf.*' => 'Indica si debe aparecer el nombre.'];
    }
}
