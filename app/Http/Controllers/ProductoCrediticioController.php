<?php

namespace App\Http\Controllers;

use App\Enums\MetodoAmortizacion;
use App\Enums\PeriodicidadCredito;
use App\Http\Requests\ActivarProductoVersionRequest;
use App\Http\Requests\GuardarProductoRequest;
use App\Http\Requests\SimularCreditoRequest;
use App\Models\ConceptoComision;
use App\Models\ProductoCrediticio;
use App\Models\ProductoVersion;
use App\Services\Credito\SimuladorCreditoSimple;
use App\Services\FechaEmpresa;
use App\Services\ProductoVersionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class ProductoCrediticioController extends Controller implements HasMiddleware
{
    use AuthorizesRequests;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:read productos-crediticios', only: ['index']),
            new Middleware('permission:create productos-crediticios', only: ['store']),
            new Middleware('permission:update productos-crediticios', only: ['update']),
            new Middleware('permission:version productos-crediticios', only: ['versionar']),
            new Middleware('permission:activate productos-crediticios', only: ['activar']),
            new Middleware('permission:retire productos-crediticios', only: ['retirar']),
            new Middleware('permission:simulate productos-crediticios', only: ['simular']),
        ];
    }

    public function suspension(\Illuminate\Http\Request $request, int $producto, \App\Services\OfertaService $service)
    {
        $d = $request->validate(['version' => 'nullable|integer|min:1', 'motivo' => 'required|string|min:5|max:1000', 'reanudar' => 'required|boolean'], ['motivo.*' => 'Explica el motivo en 5 a 1000 caracteres.', 'version.*' => 'Selecciona una versión válida.', 'reanudar.*' => 'Selecciona una acción válida.']);
        $service->suspension($request->user(), $producto, $d['version'] ?? null, trim($d['motivo']), $d['reanudar']);

        return back();
    }

    public function index(FechaEmpresa $fechaEmpresa, \Illuminate\Http\Request $request)
    {
        $this->authorize('viewAny', ProductoCrediticio::class);

        return Inertia::render('ProductosCrediticios/Index', [
            'suspensiones' => config('originacion.qa_habilitado') && auth()->user()->can('suspend productos-crediticios') ? \Illuminate\Support\Facades\DB::table('producto_suspensiones')->whereNull('reanudo_id')->get(['producto_id', 'version_id']) : null,
            'capacidadesCredito' => \App\Services\Credito\CatalogoCapacidadesCredito::paraVue(prepararBorradores: true),
            'nuevoProductoDefaults' => fn () => app(ProductoVersionService::class)->predeterminadosNuevoProducto(),
            ...app(\App\Services\CatalogoListadoService::class)->productos($request),
            'conceptosComision' => fn () => ConceptoComision::query()->where('activo', true)->orderBy('nombre')->get(),
            'simuladorDefaults' => fn () => [
                'fecha_disposicion' => $fechaEmpresa->hoy()->toDateString(),
            ],
            'activacionDefaults' => fn () => [
                'hoy' => $fechaEmpresa->hoy()->toDateString(),
                'zona_horaria' => $fechaEmpresa->zonaHoraria(),
                'permite_fecha_pasada' => ! app()->isProduction() && config('originacion.qa_habilitado') === true,
            ],
        ]);
    }

    public function store(GuardarProductoRequest $request, ProductoVersionService $service)
    {
        $this->authorize('create', ProductoCrediticio::class);
        $producto = $service->crear($request->validated(), Auth::id());

        return redirect()->route('productos-crediticios.index', ['producto_id' => $producto->id])->with('success', 'Producto creado como borrador.');
    }

    public function update(GuardarProductoRequest $request, ProductoCrediticio $producto, ProductoVersion $version, ProductoVersionService $service)
    {
        $this->authorize('update', $producto);
        abort_unless($version->producto_crediticio_id === $producto->id, 404);
        $service->actualizar($producto, $version, $request->validated());

        return back()->with('success', 'Borrador actualizado.');
    }

    public function versionar(ProductoCrediticio $producto, ProductoVersion $version, ProductoVersionService $service)
    {
        $this->authorize('version', $producto);
        abort_unless($version->producto_crediticio_id === $producto->id, 404);
        $nueva = $service->nuevaVersion($producto, $version, Auth::id());

        return redirect()->route('productos-crediticios.index', ['producto_id' => $producto->id])->with('success', "Versión {$nueva->numero} creada como borrador.");
    }

    public function activar(ActivarProductoVersionRequest $request, ProductoVersion $version, ProductoVersionService $service)
    {
        $this->authorize('activate', $version);
        $data = $request->validated();
        $version = $service->activar($version, $data['vigente_desde'], (bool) ($data['confirmacion_historica'] ?? false));

        return back()->with('success', $version->estado->value === 'activa' ? 'Versión activada.' : 'Activación programada.');
    }

    public function retirar(ProductoVersion $version, ProductoVersionService $service)
    {
        $this->authorize('retire', $version);
        $service->retirar($version);

        return back()->with('success', 'Versión retirada; su historial se conserva.');
    }

    public function simular(SimularCreditoRequest $request, ProductoVersion $version, SimuladorCreditoSimple $simulador)
    {
        $this->authorize('simulate', $version);
        $data = $request->validated();

        $incluirFormula = app()->environment('local') || (bool) $request->user()?->is_super_admin;

        $resultado = $simulador->simular(
            $version,
            $data['monto'],
            PeriodicidadCredito::from($data['periodicidad']),
            (int) $data['plazo'],
            MetodoAmortizacion::from($data['metodo']),
            CarbonImmutable::parse($data['fecha'], app(FechaEmpresa::class)->zonaHoraria()),
            $data['comisiones_opcionales'] ?? [],
            $incluirFormula,
            (bool) ($data['incluir_impuestos'] ?? false),
            personalizadas: $data['condiciones_personalizadas'] ?? null,
        );
        if (! $request->user()->can(\App\Services\Credito\CalendarioCrediticioService::CONSULTAR)) {
            unset($resultado['calendario_crediticio']);
        }

        return response()->json($resultado);
    }
}
