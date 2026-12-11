<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class AuditoriaIdentidadNoDisponible extends RuntimeException
{
    public function __construct(public readonly ?string $detalleOperativo = null)
    {
        parent::__construct('La auditoría de identidad no está disponible. Intenta de nuevo.');
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->is('api/*') || ($request->expectsJson() && ! $request->hasHeader('X-Inertia'))) {
            return response()->json(['message' => $this->getMessage()], 503);
        }

        return back(303)->withErrors(['cliente' => $this->getMessage()]);
    }
}
