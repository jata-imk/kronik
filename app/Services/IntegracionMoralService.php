<?php

namespace App\Services;

use App\Enums\ClienteDocumentoEstado;
use App\Models\Cliente;
use App\Rules\Rfc;
use Illuminate\Support\Facades\DB;

final class IntegracionMoralService
{
    public function leer(Cliente $cliente, string $hoy): array
    {
        $constitucion = DB::table('cliente_constituciones')->where('cliente_id', $cliente->id)->first();
        $datos = $constitucion ? json_decode($constitucion->datos, true) : [];
        $datos += ['fecha' => $constitucion?->fecha, 'lugar' => $constitucion?->lugar, 'sin_socios' => (bool) $constitucion?->sin_socios];
        $participantes = DB::table('cliente_participaciones')->where('cliente_id', $cliente->id)->orderByDesc('id')->get()
            ->keyBy('id');
        $poderes = DB::table('cliente_poderes')->whereIn('participacion_id', $participantes->keys())->orderByDesc('id')->get();
        $documentos = app(ClienteDocumentoService::class);
        $validos = $cliente->documentos->filter(fn ($d) => $d->es_actual && $d->estado === ClienteDocumentoEstado::Validado
            && ($d->archivo_disponible ?? $documentos->archivoDisponible($d))
            && ! ($d->fecha_vencida ?? ! $documentos->vigente($d, $hoy)))->keyBy('id');
        foreach ($poderes as $poder) {
            $poder->datos = json_decode($poder->datos, true);
            $poder->vigente = ! $participantes[$poder->participacion_id]->hasta && ! $poder->finalizado_en
                && $poder->desde <= $hoy && (! $poder->hasta || $poder->hasta >= $hoy);
            $poder->acreditado = $poder->vigente && $validos->has($poder->documento_id);
        }
        $faltantes = [];
        $avisos = [];
        if (! $cliente->datosFiscales->razon_social || ! $cliente->datosFiscales->rfc || $cliente->datosFiscales()->count() !== 1) {
            $faltantes[] = 'Revisar la identidad fiscal de la empresa';
        }
        if (! $cliente->telefono || ! $cliente->email) {
            $faltantes[] = 'Completar teléfono y correo';
        }
        if (! $cliente->direcciones()->where('tipo', 'fiscal')->exists()) {
            $faltantes[] = 'Registrar el domicilio fiscal';
        }
        if (! $datos['fecha'] || ! $datos['lugar']) {
            $faltantes[] = 'Completar fecha y lugar de constitución';
        }
        if (! $validos->contains('clase_pm', 'acta')) {
            $faltantes[] = 'Acta constitutiva validada y vigente';
        }
        if (! $poderes->contains('acreditado', true)) {
            $faltantes[] = 'Representación vigente con acta o poder validado';
        }
        if (in_array($cliente->datosFiscales->rfc, Rfc::genericos(), true)) {
            $avisos[] = 'RFC genérico: identidad fiscal propia pendiente.';
        }
        if (! $cliente->datosFiscales->regimenFiscal?->moral) {
            $avisos[] = 'Régimen fiscal pendiente';
        }
        if (! $cliente->actividad_economica || ! $cliente->origen_recursos || $cliente->ingresos_mensuales === null || $cliente->egresos_mensuales === null) {
            $avisos[] = 'Perfil económico pendiente';
        }
        $socios = $participantes->whereNull('hasta')->where('rol', 'accionista');
        if ($socios->isEmpty() && ! $datos['sin_socios']) {
            $avisos[] = 'Composición societaria pendiente';
        } elseif ($socios->isNotEmpty() && ($socios->whereNull('porcentaje')->isNotEmpty() || round($socios->sum('porcentaje'), 6) != 100)) {
            $avisos[] = 'Porcentajes pendientes o distintos del 100 %';
        }

        return [
            'constitucion' => $datos, 'participantes' => $participantes->values(), 'poderes' => $poderes,
            'estado' => $faltantes ? 'Incompleto' : ($avisos ? 'Integrado con avisos' : 'Integrado'),
            'faltantes' => $faltantes, 'avisos' => $avisos,
        ];
    }
}
