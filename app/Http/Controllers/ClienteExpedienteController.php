<?php

namespace App\Http\Controllers;

use App\Enums\ClienteDocumentoEstado;
use App\Enums\ClienteDocumentoTipo;
use App\Enums\ClienteGarantiaTipo;
use App\Enums\ClienteReferenciaTipo;
use App\Enums\ClienteVinculoRol;
use App\Enums\ConsentimientoSicMedio;
use App\Enums\DocumentoPlantillaTipo;
use App\Enums\DocumentoPlantillaVersionEstado;
use App\Http\Requests\Clientes\UpdateClienteKycRequest;
use App\Models\Cliente;
use App\Models\ClienteDocumento;
use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantilla;
use App\Models\EmpresaConfiguracion;
use App\Models\Solicitud;
use App\Models\SolicitudRevision;
use App\Services\ClienteDocumentoService;
use App\Services\ClienteExpedienteService;
use App\Services\FechaEmpresa;
use App\Services\SolicitudDocumentoService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ClienteExpedienteController extends Controller
{
    private const PESTANAS = ['perfil', 'sociedad', 'documentos', 'referencias', 'vinculados', 'garantias', 'consentimientos'];

    public function show(Cliente $cliente, SolicitudDocumentoService $contexto, ClienteDocumentoService $documentos)
    {
        Gate::authorize('view', $cliente);
        if (request()->hasAny(['revision', 'tipo', 'documento'])) {
            $ids = [];
            foreach (['solicitud', 'revision', 'documento'] as $campo) {
                $valor = request()->query($campo);
                if ($campo === 'documento' && $valor === null) {
                    continue;
                }
                $ids[$campo] = filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                abort_unless($ids[$campo] !== false, 404);
            }
            $tipo = request()->query('tipo');
            abort_unless(is_string($tipo) && ClienteDocumentoTipo::tryFrom($tipo), 404);

            return $this->documentoSolicitud($contexto, $documentos,
                Solicitud::findOrFail($ids['solicitud']), SolicitudRevision::findOrFail($ids['revision']),
                $cliente, ClienteDocumentoTipo::from($tipo),
                isset($ids['documento']) ? ClienteDocumento::findOrFail($ids['documento']) : null);
        }
        $pestana = request()->query('pestana');
        if ($pestana === 'sociedad' && ! $cliente->esMoral()) {
            abort(404);
        }
        $solicitud = request()->integer('solicitud') ? Solicitud::find(request()->integer('solicitud'), ['id', 'folio', 'cliente_id', 'sucursal_id']) : null;
        // Return link only for an authorized request of this same client (link from the request stepper).
        $volver = $solicitud && $solicitud->cliente_id === $cliente->id && $solicitud->sucursal_id == request()->user()->current_sucursal_id && Gate::allows('view', $solicitud)
            ? ['url' => route('solicitudes.show', ['solicitud' => $solicitud, 'enfocar' => 'requisitos']), 'folio' => $solicitud->folio ?? 'SOL-'.$solicitud->id]
            : null;

        $requisito = null;
        if ($volver && $pestana === 'documentos' && $cliente->esMoral() && request()->filled('requisito_pm')) {
            $foto = $solicitud->revisiones()->latest('numero')->first()?->snapshot;
            $requisito = collect(app(\App\Services\RequisitosOperacionService::class)->documentos($cliente,
                $foto['politica_originacion']['condiciones']['documentos_pm'] ?? [], $foto['participantes'] ?? []))
                ->firstWhere('clave', request()->query('requisito_pm'));
        }

        return $this->expediente($cliente, null, [
            'operacion' => $volver ? app(\App\Services\PendientesExpedienteService::class)->operacion($solicitud->refresh(), $cliente) : null,
            'solicitudId' => $volver ? $solicitud->id : null,
            'requisitoPm' => $requisito ? \Illuminate\Support\Arr::only($requisito, ['nombre', 'clase', 'titular']) : null,
            'pestanaInicial' => is_string($pestana) && in_array($pestana, self::PESTANAS, true) ? $pestana : null,
            'volverSolicitud' => $volver,
        ]);
    }

    public function documentoSolicitud(
        SolicitudDocumentoService $contexto,
        ClienteDocumentoService $documentos,
        Solicitud $solicitud,
        SolicitudRevision $revision,
        Cliente $cliente,
        ClienteDocumentoTipo $tipo,
        ?ClienteDocumento $documento = null,
    ) {
        $contexto->autorizar($solicitud, $revision, $cliente, $tipo, $documento);
        $revisionVigente = $contexto->revisionVigente($solicitud, $revision);
        $actual = $documentos->actual($cliente, $tipo->value);
        $cargaPendiente = request()->query('carga') === 'pendiente';
        $seleccion = $documento ?? $actual;
        $sinArchivo = $seleccion?->estado === ClienteDocumentoEstado::Pendiente && ! $seleccion->path;
        if ($revisionVigente && $seleccion && (! $documento || ($cargaPendiente && ! $sinArchivo))) {
            $destino = SolicitudDocumentoService::parametrosExpediente($solicitud, $revision, $cliente, $tipo->value, $seleccion);
            if ($sinArchivo) {
                $destino['carga'] = 'pendiente';
            }
            $pagina = filter_var(request()->query('documentos_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($pagina !== false) {
                $destino['documentos_page'] = $pagina;
            }
            request()->session()->keep('errors');

            return redirect()->route('clientes.expediente.show', $destino);
        }
        if (! $revisionVigente && $cargaPendiente) {
            $documento = null;
        }
        $historico = $documento !== null && $documento->id !== $actual?->id;
        $disponible = $documentos->archivoDisponible($documento);
        $fechaCorte = app(FechaEmpresa::class)->hoy()->toDateString();
        $accion = ! $historico && $revisionVigente && $contexto->puedeGestionar($solicitud, $cliente, request()->user())
            ? $documentos->accionPendiente($documento, $disponible, $fechaCorte)
            : null;
        $parametros = SolicitudDocumentoService::parametros($solicitud, $revision, $cliente, $tipo->value, $documento);

        return $this->expediente($cliente, [
            'tipo' => $tipo->value,
            'folio' => $solicitud->folio,
            'documento' => $documento ? [
                ...$documento->only(['id', 'tipo', 'nombre', 'nombre_original', 'estado', 'version', 'motivo_rechazo']),
                'vence_en' => $documento->vence_en?->toDateString(),
            ] : null,
            'historico' => $historico,
            'revision_vigente' => $revisionVigente,
            'archivo_disponible' => $disponible,
            'fecha_vencida' => ! $documentos->vigente($documento, $fechaCorte),
            'accion' => $accion,
            'carga_url' => in_array($accion, ['cargar', 'sustituir'], true)
                ? route('solicitudes.documentos.store', $parametros)
                : null,
            'revision_url' => $accion === 'revisar' ? route('solicitudes.documentos.estado.update', $parametros) : null,
            'volver_url' => route('solicitudes.show', ['solicitud' => $solicitud, 'enfocar' => 'requisitos']),
            'expediente_url' => route('clientes.expediente.show', ['cliente' => $cliente, 'pestana' => 'documentos', 'solicitud' => $solicitud]),
        ], ['pestanaInicial' => 'documentos'], $fechaCorte);
    }

    private function expediente(Cliente $cliente, ?array $documentoSolicitud = null, array $contexto = [], ?string $fechaCorte = null)
    {
        $cliente->load([
            'sucursal:id,nombre',
            'paisNacimiento',
            'datosFiscales.regimenFiscal',
            'documentos.revisor:id,name',
            'referencias',
            'vinculos' => fn ($q) => $q->whereHas('vinculado', fn ($v) => \App\Services\SucursalesPersona::visibles($v, request()->user()))->with('vinculado.datosFiscales'),
            'vinculosEntrantes' => fn ($q) => $q->whereHas('cliente', fn ($v) => \App\Services\SucursalesPersona::visibles($v, request()->user()))->with('cliente.datosFiscales'),
            'garantias' => fn ($q) => $q->with(['propietario' => fn ($v) => \App\Services\SucursalesPersona::visibles($v->getQuery(), request()->user())->with('datosFiscales')]),
            'consentimientosSic.registrador:id,name',
        ]);

        $moral = $cliente->esMoral();
        $actuales = $cliente->documentos->where('es_actual', true);
        $documentos = app(ClienteDocumentoService::class);
        $fechaCorte ??= app(FechaEmpresa::class)->hoy()->toDateString();
        foreach ($cliente->documentos as $documento) {
            $documento->setAttribute('archivo_disponible', $documentos->archivoDisponible($documento));
            $documento->setAttribute('fecha_vencida', ! $documentos->vigente($documento, $fechaCorte));
        }
        $perfil = collect([
            $moral ? null : $cliente->ocupacion,
            $cliente->actividad_economica,
            $cliente->ingresos_mensuales,
            $cliente->egresos_mensuales,
            $cliente->origen_recursos,
        ])->filter(fn ($value) => filled($value))->count();

        $relaciones = $cliente->vinculos
            ->map(fn ($vinculo) => [
                'id' => $vinculo->id,
                'direccion' => 'saliente',
                'rol' => $vinculo->rol->value,
                'notas' => $vinculo->notas,
                'cliente' => $vinculo->vinculado,
                'puede_eliminar' => true,
            ])
            ->concat($cliente->vinculosEntrantes->map(fn ($vinculo) => [
                'id' => $vinculo->id,
                'direccion' => 'entrante',
                'rol' => $vinculo->rol->value,
                'notas' => $vinculo->notas,
                'cliente' => $vinculo->cliente,
                'puede_eliminar' => false,
            ]))
            ->values();

        return Inertia::render('Clientes/Expediente', [
            'politicaDocumental' => app(\App\Services\ConfiguracionExpedienteService::class)->leer(),
            'solicitudId' => $contexto['solicitudId'] ?? null,
            'pendienteElegido' => is_string(request()->query('pendiente')) ? request()->query('pendiente') : null,
            'pendientes' => $contexto['operacion'] ?? app(\App\Services\PendientesExpedienteService::class)->evaluar($cliente, ['expediente_version' => app(\App\Services\ConfiguracionExpedienteService::class)->leer()['numero']]),
            'renovaciones' => app(\App\Services\RenovacionEconomicaService::class)->historial($cliente),
            'versionPerfil' => app(\App\Services\RenovacionEconomicaService::class)->version($cliente),
            'cliente' => $cliente->ocultarDatosPersonalesLegados(),
            'sociedad' => $moral ? app(\App\Services\IntegracionMoralService::class)->leer($cliente, $fechaCorte) : null,
            'documentoSolicitud' => $documentoSolicitud,
            'pestanaInicial' => $contexto['pestanaInicial'] ?? null,
            'requisitoPm' => $contexto['requisitoPm'] ?? null,
            'volverSolicitud' => $contexto['volverSolicitud'] ?? null,
            'relaciones' => $relaciones,
            'clientesDisponibles' => $this->candidatos($cliente, ''),
            'resumen' => [
                'perfil_completado' => $perfil,
                'perfil_total' => $moral ? 4 : 5,
                'documentos_recibidos' => $actuales->whereNotNull('path')->count(),
                'documentos_validados' => $actuales->where('estado', ClienteDocumentoEstado::Validado)->count(),
                'documentos_requeridos' => $moral ? max(1, $actuales->count()) : count(ClienteDocumentoTipo::requeridos()),
            ],
            'opciones' => [
                'documentos' => $this->options(ClienteDocumentoTipo::cases(), [
                    'ine' => 'INE',
                    'comprobante_domicilio' => 'Comprobante de domicilio',
                    'constancia_fiscal' => 'Constancia fiscal',
                    'comprobante_ingresos' => 'Comprobante de ingresos',
                    'adicional' => 'Documento adicional',
                ]),
                'estados_documento' => $this->options(ClienteDocumentoEstado::cases()),
                'referencias' => $this->options(ClienteReferenciaTipo::cases()),
                'vinculos' => $this->options(ClienteVinculoRol::cases()),
                'garantias' => $this->options(ClienteGarantiaTipo::cases()),
                'medios_consentimiento' => $this->options(ConsentimientoSicMedio::cases()),
                'moneda' => EmpresaConfiguracion::query()->value('moneda') ?? 'MXN',
            ],
            'can' => [
                'update' => request()->user()->can('update', $cliente),
                'generate_document' => request()->user()->can('update', $cliente),
                'read_documents' => request()->user()->can('view', $cliente),
                'download_documents' => request()->user()->can('view', $cliente),
            ],
            'documentosGenerados' => fn () => request()->user()->can('view', $cliente)
                ? $cliente->documentosGenerados()
                    ->where(fn ($q) => $q->whereNull('documentable_type')->orWhere('documentable_type', '!=', 'solicitud_paquetes'))
                    ->with(['version:id,documento_plantilla_id,numero', 'version.plantilla:id,nombre'])
                    ->latest('solicitado_en')
                    ->paginate(10, ['id', 'documento_plantilla_version_id', 'estado', 'nombre_archivo', 'solicitado_en', 'generado_en', 'error_mensaje'], 'documentos_page')
                    ->withQueryString()
                : DocumentoGenerado::query()
                    ->whereRaw('1 = 0')
                    ->paginate(10, ['id', 'documento_plantilla_version_id', 'estado', 'nombre_archivo', 'solicitado_en', 'generado_en', 'error_mensaje'], 'documentos_page'),
            'plantillasDocumentos' => fn () => request()->user()->can('update', $cliente)
                ? DocumentoPlantilla::query()
                    ->whereIn('tipo', [DocumentoPlantillaTipo::ConsentimientoSic->value, DocumentoPlantillaTipo::Garantia->value])
                    ->where('activa', true)
                    ->with(['versiones' => fn ($query) => $query->select('id', 'documento_plantilla_id', 'numero')->where('estado', DocumentoPlantillaVersionEstado::Activa)->latest('numero')])
                    ->orderBy('nombre')->get(['id', 'nombre', 'tipo'])->filter(fn ($plantilla) => $plantilla->versiones->isNotEmpty())->values()
                : [],
        ]);
    }

    public function clientes(\Illuminate\Http\Request $request, Cliente $cliente)
    {
        Gate::authorize('view', $cliente);
        $data = $request->validate(['buscar' => 'nullable|string|max:100']);

        return $this->candidatos($cliente, $data['buscar'] ?? '');
    }

    private function candidatos(Cliente $cliente, string $buscar)
    {
        return \App\Services\SucursalesPersona::visibles(Cliente::query(), request()->user())->whereKeyNot($cliente->id)
            ->with('datosFiscales:id,cliente_id,rfc,razon_social,tipo_persona')
            ->when($buscar !== '', fn ($query) => $query->where(function ($query) use ($buscar) {
                foreach (preg_split('/\s+/u', trim($buscar), -1, PREG_SPLIT_NO_EMPTY) as $term) {
                    $query->where(fn ($q) => $q->where('primer_nombre', 'like', "%{$term}%")
                        ->orWhereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', "%{$term}%"))
                        ->orWhere('segundo_nombre', 'like', "%{$term}%")->orWhere('apellido_paterno', 'like', "%{$term}%")
                        ->orWhere('apellido_materno', 'like', "%{$term}%")
                        ->orWhereHas('datosFiscales', fn ($fiscal) => $fiscal->where('rfc', 'like', "%{$term}%")));
                }
            }))
            ->orderBy('primer_nombre')->orderBy('id')->limit(20)
            ->get(['id', 'primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno']);
    }

    public function updateProfile(UpdateClienteKycRequest $request, Cliente $cliente, ClienteExpedienteService $service)
    {
        if ($request->boolean('confirmar')) {
            app(\App\Services\RenovacionEconomicaService::class)->confirmar($cliente, $request->validated());

            return back()->with('success', 'Revisión económica confirmada');
        }
        $service->updateProfile($cliente, $request->safe()->except('confirmar', 'operacion', 'version_perfil', 'configuracion'), $request->validated('version_perfil'));

        return back()->with('success', 'Perfil economico actualizado');
    }

    private function options(array $cases, array $labels = []): array
    {
        return collect($cases)->map(fn ($case) => [
            'value' => $case->value,
            'label' => $labels[$case->value] ?? str($case->value)->replace('_', ' ')->title()->toString(),
        ])->all();
    }
}
