<?php

namespace App\Jobs;

use App\Enums\ActivityEvent;
use App\Enums\DocumentoGeneradoEstado;
use App\Models\Cotizacion;
use App\Models\DocumentoGenerado;
use App\Models\SolicitudPaquete;
use App\Services\ActivityLogService;
use App\Services\Documentos\DocumentoRenderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class GenerarDocumentoPdf implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 55;

    public function __construct(public readonly string $documentoId) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping("documento:{$this->documentoId}"))->releaseAfter(10)->expireAfter(80)];
    }

    public function backoff(): array
    {
        return [10, 30];
    }

    public function handle(DocumentoRenderService $renderer, ActivityLogService $activity): void
    {
        $document = DocumentoGenerado::query()->with(['version.plantilla', 'cliente', 'documentable'])->findOrFail($this->documentoId);
        $paqueteMorph = (new SolicitudPaquete)->getMorphClass();
        $cotizacionMorph = (new Cotizacion)->getMorphClass();
        $paquete = $document->documentable_type === $paqueteMorph ? $document->documentable : null;
        $cotizacion = $document->documentable_type === $cotizacionMorph ? $document->documentable : null;
        if ($document->documentable_type === $paqueteMorph && ! $paquete) {
            throw new \RuntimeException('No se encontró el paquete que respalda el documento.');
        }
        if ($document->documentable_type === $cotizacionMorph && ! $cotizacion instanceof Cotizacion) {
            throw new \RuntimeException('No se encontró la cotización que respalda el documento.');
        }
        if (($paquete || $cotizacion) && $document->archivo_hash !== null) {
            // No regenerar el original de un paquete o cotización, incluso si se perdió el archivo.
            return;
        }
        if ($document->estado === DocumentoGeneradoEstado::Generado && $document->path && Storage::disk($document->disk)->exists($document->path)) {
            return;
        }

        if ($document->estado === DocumentoGeneradoEstado::Fallido && in_array($document->error_codigo, ['EmpresaNoOperativa', 'DatosDocumentalesIncompletos'], true)) {
            return;
        }
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($document) {
                $empresa = app(\App\Services\EmpresaOperacionService::class);
                $empresa->exigir(\App\Enums\OperacionEmpresa::Documentar, recurso: $document,
                    equipoId: $document->team_id, sucursalId: $document->sucursal_id,
                    iniciadorId: $document->creado_por, sistema: true);
                $empresa->exigirDatosDocumentales();
                $document->update(['estado' => DocumentoGeneradoEstado::Procesando, 'error_codigo' => null, 'error_mensaje' => null]);
            });
        } catch (\App\Exceptions\OperacionEmpresaBloqueada $exception) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($document, $cotizacion, $exception, $activity) {
                $document->update(['estado' => DocumentoGeneradoEstado::Fallido, 'error_codigo' => 'EmpresaNoOperativa',
                    'error_mensaje' => $exception->errors()['empresa'][0]]);
                $exception->registrar();
                if ($cotizacion) {
                    $activity->log(
                        ActivityEvent::QuotePdfFailed,
                        ActivityEvent::QuotePdfFailed->label(),
                        $cotizacion,
                        ['related' => ['type' => 'documento_generado', 'id' => $document->id], 'state' => DocumentoGeneradoEstado::Fallido->value, 'result' => 'blocked'],
                        null,
                        teamId: $document->team_id,
                        sucursalId: $document->sucursal_id,
                        inheritActorContext: false,
                    );
                }
            });

            return;
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $mensaje = (string) (collect($exception->errors())->flatten()->first()
                ?? 'Completa los datos documentales de la empresa antes de generar documentos.');
            \Illuminate\Support\Facades\DB::transaction(function () use ($document, $cotizacion, $mensaje, $activity) {
                $document->update([
                    'estado' => DocumentoGeneradoEstado::Fallido,
                    'error_codigo' => 'DatosDocumentalesIncompletos',
                    'error_mensaje' => $mensaje,
                ]);
                $activity->log(
                    ActivityEvent::CompanyOperationBlocked,
                    ActivityEvent::CompanyOperationBlocked->label(),
                    $cotizacion ?? $document->cliente ?? $document->documentable,
                    [
                        'state' => 'datos_documentales_incompletos',
                        'product' => \App\Enums\OperacionEmpresa::Documentar->value,
                        'result' => 'blocked',
                        'related' => ['type' => 'documento_generado', 'id' => $document->id],
                    ],
                    null,
                    teamId: $document->team_id,
                    sucursalId: $document->sucursal_id,
                    inheritActorContext: false,
                );
                if ($cotizacion) {
                    $activity->log(
                        ActivityEvent::QuotePdfFailed,
                        ActivityEvent::QuotePdfFailed->label(),
                        $cotizacion,
                        ['related' => ['type' => 'documento_generado', 'id' => $document->id], 'state' => DocumentoGeneradoEstado::Fallido->value, 'result' => 'blocked'],
                        null,
                        teamId: $document->team_id,
                        sucursalId: $document->sucursal_id,
                        inheritActorContext: false,
                    );
                }
            });

            return;
        }

        if ($cotizacion) {
            $snapshot = $cotizacion->escenario_snapshot;
            if (! is_array($snapshot) || ! hash_equals($cotizacion->escenario_hash, hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)))) {
                throw new \RuntimeException('La huella de la cotización no coincide con el escenario conservado.');
            }
            $pdf = $renderer->renderCotizacion($snapshot, $cotizacion->escenario_hash);
        } else {
            $snapshot = $paquete?->snapshot;
            if ($paquete && ! hash_equals($paquete->snapshot_hash, hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)))) {
                throw new \RuntimeException('La huella del paquete no coincide.');
            }
            $values = $snapshot['variables'] ?? $document->datos_utilizados;
            $pdf = $renderer->render($snapshot['plantilla'] ?? $document->version->toArray(), $values, $snapshot);
        }
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new \RuntimeException('El motor no produjo un PDF válido.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($document, $pdf, $paquete, $cotizacion, $activity) {
            $document = DocumentoGenerado::whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ((($paquete || $cotizacion) && $document->archivo_hash !== null)
                || ($document->estado === DocumentoGeneradoEstado::Generado && $document->path && Storage::disk($document->disk)->exists($document->path))) {
                return;
            }
            $disk = config('documentos.disk', 'local');
            $path = $cotizacion
                ? "cotizaciones/{$cotizacion->sucursal_id}/{$cotizacion->id}/{$document->id}.pdf"
                : "documentos-generados/{$document->cliente_id}/{$document->id}.pdf";
            if (! Storage::disk($disk)->put($path, $pdf)) {
                throw new \RuntimeException('No fue posible guardar el PDF privado.');
            }
            $name = $cotizacion
                ? Str::slug('cotizacion-'.($cotizacion->folio ?: $cotizacion->id)).'.pdf'
                : ($paquete ? "paquete-qa-{$paquete->id}-{$document->id}.pdf"
                    : Str::slug($document->version->plantilla->nombre)."-v{$document->version->numero}-{$document->id}.pdf");
            $document->update([
                'estado' => DocumentoGeneradoEstado::Generado,
                'disk' => $disk,
                'path' => $path,
                'nombre_archivo' => $name,
                'mime_type' => 'application/pdf',
                'tamano_bytes' => strlen($pdf),
                'archivo_hash' => hash('sha256', $pdf),
                'generado_en' => now(),
            ]);

            if ($cotizacion) {
                $activity->log(
                    ActivityEvent::QuotePdfGenerated,
                    ActivityEvent::QuotePdfGenerated->label(),
                    $cotizacion,
                    ['related' => ['type' => 'documento_generado', 'id' => $document->id], 'state' => DocumentoGeneradoEstado::Generado->value, 'result' => 'generated'],
                    null,
                    teamId: $document->team_id,
                    sucursalId: $document->sucursal_id,
                    inheritActorContext: false,
                );
            } else {
                $activity->log(
                    ActivityEvent::DocumentGenerated,
                    'Documento generado',
                    $document->cliente,
                    ['related' => ['type' => 'documento_generado', 'id' => $document->id], 'state' => DocumentoGeneradoEstado::Generado->value],
                    null, teamId: $document->team_id, sucursalId: $document->sucursal_id, inheritActorContext: false,
                );
            }
        });
    }

    public function failed(Throwable $exception): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($exception) {
            $document = DocumentoGenerado::query()->with(['cliente', 'documentable'])->whereKey($this->documentoId)->lockForUpdate()->first();
            $esPaquete = $document?->documentable_type === (new SolicitudPaquete)->getMorphClass();
            $esCotizacion = $document?->documentable_type === (new Cotizacion)->getMorphClass();
            if (! $document || $document->estado === DocumentoGeneradoEstado::Fallido
                || $document->estado === DocumentoGeneradoEstado::Generado
                || (($esPaquete || $esCotizacion) && $document->archivo_hash !== null)) {
                return;
            }
            $document->update([
                'estado' => DocumentoGeneradoEstado::Fallido,
                'error_codigo' => class_basename($exception),
                'error_mensaje' => $esCotizacion
                    ? 'No fue posible generar el PDF de la cotización. Puedes volver a intentarlo.'
                    : 'No fue posible generar el documento. Puede volver a intentarlo.',
            ]);
            if ($esCotizacion) {
                app(ActivityLogService::class)->log(
                    ActivityEvent::QuotePdfFailed,
                    ActivityEvent::QuotePdfFailed->label(),
                    $document->documentable,
                    ['related' => ['type' => 'documento_generado', 'id' => $document->id], 'state' => DocumentoGeneradoEstado::Fallido->value, 'result' => 'failed'],
                    null,
                    teamId: $document->team_id,
                    sucursalId: $document->sucursal_id,
                    inheritActorContext: false,
                );
            } else {
                app(ActivityLogService::class)->log(
                    ActivityEvent::DocumentGenerationFailed, 'Falló la generación de documento', $document->cliente,
                    ['related' => ['type' => 'documento_generado', 'id' => $document->id], 'state' => DocumentoGeneradoEstado::Fallido->value],
                    null, teamId: $document->team_id, sucursalId: $document->sucursal_id, inheritActorContext: false,
                );
            }
        });
    }
}
