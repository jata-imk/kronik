<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class SucursalesPersona
{
    public static function responsable(Cliente $cliente): void
    {
        if ($cliente->persona_id && $cliente->sucursal_id) {
            self::vincular($cliente->persona_id, $cliente->sucursal_id);
        }
    }

    // Todas las escrituras se realizan bajo el bloqueo de ContactoComercial.
    public static function vincular(int $persona, int $sucursal, ?int $captura = null): bool
    {
        $par = ['persona_id' => $persona, 'sucursal_id' => $sucursal];
        $query = DB::table('persona_sucursal')->where($par);
        if ($query->exists()) {
            if ($captura) {
                $query->whereNull('primera_captura_id')->update(['primera_captura_id' => $captura]);
            }

            return false;
        }
        DB::table('persona_sucursal')->insert($par + ['primera_captura_id' => $captura, 'created_at' => now()]);

        return true;
    }

    public static function retirarResponsabilidad(Cliente $cliente): void
    {
        DB::table('persona_sucursal')->where('persona_id', $cliente->persona_id)
            ->where('sucursal_id', $cliente->sucursal_id)->whereNull('primera_captura_id')->delete();
    }

    public static function visibles(Builder $query, User $actor, ?int $sucursal = null): Builder
    {
        if (! $sucursal && $actor->is_super_admin) {
            return $query;
        }
        $ids = $actor->is_super_admin ? [$sucursal] : $actor->sucursales()
            ->when($sucursal, fn ($q) => $q->whereKey($sucursal))->pluck('sucursales.id');

        return $query->where(fn ($q) => $q->whereIn('clientes.sucursal_id', $ids)
            ->orWhereExists(fn ($v) => $v->from('persona_sucursal as ps')
                ->whereColumn('ps.persona_id', 'clientes.persona_id')->whereIn('ps.sucursal_id', $ids)));
    }
}
