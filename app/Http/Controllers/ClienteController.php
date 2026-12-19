<?php

namespace App\Http\Controllers;

use App\Http\Requests\Clientes\StoreClienteRequest;
use App\Http\Requests\Clientes\TransferClienteRequest;
use App\Http\Requests\Clientes\UpdateClienteRequest;
use App\Models\Cliente;
use App\Models\Sucursal;
use App\Services\ClienteService;
use App\Services\PaisService;
use App\Services\RegimenFiscalService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ClienteController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:read clientes', only: ['index', 'show']),
            new Middleware('permission:create clientes|update clientes', only: ['create', 'store']),
            new Middleware('permission:update clientes', only: ['edit', 'update']),
            new Middleware('permission:delete clientes', only: ['destroy']),
        ];
    }

    public function index(Request $request, ClienteService $clienteService)
    {
        $consulta = app(\App\Services\ConsultaSucursal::class);
        $scope = $consulta->resolver($request);
        [$clientes, $filters] = app(\App\Services\ClienteListadoService::class)->pagina($request, $scope);

        foreach ($clientes as $key => $cliente) {
            $cliente->ocultarDatosPersonalesLegados();
            $clientes[$key]['nombre_completo'] = $cliente->denominacion();
            $clientes[$key]['relaciones_count'] =
                (int) $cliente['vinculos_count'] +
                (int) $cliente['vinculos_entrantes_count'];
            $clientes[$key]['can_update'] = $request->user()->can('update', $cliente);
            $clientes[$key]['can_delete'] = $request->user()->can('delete', $cliente);
            $clientes[$key]['can_transfer'] = $request->user()->can('transfer clientes')
                && ($request->user()->is_super_admin
                    || $request->user()->operaEnSucursal($cliente->sucursal_id));
        }

        return Inertia::render('Clientes/Index', [
            'view' => $request->routeIs('clientes.expedientes.index') ? 'expedientes' : 'clientes',
            'clientes' => $clientes,
            'can' => [
                'create' => $request->user()->can('create', Cliente::class),
                'update' => $request->user()->can('update clientes'),
                'delete' => $request->user()->can('delete clientes'),
                'transfer' => $request->user()->can('transfer clientes'),
            ],
            'filters' => [...$filters, ...$scope],
            'sucursales' => fn () => $request->user()->can('transfer clientes')
                ? ($request->user()->is_super_admin
                    ? Sucursal::query()->where('activa', true)->orderBy('nombre')->get(['id', 'nombre', 'clave'])
                    : $request->user()->sucursales()->where('activa', true)->orderBy('nombre')->get(['sucursales.id', 'nombre', 'clave']))
                : [],
        ]);
    }

    public function create(Request $request, PaisService $paisService, RegimenFiscalService $regimenFiscalService)
    {
        $paises = $paisService->readAll(['id', 'nombre_es', 'nombre_nativo', 'codigo_iso', 'emoji']);
        $sexos = [
            ['value' => 'masculino', 'label' => 'Masculino'],
            ['value' => 'femenino', 'label' => 'Femenino'],
        ];

        $tiposPersona = [
            ['value' => 'fisica', 'label' => 'Fisica'],
            ['value' => 'moral', 'label' => 'Moral'],
        ];

        $regimenesFiscales = $regimenFiscalService->readAll(['id', 'clave', 'descripcion', 'fisica', 'moral']);

        $origen = null;
        if ($request->has('solicitud')) {
            $solicitud = \App\Models\Solicitud::findOrFail($request->integer('solicitud'));
            abort_unless($request->user()->can('update', $solicitud) && $request->user()->can('create', Cliente::class)
                && ! $solicitud->cliente_id && $solicitud->persona_id && $solicitud->estado->editable(), 403);
            abort_unless(config('identidad-clientes.escritura_habilitada') && $request->user()->operaEnSucursal($solicitud->sucursal_id), 403);
            if (Cliente::where('persona_id', $solicitud->persona_id)->exists()) {
                return redirect()->route('solicitudes.show', $solicitud);
            }
            $origen = ['solicitud' => $solicitud->id, 'version' => $solicitud->lock_version];
        }

        return Inertia::render('Clientes/Create', [
            'origenSolicitud' => $origen,
            'titularSolicitud' => $origen ? $solicitud->persona->only(['nombre', 'tipo_persona']) : null,
            'paises' => $paises,
            'sexos' => $sexos,
            'tiposPersona' => $tiposPersona,
            'rfcsGenericosPermitidos' => \App\Rules\Rfc::genericos(),
            'regimenesFiscales' => $regimenesFiscales,
        ]);
    }

    public function store(StoreClienteRequest $request, ClienteService $clienteService)
    {
        if ($request->has('solicitud')) {
            $datos = $request->validate(['solicitud' => 'required|integer|min:1', 'version' => 'required|integer|min:0']);
            $solicitud = \App\Models\Solicitud::findOrFail($datos['solicitud']);
            $clienteService->completarSolicitud($request->validated(), $solicitud, $datos['version']);

            return redirect()->route('solicitudes.show', $solicitud);
        }
        $cliente = $clienteService->store($request->validated());

        return response()->redirectToRoute('clientes.expediente.show', ['cliente' => $cliente->id]);
    }

    public function show(Request $request, Cliente $cliente, PaisService $paisService, RegimenFiscalService $regimenFiscalService)
    {
        Gate::authorize('view', $cliente);
        $paises = $paisService->readAll(['id', 'nombre_es', 'nombre_nativo', 'codigo_iso', 'emoji']);
        $sexos = [
            ['value' => 'masculino', 'label' => 'Masculino'],
            ['value' => 'femenino', 'label' => 'Femenino'],
        ];

        $tiposPersona = [
            ['value' => 'fisica', 'label' => 'Fisica'],
            ['value' => 'moral', 'label' => 'Moral'],
        ];

        $regimenesFiscales = $regimenFiscalService->readAll(['id', 'clave', 'descripcion', 'fisica', 'moral']);

        return Inertia::render('Clientes/Show', [
            'readOnly' => true,
            'cliente' => $cliente->load(['datosFiscales', 'direcciones.pais', 'direcciones.codigoPostal.divisionAdministrativa.padre.padre'])->ocultarDatosPersonalesLegados(),
            'communicationConsents' => Gate::allows('read comunicaciones')
                ? \App\Models\CommunicationConsent::where('team_id', $request->user()->current_team_id)
                    ->where('cliente_id', $cliente->id)->latest()->get()
                    ->map(fn ($item) => $item->only(['id', 'channel', 'purpose', 'granted_at', 'revoked_at'])
                        + ['effective_status' => app(\App\Services\Communications\CommunicationOrchestrator::class)->consentStatus($item, $cliente)])
                : null,
            'communicationCatalog' => Gate::allows('read comunicaciones')
                ? [
                    'channels' => app(\App\Services\Communications\ChannelRegistry::class)->labels(),
                    'purposes' => \App\Enums\CommunicationConsentPurpose::labels(),
                ]
                : null,
            'canManageCommunications' => Gate::allows('manage comunicaciones') && Gate::allows('update', $cliente),
            'paises' => $paises,
            'sexos' => $sexos,
            'tiposPersona' => $tiposPersona,
            'rfcsGenericosPermitidos' => \App\Rules\Rfc::genericos(),
            'regimenesFiscales' => $regimenesFiscales,
        ]);
    }

    public function edit(Request $request, Cliente $cliente, PaisService $paisService, RegimenFiscalService $regimenFiscalService)
    {
        Gate::authorize('update', $cliente);
        $paises = $paisService->readAll(['id', 'nombre_es', 'nombre_nativo', 'codigo_iso', 'emoji']);
        $sexos = [
            ['value' => 'masculino', 'label' => 'Masculino'],
            ['value' => 'femenino', 'label' => 'Femenino'],
        ];

        $tiposPersona = [
            ['value' => 'fisica', 'label' => 'Fisica'],
            ['value' => 'moral', 'label' => 'Moral'],
        ];

        $regimenesFiscales = $regimenFiscalService->readAll(['id', 'clave', 'descripcion', 'fisica', 'moral']);

        return Inertia::render('Clientes/Update', [
            'action' => 'clientes.update',
            'readOnly' => false,
            'cliente' => $cliente->load(['datosFiscales', 'direcciones.pais', 'direcciones.codigoPostal.divisionAdministrativa.padre.padre'])->ocultarDatosPersonalesLegados(),
            'paises' => $paises,
            'sexos' => $sexos,
            'tiposPersona' => $tiposPersona,
            'rfcsGenericosPermitidos' => \App\Rules\Rfc::genericos(),
            'regimenesFiscales' => $regimenesFiscales,
        ]);
    }

    public function update(UpdateClienteRequest $request, Cliente $cliente, ClienteService $clienteService)
    {
        $clienteService->update($cliente, $request->validated());

        return response()->redirectToRoute('clientes.edit', ['cliente' => $cliente->id]);
    }

    public function destroy(Cliente $cliente, ClienteService $clienteService)
    {
        Gate::authorize('delete', $cliente);
        $clienteService->destroy($cliente);

        return response()->redirectToRoute('clientes.index');
    }

    public function transfer(TransferClienteRequest $request, Cliente $cliente, ClienteService $service)
    {
        $service->transferir($cliente, (int) $request->validated('sucursal_id'), $request->user());

        return back()->with('success', 'Cliente trasladado');
    }
}
