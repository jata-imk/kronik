<?php

namespace App\Services;

use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ClienteListadoService
{
    public function pagina(Request $request, array $scope): array
    {
        $consulta = app(ConsultaSucursal::class);
        $clienteService = app(ClienteService::class);
        $filters = $request->validate([
            'pendiente' => 'nullable|in:faltante,vence,vencido,perfil,revision,rechazado,desconocido',
            'inactivos' => 'nullable|boolean',
            'buscar' => 'nullable|string|max:100',
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'columnas' => 'nullable|string|max:4096|json',
            'orden' => ['nullable', Rule::in(['id', 'primer_nombre', 'nombre_completo', 'email', 'telefono', 'sexo', 'pais_nacimiento.nombre_es', 'datos_fiscales.rfc', 'sucursal.nombre'])],
            'direccion' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $query = $consulta->aplicar($clienteService->query(), $scope);
        $filters['verOperaciones'] = $request->user()->can('viewAny', \App\Models\Credito::class);
        if (! empty($filters['pendiente'])) {
            $this->filtrarPendientes($query, $filters['pendiente']);
            if ($filters['verOperaciones'] && empty($filters['inactivos'])) {
                $solicitudes = $consulta->aplicar(\App\Models\Solicitud::query(), $scope)->whereIn('estado', ['borrador', 'devuelta', 'en_revision', 'aprobada', 'formalizada'])->select('cliente_id');
                $creditos = $consulta->aplicar(\App\Models\Credito::query(), $scope)->where('estado', 'activo')->select('cliente_id');
                $query->where(fn ($q) => $q->whereIn('clientes.id', $solicitudes)->orWhereIn('clientes.id', $creditos));
            }
        }
        if ($buscar = $filters['buscar'] ?? null) {
            $this->buscar($query, $buscar);
        }
        $columns = json_decode($filters['columnas'] ?? '{}', true);
        if (! is_array($columns)) {
            throw ValidationException::withMessages(['columnas' => 'Selecciona filtros de clientes válidos.']);
        }
        $allowed = ['global', 'id', 'nombre_completo', 'email', 'telefono', 'sexo', 'pais_nacimiento.nombre_es', 'datos_fiscales.rfc', 'sucursal.nombre'];
        foreach ($columns as $field => $value) {
            if (! in_array($field, $allowed, true) || (! is_string($value) && ! is_numeric($value) && $value !== null)) {
                throw ValidationException::withMessages(['columnas' => 'Selecciona filtros de clientes válidos.']);
            }
            if ($value === null || $value === '') {
                continue;
            }
            if (mb_strlen((string) $value) > 100) {
                throw ValidationException::withMessages(['columnas' => 'Cada filtro admite hasta 100 caracteres.']);
            }
            if (in_array($field, ['global', 'nombre_completo'])) {
                $this->buscar($query, (string) $value, $field === 'nombre_completo');
            } elseif (str_contains($field, '.')) {
                [$relation, $column] = explode('.', $field);
                $relation = ['pais_nacimiento' => 'paisNacimiento', 'datos_fiscales' => 'datosFiscales', 'sucursal' => 'sucursal'][$relation];
                $query->whereHas($relation, fn ($q) => $q->where($column, 'like', '%'.$value.'%'));
            } else {
                $query->where($field, $field === 'id' ? '=' : 'like', $field === 'id' ? $value : '%'.$value.'%');
            }
        }
        $sort = $filters['orden'] ?? 'id';
        $direction = $filters['direccion'] ?? 'asc';
        if (str_contains($sort, '.')) {
            [$relation, $column] = explode('.', $sort);
            $relation = ['pais_nacimiento' => 'paisNacimiento', 'datos_fiscales' => 'datosFiscales', 'sucursal' => 'sucursal'][$relation];
            $relation = (new Cliente)->{$relation}();
            $subquery = $relation->getRelated()->newQuery()->select($column);
            if ($relation instanceof \Illuminate\Database\Eloquent\Relations\BelongsTo) {
                $subquery->whereColumn($relation->getQualifiedOwnerKeyName(), $relation->getQualifiedForeignKeyName());
            } else {
                $subquery->whereColumn($relation->getQualifiedForeignKeyName(), $relation->getQualifiedParentKeyName());
            }
            $query->orderBy($subquery->limit(1), $direction);
        } else {
            $query->orderBy($sort === 'nombre_completo' ? 'primer_nombre' : $sort, $direction);
        }
        $clientes = $query->orderBy('clientes.id')
            ->paginate($filters['por_pagina'] ?? 25)->withQueryString();

        return [$clientes, $filters];
    }

    private function filtrarPendientes($query, string $filtro): void
    {
        $config = app(ConfiguracionExpedienteService::class)->leer();
        $hoy = app(FechaEmpresa::class)->hoy();
        $dia = $hoy->toDateString();
        $aviso = $config['aviso'] === null ? $hoy->subDay()->toDateString() : $hoy->addDays((int) $config['aviso'])->toDateString();
        if ($filtro === 'perfil') {
            $titulares = array_filter(['fisica', 'moral'], fn ($rol) => ! empty($config[$rol]));
            $query->where(function ($q) use ($titulares) {
                $q->whereHas('datosFiscales', fn ($f) => $f->whereIn('tipo_persona', $titulares));
                if (in_array('fisica', $titulares)) {
                    $q->orWhereDoesntHave('datosFiscales');
                }
            })
                ->whereNotExists(fn ($q) => $q->from('cliente_renovaciones as r')->whereColumn('r.cliente_id', 'clientes.id')
                    ->where('r.id', fn ($last) => $last->from('cliente_renovaciones')->selectRaw('max(id)')->whereColumn('cliente_id', 'clientes.id'))
                    ->where('r.vence', '>', $aviso));

            return;
        }
        if ($filtro === 'desconocido') {
            $query->where(function ($clientes) use ($config) {
                $clientes->whereRaw('1 = 0');
                foreach ($config['requisitos'] as $regla) {
                    if (! in_array($regla['modo'], ['archivo', 'plazo'], true)) {
                        continue;
                    }
                    $rol = $regla['titular'];
                    $clientes->orWhere(function ($cliente) use ($regla, $rol) {
                        if (in_array($rol, ['fisica', 'moral'], true)) {
                            $cliente->whereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral'), $rol === 'moral' ? '>=' : '<', 1);
                        }
                        $cliente->whereHas('documentos', function ($docs) use ($rol, $regla) {
                            $docs->where('es_actual', true)->whereNotNull('path')->whereNull('configuracion')
                                ->whereNull('vence_en')->where('estado', 'validado')
                                ->whereRaw('COALESCE(tipo_institucional,clase_pm,tipo) = ?', [$regla['tipo']]);
                            if (in_array($rol, ['fisica', 'moral'], true)) {
                                $docs->whereNull('participacion_id')->whereNull('titular_persona_id');
                            } else {
                                $docs->where(function ($d) use ($rol) {
                                    $d->where('rol_titular', $rol);
                                    if ($rol === 'representante') {
                                        $d->orWhereIn('participacion_id', fn ($p) => $p->from('cliente_participaciones')->select('id')->where('rol', $rol)->whereNull('hasta')->whereColumn('cliente_id', 'clientes.id'));
                                    }
                                });
                            }
                        });
                    });
                }
            });

            return;
        }
        if ($filtro === 'faltante') {
            $query->where(function ($q) use ($config) {
                $q->whereRaw('1 = 0');
                foreach ($config['requisitos'] as $r) {
                    if (! $r['obligatorio'] || ! in_array($r['titular'], ['fisica', 'moral'])) {
                        continue;
                    }
                    $q->orWhere(fn ($q) => $q->where(function ($q) use ($r) {
                        $q->whereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', $r['titular']));
                        if ($r['titular'] === 'fisica') {
                            $q->orWhereDoesntHave('datosFiscales');
                        }
                    })
                        ->whereDoesntHave('documentos', fn ($d) => $d->where('es_actual', true)->whereNull('participacion_id')->whereNull('titular_persona_id')->whereNotNull('path')
                            ->whereRaw('COALESCE(tipo_institucional,clase_pm,tipo) = ?', [$r['tipo']])));
                }
            });

            return;
        }
        $query->whereHas('documentos', function ($d) use ($dia, $aviso, $filtro) {
            $d->where('es_actual', true)->whereNotNull('path');
            match ($filtro) {
                'vence' => $d->where('estado', 'validado')->whereBetween('vence_en', [$dia, $aviso]),
                'vencido' => $d->where(fn ($f) => $f->where('estado', 'vencido')->orWhere(fn ($f) => $f->where('estado', 'validado')->where('vence_en', '<', $dia))),
                default => $d->where('estado', $filtro === 'revision' ? 'recibido' : 'rechazado')
            };
        });
    }

    private function buscar(\Illuminate\Database\Eloquent\Builder $query, string $text, bool $soloNombre = false): void
    {
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(function ($q) use ($word, $soloNombre) {
                foreach (['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno', ...($soloNombre ? [] : ['email', 'telefono'])] as $field) {
                    $q->orWhere($field, 'like', '%'.$word.'%');
                }
                $q->orWhereHas('datosFiscales', fn ($f) => $f->where('tipo_persona', 'moral')->where('razon_social', 'like', '%'.$word.'%'))
                    ->orWhere('nombre_comercial', 'like', '%'.$word.'%');
                if (! $soloNombre) {
                    $q->orWhere('clientes.id', ctype_digit($word) ? (int) $word : 0)
                        ->orWhereHas('sucursal', fn ($q) => $q->where('nombre', 'like', '%'.$word.'%'))
                        ->orWhereHas('datosFiscales', fn ($q) => $q->where('rfc', 'like', '%'.$word.'%'))
                        ->orWhereHas('paisNacimiento', fn ($q) => $q->where('nombre_es', 'like', '%'.$word.'%'));
                }
            });
        }
    }
}
