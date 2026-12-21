<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateEmpresaConfiguracionRequest;
use App\Models\EmpresaConfiguracion;
use App\Models\Pais;
use App\Models\RegimenFiscal;
use App\Services\ActivityLogService;
use DateTimeZone;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class EmpresaConfiguracionController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:read configuracion-empresa', only: ['index']),
            new Middleware('permission:update configuracion-empresa', only: ['update']),
        ];
    }

    public function publicar(\App\Http\Requests\Admin\PublicarExpedienteRequest $request, \App\Services\ConfiguracionExpedienteService $servicio)
    {
        $servicio->publicar($request->validated(), $request->user());

        return redirect()->route('admin.configuracion-empresa.index')->with('success', 'Configuración de expediente publicada');
    }

    public function index(\Illuminate\Http\Request $request)
    {
        $request->validate(['modo' => 'nullable|in:consulta,edicion']);
        $configuracion = EmpresaConfiguracion::where('singleton_key', 'default')->first();
        $payload = $configuracion?->toArray() ?? ['singleton_key' => 'default'];
        $integraciones = $configuracion?->integraciones ?? [];
        $payload['integraciones'] = [
            'circulo_credito_host' => $integraciones['circulo_credito_host'] ?? null,
            'circulo_credito_sandbox' => $integraciones['circulo_credito_sandbox'] ?? true,
            'circulo_credito_api_key_configurada' => ! empty($integraciones['circulo_credito_api_key']),
        ];

        return Inertia::render('Admin/ConfiguracionEmpresa/Index', [
            'configuracion' => $payload,
            'expediente' => function () use ($request) {
                $request->validate(['expediente_version' => 'sometimes|integer|min:1']);
                $svc = app(\App\Services\ConfiguracionExpedienteService::class);

                return ['actual' => $svc->leer(), 'seleccion' => $request->filled('expediente_version') ? $svc->leer($request->integer('expediente_version')) : null,
                    'historial' => \Illuminate\Support\Facades\DB::table('expediente_configuraciones')->latest('numero')->get(['numero', 'created_at', 'actor_id']),
                    'usos' => $request->user()->can('read productos-crediticios') ? $svc->usos() : []];
            },
            'configurada' => $configuracion !== null,
            'puedeEditar' => $request->user()->can('update configuracion-empresa'),
            'modoEmpresa' => $request->user()->can('update configuracion-empresa') && $request->input('modo') !== 'consulta' ? 'edicion' : 'consulta',
            'tiposPersona' => [
                ['value' => 'fisica', 'label' => 'Persona física'],
                ['value' => 'moral', 'label' => 'Persona moral'],
            ],
            'regimenesFiscales' => RegimenFiscal::query()
                ->orderBy('clave')
                ->get(['id', 'clave', 'descripcion', 'fisica', 'moral']),
            'paises' => Pais::query()
                ->orderBy('nombre_es')
                ->get(['id', 'nombre_es', 'codigo_iso', 'emoji']),
            'zonasHorarias' => collect(DateTimeZone::listIdentifiers())
                ->map(fn (string $identifier) => ['value' => $identifier, 'label' => str_replace('_', ' ', $identifier)])
                ->values(),
        ]);
    }

    public function update(UpdateEmpresaConfiguracionRequest $request)
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
            $fields = $request->validated();

            $configuracion = EmpresaConfiguracion::lockForUpdate()->firstOrCreate(
                ['singleton_key' => 'default'],
                ['estatus' => 'borrador'],
            );

            $integraciones = $configuracion->integraciones ?? [];
            $incomingIntegraciones = $fields['integraciones'] ?? [];
            $integraciones['circulo_credito_host'] = $incomingIntegraciones['circulo_credito_host'] ?? null;
            $integraciones['circulo_credito_sandbox'] = $incomingIntegraciones['circulo_credito_sandbox'] ?? true;

            if (! empty($incomingIntegraciones['circulo_credito_api_key'])) {
                $integraciones['circulo_credito_api_key'] = $incomingIntegraciones['circulo_credito_api_key'];
            }

            $fields['integraciones'] = $integraciones;
            $fields['singleton_key'] = 'default';

            $configuracion->fill($fields);
            if (! $configuracion->wasRecentlyCreated && ! $configuracion->isDirty()) {
                return back()->with('success', 'Configuración de empresa actualizada');
            }
            $changedFields = array_keys($configuracion->getDirty());
            $configuracion->save();

            $activityLog = app(ActivityLogService::class);
            $activityLog->log(
                event: ActivityEvent::CompanyUpdated,
                description: 'Configuracion de empresa actualizada',
                subject: $configuracion,
                metadata: ['changed_fields' => $changedFields],
                causer: Auth::user(),
            );

            return redirect()->back()->with('success', 'Configuracion de empresa actualizada');
        });
    }
}
