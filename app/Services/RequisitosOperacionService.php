<?php

namespace App\Services;

use App\Enums\ClienteDocumentoEstado;
use App\Models\Cliente;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class RequisitosOperacionService
{
    public const RESPALDOS = ['aval' => 'aval', 'obligado_solidario' => 'obligado solidario', 'aportante' => 'garantía'];

    public const DOCUMENTOS = ['fiscal' => 'Constancia fiscal', 'domicilio' => 'Comprobante de domicilio',
        'composicion' => 'Composición societaria', 'financiero' => 'Información financiera', 'identificacion' => 'Identificación'];

    public function habilitada(array $reglas): bool
    {
        return (in_array($reglas['pm_via']??null,['manual','sic'],true)|| ($reglas['pm_manual'] ?? false) === true && ($reglas['sic'] ?? null) === 'manual_permitido')
            && config('originacion.qa_habilitado') === true && ! app()->isProduction();
    }

    public function devoluciones(Solicitud $solicitud): array
    {
        return $solicitud->resoluciones()->where('accion', 'devolver')->orderBy('id')->get(['evidencia'])
            ->flatMap(fn ($r) => $r->evidencia['respaldos'] ?? [])->unique()->values()->all();
    }

    public function faltan(array $requisitos, array $partes): array
    {
        return array_values(array_diff($requisitos, array_column($partes, 'rol')));
    }

    public function envio(Solicitud $s, Cliente $cliente, array $reglas, array $partes, User $actor, bool $confirma, bool $oferta): array
    {
        $pedidos = $this->devoluciones($s);
        foreach ($this->faltan($pedidos, $partes) as $rol) {
            throw ValidationException::withMessages(['participantes' => 'Para reenviar, agrega el respaldo solicitado de '.self::RESPALDOS[$rol].' con su evidencia.']);
        }
        $datos = $pedidos ? ['respaldos_devolucion' => $pedidos] : [];
        if (! $cliente->esMoral()) {
            return $datos;
        }
        if (! $this->habilitada($reglas)) {
            if ($oferta || ! empty($reglas['pm_manual'])) {
                throw ValidationException::withMessages(['politica' => 'Se requiere una política vigente que permita la evaluación de empresas en QA.']);
            }

            // Las solicitudes directas anteriores conservan el envío sin habilitar aprobación.
            return $datos;
        }
        if (! $confirma || ! in_array('representante', array_column($partes, 'rol'), true)) {
            throw ValidationException::withMessages(['facultades' => 'Selecciona a quienes representan a la empresa y confirma sus facultades para esta operación.']);
        }

        return $datos + ['representacion' => ['confirmada_por' => $actor->id, 'confirmada_en' => now()->toISOString(),
            'sociedad' => $this->sociedad($cliente, $partes)]];
    }

    public function sociedad(Cliente $cliente, array $partes): array
    {
        $hoy = app(FechaEmpresa::class)->hoy()->toDateString();
        $m = app(IntegracionMoralService::class)->leer($cliente, $hoy);
        $firmantes = collect($partes)->where('rol', 'representante')->pluck('poder_id');
        $instrumentos = $m['poderes']->whereIn('id', $firmantes)->where('acreditado', true)
            ->map(fn ($p) => [$p->id, $p->participacion_id, $p->documento_id, $p->desde, $p->hasta, hash('sha256', $p->facultades)])->values()->all();
        $acta = $cliente->documentos->where('es_actual', true)->firstWhere('clase_pm', 'acta');

        return ['integrada' => ! $m['faltantes'] && $firmantes->isNotEmpty() && count($instrumentos) === $firmantes->count(),
            'acta_id' => $acta?->id, 'constitucion_hash' => hash('sha256', json_encode($m['constitucion'], JSON_THROW_ON_ERROR)), 'poderes' => $instrumentos];
    }

    public function documentos(Cliente $cliente, array $clases, array $partes): array
    {
        $docs = app(ClienteDocumentoService::class);
        $resultados = [];
        foreach ($clases as $clase) {
            $titulares = $clase === 'identificacion'
                ? collect($partes)->where('rol', 'representante')->pluck('nombre', 'participacion_id')->all()
                : [0 => 'empresa'];
            foreach ($titulares as $id => $nombre) {
                $doc = $cliente->documentos->where('es_actual', true)->where('clase_pm', $clase)
                    ->filter(fn ($d) => (int) $d->participacion_id === $id)->sortByDesc('id')
                    ->first(fn ($d) => $d->estado === ClienteDocumentoEstado::Validado && $docs->vigente($d) && $docs->archivoDisponible($d));
                $resultados[] = ['clase' => $clase, 'titular' => $id ?: null, 'clave' => 'documento_pm_'.$clase.'_'.$id, 'nombre' => self::DOCUMENTOS[$clase].' · '.$nombre,
                    'documento' => $doc ? array_intersect_key($doc->toArray(), array_flip(['id', 'clase_pm', 'participacion_id', 'version', 'revisado_en', 'vence_en'])) : null];
            }
        }

        return $resultados;
    }

    public function firmantes(array $revision): array
    {
        if (! isset($revision['representacion'])) {
            return [];
        }

        return collect($revision['participantes'])->map(fn ($p) => [
            'id' => $p['id'], 'nombre' => $p['nombre'],
            'funcion' => match ($p['rol']) {
                'representante' => 'Representante de la acreditada',
                'aportante' => 'Propietario de garantía',
                default => ucfirst(self::RESPALDOS[$p['rol']]),
            },
        ])->all();
    }
}
