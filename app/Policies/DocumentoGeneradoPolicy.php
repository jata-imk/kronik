<?php

namespace App\Policies;

use App\Models\Cotizacion;
use App\Models\DocumentoGenerado;
use App\Models\SolicitudPaquete;
use App\Models\User;

class DocumentoGeneradoPolicy
{
    public function view(User $user, DocumentoGenerado $documento): bool
    {
        if ($documento->documentable_type === (new Cotizacion)->getMorphClass()) {
            $cotizacion = $documento->documentable;

            return $cotizacion instanceof Cotizacion && $user->can('view', $cotizacion);
        }

        if ($documento->documentable_type === (new SolicitudPaquete)->getMorphClass()) {
            $solicitud = $documento->documentable?->solicitud;

            return $solicitud && $solicitud->cliente_id === $documento->cliente_id && $user->can('viewPackage', $solicitud);
        }

        return $documento->cliente !== null && $user->can('view', $documento->cliente);
    }

    public function download(User $user, DocumentoGenerado $documento): bool
    {
        if ($documento->documentable_type === (new Cotizacion)->getMorphClass()) {
            $cotizacion = $documento->documentable;

            return $cotizacion instanceof Cotizacion && $user->can('download', $cotizacion);
        }

        return $this->view($user, $documento) && ($documento->documentable_type !== (new SolicitudPaquete)->getMorphClass()
            || $user->can('download documentos'));
    }
}
