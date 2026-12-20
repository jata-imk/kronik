<?php

namespace App\Services\Credito;

use App\Models\ProductoVersion;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class CondicionesSimulacion
{
    private const TASAS = ['tasa_ordinaria_anual', 'tasa_moratoria_anual'];

    private function __construct(public array $comparacion) {}

    public static function reglas(): array
    {
        $campo = 'condiciones_personalizadas';
        $reglas = [
            $campo => ['sometimes', 'array:version_id,tasa_ordinaria_anual,tasa_moratoria_anual,comisiones'],
            "$campo.version_id" => ['required_with:'.$campo, 'regex:/^[1-9][0-9]*$/D', 'integer', 'min:1'],
            "$campo.comisiones" => ['sometimes', 'array', 'list'],
            "$campo.comisiones.*" => ['array:id,importe'],
            "$campo.comisiones.*.id" => ['required', 'regex:/^[1-9][0-9]*$/D', 'integer', 'min:1', 'distinct'],
            "$campo.comisiones.*.importe" => ['required', 'string', 'regex:/^[0-9]{1,11}(\.[0-9]{1,8})?$/D'],
        ];
        foreach (self::TASAS as $tasa) {
            $reglas["$campo.$tasa"] = ['sometimes', 'required', 'string', 'regex:/^[0-9]{1,4}(\.[0-9]{1,8})?$/D', 'numeric', 'max:1000'];
        }

        return $reglas;
    }

    public static function resolver(ProductoVersion $base, array $datos, array $opcionales): self
    {
        Validator::make(['condiciones_personalizadas' => $datos, 'opcionales' => $opcionales], [
            ...self::reglas(), 'opcionales' => 'list', 'opcionales.*' => 'integer|min:1|distinct',
        ], self::mensajes())->validate();
        if ((string) ($datos['version_id'] ?? '') !== (string) $base->id) {
            throw ValidationException::withMessages(['condiciones_personalizadas.version_id' => 'La versión seleccionada no coincide con el escenario.']);
        }
        $base->loadMissing('comisiones.concepto');
        $importes = collect($datos['comisiones'] ?? [])->pluck('importe', 'id');
        if ($importes->keys()->diff($base->comisiones->modelKeys())->isNotEmpty()) {
            throw ValidationException::withMessages(['condiciones_personalizadas.comisiones' => 'Selecciona únicamente comisiones de esta versión.']);
        }
        $tasas = [];
        foreach (self::TASAS as $campo) {
            $tasas[$campo] = ['base' => $base->$campo, 'efectiva' => $datos[$campo] ?? $base->$campo];
        }
        $comisiones = [];
        foreach ($base->comisiones as $cargo) {
            $contingente = ! $cargo->esInicial() && $cargo->momento_cobro !== 'cada_pago';
            $comisiones[] = [
                ...$cargo->only(['id', 'concepto_comision_id', 'tipo_importe', 'base_calculo', 'momento_cobro', 'modalidad_cobro', 'evento_cobro', 'obligatoria', 'incluye_cat', 'fiscalidad']),
                'concepto' => $cargo->concepto?->nombre,
                'base' => $cargo->importe,
                'efectiva' => $importes->get($cargo->id, $cargo->importe),
                'contingente' => $contingente,
                'aplicada' => ! $contingente && ($cargo->obligatoria || in_array($cargo->id, $opcionales)),
            ];
        }

        return new self(['formato' => 1, 'producto_id' => $base->producto_crediticio_id, 'version_id' => $base->id,
            'numero' => $base->numero, 'snapshot_hash' => $base->snapshot_hash, 'tasas' => $tasas, 'comisiones' => $comisiones]);
    }

    public static function mensajes(): array
    {
        $mensajes = [
            'condiciones_personalizadas' => 'Solo puedes ajustar tasas e importes de esta versión.',
            'condiciones_personalizadas.comisiones.*.importe' => 'Indica un importe no negativo con hasta once enteros y ocho decimales.',
            'condiciones_personalizadas.comisiones.*.id' => 'Cada comisión requiere un identificador válido y único.',
            'condiciones_personalizadas.comisiones.*' => 'Indica únicamente la comisión y su importe.',
            'condiciones_personalizadas.comisiones' => 'Envía una lista de comisiones.',
            'condiciones_personalizadas.version_id' => 'Indica la versión del producto.',
            'condiciones_personalizadas.tasa_ordinaria_anual' => 'La tasa ordinaria debe estar entre 0 y 1000 con hasta ocho decimales.',
            'condiciones_personalizadas.tasa_moratoria_anual' => 'La tasa moratoria debe estar entre 0 y 1000 con hasta ocho decimales.',
        ];
        $porRegla = [];
        foreach (self::reglas() as $campo => $reglas) {
            foreach ($reglas as $regla) {
                $porRegla[$campo.'.'.explode(':', $regla)[0]] = $mensajes[$campo];
            }
        }

        return $porRegla;
    }

    public function aplicar(ProductoVersion $base): ProductoVersion
    {
        $copia = clone $base;
        foreach ($this->comparacion['tasas'] as $campo => $tasa) {
            $copia->$campo = $tasa['efectiva'];
        }
        $importes = array_column($this->comparacion['comisiones'], 'efectiva', 'id');
        $copia->setRelation('comisiones', $base->comisiones->map(function ($cargo) use ($importes) {
            $copia = clone $cargo;
            $copia->importe = $importes[$cargo->id];

            return $copia;
        }));

        return $copia;
    }
}
