<?php

namespace App\Http\Controllers;

use App\Enums\SolicitudEstado;
use App\Http\Requests\GuardarSolicitudRequest;
use App\Models\Cliente;
use App\Models\ProductoVersion;
use App\Models\Solicitud;
use App\Services\FechaEmpresa;
use App\Services\SolicitudRecorridoService;
use App\Services\SolicitudService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class SolicitudController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Solicitud::class);
        // Client-scoped tray: the exact route ID filters server-side, never a name match.
        // index() serves several routes, so the client is resolved here rather than by implicit binding.
        $cliente = $request->routeIs('clientes.solicitudes.index') ? Cliente::findOrFail($request->route('cliente')) : null;
        if ($cliente) {
            Gate::authorize('view', $cliente);
        }
        $consulta = app(\App\Services\ConsultaSucursal::class);
        $scope = $consulta->resolver($request);
        if ($cliente && ! $scope['sucursal_id']) {
            $scope = ['scope' => 'current', 'sucursal_id' => $request->user()->currentSucursal?->activa ? $request->user()->current_sucursal_id : null, 'requiereSucursal' => ! $request->user()->currentSucursal?->activa];
        }
        $mine = $request->routeIs('solicitudes.trabajo');
        $bandeja = null;
        if ($request->routeIs('cumplimiento.index')) {
            Gate::authorize('read cumplimiento');
            $bandeja = 'Cumplimiento';
        } elseif ($request->routeIs('evaluacion-solicitudes.index')) {
            Gate::authorize('read evaluacion-solicitudes');
            $bandeja = 'Evaluación';
        }
        $filters = $request->validate([
            'buscar' => 'nullable|string|max:100',
            'estado' => ['nullable', Rule::enum(SolicitudEstado::class)],
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'orden' => ['nullable', Rule::in(['recientes', 'antiguas'])],
        ]);
        if ($bandeja && ! $request->has('estado')) {
            $filters['estado'] = SolicitudEstado::EnRevision->value;
        }
        $solicitudes = $consulta->aplicar(Solicitud::query(), $scope)->with($this->relations())
            ->when($cliente, fn ($q) => $q->where('cliente_id', $cliente->id))
            ->when($mine, fn ($q) => $q->where('responsable_id', $request->user()->id))
            ->when($mine && empty($filters['estado']), fn ($q) => $q->whereNotIn('estado', [SolicitudEstado::Rechazada, SolicitudEstado::Cancelada, SolicitudEstado::Desembolsada]))
            ->when($filters['estado'] ?? null, fn ($q, $estado) => $q->where('estado', $estado))
            ->when($filters['buscar'] ?? null, fn ($q, $buscar) => $q->where(fn ($b) => $b->where('folio', 'like', '%'.$buscar.'%')
                ->orWhereHas('persona', fn ($p) => $p->where('nombre', 'like', '%'.$buscar.'%'))
                ->orWhereHas('cliente', fn ($c) => $c->where(fn ($n) => $n
                    ->where('primer_nombre', 'like', '%'.$buscar.'%')->orWhere('apellido_paterno', 'like', '%'.$buscar.'%')->orWhereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$buscar.'%'))))))
            ->orderBy('id', ($filters['orden'] ?? 'recientes') === 'antiguas' ? 'asc' : 'desc')
            ->paginate($filters['por_pagina'] ?? 25)->withQueryString();

        return Inertia::render('Solicitudes/Index', [
            'solicitudes' => $solicitudes, 'filters' => [...$filters, ...$scope], 'sucursales' => $consulta->opciones(), 'miTrabajo' => $mine,
            'puedeCrear' => ! $bandeja && ($cliente
                ? app(\App\Services\MenubarDestinoService::class)->permitido('solicitudes.create', ['cliente_id' => $cliente->id], $request->user())
                : Gate::allows('create', Solicitud::class)),
            'bandeja' => $bandeja, 'rutaBandeja' => $request->route()->getName(),
            'cliente' => $cliente ? [
                'id' => $cliente->id,
                'nombre' => $cliente->denominacion(),
            ] : null,
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Solicitud::class);
        $data = $request->validate(['cliente_id' => 'nullable|integer|exists:clientes,id']);
        $cliente = isset($data['cliente_id']) ? Cliente::findOrFail($data['cliente_id']) : null;
        if ($cliente) {
            Gate::authorize('view', $cliente);
            abort_unless($request->user()->current_sucursal_id !== null
                && (int) $request->user()->current_sucursal_id === (int) $cliente->sucursal_id, 403);
        }

        return Inertia::render('Solicitudes/Form', ['solicitud' => null, 'productos' => $this->productos(), 'capacidadesCredito' => \App\Services\Credito\CatalogoCapacidadesCredito::paraVue(),
            'clienteInicial' => $cliente ? $cliente->only(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno']) + ['razon_social' => $cliente->esMoral() ? $cliente->denominacion() : null] : null,
            'fechaEstimadaInicial' => app(FechaEmpresa::class)->hoy()->toDateString(),
            'recorrido' => app(SolicitudRecorridoService::class)->nueva()]);
    }

    public function clientes(Request $request)
    {
        Gate::authorize('create', Solicitud::class);
        $data = $request->validate(['buscar' => 'required|string|min:2|max:100']);

        if (! $request->user()->currentSucursal?->activa) {
            return response()->json([]);
        }

        return Cliente::query()->where('sucursal_id', $request->user()->current_sucursal_id)
            ->where(fn ($q) => $q->where('primer_nombre', 'like', '%'.$data['buscar'].'%')
                ->orWhere('apellido_paterno', 'like', '%'.$data['buscar'].'%')->orWhereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$data['buscar'].'%')))
            ->orderBy('primer_nombre')->orderBy('id')->limit(20)
            ->select(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno'])->conRazonSocial()->get();
    }

    public function store(GuardarSolicitudRequest $request, SolicitudService $service)
    {
        $solicitud = $service->crear($request->validated(), $request->user());

        return redirect()->route('solicitudes.show', $solicitud);
    }

    public function show(Solicitud $solicitud)
    {
        Gate::authorize('view', $solicitud);
        $solicitud->load($this->relations());
        $solicitud->load(['eventos' => fn ($q) => $q->latest('id')->limit(30)->with('actor:id,name')]);
        $revision = $solicitud->revisiones()->latest('numero')->first();
        $evaluacion = app(\App\Services\SolicitudRequisitosService::class)->evaluar($solicitud, auth()->user());
        $avisoFiscal = null;
        if ($solicitud->estado === \App\Enums\SolicitudEstado::EnRevision && isset($revision->snapshot['financiera']) && Gate::allows('approve', $solicitud)
            && (collect($evaluacion['requisitos'])->firstWhere('clave', 'financiera')['cumplido'] ?? false)) {
            try {
                app(\App\Services\SolicitudPaqueteService::class)->tablaFiscal($solicitud, $revision);
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $avisoFiscal = 'Antes de generar el contrato debes resolver lo siguiente. '.collect($exception->errors())->flatten()->implode(' ');
            }
        }
        $enfocar = request()->query('enfocar');
        $dictamenes = [];
        $numerosRevision = null;
        foreach (['evaluacion' => 'viewEvaluation', 'pld' => 'viewCompliance'] as $tipo => $ability) {
            if (Gate::allows($ability, $solicitud)) {
                $numerosRevision ??= $solicitud->revisiones()->pluck('numero', 'id');
            }
            $dictamenes[$tipo] = Gate::allows($ability, $solicitud)
                ? $solicitud->dictamenes()->where('tipo', $tipo)->with('actor:id,name')->latest('id')->limit(20)->get()
                    ->map(fn ($item) => [...$item->toArray(), 'contenido' => $item->contenido,
                        'revision_numero' => $numerosRevision[$item->solicitud_revision_id] ?? null,
                        'revision_actual' => $item->solicitud_revision_id === $revision?->id && $solicitud->estado === SolicitudEstado::EnRevision])
                : null;
        }

        $pendiente = ! $solicitud->cliente_id && $solicitud->persona_id && $solicitud->estado->editable()
            && auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('update', $solicitud);
        $disponible = $pendiente ? Cliente::where('persona_id', $solicitud->persona_id)->first() : null;

        return Inertia::render('Solicitudes/Show', [
            'empresaSolicitante' => $solicitud->cliente_id && Cliente::find($solicitud->cliente_id)?->esMoral(),
            'respaldosSolicitados' => app(\App\Services\RequisitosOperacionService::class)->devoluciones($solicitud),
            'oferta' => app(\App\Services\OfertaService::class)->resumen($solicitud, auth()->user()),
            'pendientesExpediente' => fn () => $solicitud->cliente && Gate::allows('view', $solicitud->cliente) ?
                collect(app(\App\Services\PendientesExpedienteService::class)->operacion($solicitud, $solicitud->cliente))->map(fn ($r) => \Illuminate\Support\Arr::only($r, ['tipo', 'nombre', 'estado', 'ok', 'desde', 'vence', 'obligatorio', 'documento']))->values() : [],
            'preparacion' => $solicitud->estado->editable()
                ? app(SolicitudService::class)->preparacion($solicitud, Cliente::find($solicitud->cliente_id)) : null,
            'vinculable' => $disponible && Gate::allows('view', $disponible) ? $disponible->id : null,
            'completar' => $pendiente && ! $disponible && config('identidad-clientes.escritura_habilitada') && Gate::allows('create', Cliente::class),
            'solicitud' => $solicitud,
            'enfocar' => is_string($enfocar) && in_array($enfocar, SolicitudRecorridoService::ENFOQUES, true) ? $enfocar : null,
            'recorrido' => app(SolicitudRecorridoService::class)->construir($solicitud, auth()->user(), 'detalle', $evaluacion),
            'participantes' => app(\App\Services\ParticipantesService::class)->lista($solicitud),
            'historial' => $solicitud->revisiones()->latest('numero')->get(['id', 'numero']),
            'revision' => $revision,
            'dictamenes' => $dictamenes,
            'avisoFiscal' => $avisoFiscal,
            'reporteSicId' => Gate::allows('evaluate', $solicitud) && Gate::allows('read historial-crediticio') && Gate::allows('view', $solicitud->cliente) ? ($evaluacion['evidencia']['sic']['consulta_id'] ?? null) : null,
            'aprobacion' => collect($evaluacion)->only(['requisitos', 'puede_aprobar', 'politica']),
            // Current policy state of the selected product version; drives the pre-submit notice.
            'originacion' => $solicitud->producto_version_id && ($versionProducto = \App\Models\ProductoVersion::with('producto:id,nombre')->find($solicitud->producto_version_id))
                ? app(\App\Services\OriginacionPoliticaService::class)->resumen($versionProducto, auth()->user()) : null,
            'resoluciones' => $solicitud->resoluciones()->with('actor:id,name')->latest('id')->limit(30)->get()
                ->map(fn ($item) => [...$item->toArray(), 'motivo' => $item->motivo]),
            'can' => [
                'update' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('update', $solicitud),
                'assign' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('assign', $solicitud),
                'sic' => Gate::allows('read historial-crediticio'),
                'review' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('review', $solicitud),
                'cancel' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('cancel', $solicitud),
                'evaluate' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('evaluate', $solicitud),
                'compliance' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('compliance', $solicitud),
                'approve' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && Gate::allows('approve', $solicitud),
                'paquete' => $solicitud->cliente_id && Gate::allows('viewPackage', $solicitud),
                'desembolso' => Gate::allows('viewAny', \App\Models\Credito::class) && Gate::allows('viewPackage', $solicitud),
                'politica' => Gate::allows('read productos-crediticios'),
            ],
            'responsables' => auth()->user()->operaEnSucursal($solicitud->sucursal_id) && (Gate::allows('assign', $solicitud) || Gate::allows('review', $solicitud))
                ? app(\App\Services\SolicitudResponsablesService::class)->buscar($solicitud, auth()->user()) : [],
        ]);
    }

    public function responsables(Request $request, Solicitud $solicitud, \App\Services\SolicitudResponsablesService $service)
    {
        Gate::authorize('view', $solicitud);
        $data = $request->validate(['buscar' => 'nullable|string|max:100']);

        return $service->buscar($solicitud, $request->user(), $data['buscar'] ?? '');
    }

    public function edit(Solicitud $solicitud)
    {
        Gate::authorize('update', $solicitud);
        abort_unless(auth()->user()->operaEnSucursal($solicitud->sucursal_id), 403, 'Selecciona la sucursal responsable de la solicitud.');
        if (\App\Models\Oferta::actual($solicitud) || ! $solicitud->estado->editable()) {
            return redirect()->route('solicitudes.show', $solicitud);
        }

        return Inertia::render('Solicitudes/Form', [
            'solicitud' => $solicitud->load($this->relations()), 'productos' => $this->productos(), 'capacidadesCredito' => \App\Services\Credito\CatalogoCapacidadesCredito::paraVue(),
            'recorrido' => app(SolicitudRecorridoService::class)->construir($solicitud, auth()->user(), 'captura'),
        ]);
    }

    public function update(GuardarSolicitudRequest $request, Solicitud $solicitud, SolicitudService $service)
    {
        $service->guardar($solicitud, $request->validated(), $request->user());

        return redirect()->route('solicitudes.show', $solicitud);
    }

    public function vincular(Request $request, Solicitud $solicitud, SolicitudService $service)
    {
        Gate::authorize('update', $solicitud);
        $datos = $request->validate(['lock_version' => 'required|integer|min:0', 'cliente_id' => 'required|integer|min:1']);
        $service->vincular($solicitud, $datos['lock_version'], $datos['cliente_id'], $request->user());

        return back();
    }

    public function enviar(\App\Http\Requests\EnviarSolicitudRequest $request, Solicitud $solicitud, SolicitudService $service)
    {
        $data = $request->validated();
        $service->enviar($solicitud, $data['lock_version'], $request->user(), aceptacion: $data['aceptacion'] ?? null, facultades: (bool) ($data['facultades'] ?? false));

        return back();
    }

    public function asignar(Request $request, Solicitud $solicitud, SolicitudService $service)
    {
        Gate::authorize('assign', $solicitud);
        $data = $request->validate(['lock_version' => 'required|integer|min:0', 'responsable_id' => 'required|integer|exists:users,id']);
        $service->asignar($solicitud, $data['lock_version'], $data['responsable_id'], $request->user());

        return back();
    }

    public function resolver(Request $request, Solicitud $solicitud, SolicitudService $service)
    {
        $service->resolver($solicitud, $request->only(['accion', 'motivo', 'lock_version', 'responsable_id', 'respaldos']), $request->user());

        return back();
    }

    public function dictaminar(Request $request, Solicitud $solicitud, SolicitudService $service)
    {
        $service->dictaminar($solicitud, $request->only(['reporte_sic_id', 'tipo_dictamen', 'resultado', 'fundamento', 'nivel_riesgo', 'lock_version']), $request->user());

        return back();
    }

    public function aprobar(Request $request, Solicitud $solicitud, SolicitudService $service)
    {
        Gate::authorize('approve', $solicitud);
        $data = $request->validate(['lock_version' => 'required|integer|min:0', 'motivo' => 'required|string|min:10|max:2000']);
        $service->aprobar($solicitud, $data['lock_version'], $data['motivo'], $request->user());

        return back();
    }

    private function productos()
    {
        return ProductoVersion::disponiblesParaOriginacion(app(FechaEmpresa::class)->hoy())
            ->whereHas('producto', fn ($q) => $q->where('activo', true))
            ->with(['producto:id,nombre,clave', 'periodicidades', 'reglas', 'comisiones.concepto', 'politicaActual:originacion_politicas.id,originacion_politicas.producto_version_id,originacion_politicas.numero,originacion_politicas.created_at'])
            ->orderBy('producto_crediticio_id')->get()->map(fn ($version) => $version
            ->setAttribute('cargos', $version->comisiones->filter(fn ($c) => $c->esInicial() || $c->momento_cobro === 'cada_pago')
                ->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->concepto->nombre, 'obligatoria' => $c->obligatoria,
                    'importe' => $c->importe, 'tipo' => $c->tipo_importe, 'cobro' => $c->esInicial() ? $c->modalidadInicial() : 'cada_pago'])->values())
            ->unsetRelation('comisiones')
            ->setAttribute('capacidades', \App\Services\Credito\CapacidadesProducto::paraVersion($version))
            ->setAttribute('originacion', app(\App\Services\OriginacionPoliticaService::class)->resumen($version, auth()->user())));
    }

    private function relations(): array
    {
        return ['persona:id,nombre,tipo_persona', 'cliente' => fn ($q) => $q->select(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno'])->conRazonSocial(),
            'sucursal:id,nombre', 'responsable:id,name', 'productoVersion.producto:id,nombre'];
    }
}
