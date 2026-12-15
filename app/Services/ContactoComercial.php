<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class ContactoComercial
{
    public static function clave(string $tipo, ?string $valor, ?string $pais = null): ?string
    {
        if (! filled($valor)) {
            return null;
        }

        if ($tipo === 'email') {
            $normalizado = mb_strtolower(trim($valor));

            return filter_var($normalizado, FILTER_VALIDATE_EMAIL) ? hash('sha256', 'email:'.$normalizado) : null;
        }

        if ($tipo !== 'telefono' || ! preg_match('/^\+?[1-9]\d{0,3}$/', $pais ?? '') ||
            ! preg_match('/^[\d ().-]+$/', $valor)) {
            return null;
        }

        $telefono = ltrim($pais, '+').preg_replace('/\D/', '', $valor);

        return preg_match('/^[1-9]\d{7,14}$/', $telefono) ? hash('sha256', 'telefono:'.$telefono) : null;
    }

    public static function bloquear(): void
    {
        DB::table('capturas_comerciales_control')->where('id', 1)->lockForUpdate()->first();
    }
}
