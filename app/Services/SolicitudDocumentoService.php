<?php

namespace App\Services;

use App\Enums\ClienteDocumentoTipo;
use App\Enums\SolicitudEstado;
use App\Models\Cliente;
use App\Models\ClienteDocumento;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class SolicitudDocumentoService
{
    public function __construct(private readonly ClienteDocumentoService $documentos) {}

    public function autorizar(Solicitud $solicitud, Cliente $cliente, ClienteDocumentoTipo $tipo, ?ClienteDocumento $documento): void
    {
        Gate::authorize('view', $solicitud);
        Gate::authorize('view', $cliente);
        abort_unless($solicitud->cliente_id === $cliente->id, 404);
        abort_if($documento && ($documento->cliente_id !== $cliente->id || $documento->tipo !== $tipo), 404);

        $revision = $solicitud->revisiones()->latest('numero')->first();
        abort_unless(in_array($tipo->value, $revision?->snapshot['politica_originacion']['condiciones']['documentos'] ?? [], true), 404);
    }

    public function puedeGestionar(Solicitud $solicitud, Cliente $cliente, User $actor): bool
    {
        return $solicitud->estado === SolicitudEstado::EnRevision && Gate::forUser($actor)->allows('update', $cliente);
    }

    public function accion(Solicitud $solicitud, Cliente $cliente, string $tipo, ?ClienteDocumento $documento, bool $disponible, User $actor): ?array
    {
        if ($solicitud->estado !== SolicitudEstado::EnRevision || ! Gate::forUser($actor)->allows('view', $cliente)) {
            return null;
        }

        $accion = $this->puedeGestionar($solicitud, $cliente, $actor)
            ? $this->documentos->accionPendiente($documento, $disponible)
            : ($disponible ? 'ver' : null);

        if ($accion === null) {
            return null;
        }

        $verbo = match ($accion) {
            'cargar' => 'Cargar',
            'sustituir' => 'Sustituir',
            'revisar' => 'Revisar',
            'ver' => 'Ver',
        };
        $nombre = match (ClienteDocumentoTipo::tryFrom($tipo)) {
            ClienteDocumentoTipo::Ine => 'identificación',
            ClienteDocumentoTipo::ComprobanteDomicilio => 'comprobante de domicilio',
            ClienteDocumentoTipo::ComprobanteIngresos => 'comprobante de ingresos',
            ClienteDocumentoTipo::ConstanciaFiscal => 'constancia fiscal',
            ClienteDocumentoTipo::Adicional => 'documento adicional',
            default => str_replace('_', ' ', $tipo),
        };

        return [
            'ruta' => 'solicitudes.documentos.show',
            'parametros' => self::parametros($solicitud, $cliente, $tipo, $documento),
            'etiqueta' => $verbo.' '.$nombre,
        ];
    }

    public static function parametros(Solicitud $solicitud, Cliente $cliente, string $tipo, ?ClienteDocumento $documento): array
    {
        return array_filter([
            'solicitud' => $solicitud->id,
            'cliente' => $cliente->id,
            'tipo' => $tipo,
            'documento' => $documento?->id,
        ], fn ($value) => $value !== null);
    }
}
