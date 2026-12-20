<?php

namespace App\Http\Requests;

class PropuestaRequest extends SimularCotizacionRequest
{
    public function messages(): array
    {
        return [...parent::messages(),
            'clave_creacion.uuid' => 'La clave de creación no es válida. Actualiza la página.',
            'contexto.list' => 'Revisa el equipo y la sucursal seleccionados.',
        ];
    }

    public function rules(): array
    {
        return [...parent::rules(),
            'contexto' => 'required|array|list|size:2', 'contexto.*' => 'required|integer',
            'persona_id' => 'nullable|integer|min:1', 'cliente_id' => 'nullable|integer|min:1',
            'captura_comercial_id' => 'nullable|integer|min:1', 'antecedente_id' => 'nullable|integer|min:1',
            'anterior_id' => 'nullable|integer|min:1', 'oferta_dias' => 'required|integer|min:1|max:365',
            'reserva_dias' => 'nullable|integer|min:1|max:365',
            'clave_creacion' => 'required|uuid',
            'huella' => $this->routeIs('propuestas.store') ? 'required|string|size:64' : 'exclude',
        ];
    }
}
