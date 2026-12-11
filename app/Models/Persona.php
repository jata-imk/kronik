<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Persona extends Model
{
    protected $fillable = ['tipo_persona', 'nombre'];

    public function contactos(): HasMany
    {
        return $this->hasMany(PersonaContacto::class);
    }

    protected function categoria(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->cliente_origen_id !== null
            && Solicitud::where('cliente_id', $this->cliente_origen_id)->exists() ? 'cliente' : null);
    }
}
