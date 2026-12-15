<?php

namespace App\Console\Commands;

use App\Enums\ActivityEvent;
use App\Exceptions\AuditoriaIdentidadNoDisponible;
use App\Models\Cliente;
use App\Services\ActivityLogService;
use App\Services\ClienteIdentidadService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RellenarIdentidadClientes extends Command
{
    protected $signature = 'clientes:identidad-rellenar
        {--desde-id=0 : Último ID confirmado, excluido de esta ejecución}
        {--hasta-id= : Tope incluido, por defecto el último ID al empezar}
        {--lote=100 : Clientes por transacción, entre 1 y 500}';

    protected $description = 'Enlaza identidades por lotes conservando los expedientes de clientes';

    public function handle(ClienteIdentidadService $identidad, ActivityLogService $auditoria): int
    {
        $cursor = filter_var($this->option('desde-id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $lote = filter_var($this->option('lote'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $tope = filter_var($this->option('hasta-id') ?? Cliente::max('id') ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($cursor === false || $lote === false || $tope === false || $tope < $cursor) {
            $this->error('Indica IDs enteros en orden ascendente y un lote entre 1 y 500.');

            return self::INVALID;
        }

        try {
            $identidad->exigirAuditoriaTransaccional();
        } catch (AuditoriaIdentidadNoDisponible $error) {
            $this->error($error->detalleOperativo ?? $error->getMessage());

            return self::FAILURE;
        }

        $ejecucion = (string) Str::uuid();
        $incidencias = 0;
        $cambios = 0;
        $hastaLote = $cursor;
        $this->info("Ejecución {$ejecucion}. Tope de la ejecución {$tope}.");

        try {
            Cliente::where('id', '>', $cursor)->where('id', '<=', $tope)->select('id')->chunkById($lote,
                function ($filas) use ($identidad, $auditoria, $ejecucion, &$cursor, &$hastaLote, &$cambios, &$incidencias): void {
                    $hastaLote = $filas->last()->id;
                    [$aplicados, $conflictos] = DB::transaction(function () use ($identidad, $auditoria, $ejecucion, $filas, $cursor, $hastaLote) {
                        \App\Services\ContactoComercial::bloquear();
                        $aplicados = 0;
                        $conflictos = 0;
                        foreach (Cliente::whereKey($filas->modelKeys())->orderBy('id')->lockForUpdate()->get() as $cliente) {
                            $resultado = $identidad->sincronizar($cliente);
                            $aplicados += (int) ($resultado === true);
                            $conflictos += (int) ($resultado === null);
                        }

                        $resultado = match (true) {
                            $conflictos > 0 => 'con_incidencias',
                            $aplicados > 0 => 'aplicado',
                            default => 'sin_cambios',
                        };
                        $this->auditar($auditoria, $ejecucion, $cursor, $hastaLote, $resultado);

                        return [$aplicados, $conflictos];
                    }, attempts: 5);

                    $cursor = $hastaLote;
                    $cambios += $aplicados;
                    $incidencias += $conflictos;
                    $this->line("Último ID confirmado {$cursor}. Cambios {$aplicados}. Incidencias {$conflictos}.");
                });
        } catch (Throwable) {
            try {
                $this->auditar($auditoria, $ejecucion, $cursor, $hastaLote, 'fallido');
            } catch (Throwable) {
                $this->warn('No se pudo persistir la auditoría del fallo.');
            }
            $this->error("Se interrumpió el relleno. Reanuda con --desde-id={$cursor} --hasta-id={$tope}.");

            return self::FAILURE;
        }

        $this->info("Relleno terminado. Cambios {$cambios}. Incidencias {$incidencias}.");

        return $incidencias === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function auditar(ActivityLogService $auditoria, string $ejecucion, int $desde, int $hasta, string $resultado): void
    {
        $evento = ActivityEvent::ClientIdentityBatch;
        $actividad = $auditoria->log($evento, $evento->label(), metadata: [
            'related' => ['type' => 'relleno_identidad_clientes', 'id' => $ejecucion],
            'state' => "rango:{$desde}-{$hasta}",
            'result' => $resultado,
        ], inheritActorContext: false);
        if (! $actividad) {
            throw new RuntimeException('La auditoría de identidad no está disponible.');
        }
    }
}
