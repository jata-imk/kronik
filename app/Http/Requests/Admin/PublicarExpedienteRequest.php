<?php

namespace App\Http\Requests\Admin;

use App\Services\ConfiguracionExpedienteService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PublicarExpedienteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update configuracion-empresa');
    }

    public function rules(): array
    {
        $reglas = [
            'numero' => 'required|integer|min:0',
            'confirmacion' => 'accepted',
            'aviso' => 'present|nullable|integer|min:0|max:36500',
            'documental' => 'required|in:aviso,envio,aprobacion,desembolso',
            'economico' => 'required|in:aviso,envio,aprobacion,desembolso',
            'nuevos' => 'present|array|list', 'nuevos.*' => 'required|string|max:100|distinct:ignore_case',
            'retirados' => 'present|array|list', 'retirados.*' => 'required|string|distinct',
            'requisitos' => 'present|array|list', 'requisitos.*' => 'array:tipo,titular,modo,plazo,obligatorio',
            'requisitos.*.tipo' => 'required|string|max:64',
            'requisitos.*.titular' => ['required', Rule::in(ConfiguracionExpedienteService::ROLES)],
            'requisitos.*.modo' => 'required|in:archivo,plazo,sin,libre',
            'requisitos.*.obligatorio' => 'required|boolean',
        ];
        foreach (['fisica', 'moral', 'requisitos.*.plazo'] as $key) {
            $reglas[$key] = 'present|nullable|array:cantidad,unidad';
            $reglas[$key.'.cantidad'] = "required_with:$key|integer|min:1|max:36500";
            $reglas[$key.'.unidad'] = "required_with:$key|in:dias,meses,anios";
        }

        return $reglas;
    }

    public function messages(): array
    {
        return ['confirmacion.accepted' => 'Confirma la publicación de esta versión.',
            'nuevos.*.distinct' => 'Los nombres de los tipos deben ser diferentes.',
            '*.cantidad.required_with' => 'Indica la duración del plazo.',
            '*.unidad.required_with' => 'Selecciona días, meses o años.',
            '*.list' => 'Envía una lista válida.'];
    }
}
