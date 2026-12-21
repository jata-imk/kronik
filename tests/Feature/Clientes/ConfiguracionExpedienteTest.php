<?php

use App\Models\Cliente;
use App\Services\ConfiguracionExpedienteService;
use App\Services\PendientesExpedienteService;
use App\Services\RenovacionEconomicaService;
use App\Services\SolicitudExpedienteService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    activarEmpresaPrueba();
    $this->actor = actingAsSuperAdmin();
    $this->actingAs($this->actor);
    $this->cliente = Cliente::factory()->create(['sucursal_id' => $this->actor->current_sucursal_id]);
    $this->configuracion = app(ConfiguracionExpedienteService::class);
    $this->publicar = route('admin.configuracion-empresa.expediente');
    $this->datos = ['numero' => 0, 'confirmacion' => true, 'aviso' => 7, 'documental' => 'envio', 'economico' => 'aprobacion',
        'fisica' => ['unidad' => 'anios', 'cantidad' => 1], 'moral' => null, 'retirados' => [], 'nuevos' => ['Carta laboral'],
        'requisitos' => [['tipo' => 'nuevo_0', 'titular' => 'fisica', 'obligatorio' => true, 'modo' => 'plazo', 'plazo' => ['unidad' => 'meses', 'cantidad' => 1]],
            ['tipo' => 'ine', 'titular' => 'fisica', 'obligatorio' => false, 'modo' => 'archivo', 'plazo' => null],
            ['tipo' => 'acta', 'titular' => 'moral', 'obligatorio' => true, 'modo' => 'sin', 'plazo' => null]]];
    $this->archivo = fn () => UploadedFile::fake()->createWithContent('privado.pdf', "%PDF-1.4\n% Documento privado\n%%EOF");
    $this->travelTo(now('America/Mexico_City')->setDate(2028, 2, 22)->setTime(12, 0));
});

test('publica una versión institucional, rechaza concurrencia y preserva el catálogo anterior', function () {
    $this->post($this->publicar, $this->datos)->assertSessionHasNoErrors();
    $actual = $this->configuracion->leer();
    $clave = array_search('Carta laboral', $actual['tipos']);
    expect($actual['numero'])->toBe(1)->and($actual['requisitos'][0]['tipo'])->toBe($clave);
    $this->post($this->publicar, $this->datos)->assertSessionHasErrors('configuracion');
    $this->post($this->publicar, ['numero' => 1, 'nuevos' => [], 'retirados' => [$clave], 'requisitos' => []] + $this->datos)->assertSessionHasNoErrors();
    expect($this->configuracion->leer(1))->toBe($actual)->and($this->configuracion->leer()['retirados'])->toBe([$clave]);
    $this->get(route('admin.configuracion-empresa.index', ['expediente_version' => 1, 'modo' => 'consulta']))->assertOk()->assertInertia(fn ($p) => $p->where('expediente.seleccion.numero', 1));
    $this->get(route('admin.configuracion-empresa.index', ['expediente_version' => 999]))->assertNotFound();
    $this->post(route('clientes.documentos.store', $this->cliente), ['tipo' => 'adicional', 'tipo_institucional' => $clave, 'nombre' => 'Carta laboral', 'archivo' => ($this->archivo)()])->assertSessionHasErrors('archivo');
    $this->post($this->publicar, ['numero' => 2, 'nuevos' => [], 'requisitos' => []] + $this->datos)->assertSessionHasNoErrors();
    assertDomainAudit(['expediente.configuracion.publicada', 'expediente.tipo.creado', 'expediente.tipo.retirado', 'expediente.tipo.reactivado'], $this->actor, $this->actor->current_sucursal_id, ['Carta laboral']);
});

test('la recepción anterior calcula fecha inclusiva con aviso, idempotencia y sustitución sin perder el original', function () {
    $this->post($this->publicar, $this->datos)->assertSessionHasNoErrors();
    $tipo = $this->configuracion->leer()['requisitos'][0]['tipo'];
    $c = $this->cliente;
    $url = route('clientes.documentos.store', $c);
    $req = ['tipo' => 'adicional', 'nombre' => 'Carta laboral', 'tipo_institucional' => $tipo, 'fecha_recepcion' => '2028-01-31', 'operacion' => (string) Str::uuid()];
    for ($i = 0; $i < 2; $i++) {
        $this->post($url, ['archivo' => ($this->archivo)()] + $req)->assertSessionHasNoErrors();
    }
    $primero = $c->documentos()->sole();
    expect($primero->vence_en->toDateString())->toBe('2028-02-29')->and($primero->estado->value)->toBe('validado');
    $leer = fn () => app(PendientesExpedienteService::class)->evaluar($c, ['expediente_version' => 1])[0];
    expect($leer()['estado'])->toBe('Próximo a vencer');
    $this->travel(7)->days();
    expect($leer()['ok'])->toBeTrue();
    $this->travel(1)->days();
    expect($leer()['estado'])->toBe('Vencido')->and($leer()['bloquea_envio'])->toBeTrue();
    $this->post($url, ['archivo' => ($this->archivo)(), 'operacion' => (string) Str::uuid(), 'fecha_recepcion' => '2028-03-01', 'reemplaza_documento_id' => $primero->id] + $req)->assertSessionHasNoErrors();
    expect($primero->fresh()->es_actual)->toBeFalse()->and($leer()['ok'])->toBeTrue();
    Storage::disk('local')->assertExists($primero->path);
    assertDomainAudit(['cliente.documento.received', 'cliente.documento.renovado'], $this->actor, $c->sucursal_id, ['privado.pdf', 'Documento privado']);
});

test('la fecha expresa es obligatoria y el aviso de error es legible', function () {
    $this->post($this->publicar, $this->datos)->assertSessionHasNoErrors();
    $this->post(route('clientes.documentos.store', $this->cliente), ['tipo' => 'ine', 'archivo' => ($this->archivo)()])->assertSessionHasErrors(['vence_en' => 'Indica la fecha de vencimiento del archivo.']);
    $this->post($this->publicar, ['numero' => 1, 'aviso' => -1] + $this->datos)->assertSessionHasErrors('aviso');
    expect(session('errors')->first('aviso'))->not->toContain('validation.');
    Storage::disk('local')->assertDirectoryEmpty('clientes/'.$this->cliente->id.'/documentos');
});

test('renueva datos parciales y confirma sin cambios con historial cifrado y sin actualizar la decisión', function () {
    $this->post($this->publicar, $this->datos)->assertSessionHasNoErrors();
    $c = $this->cliente;
    $perfil = app(RenovacionEconomicaService::class);
    $url = route('clientes.expediente.perfil.update', $c);
    $datos = ['confirmar' => 1, 'configuracion' => 1, 'operacion' => (string) Str::uuid(), 'version_perfil' => $perfil->version($c), 'ocupacion' => 'Actividad reservada',
        'actividad_economica' => null, 'ingresos_mensuales' => '45678.90', 'egresos_mensuales' => null, 'origen_recursos' => null];
    $this->patch($url, $datos)->assertSessionHasNoErrors();
    $this->patch($url, $datos)->assertSessionHasNoErrors();
    $this->patch($url, ['operacion' => (string) Str::uuid()] + $datos)->assertSessionHasErrors('perfil');
    $c->refresh();
    $huella = fn () => app(SolicitudExpedienteService::class)->huella($c, ['expediente_version' => 1]);
    $anterior = $huella();
    $identidad = app(SolicitudExpedienteService::class)->identidad($c);
    $this->travelTo(now('America/Mexico_City')->setDate(2028, 2, 24)->setTime(12, 0));
    $this->patch($url, ['version_perfil' => $perfil->version($c), 'operacion' => (string) Str::uuid()] + $datos)->assertSessionHasNoErrors();
    expect(app(SolicitudExpedienteService::class)->identidad($c))->toEqual($identidad);
    expect($perfil->historial($c))->toHaveCount(2)->and($huella())->toBe($anterior)->and(DB::table('cliente_renovaciones')->value('datos'))->not->toContain('45678');
    $this->post(route('clientes.documentos.store', $c), ['tipo' => 'ine', 'archivo' => ($this->archivo)(), 'vence_en' => '2029-01-01'])->assertSessionHasNoErrors();
    expect($huella())->toBe($anterior);
    assertDomainAudit(['cliente.perfil.renovado', 'cliente.perfil.confirmado'], $this->actor, $c->sucursal_id, ['45678', 'Actividad reservada']);
});

test('un lector ajeno no publica ni confirma y no puede consultar el expediente por identificador', function () {
    $this->actingAs(\App\Models\User::factory()->withPersonalTeam()->create());
    $this->post($this->publicar, $this->datos)->assertForbidden();
    $this->patch(route('clientes.expediente.perfil.update', $this->cliente), ['confirmar' => 1])->assertForbidden();
    $this->get(route('clientes.expediente.show', $this->cliente))->assertForbidden();
    $this->assertDatabaseCount('cliente_renovaciones', 0);
});

test('el listado separa faltantes, revisión económica y vencimientos por fecha civil y actividad', function () {
    $this->post($this->publicar, $this->datos)->assertSessionHasNoErrors();
    $lista = fn ($valor, $n, $todos = 1) => $this->get(route('clientes.expedientes.index', ['pendiente' => $valor, 'inactivos' => $todos]))
        ->assertOk()->assertInertia(fn ($p) => $p->where('clientes.total', $n));
    $lista('faltante', 0, 0);
    $lista('faltante', 1);
    $lista('perfil', 1);
    $this->post(route('clientes.documentos.store', $this->cliente), ['tipo' => 'ine', 'archivo' => ($this->archivo)(), 'vence_en' => '2028-02-22'])->assertSessionHasNoErrors();
    $lista('vence', 1);
    $lista('vencido', 0);
    $this->travel(1)->days();
    $lista('vence', 0);
    $lista('vencido', 1);
    $lista('desconocido', 0);
    $lista('revision', 0);
    $lista('rechazado', 0);
});

test('la política del producto eleva un opcional y mantiene la versión fijada sin cambiar el plazo registrado', function () {
    $this->post($this->publicar, ['aviso' => null, 'documental' => 'desembolso'] + $this->datos)->assertSessionHasNoErrors();
    $svc = app(PendientesExpedienteService::class);
    $foto = ['expediente_version' => 1, 'politica_originacion' => ['condiciones' => ['documentos' => ['ine']]]];
    $items = $svc->evaluar($this->cliente, $foto);
    expect(array_column($items, 'desde'))->toBe([3, 2, 2])->and(array_column($items, 'bloquea_envio'))->toBe([false, false, false]);
    $this->post(route('clientes.documentos.store', $this->cliente), ['tipo' => 'ine', 'archivo' => ($this->archivo)(), 'vence_en' => '2028-02-22'])->assertSessionHasNoErrors();
    $this->post($this->publicar, ['numero' => 1, 'requisitos' => [], 'nuevos' => [], 'fisica' => null] + $this->datos)->assertSessionHasNoErrors();
    expect($svc->evaluar($this->cliente, $foto)[1]['estado'])->toBe('Vigente')
        ->and($svc->evaluar($this->cliente, ['expediente_version' => 2]))->toBe([]);
    $this->travel(1)->days();
    expect($svc->evaluar($this->cliente, $foto)[1]['estado'])->toBe('Vencido');
});

test('dos operadores que abren el mismo faltante no sustituyen en silencio el archivo recibido', function () {
    $cliente = $this->cliente;
    $pendiente = $cliente->documentos()->create(['tipo' => 'ine', 'version' => 1, 'estado' => 'pendiente', 'es_actual' => true]);
    $cargar = fn () => $this->post(route('clientes.documentos.store', $cliente), ['tipo' => 'ine', 'archivo' => ($this->archivo)(),
        'reemplaza_documento_id' => $pendiente->id, 'espera_vacio' => true, 'operacion' => (string) Str::uuid()]);
    $cargar()->assertSessionHasNoErrors();
    $ruta = $pendiente->refresh()->path;
    $cargar()->assertSessionHasErrors('archivo');
    expect($cliente->documentos()->sole()->path)->toBe($ruta);
    Storage::disk('local')->assertExists($ruta);
});

test('el aniversario de un día bisiesto se ajusta al último día disponible', function () {
    expect(ConfiguracionExpedienteService::hasta('2028-02-29', ['unidad' => 'anios', 'cantidad' => 1]))->toBe('2029-02-28');
});

test('el filtro de vigencia desconocida distingue la INE de la titular y la de un aval', function () {
    $this->post(route('clientes.documentos.store', $this->cliente), ['tipo' => 'ine', 'archivo' => ($this->archivo)()])->assertSessionHasNoErrors();
    $this->cliente->documentos()->sole()->update(['configuracion' => null]);
    $configurar = function ($numero, $titular) {
        $this->post($this->publicar, ['numero' => $numero, 'nuevos' => [], 'requisitos' => [
            ['tipo' => 'ine', 'titular' => $titular, 'modo' => 'archivo', 'plazo' => null, 'obligatorio' => true],
        ]] + $this->datos)->assertSessionHasNoErrors();
    };
    $lista = fn ($total) => $this->get(route('clientes.expedientes.index', ['pendiente' => 'desconocido', 'inactivos' => 1]))
        ->assertOk()->assertInertia(fn ($p) => $p->where('clientes.total', $total));
    $configurar(0, 'aval');
    $lista(0);
    $configurar(1, 'representante');
    $lista(0);
    $configurar(2, 'fisica');
    $lista(1);
});
