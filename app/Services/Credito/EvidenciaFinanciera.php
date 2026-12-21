<?php

namespace App\Services\Credito;

use App\Models\ProductoVersion;
use App\Models\SolicitudRevision;
use Illuminate\Validation\ValidationException;

final class EvidenciaFinanciera
{
    public function crear(ProductoVersion $version, array $comparacion, array $ids): array
    {
        $base = $version->snapshot;
        $this->exigir(is_array($base) && $comparacion['version_id'] === $version->id
            && $comparacion['producto_id'] === $version->producto_crediticio_id
            && $comparacion['snapshot_hash'] === $version->snapshot_hash
            && (! $version->snapshot_hash || hash_equals($version->snapshot_hash, $this->hash($base))));
        $efectivo = $base;
        foreach ($comparacion['tasas'] as $campo => $tasa) {
            $this->exigir(bccomp((string) $base[$campo], (string) $tasa['base'], 8) === 0);
            if ($tasa['efectiva'] !== $tasa['base']) {
                $efectivo[$campo] = $tasa['efectiva'];
            }
        }
        $filas = $version->comisiones->keyBy('id');
        $pendientes = collect($comparacion['comisiones'])->keyBy('id');
        $mapa = [];
        foreach ($base['comisiones'] ?? [] as $i => $cargo) {
            $fila = $pendientes->first(fn ($c) => $filas->get($c['id'])?->concepto?->clave === $cargo['concepto']['clave']);
            $this->exigir($fila && bccomp((string) $cargo['importe'], (string) $fila['base'], 8) === 0);
            foreach (['tipo_importe', 'base_calculo', 'momento_cobro', 'modalidad_cobro', 'evento_cobro', 'obligatoria', 'incluye_cat', 'fiscalidad'] as $campo) {
                $this->exigir(($cargo[$campo] ?? null) === ($fila[$campo] ?? null));
            }
            $this->exigir($cargo['concepto']['clave'] !== 'PAGO_TARDIO' || bccomp($efectivo['tasa_moratoria_anual'], '0', 8) === 0);
            $pendientes->forget($fila['id']);
            $mapa[$i] = $fila['id'];
            if ($fila['efectiva'] !== $fila['base']) {
                $efectivo['comisiones'][$i]['importe'] = $fila['efectiva'];
            }
        }
        $this->exigir($pendientes->isEmpty());

        return ['formato' => 1, 'comparacion' => $comparacion, 'opcionales' => $ids,
            'indices' => $mapa, 'producto_efectivo' => $efectivo];
    }

    public function verificar(SolicitudRevision $revision, ProductoVersion $producto): array
    {
        $s = $revision->snapshot;
        $e = $s['financiera'] ?? [];
        $this->exigir(($s['formato'] ?? null) === 2 && ($e['formato'] ?? null) === 1
            && $this->hash($s) === $revision->snapshot_hash && $s['producto'] === $producto->snapshot
            && $revision->producto_version_id === $producto->id
            && ($s['condiciones']['comisiones_opcionales'] ?? []) === $e['opcionales']);
        $datos = ['version_id' => $producto->id, 'comisiones' => []];
        foreach ($e['comparacion']['tasas'] as $campo => $tasa) {
            if ($tasa['base'] !== $tasa['efectiva']) {
                $datos[$campo] = $tasa['efectiva'];
            }
        }
        foreach ($e['comparacion']['comisiones'] as $c) {
            if ($c['base'] !== $c['efectiva']) {
                $datos['comisiones'][] = ['id' => $c['id'], 'importe' => $c['efectiva']];
            }
        }
        $resuelta = CondicionesSimulacion::resolver($producto, $datos, $e['opcionales']);
        $this->exigir($this->crear($producto, $resuelta->comparacion, $e['opcionales']) === $e);

        return $datos;
    }

    public function coincidePaquete(\App\Models\SolicitudPaquete $paquete): bool
    {
        $s = $paquete->snapshot;
        if (($s['formato'] ?? null) === 2) {
            return ! isset($s['financiera']);
        }
        if (($s['formato'] ?? null) !== 3 || ! isset($s['financiera'], $s['tabla'])) {
            return false;
        }
        $revision = SolicitudRevision::where('solicitud_id', $paquete->solicitud_id)->find($paquete->solicitud_revision_id);

        return $revision && $this->hash($s) === $paquete->snapshot_hash
            && ($s['revision_id'] ?? null) === $revision->id
            && ($s['revision_hash'] ?? null) === $revision->snapshot_hash
            && (! isset($revision->snapshot['representacion']) || (
                ($s['participantes'] ?? null) === $revision->snapshot['participantes']
                && ($s['acreditada'] ?? null) === $revision->snapshot['acreditada']
                && ($s['firmantes'] ?? null) === app(\App\Services\RequisitosOperacionService::class)->firmantes($revision->snapshot)))
            && ($s['oferta'] ?? null) === ($revision->snapshot['oferta'] ?? null)
            && $s['financiera'] === ($revision->snapshot['financiera'] ?? null)
            && $s['producto'] === $revision->snapshot['producto']
            && $s['condiciones'] === $revision->snapshot['condiciones']
            && ($s['tabla_hash'] ?? null) === $this->hash($s['tabla']);
    }

    public function validarFiscalidad(array $producto): void
    {
        $impuestos = app(ImpuestoConceptoService::class);
        $impuestos->calcular($producto['fiscalidad']['moratorio'] ?? null, '0', 'Interés moratorio');
        foreach ($producto['comisiones'] ?? [] as $cargo) {
            if (in_array($cargo['momento_cobro'], ['evento', 'liquidacion'], true)) {
                $evento = $cargo['evento_cobro'] ?? null;
                $this->exigir(in_array($evento, ['prepago', 'liquidacion_anticipada', 'liquidacion_ordinaria'], true));
                if (($evento === 'prepago' && empty($producto['reglas']['permite_prepago_parcial']))
                    || ($evento === 'liquidacion_anticipada' && empty($producto['reglas']['permite_liquidacion_anticipada']))) {
                    continue;
                }
                $impuestos->calcular($cargo['fiscalidad'] ?? null, '0', $cargo['concepto']['nombre']);
            }
        }
    }

    public function hash(array $datos): string
    {
        return hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
    }

    private function exigir(bool $valido): void
    {
        if (! $valido) {
            throw ValidationException::withMessages(['credito' => 'Las condiciones financieras no coinciden con la versión conservada. Revisa la solicitud antes de continuar.']);
        }
    }
}
