<?php

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Enums\DocumentoGeneradoEstado;
use App\Enums\DocumentoPlantillaTipo;
use App\Enums\DocumentoPlantillaVersionEstado;
use App\Http\Requests\EmitirCotizacionRequest;
use App\Http\Requests\SimularCotizacionRequest;
use App\Models\CapturaComercial;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\DocumentoPlantillaVersion;
use App\Models\Persona;
use App\Models\ProductoVersion;
use App\Services\ActivityLogService;
use App\Services\CotizacionListadoService;
use App\Services\CotizacionService;
use App\Services\Credito\CapacidadesProducto;
use App\Services\Credito\CatalogoCapacidadesCredito;
use App\Services\Documentos\RespuestaArchivoPrivado;
use App\Services\FechaEmpresa;
use App\Services\SucursalesPersona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class CotizacionController extends Controller
{
    public function index(Request $request, CotizacionListadoService $listado)
    {
        $resultado = $listado->listar($request);
        if (isset($resultado['redirect_cotizacion_id'])) {
            return redirect()->route('cotizaciones.show', $resultado['redirect_cotizacion_id']);
        }

        return Inertia::render('Cotizaciones/Index', $resultado);
    }

    public function create(Request $request, FechaEmpresa $fechaEmpresa, CotizacionService $service)
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', Cotizacion::class);

        $query = $request->validate([
            'anterior_id' => ['nullable', 'integer', 'min:1'],
            'version_id' => ['nullable', 'integer', 'min:1'],
            'antecedente_id' => ['nullable', 'integer', 'min:1'],
            'cliente_id' => ['nullable', 'integer', 'min:1'],
            'captura_id' => ['nullable', 'integer', 'min:1'],
            'persona_id' => ['nullable', 'integer', 'min:1'],
            'monto' => ['nullable', 'decimal:0,4', 'gt:0'],
            'periodicidad' => ['nullable', 'string', 'max:20'],
            'plazo' => ['nullable', 'integer', 'min:1', 'max:600'],
            'metodo' => ['nullable', 'string', 'max:30'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'incluir_impuestos' => ['nullable', 'boolean'],
            'comisiones_opcionales' => ['nullable', 'array'],
            'comisiones_opcionales.*' => ['integer', 'min:1'],
            'ajustes' => ['nullable', 'string', 'max:4096'],
        ]);

        $revision = null;
        if (isset($query['anterior_id'])) {
            $revision = \App\Models\Propuesta::visibles($actor)->where('sucursal_id', $actor->current_sucursal_id)->findOrFail($query['anterior_id']);
            $entrada = $revision->snapshot['entrada'];
            $query = [
                'antecedente_id' => $revision->antecedente_id,
                'persona_id' => $entrada['persona_id'] ?? null,
                'cliente_id' => $entrada['cliente_id'] ?? null,
                'captura_id' => $entrada['captura_comercial_id'] ?? null,
            ];
        }

        $antecedente = null;
        if (! empty($query['antecedente_id'])) {
            $antecedente = Cotizacion::query()->findOrFail((int) $query['antecedente_id']);
            Gate::forUser($actor)->authorize('view', $antecedente);
        }

        $destinatarioInicial = $this->resolverDestinatarioInicial($query, $antecedente, $actor, $service);
        $hoy = $fechaEmpresa->hoy();

        $versiones = ProductoVersion::disponiblesParaOriginacion($hoy)
            ->whereHas('producto', fn ($q) => $q->where('activo', true))
            ->with(['producto:id,clave,nombre', 'periodicidades', 'reglas', 'comisiones.concepto'])
            ->orderByDesc('id')
            ->get()
            ->map(function (ProductoVersion $version) {
                $caps = CapacidadesProducto::paraVersion($version);
                if ($caps['problemas'] !== []) {
                    return null;
                }

                return [
                    'id' => $version->id,
                    'producto_id' => $version->producto_crediticio_id,
                    'producto_nombre' => $version->producto?->nombre,
                    'producto_clave' => $version->producto?->clave,
                    'numero' => $version->numero,
                    'moneda' => $version->moneda ?: 'MXN',
                    'monto_minimo' => $version->monto_minimo,
                    'monto_maximo' => $version->monto_maximo,
                    'tasa_ordinaria_anual' => $version->tasa_ordinaria_anual,
                    'tasa_moratoria_anual' => $version->tasa_moratoria_anual,
                    'cat_aplica' => (bool) $version->cat_aplica,
                    'cat_no_aplica_motivo' => $version->cat_no_aplica_motivo,
                    'fiscalidad' => $version->fiscalidad,
                    'capacidades' => $caps,
                    'comisiones' => $version->comisiones->map(fn ($c) => [
                        'id' => $c->id,
                        'concepto' => $c->concepto?->only(['id', 'clave', 'nombre']),
                        'tipo_importe' => $c->tipo_importe,
                        'importe' => $c->importe,
                        'momento_cobro' => $c->momento_cobro,
                        'modalidad_cobro' => $c->modalidad_cobro,
                        'evento_cobro' => $c->evento_cobro,
                        'obligatoria' => (bool) $c->obligatoria,
                        'incluye_cat' => (bool) $c->incluye_cat,
                        'fiscalidad' => $c->fiscalidad,
                    ])->values()->all(),
                ];
            })
            ->filter()
            ->values()
            ->all();

        $plantillas = DocumentoPlantillaVersion::query()
            ->where('estado', DocumentoPlantillaVersionEstado::Activa)
            ->whereHas('plantilla', fn ($q) => $q->where('activa', true)->where('tipo', DocumentoPlantillaTipo::Cotizacion))
            ->with('plantilla:id,clave,nombre')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'plantilla_id' => $v->documento_plantilla_id,
                'nombre' => $v->plantilla?->nombre,
                'clave' => $v->plantilla?->clave,
                'numero' => $v->numero,
            ])
            ->values()
            ->all();

        $prefill = $this->construirPrefill($query, $antecedente, $hoy->toDateString());
        if ($revision) {
            $pers = $entrada['condiciones_personalizadas'] ?? [];
            $ajustes = array_intersect_key($pers, array_flip(['tasa_ordinaria_anual', 'tasa_moratoria_anual']));
            foreach ($pers['comisiones'] ?? [] as $cargo) {
                $ajustes[$cargo['id']] = $cargo['importe'];
            }
            $prefill = [
                'anterior_id' => $revision->id,
                'ajustes' => $ajustes,
                'monto' => (float) $entrada['monto'],
                'producto_version_id' => $revision->producto_version_id,
                ...array_intersect_key($entrada, array_flip(['periodicidad', 'metodo', 'plazo', 'fecha', 'comisiones_opcionales', 'oferta_dias', 'reserva_dias'])),
            ];
        }

        return Inertia::render('Cotizaciones/Create', [
            'versiones' => $versiones,
            'plantillas' => $plantillas,
            'capacidadesCredito' => CatalogoCapacidadesCredito::paraVue(),
            'destinatarioInicial' => $destinatarioInicial,
            'puedeBuscarPersonas' => $actor->can('read clientes') || $actor->can('create', Cliente::class),
            'antecedente' => $antecedente ? ['id' => $antecedente->id, 'folio' => $antecedente->folio] : null,
            'prefill' => $prefill,
            'contexto' => [$actor->current_team_id, $actor->current_sucursal_id],
            'sucursalActiva' => $actor->currentSucursal?->activa ? $actor->currentSucursal->only(['id', 'nombre', 'clave']) : null,
        ]);
    }

    public function personas(Request $request)
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('create', Cotizacion::class);
        $data = $request->validate(['buscar' => ['required', 'string', 'min:2', 'max:100']]);

        if (! $actor->currentSucursal?->activa) {
            return response()->json([])->header('Cache-Control', 'private, no-store');
        }

        $puedeLeerClientes = $actor->can('read clientes');
        $puedeCrearClientes = $actor->can('create', Cliente::class);
        if (! $puedeLeerClientes && ! $puedeCrearClientes) {
            return response()->json([])->header('Cache-Control', 'private, no-store');
        }

        $oficina = (int) $actor->current_sucursal_id;
        $termino = trim($data['buscar']);
        $resultados = [];
        $vistos = [];

        if ($puedeLeerClientes) {
            $clientes = SucursalesPersona::visibles(Cliente::query()->with('datosFiscales'), $actor, $oficina)
                ->where(fn ($q) => $q->where('primer_nombre', 'like', '%'.$termino.'%')
                    ->orWhere('apellido_paterno', 'like', '%'.$termino.'%')
                    ->orWhereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$termino.'%')))
                ->orderBy('id')
                ->limit(15)
                ->get();

            foreach ($clientes as $cliente) {
                $clave = $cliente->persona_id ? 'p:'.$cliente->persona_id : 'c:'.$cliente->id;
                $vistos[$clave] = true;
                $resultados[] = [
                    'origen' => 'cliente',
                    'persona_id' => $cliente->persona_id,
                    'cliente_id' => $cliente->id,
                    'captura_comercial_id' => null,
                    'tipo_persona' => $cliente->esMoral() ? 'moral' : 'fisica',
                    'nombre' => $cliente->denominacion(),
                    'atendio' => null,
                ];
            }
        }

        $capturas = CapturaComercial::query()
            ->where('sucursal_id', $oficina)
            ->when(! $puedeLeerClientes, fn ($q) => $q->where('capturista_id', $actor->id))
            ->whereNotNull('persona_id')
            ->where('estado', '!=', 'pendiente')
            ->where('nombre', 'like', '%'.$termino.'%')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        foreach ($capturas as $captura) {
            $clave = 'p:'.$captura->persona_id;
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $resultados[] = [
                'origen' => 'prospecto',
                'persona_id' => $captura->persona_id,
                'cliente_id' => null,
                'captura_comercial_id' => $captura->id,
                'tipo_persona' => $captura->tipo_persona ?: 'fisica',
                'nombre' => $captura->nombre,
                'atendio' => $captura->tipo_persona === 'moral' ? $captura->atendio : null,
            ];
        }

        return response()->json(array_slice($resultados, 0, 20))->header('Cache-Control', 'private, no-store');
    }

    public function simular(SimularCotizacionRequest $request, CotizacionService $service)
    {
        return response()->json($service->simular($request->validated(), $request->user()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(EmitirCotizacionRequest $request, CotizacionService $service)
    {
        $cotizacion = $service->emitir($request->validated(), $request->user());

        return redirect()->route('cotizaciones.show', $cotizacion)
            ->with('success', "Cotización {$cotizacion->folio} emitida. El PDF informativo original se está preparando.");
    }

    public function show(Request $request, Cotizacion $cotizacion, CotizacionService $service)
    {
        Gate::forUser($request->user())->authorize('view', $cotizacion);

        return Inertia::render('Cotizaciones/Show', [
            'cotizacion' => $service->presentarDetalle($cotizacion, $request->user()),
        ]);
    }

    public function status(Request $request, Cotizacion $cotizacion)
    {
        Gate::forUser($request->user())->authorize('view', $cotizacion);
        $doc = $cotizacion->documentoGenerado;
        $listo = $doc && $doc->estado === DocumentoGeneradoEstado::Generado && $doc->archivo_hash !== null;

        return response()->json([
            'id' => $cotizacion->id,
            'folio' => $cotizacion->folio,
            'estado' => $doc?->estado->value,
            'error_mensaje' => $doc?->error_mensaje,
            'generado_en' => $doc?->generado_en?->toIso8601String(),
            'archivo_hash' => $doc?->archivo_hash,
            'view_url' => $listo ? route('cotizaciones.pdf.view', $cotizacion) : null,
            'download_url' => $listo && Gate::forUser($request->user())->allows('download', $cotizacion) ? route('cotizaciones.pdf.download', $cotizacion) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function retry(Request $request, Cotizacion $cotizacion, CotizacionService $service)
    {
        Gate::forUser($request->user())->authorize('retry', $cotizacion);
        $service->reintentar($cotizacion, $request->user());

        return back()->with('success', 'Se solicitó el reintento de generación del PDF original.');
    }

    public function viewPdf(Request $request, Cotizacion $cotizacion, RespuestaArchivoPrivado $files, ActivityLogService $activity)
    {
        Gate::forUser($request->user())->authorize('view', $cotizacion);

        return $this->servirPdf($request, $cotizacion, $files, $activity, download: false);
    }

    public function downloadPdf(Request $request, Cotizacion $cotizacion, RespuestaArchivoPrivado $files, ActivityLogService $activity)
    {
        Gate::forUser($request->user())->authorize('download', $cotizacion);

        return $this->servirPdf($request, $cotizacion, $files, $activity, download: true);
    }

    private function servirPdf(Request $request, Cotizacion $cotizacion, RespuestaArchivoPrivado $files, ActivityLogService $activity, bool $download)
    {
        $doc = $cotizacion->documentoGenerado;
        abort_unless($doc && $doc->estado === DocumentoGeneradoEstado::Generado && $doc->disk && $doc->path && $doc->archivo_hash, 404);
        $storage = Storage::disk($doc->disk);
        abort_unless($storage->exists($doc->path), 404);
        $absolute = $storage->path($doc->path);
        abort_unless(hash_equals($doc->archivo_hash, hash_file('sha256', $absolute)), 409, 'La integridad del PDF original conservado no coincide con su huella.');

        $event = $download ? ActivityEvent::QuotePdfDownloaded : ActivityEvent::QuotePdfViewed;
        $activity->log(
            $event,
            $event->label(),
            $cotizacion,
            [
                'related' => ['type' => 'documento_generado', 'id' => $doc->id],
                'result' => $download ? 'downloaded' : 'viewed',
            ],
            $request->user(),
            teamId: $request->user()->current_team_id,
            sucursalId: $cotizacion->sucursal_id,
            inheritActorContext: false,
        );

        return $files->make($doc->disk, $doc->path, $doc->nombre_archivo, $download);
    }

    private function resolverDestinatarioInicial(array $query, ?Cotizacion $antecedente, $actor, CotizacionService $service): ?array
    {
        $oficina = (int) $actor->current_sucursal_id;

        if (! empty($query['captura_id'])) {
            $captura = CapturaComercial::query()->where('sucursal_id', $oficina)->findOrFail((int) $query['captura_id']);
            abort_unless($service->puedeAccederCaptura($actor, $captura), 403);
            abort_unless($captura->persona_id && $captura->estado !== 'pendiente', 403);
            $vinculada = DB::table('persona_sucursal')
                ->where('persona_id', $captura->persona_id)
                ->where('sucursal_id', $oficina)
                ->whereNotNull('primera_captura_id')
                ->exists();
            abort_unless($vinculada, 403);
            $persona = Persona::query()->findOrFail($captura->persona_id);

            return [
                'origen' => 'prospecto',
                'persona_id' => $persona->id,
                'cliente_id' => null,
                'captura_comercial_id' => $captura->id,
                'tipo_persona' => $persona->tipo_persona ?: $captura->tipo_persona,
                'nombre' => $persona->nombre ?: $captura->nombre,
                'atendio' => ($persona->tipo_persona ?: $captura->tipo_persona) === 'moral' ? $captura->atendio : null,
                'mostrar_nombre_pdf' => true,
            ];
        }

        if (! empty($query['cliente_id'])) {
            $cliente = Cliente::query()->with('datosFiscales')->findOrFail((int) $query['cliente_id']);
            Gate::forUser($actor)->authorize('view', $cliente);

            return [
                'origen' => 'cliente',
                'persona_id' => $cliente->persona_id,
                'cliente_id' => $cliente->id,
                'captura_comercial_id' => null,
                'tipo_persona' => $cliente->esMoral() ? 'moral' : 'fisica',
                'nombre' => $cliente->denominacion(),
                'atendio' => null,
                'mostrar_nombre_pdf' => true,
            ];
        }

        if (! empty($query['persona_id'])) {
            $persona = Persona::query()->findOrFail((int) $query['persona_id']);
            abort_unless($service->puedeAccederPersona($actor, $persona, $oficina), 403);
            $clienteCandidato = Cliente::query()->with('datosFiscales')->where('persona_id', $persona->id)->first();
            $cliente = ($clienteCandidato && Gate::forUser($actor)->allows('view', $clienteCandidato)) ? $clienteCandidato : null;

            return [
                'origen' => $cliente ? 'cliente' : 'prospecto',
                'persona_id' => $persona->id,
                'cliente_id' => $cliente?->id,
                'captura_comercial_id' => null,
                'tipo_persona' => $persona->tipo_persona ?: ($cliente?->esMoral() ? 'moral' : 'fisica'),
                'nombre' => $persona->nombre ?: $cliente?->denominacion(),
                'atendio' => null,
                'mostrar_nombre_pdf' => true,
            ];
        }

        if ($antecedente) {
            $dest = $antecedente->escenario_snapshot['destinatario'] ?? [];
            $mismaSucursal = (int) $antecedente->sucursal_id === $oficina;
            $capturaObj = ($mismaSucursal && $antecedente->captura_comercial_id)
                ? CapturaComercial::query()->find($antecedente->captura_comercial_id)
                : null;
            $capturaId = ($capturaObj && $service->puedeAccederCaptura($actor, $capturaObj)) ? $capturaObj->id : null;
            $clienteObj = $antecedente->cliente_id ? Cliente::query()->find($antecedente->cliente_id) : null;
            $clienteId = ($clienteObj && Gate::forUser($actor)->allows('view', $clienteObj)) ? $clienteObj->id : null;
            $personaObj = $antecedente->persona_id ? Persona::query()->find($antecedente->persona_id) : null;
            $personaId = ($personaObj && ($clienteId !== null || $capturaId !== null || $service->puedeAccederPersona($actor, $personaObj, $oficina)))
                ? $personaObj->id
                : null;

            return [
                'origen' => $clienteId ? 'cliente' : ($personaId ? 'prospecto' : 'libre'),
                'persona_id' => $personaId,
                'cliente_id' => $clienteId,
                'captura_comercial_id' => $capturaId,
                'tipo_persona' => $dest['tipo_persona'] ?? null,
                'nombre' => $antecedente->nombre_visible_pdf,
                'atendio' => $antecedente->atendio_visible_pdf,
                'mostrar_nombre_pdf' => $antecedente->mostrar_nombre_pdf,
            ];
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function construirPrefill(array $query, ?Cotizacion $antecedente, string $hoy): array
    {
        if ($antecedente) {
            $snap = $antecedente->escenario_snapshot;
            $entradas = $snap['entradas'] ?? [];
            $ajustes = [];
            $pers = $entradas['condiciones_personalizadas'] ?? null;
            if (is_array($pers)) {
                foreach (['tasa_ordinaria_anual', 'tasa_moratoria_anual'] as $t) {
                    if (isset($pers[$t])) {
                        $ajustes[$t] = (string) $pers[$t];
                    }
                }
                foreach ($pers['comisiones'] ?? [] as $cargo) {
                    if (isset($cargo['id'], $cargo['importe'])) {
                        $ajustes[(string) $cargo['id']] = (string) $cargo['importe'];
                    }
                }
            }

            return [
                'producto_version_id' => $antecedente->producto_version_id,
                'documento_plantilla_version_id' => $antecedente->documento_plantilla_version_id,
                'monto' => (float) ($entradas['monto'] ?? $antecedente->monto),
                'periodicidad' => $entradas['periodicidad'] ?? $antecedente->periodicidad,
                'plazo' => (int) ($entradas['plazo'] ?? $antecedente->plazo),
                'metodo' => $entradas['metodo'] ?? $antecedente->metodo,
                'fecha' => $hoy,
                'incluir_impuestos' => (bool) ($entradas['incluir_impuestos'] ?? $antecedente->incluir_impuestos),
                'comisiones_opcionales' => $entradas['comisiones_opcionales'] ?? [],
                'ajustes' => $ajustes,
            ];
        }

        $ajustes = [];
        if (! empty($query['ajustes'])) {
            $decoded = json_decode($query['ajustes'], true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    if (is_scalar($v) && (in_array((string) $k, ['tasa_ordinaria_anual', 'tasa_moratoria_anual'], true) || ctype_digit((string) $k))) {
                        $ajustes[(string) $k] = (string) $v;
                    }
                }
            }
        }

        return [
            'producto_version_id' => isset($query['version_id']) ? (int) $query['version_id'] : null,
            'documento_plantilla_version_id' => null,
            'monto' => isset($query['monto']) ? (float) $query['monto'] : null,
            'periodicidad' => $query['periodicidad'] ?? null,
            'plazo' => isset($query['plazo']) ? (int) $query['plazo'] : null,
            'metodo' => $query['metodo'] ?? null,
            'fecha' => $query['fecha'] ?? $hoy,
            'incluir_impuestos' => (bool) ($query['incluir_impuestos'] ?? false),
            'comisiones_opcionales' => array_values(array_map('intval', $query['comisiones_opcionales'] ?? [])),
            'ajustes' => $ajustes,
        ];
    }
}
