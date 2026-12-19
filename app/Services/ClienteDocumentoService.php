<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\ClienteDocumentoEstado;
use App\Enums\ClienteDocumentoTipo;
use App\Models\Cliente;
use App\Models\ClienteDocumento;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ClienteDocumentoService
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
        private readonly FechaEmpresa $fecha,
    ) {}

    public function upload(Cliente $cliente, array $data, UploadedFile $file, ?string $accionSolicitud = null, ?Closure $verificarSolicitud = null): ClienteDocumento
    {
        $disk = 'local';
        $path = $file->store("clientes/{$cliente->id}/documentos", $disk);

        try {
            return DB::transaction(function () use ($cliente, $data, $file, $disk, $path, $accionSolicitud, $verificarSolicitud) {
                $verificarSolicitud?->__invoke();
                $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
                $clase = $data['clase_pm'] ?? null;
                $titular = $data['participacion_id'] ?? null;
                if ($cliente->esMoral()) {
                    \Illuminate\Support\Facades\Gate::authorize('update', $cliente);
                    app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
                }
                if ($cliente->esMoral() && ! $clase && $accionSolicitud === null && empty($data['reemplaza_documento_id'])) {
                    throw ValidationException::withMessages(['clase_pm' => 'Selecciona la clase del documento empresarial.']);
                }
                if ($clase || $titular) {
                    if (! $cliente->esMoral() || ! $clase || $data['tipo'] !== 'adicional' || $accionSolicitud !== null) {
                        throw ValidationException::withMessages(['tipo' => 'Selecciona un documento válido del expediente empresarial.']);
                    }
                    $relacion = $titular ? DB::table('cliente_participaciones')->where('cliente_id', $cliente->id)->whereNull('hasta')->find($titular) : null;
                    if (($titular && ! $relacion) || ($titular && in_array($clase, ['acta', 'reforma']))
                        || ($clase === 'identificacion' && $relacion?->tipo_persona !== 'fisica')
                        || ($clase === 'poder' && $titular && $relacion->rol !== 'representante')) {
                        throw ValidationException::withMessages(['participacion_id' => 'Selecciona el titular correspondiente dentro de esta empresa.']);
                    }
                }
                $tipo = ClienteDocumentoTipo::from($data['tipo']);
                $reemplazaId = $data['reemplaza_documento_id'] ?? null;
                if ($accionSolicitud !== null) {
                    $reemplaza = $this->actual($cliente, $tipo->value, bloquear: true);
                    if ($reemplaza?->id !== $reemplazaId || $this->accionPendiente($reemplaza) !== $accionSolicitud) {
                        throw ValidationException::withMessages([
                            'archivo' => 'El requisito documental cambió. Vuelve a la solicitud para consultar el pendiente actualizado.',
                        ]);
                    }
                } else {
                    $reemplaza = $this->findReplacement($cliente, $tipo, $reemplazaId);
                }

                if ($reemplaza && ($reemplaza->participacion_id != $titular || $reemplaza->clase_pm !== $clase)) {
                    throw ValidationException::withMessages(['archivo' => 'La sustitución debe conservar la clase y el titular del documento.']);
                }
                if (! $reemplaza && $clase === 'acta' && $cliente->documentos()->where('clase_pm', 'acta')->where('es_actual', true)->exists()) {
                    throw ValidationException::withMessages(['archivo' => 'Ya existe un acta. Utiliza la opción de sustituir.']);
                }

                if ($reemplaza && $reemplaza->estado === ClienteDocumentoEstado::Pendiente && ! $reemplaza->path) {
                    $reemplaza->update($this->fileAttributes($data, $file, $disk, $path));
                    $documento = $reemplaza->refresh();
                } else {
                    if ($reemplaza) {
                        $reemplaza->update(['es_actual' => false]);
                    }

                    $documento = $cliente->documentos()->create([
                        ...$this->fileAttributes($data, $file, $disk, $path),
                        'tipo' => $tipo->value,
                        'clase_pm' => $clase,
                        'participacion_id' => $titular,
                        'version' => ($reemplaza?->version ?? 0) + 1,
                        'reemplaza_documento_id' => $reemplaza?->id,
                        'es_actual' => true,
                    ]);
                }

                $actividad = $this->activityLog->log(
                    event: ActivityEvent::ClientDocumentReceived,
                    description: 'Documento de cliente recibido',
                    subject: $cliente,
                    metadata: [
                        'related' => ['type' => 'cliente_documento', 'id' => $documento->id],
                        'state' => ClienteDocumentoEstado::Recibido->value,
                    ],
                    causer: auth()->user(),
                    teamId: auth()->user()?->current_team_id,
                    sucursalId: $cliente->sucursal_id,
                    inheritActorContext: false,
                );

                if ($cliente->esMoral() && ! $actividad) {
                    throw new \App\Exceptions\AuditoriaIdentidadNoDisponible;
                }

                return $documento;
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);
            throw $exception;
        }
    }

    public function actual(Cliente $cliente, string $tipo, bool $bloquear = false): ?ClienteDocumento
    {
        return $cliente->documentos()->whereNull('clase_pm')->where('tipo', $tipo)->where('es_actual', true)
            ->when($bloquear, fn ($query) => $query->lockForUpdate())
            ->latest('version')->latest('id')->first();
    }

    public function archivoDisponible(?ClienteDocumento $documento): bool
    {
        if (! $documento?->path || ! $documento->disk) {
            return false;
        }

        try {
            return Storage::disk($documento->disk)->exists($documento->path);
        } catch (\Throwable) {
            return false;
        }
    }

    public function vigente(?ClienteDocumento $documento, ?string $fechaCorte = null): bool
    {
        return ! $documento?->vence_en || $documento->vence_en->toDateString() >= ($fechaCorte ?? $this->fecha->hoy()->toDateString());
    }

    public function accionPendiente(?ClienteDocumento $documento, ?bool $disponible = null, ?string $fechaCorte = null): ?string
    {
        if (! $documento || ($documento->estado === ClienteDocumentoEstado::Pendiente && ! $documento->path)) {
            return 'cargar';
        }

        if (! ($disponible ?? $this->archivoDisponible($documento)) || ! $this->vigente($documento, $fechaCorte)) {
            return 'sustituir';
        }

        return match ($documento->estado) {
            ClienteDocumentoEstado::Recibido => 'revisar',
            ClienteDocumentoEstado::Validado => null,
            default => 'sustituir',
        };
    }

    public function changeStatus(ClienteDocumento $documento, ClienteDocumentoEstado $estado, User $reviewer, ?string $reason = null, ?Closure $verificarSolicitud = null): ClienteDocumento
    {
        return DB::transaction(function () use ($documento, $estado, $reviewer, $reason, $verificarSolicitud) {
            $verificarSolicitud?->__invoke();
            $cliente = Cliente::query()->lockForUpdate()->findOrFail($documento->cliente_id);
            if ($cliente->esMoral()) {
                \Illuminate\Support\Facades\Gate::authorize('update', $cliente);
                app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            }
            $documento = ClienteDocumento::query()->lockForUpdate()->findOrFail($documento->id);

            if ($verificarSolicitud && $documento->es_actual && ($this->actual($cliente, $documento->tipo->value, bloquear: true)?->id !== $documento->id
                || $this->accionPendiente($documento) !== 'revisar')) {
                throw ValidationException::withMessages([
                    'estado' => 'El requisito documental cambió. Vuelve a la solicitud para consultar el pendiente actualizado.',
                ]);
            }

            return $this->changeLockedStatus($documento, $estado, $reviewer, $reason);
        });
    }

    private function changeLockedStatus(ClienteDocumento $documento, ClienteDocumentoEstado $estado, User $reviewer, ?string $reason): ClienteDocumento
    {
        if (! $documento->es_actual) {
            throw ValidationException::withMessages([
                'estado' => 'Esta versión fue sustituida y solo está disponible para consulta.',
            ]);
        }

        if (! $this->canTransition($documento->estado, $estado)) {
            throw ValidationException::withMessages([
                'estado' => 'La transicion de estado documental no es valida.',
            ]);
        }

        $reason = trim($reason ?? '');
        if ($estado === ClienteDocumentoEstado::Rechazado && (mb_strlen($reason) < 10 || mb_strlen($reason) > 2000)) {
            throw ValidationException::withMessages([
                'motivo_rechazo' => 'El motivo de rechazo debe tener entre 10 y 2000 caracteres.',
            ]);
        }

        $documento->update([
            'estado' => $estado,
            'revisado_en' => now(),
            'revisado_por' => $reviewer->id,
            'motivo_rechazo' => $estado === ClienteDocumentoEstado::Rechazado ? $reason : null,
        ]);

        $actividad = $this->activityLog->log(
            event: ActivityEvent::ClientDocumentStatusUpdated,
            description: 'Estado documental actualizado',
            subject: $documento->cliente,
            metadata: [
                'related' => ['type' => 'cliente_documento', 'id' => $documento->id],
                'state' => $estado->value,
            ],
            causer: $reviewer,
            teamId: $reviewer->current_team_id,
            sucursalId: $documento->cliente->sucursal_id,
            inheritActorContext: false,
        );

        if ($documento->cliente->esMoral() && ! $actividad) {
            throw new \App\Exceptions\AuditoriaIdentidadNoDisponible;
        }

        return $documento->refresh();
    }

    public function canTransition(ClienteDocumentoEstado $from, ClienteDocumentoEstado $to): bool
    {
        $allowed = match ($from) {
            ClienteDocumentoEstado::Recibido => [ClienteDocumentoEstado::Validado, ClienteDocumentoEstado::Rechazado, ClienteDocumentoEstado::Vencido],
            ClienteDocumentoEstado::Validado => [ClienteDocumentoEstado::Vencido],
            default => [],
        };

        return in_array($to, $allowed, true);
    }

    public function deleteFilesFor(Cliente $cliente): void
    {
        $files = $cliente->documentos()
            ->whereNotNull('path')
            ->get(['disk', 'path']);
        DB::afterCommit(function () use ($files) {
            foreach ($files as $documento) {
                Storage::disk($documento->disk)->delete($documento->path);
            }
        });
    }

    private function findReplacement(Cliente $cliente, ClienteDocumentoTipo $tipo, ?int $replacementId): ?ClienteDocumento
    {
        if ($replacementId) {
            return $cliente->documentos()
                ->whereKey($replacementId)
                ->where('tipo', $tipo->value)
                ->where('es_actual', true)
                ->firstOrFail();
        }

        if ($tipo === ClienteDocumentoTipo::Adicional) {
            return null;
        }

        return $cliente->documentos()
            ->where('tipo', $tipo->value)
            ->where('es_actual', true)
            ->latest('version')
            ->first();
    }

    private function fileAttributes(array $data, UploadedFile $file, string $disk, string $path): array
    {
        return [
            'tipo' => $data['tipo'],
            'nombre' => $data['nombre'] ?? null,
            'estado' => ClienteDocumentoEstado::Recibido,
            'disk' => $disk,
            'path' => $path,
            'nombre_original' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'tamano_bytes' => $file->getSize(),
            'recibido_en' => now(),
            'vence_en' => $data['vence_en'] ?? null,
            'revisado_en' => null,
            'revisado_por' => null,
            'motivo_rechazo' => null,
            'notas' => $data['notas'] ?? null,
        ];
    }
}
