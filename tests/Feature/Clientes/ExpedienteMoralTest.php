<?php

use App\Models\Activity;
use App\Services\FechaEmpresa;
use Tests\Support\BulletScenario;
use Illuminate\Support\Str;
use App\Models\Cliente;
use App\Models\Persona;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['identidad-clientes.escritura_habilitada' => true]);
    $this->actingAs($this->actor = actingAsSuperAdmin());
    $this->datos = Arr::only(clientePayload(clienteFiscalCatalogs(), [
        'tipo_persona' => 'moral', 'regimen_fiscal_id' => null, 'rfc' => 'XAXX010101000', 'razon_social' => 'Sociedad Sintética',
    ]), ['email', 'telefono', 'direcciones', 'datos_fiscales']);
    unset($this->datos['datos_fiscales']['curp']);
    $this->participante = ['nombre' => 'Representante de prueba', 'tipo_persona' => 'fisica', 'rol' => 'representante'];
    Storage::fake('local');
});

function altaPmPrueba(array $datos): Cliente
{
    test()->postJson(route('api.clientes.store'), $datos)->assertCreated()->assertJsonPath('data.nombre_completo', $datos['datos_fiscales']['razon_social']);

    return Cliente::latest('id')->first();
}

function vinculoPmPrueba(Cliente $pm, array $datos): int
{
    $busqueda = test()->postJson(route('clientes.moral', [$pm, 'buscar']), $datos)->assertOk()->json();
    test()->postJson(route('clientes.moral', [$pm, 'participacion']), $datos + [
        'persona_id' => $busqueda['candidatos'][0]['id'] ?? null, 'revision' => $busqueda['revision'],
    ])->assertRedirect();

    return DB::table('cliente_participaciones')->max('id');
}

function archivoPmPrueba(string $clase, ?int $titular = null): array
{
    return ['tipo' => 'adicional', 'clase_pm' => $clase, 'participacion_id' => $titular, 'nombre' => 'Prueba',
        'archivo' => UploadedFile::fake()->createWithContent('prueba.pdf', "%PDF-1.4\n% prueba\n%%EOF")];
}

test('alta empresarial sin campos de PF y edición sin reconversión ni pérdida de domicilios', function () {
    $datos = $this->datos;
    unset($datos['datos_fiscales']['razon_social']);
    $this->postJson(route('clientes.store'), $datos)->assertJsonValidationErrors('datos_fiscales.razon_social')->assertDontSee('validation.');
    $this->datos['direcciones'][] = ['tipo' => 'operativo'] + $this->datos['direcciones'][0];
    $pm = altaPmPrueba($this->datos);
    expect($pm->primer_nombre)->toBeNull()->and($pm->sexo)->toBeNull()->and($pm->datosFiscales->curp)->toBeNull()
        ->and($pm->documentos)->toBeEmpty()->and($pm->direcciones)->toHaveCount(2);
    $this->patchJson(route('api.clientes.update', $pm), ['datos_fiscales' => ['tipo_persona' => 'fisica']])->assertJsonValidationErrors('datos_fiscales.tipo_persona');
    $this->patchJson(route('api.clientes.update', $pm), ['nombre_comercial' => 'Ejemplo'])->assertOk();
    expect($pm->fresh()->nombre_comercial)->toBe('Ejemplo');
});

test('representante reutilizable, doble rol y porcentajes declarados sin apertura de expediente personal', function () {
    $pm = altaPmPrueba($this->datos);
    $otra = altaPmPrueba($this->datos);
    $consulta = $this->postJson(route('clientes.moral', [$pm, 'buscar']), $this->participante)->json();
    vinculoPmPrueba($pm, $this->participante);
    $this->postJson(route('clientes.moral', [$pm, 'participacion']), $this->participante + ['revision' => $consulta['revision']])->assertJsonValidationErrors('revision');
    vinculoPmPrueba($otra, $this->participante);
    vinculoPmPrueba($otra, ['rol' => 'accionista', 'porcentaje' => 20] + $this->participante);
    expect(Cliente::count())->toBe(2)->and(Persona::count())->toBe(3)
        ->and(DB::table('cliente_participaciones')->distinct()->count('persona_id'))->toBe(1);
    assertDomainAudit(['cliente.participacion.creada'], $this->actor, $pm->sucursal_id, ['Representante de prueba']);
});

test('el acta validada acredita a varios representantes y conserva versiones sin reasignar poderes', function () {
    $pm = altaPmPrueba($this->datos);
    $this->postJson(route('clientes.moral', [$pm, 'constitucion']), ['fecha' => '2010-01-01', 'lugar' => 'México', 'sin_socios' => true])->assertRedirect();
    $this->post(route('clientes.documentos.store', $pm), archivoPmPrueba('acta'))->assertSessionHasNoErrors();
    $doc = $pm->documentos()->sole();
    foreach (['Una', 'Otra'] as $nombre) {
        $id = vinculoPmPrueba($pm, ['nombre' => $nombre] + $this->participante);
        $this->postJson(route('clientes.moral', [$pm, 'poder']), ['participacion_id' => $id, 'documento_id' => $doc->id, 'desde' => '2020-01-01', 'facultades' => 'Actos de administración'])->assertRedirect();
    }
    $url = route('clientes.expediente.show', $pm);
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('sociedad.estado', 'Integrado con avisos'));
    expect($doc->fresh()->estado->value)->toBe('validado');
    $this->postJson(route('clientes.moral', [$pm, 'finalizar-participacion']), ['id' => $id])->assertRedirect();
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('sociedad.estado', 'Integrado con avisos')->has('sociedad.poderes', 2)->where('sociedad.poderes.0.vigente', false));
    $this->post(route('clientes.documentos.store', $pm), archivoPmPrueba('acta') + ['reemplaza_documento_id' => $doc->id])->assertSessionHasNoErrors();
    $this->get($url)->assertInertia(fn (Assert $p) => $p->where('sociedad.estado', 'Incompleto'));
    expect($doc->fresh()->es_actual)->toBeFalse()->and(DB::table('cliente_poderes')->where('documento_id', $doc->id)->count())->toBe(2);
    assertDomainAudit(['cliente.constitucion.actualizada', 'cliente.poder.creado', 'cliente.participacion.finalizada'], $this->actor, $pm->sucursal_id, ['Actos de administración']);
});

test('la sustitución no cruza titulares y el acceso directo exige permiso de edición', function () {
    $pm = altaPmPrueba($this->datos);
    $a = vinculoPmPrueba($pm, $this->participante);
    $b = vinculoPmPrueba($pm, ['nombre' => 'Otra persona'] + $this->participante);
    $url = route('clientes.documentos.store', $pm);
    $this->post($url, archivoPmPrueba('identificacion', $a))->assertSessionHasNoErrors();
    $doc = $pm->documentos()->sole();
    $this->post($url, archivoPmPrueba('identificacion', $b) + ['reemplaza_documento_id' => $doc->id])->assertSessionHasErrors('archivo');
    expect($doc->fresh()->es_actual)->toBeTrue();
    $this->actor->forceFill(['is_super_admin' => false])->save();
    $this->postJson(route('clientes.moral', [$pm, 'finalizar-participacion']), ['id' => $a])->assertForbidden();
    $this->postJson(route('clientes.moral', [$pm, 'buscar']), $this->participante)->assertForbidden();
});

test('consulta desde vinculada sin editar ni extender acceso a personas relacionadas', function () {
    $pm = altaPmPrueba($this->datos);
    $rol = vinculoPmPrueba($pm, $this->participante);
    $lector = actingAsSuperAdmin();
    $lector->forceFill(['is_super_admin' => false])->save();
    grantTeamPermissions($lector, $lector->currentTeam, ['read clientes', 'update clientes']);
    $this->actingAs($lector);
    $url = route('clientes.expediente.show', [$pm, 'pestana' => 'sociedad']);
    $this->get($url)->assertForbidden();
    \App\Services\SucursalesPersona::vincular($pm->persona_id, $lector->current_sucursal_id);
    $this->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->where('can.update', false)->where('sociedad.participantes.0.id', $rol));
    $this->postJson(route('clientes.moral', [$pm, 'finalizar-participacion']), ['id' => $rol])->assertForbidden();
    expect(DB::table('persona_sucursal')->where('persona_id', DB::table('cliente_participaciones')->find($rol)->persona_id)->exists())->toBeFalse();
});

test('la falla de auditoría revierte la nueva identidad y su relación', function () {
    $pm = altaPmPrueba($this->datos);
    $revision = $this->postJson(route('clientes.moral', [$pm, 'buscar']), $this->participante)->json('revision');
    $this->mock(\App\Services\ActivityLogService::class)->shouldReceive('log')->once()->andReturnNull();
    $this->postJson(route('clientes.moral', [$pm, 'participacion']), $this->participante + ['revision' => $revision])->assertStatus(503);
    expect(Persona::count())->toBe(1)->and(DB::table('cliente_participaciones')->count())->toBe(0);
});

test('valida vigencia inclusiva, finalización de poder y ausencia de escrituras repetidas', function () {
    $pm = altaPmPrueba($this->datos);
    $id = vinculoPmPrueba($pm, $this->participante);
    $this->post(route('clientes.documentos.store', $pm), archivoPmPrueba('poder', $id))->assertSessionHasNoErrors();
    $doc = $pm->documentos()->sole();
    expect($doc->fresh()->estado->value)->toBe('validado');
    $hoy = app(\App\Services\FechaEmpresa::class)->hoy();
    $datos = ['participacion_id' => $id, 'documento_id' => $doc->id, 'desde' => $hoy->toDateString(), 'hasta' => $hoy->toDateString(), 'facultades' => 'Facultad de prueba'];
    $url = route('clientes.moral', [$pm, 'poder']);
    $this->postJson($url, $datos)->assertRedirect();
    $this->postJson($url, $datos)->assertJsonValidationErrors('documento_id');
    $this->postJson($url, ['hasta' => '2010-01-01'] + $datos)->assertJsonValidationErrors('hasta')->assertDontSee('validation.');
    $doc->refresh()->setAttribute('archivo_disponible', true);
    $doc->setAttribute('fecha_vencida', false);
    $pm->setRelation('documentos', collect([$doc]));
    $servicio = app(\App\Services\IntegracionMoralService::class);
    expect($servicio->leer($pm, $hoy->toDateString())['poderes']->first()->acreditado)->toBeTrue()
        ->and($servicio->leer($pm, $hoy->copy()->addDay()->toDateString())['poderes']->first()->acreditado)->toBeFalse();
    $this->postJson(route('clientes.moral', [$pm, 'finalizar-poder']), ['id' => DB::table('cliente_poderes')->value('id')])->assertRedirect();
    assertDomainAudit(['cliente.poder.finalizado'], $this->actor, $pm->sucursal_id, ['Facultad de prueba']);
});

test('la edición de una PM legada no atribuye datos físicos ni destruye la evidencia anterior', function () {
    $pm = altaPmPrueba($this->datos);
    $pm->update(['primer_nombre' => 'Nombre legado', 'sexo' => 'femenino']);
    $pm->datosFiscales()->update(['curp' => 'CURP LEGADA']);
    $this->patchJson(route('api.clientes.update', $pm), ['primer_nombre' => 'Nuevo', 'datos_fiscales' => ['curp' => 'nueva', 'razon_social' => 'Empresa regularizada']])
        ->assertOk()->assertJsonPath('data.primer_nombre', null)->assertJsonPath('data.datos_fiscales.curp', null);
    expect($pm->fresh()->primer_nombre)->toBe('Nombre legado')->and($pm->fresh()->datosFiscales->curp)->toBe('CURP LEGADA');
    $this->getJson(route('api.clientes.index', ['buscar' => 'regularizada']))->assertOk()->assertJsonPath('data.0.nombre_completo', 'Empresa regularizada');
});

test('no crea participaciones si se desactivó la escritura institucional', function () {
    $pm = altaPmPrueba($this->datos);
    $revision = $this->postJson(route('clientes.moral', [$pm, 'buscar']), $this->participante)->json('revision');
    config(['identidad-clientes.escritura_habilitada' => false]);
    $this->postJson(route('clientes.moral', [$pm, 'participacion']), $this->participante + ['revision' => $revision])
        ->assertJsonValidationErrors('persona_id')->assertDontSee('validation.');
    expect(Persona::count())->toBe(1)->and(DB::table('cliente_participaciones')->count())->toBe(0);
});

test('el contacto de una participación conserva y distingue el prefijo', function () {
    $pm = altaPmPrueba($this->datos);
    $datos = $this->participante + ['telefono' => '1234567890', 'codigo_pais' => '52'];
    $buscar = route('clientes.moral', [$pm, 'buscar']);
    $this->postJson($buscar, ['codigo_pais' => 52, 'telefono' => '123456789012345'] + $datos)
        ->assertJsonValidationErrors('codigo_pais')->assertDontSee('validation.');
    $this->postJson($buscar, ['telefono' => 123456789012345] + $datos)
        ->assertJsonValidationErrors('telefono')->assertDontSee('validation.');
    $id = vinculoPmPrueba($pm, $datos);
    expect(DB::table('cliente_participaciones')->find($id)->codigo_pais)->toBe('+52');
    $url = route('clientes.moral', [$pm, 'buscar']);
    $this->postJson($url, ['nombre' => 'Otra', 'codigo_pais' => '+1'] + $datos)->assertJsonCount(0, 'candidatos');
    $this->postJson($url, ['nombre' => 'Otra', 'codigo_pais' => '+52'] + $datos)->assertJsonCount(1, 'candidatos');
});

test('exige clase en altas documentales y advierte sobre régimen legado incompatible', function () {
    $pm = altaPmPrueba($this->datos);
    $this->post(route('clientes.documentos.store', $pm), Arr::except(archivoPmPrueba('otro'), 'clase_pm'))->assertSessionHasErrors('clase_pm');
    expect($pm->documentos()->count())->toBe(0);
    $pm->datosFiscales()->update(['regimen_fiscal_id' => DB::table('regimenes_fiscales')->where('moral', false)->value('id')]);
    $this->get(route('clientes.expediente.show', $pm))->assertInertia(fn (Assert $p) => $p->where('sociedad.avisos', fn ($avisos) => collect($avisos)->contains('Régimen fiscal pendiente')));
});

test('guardar datos notariales iguales con otro orden no duplica auditoría', function () {
    $pm = altaPmPrueba($this->datos);
    $url = route('clientes.moral', [$pm, 'constitucion']);
    $this->postJson($url, ['figura' => 'SA', 'giro' => 'Servicios'])->assertRedirect();
    DB::table('cliente_constituciones')->update(['datos' => '{ "giro": "Servicios", "figura": "SA", "folio": null }']);
    $this->postJson($url, ['figura' => 'SA', 'giro' => 'Servicios'])->assertRedirect();
    expect(Activity::where('event', 'cliente.constitucion.actualizada')->count())->toBe(1);
});

test('la ampliación de prefijo conserva participantes previos en SQLite', function () {
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('La prueba de cambio de esquema requiere DDL transaccional.');
    }
    $pm = altaPmPrueba($this->datos);
    $id = vinculoPmPrueba($pm, $this->participante);
    $migration = require database_path('migrations/2026_12_18_121000_prefijo_participaciones.php');
    $migration->down();
    $migration->up();
    $fila = DB::table('cliente_participaciones')->find($id);
    expect($fila->nombre)->toBe($this->participante['nombre'])->and($fila->codigo_pais)->toBeNull();
});

test('envía PM integrada con RFC genérico y bloquea expediente incompleto', function () {
    activarEmpresaPrueba();
    $pm = altaPmPrueba($this->datos);
    $this->postJson(route('clientes.moral', [$pm, 'constitucion']), ['fecha' => '2010-01-01', 'lugar' => 'México', 'sin_socios' => true])->assertRedirect();
    $this->post(route('clientes.documentos.store', $pm), archivoPmPrueba('acta'))->assertSessionHasNoErrors();
    $doc = $pm->documentos()->sole();
    foreach (['Una', 'Otra'] as $nombre) {
        $id = vinculoPmPrueba($pm, ['nombre' => $nombre] + $this->participante);
        $this->postJson(route('clientes.moral', [$pm, 'poder']), ['participacion_id' => $id, 'documento_id' => $doc->id, 'desde' => '2020-01-01', 'facultades' => 'Actos de administración'])->assertRedirect();
    }
    $datos = solicitudDatos($pm, solicitudProducto($this->actor->id));
    $this->post(route('solicitudes.store'), $datos)->assertSessionHasNoErrors();
    $solicitud = \App\Models\Solicitud::sole();
    $doc->update(['estado'=>'recibido','configuracion'=>null]);
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasErrors('expediente');
    $this->patchJson(route('clientes.documentos.estado.update',[$pm,$doc]),['estado'=>'validado'])->assertRedirect();
    expect($solicitud->revisiones()->count())->toBe(0);
    expect($doc->fresh()->estado->value)->toBe('validado');
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => 0])->assertSessionHasNoErrors();
    expect($solicitud->revisiones()->sole()->snapshot['avisos_expediente'])->toContain('RFC genérico: identidad fiscal propia pendiente.');
});

test('firmante seleccionado representa solo a su empresa y no asume aval',function(){
 activarEmpresaPrueba();
 $pm=altaPmPrueba($this->datos);
 $this->postJson(route('clientes.moral',[$pm,'constitucion']),['fecha'=>'2010-01-01','lugar'=>'México','sin_socios'=>true])->assertRedirect();
 $this->post(route('clientes.documentos.store',$pm),archivoPmPrueba('acta'))->assertSessionHasNoErrors();
 $doc=$pm->documentos()->sole();
 $id=vinculoPmPrueba($pm,$this->participante);
 $this->postJson(route('clientes.moral',[$pm,'poder']),['participacion_id'=>$id,'documento_id'=>$doc->id,'desde'=>'2020-01-01','facultades'=>'Administración'])->assertRedirect();
 expect($doc->fresh()->estado->value)->toBe('validado');
 $this->post(route('solicitudes.store'),solicitudDatos($pm,solicitudProducto($this->actor->id)))->assertSessionHasNoErrors();
 $s=\App\Models\Solicitud::whereClienteId($pm->id)->sole();
 $p=$this->getJson(route('participantes.opciones',$s))->assertOk()->json('poderes.0');
 $this->post(route('participantes.guardar',$s),['rol'=>'representante','poder_id'=>$p['id'],'persona_id'=>$p['persona_id'],'documento_id'=>$doc->id,'lock_version'=>0])->assertSessionHasNoErrors();
 $this->post(route('solicitudes.enviar',$s),['lock_version'=>1])->assertSessionHasNoErrors();
 $foto=$s->revisiones()->sole()->snapshot;
 expect(array_column($foto['participantes'],'rol'))->toBe(['representante'])->and($foto['acreditada']['persona_id'])->toBe($pm->persona_id);
});

test('crédito PM conserva representación conjunta, respaldos, evidencia, firma y cartera', function (bool $oferta,bool $sic) {
    $this->withoutVite();
    activarEmpresaPrueba();
    BulletScenario::habilitar();
    BulletScenario::pdfSintetico();
    \Illuminate\Support\Facades\Queue::fake();
    $actor = $this->actor;
    $this->datos['datos_fiscales']['razon_social'] = 'Transportes del Sureste';
    $pm = altaPmPrueba($this->datos);
    $this->postJson(route('clientes.moral', [$pm, 'constitucion']), ['fecha'=>'2010-01-01','lugar'=>'México'])->assertRedirect();
    $archivo = function ($clase) use ($pm) {
        $this->post(route('clientes.documentos.store',$pm),archivoPmPrueba($clase))->assertSessionHasNoErrors();
        $doc = $pm->documentos()->latest('id')->first();
        expect($doc->fresh()->estado->value)->toBe('validado');
        return $doc;
    };
    \Tests\Support\ExpedienteHorizonte::preparar($this,$pm);
    $acta = $archivo('acta');
    foreach (['Juan','María'] as $nombre) {
        $id = vinculoPmPrueba($pm,['nombre'=>$nombre]+$this->participante);
        $this->postJson(route('clientes.moral',[$pm,'poder']),['participacion_id'=>$id,'documento_id'=>$acta->id,'desde'=>'2020-01-01','facultades'=>'Facultades verificadas en QA'])->assertRedirect();
    }
    $version = solicitudProducto($actor->id, true, true);
    $politica = app(\App\Services\OriginacionPoliticaService::class);
    $politica->crear($version, ($sic?['pm_via'=>'sic','pm_sin_historial'=>'bloquear']:['pm_manual'=>true])+['documentos_pm'=>['composicion'],'respaldos'=>['aval'],'reserva_dias'=>30]+politicaSolicitudDatos(), $actor);
    $datos = solicitudDatos($pm,$version);
    $datos['fecha_estimada'] = app(FechaEmpresa::class)->hoy()->toDateString();
    $o = null;
    if ($oferta) {
        $data = ['clave_creacion'=>(string) Str::uuid(),'contexto'=>[$actor->current_team_id,$actor->current_sucursal_id],'cliente_id'=>$pm->id,
            'fecha'=>$datos['fecha_estimada'],'oferta_dias'=>30,'reserva_dias'=>30,'comisiones_opcionales'=>[]]+Arr::only($datos,['monto','metodo','plazo','periodicidad','producto_version_id']);
        $prep = app(\App\Services\PropuestaService::class);
        $data['huella'] = $prep->preparar($data,$actor,false)['huella'];
        $p = $prep->preparar($data,$actor,true);
        $svc = app(\App\Services\OfertaService::class);
        $svc->ejecutar($actor,$p->id,'autorizar',$data);
        $o = $svc->ejecutar($actor,$p->id,'emitir',$data+['mostrar_nombre_pdf'=>false]);
        expect($o->documento->nombre_visible_pdf)->toBe('Transportes del Sureste');
        app()->call([new \App\Jobs\GenerarDocumentoPdf($o->documento->documento_generado_id),'handle']);
        $s = $svc->ejecutar($actor,$p->id,'solicitud',$data);
        expect($svc->ejecutar($actor,$p->id,'solicitud',$data)->id)->toBe($s->id);
    } else {
        $this->post(route('solicitudes.store'),$datos)->assertSessionHasNoErrors();
        $s = \App\Models\Solicitud::sole();
    }
    $lock = fn()=>['lock_version'=>$s->refresh()->lock_version];
    $enviar = fn(bool $confirma=true)=>$this->post(route('solicitudes.enviar',$s),$lock()+['facultades'=>$confirma,'aceptacion'=>$o?->id]);
    $enviar()->assertSessionHasErrors('facultades');
    expect($o?->refresh()->ejercida_en)->toBeNull();
    foreach ($this->getJson(route('participantes.opciones',$s))->assertOk()->json('poderes') as $poder) {
        $this->post(route('participantes.guardar',$s),$lock()+['rol'=>'representante','poder_id'=>$poder['id'],'persona_id'=>$poder['persona_id'],'documento_id'=>$acta->id])->assertSessionHasNoErrors();
    }
    $enviar(false)->assertSessionHasErrors('facultades');
    $enviar()->assertSessionHasNoErrors();
    $reserva = $o?->refresh()->reserva_hasta;
if($sic){
    config(['sic.qa_habilitado'=>true,'sic.api_key'=>'QA-FAKE','sic.sandbox'=>true,'originacion.aprobaciones_habilitadas'=>true]);
    $this->seed(\Database\Seeders\SicsSeeder::class);
    $cliente=$pm->fresh();
    $consent=app(\App\Services\ClienteConsentimientoSicService::class)->store($cliente,['medio'=>'firma_autografa','otorgado_en'=>now()->subMinute()->toISOString(),'poderes'=>[$poder['id']]],\Illuminate\Http\UploadedFile::fake()->create('firma.pdf',10,'application/pdf'),$actor);
    $service=app(\App\Services\SICs\SicOperacionService::class);
    $q=$service->preparar($cliente,['api'=>'rcc_pm_v2','consentimiento_id'=>$consent->id,'escenario_qa'=>'interno_historial','idempotency_key'=>(string)Str::uuid(),'solicitud_revision_id'=>$s->revisiones()->sole()->id],$actor);
    $service->ejecutar($q->id);
    expect($q->refresh()->estado_operacion)->toBe('completada');
    expect(\App\Models\Activity::where('event','cliente.sic.rcc_pm_v2.queried')->count())->toBe(1);
    $this->get(route('consultas-sic.show',$q))->assertInertia(fn(Assert $page)=>$page->where('resultado.estado','historial')->has('resultado.monedas.MXN'));

}

    $clave = 'documento_pm_composicion_0';
    $this->get(route('clientes.expediente.show', ['cliente'=>$pm, 'pestana'=>'documentos','solicitud'=>$s->id,'requisito_pm'=>$clave]))
        ->assertInertia(fn (Assert $page) => $page->where('requisitoPm.clase','composicion'));
    $aprobar = fn()=>$this->post(route('solicitudes.aprobar',$s), $lock()+['motivo'=>'Crédito empresarial de prueba']);
    $aprobar()->assertSessionHasErrors('aprobacion');
    expect(session('errors')->first('aprobacion'))->toContain('aval')->toContain('Composición societaria');
    $this->post(route('solicitudes.resolver',$s),$lock()+['accion'=>'devolver','motivo'=>'Agregar aval de respaldo','responsable_id'=>$actor->id,'respaldos'=>['aval']])->assertSessionHasNoErrors();
    $enviar()->assertSessionHasErrors('participantes');
    $archivo('composicion');
    $aval = Persona::create(['tipo_persona'=>'fisica','nombre'=>'Roberto']);
    \App\Services\SucursalesPersona::vincular($aval->id,$actor->current_sucursal_id);
    $this->post(route('participantes.guardar',$s),$lock()+['rol'=>'aval','persona_id'=>$aval->id,'documento_id'=>$archivo('otro')->id])->assertSessionHasNoErrors();
    $enviar()->assertSessionHasNoErrors();
    expect($o?->refresh()->reserva_hasta)->toBe($reserva);
    $this->post(route('solicitudes.dictaminar',$s),$lock()+['tipo_dictamen'=>'evaluacion','resultado'=>'favorable'])->assertSessionHasErrors('fundamento');
    $this->post(route('solicitudes.dictaminar',$s),$lock()+['reporte_sic_id'=>$q->id??null]+solicitudDictamenDatos(0))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar',$s),$lock()+['resultado'=>'sin_observaciones']+solicitudDictamenDatos(0,'pld'))->assertSessionHasNoErrors();
    $aprobar()->assertSessionHasNoErrors();
    if($sic){
    expect(Activity::where('event','sic.report_reused')->count())->toBe(1);
    expect($s->resoluciones()->latest('id')->first()->evidencia['sic']['revision_origen'])->toBe($q->solicitud_revision_id);
        $incierta=$service->preparar($pm->fresh(),['api'=>'rcc_pm_v2','consentimiento_id'=>$consent->id,'escenario_qa'=>'interno_incierta','idempotency_key'=>(string)Str::uuid()],$actor);
        $service->ejecutar($incierta->id);
        expect($incierta->refresh()->estado_operacion)->toBe('incierta');
}
$paq = BulletScenario::formalizar($s->refresh(),$actor,false);
    $firmantes = array_column($paq->snapshot['firmantes'],'id');
    expect($firmantes)->toHaveCount(3);
    $review = route('solicitudes.firmas.review',[$s,$paq->firmas()->sole()]);
    $this->post($review,$lock()+['firmantes'=>array_slice($firmantes,1)]+datosRevisionFirma())->assertSessionHasErrors('firmantes');
    $instrumento = DB::table('cliente_poderes')->where('id', $poder['id']);
    $instrumento->update(['finalizado_en'=>app(FechaEmpresa::class)->hoy()->toDateString()]);
    $this->post($review,$lock()+['firmantes'=>$firmantes]+datosRevisionFirma())->assertSessionHasErrors('firma');
    expect($paq->formalizacion()->exists())->toBeFalse();
    // Restaurar el fixture para comprobar por separado el vencimiento.
    $instrumento->update(['finalizado_en'=>null, 'hasta'=>app(FechaEmpresa::class)->hoy()->subDay()->toDateString()]);
    $this->post($review,$lock()+['firmantes'=>$firmantes]+datosRevisionFirma())->assertSessionHasErrors('firma');
    $instrumento->update(['hasta'=>null]);
    $this->post($review,$lock()+['firmantes'=>$firmantes]+datosRevisionFirma())->assertSessionHasNoErrors();
    $this->post($review,$lock()+['firmantes'=>array_reverse($firmantes)]+datosRevisionFirma())->assertSessionHasNoErrors();
    $this->post($review,$lock()+datosRevisionFirma())->assertSessionHasErrors('firmantes');
    expect($paq->formalizacion()->count())->toBe(1);
    $servicio = app(\App\Services\Credito\DesembolsoService::class);
    $pagoInicial = BulletScenario::desembolso($s,$paq);
    $credito = $servicio->registrar($s->refresh(),$pagoInicial,$actor);
    expect($servicio->registrar($s->fresh(),$pagoInicial,$actor)->id)->toBe($credito->id);
    expect($credito->cliente_id)->toBe($pm->id)->and($credito->condiciones['participantes_ids'])->toBe($firmantes)
        ->and($credito->condiciones['financiera'])->toBe($paq->snapshot['financiera']);
    $fila = $credito->cronogramas()->first()->snapshot['tabla'][1];
    $fecha = $fila['fecha'];
    $this->travelTo(\Carbon\CarbonImmutable::parse($fecha.' 12:00:00', app(FechaEmpresa::class)->zonaHoraria()));
    // El salto de fecha de la prueba omite la actualización diaria y cruza un cierre mensual.
    $proyecciones = app(\App\Services\Credito\ProyeccionCreditoService::class);
    $proyecciones->sincronizar($credito);
    $pago = ['fecha_pago' => $fecha, 'importe' => $fila['pago_total'], 'referencia' => 'PAGO-'.Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true];
    $pago['previa_hash'] = $this->postJson(route('creditos.pagos.preview', $credito), $pago)->assertOk()->json('previa_hash');
    $this->post(route('creditos.pagos.store', $credito), $pago)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('credito_pagos', 1);
    $this->post(route('creditos.pagos.reverse', [$credito, \App\Models\CreditoPago::sole()]), ['motivo' => 'Corrección sintética de pago de oferta.', 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('credito_pagos', 2);
    $lecturas = fn () => \App\Models\CreditoLectura::where('credito_id', $credito->id)->orderBy('corte')->pluck('estado_hash')->all();
    $proyecciones->diagnosticar($credito);
    $antes = $lecturas();
    expect($antes)->not->toBeEmpty();
    app(\App\Services\Credito\ProyeccionCreditoService::class)->sincronizar($credito, reconstruir: true);
    expect($lecturas())->toBe($antes);
    assertDomainAudit(['solicitud.returned','solicitud.submitted','solicitud.approved','solicitud.signature_reviewed','credito.disbursed'], $actor, $s->sucursal_id, ['Transportes del Sureste','Agregar aval de respaldo','Facultades verificadas en QA']);
})->with(['directo'=>[false,false], 'oferta'=>[true,false],'directo RCC'=>[false,true],'oferta RCC'=>[true,true]]);

test('la empresa conserva su razón social y no publica datos personales legados en contrato ni revisión', function () {
    $this->datos['datos_fiscales']['razon_social'] = 'TRANSPORTES QA S.A.';
    $pm = altaPmPrueba($this->datos);
    $pm->forceFill(['fecha_nacimiento'=>'1980-04-10', 'primer_nombre'=>'Persona anterior'])->save();
    $pm->datosFiscales()->update(['curp'=>'GODE561231HDFRRN09']);
    $pm->refresh();
    $variables = app(\App\Services\Documentos\ResolverVariablesDocumento::class)
        ->resolve(['cliente.nombre_completo','cliente.curp','cliente.fecha_nacimiento'], $pm);
    expect($variables['values'])->toBe(['cliente.nombre_completo'=>'TRANSPORTES QA S.A.', 'cliente.curp'=>'', 'cliente.fecha_nacimiento'=>'']);
    $identidad = app(\App\Services\SolicitudExpedienteService::class)->identidad($pm);
    expect($identidad['persona'])->not->toHaveKeys(['primer_nombre','fecha_nacimiento']);
    expect($identidad['fiscales'])->not->toHaveKey('curp');
});

test('una revisión previa conserva la comparación y la huella originales de PM', function () {
    $pm = altaPmPrueba($this->datos);
    $anterior = ['identidad_cliente' => [
        'persona' => $pm->only(['primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno',
            'fecha_nacimiento', 'ocupacion', 'actividad_economica', 'ingresos_mensuales', 'egresos_mensuales', 'origen_recursos']),
        'fiscales' => $pm->datosFiscales->only(['tipo_persona','regimen_fiscal_id','curp','rfc','razon_social']),
        'domicilios' => $pm->direcciones()->orderBy('id')->get(['id','tipo','pais_id','codigo_postal_id','linea_uno','linea_dos','linea_tres','division_admin_uno_id','division_admin_dos_id','division_admin_tres_id'])->toArray(),
    ]];
    $huella = hash('sha256', json_encode(['cliente'=>$anterior['identidad_cliente'],'documentos'=>[]], JSON_THROW_ON_ERROR));
    $servicio = app(\App\Services\SolicitudExpedienteService::class);
    expect($servicio->identidad($pm,$anterior))->toBe($anterior['identidad_cliente'])
        ->and($servicio->huella($pm,$anterior))->toBe($huella)
        ->and($servicio->huella($pm))->not->toBe($huella);
    $pm->datosFiscales()->update(['razon_social'=>'Empresa modificada']);
    expect($servicio->huella($pm->fresh(),$anterior))->not->toBe($huella);
});

test('un poder vinculado sin fecha aparece en su empresa y solo acredita la operación que lo selecciona', function () {
    activarEmpresaPrueba();
    $this->withoutVite();
    $pm = altaPmPrueba($this->datos);
    $otro = altaPmPrueba($this->datos);
    $representante = vinculoPmPrueba($pm, $this->participante);
    vinculoPmPrueba($otro, $this->participante);
    $this->post(route('clientes.documentos.store', $pm), archivoPmPrueba('poder', $representante))->assertSessionHasNoErrors();
    $doc = $pm->documentos()->where('clase_pm', 'poder')->sole();
    $doc->update(['configuracion' => null]);
    $this->post(route('admin.configuracion-empresa.expediente'), [
        'numero' => 0, 'confirmacion' => true, 'aviso' => null, 'documental' => 'envio', 'economico' => 'aviso',
        'fisica' => null, 'moral' => null, 'retirados' => [], 'nuevos' => [],
        'requisitos' => [['tipo' => 'poder', 'titular' => 'moral', 'obligatorio' => true, 'modo' => 'archivo', 'plazo' => null]],
    ])->assertSessionHasNoErrors();
    $lista = fn ($filtro, $id) => $this->get(route('clientes.expedientes.index', ['pendiente' => $filtro, 'inactivos' => 1]))
        ->assertOk()->assertInertia(fn ($p) => $p->where('clientes.total', 1)->where('clientes.data.0.id', $id));
    $lista('desconocido', $pm->id);
    $lista('faltante', $otro->id);
    $control = fn ($contexto) => app(\App\Services\PendientesExpedienteService::class)->evaluar($pm, ['expediente_version' => 1] + $contexto)[0];
    expect($control([])['estado'])->toBe('Vigencia por confirmar')
        ->and($control(['participantes' => []])['estado'])->toBe('Faltante');
    $doc->update(['vence_en' => app(FechaEmpresa::class)->hoy()->toDateString()]);
    $seleccion = ['participantes' => [['id' => 1, 'rol' => 'representante', 'participacion_id' => $representante, 'documento_id' => $doc->id]]];
    expect($control($seleccion)['ok'])->toBeTrue();
    DB::table('cliente_participaciones')->where('id', $representante)->update(['hasta' => app(FechaEmpresa::class)->hoy()->toDateString()]);
    expect($control($seleccion)['ok'])->toBeFalse();
});
