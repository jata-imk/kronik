<?php

namespace App\Http\Controllers;

use App\Http\Requests\CapturaComercialRequest;
use App\Models\CapturaComercial;
use App\Services\CapturaComercialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class CapturaComercialController extends Controller
{
    private const CAMPOS = ['id', 'nombre', 'tipo_persona', 'estado', 'atendio', 'email', 'telefono', 'codigo_pais', 'created_at'];

    public function index(Request $request, CapturaComercialService $service)
    {
        $actor = $request->user();
        abort_unless($actor->canAny(['read prospectos', 'create prospectos', 'resolve prospectos', 'resolve institutional prospectos']), 403);
        $sucursal = $service->contexto($actor);
        $modo = $request->query('modo', 'capturas');
        abort_unless(in_array($modo, ['capturas', 'revision', 'institucional'], true), 404);
        $consulta = CapturaComercial::query();
        if ($modo === 'capturas') {
            $consulta->where('sucursal_id', $sucursal);
            if (! $actor->can('read prospectos')) {
                $consulta->where('capturista_id', $actor->can('create prospectos') ? $actor->id : null);
            }
        } else {
            Gate::authorize($modo === 'institucional' ? 'resolve institutional prospectos' : 'resolve prospectos');
            if ($modo === 'revision') {
                $consulta->where('sucursal_revision_id', $sucursal);
            }
        }

        $id = $request->validate(['captura' => ['nullable', 'integer', 'min:1']])['captura'] ?? null;
        $seleccion = $id ? (clone $consulta)->findOrFail($id) : null;
        $puedeResolver = $modo !== 'capturas' && $seleccion?->estado === 'pendiente' && config('identidad-clientes.escritura_habilitada');
        if ($modo !== 'capturas') {
            $consulta->where('estado', 'pendiente');
        }

        return Inertia::render('Prospectos/Index', [
            'capturas' => $consulta->latest('id')->paginate(20, ['id', 'nombre', 'tipo_persona', 'estado', 'created_at'])->withQueryString(),
            'seleccion' => $seleccion?->only(self::CAMPOS),
            'candidatos' => $puedeResolver
                ? $service->opciones($service->candidatosRevision($actor, $seleccion), $seleccion->nombre, $seleccion->tipo_persona, $actor->can('viewAny', \App\Models\Solicitud::class)) : [],
            'modo' => $modo,
            'contexto' => [$actor->current_team_id, $sucursal],
            'puedeCapturar' => $actor->can('create prospectos') && config('identidad-clientes.escritura_habilitada'),
            'puedeRevisar' => $actor->can('resolve prospectos'),
            'puedeRevisarInstitucional' => $actor->can('resolve institutional prospectos'),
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
            'accion' => ['required', 'in:vincular,distinta'],
            'persona_id' => ['nullable', 'required_if:accion,vincular', 'integer', 'min:1'],
            'contexto' => ['sometimes', 'array', 'size:2'],
            'contexto.*' => ['integer', 'min:1'],
        ]);
        $this->comprobarContexto($request);
        $service->resolver($request->user(), $captura, $datos);

        return to_route('prospectos.index', ['modo' => $request->user()->can('resolve institutional prospectos') ? 'institucional' : 'revision']);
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
