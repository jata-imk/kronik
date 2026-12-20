<?php

namespace App\Services;

use App\Enums\DocumentoGeneradoEstado;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\Persona;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CotizacionListadoService
{
    public function __construct(private readonly ConsultaSucursal $consulta) {}

    /** @return array<string, mixed> */
    public function listar(Request $request): array
    {
        $actor = $request->user();
        Gate::forUser($actor)->authorize('viewAny', Cotizacion::class);

        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'folio' => ['nullable', 'string', 'max:40'],
            'estado_pdf' => ['nullable', Rule::enum(DocumentoGeneradoEstado::class)],
            'persona_id' => ['nullable', 'integer', 'min:1'],
            'cliente_id' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', Rule::in([10, 25, 50])],
            'orden' => ['nullable', Rule::in(['recientes', 'antiguas'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ], [], [
            'buscar' => 'búsqueda',
            'folio' => 'folio',
            'estado_pdf' => 'estado del PDF',
            'persona_id' => 'persona',
            'cliente_id' => 'cliente',
            'por_pagina' => 'registros por página',
            'orden' => 'orden',
            'page' => 'página',
        ]);

        // Direct exact recovery by folio: returns 404 if foreign or nonexistent.
        if (filled($filters['folio'] ?? null)) {
            $encontrada = Cotizacion::query()->where('folio', strtoupper(trim($filters['folio'])))->first();
            if (! $encontrada || ! Gate::forUser($actor)->allows('view', $encontrada)) {
                abort(404);
            }

            return ['redirect_cotizacion_id' => $encontrada->id];
        }

        $scope = $this->consulta->resolver($request);
        $clienteContexto = null;
        $personaContexto = null;

        if (! empty($filters['cliente_id'])) {
            $clienteContexto = Cliente::query()->with('datosFiscales')->findOrFail((int) $filters['cliente_id']);
            Gate::forUser($actor)->authorize('view', $clienteContexto);
        }
        if (! empty($filters['persona_id'])) {
            $personaContexto = Persona::query()->findOrFail((int) $filters['persona_id']);
            $clienteVinculado = Cliente::query()->with('datosFiscales')->where('persona_id', $personaContexto->id)->first();
            $enSucursales = DB::table('persona_sucursal')
                ->where('persona_id', $personaContexto->id)
                ->when(! $actor->is_super_admin, fn ($q) => $q->whereIn('sucursal_id', $actor->sucursales()->select('sucursales.id')))
                ->exists();
            abort_unless($actor->is_super_admin || $enSucursales || ($clienteVinculado && Gate::forUser($actor)->allows('view', $clienteVinculado)), 403);
        }

        $query = $this->consulta->aplicar(Cotizacion::query(), $scope)
            ->with([
                'sucursal:id,nombre,clave',
                'productoCrediticio:id,nombre,clave',
                'antecedente:id,folio',
                'documentoGenerado:id,estado,nombre_archivo,tamano_bytes,archivo_hash,error_mensaje,generado_en',
                'creador:id,name',
            ])
            ->when(! $actor->can('read cotizaciones'), fn ($q) => $q->where('creada_por', $actor->id))
            ->when($clienteContexto, fn ($q) => $q->where(function ($sub) use ($clienteContexto) {
                $sub->where('cliente_id', $clienteContexto->id);
                if ($clienteContexto->persona_id) {
                    $sub->orWhere('persona_id', $clienteContexto->persona_id);
                }
            }))
            ->when($personaContexto, fn ($q) => $q->where('persona_id', $personaContexto->id))
            ->when($filters['estado_pdf'] ?? null, fn ($q, $estado) => $q->whereHas('documentoGenerado', fn ($d) => $d->where('estado', $estado)))
            ->when(filled($filters['buscar'] ?? null), function ($q) use ($filters) {
                $termino = trim((string) $filters['buscar']);
                $q->where(function ($sub) use ($termino) {
                    $sub->where('folio', 'like', '%'.$termino.'%')
                        ->orWhere('nombre_visible_pdf', 'like', '%'.$termino.'%')
                        ->orWhereHas('productoCrediticio', fn ($p) => $p->where('nombre', 'like', '%'.$termino.'%'));
                });
            })
            ->orderBy('id', ($filters['orden'] ?? 'recientes') === 'antiguas' ? 'asc' : 'desc');

        $paginator = $query->paginate((int) ($filters['por_pagina'] ?? 25))->withQueryString();
        $paginator->through(function (Cotizacion $cotizacion) use ($actor): array {
            $doc = $cotizacion->documentoGenerado;
            $listo = $doc && $doc->estado === DocumentoGeneradoEstado::Generado && $doc->archivo_hash !== null;
            $puedeVer = $listo && Gate::forUser($actor)->allows('view', $cotizacion);
            $puedeDescargar = $listo && Gate::forUser($actor)->allows('download', $cotizacion);
            $puedeReintentar = $doc && $doc->estado === DocumentoGeneradoEstado::Fallido && $doc->archivo_hash === null
                && Gate::forUser($actor)->allows('retry', $cotizacion) && $actor->operaEnSucursal($cotizacion->sucursal_id);

            return [
                'id' => $cotizacion->id,
                'folio' => $cotizacion->folio,
                'antecedente_folio' => $cotizacion->antecedente?->folio,
                'fecha_emision' => $cotizacion->fecha_emision?->toDateString(),
                'sucursal' => $cotizacion->sucursal?->only(['id', 'nombre', 'clave']),
                'producto' => $cotizacion->productoCrediticio?->nombre,
                'producto_version_numero' => $cotizacion->producto_version_numero,
                'monto' => $cotizacion->monto,
                'plazo' => $cotizacion->plazo,
                'periodicidad' => $cotizacion->periodicidad,
                'metodo' => $cotizacion->metodo,
                'condiciones_personalizadas' => $cotizacion->condiciones_personalizadas,
                'fiscalidad_estado' => $cotizacion->fiscalidad_estado,
                'cat_disponible' => $cotizacion->cat_disponible,
                'mostrar_nombre_pdf' => $cotizacion->mostrar_nombre_pdf,
                'nombre_visible_pdf' => $cotizacion->nombre_visible_pdf,
                'persona_id' => $cotizacion->persona_id,
                'cliente_id' => $cotizacion->cliente_id,
                'creador' => $cotizacion->creador?->only(['id', 'name']),
                'documento' => $doc ? [
                    'id' => $doc->id,
                    'estado' => $doc->estado->value,
                    'error_mensaje' => $doc->error_mensaje,
                    'view_url' => $puedeVer ? route('cotizaciones.pdf.view', $cotizacion) : null,
                    'download_url' => $puedeDescargar ? route('cotizaciones.pdf.download', $cotizacion) : null,
                ] : null,
                'puede_reintentar' => $puedeReintentar,
            ];
        });

        return [
            'cotizaciones' => $paginator,
            'filters' => [...$filters, ...$scope],
            'sucursales' => $this->consulta->opciones(),
            'contextoCliente' => $clienteContexto ? ['id' => $clienteContexto->id, 'persona_id' => $clienteContexto->persona_id, 'nombre' => $clienteContexto->denominacion()] : null,
            'contextoPersona' => $personaContexto ? ['id' => $personaContexto->id, 'nombre' => $personaContexto->nombre, 'tipo_persona' => $personaContexto->tipo_persona] : null,
            'puedeCrear' => Gate::forUser($actor)->allows('create', Cotizacion::class),
        ];
    }
}
