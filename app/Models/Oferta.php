<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Oferta extends Model
{
    protected $guarded = ['id'];

    public function propuesta()
    {
        return $this->belongsTo(Propuesta::class);
    }

    public function documento()
    {
        return $this->belongsTo(Cotizacion::class, 'cotizacion_id');
    }

    public static function actual(Solicitud $s): ?self
    {
        return self::where('solicitud_id', $s->id)->latest('id')->first();
    }
}
