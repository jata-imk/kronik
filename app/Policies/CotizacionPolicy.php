<?php

namespace App\Policies;

use App\Models\Cotizacion;
use App\Models\User;

class CotizacionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('read cotizaciones') || $user->can('create cotizaciones');
    }

    public function view(User $user, Cotizacion $cotizacion): bool
    {
        $puedeVer = $user->can('read cotizaciones')
            || ($user->can('create cotizaciones') && (int) $cotizacion->creada_por === (int) $user->id);

        return $puedeVer && $user->sucursales()->whereKey($cotizacion->sucursal_id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->can('create cotizaciones');
    }

    public function retry(User $user, Cotizacion $cotizacion): bool
    {
        return $this->view($user, $cotizacion)
            && $user->can($cotizacion->tipoFolio() === \App\Enums\TipoFolio::Oferta ? 'issue cotizaciones' : 'create cotizaciones')
            && $user->current_sucursal_id !== null
            && (int) $user->current_sucursal_id === (int) $cotizacion->sucursal_id;
    }

    public function download(User $user, Cotizacion $cotizacion): bool
    {
        return $this->view($user, $cotizacion) && $user->can('download cotizaciones');
    }
}
