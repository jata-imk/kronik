<?php

namespace App\Console\Commands;

use App\Enums\ActivityEvent;
use App\Services\ActivityLogService;
use App\Services\ClienteIdentidadConciliacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ConciliarIdentidadClientes extends Command
{
    private const VERSION_REFERENCIA = 2;

    protected $signature = 'clientes:identidad-conciliar
        {--capturar : Guarda una referencia privada del expediente legado}
        {--comparar= : UUID de la referencia privada a comparar}';

    protected $description = 'Coteja por clave y titular la identidad y los antecedentes del expediente legado';

    public function handle(ClienteIdentidadConciliacion $conciliacion, ActivityLogService $auditoria): int
    {
        $capturar = $this->option('capturar');
        $referencia = $this->option('comparar');
        if ($capturar ? $referencia !== null : ! Str::isUuid($referencia)) {
            $this->error('Usa --capturar o --comparar con el UUID de una referencia.');

            return self::INVALID;
        }

        $ejecucion = (string) Str::uuid();
        $ruta = 'conciliacion-identidad/'.($capturar ? $ejecucion : $referencia).'.json';
        $disco = Storage::disk('local');
        $estado = $capturar ? 'captura' : "comparacion:{$referencia}";
        $guardada = false;

        try {
            $base = $capturar ? null : json_decode($disco->get($ruta) ?? '', true, flags: JSON_THROW_ON_ERROR);
            if (! $capturar && ($base['version'] ?? null) !== self::VERSION_REFERENCIA) {
                $this->auditar($auditoria, $ejecucion, $estado, 'referencia_incompatible');
                $this->error('El formato de la referencia cambió. Captura otra a partir de la copia original anterior al relleno.');

                return self::FAILURE;
            }
            [$inventario, $incidencias] = DB::transaction(fn () => [
                $conciliacion->inventario(),
                $capturar ? [] : $conciliacion->incidencias(),
            ]);

            $diferencias = [];
            if ($capturar) {
                if (! $disco->put($ruta, json_encode(['version' => self::VERSION_REFERENCIA, 'tablas' => $inventario], JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException('No se pudo guardar la referencia.');
                }
                $guardada = true;
            } else {
                if (array_keys($base['tablas'] ?? []) !== array_keys($inventario)) {
                    throw new RuntimeException('La referencia no corresponde a este inventario.');
                }
                $diferencias = array_keys(array_filter($inventario, fn ($datos, $tabla) => $datos !== $base['tablas'][$tabla], ARRAY_FILTER_USE_BOTH));
            }

            $faltantes = array_sum(array_column($inventario, 'archivos_faltantes'));
            $coincide = $diferencias === [] && array_sum($incidencias) === 0 && $faltantes === 0;
            $resultado = $capturar ? 'capturada' : ($coincide ? 'coincide' : 'con_diferencias');
            $this->auditar($auditoria, $ejecucion, $estado, $resultado);
        } catch (Throwable) {
            if ($guardada) {
                try {
                    if (! $disco->delete($ruta)) {
                        $this->warn("La referencia privada {$ejecucion} carece de auditoría confirmada.");
                    }
                } catch (Throwable) {
                    $this->warn("La referencia privada {$ejecucion} carece de auditoría confirmada.");
                }
            }
            try {
                $this->auditar($auditoria, $ejecucion, $estado, 'fallida');
            } catch (Throwable) {
                $this->warn('No se pudo persistir la auditoría del fallo.');
            }
            $this->error('No se pudo completar la conciliación. Verifica la referencia, el esquema y el almacén privado.');

            return self::FAILURE;
        }

        $this->line("Ejecución {$ejecucion}. Archivos faltantes {$faltantes}.");
        if ($capturar) {
            $this->info("Referencia privada {$ejecucion}. Usa este UUID en --comparar.");

            return self::SUCCESS;
        }

        $this->line("Expedientes sin conciliar {$incidencias['expedientes']}. Personas de origen sin enlace válido {$incidencias['personas']}.");
        if ($diferencias !== []) {
            $this->warn('Inventario con diferencias en '.implode(', ', $diferencias).'.');
        }

        if ($coincide) {
            $this->info('La identidad, los titulares y los archivos coinciden.');
        }

        return $coincide ? self::SUCCESS : self::FAILURE;
    }

    private function auditar(ActivityLogService $auditoria, string $ejecucion, string $estado, string $resultado): void
    {
        $evento = ActivityEvent::ClientIdentityReconciled;
        $actividad = $auditoria->log($evento, $evento->label(), metadata: [
            'related' => ['type' => 'conciliacion_identidad_clientes', 'id' => $ejecucion],
            'state' => $estado,
            'result' => $resultado,
        ], inheritActorContext: false);
        if (! $actividad) {
            throw new RuntimeException('La auditoría de conciliación no está disponible.');
        }
    }
}
