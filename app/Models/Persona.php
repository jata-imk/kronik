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
        return Attribute::get(fn (): ?string => $this->exists && Solicitud::where('persona_id', $this->id)
            ->when($this->cliente_origen_id, fn ($q, $id) => $q->orWhere(fn ($legacy) => $legacy->whereNull('persona_id')->where('cliente_id', $id)))
            ->exists() ? 'cliente' : null);
    }
}
