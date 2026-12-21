<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Services\SICs\ConsultaSicNoDisponible;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CirculoCreditoController extends Controller
{
    public function create(Request $request, ?string $cliente = null)
    {
        Gate::authorize('create circulo-credito');
        Gate::authorize('viewAny', Cliente::class);
        $selected = $cliente ? Cliente::findOrFail($cliente) : null;
        if ($selected) {
            Gate::authorize('update', $selected);
            abort_unless($request->user()->operaEnSucursal($selected->sucursal_id), 403, 'Selecciona la sucursal responsable del cliente.');
        }

        $revisiones = $selected ? \App\Models\SolicitudRevision::whereIn('solicitud_id', \App\Models\Solicitud::where('cliente_id', $selected->id)->select('id'))
            ->whereRaw('numero = (select max(r.numero) from solicitud_revisiones r where r.solicitud_id = solicitud_revisiones.solicitud_id)')
            ->get(['id', 'solicitud_id', 'numero']) : collect();
        // Preselect only a latest revision of this client (link from the request stepper); otherwise ignore it.
        $revisionInicial = $revisiones->firstWhere('id', $request->integer('solicitud_revision_id'))?->id;

        $qaHabilitado = ! app()->isProduction() && config('sic.qa_habilitado') === true && config('sic.sandbox') === true;

        return Inertia::render('HistorialCrediticio/CirculoDeCredito/Create', [
            'cliente' => $selected?->esMoral() ? ['id' => $selected->id, 'primer_nombre' => $selected->datosFiscales->razon_social] : $selected?->only(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno']),
            'motivoNoDisponible' => ConsultaSicNoDisponible::MENSAJE,
            'habilitado' => $qaHabilitado,
            'escenariosQa' => $qaHabilitado
                ? collect(array_keys(config('sic.servicios')))->mapWithKeys(fn ($api) => [$api => app(\App\Services\SICs\SicEscenariosQa::class)->opciones($api)]) : [],
            'servicios' => collect(config('sic.servicios'))->filter(fn ($v, $key) => ! $selected || $selected->esMoral() === ($key === 'rcc_pm_v2'))->map(fn ($v, $key) => ['clave' => $key, 'nombre' => $v['nombre']])->values(),
            'consentimientos' => $selected?->consentimientosSic()->when($selected?->esMoral(), fn ($q) => $q->whereNotNull('firmantes_pm'))->whereNull('revocado_en')->get(['id', 'otorgado_en', 'vence_en']) ?? [],
            'revisiones' => $selected ? $revisiones : [],
            'revisionInicial' => $revisionInicial,
            'previas' => $selected && Gate::allows('read historial-crediticio') && Gate::allows('view', $selected) ? \App\Models\SicQuery::where('cliente_id', $selected->id)->where('ambiente', 'qa')->where('estado_operacion', 'completada')->with('api', 'solicitudRevision')->latest('id')->limit(50)->get()->map(fn ($q) => ['servicio' => $q->api->clave, 'solicitud' => $q->solicitudRevision?->solicitud_id, 'id' => $q->id, 'fecha' => $q->fecha_consulta->toDateString()]) : [],
        ]);
    }

    public function store(Request $request, ?string $cliente = null)
    {
        Gate::authorize('create circulo-credito');
        Gate::authorize('viewAny', Cliente::class);
        $data = $request->validate([
            'cliente' => $cliente ? 'nullable' : 'required|integer|exists:clientes,id',
        ], [
            'cliente.required' => 'Selecciona un cliente.',
            'cliente.integer' => 'Selecciona un cliente válido.',
            'cliente.exists' => 'El cliente seleccionado no está disponible.',
        ]);
        $selected = Cliente::findOrFail($cliente ?: $data['cliente']);
        Gate::authorize('update', $selected);

        if (app()->isProduction() || config('sic.qa_habilitado') !== true || config('sic.sandbox') !== true) {
            ConsultaSicNoDisponible::rechazar();
        }
        $validated = app(\App\Http\Requests\ConsultarSicRequest::class)->validated();
        $consulta = app(\App\Services\SICs\SicOperacionService::class)->preparar($selected, $validated, $request->user());

        return redirect()->route('consultas-sic.show', $consulta)->with('success', 'Consulta SIC QA preparada. Revisa su resultado antes de continuar.');
    }

    public function clientes(Request $request)
    {
        Gate::authorize('create circulo-credito');
        Gate::authorize('viewAny', Cliente::class);
        $data = $request->validate(['buscar' => ['required', 'string', 'min:2', 'max:100']]);

        if (! $request->user()->currentSucursal?->activa) {
            return response()->json([])->header('Cache-Control', 'private, no-store');
        }

        return response()->json(Cliente::where('sucursal_id', $request->user()->current_sucursal_id)
            ->where(fn ($q) => $q->whereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$data['buscar'].'%'))->orWhere('primer_nombre', 'like', '%'.$data['buscar'].'%')->orWhere('apellido_paterno', 'like', '%'.$data['buscar'].'%'))
            ->orderBy('id')->limit(20)->with('datosFiscales')->get(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno'])->map(fn ($c) => $c->esMoral() ? ['id' => $c->id, 'primer_nombre' => $c->datosFiscales->razon_social] : $c->only(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno'])))->header('Cache-Control', 'private, no-store');
    }
}
