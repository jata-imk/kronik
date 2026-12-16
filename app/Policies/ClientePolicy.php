<?php

namespace App\Policies;

use App\Models\Cliente;
use App\Models\User;

class ClientePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('read clientes');
    }

    public function view(User $user, Cliente $cliente): bool
    {
        return $user->can('read clientes') && \App\Services\SucursalesPersona::visibles(Cliente::query(), $user)->whereKey($cliente->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->canAny(['create clientes', 'update clientes']);
    }

    public function update(User $user, Cliente $cliente): bool
    {
        return $user->can('update clientes')
            && $user->operaEnSucursal($cliente->sucursal_id);
    }

    public function delete(User $user, Cliente $cliente): bool
    {
        return $user->can('delete clientes')
            && $user->operaEnSucursal($cliente->sucursal_id);
    }
}
