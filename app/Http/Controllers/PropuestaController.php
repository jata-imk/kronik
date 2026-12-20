<?php

namespace App\Http\Controllers;

use App\Http\Requests\PropuestaRequest;
use App\Models\Cotizacion;
use App\Models\Propuesta;
use App\Services\PropuestaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class PropuestaController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Cotizacion::class);
        $buscar = $request->validate(['buscar' => 'nullable|string|max:150'])['buscar'] ?? '';
        $rows = Propuesta::visibles($request->user())->when($buscar !== '', fn ($q) => $q->where('nombre', 'like', "%$buscar%"))
            ->latest('id')->paginate(20, ['id', 'nombre', 'created_at', 'anterior_id'])->withQueryString();

        return Inertia::render('Cotizaciones/Propuestas', ['lista' => $rows, 'buscar' => $buscar]);
    }

    public function show(Request $request, int $id)
    {
        Gate::authorize('viewAny', Cotizacion::class);
        $actor = $request->user();
        $p = Propuesta::visibles($actor)->findOrFail($id);
        $links = Propuesta::visibles($actor)->where(fn ($q) => $q->where('anterior_id', $id)->orWhere('id', $p->anterior_id))->pluck('id');

        return Inertia::render('Cotizaciones/Propuestas', ['detalle' => ['id' => $id, 'vista' => $p->snapshot['vista'], 'revisiones' => $links,
            'editable' => $actor->can('create', Cotizacion::class) && $actor->current_sucursal_id == $p->sucursal_id]]);
    }

    public function previa(PropuestaRequest $request, PropuestaService $service)
    {
        return $service->preparar($request->validated(), $request->user(), false);
    }

    public function store(PropuestaRequest $request, PropuestaService $service)
    {
        $p = $service->preparar($request->validated(), $request->user(), true);

        return ['url' => route('propuestas.show', $p->id)];
    }
}
