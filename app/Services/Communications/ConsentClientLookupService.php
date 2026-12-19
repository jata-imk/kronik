<?php

namespace App\Services\Communications;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

final class ConsentClientLookupService
{
    private const FIELDS = ['id', 'sucursal_id', 'primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno'];

    public function search(User $actor, string $search): array
    {
        if (! $actor->current_sucursal_id) {
            return [];
        }

        $search = trim($search);
        if (preg_match('/^#?([0-9]+)$/D', $search, $matches)) {
            $id = filter_var(ltrim($matches[1], '0'), FILTER_VALIDATE_INT);
            $selected = $id ? $this->selected($actor, $id) : null;

            return $selected ? [$selected] : [];
        }

        $query = Cliente::query()->where('sucursal_id', $actor->current_sucursal_id);
        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function ($query) use ($word) {
                $query->whereHas('datosFiscales', fn ($q) => $q->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$word.'%'));
                foreach (array_slice(self::FIELDS, 2) as $field) {
                    $query->orWhere($field, 'like', '%'.$word.'%');
                }
            });
        }

        return $query->with('datosFiscales')->orderBy('primer_nombre')->orderBy('id')->limit(20)->get(self::FIELDS)
            ->filter(fn ($client) => Gate::forUser($actor)->allows('update', $client))
            ->map(fn ($client) => $this->option($client))->values()->all();
    }

    public function selected(User $actor, ?int $id): ?array
    {
        if (! $id || ! $actor->current_sucursal_id || ! $actor->can('manage comunicaciones')) {
            return null;
        }
        $client = Cliente::where('sucursal_id', $actor->current_sucursal_id)->find($id, self::FIELDS);

        return $client && Gate::forUser($actor)->allows('update', $client) ? $this->option($client) : null;
    }

    private function option(Cliente $client): array
    {
        $name = $client->denominacion();

        return ['id' => $client->id, 'label' => "#{$client->id} · {$name}"];
    }
}
