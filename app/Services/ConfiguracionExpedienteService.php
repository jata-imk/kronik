<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Models\EmpresaConfiguracion;
use App\Models\OriginacionPolitica;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ConfiguracionExpedienteService
{
    public const BASE = [
        'ine' => 'INE', 'comprobante_domicilio' => 'Comprobante de domicilio',
        'constancia_fiscal' => 'Constancia fiscal', 'comprobante_ingresos' => 'Comprobante de ingresos',
        'acta' => 'Acta constitutiva', 'poder' => 'Poder', 'reforma' => 'Reforma',
        'identificacion' => 'Identificación', 'domicilio' => 'Domicilio empresarial',
        'fiscal' => 'Constancia fiscal empresarial', 'composicion' => 'Composición societaria', 'financiero' => 'Información financiera',
    ];

    public const ROLES = ['fisica', 'moral', 'representante', 'aval', 'obligado_solidario', 'aportante'];

    public function leer(?int $numero = null): array
    {
        if ($numero !== 0) {
            $fila = DB::table('expediente_configuraciones')->when($numero !== null, fn ($q) => $q->where('numero', $numero))->latest('numero')->first();
            if ($fila) {
                return ['numero' => (int) $fila->numero] + json_decode($fila->reglas, true, 512, JSON_THROW_ON_ERROR);
            }
            abort_if($numero !== null, 404);
        }

        return ['numero' => 0, 'aviso' => null, 'documental' => 'aviso', 'economico' => 'aviso', 'fisica' => null, 'moral' => null,
            'tipos' => self::BASE, 'retirados' => [], 'requisitos' => collect(array_slice(self::BASE, 0, 4, true))->keys()->map(fn ($tipo) => [
                'tipo' => $tipo, 'titular' => 'fisica', 'obligatorio' => true, 'modo' => 'libre', 'plazo' => null,
            ])->all()];
    }

    public static function hasta(string $inicio, array $plazo): string
    {
        $dia = CarbonImmutable::parse($inicio, 'UTC');
        $n = (int) $plazo['cantidad'];
        $fin = (match ($plazo['unidad']) {
            'dias' => $dia->addDays($n),'meses' => $dia->addMonthsNoOverflow($n),'anios' => $dia->addYearsNoOverflow($n)
        });
        if ($fin->year > 9999) {
            throw ValidationException::withMessages(['configuracion' => 'El plazo supera el intervalo de fechas admitido.']);
        }

        return $fin->toDateString();
    }

    public function publicar(array $data, User $actor): void
    {
        DB::transaction(function () use ($data, $actor) {
            $empresa = EmpresaConfiguracion::where('singleton_key', 'default')->lockForUpdate()->first();
            if (! $empresa) {
                $this->error('Guarda primero los datos de la empresa.');
            }
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            $actual = $this->leer();
            if ((int) $data['numero'] !== $actual['numero']) {
                $this->error('La configuración cambió. Recarga antes de publicar.');
            }
            $hoy = app(FechaEmpresa::class)->hoy()->toDateString();
            foreach ([$data['fisica'], $data['moral'], ...array_column($data['requisitos'], 'plazo')] as $plazo) {
                if ($plazo !== null) {
                    if (! isset($plazo['unidad'],$plazo['cantidad'])) {
                        $this->error('Completa la duración y la unidad del plazo.');
                    }
                    self::hasta($hoy, $plazo);
                }
            }
            $tipos = $actual['tipos'];
            foreach ($data['nuevos'] as $nombre) {
                $nombre = trim($nombre);
                $clave = 'propio_'.substr(hash('sha256', mb_strtolower($nombre)), 0, 24);
                if (! $nombre || in_array(mb_strtolower($nombre), array_map('mb_strtolower', $tipos), true)) {
                    $this->error('Hay tipos documentales repetidos o vacíos.');
                }
                $tipos[$clave] = $nombre;
            }
            $retirados = $data['retirados'];
            if (array_diff($retirados, array_keys(array_diff_key($actual['tipos'], self::BASE)))) {
                $this->error('Solo puedes retirar tipos propios existentes.');
            }
            $requisitos = [];
            foreach ($data['requisitos'] as $r) {
                $tipo = $r['tipo'];
                if (str_starts_with($tipo, 'nuevo_')) {
                    $nombre = $data['nuevos'][substr($tipo, 6)] ?? '';
                    $tipo = 'propio_'.substr(hash('sha256', mb_strtolower(trim($nombre))), 0, 24);
                }
                $rol = $r['titular'];
                $clave = $rol.':'.$tipo;
                if (! isset($tipos[$tipo]) || in_array($tipo, $retirados, true) || isset($requisitos[$clave])) {
                    $this->error('Revisa los tipos retirados o repetidos para el mismo titular.');
                }
                if (isset(self::BASE[$tipo]) && ! self::compatible($tipo, $rol)) {
                    $this->error('El documento no corresponde al titular seleccionado.');
                }
                if ($r['modo'] === 'libre' && ! collect($actual['requisitos'])->contains(fn ($previo) => $previo['tipo'] === $tipo && $previo['titular'] === $rol && $previo['modo'] === 'libre')) {
                    $this->error('Selecciona cómo vence el nuevo requisito.');
                }
                if ($r['modo'] === 'plazo' && empty($r['plazo'])) {
                    $this->error('Indica la duración de cada plazo.');
                }
                $requisitos[$clave] = ['tipo' => $tipo, 'titular' => $rol, 'obligatorio' => (bool) $r['obligatorio'], 'modo' => $r['modo'], 'plazo' => $r['modo'] === 'plazo' ? $r['plazo'] : null];
            }
            $reglas = collect($data)->only(['documental', 'economico', 'aviso', 'fisica', 'moral'])->all() + compact('tipos', 'retirados') + ['requisitos' => array_values($requisitos)];
            $numero = $actual['numero'] + 1;
            $id = DB::table('expediente_configuraciones')->insertGetId(['numero' => $numero, 'reglas' => json_encode($reglas, JSON_THROW_ON_ERROR), 'actor_id' => $actor->id, 'created_at' => now()]);
            $this->auditar(ActivityEvent::FilePolicyPublished, $empresa, $actor, 'expediente_configuracion', $id);
            foreach (array_diff_key($tipos, $actual['tipos']) as $key => $nombre) {
                $this->auditar(ActivityEvent::FileTypeAdded, $empresa, $actor, 'expediente_configuracion', $id, $key);
            }
            foreach (array_diff($retirados, $actual['retirados']) as $key) {
                $this->auditar(ActivityEvent::FileTypeRetired, $empresa, $actor, 'expediente_configuracion', $id, $key);
            }
            foreach (array_diff($actual['retirados'], $retirados) as $key) {
                $this->auditar(ActivityEvent::FileTypeRestored, $empresa, $actor, 'expediente_configuracion', $id, $key);
            }
        });
    }

    public static function compatible(string $tipo, string $rol): bool
    {
        if (! isset(self::BASE[$tipo])) {
            return true;
        }
        if ($rol === 'fisica') {
            return in_array($tipo, array_slice(array_keys(self::BASE), 0, 4));
        }
        if ($rol === 'moral') {
            return in_array($tipo, ['acta', 'poder', 'reforma', 'domicilio', 'fiscal', 'composicion', 'financiero']);
        }

        return in_array($tipo, ['ine', 'identificacion', 'comprobante_domicilio', 'constancia_fiscal', 'comprobante_ingresos']);
    }

    public function auditar(ActivityEvent $event, $sujeto, User $actor, string $tipo, int $id, ?string $estado = null): void
    {
        if (! app(ActivityLogService::class)->log($event, $event->label(), $sujeto, ['related' => ['type' => $tipo, 'id' => $id], 'state' => $estado], $actor, $actor->current_team_id, $sujeto->sucursal_id ?? $actor->current_sucursal_id, false)) {
            throw new \App\Exceptions\AuditoriaIdentidadNoDisponible;
        }
    }

    public function usos(): array
    {
        $usos = [];
        foreach (OriginacionPolitica::whereIn('id', DB::table('originacion_politicas')->selectRaw('MAX(id)')->groupBy('producto_version_id'))->with('productoVersion.producto:id,nombre')->get() as $politica) {
            foreach ($politica->condiciones['expediente'] ?? [] as $r) {
                $usos[$r['tipo']][] = $politica->productoVersion->producto->nombre.' v'.$politica->productoVersion->numero;
            }
        }

        return $usos;
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['configuracion' => $mensaje]);
    }
}
