<?php

namespace App\Http\Controllers;

use App\Http\Requests\CapturaComercialRequest;
use App\Models\CapturaComercial;
use App\Services\CapturaComercialService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CapturaComercialController extends Controller
{
    private const CAMPOS = ['id', 'nombre', 'tipo_persona', 'estado', 'atendio', 'email', 'telefono', 'codigo_pais', 'created_at'];

    public function index(Request $request, CapturaComercialService $service)
    {
        $actor = $request->user();
        $crear = $actor->can('create', \App\Models\Cliente::class);
        $leer = $actor->can('read clientes');
        abort_unless($crear || $leer, 403);
        $sucursal = $service->contexto($actor);
        abort_unless($request->query('modo', 'capturas') === 'capturas', 404);
        $consulta = CapturaComercial::where('sucursal_id', $sucursal)
            ->when(! $leer, fn ($q) => $q->where('capturista_id', $actor->id));

        $id = $request->validate(['captura' => ['nullable', 'integer', 'min:1']])['captura'] ?? null;
        $seleccion = $id ? (clone $consulta)->findOrFail($id) : null;
        $puedeCapturar = $crear && config('identidad-clientes.escritura_habilitada');
        $puedeResolver = $puedeCapturar && $seleccion?->estado === 'pendiente';
        $busqueda = $puedeResolver ? $service->buscar($actor, $seleccion->getAttributes()) : [];
        $cliente = $leer && $seleccion?->persona_id ? \App\Models\Cliente::where('persona_id', $seleccion->persona_id)->first() : null;

        return Inertia::render('Prospectos/Index', [
            'capturas' => $consulta->latest('id')->paginate(20, ['id', 'nombre', 'tipo_persona', 'estado', 'created_at'])->withQueryString(),
            'seleccion' => $seleccion?->only(self::CAMPOS),
            'candidatos' => $busqueda['candidatos'] ?? [],
            'revision' => $busqueda['revision'] ?? null,
            'puedeSolicitar' => $seleccion?->persona_id && $seleccion->estado !== 'pendiente'
                && config('identidad-clientes.escritura_habilitada') && $actor->can('create', \App\Models\Solicitud::class),
            'personaId' => $seleccion?->persona_id && $seleccion->estado !== 'pendiente' ? $seleccion->persona_id : null,
            'puedeCotizar' => $seleccion?->persona_id && $seleccion->estado !== 'pendiente'
                && $actor->can('create', \App\Models\Cotizacion::class),
            'puedeVerCotizaciones' => $seleccion?->persona_id && $seleccion->estado !== 'pendiente'
                && $actor->can('viewAny', \App\Models\Cotizacion::class),
            'clienteId' => $cliente && $actor->can('view', $cliente) ? $cliente->id : null,
            'contexto' => [$actor->current_team_id, $sucursal],
            'puedeCapturar' => $puedeCapturar,
            'puedeResolver' => $puedeResolver,
        ]);
    }

    public function buscar(CapturaComercialRequest $request, CapturaComercialService $service)
    {
        $this->comprobarContexto($request);

        return response()->json($service->buscar($request->user(), $request->validated()))->header('Cache-Control', 'private, no-store');
    }

    public function store(CapturaComercialRequest $request, CapturaComercialService $service)
    {
        $this->comprobarContexto($request);
        $captura = $service->crear($request->user(), $request->safe()->except('contexto'));

        return to_route('prospectos.index', ['captura' => $captura->id]);
    }

    public function resolver(Request $request, CapturaComercialService $service, int $captura)
    {
        $service->autorizarRevision($request->user(), CapturaComercial::findOrFail($captura));
        $datos = $request->validate([
            'revision' => ['required', 'string', 'size:64'],
            'accion' => ['required', 'in:vincular,distinta'],
            'persona_id' => ['nullable', 'required_if:accion,vincular', 'integer', 'min:1'],
            'contexto' => ['sometimes', 'array', 'size:2'],
            'contexto.*' => ['integer', 'min:1'],
        ]);
        $this->comprobarContexto($request);
        $service->resolver($request->user(), $captura, $datos);

        return to_route('prospectos.index', ['captura' => $captura]);
    }

    private function comprobarContexto(Request $request): void
    {
        $actor = $request->user();
        $actual = [(int) $actor->current_team_id, (int) $actor->current_sucursal_id];
        if ($request->has('contexto') && array_map('intval', array_values($request->input('contexto'))) !== $actual) {
            throw \Illuminate\Validation\ValidationException::withMessages(['contexto' => 'Cambió el equipo o la sucursal. Abre la captura de nuevo.']);
        }
    }
}
