<?php

namespace App\Http\Requests\Clientes;

use App\Rules\Rfc;
use App\Services\FechaEmpresa;
use Illuminate\Foundation\Http\FormRequest;

final class ClienteMoralRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('cliente')) && $this->route('cliente')->esMoral();
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->telefono) && is_string($this->codigo_pais) && filled($this->telefono)
            && ! \App\Services\ContactoComercial::clave('telefono', $this->telefono, $this->codigo_pais)) {
            $this->merge(['codigo_pais' => null]);
        }
        if (is_string($this->rfc_notario)) {
            $this->merge(['rfc_notario' => mb_strtoupper(trim($this->rfc_notario))]);
        }
        if (is_string($this->rfc)) {
            $this->merge(['rfc' => mb_strtoupper(trim($this->rfc))]);
        }
    }

    public function rules(): array
    {
        $hoy = app(FechaEmpresa::class)->hoy()->toDateString();
        $identidad = [
            'tipo_persona' => 'required|in:fisica,moral',
            'nombre' => 'required|string|max:511',
            'rfc' => ['nullable', 'string', new Rfc($this->tipo_persona)],
            'email' => 'nullable|email|max:127',
            'telefono' => 'nullable|string|regex:/^[0-9]{7,15}$/',
            'codigo_pais' => 'nullable|required_with:telefono|string|regex:/^\+?[1-9][0-9]{0,3}$/',
        ];
        $vigencia = [
            'desde' => 'required|date_format:Y-m-d|before_or_equal:'.$hoy,
            'hasta' => 'nullable|date_format:Y-m-d|after_or_equal:desde',
        ];
        $instrumento = [
            'notario' => 'nullable|string|max:255',
            'rfc_notario' => ['nullable', 'string', new Rfc('fisica')],
            'notaria' => 'nullable|string|max:100',
            'domicilio_notarial' => 'nullable|string|max:500',
            'escritura' => 'nullable|string|max:100',
            'fecha_escritura' => 'nullable|date_format:Y-m-d|before_or_equal:'.$hoy,
        ];

        return match ($this->route('accion')) {
            'constitucion' => $instrumento + [
                'fecha' => 'nullable|date_format:Y-m-d|before_or_equal:'.$hoy,
                'lugar' => 'nullable|string|max:255',
                'figura' => 'nullable|string|max:127',
                'nacionalidad' => 'nullable|string|max:100',
                'giro' => 'nullable|string|max:255',
                'objeto' => 'nullable|string|max:2000',
                'folio' => 'nullable|string|max:127',
                'fecha_inscripcion' => 'nullable|date_format:Y-m-d|before_or_equal:'.$hoy,
                'lugar_inscripcion' => 'nullable|string|max:255',
                'sin_socios' => 'sometimes|boolean',
            ],
            'buscar' => $identidad,
            'participacion' => $identidad + [
                'rol' => 'required|in:representante,accionista',
                'persona_id' => 'nullable|integer|min:1',
                'revision' => 'required|string|size:64',
                'distinta' => 'sometimes|boolean',
                'porcentaje' => 'nullable|numeric|decimal:0,6|gt:0|max:100|prohibited_if:rol,representante',
                'desde' => 'nullable|date_format:Y-m-d|before_or_equal:'.$hoy,
            ],
            'poder' => $instrumento + $vigencia + [
                'participacion_id' => 'required|integer|min:1',
                'documento_id' => 'required|integer|min:1',
                'facultades' => 'required|string|max:2000',
            ],
            'finalizar-participacion','finalizar-poder' => ['id' => 'required|integer|min:1'],
        };
    }

    public function attributes(): array
    {
        return [
            'nombre' => 'nombre o razón social', 'tipo_persona' => 'tipo de persona',
            'rfc_notario' => 'RFC del fedatario', 'codigo_pais' => 'código de país',
            'persona_id' => 'identidad', 'participacion_id' => 'representante',
            'fecha_escritura' => 'fecha de escritura', 'fecha_inscripcion' => 'fecha de inscripción',
            'lugar_inscripcion' => 'lugar de inscripción', 'domicilio_notarial' => 'domicilio notarial',
            'desde' => 'fecha de inicio', 'hasta' => 'fecha de vencimiento', 'sin_socios' => 'composición no aplicable',
            'documento_id' => 'documento', 'revision' => 'revisión de coincidencias',
        ];
    }

    public function messages(): array
    {
        return [
            'codigo_pais.required_with' => 'Revisa el código de país y el teléfono. Deben sumar entre 8 y 15 dígitos.',
            'revision.required' => 'Busca coincidencias antes de guardar.',
            'porcentaje.decimal' => 'El porcentaje admite hasta seis decimales.',
            'porcentaje.gt' => 'El porcentaje debe ser mayor que cero.',
            'porcentaje.prohibited_if' => 'El porcentaje solo corresponde a accionistas.',
            'desde.before_or_equal' => 'El inicio no puede ser futuro.',
            'hasta.after_or_equal' => 'El vencimiento no puede ser anterior al inicio.',
            'documento_id.required' => 'Selecciona el acta o poder que acredita la representación.',
        ];
    }
}
