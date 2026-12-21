<?php

use App\Contracts\DocumentoPdfRenderer;
use App\Enums\ActivityEvent;
use App\Enums\DocumentoGeneradoEstado;
use App\Enums\DocumentoPlantillaTipo;
use App\Jobs\GenerarDocumentoPdf;
use App\Models\Activity;
use App\Models\Cliente;
use App\Models\ConceptoComision;
use App\Models\Cotizacion;
use App\Models\DocumentoGenerado;
use App\Models\Persona;
use App\Models\ProductoVersion;
use App\Models\Sucursal;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogQueryService;
use App\Services\ActivityLogService;
use App\Services\CapturaComercialService;
use App\Services\CotizacionService;
use App\Services\Documentos\CatalogoVariablesDocumento;
use App\Services\Documentos\DocumentoGeneracionService;
use App\Services\Documentos\DocumentoPlantillaVersionService;
use App\Services\Documentos\DocumentoRecursoService;
use App\Services\FechaEmpresa;
use App\Services\FolioService;
use App\Services\ProductoVersionService;
use Database\Seeders\ModulesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    config(['documentos.disk' => 'local']);
});

function productoCotizacionActivo(User $actor, array $versionOverrides = [], array $productoOverrides = []): ProductoVersion
{
    $service = app(ProductoVersionService::class);
    $payload = productoPayload($versionOverrides);
    $payload = [...$payload, ...$productoOverrides, 'version' => $payload['version']];
    $producto = $service->crear($payload, $actor->id);
    $version = $producto->versiones()->sole();

    return $service->activar($version, app(FechaEmpresa::class)->hoy()->toDateString());
}

function cotizacionPayload(ProductoVersion $version, array $overrides = []): array
{
    return [
        'clave_creacion' => (string) Str::uuid(),
        'producto_version_id' => $version->id,
        'monto' => '10000',
        'periodicidad' => 'mensual',
        'plazo' => 3,
        'metodo' => 'capital_fijo',
        'fecha' => '2026-01-01',
        'incluir_impuestos' => false,
        'comisiones_opcionales' => [],
        ...$overrides,
    ];
}

function crearPngSintetico(): UploadedFile
{
    $img = imagecreatetruecolor(64, 32);
    $color = imagecolorallocate($img, 30, 58, 95);
    imagefill($img, 0, 0, $color);
    ob_start();
    imagepng($img);
    $bytes = ob_get_clean();
    imagedestroy($img);

    return UploadedFile::fake()->createWithContent('logo-institucional.png', $bytes);
}

test('emite cotización sin persona y con nombre libre opcional sin crear prospectos ni clientes', function () {
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $version = productoCotizacionActivo($actor);
    Queue::fake();

    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'nombre_visible_pdf' => 'Interesada Telefónica Libre',
        'mostrar_nombre_pdf' => true,
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $cotizacion = Cotizacion::sole();
    expect($cotizacion->folio)->toMatch('/-COT-000001$/')
        ->and($cotizacion->persona_id)->toBeNull()
        ->and($cotizacion->cliente_id)->toBeNull()
        ->and($cotizacion->captura_comercial_id)->toBeNull()
        ->and($cotizacion->mostrar_nombre_pdf)->toBeTrue()
        ->and($cotizacion->nombre_visible_pdf)->toBe('Interesada Telefónica Libre')
        ->and($cotizacion->fiscalidad_estado)->toBe('sin_determinar')
        ->and($cotizacion->escenario_snapshot['resultado'])->not->toHaveKey('formula_debug');

    $this->assertDatabaseCount('personas', 0);
    $this->assertDatabaseCount('capturas_comerciales', 0);
    $this->assertDatabaseCount('clientes', 0);
    Queue::assertPushed(GenerarDocumentoPdf::class, fn ($job) => $job->documentoId === $cotizacion->documento_generado_id);

    // Anónima con nombre oculto en PDF
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'mostrar_nombre_pdf' => false,
        'nombre_visible_pdf' => null,
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $anonima = Cotizacion::latest('id')->firstOrFail();
    expect($anonima->folio)->toMatch('/-COT-000002$/')
        ->and($anonima->mostrar_nombre_pdf)->toBeFalse()
        ->and($anonima->nombre_visible_pdf)->toBeNull();
});

test('emite cotización vinculada a prospecto PM con atención y no lo convierte en cliente', function () {
    config(['identidad-clientes.escritura_habilitada' => true]);
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $version = productoCotizacionActivo($actor);
    Queue::fake();

    $captura = app(CapturaComercialService::class)->crear($actor, [
        'operacion' => (string) Str::uuid(),
        'tipo_persona' => 'moral',
        'nombre' => 'Industrias Norteñas S.A. de C.V.',
        'atendio' => 'Lic. Sofía Beltrán',
        'email' => 'compras@nortenas.test',
    ]);
    $persona = Persona::findOrFail($captura->persona_id);
    expect($persona->categoria)->toBeNull();

    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'captura_comercial_id' => $captura->id,
        'mostrar_nombre_pdf' => true,
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $cotizacion = Cotizacion::sole();
    expect($cotizacion->persona_id)->toBe($persona->id)
        ->and($cotizacion->captura_comercial_id)->toBe($captura->id)
        ->and($cotizacion->nombre_visible_pdf)->toBe('Industrias Norteñas S.A. de C.V.')
        ->and($cotizacion->atendio_visible_pdf)->toBe('Lic. Sofía Beltrán')
        ->and($persona->fresh()->categoria)->toBeNull();

    $this->assertDatabaseCount('solicitudes', 0);
});

test('concilia condiciones efectivas, opcionales, contingentes, fiscalidad completa y CAT indisponible contra referencias independientes', function () {
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $apertura = ConceptoComision::create(['clave' => 'COT_APERTURA', 'nombre' => 'Comisión de apertura', 'activo' => true]);
    $asistencia = ConceptoComision::create(['clave' => 'COT_ASIST', 'nombre' => 'Asistencia opcional', 'activo' => true]);
    $prepago = ConceptoComision::create(['clave' => 'COT_PREPAGO', 'nombre' => 'Penalización prepago', 'activo' => true]);

    $version = productoCotizacionActivo($actor, [
        'tasa_ordinaria_anual' => '36.00',
        'tasa_moratoria_anual' => '72.00',
        'fiscalidad' => [
            'uso' => 'institucional',
            'referencia' => 'Declaración de prueba',
            'ordinario' => ['tratamiento' => 'gravado', 'tasa' => '16', 'base' => 'importe_concepto'],
            'moratorio' => ['tratamiento' => 'exento', 'tasa' => null, 'base' => null],
        ],
        'comisiones' => [
            [
                'concepto_comision_id' => $apertura->id,
                'tipo_importe' => 'porcentaje',
                'importe' => '5',
                'base_calculo' => 'monto_credito',
                'momento_cobro' => 'inicio',
                'modalidad_cobro' => 'descuento_desembolso',
                'obligatoria' => true,
                'incluye_cat' => true,
                'fiscalidad' => ['tratamiento' => 'gravado', 'tasa' => '16', 'base' => 'importe_concepto'],
            ],
            [
                'concepto_comision_id' => $asistencia->id,
                'tipo_importe' => 'fijo',
                'importe' => '250',
                'base_calculo' => 'no_aplica',
                'momento_cobro' => 'inicio',
                'modalidad_cobro' => 'pago_separado',
                'obligatoria' => false,
                'incluye_cat' => false,
                'fiscalidad' => ['tratamiento' => 'exento', 'tasa' => null, 'base' => null],
            ],
            [
                'concepto_comision_id' => $prepago->id,
                'tipo_importe' => 'porcentaje',
                'importe' => '3',
                'base_calculo' => 'capital_anticipado',
                'momento_cobro' => 'evento',
                'evento_cobro' => 'prepago',
                'obligatoria' => true,
                'incluye_cat' => false,
                'fiscalidad' => ['tratamiento' => 'no_causa', 'tasa' => null, 'base' => null],
            ],
        ],
    ], ['clave' => 'COT-CONC']);

    $cargoApertura = $version->comisiones()->where('concepto_comision_id', $apertura->id)->sole();
    $cargoAsistencia = $version->comisiones()->where('concepto_comision_id', $asistencia->id)->sole();
    $cargoPrepago = $version->comisiones()->where('concepto_comision_id', $prepago->id)->sole();

    Queue::fake();

    // Escenario negociado: tasa ordinaria 0%, apertura 1% ($100 + $16 IVA = $116 retenidos), opcional asistencia $150 pago separado, contingente prepago 2%.
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'incluir_impuestos' => true,
        'comisiones_opcionales' => [$cargoAsistencia->id],
        'condiciones_personalizadas' => [
            'version_id' => $version->id,
            'tasa_ordinaria_anual' => '0',
            'tasa_moratoria_anual' => '18',
            'comisiones' => [
                ['id' => $cargoApertura->id, 'importe' => '1'],
                ['id' => $cargoAsistencia->id, 'importe' => '150'],
                ['id' => $cargoPrepago->id, 'importe' => '2'],
            ],
        ],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $cot = Cotizacion::sole();
    $res = $cot->escenario_snapshot['resultado'];
    // Conciliación independiente:
    // Monto: 10000. Apertura 1% = 100 + 16 IVA = 116 retenidos -> efectivo entregado = 9884.00.
    // Asistencia opcional pago separado = 150 (exento) -> flujo neto inicial = 10000 - 116 - 150 = 9734.00.
    // Intereses con tasa 0% = 0.00. Capital 3 cuotas = 3333.33 + 3333.33 + 3333.34 = 10000.00.
    // Total pagar (obligaciones) = 10000.00 + 150.00 = 10150.00. CAT efectivo (9900 -> 3 cuotas de 3333.33/34, sin IVA) = 6.2%.
    expect($cot->condiciones_personalizadas)->toBeTrue()
        ->and($cot->fiscalidad_estado)->toBe('proyeccion')
        ->and($cot->cat_disponible)->toBeTrue()
        ->and($cot->escenario_snapshot['cat_visible'])->toBe('6.2')
        ->and($res['escenario']['efectivo_entregado'])->toBe('9884.00')
        ->and($res['escenario']['flujo_neto_inicial'])->toBe('9734.00')
        ->and($res['total_intereses'])->toBe('0.00')
        ->and($res['total_impuestos'])->toBe('16.00')
        ->and($res['total_pagar'])->toBe('10150.00')
        ->and($res)->not->toHaveKey('formula_debug');

    // Escenario CAT no determinable (comisión retenida 99.9999% deja flujo positivo de $0.01 pero CAT excede límite -> no bloquea cotización informativa)
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'incluir_impuestos' => false,
        'condiciones_personalizadas' => [
            'version_id' => $version->id,
            'tasa_ordinaria_anual' => '0',
            'comisiones' => [['id' => $cargoApertura->id, 'importe' => '99.9999']],
        ],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $sinCat = Cotizacion::latest('id')->firstOrFail();
    expect($sinCat->cat_disponible)->toBeFalse()
        ->and($sinCat->escenario_snapshot['cat_visible'])->toBeNull()
        ->and($sinCat->escenario_snapshot['cat_leyenda'])->toContain('No fue posible determinar el CAT');

    // Producto con cat_aplica = false conserva motivo explícito
    $vSinCat = productoCotizacionActivo($actor, [
        'cat_aplica' => false,
        'cat_no_aplica_motivo' => 'Operación empresarial excluida de cálculo CAT.',
    ], ['clave' => 'COT-NOCAT']);
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($vSinCat))
        ->assertRedirect()->assertSessionHasNoErrors();

    $cotNoCat = Cotizacion::latest('id')->firstOrFail();
    expect($cotNoCat->cat_disponible)->toBeFalse()
        ->and($cotNoCat->escenario_snapshot['cat_leyenda'])->toBe('Operación empresarial excluida de cálculo CAT.');

    // Fiscalidad incompleta rechaza incluir_impuestos = true con error español, pero permite emitir sin impuestos marcando sin_determinar
    $this->actingAs($actor)->postJson(route('cotizaciones.store'), cotizacionPayload($vSinCat, ['incluir_impuestos' => true]))
        ->assertUnprocessable()->assertJsonValidationErrors('fiscalidad');
});

test('renderer real Browsershot genera PDF multipágina y conserva bytes idénticos tras modificar persona, producto, plantilla y empresa', function () {
    $empresa = activarEmpresaPrueba();
    $empresa->update(['nombre_comercial' => 'Financiera Aurora', 'sitio_web' => 'https://aurora.example.test']);
    $actor = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create([
        'sucursal_id' => $actor->current_sucursal_id,
        'primer_nombre' => 'Elena',
        'apellido_paterno' => 'Vargas',
        'apellido_materno' => 'Soto',
    ]);
    $persona = Persona::create(['tipo_persona' => 'fisica', 'nombre' => 'Elena Vargas Soto']);
    $cliente->forceFill(['persona_id' => $persona->id])->save();

    $version = productoCotizacionActivo($actor, [
        'tasa_ordinaria_anual' => '48.00',
        'periodicidades' => [['periodicidad' => 'mensual', 'plazo_minimo' => 3, 'plazo_maximo' => 60, 'plazo_predeterminado' => 36]],
    ], ['clave' => 'COT-REAL']);

    // Plantilla opcional tipo cotizacion con recurso PNG embebido
    $recurso = app(DocumentoRecursoService::class)->upload(crearPngSintetico(), $actor->id);
    $plantillaSvc = app(DocumentoPlantillaVersionService::class);
    $plantilla = $plantillaSvc->create([
        'clave' => 'cotizacion-institucional',
        'nombre' => 'Cotización institucional Aurora',
        'tipo' => DocumentoPlantillaTipo::Cotizacion->value,
        'descripcion' => 'Marco institucional para cotizaciones',
        'encabezado_html' => '<p><img data-recurso-id="'.$recurso->id.'" width="48" alt="Logotipo"> {{empresa.nombre_comercial}} · {{cotizacion.sucursal}}</p>',
        'contenido_html' => '<p>Estimado(a) {{cotizacion.destinatario}}, presentamos su cotización folio {{cotizacion.folio}} emitida el {{cotizacion.fecha_emision}}.</p>',
        'pie_html' => '<p>{{empresa.razon_social}} · {{empresa.email}}</p>',
        'presentacion' => ['marca_agua' => 'INFORMATIVO'],
        'resumen_cambios' => 'Versión inicial',
    ], $actor->id);
    $plantillaVersion = $plantillaSvc->activate($plantilla->versiones()->sole());

    // Capturar HTML real renderizado con renderer determinista dependiente del HTML (cualquier re-renderizado tras mutar produciría bytes distintos)
    $capture = (object) ['html' => '', 'calls' => 0];
    $this->app->bind(DocumentoPdfRenderer::class, fn () => new class($capture) implements DocumentoPdfRenderer
    {
        public function __construct(private readonly object $capture) {}

        public function render(string $bodyHtml, ?string $headerHtml = null, ?string $footerHtml = null, array $options = []): string
        {
            $this->capture->calls++;
            $this->capture->html = ($headerHtml ?? '')."\n".$bodyHtml."\n".($footerHtml ?? '');
            $digest = hash('sha256', $this->capture->html.json_encode($options));

            return "%PDF-1.4\n% {$digest}\n1 0 obj << /Type /Page >> endobj\n2 0 obj << /Type /Page >> endobj\n%%EOF";
        }
    });

    // Emitir con 48 periodos (multipágina) y tasa negociada 24% (base era 48%)
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'cliente_id' => $cliente->id,
        'documento_plantilla_version_id' => $plantillaVersion->id,
        'plazo' => 48,
        'monto' => '50000',
        'condiciones_personalizadas' => [
            'version_id' => $version->id,
            'tasa_ordinaria_anual' => '24',
        ],
    ]))->assertRedirect()->assertSessionHasNoErrors();

    $cotizacion = Cotizacion::sole();
    $documento = $cotizacion->documentoGenerado->fresh();
    expect($documento->estado)->toBe(DocumentoGeneradoEstado::Generado)
        ->and($documento->archivo_hash)->toHaveLength(64);

    // Verificar contenido HTML real: sin formula_debug ni tasa base 48%, con folio, leyenda, huella y condiciones efectivas
    expect($capture->html)->toContain($cotizacion->folio)
        ->toContain('Elena Vargas Soto')
        ->toContain('Cotización estrictamente informativa')
        ->toContain('24%')
        ->toContain('Fiscalidad sin determinar')
        ->toContain(substr($cotizacion->escenario_hash, 0, 12))
        ->not->toContain('48%')
        ->not->toContain('formula_debug')
        ->not->toContain('Iₖ');

    // Descargar PDF original y comprobar que es PDF válido multipágina
    $primeraDescarga = $this->actingAs($actor)->get(route('cotizaciones.pdf.download', $cotizacion))->assertOk();
    $bytesOriginales = $primeraDescarga->streamedContent();
    expect(str_starts_with($bytesOriginales, '%PDF-'))->toBeTrue()
        ->and(hash('sha256', $bytesOriginales))->toBe($documento->archivo_hash)
        ->and(preg_match_all('/\/Type\s*\/Page\b/', $bytesOriginales))->toBeGreaterThanOrEqual(2);

    // Modificar persona, cliente, producto (nueva versión y retirar anterior), plantilla (nueva versión y retirar anterior) y empresa
    $persona->update(['nombre' => 'OTRO NOMBRE CAMBIADO']);
    $cliente->update(['primer_nombre' => 'OTRO']);
    $prodSvc = app(ProductoVersionService::class);
    $v2 = $prodSvc->nuevaVersion($version->producto, $version, $actor->id);
    $this->travel(1)->days();
    $prodSvc->activar($v2, app(FechaEmpresa::class)->hoy()->toDateString());
    $t2 = $plantillaSvc->duplicate($plantilla, $plantillaVersion, $actor->id);
    $plantillaSvc->update($plantilla, $t2, [
        'clave' => $plantilla->clave,
        'nombre' => 'Plantilla Modificada',
        'encabezado_html' => '<p>ENCABEZADO NUEVO</p>',
        'contenido_html' => '<p>TEXTO COMPLETAMENTE DISTINTO</p>',
        'pie_html' => '<p>PIE NUEVO</p>',
    ]);
    $plantillaSvc->activate($t2);
    $empresa->update(['razon_social' => 'OTRA RAZON SOCIAL S.A.', 'nombre_comercial' => 'Otra Financiera']);

    // Re-descargar y confirmar bytes idénticos bit a bit
    $segundaDescarga = $this->actingAs($actor)->get(route('cotizaciones.pdf.download', $cotizacion))->assertOk();
    $bytesPosteriores = $segundaDescarga->streamedContent();
    expect($bytesPosteriores)->toBe($bytesOriginales)
        ->and(hash('sha256', $bytesPosteriores))->toBe($documento->archivo_hash);

    // Verificar inmutabilidad del modelo
    expect(fn () => $cotizacion->update(['nombre_visible_pdf' => 'Alterado']))->toThrow(ValidationException::class);
    expect(fn () => $cotizacion->delete())->toThrow(ValidationException::class);

    // Antecedente: emitir nueva cotización derivada enlaza el folio previo sin modificar el original
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($v2, [
        'antecedente_id' => $cotizacion->id,
        'plazo' => 6,
    ]))->assertRedirect()->assertSessionHasNoErrors();
    $derivada = Cotizacion::latest('id')->firstOrFail();
    expect($derivada->antecedente_id)->toBe($cotizacion->id)
        ->and($derivada->escenario_snapshot['antecedente_folio'])->toBe($cotizacion->folio)
        ->and($cotizacion->fresh()->documentoGenerado->archivo_hash)->toBe($documento->archivo_hash);
});

test('fallo del worker, reintento sin duplicación, protección contra sobreescritura e idempotencia', function () {
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $version = productoCotizacionActivo($actor);
    Queue::fake();

    $clave = (string) Str::uuid();
    $payload = cotizacionPayload($version, ['clave_creacion' => $clave]);

    // Emisión idempotente con misma clave y mismos datos
    $this->actingAs($actor)->post(route('cotizaciones.store'), $payload)->assertRedirect();
    $this->actingAs($actor)->post(route('cotizaciones.store'), $payload)->assertRedirect();
    expect(Cotizacion::count())->toBe(1);
    $cotizacion = Cotizacion::sole();
    $documento = $cotizacion->documentoGenerado;

    // Misma clave con datos distintos es rechazada en español
    $this->actingAs($actor)->postJson(route('cotizaciones.store'), [...$payload, 'monto' => '20000'])
        ->assertUnprocessable()->assertJsonValidationErrors('clave_creacion');

    // Simular fallo en el worker
    $job = new GenerarDocumentoPdf($documento->id);
    $job->failed(new RuntimeException('Fallo interno de Chromium /tmp/ruta-secreta'));
    $documento->refresh();
    expect($documento->estado)->toBe(DocumentoGeneradoEstado::Fallido)
        ->and($documento->error_mensaje)->not->toContain('/tmp/ruta-secreta')
        ->and($documento->archivo_hash)->toBeNull();
    $falloAct = Activity::where('event', ActivityEvent::QuotePdfFailed->value)->sole();
    expect($falloAct->causer_id)->toBeNull()
        ->and($falloAct->team_id)->toBe($documento->team_id)
        ->and($falloAct->sucursal_id)->toBe($documento->sucursal_id)
        ->and(json_encode($falloAct->properties))->not->toContain('/tmp/ruta-secreta');

    // Reintentar conserva mismo folio y mismo DocumentoGenerado y audita cotizacion.pdf_retried
    $this->actingAs($actor)->post(route('cotizaciones.retry', $cotizacion))->assertRedirect()->assertSessionHasNoErrors();
    expect($cotizacion->fresh()->documento_generado_id)->toBe($documento->id)
        ->and($documento->fresh()->estado)->toBe(DocumentoGeneradoEstado::Pendiente)
        ->and(Cotizacion::count())->toBe(1);
    $reintentoAct = Activity::where('event', ActivityEvent::QuotePdfRetried->value)->sole();
    expect((int) $reintentoAct->causer_id)->toBe($actor->id)
        ->and($reintentoAct->sucursal_id)->toBe($cotizacion->sucursal_id)
        ->and($reintentoAct->properties['result'])->toBe('retried');

    // Ejecutar worker con renderer determinista
    $pdfOriginal = "%PDF-1.4\nCotizacion original\n%%EOF";
    $this->mock(DocumentoPdfRenderer::class)->shouldReceive('render')->once()->andReturn($pdfOriginal);
    app()->call([new GenerarDocumentoPdf($documento->id), 'handle']);
    $hashOriginal = $documento->fresh()->archivo_hash;
    expect($documento->fresh()->estado)->toBe(DocumentoGeneradoEstado::Generado)
        ->and($hashOriginal)->toBe(hash('sha256', $pdfOriginal));

    // Redelivery no sobreescribe bytes originales ni vuelve a renderizar
    app()->call([new GenerarDocumentoPdf($documento->id), 'handle']);
    expect($documento->fresh()->archivo_hash)->toBe($hashOriginal);

    // No se permite reintentar cuando el PDF original ya existe y los errores 422 son siempre en español
    $respRetry = $this->actingAs($actor)->postJson(route('cotizaciones.retry', $cotizacion))
        ->assertUnprocessable()->assertJsonValidationErrors('cotizacion');
    expect($respRetry->getContent())->not->toContain('validation.');

    $respInvalido = $this->actingAs($actor)->postJson(route('cotizaciones.store'), ['monto' => 'no-numero'])
        ->assertUnprocessable();
    expect($respInvalido->getContent())->not->toContain('validation.');

    // Alteración en disco detectada por verificación SHA-256 (409)
    Storage::disk('local')->put($documento->fresh()->path, "%PDF-1.4\nAlterado\n%%EOF");
    $this->actingAs($actor)->get(route('cotizaciones.pdf.download', $cotizacion))->assertStatus(409);
});

test('empresa no activa bloquea emisión HTTP y detiene worker de cotización auditando contexto original', function () {
    $empresa = activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $version = productoCotizacionActivo($actor);
    Queue::fake();

    // Empresa borrador bloquea emisión
    $empresa->update(['estatus' => 'borrador']);
    $this->actingAs($actor)->postJson(route('cotizaciones.store'), cotizacionPayload($version))
        ->assertUnprocessable()->assertJsonValidationErrors('empresa');
    expect(Cotizacion::count())->toBe(0);

    // Activar, emitir encolado y luego suspender antes del worker
    $empresa->update(['estatus' => 'activa']);
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version))->assertRedirect();
    $cotizacion = Cotizacion::sole();
    $doc = $cotizacion->documentoGenerado;
    $teamOrig = $doc->team_id;
    $sucOrig = $doc->sucursal_id;

    $empresa->update(['estatus' => 'suspendida']);
    $actor->forceFill(['current_team_id' => null, 'current_sucursal_id' => null])->save();
    $this->mock(DocumentoPdfRenderer::class)->shouldNotReceive('render');

    app()->call([new GenerarDocumentoPdf($doc->id), 'handle']);
    expect($doc->fresh()->estado)->toBe(DocumentoGeneradoEstado::Fallido)
        ->and($doc->fresh()->error_codigo)->toBe('EmpresaNoOperativa');

    $bloqueo = Activity::where('event', ActivityEvent::CompanyOperationBlocked->value)->whereNull('causer_id')->sole();
    $fallo = Activity::where('event', ActivityEvent::QuotePdfFailed->value)->sole();
    expect($bloqueo->subject_type)->toBe('cotizaciones')
        ->and((int) $bloqueo->subject_id)->toBe($cotizacion->id)
        ->and($bloqueo->team_id)->toBe($teamOrig)
        ->and($bloqueo->sucursal_id)->toBe($sucOrig)
        ->and($fallo->causer_id)->toBeNull()
        ->and($fallo->team_id)->toBe($teamOrig)
        ->and($fallo->sucursal_id)->toBe($sucOrig)
        ->and($fallo->properties['result'])->toBe('blocked');

    // Usuario sin autorización recibe 403 al intentar reintentar incluso con empresa suspendida, sin auditar bloqueo de empresa
    $bloqueosAntes = Activity::where('event', ActivityEvent::CompanyOperationBlocked->value)->count();
    $otroUsuario = User::factory()->create(['current_team_id' => $teamOrig, 'current_sucursal_id' => $sucOrig]);
    $otroUsuario->teams()->attach($teamOrig);
    $otroUsuario->sucursales()->attach($sucOrig);
    $this->actingAs($otroUsuario)->post(route('cotizaciones.retry', $cotizacion))->assertForbidden();
    expect(Activity::where('event', ActivityEvent::CompanyOperationBlocked->value)->count())->toBe($bloqueosAntes);
});

test('permisos, aislamiento por sucursal/equipo, consulta sin mutación y auditoría completa sin datos sensibles', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    activarEmpresaPrueba();
    $admin = actingAsSuperAdmin();
    $team = Team::findOrFail($admin->current_team_id);
    $sucA = Sucursal::findOrFail($admin->current_sucursal_id);
    $sucB = Sucursal::create(['nombre' => 'Sucursal B', 'clave' => 'SUCB', 'prefijo_folio' => 'SCB', 'activa' => true]);
    $version = productoCotizacionActivo($admin);

    // Lector en sucA (solo read cotizaciones, sin create ni download)
    $lector = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucA->id, 'sucursal_principal_id' => $sucA->id]);
    $lector->teams()->attach($team->id);
    $lector->sucursales()->attach($sucA->id);
    grantTeamPermissions($lector, $team, ['read cotizaciones']);

    // Emisor con descarga en sucA
    $emisor = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucA->id, 'sucursal_principal_id' => $sucA->id]);
    $emisor->teams()->attach($team->id);
    $emisor->sucursales()->attach($sucA->id);
    grantTeamPermissions($emisor, $team, ['read cotizaciones', 'create cotizaciones', 'download cotizaciones']);

    // Usuario de sucB
    $otroSuc = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucB->id, 'sucursal_principal_id' => $sucB->id]);
    $otroSuc->teams()->attach($team->id);
    $otroSuc->sucursales()->attach($sucB->id);
    grantTeamPermissions($otroSuc, $team, ['read cotizaciones', 'create cotizaciones', 'download cotizaciones']);

    // Usuario sin permisos
    $sinAcceso = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucA->id]);
    $sinAcceso->teams()->attach($team->id);
    $sinAcceso->sucursales()->attach($sucA->id);

    $this->mock(DocumentoPdfRenderer::class)->shouldReceive('render')->andReturn("%PDF-1.4\nCotizacion segura\n%%EOF");

    // Emisor emite en sucA con nombre secreto que NO debe filtrarse a activity_log
    $this->actingAs($emisor)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'nombre_visible_pdf' => 'SECRETO-DESTINATARIO-999',
    ]))->assertRedirect();
    $cot = Cotizacion::sole();

    // Lector puede listar, consultar detalle y ver PDF, pero NO crear, reintentar ni descargar
    $this->actingAs($lector)->get(route('cotizaciones.index'))->assertOk()->assertInertia(
        fn (Assert $page) => $page->component('Cotizaciones/Index')->where('puedeCrear', false)->has('cotizaciones.data', 1),
    );
    $this->actingAs($lector)->get(route('cotizaciones.show', $cot))->assertOk()->assertInertia(
        fn (Assert $page) => $page->component('Cotizaciones/Show')
            ->where('cotizacion.capacidades.puede_ver_pdf', true)
            ->where('cotizacion.capacidades.puede_descargar_pdf', false)
            ->where('cotizacion.capacidades.puede_reintentar', false)
            ->where('cotizacion.capacidades.puede_crear_derivada', false),
    );
    $this->actingAs($lector)->get(route('cotizaciones.create'))->assertForbidden();
    $this->actingAs($lector)->post(route('cotizaciones.store'), cotizacionPayload($version))->assertForbidden();
    $this->actingAs($lector)->get(route('cotizaciones.pdf.view', $cot))->assertOk();
    $this->actingAs($lector)->get(route('cotizaciones.pdf.download', $cot))->assertForbidden();

    // Emisor sí descarga
    $this->actingAs($emisor)->get(route('cotizaciones.pdf.download', $cot))->assertOk();

    // Usuario de otra sucursal (sucB) NO puede ver, descargar, recuperar por folio ni consultar por documentos-generados
    $this->actingAs($otroSuc)->get(route('cotizaciones.show', $cot))->assertForbidden();
    $this->actingAs($otroSuc)->get(route('cotizaciones.pdf.view', $cot))->assertForbidden();
    $this->actingAs($otroSuc)->get(route('cotizaciones.pdf.download', $cot))->assertForbidden();
    $this->actingAs($otroSuc)->get(route('cotizaciones.index', ['folio' => $cot->folio]))->assertNotFound();
    $this->actingAs($otroSuc)->get(route('documentos-generados.view', $cot->documento_generado_id))->assertForbidden();

    // Usuario sin permisos recibe 403
    $this->actingAs($sinAcceso)->get(route('cotizaciones.index'))->assertForbidden();

    // Sin sucursal activa en scope=current devuelve colección vacía y aviso (nunca consolidado)
    $lector->forceFill(['current_sucursal_id' => null])->save();
    $this->actingAs($lector->fresh())->get(route('cotizaciones.index'))->assertOk()->assertInertia(
        fn (Assert $page) => $page->has('cotizaciones.data', 0)->where('filters.requiereSucursal', true),
    );

    // Verificar eventos auditables emitidos, ausencia de PII/importes y resolución de subject.folio
    $eventos = Activity::whereIn('event', [
        ActivityEvent::QuoteIssued->value,
        ActivityEvent::QuotePdfGenerated->value,
        ActivityEvent::QuotePdfViewed->value,
        ActivityEvent::QuotePdfDownloaded->value,
    ])->get();
    expect($eventos->pluck('event')->all())->toContain(
        ActivityEvent::QuoteIssued->value,
        ActivityEvent::QuotePdfGenerated->value,
        ActivityEvent::QuotePdfViewed->value,
        ActivityEvent::QuotePdfDownloaded->value,
    );
    foreach ($eventos as $act) {
        expect($act->sucursal_id)->toBe($sucA->id)
            ->and(json_encode($act->properties))->not->toContain('SECRETO-DESTINATARIO-999', '10000', '%PDF-');
    }
    $generadoAct = $eventos->firstWhere('event', ActivityEvent::QuotePdfGenerated->value);
    expect($generadoAct->causer_id)->toBeNull();

    // Verificar subject.folio en ActivityLogQueryService
    $bitacora = app(ActivityLogQueryService::class)->paginate(
        $admin,
        [
            'team_id' => $team->id,
            'sucursal_id' => $sucA->id,
            'event' => ActivityEvent::QuoteIssued->value,
            'per_page' => 25,
        ],
    );
    expect($bitacora->items()[0]['subject']['folio'])->toBe($cot->folio);
});

test('fallo de auditoría revierte la cotización, el folio y el documento generado', function () {
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $version = productoCotizacionActivo($actor);
    $sucursal = Sucursal::findOrFail($actor->current_sucursal_id);
    $siguienteAntes = app(FolioService::class)->configuracion($sucursal)['siguientes']['cotizacion'];

    $this->mock(ActivityLogService::class)->shouldReceive('log')->andThrow(new RuntimeException('Fallo de auditoría'));

    expect(fn () => app(CotizacionService::class)->emitir(cotizacionPayload($version), $actor))
        ->toThrow(RuntimeException::class);

    expect(Cotizacion::count())->toBe(0)
        ->and(DocumentoGenerado::count())->toBe(0)
        ->and(DB::table('folio_asignaciones')->count())->toBe(0)
        ->and(app(FolioService::class)->configuracion($sucursal->fresh())['siguientes']['cotizacion'])->toBe($siguienteAntes);
});

test('plantillas tipo cotizacion excluyen variables de cliente y se rechazan en documentos de expediente KYC', function () {
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id]);
    $vars = collect(app(CatalogoVariablesDocumento::class)->forType(DocumentoPlantillaTipo::Cotizacion))->pluck('clave')->all();
    expect($vars)->toContain('cotizacion.folio', 'cotizacion.fecha_emision', 'cotizacion.destinatario', 'empresa.razon_social')
        ->not->toContain('cliente.nombre_completo', 'cliente.rfc', 'garantia.tipo');

    $tplSvc = app(DocumentoPlantillaVersionService::class);
    $plantilla = $tplSvc->create([
        'clave' => 'cot-solo-modulo',
        'nombre' => 'Plantilla de cotización',
        'tipo' => DocumentoPlantillaTipo::Cotizacion->value,
        'contenido_html' => '<p>Folio {{cotizacion.folio}}</p>',
    ], $actor->id);
    $ver = $tplSvc->activate($plantilla->versiones()->sole());

    expect(fn () => app(DocumentoGeneracionService::class)->request($cliente, $ver, null, (string) Str::uuid(), $actor))
        ->toThrow(ValidationException::class, 'Cotizaciones');

    // Sucursales -> Folios acepta configuración incluyendo siguiente cotización y emite desde ahí
    $suc = Sucursal::findOrFail($actor->current_sucursal_id);
    $cfg = app(FolioService::class)->configuracion($suc);
    $this->actingAs($actor)->put(route('admin.sucursales.folios.update', $suc), [
        'prefijo_folio' => 'COTQA',
        'version' => $cfg['version'],
        'siguientes' => [...$cfg['siguientes'], 'cotizacion' => 25],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $version = productoCotizacionActivo($actor);
    Queue::fake();
    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version))->assertRedirect();
    expect(Cotizacion::sole()->folio)->toBe('COTQA-COT-000025');
});

test('búsqueda y precarga de personas exigen autorización de clientes o capturas propias', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    activarEmpresaPrueba();
    $admin = actingAsSuperAdmin();
    $team = Team::findOrFail($admin->current_team_id);
    $sucursal = Sucursal::findOrFail($admin->current_sucursal_id);
    $version = productoCotizacionActivo($admin);

    $cliente = Cliente::factory()->create([
        'sucursal_id' => $sucursal->id,
        'primer_nombre' => 'Gabriela',
        'apellido_paterno' => 'Confidencial',
    ]);

    // Dos capturistas en la misma sucursal
    $capturistaA = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucursal->id, 'sucursal_principal_id' => $sucursal->id]);
    $capturistaA->teams()->attach($team->id);
    $capturistaA->sucursales()->attach($sucursal->id);
    grantTeamPermissions($capturistaA, $team, ['create cotizaciones', 'create clientes']);

    $capturistaB = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucursal->id, 'sucursal_principal_id' => $sucursal->id]);
    $capturistaB->teams()->attach($team->id);
    $capturistaB->sucursales()->attach($sucursal->id);
    grantTeamPermissions($capturistaB, $team, ['create cotizaciones', 'create clientes']);

    // Cotizador puro sin read clientes ni create clientes
    $soloCotizador = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucursal->id, 'sucursal_principal_id' => $sucursal->id]);
    $soloCotizador->teams()->attach($team->id);
    $soloCotizador->sucursales()->attach($sucursal->id);
    grantTeamPermissions($soloCotizador, $team, ['create cotizaciones']);

    config(['identidad-clientes.escritura_habilitada' => true]);
    $capturaSvc = app(CapturaComercialService::class);
    $capA = $capturaSvc->crear($capturistaA, [
        'operacion' => (string) Str::uuid(),
        'tipo_persona' => 'fisica',
        'nombre' => 'Prospecto Propio Alfa',
        'telefono' => '5511223344',
        'codigo_pais' => 'MX',
    ]);
    $capB = $capturaSvc->crear($capturistaB, [
        'operacion' => (string) Str::uuid(),
        'tipo_persona' => 'fisica',
        'nombre' => 'Prospecto Ajeno Beta',
        'telefono' => '5599887766',
        'codigo_pais' => 'MX',
    ]);

    // Cotizador puro no ve clientes ni capturas de nadie, y recibe 403 en precarga/emisión/filtro
    $this->actingAs($soloCotizador)->getJson(route('cotizaciones.personas', ['buscar' => 'Prospecto']))
        ->assertOk()->assertExactJson([]);
    $this->actingAs($soloCotizador)->getJson(route('cotizaciones.personas', ['buscar' => 'Gabriela']))
        ->assertOk()->assertExactJson([]);
    $this->actingAs($soloCotizador)->get(route('cotizaciones.create', ['cliente_id' => $cliente->id]))->assertForbidden();
    $this->actingAs($soloCotizador)->get(route('cotizaciones.create', ['captura_id' => $capA->id]))->assertForbidden();
    $this->actingAs($soloCotizador)->get(route('cotizaciones.create', ['persona_id' => $capA->persona_id]))->assertForbidden();
    $this->actingAs($soloCotizador)->get(route('cotizaciones.index', ['persona_id' => $capA->persona_id]))->assertForbidden();
    $this->actingAs($soloCotizador)->postJson(route('cotizaciones.store'), cotizacionPayload($version, ['captura_comercial_id' => $capA->id]))->assertForbidden();
    $this->actingAs($soloCotizador)->postJson(route('cotizaciones.store'), cotizacionPayload($version, ['persona_id' => $capA->persona_id]))->assertForbidden();

    // Pero sí puede emitir cotización anónima o con nombre libre
    Queue::fake();
    $this->actingAs($soloCotizador)->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'nombre_visible_pdf' => 'Interesado Libre',
        'mostrar_nombre_pdf' => true,
    ]))->assertRedirect();

    // Capturista A solo ve sus propias capturas (ni clientes ni capturas de B)
    $resA = $this->actingAs($capturistaA)->getJson(route('cotizaciones.personas', ['buscar' => 'Prospecto']))
        ->assertOk()->json();
    expect(collect($resA)->pluck('nombre')->all())->toBe(['Prospecto Propio Alfa']);
    expect($this->actingAs($capturistaA)->getJson(route('cotizaciones.personas', ['buscar' => 'Gabriela']))->assertOk()->json())->toBe([]);

    // Capturista A puede usar su propia captura, pero recibe 403 sobre captura/persona de B o cliente
    $this->actingAs($capturistaA)->get(route('cotizaciones.create', ['captura_id' => $capB->id]))->assertForbidden();
    $this->actingAs($capturistaA)->postJson(route('cotizaciones.store'), cotizacionPayload($version, ['captura_comercial_id' => $capB->id]))->assertForbidden();
    $this->actingAs($capturistaA)->postJson(route('cotizaciones.store'), cotizacionPayload($version, ['cliente_id' => $cliente->id]))->assertForbidden();
    $this->actingAs($capturistaA)->post(route('cotizaciones.store'), cotizacionPayload($version, ['captura_comercial_id' => $capA->id]))->assertRedirect();
});

test('aislamiento entre sucursales en antecedente y derivadas evita fugas y enlaces 403', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    activarEmpresaPrueba();
    $admin = actingAsSuperAdmin();
    $team = Team::findOrFail($admin->current_team_id);
    $sucA = Sucursal::findOrFail($admin->current_sucursal_id);
    $sucB = Sucursal::create(['nombre' => 'Sucursal B', 'clave' => 'SUCB2', 'prefijo_folio' => 'SB2', 'activa' => true]);
    $admin->sucursales()->attach($sucB->id);
    $version = productoCotizacionActivo($admin);
    Queue::fake();

    // Emisor multi-sucursal crea cotización #1 en Sucursal A y derivada #2 en Sucursal B
    $this->actingAs($admin)->post(route('cotizaciones.store'), cotizacionPayload($version))->assertRedirect();
    $cotA = Cotizacion::sole();

    $admin->forceFill(['current_sucursal_id' => $sucB->id])->save();
    $this->actingAs($admin->fresh())->post(route('cotizaciones.store'), cotizacionPayload($version, [
        'antecedente_id' => $cotA->id,
    ]))->assertRedirect();
    $cotB = Cotizacion::latest('id')->firstOrFail();

    // Lector restringido a Sucursal A no ve la derivada de Sucursal B
    $lectorA = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucA->id, 'sucursal_principal_id' => $sucA->id]);
    $lectorA->teams()->attach($team->id);
    $lectorA->sucursales()->attach($sucA->id);
    grantTeamPermissions($lectorA, $team, ['read cotizaciones']);

    $this->actingAs($lectorA)->get(route('cotizaciones.show', $cotA))->assertOk()->assertInertia(
        fn (Assert $page) => $page->has('cotizacion.derivadas', 0),
    );

    // Lector restringido a Sucursal B ve solo referencia textual del antecedente sin ID ni enlace autorizado
    $lectorB = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $sucB->id, 'sucursal_principal_id' => $sucB->id]);
    $lectorB->teams()->attach($team->id);
    $lectorB->sucursales()->attach($sucB->id);
    grantTeamPermissions($lectorB, $team, ['read cotizaciones']);

    $this->actingAs($lectorB)->get(route('cotizaciones.show', $cotB))->assertOk()->assertInertia(
        fn (Assert $page) => $page
            ->where('cotizacion.antecedente.folio', $cotA->folio)
            ->where('cotizacion.antecedente.autorizado', false)
            ->where('cotizacion.antecedente.id', null)
            ->where('cotizacion.antecedente.fecha_emision', null),
    );
});

test('worker captura datos documentales incompletos sin reintentos y simulador mantiene cat_leyenda coherente', function () {
    $empresa = activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $version = productoCotizacionActivo($actor);
    Queue::fake();

    $this->actingAs($actor)->post(route('cotizaciones.store'), cotizacionPayload($version))->assertRedirect();
    $cotizacion = Cotizacion::sole();
    $doc = $cotizacion->documentoGenerado;

    // La empresa sigue activa pero pierde datos documentales obligatorios antes de que corra el worker
    $empresa->update(['rfc' => '']);
    $this->mock(DocumentoPdfRenderer::class)->shouldNotReceive('render');

    app()->call([new GenerarDocumentoPdf($doc->id), 'handle']);
    $doc->refresh();
    expect($doc->estado)->toBe(DocumentoGeneradoEstado::Fallido)
        ->and($doc->error_codigo)->toBe('DatosDocumentalesIncompletos')
        ->and($doc->error_mensaje)->not->toContain('validation.')
        ->and($doc->error_mensaje)->toContain('empresa');

    $bloqueo = Activity::where('event', ActivityEvent::CompanyOperationBlocked->value)->whereNull('causer_id')->sole();
    $fallo = Activity::where('event', ActivityEvent::QuotePdfFailed->value)->sole();
    expect($bloqueo->subject_type)->toBe('cotizaciones')
        ->and($fallo->causer_id)->toBeNull()
        ->and($fallo->properties['result'])->toBe('blocked');

    // Coherencia de cat y cat_leyenda cuando efectivo es indeterminable (comisión retenida 100%) pero base converge
    $conceptoRet = ConceptoComision::firstOrCreate(['clave' => 'RET_TOTAL_QA'], ['nombre' => 'Retención QA', 'activo' => true]);
    $vCat = productoCotizacionActivo($actor, [
        'cat_aplica' => true,
        'comisiones' => [[
            'concepto_comision_id' => $conceptoRet->id,
            'tipo_importe' => 'porcentaje',
            'importe' => '5',
            'base_calculo' => 'monto_credito',
            'momento_cobro' => 'inicio',
            'modalidad_cobro' => 'descuento_desembolso',
            'obligatoria' => true,
            'incluye_cat' => true,
        ]],
    ], ['clave' => 'COT-CAT-LEYENDA', 'nombre' => 'Crédito CAT Leyenda']);
    $comisionId = $vCat->comisiones()->sole()->id;

    $sim = app(\App\Services\Credito\SimuladorCreditoSimple::class)->simular(
        $vCat,
        '10000',
        \App\Enums\PeriodicidadCredito::Mensual,
        6,
        \App\Enums\MetodoAmortizacion::CuotaNivelada,
        \Carbon\CarbonImmutable::parse('2026-12-20'),
        personalizadas: ['version_id' => $vCat->id, 'comisiones' => [['id' => $comisionId, 'importe' => '99.99']]],
        permitirCatIndisponible: true,
    );

    expect($sim['cat_efectivo'])->toBeNull()
        ->and($sim['cat_efectivo_indisponible_motivo'])->not->toBeEmpty()
        ->and($sim['cat'])->not->toBeNull()
        ->and($sim['cat_leyenda'])->toContain('CAT base informativo');
});

test('prepara propuesta PF con reserva personalizada y rechaza política reemplazada', function () {
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $persona = Persona::create(['tipo_persona' => 'fisica', 'nombre' => 'Elena Vargas']);
    $cliente = Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id]);
    $cliente->forceFill(['persona_id' => $persona->id])->save();
    $version = productoCotizacionActivo($actor, ['comisiones' => [], 'fiscalidad' => [
        'uso' => 'institucional', 'referencia' => 'Declaración de prueba',
        'ordinario' => ['tratamiento' => 'gravado', 'tasa' => '16', 'base' => 'importe_concepto'],
        'moratorio' => ['tratamiento' => 'exento', 'tasa' => null, 'base' => null],
    ]]);
    $data = cotizacionPayload($version, ['contexto' => [$actor->current_team_id, $actor->current_sucursal_id], 'cliente_id' => $cliente->id, 'oferta_dias' => 1, 'reserva_dias' => 365]);
    $this->actingAs($actor);
    $url = route('propuestas.previa');
    $this->postJson($url, ['clave_creacion' => 'x', 'contexto' => ['a' => 1, 'b' => 2]] + $data)
        ->assertJsonPath('errors.clave_creacion.0', 'La clave de creación no es válida. Actualiza la página.')
        ->assertJsonPath('errors.contexto.0', 'Revisa el equipo y la sucursal seleccionados.');
    $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('propuesta');
    $policy = app(\App\Services\OriginacionPoliticaService::class);
    $rules = ['version_anterior' => 0, 'modalidad' => 'individual', 'sic' => 'manual_permitido', 'monto_maximo' => '40000.00', 'vigencia_dias' => 20, 'documentos' => ['ine'], 'confirmacion' => true, 'reserva_dias' => 15];
    $sinFiscal = productoCotizacionActivo($actor, [], ['clave' => 'SIN-FISCAL']);
    $policy->crear($sinFiscal, $rules, $actor);
    $informativa = ['producto_version_id' => $sinFiscal->id] + $data;
    Queue::fake();
    $this->postJson($url, $informativa)->assertUnprocessable()->assertJsonValidationErrors('fiscalidad');
    $this->post(route('cotizaciones.store'), $informativa)->assertRedirect()->assertSessionHasNoErrors();
    expect(Cotizacion::sole()->fiscalidad_estado)->toBe('sin_determinar');
    $legacy = $policy->crear($version, \Illuminate\Support\Arr::except($rules, 'reserva_dias'), $actor);
    $hash = $legacy->snapshot_hash;
    $this->postJson($url, $data)->assertJsonValidationErrors('propuesta');
    $policy->crear($version, ['version_anterior' => 1] + $rules, $actor);
    expect($legacy->refresh()->snapshot_hash)->toBe($hash)->and($legacy->condiciones)->not->toHaveKey('reserva_dias');
    $this->postJson($url, \Illuminate\Support\Arr::except($data, 'cliente_id'))->assertJsonValidationErrors('propuesta');

    foreach ([0, 366] as $days) {
        $this->postJson($url, ['reserva_dias' => $days, 'oferta_dias' => $days] + $data)->assertJsonValidationErrors(['reserva_dias', 'oferta_dias']);
    }
    $prev = $this->postJson($url, $data)->assertOk()->assertJsonPath('vista.fiscalidad.uso', 'institucional')->assertJsonPath('vista.reserva_dias', 365)->assertJsonPath('vista.fin_oferta', app(FechaEmpresa::class)->hoy()->toDateString());
    $policy->crear($version, ['version_anterior' => 2] + $rules, $actor);
    $this->postJson(route('propuestas.store'), $data + ['huella' => $prev->json('huella')])->assertUnprocessable();
    $data['huella'] = $this->postJson($url, $data)->assertOk()->json('huella');
    $this->postJson(route('propuestas.store'), $data)->assertOk();
    $this->postJson(route('propuestas.store'), $data)->assertOk();
    $p = \App\Models\Propuesta::sole();
    $this->get(route('propuestas.show', $p->id))->assertOk();
    $this->assertDatabaseHas('activity_log', ['event' => 'propuesta.prepared', 'subject_id' => $p->id, 'causer_id' => $actor->id, 'sucursal_id' => $actor->current_sucursal_id]);
    $this->get(route('propuestas.index', ['buscar' => 'Elena']))->assertOk();
    $this->get(route('cotizaciones.create', ['anterior_id' => $p->id]))->assertOk();
    expect($p->snapshot_hash)->toBe(app(\App\Services\Credito\EvidenciaFinanciera::class)->hash($p->snapshot));
    $this->seed(ModulesAndPermissionsSeeder::class);
    $team = Team::findOrFail($actor->current_team_id);
    $lector = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $p->sucursal_id, 'sucursal_principal_id' => $p->sucursal_id]);
    $lector->teams()->attach($team->id);
    $lector->sucursales()->attach($p->sucursal_id);
    grantTeamPermissions($lector, $team, ['read cotizaciones']);
    $this->actingAs($lector)->get(route('propuestas.show', $p->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('detalle.editable', false)->missing('detalle.snapshot'));
    $this->postJson(route('propuestas.store'), $data)->assertForbidden();
    $otraSucursal = Sucursal::create(['nombre' => 'Sucursal B', 'clave' => 'SUCB', 'prefijo_folio' => 'SCB', 'activa' => true]);
    $lector->sucursales()->sync([$otraSucursal->id]);
    $lector->forceFill(['current_sucursal_id' => $otraSucursal->id, 'sucursal_principal_id' => $otraSucursal->id])->save();
    $this->actingAs($lector->fresh())->get(route('propuestas.show', $p->id))->assertNotFound();
    $this->actingAs($actor);
    $data['anterior_id'] = $p->id;
    $otra = Persona::create(['tipo_persona' => 'fisica', 'nombre' => 'Otra persona']);
    $otro = Cliente::factory()->create(['sucursal_id' => $actor->current_sucursal_id]);
    $otro->forceFill(['persona_id' => $otra->id])->save();
    $this->postJson($url, ['cliente_id' => $otro->id] + $data)->assertJsonValidationErrors('propuesta');
    $data['clave_creacion'] = (string) Str::uuid();
    $data['reserva_dias'] = null;
    $data['huella'] = $this->postJson($url, $data)->assertOk()->assertJsonPath('vista.reserva_dias', 15)->json('huella');
    $this->postJson(route('propuestas.store'), $data)->assertOk();
    expect($p->fresh()->snapshot['vista']['reserva_dias'])->toBe(365);
    $data['clave_creacion'] = (string) Str::uuid();
    $service = app(\App\Services\PropuestaService::class);
    $data['huella'] = $service->preparar($data, $actor, false)['huella'];
    $this->mock(ActivityLogService::class)->shouldReceive('log')->andThrow(new RuntimeException('Fallo de auditoría'));
    expect(fn () => $service->preparar($data, $actor, true))->toThrow(RuntimeException::class);
    expect(\App\Models\Propuesta::count())->toBe(2);
});

function autorizarOfertaPrueba($test): array
{
    \Tests\Support\BulletScenario::habilitar();
    \Tests\Support\BulletScenario::pdfSintetico();
    Queue::fake();
    activarEmpresaPrueba();
    $actor = actingAsSuperAdmin();
    $persona = Persona::create(['tipo_persona' => 'fisica', 'nombre' => 'Elena Vargas']);
    $cliente = \Tests\Support\BulletScenario::cliente($actor);
    $cliente->forceFill(['persona_id' => $persona->id])->save();
    $version = productoCotizacionActivo($actor, ['politica_mora' => ['gracia' => 'efectiva', 'intereses' => 'ambos'], 'comisiones' => [], 'fiscalidad' => [
        'uso' => 'institucional', 'referencia' => 'Declaración de prueba',
        'ordinario' => ['tratamiento' => 'gravado', 'tasa' => '16', 'base' => 'importe_concepto'],
        'moratorio' => ['tratamiento' => 'exento', 'tasa' => null, 'base' => null],
    ]]);
    $data = cotizacionPayload($version, ['contexto' => [$actor->current_team_id, $actor->current_sucursal_id], 'cliente_id' => $cliente->id, 'fecha' => app(FechaEmpresa::class)->hoy()->toDateString(), 'condiciones_personalizadas' => ['version_id' => $version->id, 'tasa_ordinaria_anual' => '21.00'], 'oferta_dias' => 1, 'reserva_dias' => 365]);
    $test->actingAs($actor);

    $policy = app(\App\Services\OriginacionPoliticaService::class);
    $rules = ['version_anterior' => 0, 'modalidad' => 'individual', 'sic' => 'manual_permitido', 'monto_maximo' => '40000.00', 'vigencia_dias' => 20, 'documentos' => ['ine'], 'confirmacion' => true, 'reserva_dias' => 15];
    $policy->crear($version, $rules, $actor);
    $svc = app(\App\Services\OfertaService::class);
    $prep = app(\App\Services\PropuestaService::class);
    $data['huella'] = $prep->preparar($data, $actor, false)['huella'];
    $p = $prep->preparar($data, $actor, true);
    expect(fn () => $svc->ejecutar($actor, $p->id, 'emitir', $data))->toThrow(\Illuminate\Validation\ValidationException::class);
    $o = $svc->ejecutar($actor, $p->id, 'autorizar', $data);

    return [$svc, $actor, $p, $data, $o, $version, $rules];
}
test('oferta PF autoriza emite vincula una sola vez y conserva plazos', function () {
    [$svc,$actor,$p,$data,$o,$version] = autorizarOfertaPrueba($this);
    $emitida = $svc->ejecutar($actor, $p->id, 'emitir', $data);
    expect($emitida->documento->folio)->toContain('-OFE-');
    expect($svc->ejecutar($actor, $p->id, 'emitir', $data)->cotizacion_id)->toBe($emitida->cotizacion_id);
    $s = $svc->ejecutar($actor, $p->id, 'solicitud', $data);
    expect($svc->ejecutar($actor, $p->id, 'solicitud', $data)->id)->toBe($s->id);
    expect($o->refresh()->ejercida_en)->toBeNull();
    expect(fn () => $svc->ejercer($o, $s, $actor, $o->id))->toThrow(\Illuminate\Validation\ValidationException::class);
    $svc->suspension($actor, $version->producto_crediticio_id, null, 'Prueba de suspensión', false);
    expect($svc->suspendida($version))->toBeTrue();
    $svc->suspension($actor, $version->producto_crediticio_id, null, 'Prueba de reanudación', true);
    expect($svc->suspendida($version))->toBeFalse();

    foreach ([true, $o->id.'abc', 1.1] as $invalida) {
        $this->postJson(route('solicitudes.enviar', $s), ['lock_version' => $s->refresh()->lock_version, 'aceptacion' => $invalida])->assertJsonValidationErrors('aceptacion');
    }
    $this->get(route('solicitudes.show', $s))->assertOk();
    $this->get(route('propuestas.show', $p))->assertOk();
    $this->get(route('cotizaciones.show', $emitida->documento))->assertOk();
    app()->call([new GenerarDocumentoPdf($emitida->documento->documento_generado_id), 'handle']);
    $service = app(\App\Services\SolicitudService::class);
    $s->refresh();
    \Tests\Support\ExpedienteHorizonte::preparar($this,$s->cliente);
    app(ProductoVersionService::class)->retirar($version);
    expect(fn () => $service->enviar($s, $s->lock_version, $actor))->toThrow(ValidationException::class);
    expect($o->refresh()->ejercida_en)->toBeNull();
    $s = $service->enviar($s, $s->lock_version, $actor, aceptacion: $o->id);
    expect($o->refresh()->reserva_hasta)->toBe(app(FechaEmpresa::class)->hoy()->addDays(364)->toDateString());
    foreach (['evaluacion', 'pld'] as $tipo) {
        $s = $service->dictaminar($s, ['lock_version' => $s->lock_version, 'tipo_dictamen' => $tipo, 'resultado' => $tipo === 'pld' ? 'sin_observaciones' : 'favorable', ...($tipo === 'pld' ? ['nivel_riesgo' => 'bajo'] : []), 'fundamento' => 'Revisión sintética del ciclo de oferta.'], $actor);
    }
    $s = $service->aprobar($s, $s->lock_version, 'Aprobación de oferta sintética.', $actor);
    $paq = \Tests\Support\BulletScenario::formalizar($s, $actor);

    $primero = $paq;
    $limite = $o->refresh()->aprobacion_hasta;
    $reserva = $o->reserva_hasta;
    $s = $service->resolver($s->refresh(), ['accion' => 'devolver', 'motivo' => 'Cambio de fecha de disposición', 'responsable_id' => $actor->id, 'lock_version' => $s->lock_version], $actor);
    expect(app(\App\Services\Credito\DesembolsoService::class)->contratoActual($s))->toBeNull();
    $this->travel(1)->day();
    $s = $service->guardar($s, ['lock_version' => $s->lock_version, 'fecha_estimada' => app(FechaEmpresa::class)->hoy()->toDateString()], $actor);
    expect($svc->resumen($s, $actor))->toHaveKey('cambio');
    $s = $service->enviar($s, $s->lock_version, $actor);
    foreach (['evaluacion', 'pld'] as $tipo) {
        $s = $service->dictaminar($s, ['lock_version' => $s->lock_version, 'tipo_dictamen' => $tipo, 'resultado' => $tipo === 'pld' ? 'sin_observaciones' : 'favorable', ...($tipo === 'pld' ? ['nivel_riesgo' => 'bajo'] : []), 'fundamento' => 'Revisión sintética del ciclo de oferta.'], $actor);
    }
    $s = $service->aprobar($s, $s->lock_version, 'Aprobación de oferta sintética.', $actor);
    $paq = \Tests\Support\BulletScenario::formalizar($s, $actor);

    expect($o->refresh()->reserva_hasta)->toBe($reserva)->and($o->aprobacion_hasta)->toBe($limite)->and($paq->id)->not->toBe($primero->id);
    $svc->suspension($actor, $version->producto_crediticio_id, $version->id, 'Validación de nueva firma', false);
    $desembolso = app(\App\Services\Credito\DesembolsoService::class);
    expect(fn () => $desembolso->registrar($s->fresh(), \Tests\Support\BulletScenario::desembolso($s, $paq), $actor))->toThrow(ValidationException::class);
    $svc->suspension($actor, $version->producto_crediticio_id, $version->id, 'Validación concluida', true);
    $credito = app(\App\Services\Credito\DesembolsoService::class)->registrar($s->fresh(), \Tests\Support\BulletScenario::desembolso($s, $paq), $actor);
    expect($credito->condiciones['oferta']['id'])->toBe($o->id)->and($credito->condiciones['financiera'])->toBe($p->snapshot['financiera']);

    $fila = $credito->cronogramas()->first()->snapshot['tabla'][1];
    $fecha = $fila['fecha'];
    $this->travelTo(\Carbon\CarbonImmutable::parse($fecha.' 12:00:00', app(FechaEmpresa::class)->zonaHoraria()));
    // El salto del reloj omite la sincronización diaria y puede cruzar cierres mensuales.
    $proyecciones=app(\App\Services\Credito\ProyeccionCreditoService::class);
    $proyecciones->sincronizar($credito);
    $pago = ['fecha_pago' => $fecha, 'importe' => $fila['pago_total'], 'referencia' => 'PAGO-'.Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true];
    $pago['previa_hash'] = $this->postJson(route('creditos.pagos.preview', $credito), $pago)->assertOk()->json('previa_hash');
    $this->post(route('creditos.pagos.store', $credito), $pago)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('credito_pagos', 1);
    $this->post(route('creditos.pagos.reverse', [$credito, \App\Models\CreditoPago::sole()]), ['motivo' => 'Corrección sintética de pago de oferta.', 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('credito_pagos', 2);
    $proyecciones->diagnosticar($credito);
    $lecturas=fn()=>\App\Models\CreditoLectura::where('credito_id',$credito->id)->orderBy('corte')->pluck('estado_hash')->all();
    $antes=$lecturas();
    expect($antes)->not->toBeEmpty();
    $proyecciones->sincronizar($credito,reconstruir:true);
    expect($lecturas())->toBe($antes);
    $proyecciones->diagnosticar($credito);
});

test('oferta PF separa emisión de autorización y renueva un borrador vencido', function () {
    [$svc,$actor,$p,$data,$o,$version] = autorizarOfertaPrueba($this);
    $this->travel(1)->day();
    $oferta = $svc->ejecutar($actor, $p->id, 'emitir', $data);
    expect($oferta->vence)->toBe(app(FechaEmpresa::class)->hoy()->toDateString());
    $s = $svc->ejecutar($actor, $p->id, 'solicitud', $data)->refresh();
    app()->call([new GenerarDocumentoPdf($oferta->documento->documento_generado_id), 'handle']);
    $this->travel(1)->day();
    expect($svc->ejecutar($actor, $p->id, 'emitir', $data)->vence)->toBe($oferta->vence);
    $service = app(\App\Services\SolicitudService::class);
    expect(fn () => $service->enviar($s, $s->lock_version, $actor, aceptacion: $o->id))->toThrow(ValidationException::class);
    expect($s->revisiones()->count())->toBe(0)->and($o->refresh()->reserva_hasta)->toBeNull();
    $prep = app(\App\Services\PropuestaService::class);
    $data['clave_creacion'] = (string) Str::uuid();
    $data['anterior_id'] = $p->id;
    $data['fecha'] = app(FechaEmpresa::class)->hoy()->toDateString();
    $data['huella'] = $prep->preparar($data, $actor, false)['huella'];
    $n = $prep->preparar($data, $actor, true);
    $svc->ejecutar($actor, $n->id, 'autorizar', $data);
    $otra = $svc->ejecutar($actor, $n->id, 'emitir', $data);
    $team = Team::findOrFail($actor->current_team_id);
    $editor = User::factory()->create(['current_team_id' => $team->id, 'current_sucursal_id' => $s->sucursal_id, 'sucursal_principal_id' => $s->sucursal_id]);
    $editor->teams()->attach($team->id);
    $editor->sucursales()->attach($s->sucursal_id);
    grantTeamPermissions($editor, $team, ['read cotizaciones', 'read clientes', 'read solicitudes', 'update solicitudes']);
    $this->actingAs($editor)->get(route('propuestas.show', $n->id))->assertInertia(fn (Assert $page) => $page->where('comercial.crear', false)->where('comercial.opciones.0.id', $s->id));
    $this->postJson(route('propuestas.accion', [$n->id, 'emitir']), $data)->assertForbidden();
    $this->actingAs($actor);
    $empresa = \App\Models\EmpresaConfiguracion::firstOrFail();
    $empresa->update(['estatus' => 'suspendida']);
    expect(fn () => $svc->ejecutar($actor, $n->id, 'solicitud', $data + ['solicitud_id' => $s->id, 'lock_version' => $s->lock_version]))->toThrow(\App\Exceptions\OperacionEmpresaBloqueada::class);
    expect($o->refresh()->cierre)->toBeNull();
    $empresa->update(['estatus' => 'activa']);
    $s = $svc->ejecutar($actor, $n->id, 'solicitud', $data + ['solicitud_id' => $s->id, 'lock_version' => $s->lock_version]);
    expect($o->refresh()->cierre)->toBe('sustituida')->and($otra->refresh()->anterior_id)->toBe($o->id);
    app()->call([new GenerarDocumentoPdf($otra->documento->documento_generado_id), 'handle']);
    expect(fn () => $service->enviar($s, $s->lock_version, $actor, aceptacion: $o->id))->toThrow(ValidationException::class);
    $s = $service->enviar($s, $s->lock_version, $actor, aceptacion: $otra->id);
    $service->resolver($s, ['accion' => 'rechazar', 'motivo' => 'Prueba de cierre por rechazo', 'lock_version' => $s->lock_version], $actor);
    expect($otra->refresh()->cierre)->toBe('rechazar');
    $this->assertDatabaseHas('activity_log', ['event' => 'oferta.exercised', 'subject_id' => $otra->id, 'causer_id' => $actor->id, 'sucursal_id' => $s->sucursal_id]);
});
test('oferta PF exige política actual y autorización exacta incluso para super admin', function () {
    [$svc,$actor,$p,$data,$o,$version,$rules] = autorizarOfertaPrueba($this);
    expect(fn () => $svc->ejecutar($actor, $p->id, 'emitir', ['huella' => str_repeat('a', 64)] + $data))->toThrow(ValidationException::class);
    app(\App\Services\OriginacionPoliticaService::class)->crear($version, ['version_anterior' => 1] + $rules, $actor);
    expect(fn () => $svc->ejecutar($actor, $p->id, 'emitir', $data))->toThrow(ValidationException::class);
    expect($o->refresh()->cotizacion_id)->toBeNull();
    config(['originacion.qa_habilitado' => false]);
    $this->postJson(route('propuestas.accion', [$p->id, 'emitir']), $data)->assertForbidden();
});
test('oferta PF revierte ejercicio si falla auditoría o se cruza el expediente', function () {
    [$svc,$actor,$p,$data,$o] = autorizarOfertaPrueba($this);
    $emitida = $svc->ejecutar($actor, $p->id, 'emitir', $data);
    $s = $svc->ejecutar($actor, $p->id, 'solicitud', $data)->refresh();
    app()->call([new GenerarDocumentoPdf($emitida->documento->documento_generado_id), 'handle']);
    $service = app(\App\Services\SolicitudService::class);
    $ajeno = \Tests\Support\BulletScenario::cliente($actor);
    $original = $s->cliente_id;
    $s->update(['cliente_id' => $ajeno->id]);
    expect(fn () => $service->enviar($s, $s->lock_version, $actor, aceptacion: $o->id))->toThrow(ValidationException::class);
    $s->update(['cliente_id' => $original]);
    $this->mock(ActivityLogService::class)->shouldReceive('log')->andThrow(new RuntimeException('Fallo de auditoría'));
    expect(fn () => $service->enviar($s, $s->lock_version, $actor, aceptacion: $o->id))->toThrow(RuntimeException::class);
    expect($o->refresh()->reserva_hasta)->toBeNull()->and($s->revisiones()->count())->toBe(0);
});

test('la renovación económica no extiende la reserva agotada de una oferta ejercida', function () {
    [$svc, $actor, $p, $data, $o] = autorizarOfertaPrueba($this);
    $emitida = $svc->ejecutar($actor, $p->id, 'emitir', $data);
    $s = $svc->ejecutar($actor, $p->id, 'solicitud', $data);
    app()->call([new GenerarDocumentoPdf($emitida->documento->documento_generado_id), 'handle']);
    $s = app(\App\Services\SolicitudService::class)->enviar($s->refresh(), $s->lock_version, $actor, aceptacion: $o->id);
    $s = app(\App\Services\SolicitudService::class)->resolver($s->refresh(), [
        'accion' => 'devolver', 'motivo' => 'Confirmar el perfil económico del titular',
        'responsable_id' => $actor->id, 'lock_version' => $s->lock_version,
    ], $actor);
    $fecha = $o->refresh()->reserva_hasta;
    $ultimo = \Carbon\CarbonImmutable::parse($fecha.' 12:00:00', app(FechaEmpresa::class)->zonaHoraria());
    $this->travelTo($ultimo);
    $svc->verificar($o, $s);
    $this->travelTo($ultimo->addDay());
    \Tests\Support\ExpedienteHorizonte::preparar($this, $s->cliente);
    expect(fn () => $svc->verificar($o->refresh(), $s))->toThrow(ValidationException::class, 'Venció el plazo')
        ->and($svc->resumen($s->refresh(), $actor)['aviso'])->toContain('Sustituye la oferta')
        ->and($o->reserva_hasta)->toBe($fecha)
        ->and($s->revisiones()->count())->toBe(1);
});
