<?php

namespace App\Http\Controllers;

use App\Enums\ActivityEvent;
use App\Enums\ClienteDocumentoEstado;
use App\Enums\ClienteDocumentoTipo;
use App\Http\Requests\Clientes\StoreClienteDocumentoRequest;
use App\Http\Requests\Clientes\UpdateClienteDocumentoEstadoRequest;
use App\Models\Cliente;
use App\Models\ClienteDocumento;
use App\Models\Solicitud;
use App\Models\SolicitudRevision;
use App\Services\ActivityLogService;
use App\Services\ClienteDocumentoService;
use App\Services\Documentos\RespuestaArchivoPrivado;
use App\Services\SolicitudDocumentoService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClienteDocumentoController extends Controller
{
    public function store(StoreClienteDocumentoRequest $request, Cliente $cliente, ClienteDocumentoService $service)
    {
        $service->upload($cliente, $request->safe()->except('archivo'), $request->file('archivo'));

        return back()->with('success', 'Documento recibido');
    }

    public function storeParaSolicitud(
        StoreClienteDocumentoRequest $request,
        ClienteDocumentoService $service,
        SolicitudDocumentoService $contexto,
        Solicitud $solicitud,
        SolicitudRevision $revision,
        Cliente $cliente,
        ClienteDocumentoTipo $tipo,
        ?ClienteDocumento $documento = null,
    ) {
        $contexto->autorizar($solicitud, $revision, $cliente, $tipo, $documento);
        if ($request->validated('tipo') !== $tipo->value) {
            throw ValidationException::withMessages(['tipo' => 'El tipo de documento debe coincidir con el requisito de la solicitud.']);
        }

        $recibido = $service->upload($cliente, [
            ...$request->safe()->except('archivo', 'accion_documental'),
            'reemplaza_documento_id' => $documento?->id,
        ], $request->file('archivo'), $request->validated('accion_documental'),
            fn () => $contexto->exigirRevisionVigente($solicitud, $revision, $cliente, $request->user()));

        return redirect()->route('clientes.expediente.show', SolicitudDocumentoService::parametrosExpediente($solicitud, $revision, $cliente, $tipo->value, $recibido))
            ->with('success', 'Documento recibido');
    }

    public function updateStatusParaSolicitud(
        UpdateClienteDocumentoEstadoRequest $request,
        ClienteDocumentoService $service,
        SolicitudDocumentoService $contexto,
        Solicitud $solicitud,
        SolicitudRevision $revision,
        Cliente $cliente,
        ClienteDocumentoTipo $tipo,
        ClienteDocumento $documento,
    ) {
        $contexto->autorizar($solicitud, $revision, $cliente, $tipo, $documento);
        $service->changeStatus(
            $documento,
            ClienteDocumentoEstado::from($request->validated('estado')),
            $request->user(),
            $request->validated('motivo_rechazo'),
            fn () => $contexto->exigirRevisionVigente($solicitud, $revision, $cliente, $request->user()),
        );

        return back()->with('success', 'Estado documental actualizado');
    }

    public function updateStatus(
        UpdateClienteDocumentoEstadoRequest $request,
        Cliente $cliente,
        ClienteDocumento $documento,
        ClienteDocumentoService $service,
    ) {
        Gate::authorize('update', $cliente);
        $this->ensureOwnership($cliente, $documento);
        $service->changeStatus(
            $documento,
            ClienteDocumentoEstado::from($request->validated('estado')),
            $request->user(),
            $request->validated('motivo_rechazo'),
        );

        return back()->with('success', 'Estado documental actualizado');
    }

    public function view(Cliente $cliente, ClienteDocumento $documento, RespuestaArchivoPrivado $files)
    {
        $this->ensureOwnership($cliente, $documento);
        Gate::authorize('view', $cliente);
        abort_unless($documento->path, 404);

        app(ActivityLogService::class)->log(
            event: ActivityEvent::ClientDocumentViewed,
            description: 'Documento de cliente visualizado',
            subject: $cliente,
            metadata: ['related' => ['type' => 'cliente_documento', 'id' => $documento->id]],
            causer: request()->user(),
            teamId: request()->user()?->current_team_id,
            sucursalId: $cliente->sucursal_id,
            inheritActorContext: false,
        );

        return $files->make($documento->disk, $documento->path, $documento->nombre_original);
    }

    public function download(Cliente $cliente, ClienteDocumento $documento, RespuestaArchivoPrivado $files)
    {
        $this->ensureOwnership($cliente, $documento);
        Gate::authorize('view', $cliente);
        abort_unless($documento->path, 404);

        app(ActivityLogService::class)->log(
            event: ActivityEvent::ClientDocumentDownloaded,
            description: 'Documento de cliente descargado',
            subject: $cliente,
            metadata: ['related' => ['type' => 'cliente_documento', 'id' => $documento->id]],
            causer: request()->user(),
            teamId: request()->user()?->current_team_id,
            sucursalId: $cliente->sucursal_id,
            inheritActorContext: false,
        );

        return $files->make($documento->disk, $documento->path, $documento->nombre_original, true);
    }

    private function ensureOwnership(Cliente $cliente, ClienteDocumento $documento): void
    {
        abort_unless($documento->cliente_id === $cliente->id, 404);
    }
}
