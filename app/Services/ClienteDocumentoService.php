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
        $path = $file->storeAs("clientes/{$cliente->id}/documentos", \Illuminate\Support\Str::uuid().'.'.$file->extension(), $disk);
        if (! $path) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo guardar el archivo privado.']);
        }

        try {
            return DB::transaction(function () use ($cliente, $data, $file, $disk, $path, $accionSolicitud, $verificarSolicitud) {
                $verificarSolicitud?->__invoke();
                $parte = null;
                if (! empty($data['participante_id'])) {
                    $parte = DB::table('solicitud_participantes')->whereNull('retirado_en')->find($data['participante_id']);
                    abort_unless($parte, 404);
                    $s = \App\Models\Solicitud::lockForUpdate()->findOrFail($parte->solicitud_id);
                    \Illuminate\Support\Facades\Gate::authorize('view', $s);
                    $parte = DB::table('solicitud_participantes')->where('solicitud_id', $s->id)->whereNull('retirado_en')->lockForUpdate()->find($parte->id);
                    abort_unless($parte && $s->cliente_id == $cliente->id && $s->sucursal_id == auth()->user()->current_sucursal_id, 404);
                }
                if (! $parte && ! empty($data['solicitud_id'])) {
                    $s = \App\Models\Solicitud::lockForUpdate()->findOrFail($data['solicitud_id']);
                    \Illuminate\Support\Facades\Gate::authorize('view', $s);
                    abort_unless($s->cliente_id == $cliente->id && $s->sucursal_id == auth()->user()->current_sucursal_id, 404);
                }
                $cliente = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
                \Illuminate\Support\Facades\Gate::authorize('update', $cliente);
                app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
                if (! empty($data['operacion']) && ($previo = $cliente->documentos()->where('operacion', $data['operacion'])->first())) {
                    Storage::disk($disk)->delete($path);

                    return $previo;
                }
                if ($parte && ! collect(app(PendientesExpedienteService::class)->operacion($s, $cliente))->contains(fn ($r) => ($r['participante'] ?? null) == $parte->id && $r['tipo'] === ($data['tipo_institucional'] ?? null))) {
                    throw ValidationException::withMessages(['archivo' => 'Este requisito no corresponde al participante de la solicitud.']);
                }
                $data = $this->preparar($cliente, $data, $parte, $accionSolicitud, $s ?? null);
                $clase = $data['clase_pm'] ?? null;
                $titular = $data['participacion_id'] ?? null;
                if ($cliente->esMoral() && ! $clase && ! $data['tipo_institucional'] && $accionSolicitud === null && empty($data['reemplaza_documento_id'])) {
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

                if ($reemplaza && ($reemplaza->tipo_institucional !== $data['tipo_institucional'] || $reemplaza->titular_persona_id != $data['titular_persona_id'] || $reemplaza->rol_titular !== $data['rol_titular'])) {
                    throw ValidationException::withMessages(['archivo' => 'Conserva el tipo y el titular originales al sustituir el archivo.']);
                }
                if ((! $reemplazaId || ! empty($data['espera_vacio'])) && $reemplaza?->path && $accionSolicitud === null) {
                    throw ValidationException::withMessages(['archivo' => 'Ya hay una versión. Selecciona el documento que deseas sustituir.']);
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
                    event: $documento->version > 1 ? ActivityEvent::ClientDocumentRenewed : ActivityEvent::ClientDocumentReceived,
                    description: 'Documento recibido y aceptado por el operador',
                    subject: $cliente,
                    metadata: [
                        'related' => ['type' => 'cliente_documento', 'id' => $documento->id],
                        'state' => ClienteDocumentoEstado::Validado->value,
                    ],
                    causer: auth()->user(),
                    teamId: auth()->user()?->current_team_id,
                    sucursalId: $cliente->sucursal_id,
                    inheritActorContext: false,
                );

                if (! $actividad) {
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
        return $cliente->documentos()->whereNull('clase_pm')->whereNull('tipo_institucional')->whereNull('titular_persona_id')->where('tipo', $tipo)->where('es_actual', true)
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
            \Illuminate\Support\Facades\Gate::authorize('update', $cliente);
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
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

    private function preparar(Cliente $cliente, array $data, ?object $parte, ?string $accion, ?\App\Models\Solicitud $solicitud): array
    {
        $config = app(ConfiguracionExpedienteService::class)->leer();
        if (isset($data['configuracion']) && (int) $data['configuracion'] !== $config['numero']) {
            throw ValidationException::withMessages(['archivo' => 'La configuración cambió. Actualiza el expediente.']);
        }
        $propio = $data['tipo_institucional'] ?? null;
        $rol = $parte?->rol ?? ($cliente->esMoral() ? 'moral' : 'fisica');
        $tipo = $propio ?? $data['clase_pm'] ?? $data['tipo'];
        if ($parte || $propio) {
            if (! $propio || ! isset($config['tipos'][$tipo]) || $data['tipo'] !== 'adicional' || ! empty($data['clase_pm']) || ! empty($data['participacion_id']) || $accion || (! $parte && isset(ConfiguracionExpedienteService::BASE[$tipo])) || ! ConfiguracionExpedienteService::compatible($tipo, $rol)) {
                throw ValidationException::withMessages(['archivo' => 'Selecciona un tipo y un titular válidos para el expediente.']);
            }
            if (! $parte && in_array($tipo, $config['retirados'], true) && (! $solicitud ||
                ! collect(app(PendientesExpedienteService::class)->operacion($solicitud, $cliente))->contains(fn ($r) => $r['tipo'] === $tipo && $r['titular'] === $rol))) {
                throw ValidationException::withMessages(['archivo' => 'El tipo está retirado. Abre una solicitud que todavía lo requiera.']);
            }
            if (empty($data['reemplaza_documento_id']) && $cliente->documentos()->where('tipo_institucional', $propio)
                ->where('titular_persona_id', $parte?->persona_id)->where('rol_titular', $parte?->rol)->where('es_actual', true)->exists()) {
                throw ValidationException::withMessages(['archivo' => 'Ya existe una versión. Recarga el expediente para sustituirla.']);
            }
            $data['nombre'] = $config['tipos'][$tipo];
        }
        if (($data['clase_pm'] ?? null) === 'identificacion') {
            $rol = DB::table('cliente_participaciones')->where('cliente_id', $cliente->id)->where('id', $data['participacion_id'] ?? null)->value('rol');
        }
        $regla = collect($config['requisitos'])->first(fn ($r) => $r['tipo'] === $tipo && $r['titular'] === $rol);
        $hoy = $this->fecha->hoy()->toDateString();
        $inicio = $data['fecha_recepcion'] ?? $hoy;
        if ($inicio > $hoy) {
            throw ValidationException::withMessages(['fecha_recepcion' => 'La recepción no puede ser futura.']);
        }
        $vence = match ($regla['modo'] ?? 'libre') {
            'sin' => null,
            'plazo' => ConfiguracionExpedienteService::hasta($inicio, $regla['plazo']),
            'archivo' => $data['vence_en'] ?? throw ValidationException::withMessages(['vence_en' => 'Indica la fecha de vencimiento del archivo.']),
            default => $data['vence_en'] ?? null,
        };

        return ['tipo_institucional' => $propio, 'titular_persona_id' => $parte?->persona_id, 'rol_titular' => $parte?->rol, 'fecha_recepcion' => $inicio, 'vence_en' => $vence, 'configuracion' => $config['numero']] + $data;
    }

    private function fileAttributes(array $data, UploadedFile $file, string $disk, string $path): array
    {
        return [
            'tipo' => $data['tipo'],
            'nombre' => $data['nombre'] ?? null,
            'estado' => ClienteDocumentoEstado::Validado,
            ...\Illuminate\Support\Arr::only($data, ['tipo_institucional', 'titular_persona_id', 'rol_titular', 'fecha_recepcion', 'configuracion', 'operacion']),
            'disk' => $disk,
            'path' => $path,
            'nombre_original' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'tamano_bytes' => $file->getSize(),
            'recibido_en' => now(),
            'vence_en' => $data['vence_en'] ?? null,
            'revisado_en' => now(),
            'revisado_por' => auth()->id(),
            'motivo_rechazo' => null,
            'notas' => $data['notas'] ?? null,
        ];
    }
}
