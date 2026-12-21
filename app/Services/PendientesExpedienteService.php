<?php

namespace App\Services;

use App\Enums\ClienteDocumentoEstado;
use App\Models\Cliente;
use App\Models\Solicitud;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PendientesExpedienteService
{
    private const ETAPAS = ['aviso' => 99, 'envio' => 1, 'aprobacion' => 2, 'desembolso' => 3];

    public function __construct(private ConfiguracionExpedienteService $config, private FechaEmpresa $fecha, private ClienteDocumentoService $archivos) {}

    private function versionParaEnvio(Solicitud $solicitud): int
    {
        $primera = $solicitud->revisiones()->oldest('numero')->first();

        // Un reenvío legado incorpora el producto actual, sin imponer reglas generales retroactivas.
        return $primera ? ($primera->snapshot['expediente_version'] ?? 0) : $this->config->leer()['numero'];
    }

    public function operacion(Solicitud $s, Cliente $c): array
    {
        if (! in_array($s->estado->value, ['borrador', 'devuelta', 'en_revision', 'aprobada', 'formalizada']) || $s->cliente_id != $c->id) {
            return [];
        }
        $foto = $s->estado->editable() ? [
            'expediente_version' => $this->versionParaEnvio($s), 'participantes' => app(ParticipantesService::class)->lista($s),
            'politica_originacion' => ['condiciones' => $s->producto_version_id ? app(OriginacionPoliticaService::class)->vigente($s->producto_version_id)?->condiciones : []],
        ] : $s->revisiones()->latest('numero')->first()?->snapshot;

        return isset($foto['expediente_version']) ? $this->evaluar($c, $foto) : [];
    }

    public function confirmar(Solicitud $s, int $participante, int $documento): void
    {
        DB::transaction(function () use ($s, $participante, $documento) {
            $s = Solicitud::lockForUpdate()->findOrFail($s->id);
            \Illuminate\Support\Facades\Gate::authorize('view', $s);
            $c = Cliente::lockForUpdate()->findOrFail($s->cliente_id);
            \Illuminate\Support\Facades\Gate::authorize('update', $c);
            abort_unless(auth()->user()->operaEnSucursal($s->sucursal_id), 403);
            $item = collect($this->operacion($s, $c))->first(fn ($r) => ($r['participante'] ?? null) === $participante && in_array($documento, $r['opciones'] ?? [], true));
            if (! $item) {
                throw ValidationException::withMessages(['archivo' => 'El archivo no corresponde al participante o dejó de estar vigente.']);
            }
            $tabla = DB::table('solicitud_documentos_confirmados');
            $clave = ['participante_id' => $participante, 'documento_id' => $documento];
            if ((clone $tabla)->where($clave)->exists()) {
                return;
            }
            if ($item['ok']) {
                throw ValidationException::withMessages(['archivo' => 'Ya hay una versión confirmada para este requisito.']);
            }
            app(ClienteIdentidadService::class)->exigirAuditoriaTransaccional();
            $id = $tabla->insertGetId($clave + ['actor_id' => auth()->id(), 'created_at' => now()]);
            $this->config->auditar(\App\Enums\ActivityEvent::ParticipantDocumentConfirmed, $s, auth()->user(), 'solicitud_documento', $id);
        });
    }

    public function envio(Solicitud $s, Cliente $c, array $participantes, array $politica): array
    {
        $version = $this->versionParaEnvio($s);
        $foto = ['expediente_version' => $version, 'participantes' => $participantes, 'politica_originacion' => ['condiciones' => $politica]];
        $items = $this->evaluar($c, $foto);
        foreach ($items as $item) {
            if ($item['bloquea_envio']) {
                throw ValidationException::withMessages(['expediente' => $item['mensaje']]);
            }
        }

        return ['expediente_version' => $version, 'expediente_envio' => $this->evidencia($items, 1)];
    }

    public function evidencia(array $items, int $etapa = 2): array
    {
        $ids = [];
        foreach ($items as $item) {
            if ($item['desde'] <= $etapa && $item['documento']) {
                $ids[] = $item['documento'];
            }
        }
        sort($ids);

        return array_values(array_unique($ids));
    }

    public function evaluar(Cliente $c, array $foto): array
    {
        $reglas = $this->config->leer($foto['expediente_version']);
        $titular = $c->esMoral() ? 'moral' : 'fisica';
        $hoy = $this->fecha->hoy();
        $dia = $hoy->toDateString();
        $aviso = $reglas['aviso'] === null ? null : $hoy->addDays((int) $reglas['aviso'])->toDateString();
        $participantes = $foto['participantes'] ?? [];
        $politica = $foto['politica_originacion']['condiciones'] ?? [];
        $requisitos = [];
        foreach ($reglas['requisitos'] as $r) {
            $requisitos[$r['titular'].':'.$r['tipo']] = $r + ['desde' => $r['obligatorio'] ? self::ETAPAS[$reglas['documental']] : 99];
        }
        $producto = $politica['expediente'] ?? [];
        $confirmarIdentificacion = isset($requisitos['representante:identificacion']) || collect($producto)->contains(fn ($r) => $r['tipo'] === 'identificacion' && $r['titular'] === 'representante');
        foreach ($titular === 'moral' ? ($politica['documentos_pm'] ?? []) : ($politica['documentos'] ?? []) as $tipo) {
            if ($tipo !== 'adicional') {
                $producto[] = ['tipo' => $tipo, 'titular' => $tipo === 'identificacion' ? 'representante' : $titular];
            }
        }
        foreach ($producto as $r) {
            $key = $r['titular'].':'.$r['tipo'];
            $fila = $requisitos[$key] ?? $r + ['modo' => 'libre'];
            $requisitos[$key] = ['desde' => min(2, $fila['desde'] ?? 99), 'obligatorio' => true, 'producto' => true] + $fila;
        }
        $catalogo = $this->config->leer();
        $docs = $c->documentos()->where('es_actual', true)->latest('version')->latest('id')->get();
        $poderesVinculados = [];
        if (isset($requisitos['moral:poder']) && $titular === 'moral') {
            $representantes = DB::table('cliente_participaciones')->where('cliente_id', $c->id)->where('rol', 'representante')->whereNull('hasta')->pluck('id');
            $poderesVinculados = $docs->where('clase_pm', 'poder')->whereIn('participacion_id', $representantes)->pluck('id')->all();
            if (array_key_exists('participantes', $foto)) {
                // Al operar solo sirven los instrumentos elegidos para los representantes de esta solicitud.
                $elegidos = collect($participantes)->where('rol', 'representante')->pluck('documento_id')->all();
                $poderesVinculados = array_intersect($poderesVinculados, $elegidos);
            }
        }
        $seleccion = DB::table('solicitud_documentos_confirmados')->whereIn('participante_id', array_column($participantes, 'id'))->get()->groupBy('participante_id');
        $items = [];
        foreach ($requisitos as $r) {
            $rol = $r['titular'];
            $tipo = $r['tipo'];
            $nombre = $reglas['tipos'][$tipo] ?? $catalogo['tipos'][$tipo] ?? $tipo;
            foreach ($rol === $titular ? [null] : array_filter($participantes, fn ($p) => $p['rol'] === $rol) as $p) {
                $candidatos = $docs->filter(function ($d) use ($p, $tipo, $poderesVinculados) {
                    if (($d->tipo_institucional ?? $d->clase_pm ?? $d->tipo->value) !== $tipo) {
                        return false;
                    }
                    if (! $p) {
                        return ! $d->titular_persona_id && (! $d->participacion_id || in_array($d->id, $poderesVinculados, true));
                    }
                    if ($d->titular_persona_id) {
                        return $d->titular_persona_id == $p['persona_id'] && $d->rol_titular === $p['rol'];
                    }

                    return $p['rol'] === 'representante' && $d->participacion_id && $d->participacion_id == ($p['participacion_id'] ?? null);
                });
                $estado = function ($d) use ($dia, $aviso, $r) {
                    if (! $d || $d->estado === ClienteDocumentoEstado::Pendiente) {
                        return 'Faltante';
                    }
                    if ($d->estado === ClienteDocumentoEstado::Rechazado) {
                        return 'Rechazado';
                    }
                    if ($d->estado === ClienteDocumentoEstado::Recibido) {
                        return 'Revisión pendiente';
                    }
                    if ($d->estado === ClienteDocumentoEstado::Vencido || ! $this->archivos->vigente($d, $dia)) {
                        return 'Vencido';
                    }
                    if (! ($d->archivo_disponible ??= $this->archivos->archivoDisponible($d))) {
                        return 'Archivo no disponible';
                    }
                    if ($d->configuracion === null && ! $d->vence_en && in_array($r['modo'], ['plazo', 'archivo'])) {
                        return 'Vigencia por confirmar';
                    }

                    return $aviso !== null && $d->vence_en && $d->vence_en->toDateString() <= $aviso ? 'Próximo a vencer' : 'Vigente';
                };
                $confirmados = $p ? ($seleccion->get($p['id'])?->pluck('documento_id')->all() ?? []) : [];
                $validos = $candidatos->filter(fn ($d) => in_array($estado($d), ['Vigente', 'Próximo a vencer']));
                $confirmar = $p && ! (! $confirmarIdentificacion && $tipo === 'identificacion' && ! empty($r['producto']) && $rol === 'representante' && in_array('identificacion', $politica['documentos_pm'] ?? []));
                $doc = ($confirmar ? $validos->whereIn('id', $confirmados)->first() : $validos->first()) ?? $validos->first() ?? $candidatos->first();
                $situacion = $estado($doc);
                $ok = $validos->isNotEmpty();
                if ($ok && $confirmar && ! in_array($doc->id, $confirmados)) {
                    $situacion = 'Confirmar para este crédito';
                    $ok = false;
                }
                $etiqueta = $nombre.($p ? ' · '.$p['nombre'] : '');
                $items[] = $this->item($etiqueta, $situacion, $r['desde'], $ok, $doc?->id) + [
                    'tipo' => $tipo, 'titular' => $rol, 'participante' => $p['id'] ?? null, 'participacion' => $p['participacion_id'] ?? null, 'obligatorio' => $r['obligatorio'], 'producto' => $r['producto'] ?? false,
                    'vence' => $doc?->vence_en?->toDateString(), 'opciones' => $validos->pluck('id')->all()];
            }
        }
        if ($reglas[$titular]) {
            $ultimo = DB::table('cliente_renovaciones')->where('cliente_id', $c->id)->latest('id')->first(['id', 'vence', 'confirmada', 'configuracion']);
            $vence = $ultimo?->vence;
            // Una solicitud anterior debe poder resolverse aunque la financiera haya desactivado el ciclo.
            if ($ultimo && ! $vence && $ultimo->configuracion > $reglas['numero']) {
                $vence = $this->config->hasta($ultimo->confirmada, $reglas[$titular]);
            }
            $ok = $vence && $vence >= $dia;
            $estado = ! $vence ? 'Sin revisión periódica registrada' : (! $ok ? 'Actualización pendiente' : ($aviso !== null && $vence <= $aviso ? 'Próximo a renovar' : 'Vigente'));
            $items[] = $this->item('Perfil económico', $estado, self::ETAPAS[$reglas['economico']], $ok, null) + [
                'tipo' => 'perfil', 'titular' => $titular, 'obligatorio' => true, 'vence' => $vence, 'renovacion' => $ultimo?->id];
        }

        return $items;
    }

    private function item(string $nombre, string $estado, int $desde, bool $ok, ?int $documento): array
    {
        return compact('nombre', 'estado', 'desde', 'ok', 'documento') + ['mensaje' => $nombre.' · '.$estado.'.',
            'bloquea_envio' => ! $ok && $desde === 1];
    }
}
