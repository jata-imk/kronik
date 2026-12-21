<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\SicQuery;
use App\Models\Solicitud;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class HistorialCrediticioController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('read historial-crediticio');
        Gate::authorize('viewAny', Cliente::class);

        return $this->render($request);
    }

    public function show(Request $request, Cliente $cliente)
    {
        Gate::authorize('read historial-crediticio');
        Gate::authorize('view', $cliente);

        return $this->render($request, $cliente);
    }

    private function render(Request $request, ?Cliente $cliente = null)
    {
        $filters = $request->validate([
            'buscar' => 'nullable|string|max:100',
            'estado' => ['nullable', Rule::in(['pending', 'success', 'error'])],
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 25, 50])],
        ], [
            'estado.in' => 'Selecciona un estado de consulta válido.',
            'por_pagina.in' => 'Selecciona 10, 25 o 50 registros por página.',
        ]);
        $consultaSucursal = app(\App\Services\ConsultaSucursal::class);
        $scope = $consultaSucursal->resolver($request, $cliente ? 'all' : 'current');
        // El detalle por cliente conserva su historial autorizado, incluso previo a un traslado.
        $base = $cliente && $scope['scope'] === 'all' && ! $scope['sucursal_id']
            ? SicQuery::query() : $consultaSucursal->aplicar(SicQuery::query(), $scope);
        $queries = $base
            ->select(['id', 'cliente_id', 'sic_id', 'sic_api_id', 'fecha_consulta', 'status', 'sucursal_id', 'ambiente', 'escenario_clave', 'procedencia'])
            ->with([
                'cliente:id,primer_nombre,apellido_paterno,apellido_materno',
                'sucursal:id,nombre',
                'sic:id,nombre',
                'api:id,nombre',
            ])
            ->when($cliente, fn ($q) => $q->where('cliente_id', $cliente->id))
            ->when($filters['estado'] ?? null, fn ($q, $estado) => $q->where('status', $estado))
            ->when($filters['buscar'] ?? null, fn ($q, $buscar) => $q->whereHas('cliente', fn ($c) => $c
                ->where(fn ($names) => $names->whereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$buscar.'%'))->orWhere('primer_nombre', 'like', '%'.$buscar.'%')
                    ->orWhere('apellido_paterno', 'like', '%'.$buscar.'%')
                    ->orWhere('apellido_materno', 'like', '%'.$buscar.'%'))))
            ->orderByDesc('fecha_consulta')->orderByDesc('id')
            ->paginate($filters['por_pagina'] ?? 25)->withQueryString();

        $visibles = \App\Services\SucursalesPersona::visibles(Cliente::query(), $request->user())
            ->whereKey($queries->getCollection()->pluck('cliente_id')->all())->pluck('id')->flip();
        $empresas = Cliente::whereIn('id', $visibles->keys())->whereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral'))->with('datosFiscales')->get()->keyBy('id');
        foreach ($queries as $q) {
            if ($empresa = $empresas->get($q->cliente_id)) {
                $q->cliente->primer_nombre = $empresa->datosFiscales->razon_social;
                $q->cliente->apellido_paterno = $q->cliente->apellido_materno = null;
            }
        }
        $queries->through(fn (SicQuery $consulta) => $consulta->setAttribute('puede_ver_expediente', $visibles->has($consulta->cliente_id)));

        $volverSolicitud = $cliente ? $this->resolverSolicitudContexto($request, $cliente->id) : null;

        return Inertia::render('HistorialCrediticio/Index', [
            'cliente' => $cliente?->esMoral() ? ['id' => $cliente->id, 'primer_nombre' => $cliente->datosFiscales->razon_social] : $cliente?->only(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno']),
            'consultas' => $queries,
            'filters' => [...$filters, ...$scope],
            'sucursales' => $consultaSucursal->opciones(),
            'volverSolicitud' => $volverSolicitud,
            'puedeConsultar' => $request->user()->currentSucursal?->activa && Gate::allows('create circulo-credito')
                && (! $cliente || ($request->user()->operaEnSucursal($cliente->sucursal_id) && Gate::allows('update', $cliente))),
        ]);
    }

    public function detalle(Request $request, SicQuery $consulta, \App\Services\SICs\SicOperacionService $service)
    {
        Gate::authorize('read historial-crediticio');
        Gate::authorize('viewAny', Cliente::class);
        $expedienteVisible = Gate::allows('view', $consulta->cliente);
        abort_unless($expedienteVisible || ($consulta->sucursal_id && $request->user()->sucursales()->whereKey($consulta->sucursal_id)->exists()), 403);
        $consulta->loadMissing([
            'cliente:id,primer_nombre,apellido_paterno,apellido_materno',
            'api:id,clave,nombre',
            'sic:id,nombre',
            'sucursal:id,nombre',
            'solicitudRevision.solicitud:id,folio,cliente_id,sucursal_id',
        ]);
        app(\App\Services\ActivityLogService::class)->log(\App\Enums\ActivityEvent::SicEvidenceViewed, 'Resultado SIC visualizado', $consulta->cliente,
            ['provider' => $consulta->procedencia ?? ($consulta->ambiente === 'qa' && $consulta->estado_operacion ? 'cdc_sandbox' : 'desconocida'), 'related' => ['type' => 'sic_query', 'id' => $consulta->id]], $request->user(),
            teamId: $request->user()->current_team_id, sucursalId: $consulta->sucursal_id, inheritActorContext: false);
        $resultado = $service->leer($consulta, 'resultado');
        if (! $resultado) {
            $resultado = app(\App\Services\SICs\SicResultado::class)->historico($consulta);
        }

        $evolucion = [];
        $evolucionModelo = null;
        if ($resultado['pm'] ?? false) {
            $resultado = \App\Services\SICs\RccPm::presentar($resultado);
            if ($expedienteVisible && ! $consulta->escenario_clave && $consulta->ambiente === 'qa' && $consulta->identidad_hash) {
                $anteriores = SicQuery::where('cliente_id', $consulta->cliente_id)->where('sic_api_id', $consulta->sic_api_id)->where('ambiente', 'qa')->where('identidad_hash', $consulta->identidad_hash)->whereNull('escenario_clave')->where('estado_operacion', 'completada')->where('id', '<=', $consulta->id)->latest('id')->limit(20)->get();
                foreach ($anteriores->reverse() as $fila) {
                    $r = $service->leer($fila, 'resultado');
                    if (($r['estado'] ?? null) !== 'historial' || ($r['fuentes'] ?? null) !== ($resultado['fuentes'] ?? null)) {
                        continue;
                    }
                    $evolucion[] = ['id' => $fila->id, 'fecha' => $fila->fecha_consulta->toDateString(), 'monedas' => \App\Services\SICs\RccPm::presentar($r)['monedas']];
                }
            }
        }
        $modelo = $resultado['scores'][0]['modelo'] ?? null;
        if ($expedienteVisible && ! $consulta->escenario_clave && $consulta->ambiente === 'qa' && $modelo && ! in_array($modelo, ['Modelo no informado', 'Valor heredado sin modelo acreditado'], true)) {
            $evolucionModelo = $modelo;
            foreach (SicQuery::where('cliente_id', $consulta->cliente_id)->where('sic_api_id', $consulta->sic_api_id)
                ->whereNull('escenario_clave')->where('ambiente', 'qa')->where('estado_operacion', 'completada')->orderByDesc('fecha_consulta')->orderByDesc('id')->limit(20)->get()->reverse() as $q) {
                foreach (($service->leer($q, 'resultado')['scores'] ?? []) as $s) {
                    if ($s['modelo'] === $modelo) {
                        $evolucion[] = ['etiqueta' => $q->fecha_consulta->format('d/m/Y').' #'.$q->id, 'score' => $s['valor']];
                        break;
                    }
                }
            }
        }

        $volverSolicitud = $this->resolverSolicitudContexto($request, $consulta->cliente_id, $consulta->solicitudRevision?->solicitud);

        return Inertia::render('HistorialCrediticio/Show', [
            'resumen' => $resultado ? app(\App\Services\SICs\SicResumen::class)->construir($resultado, $consulta->ambiente !== null) : null,
            'puedeVerExpediente' => $expedienteVisible,
            'puedeConciliar' => $consulta->ambiente === 'qa' && $consulta->estado_operacion === 'incierta'
                && Gate::allows('reconcile circulo-credito') && Gate::allows('create circulo-credito') && app(\App\Services\SICs\SicOperacionService::class)->puedeConciliar($consulta, $request->user()),
            'evolucion' => $evolucion,
            'evolucionModelo' => $evolucionModelo,
            'volverSolicitud' => $volverSolicitud,
            'consulta' => [
                ...$consulta->only(['id', 'fecha_consulta', 'status', 'ambiente', 'estado_operacion', 'http_status', 'solicitud_revision_id', 'procedencia', 'escenario_clave']),
                'cliente' => $expedienteVisible && $consulta->cliente->esMoral() ? ['id' => $consulta->cliente_id, 'primer_nombre' => $consulta->cliente->datosFiscales->razon_social] : $consulta->cliente->only(['id', 'primer_nombre', 'apellido_paterno', 'apellido_materno']),
                'servicio' => $consulta->api?->nombre,
                'api_clave' => $consulta->api?->clave,
                'proveedor' => $consulta->sic?->nombre,
                'sucursal' => $consulta->sucursal?->only(['id', 'nombre']),
            ],
            'escenarioQa' => $consulta->escenario_clave ? array_intersect_key($service->leer($consulta, 'escenario') ?? [], array_flip(['clave', 'nombre', 'version', 'procedencia'])) : null,
            'resultado' => $resultado,
            'eventos' => \App\Models\SicEvento::where('sic_query_id', $consulta->id)->with('actor:id,name')->orderBy('id')
                ->get(['id', 'estado', 'actor_id', 'created_at'])->map(fn ($evento) => [
                    ...$evento->only(['id', 'estado', 'created_at']),
                    'actor' => $evento->actor?->only(['name']),
                    'automatico' => in_array($evento->estado, ['enviando', 'completada', 'error', 'cancelada', 'incierta', 'respuesta_tardia'], true),
                ]),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    private function resolverSolicitudContexto(Request $request, int $clienteId, ?Solicitud $asociada = null): ?array
    {
        $solicitada = $request->integer('solicitud')
            ? Solicitud::find($request->integer('solicitud'), ['id', 'folio', 'cliente_id', 'sucursal_id'])
            : null;
        $candidata = $solicitada && $solicitada->cliente_id === $clienteId ? $solicitada : null;
        if (! $candidata && $asociada && $asociada->cliente_id === $clienteId) {
            $candidata = $asociada;
        }
        if (! $candidata || ! Gate::allows('view', $candidata)) {
            return null;
        }

        return [
            'id' => $candidata->id,
            'folio' => $candidata->folio ?? 'SOL-'.$candidata->id,
            'url' => route('solicitudes.show', ['solicitud' => $candidata, 'enfocar' => 'requisitos']),
        ];
    }

    public function conciliar(Request $request, SicQuery $consulta, \App\Services\SICs\SicOperacionService $service)
    {
        Gate::authorize('reconcile circulo-credito');
        abort_unless($service->puedeConciliar($consulta, $request->user()), 403);
        $data = $request->validate(['motivo' => ['required', 'string', 'min:20', 'max:1000'],
            'referencia' => ['required', 'string', 'max:100'], 'confirmacion_revision' => ['accepted']],
            ['confirmacion_revision.accepted' => 'Confirma que revisaste el intento con el proveedor y que no hay un resultado acreditable.'],
            ['motivo' => 'motivo de conciliación', 'referencia' => 'referencia de revisión con el proveedor']);
        $service->conciliar($consulta, $data, $request->user());

        return redirect()->route('consultas-sic.show', $consulta)->with('success', 'Intento conciliado sin resultado acreditable. Se conserva toda su historia.');
    }
}
