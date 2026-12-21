<?php

namespace App\Http\Controllers;

use App\Http\Requests\ParticipanteRequest;
use App\Models\Solicitud;
use App\Services\ParticipantesService;
use Illuminate\Support\Facades\Gate;

class ParticipanteController extends Controller
{
    public function confirmar(Solicitud $solicitud, int $participante, int $documento, \App\Services\PendientesExpedienteService $service)
    {
        $service->confirmar($solicitud, $participante, $documento);

        return back()->with('success', 'Documento confirmado para este crédito.');
    }

    public function opciones(Solicitud $solicitud, ParticipantesService $service)
    {
        Gate::authorize('update', $solicitud);
        abort_unless($solicitud->estado->editable() && request()->user()->operaEnSucursal($solicitud->sucursal_id), 403);

        return $service->opciones($solicitud, trim(request()->string('q')));
    }

    public function guardar(ParticipanteRequest $request, Solicitud $solicitud, ParticipantesService $service, ?int $participante = null)
    {
        $service->cambiar($solicitud, $request->user(), $request->validated(), $participante, $request->isMethod('delete'));

        return back()->with('success', 'Participación actualizada.');
    }

    public function revision(Solicitud $solicitud, int $revision)
    {
        Gate::authorize('view', $solicitud);
        $r = $solicitud->revisiones()->findOrFail($revision);

        return ['id' => $r->id, 'numero' => $r->numero, 'participantes' => $r->snapshot['participantes'] ?? null, 'titular' => $r->snapshot['acreditada'] ?? null];
    }
}
