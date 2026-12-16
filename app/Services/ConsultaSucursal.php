<?php

namespace App\Services;

use App\Models\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Query scope only: callers must authorize their domain before resolving it. */
final class ConsultaSucursal
{
    public function resolver(Request $request, string $default = 'current'): array
    {
        $filters = $request->validate([
            'scope' => ['nullable', Rule::in(['current', 'all'])],
            'sucursal_id' => ['nullable', 'integer', 'exists:sucursales,id'],
        ], [], ['scope' => 'alcance de consulta', 'sucursal_id' => 'sucursal']);
        $scope = $filters['scope'] ?? ($request->filled('sucursal_id') ? 'all' : $default);
        $active = $request->user()->currentSucursal;

        $actor = $request->user();
        $selected = $scope === 'current' ? ($active?->activa ? $active->id : null) : ($filters['sucursal_id'] ?? null);
        if ($selected && ! $actor->is_super_admin) {
            abort_unless($actor->sucursales()->whereKey($selected)->exists(), 403);
        }

        return [
            'scope' => $scope,
            'sucursal_id' => $selected,
            'requiereSucursal' => $scope === 'current' && ! $active?->activa,
        ];
    }

    public function aplicar(Builder $query, array $scope, string $column = 'sucursal_id'): Builder
    {
        if ($scope['requiereSucursal']) {
            return $query->whereRaw('1 = 0');
        }

        $actor = auth()->user();
        if ($actor && $query->getModel() instanceof \App\Models\Cliente) {
            return SucursalesPersona::visibles($query, $actor, $scope['sucursal_id']);
        }
        if ($actor && $query->getModel() instanceof \App\Models\SicQuery) {
            // El historial SIC conserva la evidencia sin sucursal previa al traslado.
            $query->whereIn('cliente_id', SucursalesPersona::visibles(\App\Models\Cliente::query(), $actor)->select('clientes.id'));
        } elseif ($actor && ! $actor->is_super_admin) {
            $query->whereIn($column, $actor->sucursales()->select('sucursales.id'));
        }

        return $query->when($scope['sucursal_id'], fn ($query, $id) => $query->where($column, $id));
    }

    public function opciones(): mixed
    {
        $actor = auth()->user();

        return ($actor->is_super_admin ? Sucursal::query() : $actor->sucursales()->getQuery())
            ->orderBy('nombre')->get(['sucursales.id', 'nombre', 'activa']);
    }
}
