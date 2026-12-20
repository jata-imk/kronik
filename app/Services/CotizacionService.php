<?php

namespace App\Services;

use App\Enums\ActivityEvent;
use App\Enums\DocumentoGeneradoEstado;
use App\Enums\DocumentoPlantillaTipo;
use App\Enums\DocumentoPlantillaVersionEstado;
use App\Enums\MetodoAmortizacion;
use App\Enums\OperacionEmpresa;
use App\Enums\PeriodicidadCredito;
use App\Enums\TipoFolio;
use App\Jobs\GenerarDocumentoPdf;
use App\Models\CapturaComercial;
use App\Models\Cliente;
use App\Models\Cotizacion;
use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantillaVersion;
use App\Models\EmpresaConfiguracion;
use App\Models\Persona;
use App\Models\ProductoVersion;
use App\Models\Sucursal;
use App\Models\User;
use App\Services\Credito\CalendarioCrediticioService;
use App\Services\Credito\CapacidadesProducto;
use App\Services\Credito\CondicionesSimulacion;
use App\Services\Credito\ImpuestoConceptoService;
use App\Services\Credito\ResolverComisionesCreditoSimple;
use App\Services\Credito\SimuladorCreditoSimple;
use App\Services\Documentos\CompiladorPlantillaDocumento;
use App\Services\Documentos\DocumentoRecursoService;
use App\Support\Decimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CotizacionService
{
    public function __construct(
        private readonly FechaEmpresa $fecha,
        private readonly SimuladorCreditoSimple $simulador,
        private readonly ResolverComisionesCreditoSimple $resolverComisiones,
        private readonly ImpuestoConceptoService $impuestos,
        private readonly FolioService $folios,
        private readonly ActivityLogService $actividad,
        private readonly CompiladorPlantillaDocumento $compilador,
        private readonly DocumentoRecursoService $recursos,
    ) {}

    /** @return array<string, mixed> */
    public function simular(array $data, User $actor): array
    {
        Gate::forUser($actor)->authorize('create', Cotizacion::class);
        $version = $this->productoDisponible((int) $data['producto_version_id'], bloquear: false);
        $calculo = $this->calcularEscenario($version, $data);

        $resultado = $calculo['resultado'];
        if (! $actor->can(CalendarioCrediticioService::CONSULTAR)) {
            unset($resultado['calendario_crediticio']);
        }

        return [
            ...$resultado,
            'condiciones' => $calculo['condiciones'],
            'condiciones_personalizadas' => $calculo['personalizada'],
            'fiscalidad_estado' => $calculo['fiscalidad_estado'],
            'fiscalidad_completa' => $calculo['fiscalidad_completa'],
            'cat_disponible' => $calculo['cat_disponible'],
            'cat_visible' => $calculo['cat_visible'],
            'cat_etiqueta' => $calculo['cat_etiqueta'],
            'cat_leyenda_visible' => $calculo['cat_leyenda'],
        ];
    }

    public function emitir(array $data, User $actor, ?\App\Models\Oferta $oferta = null): Cotizacion
    {
        if ($oferta) {
            Gate::forUser($actor)->authorize('issue cotizaciones');
            $p = $oferta->propuesta;
            $data = ['incluir_impuestos' => true, 'clave_creacion' => (string) Str::uuid(), 'contexto' => [$actor->current_team_id, $p->sucursal_id], 'mostrar_nombre_pdf' => $data['mostrar_nombre_pdf'] ?? true] + $p->snapshot['entrada'];
        } else {
            Gate::forUser($actor)->authorize('create', Cotizacion::class);
        }
        if (isset($data['contexto'])) {
            $actual = [(int) $actor->current_team_id, (int) $actor->current_sucursal_id];
            if (array_map('intval', array_values($data['contexto'])) !== $actual) {
                $this->error('contexto', 'Cambió el equipo o la sucursal. Actualiza la página antes de emitir la cotización.');
            }
        }

        $creacionHash = $this->hashCreacion($data);

        try {
            return DB::transaction(function () use ($data, $actor, $creacionHash, $oferta): Cotizacion {
                $empresaSvc = app(EmpresaOperacionService::class);
                $empresaSvc->exigir(OperacionEmpresa::Documentar, $actor);
                $empresaSvc->exigirDatosDocumentales();

                $actual = User::query()->lockForUpdate()->findOrFail($actor->id);
                $oficina = $actual->current_sucursal_id;
                if ((int) $actual->current_team_id !== (int) $actor->current_team_id
                    || ! $oficina
                    || ! $actual->operaEnSucursal($oficina)
                    || (! $actual->is_super_admin && ! $actual->belongsToSucursal($actual->currentSucursal))) {
                    $this->error('sucursal', 'Selecciona una sucursal activa autorizada antes de emitir la cotización.');
                }

                // Lock the branch before opening consistent read snapshots on other tables (MariaDB HY000/1020).
                $sucursal = Sucursal::query()->lockForUpdate()->findOrFail($oficina);
                if (! $sucursal->activa) {
                    $this->error('sucursal', 'La sucursal activa no se encuentra habilitada para emitir cotizaciones.');
                }

                $existente = Cotizacion::query()
                    ->where('creada_por', $actor->id)
                    ->where('clave_creacion', $data['clave_creacion'])
                    ->first();
                if ($existente) {
                    return $this->validarIdempotencia($existente, $oficina, $creacionHash);
                }

                $antecedente = null;
                if (! empty($data['antecedente_id'])) {
                    $antecedente = Cotizacion::query()->findOrFail((int) $data['antecedente_id']);
                    Gate::forUser($actor)->authorize('view', $antecedente);
                }

                $destinatario = $this->resolverDestinatario($data, $actor, $oficina);
                $version = $this->productoDisponible((int) $data['producto_version_id'], bloquear: true);
                $plantillaVersion = ! empty($data['documento_plantilla_version_id'])
                    ? $this->plantillaDisponible((int) $data['documento_plantilla_version_id'])
                    : null;

                $calculo = $this->calcularEscenario($version, $data, $oferta?->propuesta->snapshot['resultado']['calendario_crediticio'] ?? null);
                if ($oferta) {
                    $p = $oferta->propuesta;
                    if ($destinatario['persona_id'] != $p->persona_id || $calculo['resultado'] !== $p->snapshot['resultado']) {
                        $this->error('oferta', 'Cambió el destinatario o el cálculo. Prepara otra propuesta.');
                    }
                }
                $hoy = $this->fecha->hoy();
                $fechaEmision = $hoy->toDateString();
                $folio = $this->folios->siguiente($oferta ? TipoFolio::Oferta : TipoFolio::Cotizacion, $sucursal);

                $empresa = EmpresaConfiguracion::query()->where('singleton_key', 'default')->firstOrFail();
                $empresaSnapshot = [
                    'razon_social' => $empresa->razon_social,
                    'nombre_comercial' => $empresa->nombre_comercial,
                    'rfc' => $empresa->rfc,
                    'telefono' => $empresa->telefono,
                    'email' => $empresa->email,
                    'sitio_web' => $empresa->sitio_web,
                    'moneda' => $empresa->moneda ?: 'MXN',
                ];
                $sucursalSnapshot = [
                    'id' => $sucursal->id,
                    'clave' => $sucursal->clave,
                    'nombre' => $sucursal->nombre,
                    'telefono' => $sucursal->telefono,
                ];

                $plantillaSnapshot = $plantillaVersion
                    ? $this->congelarPlantilla($plantillaVersion, $empresaSnapshot, $sucursalSnapshot, $folio, $hoy, $destinatario)
                    : null;

                $entradas = [
                    'monto' => Decimal::round((string) $data['monto']),
                    'periodicidad' => $data['periodicidad'],
                    'plazo' => (int) $data['plazo'],
                    'metodo' => $data['metodo'],
                    'fecha' => $data['fecha'],
                    'comisiones_opcionales' => array_values(array_map('intval', $data['comisiones_opcionales'] ?? [])),
                    'incluir_impuestos' => (bool) ($data['incluir_impuestos'] ?? false),
                    'condiciones_personalizadas' => $data['condiciones_personalizadas'] ?? null,
                ];

                $condicionesHash = hash('sha256', json_encode([
                    'version_id' => $version->id,
                    'entradas' => $entradas,
                    'condiciones' => $calculo['condiciones'],
                ], JSON_THROW_ON_ERROR));

                $escenarioSnapshot = [
                    'formato' => 1,
                    'folio' => $folio,
                    'antecedente_id' => $antecedente?->id,
                    'antecedente_folio' => $antecedente?->folio,
                    'fecha_emision' => $fechaEmision,
                    'zona_horaria' => $this->fecha->zonaHoraria(),
                    'entorno_prueba' => ! app()->isProduction(),
                    'empresa' => $empresaSnapshot,
                    'sucursal' => $sucursalSnapshot,
                    'destinatario' => $destinatario['snapshot'],
                    'producto' => [
                        'producto_id' => $version->producto_crediticio_id,
                        'producto_clave' => $version->producto?->clave,
                        'producto_nombre' => $version->producto?->nombre,
                        'version_id' => $version->id,
                        'version_numero' => $version->numero,
                        'version_estado' => $version->estado->value,
                        'snapshot_hash' => $version->snapshot_hash,
                        'moneda' => $version->moneda ?: 'MXN',
                        'dias_gracia_mora' => $version->dias_gracia_mora,
                        'cat_aplica' => (bool) $version->cat_aplica,
                        'cat_no_aplica_motivo' => $version->cat_no_aplica_motivo,
                        'reglas' => CapacidadesProducto::condiciones($version)['reglas'] ?? [],
                        'fiscalidad' => $version->fiscalidad,
                        'fotografia_base' => $version->snapshot,
                    ],
                    'entradas' => $entradas,
                    'condiciones' => $calculo['condiciones'],
                    'condiciones_personalizadas' => $calculo['personalizada'],
                    'condiciones_hash' => $condicionesHash,
                    'fiscalidad_estado' => $calculo['fiscalidad_estado'],
                    'cat_disponible' => $calculo['cat_disponible'],
                    'cat_visible' => $calculo['cat_visible'],
                    'cat_etiqueta' => $calculo['cat_etiqueta'],
                    'cat_leyenda' => $calculo['cat_leyenda'],
                    'resultado' => $calculo['resultado'],
                    'plantilla' => $plantillaSnapshot,
                ];

                if ($oferta) {
                    $escenarioSnapshot['oferta'] = ['id' => $oferta->id, 'propuesta_id' => $p->id, 'huella' => $p->snapshot_hash, 'politica_id' => $p->politica_id, 'politica_hash' => $p->snapshot['politica_hash'], 'vence' => $hoy->addDays($p->snapshot['vista']['oferta_dias'] - 1)->toDateString(), 'reserva_dias' => $p->snapshot['vista']['reserva_dias'], 'excede' => app(OfertaService::class)->excede($p)];
                }
                $escenarioHash = hash('sha256', json_encode($escenarioSnapshot, JSON_THROW_ON_ERROR));

                $cotizacion = Cotizacion::create([
                    'folio' => $folio,
                    'antecedente_id' => $antecedente?->id,
                    'sucursal_id' => $oficina,
                    'team_id' => $actor->current_team_id,
                    'persona_id' => $destinatario['persona_id'],
                    'cliente_id' => $destinatario['cliente_id'],
                    'captura_comercial_id' => $destinatario['captura_comercial_id'],
                    'mostrar_nombre_pdf' => $destinatario['snapshot']['mostrar_nombre_pdf'],
                    'nombre_visible_pdf' => $destinatario['snapshot']['nombre_visible_pdf'],
                    'atendio_visible_pdf' => $destinatario['snapshot']['atendio_visible_pdf'],
                    'producto_crediticio_id' => $version->producto_crediticio_id,
                    'producto_version_id' => $version->id,
                    'producto_version_numero' => $version->numero,
                    'producto_snapshot_hash' => $version->snapshot_hash,
                    'documento_plantilla_version_id' => $plantillaVersion?->id,
                    'plantilla_contenido_hash' => $plantillaVersion?->contenido_hash,
                    'condiciones_personalizadas' => $calculo['personalizada'],
                    'incluir_impuestos' => (bool) ($data['incluir_impuestos'] ?? false),
                    'fiscalidad_estado' => $calculo['fiscalidad_estado'],
                    'cat_disponible' => $calculo['cat_disponible'],
                    'monto' => Decimal::round((string) $data['monto']),
                    'plazo' => (int) $data['plazo'],
                    'periodicidad' => $data['periodicidad'],
                    'metodo' => $data['metodo'],
                    'fecha_emision' => $fechaEmision,
                    'fecha_disposicion_estimada' => $data['fecha'],
                    'escenario_snapshot' => $escenarioSnapshot,
                    'condiciones_hash' => $condicionesHash,
                    'escenario_hash' => $escenarioHash,
                    'clave_creacion' => $data['clave_creacion'],
                    'creacion_hash' => $creacionHash,
                    'creada_por' => $actor->id,
                ]);

                $documento = new DocumentoGenerado([
                    'documento_plantilla_version_id' => $plantillaVersion?->id,
                    'cliente_id' => null,
                    'estado' => DocumentoGeneradoEstado::Pendiente,
                    'idempotency_key' => (string) Str::uuid(),
                    'datos_utilizados' => [],
                    'metadatos_variables' => [],
                    'solicitado_en' => now(),
                    'creado_por' => $actor->id,
                    'team_id' => $actor->current_team_id,
                    'sucursal_id' => $oficina,
                ]);
                $documento->documentable()->associate($cotizacion);
                $documento->save();

                $cotizacion->documento_generado_id = $documento->id;
                $cotizacion->save();

                if (! $this->actividad->log(
                    ($evento = $oferta ? ActivityEvent::OfferIssued : ActivityEvent::QuoteIssued),
                    $evento->label(),
                    $cotizacion,
                    [
                        'related' => ['type' => 'documento_generado', 'id' => $documento->id],
                        'state' => DocumentoGeneradoEstado::Pendiente->value,
                        'product' => (string) $version->id,
                        'result' => 'issued',
                    ],
                    $actor,
                    teamId: $actor->current_team_id,
                    sucursalId: $oficina,
                    inheritActorContext: false,
                )) {
                    $this->error('cotizacion', 'No fue posible registrar la auditoría de la cotización.');
                }

                GenerarDocumentoPdf::dispatch($documento->id)->afterCommit();

                return $cotizacion;
            }, attempts: 15);
        } catch (UniqueConstraintViolationException $exception) {
            $existente = Cotizacion::query()
                ->where('creada_por', $actor->id)
                ->where('clave_creacion', $data['clave_creacion'])
                ->first();
            if ($existente) {
                return $this->validarIdempotencia($existente, (int) $actor->current_sucursal_id, $creacionHash);
            }
            throw $exception;
        }
    }

    public function reintentar(Cotizacion $cotizacion, User $actor): Cotizacion
    {
        Gate::forUser($actor)->authorize('retry', $cotizacion);
        if (! $actor->operaEnSucursal($cotizacion->sucursal_id)) {
            $this->error('sucursal', 'Selecciona la sucursal activa emisora de la cotización para reintentar su PDF.');
        }

        return DB::transaction(function () use ($cotizacion, $actor): Cotizacion {
            $empresaSvc = app(EmpresaOperacionService::class);
            $empresaSvc->exigir(OperacionEmpresa::Documentar, $actor, $cotizacion);
            $empresaSvc->exigirDatosDocumentales();

            $cotizacion = Cotizacion::query()->lockForUpdate()->findOrFail($cotizacion->id);
            Gate::forUser($actor)->authorize('retry', $cotizacion);
            if (! $actor->operaEnSucursal($cotizacion->sucursal_id)) {
                $this->error('sucursal', 'Selecciona la sucursal activa emisora de la cotización para reintentar su PDF.');
            }

            $documento = $cotizacion->documentoGenerado()->lockForUpdate()->firstOrFail();
            if ($documento->estado !== DocumentoGeneradoEstado::Fallido || $documento->archivo_hash !== null) {
                $this->error('cotizacion', 'Solo puedes reintentar una generación fallida que todavía no produjo un PDF original.');
            }
            $snapshot = $cotizacion->escenario_snapshot;
            if (! is_array($snapshot) || ! hash_equals($cotizacion->escenario_hash, hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)))) {
                $this->error('cotizacion', 'La evidencia conservada de la cotización no coincide con su huella.');
            }

            $documento->update([
                'estado' => DocumentoGeneradoEstado::Pendiente,
                'error_codigo' => null,
                'error_mensaje' => null,
            ]);

            if (! $this->actividad->log(
                ActivityEvent::QuotePdfRetried,
                ActivityEvent::QuotePdfRetried->label(),
                $cotizacion,
                [
                    'related' => ['type' => 'documento_generado', 'id' => $documento->id],
                    'state' => DocumentoGeneradoEstado::Pendiente->value,
                    'result' => 'retried',
                ],
                $actor,
                teamId: $actor->current_team_id,
                sucursalId: $cotizacion->sucursal_id,
                inheritActorContext: false,
            )) {
                $this->error('cotizacion', 'No fue posible registrar la auditoría del reintento.');
            }

            GenerarDocumentoPdf::dispatch($documento->id)->afterCommit();

            return $cotizacion;
        }, attempts: 5);
    }

    /** @return array<string, mixed> */
    public function presentarDetalle(Cotizacion $cotizacion, User $actor): array
    {
        $cotizacion->loadMissing([
            'documentoGenerado',
            'antecedente:id,folio,fecha_emision,sucursal_id,creada_por',
            'derivadas:id,antecedente_id,folio,fecha_emision,sucursal_id,creada_por',
            'sucursal:id,nombre,clave',
            'creador:id,name',
        ]);
        $snapshot = $cotizacion->escenario_snapshot;
        $doc = $cotizacion->documentoGenerado;
        $listo = $doc && $doc->estado === DocumentoGeneradoEstado::Generado && $doc->archivo_hash !== null;
        $puedeVer = $listo && Gate::forUser($actor)->allows('view', $cotizacion);
        $puedeDescargar = $listo && Gate::forUser($actor)->allows('download', $cotizacion);
        $puedeReintentar = $doc && $doc->estado === DocumentoGeneradoEstado::Fallido && $doc->archivo_hash === null
            && Gate::forUser($actor)->allows('retry', $cotizacion) && $actor->operaEnSucursal($cotizacion->sucursal_id);

        $antecedenteData = null;
        if ($cotizacion->antecedente) {
            $antecedenteAutorizado = Gate::forUser($actor)->allows('view', $cotizacion->antecedente);
            $antecedenteData = [
                'id' => $antecedenteAutorizado ? $cotizacion->antecedente->id : null,
                'folio' => $cotizacion->antecedente->folio,
                'fecha_emision' => $antecedenteAutorizado ? $cotizacion->antecedente->fecha_emision?->toDateString() : null,
                'autorizado' => $antecedenteAutorizado,
            ];
        }

        $derivadasAutorizadas = $cotizacion->derivadas
            ->filter(fn (Cotizacion $derivada): bool => Gate::forUser($actor)->allows('view', $derivada))
            ->map(fn (Cotizacion $d): array => [
                'id' => $d->id,
                'folio' => $d->folio,
                'fecha_emision' => $d->fecha_emision?->toDateString(),
            ])
            ->values()
            ->all();

        return [
            'id' => $cotizacion->id,
            'folio' => $cotizacion->folio, 'oferta' => $snapshot['oferta'] ?? null,
            'fecha_emision' => $cotizacion->fecha_emision?->toDateString(),
            'fecha_disposicion_estimada' => $cotizacion->fecha_disposicion_estimada?->toDateString(),
            'created_at' => $cotizacion->created_at?->toIso8601String(),
            'sucursal' => $snapshot['sucursal'] ?? $cotizacion->sucursal?->only(['id', 'nombre', 'clave']),
            'empresa' => $snapshot['empresa'] ?? [],
            'destinatario' => $snapshot['destinatario'] ?? [],
            'persona_id' => $cotizacion->persona_id,
            'cliente_id' => $cotizacion->cliente_id,
            'captura_comercial_id' => $cotizacion->captura_comercial_id,
            'antecedente' => $antecedenteData,
            'derivadas' => $derivadasAutorizadas,
            'producto' => Arr::except($snapshot['producto'] ?? [], ['fotografia_base']),
            'entradas' => $snapshot['entradas'] ?? [],
            'condiciones' => $snapshot['condiciones'] ?? [],
            'condiciones_personalizadas' => $cotizacion->condiciones_personalizadas,
            'incluir_impuestos' => $cotizacion->incluir_impuestos,
            'fiscalidad_estado' => $cotizacion->fiscalidad_estado,
            'cat_disponible' => $cotizacion->cat_disponible,
            'cat_visible' => $snapshot['cat_visible'] ?? null,
            'cat_etiqueta' => $snapshot['cat_etiqueta'] ?? null,
            'cat_leyenda' => $snapshot['cat_leyenda'] ?? null,
            'resultado' => $snapshot['resultado'] ?? [],
            'plantilla' => isset($snapshot['plantilla']) && is_array($snapshot['plantilla']) ? Arr::only($snapshot['plantilla'], ['plantilla_id', 'plantilla_nombre', 'version_id', 'numero', 'contenido_hash']) : null,
            'entorno_prueba' => (bool) ($snapshot['entorno_prueba'] ?? false),
            'huellas' => [
                'condiciones_hash' => $cotizacion->condiciones_hash,
                'escenario_hash' => $cotizacion->escenario_hash,
                'producto_snapshot_hash' => $cotizacion->producto_snapshot_hash,
                'plantilla_contenido_hash' => $cotizacion->plantilla_contenido_hash,
                'archivo_hash' => $doc?->archivo_hash,
            ],
            'documento' => $doc ? [
                'id' => $doc->id,
                'estado' => $doc->estado->value,
                'nombre_archivo' => $doc->nombre_archivo,
                'tamano_bytes' => $doc->tamano_bytes,
                'solicitado_en' => $doc->solicitado_en?->toIso8601String(),
                'generado_en' => $doc->generado_en?->toIso8601String(),
                'error_mensaje' => $doc->error_mensaje,
                'view_url' => $puedeVer ? route('cotizaciones.pdf.view', $cotizacion) : null,
                'download_url' => $puedeDescargar ? route('cotizaciones.pdf.download', $cotizacion) : null,
            ] : null,
            'creador' => $cotizacion->creador?->only(['id', 'name']),
            'capacidades' => [
                'puede_ver_pdf' => $puedeVer,
                'puede_descargar_pdf' => $puedeDescargar,
                'puede_reintentar' => $puedeReintentar,
                'puede_crear_derivada' => Gate::forUser($actor)->allows('create', Cotizacion::class),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function calcularEscenario(ProductoVersion $version, array $data, ?array $calendario = null): array
    {
        $opcionales = array_values(array_map('intval', $data['comisiones_opcionales'] ?? []));
        $incluirImpuestos = (bool) ($data['incluir_impuestos'] ?? false);
        $personalizadas = $data['condiciones_personalizadas'] ?? null;

        $comparacion = CondicionesSimulacion::resolver(
            $version,
            $personalizadas ?? ['version_id' => $version->id],
            $opcionales,
        )->comparacion;

        $personalizada = false;
        foreach ($comparacion['tasas'] as $tasa) {
            if (Decimal::compare((string) $tasa['efectiva'], (string) $tasa['base']) !== 0) {
                $personalizada = true;
            }
        }
        foreach ($comparacion['comisiones'] as $cargo) {
            if (Decimal::compare((string) $cargo['efectiva'], (string) $cargo['base']) !== 0) {
                $personalizada = true;
            }
        }

        $resultado = $this->simulador->simular(
            $version,
            (string) $data['monto'],
            PeriodicidadCredito::from($data['periodicidad']),
            (int) $data['plazo'],
            MetodoAmortizacion::from($data['metodo']),
            CarbonImmutable::parse($data['fecha'], $this->fecha->zonaHoraria())->startOfDay(),
            $opcionales,
            incluirFormula: false,
            incluirImpuestos: $incluirImpuestos,
            personalizadas: $personalizadas,
            permitirCatIndisponible: true, calendarioCongelado: $calendario, reproducir: $calendario !== null,
        );
        unset($resultado['formula_debug']);

        $fiscalidadCompleta = $this->fiscalidadCompleta($version, $opcionales);
        $fiscalidadEstado = $incluirImpuestos
            ? 'proyeccion'
            : ($fiscalidadCompleta ? 'no_calculada' : 'sin_determinar');

        if ($personalizada && array_key_exists('cat_efectivo', $resultado)) {
            $catVisible = $resultado['cat_efectivo'];
            $catDisponible = $catVisible !== null;
            $catEtiqueta = 'CAT efectivo informativo del escenario';
            $catLeyenda = $catDisponible
                ? 'CAT efectivo informativo con las condiciones cotizadas. Incluye únicamente cargos obligatorios del curso normal, sin IVA.'
                : ($resultado['cat_efectivo_indisponible_motivo'] ?? $version->cat_no_aplica_motivo ?? 'CAT no disponible para este producto o escenario.');
        } else {
            $catVisible = $resultado['cat'] ?? null;
            $catDisponible = $catVisible !== null;
            $catEtiqueta = 'CAT base informativo del producto';
            $catLeyenda = $catDisponible
                ? 'CAT base informativo del producto. Incluye únicamente cargos obligatorios del curso normal, sin IVA.'
                : ($resultado['cat_leyenda'] ?? $version->cat_no_aplica_motivo ?? 'CAT no disponible para este producto o escenario.');
        }

        return [
            'resultado' => $resultado,
            'condiciones' => $comparacion,
            'personalizada' => $personalizada,
            'fiscalidad_completa' => $fiscalidadCompleta,
            'fiscalidad_estado' => $fiscalidadEstado,
            'cat_disponible' => $catDisponible,
            'cat_visible' => $catVisible,
            'cat_etiqueta' => $catEtiqueta,
            'cat_leyenda' => $catLeyenda,
        ];
    }

    private function fiscalidadCompleta(ProductoVersion $version, array $opcionales): bool
    {
        if (! in_array($version->fiscalidad['uso'] ?? null, ['prueba', 'institucional'], true)) {
            return false;
        }
        try {
            $this->impuestos->calcular($version->fiscalidad['ordinario'] ?? null, '0', 'Interés ordinario');
            $aplicadas = $this->resolverComisiones->resolver($version, $opcionales)['aplicadas'];
            foreach ($aplicadas as $cargo) {
                $this->impuestos->calcular($cargo->fiscalidad, '0', $cargo->concepto?->nombre ?? 'Comisión');
            }
        } catch (ValidationException) {
            return false;
        }

        return true;
    }

    public function productoDisponible(int $versionId, bool $bloquear): ProductoVersion
    {
        $query = ProductoVersion::disponiblesParaOriginacion($this->fecha->hoy())
            ->whereHas('producto', fn ($q) => $q->where('activo', true))
            ->with(['producto', 'periodicidades', 'reglas', 'comisiones.concepto']);
        if ($bloquear) {
            $query->lockForUpdate();
        }
        $version = $query->find($versionId);
        if (! $version) {
            $this->error('producto_version_id', 'Selecciona una versión de producto activa y vigente para cotizar.');
        }
        if (CapacidadesProducto::paraVersion($version)['problemas'] !== []) {
            $this->error('producto_version_id', 'La versión de producto seleccionada contiene condiciones no compatibles para simulación.');
        }

        return $version;
    }

    private function plantillaDisponible(int $versionId): DocumentoPlantillaVersion
    {
        $version = DocumentoPlantillaVersion::query()
            ->with('plantilla')
            ->lockForUpdate()
            ->find($versionId);
        if (! $version || ! $version->plantilla || ! $version->plantilla->activa
            || $version->estado !== DocumentoPlantillaVersionEstado::Activa
            || $version->plantilla->tipo !== DocumentoPlantillaTipo::Cotizacion) {
            $this->error('documento_plantilla_version_id', 'Selecciona una versión activa de una plantilla de tipo Cotización.');
        }

        return $version;
    }

    public function puedeAccederCaptura(User $actor, CapturaComercial $captura): bool
    {
        if (! $actor->is_super_admin && ! $actor->sucursales()->whereKey($captura->sucursal_id)->exists()) {
            return false;
        }
        if ($actor->can('read clientes')) {
            return true;
        }

        return $actor->can('create', Cliente::class) && (int) $captura->capturista_id === (int) $actor->id;
    }

    public function puedeAccederPersona(User $actor, Persona $persona, ?int $oficina = null): bool
    {
        if ($actor->is_super_admin) {
            return true;
        }

        if ($actor->can('read clientes')) {
            $cliente = Cliente::query()->where('persona_id', $persona->id)->first();
            if ($cliente && Gate::forUser($actor)->allows('view', $cliente)) {
                return true;
            }

            return DB::table('persona_sucursal')
                ->where('persona_id', $persona->id)
                ->when(
                    $oficina !== null,
                    fn ($q) => $q->where('sucursal_id', $oficina),
                    fn ($q) => $q->whereIn('sucursal_id', $actor->sucursales()->select('sucursales.id')),
                )
                ->exists();
        }

        if ($actor->can('create', Cliente::class)) {
            return CapturaComercial::query()
                ->where('persona_id', $persona->id)
                ->where('capturista_id', $actor->id)
                ->where('estado', '!=', 'pendiente')
                ->when(
                    $oficina !== null,
                    fn ($q) => $q->where('sucursal_id', $oficina),
                    fn ($q) => $q->whereIn('sucursal_id', $actor->sucursales()->select('sucursales.id')),
                )
                ->exists();
        }

        return false;
    }

    /** @return array{persona_id: ?int, cliente_id: ?int, captura_comercial_id: ?int, snapshot: array<string, mixed>} */
    public function resolverDestinatario(array $data, User $actor, int $oficina): array
    {
        $fuentes = array_filter([
            'captura_comercial_id' => $data['captura_comercial_id'] ?? null,
            'cliente_id' => $data['cliente_id'] ?? null,
            'persona_id' => $data['persona_id'] ?? null,
        ], fn ($v) => $v !== null);

        if (count($fuentes) > 1) {
            $this->error('persona_id', 'Indica una sola referencia de persona, cliente o captura comercial.');
        }

        $persona = null;
        $cliente = null;
        $captura = null;
        $tipoPersona = null;
        $nombreDefecto = null;
        $atendioDefecto = null;

        if (! empty($data['captura_comercial_id'])) {
            $captura = CapturaComercial::query()->where('sucursal_id', $oficina)->findOrFail((int) $data['captura_comercial_id']);
            abort_unless($this->puedeAccederCaptura($actor, $captura), 403);
            if (! $captura->persona_id || $captura->estado === 'pendiente') {
                $this->error('captura_comercial_id', 'Confirma la identidad de la captura comercial antes de vincularla a una cotización.');
            }
            $vinculada = DB::table('persona_sucursal')
                ->where('persona_id', $captura->persona_id)
                ->where('sucursal_id', $oficina)
                ->whereNotNull('primera_captura_id')
                ->exists();
            abort_unless($vinculada, 403);
            $persona = Persona::query()->findOrFail($captura->persona_id);
            $clienteCandidato = Cliente::query()->where('persona_id', $persona->id)->first();
            $cliente = ($clienteCandidato && Gate::forUser($actor)->allows('view', $clienteCandidato)) ? $clienteCandidato : null;
            $tipoPersona = $persona->tipo_persona ?: $captura->tipo_persona;
            $nombreDefecto = $persona->nombre ?: $captura->nombre;
            $atendioDefecto = $tipoPersona === 'moral' ? $captura->atendio : null;
        } elseif (! empty($data['cliente_id'])) {
            $cliente = Cliente::query()->with('datosFiscales')->findOrFail((int) $data['cliente_id']);
            Gate::forUser($actor)->authorize('view', $cliente);
            $persona = $cliente->persona_id ? Persona::query()->find($cliente->persona_id) : null;
            $tipoPersona = $cliente->esMoral() ? 'moral' : 'fisica';
            $nombreDefecto = $cliente->denominacion();
        } elseif (! empty($data['persona_id'])) {
            $persona = Persona::query()->findOrFail((int) $data['persona_id']);
            abort_unless($this->puedeAccederPersona($actor, $persona, $oficina), 403);
            $clienteCandidato = Cliente::query()->with('datosFiscales')->where('persona_id', $persona->id)->first();
            $cliente = ($clienteCandidato && Gate::forUser($actor)->allows('view', $clienteCandidato)) ? $clienteCandidato : null;
            $tipoPersona = $persona->tipo_persona ?: ($cliente?->esMoral() ? 'moral' : 'fisica');
            $nombreDefecto = $persona->nombre ?: $cliente?->denominacion();
            if ($tipoPersona === 'moral') {
                $atendioDefecto = CapturaComercial::query()
                    ->where('persona_id', $persona->id)
                    ->where('sucursal_id', $oficina)
                    ->when(! $actor->can('read clientes'), fn ($q) => $q->where('capturista_id', $actor->id))
                    ->whereNotNull('atendio')
                    ->latest('id')
                    ->value('atendio');
            }
        }

        $nombreIngresado = isset($data['nombre_visible_pdf']) ? trim((string) $data['nombre_visible_pdf']) : '';
        $nombreVisible = $nombreIngresado !== '' ? $nombreIngresado : ($nombreDefecto !== null ? trim($nombreDefecto) : null);
        if ($nombreVisible === '') {
            $nombreVisible = null;
        }
        $atendioIngresado = isset($data['atendio_visible_pdf']) ? trim((string) $data['atendio_visible_pdf']) : '';
        $atendioVisible = $atendioIngresado !== '' ? $atendioIngresado : ($atendioDefecto !== null ? trim($atendioDefecto) : null);
        if ($atendioVisible === '') {
            $atendioVisible = null;
        }

        $mostrar = array_key_exists('mostrar_nombre_pdf', $data)
            ? (bool) $data['mostrar_nombre_pdf']
            : ($nombreVisible !== null);

        return [
            'persona_id' => $persona?->id,
            'cliente_id' => $cliente?->id,
            'captura_comercial_id' => $captura?->id,
            'snapshot' => [
                'mostrar_nombre_pdf' => $mostrar,
                'nombre_visible_pdf' => $nombreVisible,
                'atendio_visible_pdf' => $atendioVisible,
                'tipo_persona' => $tipoPersona,
                'persona_id' => $persona?->id,
                'cliente_id' => $cliente?->id,
                'captura_comercial_id' => $captura?->id,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function congelarPlantilla(DocumentoPlantillaVersion $version, array $empresa, array $sucursal, string $folio, CarbonImmutable $hoy, array $destinatario): array
    {
        $mostrar = ! empty($destinatario['snapshot']['mostrar_nombre_pdf']);
        $nombrePdf = $mostrar ? (string) ($destinatario['snapshot']['nombre_visible_pdf'] ?? '') : '';

        $valores = [
            'cotizacion.folio' => $folio,
            'cotizacion.fecha_emision' => $hoy->format('d/m/Y'),
            'cotizacion.destinatario' => $nombrePdf,
            'cotizacion.sucursal' => (string) ($sucursal['nombre'] ?? ''),
            'documento.fecha_generacion' => $hoy->format('d/m/Y'),
            'empresa.razon_social' => (string) ($empresa['razon_social'] ?? ''),
            'empresa.nombre_comercial' => (string) ($empresa['nombre_comercial'] ?? ''),
            'empresa.rfc' => mb_strtoupper((string) ($empresa['rfc'] ?? '')),
            'empresa.telefono' => (string) ($empresa['telefono'] ?? ''),
            'empresa.email' => mb_strtolower((string) ($empresa['email'] ?? '')),
        ];

        $encabezado = $this->recursos->embed($this->compilador->render($version->encabezado_html ?? '', $valores));
        $contenido = $this->recursos->embed($this->compilador->render($version->contenido_html ?? '', $valores));
        $pie = $this->recursos->embed($this->compilador->render($version->pie_html ?? '', $valores));

        return [
            'plantilla_id' => $version->documento_plantilla_id,
            'plantilla_nombre' => $version->plantilla?->nombre,
            'version_id' => $version->id,
            'numero' => $version->numero,
            'contenido_hash' => $version->contenido_hash,
            'presentacion' => $version->presentacion ?? ['formato' => 2, 'marca_agua' => ''],
            'encabezado_embebido_html' => $encabezado,
            'contenido_embebido_html' => $contenido,
            'pie_embebido_html' => $pie,
        ];
    }

    private function hashCreacion(array $data): string
    {
        $opcionales = array_values(array_map('intval', $data['comisiones_opcionales'] ?? []));
        sort($opcionales);
        $personalizadas = $data['condiciones_personalizadas'] ?? null;
        if (is_array($personalizadas) && isset($personalizadas['comisiones']) && is_array($personalizadas['comisiones'])) {
            $com = $personalizadas['comisiones'];
            usort($com, fn ($a, $b) => ((int) ($a['id'] ?? 0)) <=> ((int) ($b['id'] ?? 0)));
            $personalizadas['comisiones'] = array_values($com);
        }

        $canonico = [
            'antecedente_id' => isset($data['antecedente_id']) ? (int) $data['antecedente_id'] : null,
            'persona_id' => isset($data['persona_id']) ? (int) $data['persona_id'] : null,
            'cliente_id' => isset($data['cliente_id']) ? (int) $data['cliente_id'] : null,
            'captura_comercial_id' => isset($data['captura_comercial_id']) ? (int) $data['captura_comercial_id'] : null,
            'mostrar_nombre_pdf' => array_key_exists('mostrar_nombre_pdf', $data) ? (bool) $data['mostrar_nombre_pdf'] : null,
            'nombre_visible_pdf' => isset($data['nombre_visible_pdf']) ? trim((string) $data['nombre_visible_pdf']) : null,
            'atendio_visible_pdf' => isset($data['atendio_visible_pdf']) ? trim((string) $data['atendio_visible_pdf']) : null,
            'producto_version_id' => (int) $data['producto_version_id'],
            'documento_plantilla_version_id' => isset($data['documento_plantilla_version_id']) ? (int) $data['documento_plantilla_version_id'] : null,
            'monto' => Decimal::round((string) $data['monto']),
            'periodicidad' => $data['periodicidad'],
            'plazo' => (int) $data['plazo'],
            'metodo' => $data['metodo'],
            'fecha' => $data['fecha'],
            'comisiones_opcionales' => $opcionales,
            'incluir_impuestos' => (bool) ($data['incluir_impuestos'] ?? false),
            'condiciones_personalizadas' => $personalizadas,
        ];

        return hash('sha256', json_encode($canonico, JSON_THROW_ON_ERROR));
    }

    private function validarIdempotencia(Cotizacion $existente, int $oficina, string $creacionHash): Cotizacion
    {
        if ((int) $existente->sucursal_id !== $oficina || ! hash_equals($existente->creacion_hash, $creacionHash)) {
            $this->error('clave_creacion', 'Esta clave de emisión ya fue utilizada con otros datos o en otra sucursal.');
        }

        return $existente;
    }

    private function error(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
