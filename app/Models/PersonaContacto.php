<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonaContacto extends Model
{
    protected $fillable = ['origen', 'tipo', 'valor', 'codigo_pais', 'clave_busqueda'];
}
