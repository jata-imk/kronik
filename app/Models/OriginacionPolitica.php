<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class OriginacionPolitica extends Model
{
    protected $guarded = [];

    protected $casts = ['condiciones' => 'array'];

    protected static function booted(): void
    {
        $reject = fn () => throw ValidationException::withMessages(['politica' => 'La política es inmutable. Registra una nueva versión.']);
        static::updating($reject);
        static::deleting($reject);
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_politica_id');
    }

    public function productoVersion(): BelongsTo
    {
        return $this->belongsTo(ProductoVersion::class, 'producto_version_id');
    }
}
