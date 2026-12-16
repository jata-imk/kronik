<?php

namespace App\Policies;

use App\Models\DocumentoGenerado;
use App\Models\SolicitudPaquete;
use App\Models\User;

class DocumentoGeneradoPolicy
{
    public function view(User $user, DocumentoGenerado $documento): bool
    {
        if ($documento->documentable_type === (new SolicitudPaquete)->getMorphClass()) {
            $solicitud = $documento->documentable?->solicitud;

            return $solicitud && $solicitud->cliente_id === $documento->cliente_id && $user->can('viewPackage', $solicitud);
        }

        return $user->can('view', $documento->cliente);
    }

    public function download(User $user, DocumentoGenerado $documento): bool
    {
        return $this->view($user, $documento) && ($documento->documentable_type !== (new SolicitudPaquete)->getMorphClass()
            || $user->can('download documentos'));
    }
}
