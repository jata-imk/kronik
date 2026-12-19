<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClienteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $moral = $this->resource->esMoral();

        return [
            'id' => $this->id,
            'primer_nombre' => $moral ? null : $this->primer_nombre,
            'segundo_nombre' => $moral ? null : $this->segundo_nombre,
            'apellido_paterno' => $moral ? null : $this->apellido_paterno,
            'apellido_materno' => $moral ? null : $this->apellido_materno,
            'nombre_completo' => $this->resource->denominacion(),
            'nombre_comercial' => $this->nombre_comercial,
            'fecha_nacimiento' => $moral ? null : $this->fecha_nacimiento,
            'pais_nacimiento' => $moral ? null : new PaisResource($this->paisNacimiento),
            'telefono_codigo_pais' => $this->telefono_codigo_pais,
            'telefono' => $this->telefono,
            'email' => $this->email,
            'sexo' => $moral ? null : $this->sexo,
            'ocupacion' => $moral ? null : $this->ocupacion,
            'actividad_economica' => $this->actividad_economica,
            'ingresos_mensuales' => $this->ingresos_mensuales,
            'egresos_mensuales' => $this->egresos_mensuales,
            'origen_recursos' => $this->origen_recursos,
            'datos_fiscales' => new ClienteDatosFiscalesResource($this->datosFiscales),
            'direcciones' => DireccionResource::collection($this->direcciones),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
