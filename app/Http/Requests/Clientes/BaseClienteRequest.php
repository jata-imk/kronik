<?php

namespace App\Http\Requests\Clientes;

use App\Models\CodigoPostal;
use App\Rules\Rfc;
use App\Services\CodigoPostalDireccionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

abstract class BaseClienteRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $datosFiscales = $this->input('datos_fiscales', []);

        if (is_array($datosFiscales) && is_string($datosFiscales['rfc'] ?? null)) {
            $datosFiscales['rfc'] = mb_strtoupper(trim($datosFiscales['rfc']), 'UTF-8');
            $this->merge(['datos_fiscales' => $datosFiscales]);
        }

        $direcciones = collect((array) $this->input('direcciones', []))
            ->map(fn ($direccion) => is_array($direccion)
                ? app(CodigoPostalDireccionService::class)->canonicalize($direccion, false)
                : $direccion)
            ->all();

        $this->merge(['direcciones' => $direcciones]);
    }

    protected function baseRules(): array
    {
        $tipoPersona = $this->has('datos_fiscales.tipo_persona')
            ? $this->input('datos_fiscales.tipo_persona')
            : $this->route('cliente')?->datosFiscales?->tipo_persona;
        $tipoPersonaColumn = $tipoPersona === 'fisica' ? 'fisica' : 'moral';

        $rules = [
            // Datos del cliente
            'primer_nombre' => ['string', 'max:127'],
            'segundo_nombre' => ['nullable', 'string', 'max:127'],
            'apellido_paterno' => ['string', 'max:127'],
            'apellido_materno' => ['nullable', 'string', 'max:127'],
            'fecha_nacimiento' => ['date'],
            'pais_nacimiento_id' => ['integer', 'exists:paises,id'],
            'telefono_codigo_pais' => ['nullable', 'string', 'max:4'],
            'telefono' => ['string', 'max:15'],
            'email' => ['email', 'max:127'],
            'sexo' => ['in:masculino,femenino'],
            'ocupacion' => ['nullable', 'string', 'max:127'],
            'actividad_economica' => ['nullable', 'string', 'max:255'],
            'ingresos_mensuales' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'egresos_mensuales' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'origen_recursos' => ['nullable', 'string', 'max:2000'],

            // Datos fiscales
            'datos_fiscales' => ['array'],
            'datos_fiscales.tipo_persona' => ['in:fisica,moral'],
            'datos_fiscales.regimen_fiscal_id' => [
                'nullable',
                'integer',
                Rule::exists('regimenes_fiscales', 'id')->where(
                    fn ($query) => $query->where($tipoPersonaColumn, true),
                ),
            ],
            'datos_fiscales.curp' => ['string', 'max:255'],
            'datos_fiscales.rfc' => [new Rfc($tipoPersona, permitirGenericos: true)],
            'datos_fiscales.razon_social' => ['nullable', 'string', 'max:255'],

            // Direcciones
            'direcciones' => ['array'],
            'direcciones.*.entidad_id' => ['integer'],
            'direcciones.*.entidad_tipo' => ['string', 'in:clientes'], // puedes ajustar según tus políticas
            'direcciones.*.tipo' => ['nullable', 'string', 'max:10'],
            'direcciones.*.pais_id' => ['nullable', 'integer', 'exists:paises,id'],
            'direcciones.*.codigo_postal' => ['nullable', 'string', 'regex:/^\d{5}$/'],
            'direcciones.*.codigo_postal_id' => ['nullable', 'integer', 'exists:codigos_postales,id'],
            'direcciones.*.linea_uno' => ['string', 'max:255'],
            'direcciones.*.linea_dos' => ['nullable', 'string', 'max:127'],
            'direcciones.*.linea_tres' => ['nullable', 'string', 'max:127'],
            'direcciones.*.division_admin_uno_id' => ['integer'],
            'direcciones.*.division_admin_dos_id' => ['integer'],
            'direcciones.*.division_admin_tres_id' => ['nullable', 'integer'],
            'direcciones.*.datos_adicionales' => ['nullable', 'array'],
            'direcciones.*.coordenadas.lat' => ['numeric', 'between:-90,90'],
            'direcciones.*.coordenadas.lng' => ['numeric', 'between:-180,180'],
        ];

        $cliente = $this->route('cliente');
        if ($cliente?->datosFiscales?->tipo_persona) {
            $rules['datos_fiscales.tipo_persona'][] = Rule::in([$cliente->datosFiscales->tipo_persona]);
        }
        if ($tipoPersona === 'moral') {
            foreach (self::PERSONALES as $campo) {
                $rules[$campo] = ['exclude'];
            }
            $rules['nombre_comercial'] = ['nullable', 'string', 'max:255'];
            $rules['datos_fiscales.razon_social'] = ['required', 'string', 'max:255'];
            $rules['direcciones.*'] = ['array'];
            $rules['direcciones.*.tipo'] = ['required', 'distinct', 'in:fiscal,operativo'];
            foreach (['linea_uno', 'division_admin_uno_id', 'division_admin_dos_id', 'division_admin_tres_id'] as $campo) {
                $rules['direcciones.*.'.$campo][] = 'required';
            }
        }

        return $rules;
    }

    protected const PERSONALES = ['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno',
        'fecha_nacimiento', 'pais_nacimiento_id', 'sexo', 'ocupacion', 'datos_fiscales.curp'];

    public function messages(): array
    {
        return [
            'direcciones.*.tipo.required' => 'Indica si el domicilio es fiscal u operativo.',
            'datos_fiscales.tipo_persona.in' => 'Selecciona un tipo válido. No se puede cambiar el tipo de un expediente existente.',
            'datos_fiscales.razon_social.required' => 'Escribe la razón social de la empresa.',
            'direcciones.*.tipo.distinct' => 'El domicilio de este tipo ya está registrado.',
            'direcciones.*.tipo.in' => 'Selecciona domicilio fiscal u operativo.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->route('cliente') && $this->input('datos_fiscales.tipo_persona') === 'moral'
                    && ! in_array('fiscal', array_column((array) $this->input('direcciones'), 'tipo'), true)) {
                    $validator->errors()->add('direcciones', 'Registra el domicilio fiscal de la empresa.');
                }
                foreach ((array) $this->input('direcciones', []) as $index => $direccion) {
                    if (! is_array($direccion)) {
                        continue;
                    }

                    $codigo = $direccion['codigo_postal'] ?? null;

                    if (blank($codigo)) {
                        continue;
                    }

                    $codigoPostalId = $direccion['codigo_postal_id'] ?? null;
                    $divisionId = $direccion['division_admin_tres_id'] ?? null;

                    if (blank($codigoPostalId)) {
                        $validator->errors()->add(
                            "direcciones.$index.codigo_postal_id",
                            'Seleccione el código postal de la lista.',
                        );
                    }

                    if (blank($divisionId)) {
                        $validator->errors()->add(
                            "direcciones.$index.division_admin_tres_id",
                            'Seleccione una colonia.',
                        );
                    }

                    if (
                        blank($codigoPostalId)
                        || blank($divisionId)
                        || ! is_numeric($codigoPostalId)
                        || ! is_numeric($divisionId)
                    ) {
                        continue;
                    }

                    $coincide = CodigoPostal::query()
                        ->whereKey($codigoPostalId)
                        ->where('codigo', $codigo)
                        ->where('division_admin_id', $divisionId)
                        ->exists();

                    if (! $coincide) {
                        $validator->errors()->add(
                            "direcciones.$index.codigo_postal_id",
                            'El código postal no corresponde con la colonia seleccionada.',
                        );
                    }
                }
            },
        ];
    }
}
