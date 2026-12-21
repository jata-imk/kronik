<?php

namespace App\Services;

use App\Enums\ClienteDocumentoTipo;
use App\Enums\SolicitudEstado;
use App\Models\Cliente;
use App\Models\ClienteDocumento;
use App\Models\Solicitud;
use App\Models\SolicitudRevision;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class SolicitudDocumentoService
{
    public function __construct(private readonly ClienteDocumentoService $documentos) {}

    public function autorizar(Solicitud $solicitud, SolicitudRevision $revision, Cliente $cliente, ClienteDocumentoTipo $tipo, ?ClienteDocumento $documento): void
    {
        Gate::authorize('view', $solicitud);
        Gate::authorize('view', $cliente);
        abort_unless($revision->solicitud_id === $solicitud->id, 404);
        abort_unless($solicitud->cliente_id === $cliente->id, 404);
        abort_if($documento && ($documento->cliente_id !== $cliente->id || $documento->tipo !== $tipo || $documento->tipo_institucional || $documento->clase_pm), 404);

        abort_unless(in_array($tipo->value, $revision->snapshot['politica_originacion']['condiciones']['documentos'] ?? [], true), 404);
    }

    public function puedeGestionar(Solicitud $solicitud, Cliente $cliente, User $actor): bool
    {
        return $solicitud->estado === SolicitudEstado::EnRevision && Gate::forUser($actor)->allows('update', $cliente);
    }

    public function revisionVigente(Solicitud $solicitud, SolicitudRevision $revision): bool
    {
        return $solicitud->estado === SolicitudEstado::EnRevision
            && $solicitud->revisiones()->latest('numero')->value('id') === $revision->id;
    }

    /** Se ejecuta antes de bloquear el cliente, igual que las operaciones de solicitud. */
    public function exigirRevisionVigente(Solicitud $solicitud, SolicitudRevision $revision, Cliente $cliente, User $actor): void
    {
        $actual = Solicitud::query()->lockForUpdate()->findOrFail($solicitud->id);
        Gate::forUser($actor)->authorize('view', $actual);
        if ($actual->cliente_id !== $cliente->id || ! $this->revisionVigente($actual, $revision)) {
            throw ValidationException::withMessages([
                'documento' => 'La revisión cambió. Vuelve a la solicitud para comprobar los requisitos actuales.',
            ]);
        }
        $clienteActual = Cliente::query()->lockForUpdate()->findOrFail($cliente->id);
        Gate::forUser($actor)->authorize('update', $clienteActual);
    }

    public function accion(Solicitud $solicitud, SolicitudRevision $revision, Cliente $cliente, string $tipo, ?ClienteDocumento $documento, bool $disponible, User $actor): ?array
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
            'ruta' => 'clientes.expediente.show',
            'parametros' => [
                ...self::parametrosExpediente($solicitud, $revision, $cliente, $tipo, $documento),
                ...($accion === 'cargar' && $documento ? ['carga' => 'pendiente'] : []),
            ],
            'etiqueta' => $verbo.' '.$nombre,
            'tipo' => $accion,
        ];
    }

    public static function parametros(Solicitud $solicitud, SolicitudRevision $revision, Cliente $cliente, string $tipo, ?ClienteDocumento $documento): array
    {
        return array_filter([
            'solicitud' => $solicitud->id,
            'revision' => $revision->id,
            'cliente' => $cliente->id,
            'tipo' => $tipo,
            'documento' => $documento?->id,
        ], fn ($value) => $value !== null);
    }

    public static function parametrosExpediente(Solicitud $solicitud, SolicitudRevision $revision, Cliente $cliente, string $tipo, ?ClienteDocumento $documento): array
    {
        return ['pestana' => 'documentos', ...self::parametros($solicitud, $revision, $cliente, $tipo, $documento)];
    }
}
