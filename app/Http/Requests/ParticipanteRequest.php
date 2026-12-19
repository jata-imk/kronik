<?php

namespace App\Http\Requests;

use App\Enums\ClienteGarantiaTipo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ParticipanteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('solicitud'));
    }

    public function rules(): array
    {
        $r = ['lock_version' => 'required|integer|min:0'];
        if ($this->isMethod('delete')) {
            return $r;
        }

        return $r + [
            'rol' => 'required|string|in:aval,obligado_solidario,representante,aportante',
            'persona_id' => 'required|integer|min:1',
            'documento_id' => 'required|integer|min:1',
            'poder_id' => 'nullable|required_if:rol,representante|integer|min:1',
            'garantia_id' => 'nullable|integer|min:1',
            'nueva' => 'nullable|array:tipo,descripcion,valor_estimado,moneda,notas',
            'nueva.tipo' => ['required_with:nueva', Rule::enum(ClienteGarantiaTipo::class)],
            'nueva.descripcion' => 'required_with:nueva|string|max:255',
            'nueva.valor_estimado' => 'nullable|numeric|min:0|max:9999999999999.99|decimal:0,2',
            'nueva.moneda' => 'required_with:nueva|string|alpha:ascii|size:3',
            'nueva.notas' => 'nullable|string|max:2000'];
    }

    public function messages(): array
    {
        return ['*.*' => 'Revisa los datos del participante y su evidencia.', 'nueva.*.*' => 'Revisa los datos de la garantía.'];
    }
}
