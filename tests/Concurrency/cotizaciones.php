<?php

// Standalone MariaDB concurrency verification for Increment 08 (Cotizaciones).
require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Contracts\DocumentoPdfRenderer;
use App\Enums\DocumentoGeneradoEstado;
use App\Jobs\GenerarDocumentoPdf;
use App\Models\Cotizacion;
use App\Models\DocumentoGenerado;
use App\Models\EmpresaConfiguracion;
use App\Models\Sucursal;
use App\Models\Team;
use App\Models\User;
use App\Services\CotizacionService;
use App\Services\FechaEmpresa;
use App\Services\ProductoVersionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'mysql'
    || DB::connection()->getDatabaseName() !== 'kronik_test') {
    fwrite(STDERR, "Concurrencia requiere APP_ENV=testing y MariaDB aislada kronik_test. No se modificó información.\n");
    exit(1);
}

try {
    if (in_array($argv[1] ?? null, ['same_key', 'distinct', 'retry_pdf', 'propuesta', 'autorizar', 'emitir', 'solicitud'], true)) {
        $data = json_decode($argv[2], true, flags: JSON_THROW_ON_ERROR);
        $mode = $argv[1];
        $espera = max(0, $data['inicio'] - microtime(true));
        usleep((int) ($espera * 1000000));

        if ($mode === 'retry_pdf') {
            app()->bind(DocumentoPdfRenderer::class, fn () => new class implements DocumentoPdfRenderer
            {
                public function render(string $bodyHtml, ?string $headerHtml = null, ?string $footerHtml = null, array $options = []): string
                {
                    usleep(50000);

                    return "%PDF-1.4\nPDF concurrente ".Str::uuid()."\n%%EOF";
                }
            });
            app()->call([new GenerarDocumentoPdf($data['documento_id']), 'handle']);
            exit(0);
        }

        Queue::fake();
        $actor = User::findOrFail($data['actor']);
        if (in_array($mode, ['autorizar', 'emitir', 'solicitud'], true)) {
            config(['originacion.qa_habilitado' => true]);
            app(\App\Services\OfertaService::class)->ejecutar($actor, $data['id'], $mode, $data['entrada']);
            exit(0);
        }
        if ($mode === 'propuesta') {
            app(\App\Services\PropuestaService::class)->preparar($data['entrada'], $actor, true);
            exit(0);
        }
        $payload = [
            'clave_creacion' => $mode === 'same_key' ? $data['clave'] : (string) Str::uuid(),
            'producto_version_id' => $data['version_id'],
            'monto' => '12000',
            'periodicidad' => 'mensual',
            'plazo' => 6,
            'metodo' => 'cuota_nivelada',
            'fecha' => '2026-01-01',
            'incluir_impuestos' => false,
            'comisiones_opcionales' => [],
        ];
        app(CotizacionService::class)->emitir($payload, $actor);
        exit(0);
    }

    EmpresaConfiguracion::updateOrCreate(['singleton_key' => 'default'], [
        'estatus' => 'activa',
        'tipo_persona' => 'fisica',
        'razon_social' => 'Financiera Concurrencia',
        'rfc' => 'GODE561231GR8',
        'email' => 'concurrencia@example.test',
        'zona_horaria' => 'America/Mexico_City',
    ]);

    $sucursal = Sucursal::create([
        'nombre' => 'Sucursal Cotización Concurrencia',
        'clave' => 'COTC'.strtoupper(Str::random(6)),
        'prefijo_folio' => 'C'.strtoupper(Str::random(7)),
        'activa' => true,
    ]);
    $team = Team::factory()->create(['personal_team' => false, 'activo' => true]);
    $actor = User::factory()->create([
        'is_super_admin' => true,
        'current_team_id' => $team->id,
        'current_sucursal_id' => $sucursal->id,
        'sucursal_principal_id' => $sucursal->id,
    ]);
    $actor->sucursales()->attach($sucursal->id);

    $prodSvc = app(ProductoVersionService::class);
    $producto = $prodSvc->crear([
        'clave' => 'COT-CONC-'.strtoupper(Str::random(4)),
        'nombre' => 'Producto Concurrencia Cotización',
        'descripcion' => 'Prueba de concurrencia',
        'version' => [
            'monto_minimo' => '5000.00',
            'monto_maximo' => '100000.00',
            'tasa_ordinaria_anual' => '30.00',
            'tasa_moratoria_anual' => '60.00',
            'dias_gracia_mora' => 3,
            'cat_aplica' => true,
            'cat_no_aplica_motivo' => null,
            'vigente_desde' => null,
            'periodicidades' => [['periodicidad' => 'mensual', 'plazo_minimo' => 3, 'plazo_maximo' => 24, 'plazo_predeterminado' => 12]],
            'reglas' => ['metodos_amortizacion' => ['cuota_nivelada', 'capital_fijo'], 'permite_prepago_parcial' => true, 'permite_liquidacion_anticipada' => true, 'monto_minimo_prepago' => '500.00', 'aplicacion_prepago' => 'reducir_plazo'],
            'fiscalidad' => [
                'uso' => 'institucional', 'referencia' => 'Escenario sintético',
                'ordinario' => ['tratamiento' => 'gravado', 'tasa' => '16', 'base' => 'importe_concepto'],
                'moratorio' => ['tratamiento' => 'exento', 'tasa' => null, 'base' => null],
            ],
            'comisiones' => [],
        ],
    ], $actor->id);
    $version = $prodSvc->activar($producto->versiones()->sole(), app(FechaEmpresa::class)->hoy()->toDateString());

    app(\App\Services\OriginacionPoliticaService::class)->crear($version, [
        'version_anterior' => 0, 'modalidad' => 'individual', 'sic' => 'manual_permitido',
        'monto_maximo' => '40000.00', 'vigencia_dias' => 20, 'reserva_dias' => 10,
        'documentos' => ['ine'], 'confirmacion' => true,
    ], $actor);
    $persona = \App\Models\Persona::create(['tipo_persona' => 'fisica', 'nombre' => 'PF Sintética']);
    $cliente = \App\Models\Cliente::factory()->create(['sucursal_id' => $sucursal->id]);
    $cliente->forceFill(['persona_id' => $persona->id])->save();
    $entrada = [
        'contexto' => [$team->id, $sucursal->id], 'cliente_id' => $cliente->id,
        'clave_creacion' => (string) Str::uuid(), 'producto_version_id' => $version->id,
        'monto' => '12000', 'plazo' => 6, 'periodicidad' => 'mensual', 'metodo' => 'cuota_nivelada',
        'fecha' => '2026-01-01', 'oferta_dias' => 30,
    ];
    $entrada['huella'] = app(\App\Services\PropuestaService::class)->preparar($entrada, $actor, false)['huella'];
    $args = json_encode(['inicio' => microtime(true) + 1.5, 'actor' => $actor->id, 'entrada' => $entrada], JSON_THROW_ON_ERROR);
    $procesos = [];
    foreach (range(1, 3) as $i) {
        $proceso = new Process([PHP_BINARY, __FILE__, 'propuesta', $args], base_path());
        $proceso->start();
        $procesos[] = $proceso;
    }
    foreach ($procesos as $proceso) {
        if ($proceso->wait() !== 0) {
            throw new RuntimeException($proceso->getErrorOutput());
        }
    }
    $guardada = \App\Models\Propuesta::where('sucursal_id', $sucursal->id)->sole();
    DB::table('activity_log')->where('event', 'propuesta.prepared')->where('subject_id', $guardada->id)->sole();

    // 1. 6 procesos paralelos con la misma clave_creacion -> 1 sola cotización y 1 solo folio COT.
    $claveCompartida = (string) Str::uuid();
    $inicio = microtime(true) + 1.5;
    $procesos = [];
    for ($i = 0; $i < 6; $i++) {
        $p = new Process([PHP_BINARY, __FILE__, 'same_key', json_encode([
            'actor' => $actor->id, 'version_id' => $version->id, 'clave' => $claveCompartida, 'inicio' => $inicio,
        ], JSON_THROW_ON_ERROR)], base_path());
        $p->setTimeout(60);
        $p->start();
        $procesos[] = $p;
    }
    foreach ($procesos as $p) {
        if ($p->wait() !== 0) {
            fwrite(STDERR, $p->getErrorOutput());
            throw new RuntimeException('Falló concurrencia de idempotencia en cotizaciones.');
        }
    }
    if (Cotizacion::where('sucursal_id', $sucursal->id)->count() !== 1) {
        throw new RuntimeException('La misma clave_creacion concurrente debe emitir una única cotización.');
    }

    // 2. 6 usuarios distintos emiten simultáneamente en la misma sucursal -> 6 folios COT consecutivos (2..7).
    $inicio2 = microtime(true) + 1.5;
    $procesos2 = [];
    for ($i = 0; $i < 6; $i++) {
        $u = User::factory()->create([
            'is_super_admin' => true,
            'current_team_id' => $team->id,
            'current_sucursal_id' => $sucursal->id,
            'sucursal_principal_id' => $sucursal->id,
        ]);
        $u->sucursales()->attach($sucursal->id);
        $p = new Process([PHP_BINARY, __FILE__, 'distinct', json_encode([
            'actor' => $u->id, 'version_id' => $version->id, 'inicio' => $inicio2,
        ], JSON_THROW_ON_ERROR)], base_path());
        $p->setTimeout(60);
        $p->start();
        $procesos2[] = $p;
    }
    foreach ($procesos2 as $p) {
        if ($p->wait() !== 0) {
            fwrite(STDERR, $p->getErrorOutput());
            throw new RuntimeException('Falló concurrencia de emisiones paralelas en cotizaciones.');
        }
    }

    $folios = Cotizacion::where('sucursal_id', $sucursal->id)->orderBy('folio')->pluck('folio')->all();
    $esperados = array_map(fn ($n) => $sucursal->prefijo_folio.'-COT-'.str_pad((string) $n, 6, '0', STR_PAD_LEFT), range(1, 7));
    if ($folios !== $esperados) {
        throw new RuntimeException('Los folios COT concurrentes deben ser consecutivos y únicos (1..7).');
    }

    // 3. Dos workers concurrentes sobre el mismo DocumentoGenerado conservan un único archivo_hash inmutable.
    $cot = Cotizacion::where('sucursal_id', $sucursal->id)->orderBy('id')->firstOrFail();
    $inicio3 = microtime(true) + 1.2;
    $w1 = new Process([PHP_BINARY, __FILE__, 'retry_pdf', json_encode(['documento_id' => $cot->documento_generado_id, 'inicio' => $inicio3], JSON_THROW_ON_ERROR)], base_path());
    $w2 = new Process([PHP_BINARY, __FILE__, 'retry_pdf', json_encode(['documento_id' => $cot->documento_generado_id, 'inicio' => $inicio3], JSON_THROW_ON_ERROR)], base_path());
    $w1->setTimeout(60);
    $w2->setTimeout(60);
    $w1->start();
    $w2->start();
    if ($w1->wait() !== 0 || $w2->wait() !== 0) {
        fwrite(STDERR, $w1->getErrorOutput().$w2->getErrorOutput());
        throw new RuntimeException('Falló concurrencia de generación PDF de cotización.');
    }
    $doc = DocumentoGenerado::findOrFail($cot->documento_generado_id);
    if ($doc->estado !== DocumentoGeneradoEstado::Generado || ! $doc->archivo_hash
        || ! hash_equals($doc->archivo_hash, hash_file('sha256', \Illuminate\Support\Facades\Storage::disk($doc->disk)->path($doc->path)))) {
        throw new RuntimeException('El PDF original generado en concurrencia debe conservar un archivo consistente con su huella.');
    }

    $probar = static function ($guardada, array $entrada) use ($actor): void {
        foreach (['autorizar', 'emitir', 'solicitud'] as $modo) {
            $args = json_encode(['inicio' => microtime(true) + 1, 'id' => $guardada->id, 'actor' => $actor->id, 'entrada' => $entrada], JSON_THROW_ON_ERROR);
            $procesos = [];
            foreach (range(1, 2) as $i) {
                $proceso = new Process([PHP_BINARY, __FILE__, $modo, $args], base_path());
                $proceso->start();
                $procesos[] = $proceso;
            }
            foreach ($procesos as $proceso) {
                if ($proceso->wait() !== 0) {
                    throw new RuntimeException($proceso->getErrorOutput());
                }
            }
        }
        $o = \App\Models\Oferta::where('propuesta_id', $guardada->id)->sole();
        if (! $o->solicitud_id || ! $o->cotizacion_id || $o->ejercida_en) {
            throw new RuntimeException('Falló la continuidad de la oferta concurrente.');
        }
        DB::table('activity_log')->where('event', 'oferta.linked')->where('subject_id', $o->id)->sole();
        if (\App\Models\Solicitud::findOrFail($o->solicitud_id)->persona_id !== $guardada->persona_id) {
            throw new RuntimeException('La oferta no corresponde a la acreditada.');
        }
    };
    $probar($guardada, $entrada);

    // Comprobar ambas vías bajo las mismas carreras, cada una con su propia identidad.
    config(['originacion.qa_habilitado' => true]);
    app(\App\Services\OriginacionPoliticaService::class)->crear($version, [
        'version_anterior' => 1, 'modalidad' => 'individual', 'sic' => 'manual_permitido', 'pm_manual' => true,
        'monto_maximo' => '40000.00', 'vigencia_dias' => 20, 'reserva_dias' => 10,
        'documentos' => ['ine'], 'confirmacion' => true,
    ], $actor);
    $pm = \App\Models\Persona::create(['tipo_persona' => 'moral', 'nombre' => 'Empresa concurrente QA']);
    $empresa = \App\Models\Cliente::factory()->create(['sucursal_id' => $sucursal->id]);
    $empresa->forceFill(['persona_id' => $pm->id])->save();
    $empresa->datosFiscales()->create(['tipo_persona' => 'moral', 'razon_social' => $pm->nombre, 'rfc' => 'XAXX010101000']);
    $datosPm = ['cliente_id' => $empresa->id, 'clave_creacion' => (string) Str::uuid()] + $entrada;
    $preparar = app(\App\Services\PropuestaService::class);
    $datosPm['huella'] = $preparar->preparar($datosPm, $actor, false)['huella'];
    $propuestaPm = $preparar->preparar($datosPm, $actor, true);
    $probar($propuestaPm, $datosPm);

    fwrite(STDOUT, "Concurrencia MariaDB de cotizaciones aprobada: idempotencia única, 7 folios COT consecutivos y PDF original inmutable.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage()."\n");
    exit(1);
}
