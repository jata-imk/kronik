<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class Propuesta extends Model
{
    protected $guarded = [];

    protected $casts = ['snapshot' => 'array'];

    protected static function booted(): void
    {
        $reject = fn () => throw ValidationException::withMessages(['propuesta' => 'La propuesta es inmutable. Prepara otra revisión.']);
        static::updating($reject);
        static::deleting($reject);
    }

    public function scopeVisibles($query, User $actor)
    {
        return $query->whereIn('sucursal_id', $actor->sucursales()->select('sucursales.id'))
            ->when(! $actor->can('read cotizaciones'), fn ($q) => $q->where('creada_por', $actor->id));
    }
}
