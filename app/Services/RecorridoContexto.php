<?php

namespace App\Services;

use App\Models\Solicitud;
use App\Models\User;

/** Immutable inputs shared by the stepper derivation of one request. */
final class RecorridoContexto
{
    /** @param  string  $pagina  captura|detalle|paquete|desembolso */
    public function __construct(
        public readonly Solicitud $solicitud,
        public readonly User $actor,
        public readonly string $pagina,
    ) {}
}
