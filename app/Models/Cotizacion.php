<?php

namespace App\Models;

use App\Models\Concerns\TieneFolio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Cotizacion extends Model
{
    use TieneFolio;

    protected $table = 'cotizaciones';

    protected $guarded = ['id'];

    protected $hidden = ['escenario_snapshot', 'clave_creacion', 'creacion_hash'];

    protected $casts = [
        'escenario_snapshot' => 'encrypted:array',
        'mostrar_nombre_pdf' => 'boolean',
        'condiciones_personalizadas' => 'boolean',
        'incluir_impuestos' => 'boolean',
        'cat_disponible' => 'boolean',
        'fecha_emision' => 'date:Y-m-d',
        'fecha_disposicion_estimada' => 'date:Y-m-d',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $cotizacion): void {
            $dirty = array_keys($cotizacion->getDirty());
            $allowed = ['documento_generado_id', 'updated_at'];
            $disallowed = array_diff($dirty, $allowed);
            if ($disallowed !== [] || ($cotizacion->isDirty('documento_generado_id') && $cotizacion->getOriginal('documento_generado_id') !== null)) {
                throw ValidationException::withMessages([
                    'cotizacion' => 'Una cotización emitida es inmutable. Emite una nueva cotización enlazada si necesitas cambios.',
                ]);
            }
        });
    }

    public function antecedente(): BelongsTo
    {
        return $this->belongsTo(self::class, 'antecedente_id');
    }

    public function derivadas(): HasMany
    {
        return $this->hasMany(self::class, 'antecedente_id');
    }

    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function capturaComercial(): BelongsTo
    {
        return $this->belongsTo(CapturaComercial::class);
    }

    public function productoCrediticio(): BelongsTo
    {
        return $this->belongsTo(ProductoCrediticio::class);
    }

    public function productoVersion(): BelongsTo
    {
        return $this->belongsTo(ProductoVersion::class);
    }

    public function plantillaVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentoPlantillaVersion::class, 'documento_plantilla_version_id');
    }

    public function documentoGenerado(): BelongsTo
    {
        return $this->belongsTo(DocumentoGenerado::class, 'documento_generado_id');
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }
}
