<?php

namespace App\Http\Controllers;

use App\Http\Requests\Clientes\ClienteMoralRequest;
use App\Models\Cliente;
use App\Services\ClienteMoralService;

final class ClienteMoralController
{
    public function __invoke(ClienteMoralRequest $request, Cliente $cliente, string $accion, ClienteMoralService $service)
    {
        if ($accion === 'buscar') {
            return response()->json($service->buscar($cliente, $request->validated()));
        }

        $service->guardar($cliente, $accion, $request->validated());

        return back()->with('success', 'Expediente actualizado.');
    }
}
