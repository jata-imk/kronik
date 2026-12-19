<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Exceptions\AuditoriaIdentidadNoDisponible;
use App\Models\Cliente;
use App\Models\CodigoPostal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Contracts\Activity as ActivityContract;

class ClienteService
{
    public function __construct(
        private readonly ClienteExpedienteService $expedienteService,
        private readonly ClienteDocumentoService $documentoService,
        private readonly ClienteConsentimientoSicService $consentimientoService,
        private readonly ActivityLogService $activityLog,
        private readonly ClienteIdentidadService $identidadService,
    ) {}

    public function readAll(?int $sucursalId = null)
    {
        return $this->query()->when($sucursalId, fn ($q) => $q->where('sucursal_id', $sucursalId))->get();
    }

    public function query(): \Illuminate\Database\Eloquent\Builder
    {
        return Cliente::query()

            ->with(['sucursal:id,nombre,clave',
                'paisNacimiento',
                'datosFiscales.regimenFiscal',
                'direcciones' => [
                    'pais',
                    'codigoPostal.divisionAdministrativa.padre.padre',
                    'divisionAdministrativaUno',
                    'divisionAdministrativaDos',
                    'divisionAdministrativaTres',
                ],
            ])->withCount(['vinculos', 'vinculosEntrantes']);
    }

    public function completarSolicitud(array $data, \App\Models\Solicitud $solicitud, int $version): void
    {
        DB::transaction(function () use ($data, $solicitud, $version) {
            abort_unless(config('identidad-clientes.escritura_habilitada'), 403);
            ContactoComercial::bloquear();
            $solicitud = \App\Models\Solicitud::lockForUpdate()->findOrFail($solicitud->id);
            $actor = Auth::user();
            abort_unless($actor->can('update', $solicitud) && $actor->operaEnSucursal($solicitud->sucursal_id)
                && $solicitud->persona_id && ! $solicitud->cliente_id && $solicitud->estado->editable(), 403);
            $persona = \App\Models\Persona::lockForUpdate()->findOrFail($solicitud->persona_id);
            if ($persona->cliente_origen_id || $persona->tipo_persona !== $data['datos_fiscales']['tipo_persona']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'datos_fiscales.tipo_persona' => 'Verifica el tipo de persona y si ya tiene expediente.',
                ]);
            }
            $cliente = $this->store($data, $persona);
            app(SolicitudService::class)->vincular($solicitud, $version, $cliente->id, $actor);
        });
    }

    public function store(array $data, ?\App\Models\Persona $persona = null)
    {
        return DB::transaction(function () use ($data, $persona) {
            if (config('identidad-clientes.escritura_habilitada')) {
                ContactoComercial::bloquear();
            }
            app(EmpresaOperacionService::class)->exigir(\App\Enums\OperacionEmpresa::Capturar, Auth::user());
            $sucursalId = Auth::user()?->current_sucursal_id;
            if (! $sucursalId || ! Auth::user()?->currentSucursal?->activa) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'sucursal_id' => 'Selecciona una sucursal activa antes de crear un cliente.',
                ]);
            }

            $data['sucursal_id'] = $sucursalId;
            $cliente = Cliente::create($data);
            if ($persona) {
                $persona->forceFill(['cliente_origen_id' => $cliente->id])->save();
            }

            $cliente->datosFiscales()->create($data['datos_fiscales']);
            $this->expedienteService->initializeChecklist($cliente);

            foreach ($data['direcciones'] as $direccion) {
                $direccion['entidad_id'] = $cliente->id;
                $direccion['entidad_tipo'] = 'clientes';

                $direccion = $this->completePostalData($direccion);

                if (($direccion['tipo'] ?? null) === 'operativo' && $cliente->esMoral()) {
                    // El catálogo físico conserva las claves históricas personal y fiscal.
                    $direccion['tipo'] = 'personal';
                }
                if (! isset($direccion['tipo'])) {
                    $direccion['tipo'] = 'personal';
                }

                if (! isset($direccion['coordenadas'])) {
                    $direccion['coordenadas'] = [
                        'lat' => 0,
                        'lng' => 0,
                    ];
                }

                $cliente->direcciones()->create($direccion);
            }

            $identidadCambiada = config('identidad-clientes.escritura_habilitada')
                && $this->identidadService->sincronizar($cliente) === true;
            if ($identidadCambiada) {
                $this->identidadService->exigirAuditoriaTransaccional();
            }

            $actividad = $this->activityLog->log(
                event: ActivityEvent::ClientCreated,
                description: 'Cliente creado',
                subject: $cliente,
                metadata: ['changed_fields' => $this->activityLog->fieldNames($data)],
                causer: Auth::user(),
                teamId: Auth::user()?->current_team_id,
                sucursalId: $cliente->sucursal_id,
                inheritActorContext: false,
            );
            if ($identidadCambiada && ! $actividad) {
                throw new AuditoriaIdentidadNoDisponible;
            }

            return $cliente;
        });
    }

    public function update(Cliente $cliente, array $data)
    {
        return DB::transaction(function () use ($cliente, $data) {
            if (config('identidad-clientes.escritura_habilitada')) {
                ContactoComercial::bloquear();
            }
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            if ($cliente->esMoral()) {
                \Illuminate\Support\Facades\Gate::authorize('update', $cliente);
            }
            if (isset($data['datos_fiscales']) && $cliente->datosFiscales()->count() > 1) {
                throw \Illuminate\Validation\ValidationException::withMessages(['datos_fiscales.tipo_persona' => 'Hay varios registros fiscales. Concilia la identidad antes de modificarla.']);
            }
            $cliente->fill($data);
            $changed = $cliente->isDirty();
            $cliente->save();

            if (isset($data['datos_fiscales'])) {
                $fiscal = $cliente->datosFiscales()->updateOrCreate([], $data['datos_fiscales']);
                $changed = $changed || $fiscal->wasRecentlyCreated || array_diff(array_keys($fiscal->getChanges()), ['updated_at']) !== [];
            }

            if (isset($data['direcciones'])) {
                foreach ($data['direcciones'] as $direccion) {
                    $direccion['entidad_id'] = $cliente->id;
                    $direccion['entidad_tipo'] = 'clientes';

                    $direccion = $this->completePostalData($direccion);

                    if (($direccion['tipo'] ?? null) === 'operativo' && $cliente->esMoral()) {
                        // El catálogo físico conserva las claves históricas personal y fiscal.
                        $direccion['tipo'] = 'personal';
                    }
                    if (! isset($direccion['tipo'])) {
                        $direccion['tipo'] = 'personal';
                    }

                    if (! isset($direccion['coordenadas'])) {
                        $direccion['coordenadas'] = [
                            'lat' => 0,
                            'lng' => 0,
                        ];
                    }

                    $address = $cliente->direcciones()->updateOrCreate(['tipo' => $direccion['tipo']], $direccion);
                    $changed = $changed || $address->wasRecentlyCreated || array_diff(array_keys($address->getChanges()), ['updated_at']) !== [];
                }
            }

            $identidadCambiada = config('identidad-clientes.escritura_habilitada')
                && $this->identidadService->sincronizar($cliente) === true;
            if ($identidadCambiada) {
                $this->identidadService->exigirAuditoriaTransaccional();
            }

            if ($changed || $identidadCambiada) {
                $evento = $changed ? ActivityEvent::ClientUpdated : ActivityEvent::ClientIdentityRepaired;
                $actividad = $this->activityLog->log(
                    event: $evento,
                    description: $evento->label(),
                    subject: $cliente,
                    metadata: $changed ? ['changed_fields' => $this->activityLog->fieldNames($data)] : [
                        'related' => ['type' => 'persona', 'id' => $cliente->persona_id],
                        'result' => 'aplicado',
                    ],
                    causer: Auth::user(),
                    teamId: Auth::user()?->current_team_id,
                    sucursalId: $cliente->sucursal_id,
                    inheritActorContext: false,
                );
                if ($identidadCambiada && ! $actividad) {
                    throw new AuditoriaIdentidadNoDisponible;
                }
            }

            return $cliente;
        });
    }

    public function destroy(Cliente $cliente)
    {
        return DB::transaction(function () use ($cliente) {
            ContactoComercial::bloquear();
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
            if ($cliente->sicQueries()->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cliente' => 'No se puede eliminar un cliente con consultas SIC. Su evidencia debe conservarse.',
                ]);
            }
            if (\App\Models\Solicitud::where('cliente_id', $cliente->id)->when($cliente->persona_id, fn ($q, $id) => $q->orWhere('persona_id', $id))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'cliente' => 'No se puede eliminar un cliente con solicitudes. Su expediente debe conservarse.',
                ]);
            }
            if (DB::table('cliente_participaciones')->where('cliente_id', $cliente->id)->exists()
                || DB::table('cliente_constituciones')->where('cliente_id', $cliente->id)->exists()
                || $cliente->documentos()->whereNotNull('clase_pm')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['cliente' => 'El expediente conserva historial societario y no puede eliminarse.']);
            }
            $tieneIdentidad = $cliente->persona_id !== null;
            if ($tieneIdentidad) {
                $this->identidadService->exigirAuditoriaTransaccional();
                if (! $this->auditarBaja($cliente)) {
                    throw new AuditoriaIdentidadNoDisponible;
                }
            }

            $this->documentoService->deleteFilesFor($cliente);
            $this->consentimientoService->deleteFilesFor($cliente);
            $cliente->direcciones()->delete();
            $cliente->datosFiscales()->delete();
            $cliente->delete();
            $this->identidadService->retirarCopia($cliente);
            if (! $tieneIdentidad) {
                $this->auditarBaja($cliente);
            }
        });
    }

    private function auditarBaja(Cliente $cliente): ?ActivityContract
    {
        return $this->activityLog->log(
            event: ActivityEvent::ClientDeleted,
            description: 'Cliente eliminado',
            subject: $cliente,
            metadata: ['result' => 'deleted'],
            causer: Auth::user(),
            teamId: Auth::user()?->current_team_id,
            sucursalId: $cliente->sucursal_id,
            inheritActorContext: false,
        );
    }

    public function transferir(Cliente $cliente, int $targetId, \App\Models\User $actor): void
    {
        DB::transaction(function () use ($cliente, $targetId, $actor) {
            ContactoComercial::bloquear();
            $cliente = Cliente::whereKey($cliente->id)->lockForUpdate()->firstOrFail();
            $sourceId = $cliente->sucursal_id;
            if (! $actor->is_super_admin) {
                abort_unless($actor->operaEnSucursal($sourceId) && $actor->sucursales()->whereKey($targetId)->exists(),
                    403, 'Sólo puedes trasladar clientes entre tus sucursales asignadas.');
            }
            if ($sourceId === $targetId) {
                return;
            }
            SucursalesPersona::retirarResponsabilidad($cliente);
            $cliente->update(['sucursal_id' => $targetId]);
            SucursalesPersona::responsable($cliente);
            $this->identidadService->exigirAuditoriaTransaccional();
            $registro = $this->activityLog->log(ActivityEvent::ClientTransferred, 'Cliente trasladado de sucursal', $cliente,
                ['changed_fields' => ['sucursal_id'], 'related' => ['type' => 'sucursal', 'id' => $targetId],
                    'state' => "from-sucursal:{$sourceId}"],
                $actor, $actor->current_team_id, $sourceId, inheritActorContext: false);
            if (! $registro) {
                throw new AuditoriaIdentidadNoDisponible;
            }
        });
    }

    private function completePostalData(array $direccion): array
    {
        if (blank($direccion['codigo_postal_id'] ?? null) && blank($direccion['codigo_postal'] ?? null)) {
            return $direccion;
        }

        $codigoPostal = CodigoPostal::query()
            ->when(
                filled($direccion['codigo_postal_id'] ?? null),
                fn ($query) => $query->whereKey($direccion['codigo_postal_id']),
            )
            ->when(
                filled($direccion['codigo_postal'] ?? null),
                fn ($query) => $query->where('codigo', $direccion['codigo_postal']),
            )
            ->when(
                filled($direccion['division_admin_tres_id'] ?? null),
                fn ($query) => $query->where('division_admin_id', $direccion['division_admin_tres_id']),
            )
            ->firstOrFail();

        $direccion['codigo_postal_id'] = $codigoPostal->id;
        $direccion['pais_id'] = $codigoPostal->pais_id;

        return $direccion;
    }
}
