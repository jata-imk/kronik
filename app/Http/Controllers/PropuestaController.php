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

        $comercial = null;
        if ($actor->can('read cotizaciones')) {
            $o = \App\Models\Oferta::where('propuesta_id', $id)->first();
            $activo = config('originacion.qa_habilitado') && ! app()->isProduction() && $actor->current_sucursal_id == $p->sucursal_id && $actor->operaEnSucursal($p->sucursal_id);
            $s = $o?->solicitud_id ? \App\Models\Solicitud::find($o->solicitud_id) : null;
            $disponible = $activo && $o?->cotizacion_id && ! $s && ! $o->cierre && $o->vence >= app(\App\Services\FechaEmpresa::class)->hoy()->toDateString();
            $crear = $disponible && $actor->can('create', \App\Models\Solicitud::class);
            $opciones = $disponible && $actor->can('update solicitudes') ? \App\Models\Solicitud::where('persona_id', $p->persona_id)->where('sucursal_id', $p->sucursal_id)->whereIn('estado', ['borrador', 'devuelta'])->whereIn('id', \App\Models\Oferta::whereNull('cierre')->where('id', '<', $o->id)->select('solicitud_id'))->get()->filter(fn ($item) => $actor->can('update', $item))->map->only(['id', 'folio', 'lock_version'])->values() : [];
            $comercial = ['huella' => $p->snapshot_hash, 'contexto' => [$actor->current_team_id, $p->sucursal_id], 'autorizar' => $activo && ! $o && $actor->can('authorize cotizaciones'), 'emitir' => $activo && $o && ! $o->cotizacion_id && $actor->can('issue cotizaciones'), 'autorizada' => (bool) $o, 'documento' => $o?->cotizacion_id, 'folio' => $o?->documento?->folio, 'vence' => $o?->vence, 'reserva' => $o?->reserva_hasta, 'cierre' => $o?->cierre, 'solicitud' => $s && $actor->can('view', $s) ? $s->id : null, 'crear' => $crear, 'opciones' => $opciones, 'excede' => app(\App\Services\OfertaService::class)->excede($p)];
        }

        return Inertia::render('Cotizaciones/Propuestas', ['comercial' => $comercial, 'detalle' => ['id' => $id, 'vista' => $p->snapshot['vista'], 'revisiones' => $links,
            'editable' => $actor->can('create', Cotizacion::class) && $actor->current_sucursal_id == $p->sucursal_id]]);
    }

    public function accion(\App\Http\Requests\OfertaRequest $request, int $id, string $accion, \App\Services\OfertaService $service)
    {
        $r = $service->ejecutar($request->user(), $id, $accion, $request->validated());

        return $accion === 'solicitud' ? redirect()->route('solicitudes.show', $r) : redirect()->route('propuestas.show', $id);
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
