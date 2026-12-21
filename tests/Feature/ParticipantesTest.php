<?php

use App\Models\Cliente;
use App\Models\Persona;
use App\Models\Solicitud;
use App\Services\SucursalesPersona;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->withoutVite();
    activarEmpresaPrueba();
    Storage::fake('local');
    $this->u = actingAsSuperAdmin();
    $this->actingAs($this->u);
    $this->crearParte = function ($nombre) {
        $p = Persona::create(['tipo_persona' => 'fisica', 'nombre' => $nombre]);
        SucursalesPersona::vincular($p->id, $this->u->current_sucursal_id);

        return $p;
    };
    $this->persona = ($this->crearParte)('Ana Ejemplo');
    $this->c = Cliente::factory()->create(['sucursal_id' => $this->u->current_sucursal_id, 'persona_id' => ($this->crearParte)('Titular')->id]);
    $this->post(route('solicitudes.store'), solicitudDatos($this->c, solicitudProducto($this->u->id)))->assertSessionHasNoErrors();
    $this->s = Solicitud::firstOrFail();
    $this->url = route('participantes.guardar', $this->s);
    $this->doc = $this->c->documentos()->create(['tipo' => 'adicional', 'nombre' => 'Convenio', 'version' => 1, 'estado' => 'validado', 'es_actual' => true, 'disk' => 'local', 'path' => 'convenio.pdf', 'mime_type' => 'application/pdf', 'nombre_original' => 'convenio.pdf', 'tamano_bytes' => 10, 'revisado_en' => now(), 'revisado_por' => $this->u->id]);
    Storage::disk('local')->put('convenio.pdf', 'fixture');
    $this->datos = ['rol' => 'aval', 'persona_id' => $this->persona->id, 'documento_id' => $this->doc->id, 'lock_version' => 0];
});
test('identificación de aval queda en el expediente y requiere confirmación exacta al enviar',function(){
    $this->post(route('admin.configuracion-empresa.expediente'),['numero'=>0,'confirmacion'=>true,'aviso'=>null,'documental'=>'envio','economico'=>'aviso',
        'fisica'=>null,'moral'=>null,'retirados'=>[],'nuevos'=>[],
        'requisitos'=>[['tipo'=>'ine','titular'=>'aval','obligatorio'=>true,'modo'=>'sin','plazo'=>null]]])->assertSessionHasNoErrors();
    $this->postJson($this->url,$this->datos)->assertRedirect();
    $id=DB::table('solicitud_participantes')->value('id');
    $this->post(route('solicitudes.enviar',$this->s),['lock_version'=>1])->assertSessionHasErrors('expediente');
    $this->post(route('clientes.documentos.store',$this->c),['tipo'=>'adicional','tipo_institucional'=>'ine','participante_id'=>$id,'nombre'=>'INE',
        'archivo'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('aval.pdf',"%PDF-1.4\n% Sintético\n%%EOF")])->assertSessionHasNoErrors();
    $doc=$this->c->documentos()->where('tipo_institucional','ine')->sole();
    $this->post(route('solicitudes.enviar',$this->s),['lock_version'=>1])->assertSessionHasErrors('expediente');
    $this->post(route('solicitudes.participantes.confirmar',[$this->s,$id,$this->doc]))->assertSessionHasErrors('archivo');
    for($i=0;$i<2;$i++) $this->post(route('solicitudes.participantes.confirmar',[$this->s,$id,$doc]))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('solicitud_documentos_confirmados',1);
    $this->post(route('solicitudes.enviar',$this->s),['lock_version'=>1])->assertSessionHasNoErrors();
    expect($this->s->revisiones()->sole()->snapshot['expediente_envio'])->toBe([$doc->id]);
    $this->post(route('admin.configuracion-empresa.expediente'),['numero'=>1,'confirmacion'=>true,'aviso'=>null,'documental'=>'envio','economico'=>'envio',
        'fisica'=>['cantidad'=>1,'unidad'=>'meses'],'moral'=>null,'retirados'=>[],'nuevos'=>[],'requisitos'=>[]])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.resolver',$this->s),['lock_version'=>$this->s->refresh()->lock_version,'accion'=>'devolver','motivo'=>'Comprobar expediente de prueba','responsable_id'=>$this->u->id])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar',$this->s),['lock_version'=>$this->s->refresh()->lock_version])->assertSessionHasNoErrors();
    expect($this->s->revisiones()->latest('numero')->first()->snapshot['expediente_version'])->toBe(1);
    assertDomainAudit(['solicitud.documento.confirmado'],$this->u,$this->s->sucursal_id,['aval.pdf']);
});
test('conserva aval expreso y revisión por ID sin conversión', function () {
    $this->getJson(route('participantes.opciones', $this->s).'?q=Ana')->assertOk();
    $this->postJson($this->url, $this->datos)->assertRedirect();
    $this->postJson($this->url, $this->datos)->assertUnprocessable();
    $this->post(route('solicitudes.enviar', $this->s), ['lock_version' => 1])->assertSessionHasNoErrors();
    $r = $this->s->revisiones()->firstOrFail();
    expect($this->persona->categoria)->toBeNull();
    $this->persona->update(['nombre' => 'Cambio']);
    $this->getJson(route('participantes.revision', [$this->s, $r]))->assertJsonPath('participantes.0.nombre', 'Ana Ejemplo');
    $this->assertDatabaseHas('activity_log', ['event' => 'solicitud.participante_alta', 'causer_id' => $this->u->id]);
});
test('garantía propia de operación sustituible y retirable sin modificar expediente', function () {
    $this->post($this->url, array_replace($this->datos, ['rol' => 'aportante', 'nueva' => ['descripcion' => 'Equipo', 'tipo' => 'prendaria', 'moneda' => 'MXN']]))->assertSessionHasNoErrors();
    $id = DB::table('solicitud_participantes')->value('id');
    $this->post($this->url.'/'.$id, array_replace($this->datos, ['lock_version' => 1]))->assertSessionHasNoErrors();
    $this->delete($this->url.'/'.DB::table('solicitud_participantes')->max('id'), ['lock_version' => 2])->assertSessionHasNoErrors();
    expect($this->c->garantias()->count())->toBe(0);
    $this->assertDatabaseCount('solicitud_garantias', 1);
    $this->assertDatabaseHas('activity_log', ['event' => 'solicitud.participante_sustitucion']);
    $this->assertDatabaseHas('activity_log', ['event' => 'solicitud.participante_retiro']);
});

test('aval legado queda como antecedente y puede solicitar por cuenta propia', function () {
    $b = Cliente::factory()->create(['sucursal_id' => $this->u->current_sucursal_id, 'persona_id' => $this->persona->id]);
    $this->c->vinculos()->create(['cliente_vinculado_id' => $b->id, 'rol' => 'aval']);
    expect(app(\App\Services\ParticipantesService::class)->lista($this->s))->toBe([]);
    $this->post($this->url, $this->datos)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $this->s), ['lock_version' => 1])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.store'), solicitudDatos($b, solicitudProducto($this->u->id)))->assertSessionHasNoErrors();
    $segunda = Solicitud::whereClienteId($b->id)->firstOrFail();
    $this->post(route('solicitudes.enviar', $segunda), ['lock_version' => 0])->assertSessionHasNoErrors();
    $b->update(['primer_nombre' => 'Modificado']);
    $this->getJson(route('participantes.revision', [$segunda, $segunda->revisiones()->sole()]))->assertJsonPath('titular.persona_id', $this->persona->id)->assertJsonPath('participantes', []);
    $this->getJson(route('participantes.revision', [$this->s, $this->s->revisiones()->sole()]))->assertJsonPath('participantes.0.rol', 'aval');
    $this->getJson(route('participantes.revision', [$this->s, $segunda->revisiones()->sole()]))->assertNotFound();
});
test('sustitución fallida conserva selección y documento vencido impide envío', function () {
    $this->post($this->url, $this->datos)->assertSessionHasNoErrors();
    $id = DB::table('solicitud_participantes')->value('id');
    $this->postJson($this->url.'/'.$id, array_replace($this->datos, ['documento_id' => 9999, 'lock_version' => 1]))->assertUnprocessable();
    $this->assertDatabaseHas('solicitud_participantes', ['id' => $id, 'retirado_en' => null]);
    $this->doc->update(['es_actual' => false]);
    $this->postJson(route('solicitudes.enviar', $this->s), ['lock_version' => 1])->assertUnprocessable();
    expect($this->s->revisiones()->count())->toBe(0);
});

test('la revisión aprobada llega al paquete y al crédito sin modificar los saldos', function () {
    Queue::fake();
    config(['originacion.aprobaciones_habilitadas' => true, 'originacion.qa_habilitado' => true, 'documentos.disk' => 'local']);
    $s = $this->s;
    $this->c->documentos()->create(['tipo' => 'ine', 'version' => 1, 'estado' => 'validado', 'es_actual' => true, 'disk' => 'local', 'path' => 'convenio.pdf']);
    app(\App\Services\OriginacionPoliticaService::class)->crear(\App\Models\ProductoVersion::findOrFail($s->producto_version_id), politicaSolicitudDatos(), $this->u);
    $this->post($this->url, $this->datos)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $s), ['lock_version' => 1])->assertSessionHasNoErrors();
    $r = $s->revisiones()->sole();
    $this->post(route('solicitudes.dictaminar', $s), solicitudDictamenDatos(2))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $s), [...solicitudDictamenDatos(3, 'pld'), 'resultado' => 'sin_observaciones', 'nivel_riesgo' => 'bajo'])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.aprobar', $s), ['lock_version' => 4, 'motivo' => 'Prueba de operación con aval'])->assertSessionHasNoErrors();
    $service = app(\App\Services\Documentos\DocumentoPlantillaVersionService::class);
    $plantilla = $service->create(['clave' => 'contrato-qa', 'nombre' => 'Contrato de prueba', 'tipo' => 'contrato', 'contenido_html' => '<p>Contrato para {{cliente.nombre_completo}}.</p>', 'presentacion' => []], $this->u->id);
    $version = $service->activate($plantilla->versiones->first());
    $this->post(route('solicitudes.paquete.store', $s), ['version_id' => $version->id, 'lock_version' => 5, 'idempotency_key' => (string) Str::uuid(), 'confirmacion_qa' => true])->assertSessionHasNoErrors();
    $p = \App\Models\SolicitudPaquete::sole();
    expect($p->snapshot['participantes'])->toBe($r->snapshot['participantes']);
    $original = "%PDF-1.4\nOriginal QA\n%%EOF";
    Storage::disk('local')->put('qa/original.pdf', $original);
    $p->documento->update(['estado' => 'generado', 'disk' => 'local', 'path' => 'qa/original.pdf', 'archivo_hash' => hash('sha256', $original), 'generado_en' => now(), 'nombre_archivo' => 'original.pdf']);
    $this->post(route('solicitudes.firmas.store', [$s, $p]), ['lock_version' => 6] + datosFirma())->assertSessionHasNoErrors();
    $this->post(route('solicitudes.firmas.review', [$s, \App\Models\SolicitudFirma::sole()]), ['lock_version' => 7] + datosRevisionFirma())->assertSessionHasNoErrors();
    $this->travel(7)->days();
    $data = ['fecha_desembolso' => app(\App\Services\FechaEmpresa::class)->hoy()->toDateString(), 'importe' => $p->snapshot['tabla']['escenario']['efectivo_entregado'], 'referencia' => 'QA-'.Str::uuid(), 'idempotency_key' => (string) Str::uuid(), 'lock_version' => 8, 'confirmacion_qa' => true];
    $this->post(route('solicitudes.desembolso.store', $s), $data)->assertSessionHasNoErrors();
    expect($s->credito()->sole()->condiciones['participantes_ids'])->toBe(array_column($r->snapshot['participantes'], 'id'));
});

test('la baja de un expediente conserva la identidad de un aval de otra solicitud', function () {
    $aval = Cliente::factory()->create(['sucursal_id' => $this->u->current_sucursal_id, 'persona_id' => $this->persona->id]);
    $this->persona->forceFill(['cliente_origen_id' => $aval->id])->save();
    $this->post($this->url, $this->datos)->assertSessionHasNoErrors();
    app(\App\Services\ClienteService::class)->destroy($aval);
    expect($this->persona->refresh()->cliente_origen_id)->toBeNull();
    $this->assertDatabaseHas('solicitud_participantes', ['persona_id' => $this->persona->id]);
});

test('la autorización de captura utiliza al actor explícito incluso bajo una sesión administrativa', function () {
    $otro = \App\Models\User::factory()->withPersonalTeam()->create(['current_sucursal_id' => $this->s->sucursal_id]);
    expect(fn () => app(\App\Services\ParticipantesService::class)->cambiar($this->s, $otro, $this->datos, null, false))
        ->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
    $this->assertDatabaseCount('solicitud_participantes', 0);
});

test('el rechazo de un rol inválido es legible y no crea actividad', function () {
    $this->postJson($this->url, ['rol' => 'accionista'] + $this->datos)->assertUnprocessable()
        ->assertJsonPath('errors.rol.0', 'Revisa los datos del participante y su evidencia.');
    $this->assertDatabaseCount('solicitud_participantes', 0);
});

test('la garantía del expediente conserva propietario y valor tras cambiar el bien', function () {
    $bien = $this->c->garantias()->create(['tipo' => 'prendaria', 'descripcion' => 'Equipo original', 'moneda' => 'MXN', 'valor_estimado' => '1000.00']);
    $datos = ['garantia_id' => $bien->id, 'rol' => 'aportante', 'persona_id' => $this->c->persona_id] + $this->datos;
    $this->postJson($this->url, $datos)->assertRedirect();
    $this->post(route('solicitudes.enviar', $this->s), ['lock_version' => 1])->assertSessionHasNoErrors();
    $r = $this->s->revisiones()->sole();
    $bien->update(['valor_estimado' => '1500.00']);
    $this->getJson(route('participantes.revision', [$this->s, $r]))->assertJsonPath('participantes.0.bien.valor_estimado', '1000.00');
    expect(fn () => app(\App\Services\ParticipantesService::class)->validar($this->s, $this->c, $r->snapshot['participantes'], false))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('los identificadores de otra oficina no autorizan asumir deuda personal', function () {
    $otra = Persona::create(['tipo_persona' => 'fisica', 'nombre' => 'Fuera de la oficina']);
    $this->postJson($this->url, ['persona_id' => $otra->id] + $this->datos)->assertUnprocessable();
    $this->assertDatabaseCount('solicitud_participantes', 0);
    $this->assertDatabaseMissing('activity_log', ['event' => 'solicitud.participante_alta']);
});

test('devolver por texto libre permite reenviar y una exigencia expresa persiste entre devoluciones PF', function () {
    $s = $this->s;
    $lock = fn () => ['lock_version' => $s->refresh()->lock_version];
    $enviar = fn () => $this->post(route('solicitudes.enviar', $s), $lock());
    $devolver = fn ($roles) => $this->post(route('solicitudes.resolver', $s), $lock() + [
        'accion' => 'devolver', 'motivo' => 'Revisar condiciones de la operación',
        'responsable_id' => $this->u->id, 'respaldos' => $roles,
    ]);
    $enviar()->assertSessionHasNoErrors();
    $devolver([])->assertSessionHasNoErrors();
    $enviar()->assertSessionHasNoErrors();
    $devolver(['representante'])->assertSessionHasErrors('respaldos.0');
    expect(session('errors')->first('respaldos.0'))->not->toContain('validation.');
    $devolver(['aval'])->assertSessionHasNoErrors();
    $enviar()->assertSessionHasErrors('participantes');
    $this->post($this->url, $lock() + $this->datos)->assertSessionHasNoErrors();
    $enviar()->assertSessionHasNoErrors();
    $devolver([])->assertSessionHasNoErrors();
    $this->delete(route('participantes.retirar', [$s, DB::table('solicitud_participantes')->sole()->id]), $lock())->assertSessionHasNoErrors();
    $enviar()->assertSessionHasErrors('participantes');
    expect($s->revisiones()->count())->toBe(3);
    assertDomainAudit(['solicitud.returned'], $this->u, $s->sucursal_id, ['Revisar condiciones de la operación']);
});

test('la vía manual PM no se combina con SIC obligatorio ni se habilita fuera de QA', function () {
    $version = \App\Models\ProductoVersion::findOrFail($this->s->producto_version_id);
    $crear = fn ($sic) => app(\App\Services\OriginacionPoliticaService::class)->crear($version, ['pm_manual'=>true]+politicaSolicitudDatos('individual',$sic), $this->u);
    config(['originacion.qa_habilitado'=>true]);
    expect(fn () => $crear('requerido'))->toThrow(\Illuminate\Validation\ValidationException::class);
    config(['originacion.qa_habilitado'=>false]);
    expect(fn () => $crear('manual_permitido'))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($version->politicaActual)->toBeNull();
});

test('un reenvío legado incorpora el producto nuevo sin exigir retroactivamente la política general', function () {
    $s = $this->s;
    $lock = fn () => ['lock_version' => $s->refresh()->lock_version];
    $enviar = fn () => $this->post(route('solicitudes.enviar', $s), $lock())->assertSessionHasNoErrors();
    $enviar();
    $primera = $s->revisiones()->sole();
    $legada = \Illuminate\Support\Arr::except($primera->snapshot, ['expediente_version', 'expediente_envio']);
    $json = json_encode($legada, JSON_THROW_ON_ERROR);
    DB::table('solicitud_revisiones')->where('id', $primera->id)->update(['snapshot' => $json, 'snapshot_hash' => hash('sha256', $json)]);
    $this->post(route('admin.configuracion-empresa.expediente'), [
        'numero' => 0, 'confirmacion' => true, 'aviso' => null, 'documental' => 'envio', 'economico' => 'envio',
        'fisica' => ['cantidad' => 1, 'unidad' => 'meses'], 'moral' => null, 'retirados' => [], 'nuevos' => ['Carta de referencia'], 'requisitos' => [],
    ])->assertSessionHasNoErrors();
    $clave = array_search('Carta de referencia', app(\App\Services\ConfiguracionExpedienteService::class)->leer()['tipos']);
    $version = \App\Models\ProductoVersion::findOrFail($s->producto_version_id);
    app(\App\Services\OriginacionPoliticaService::class)->crear($version, ['expediente' => [['tipo' => $clave, 'titular' => 'fisica']]] + politicaSolicitudDatos(), $this->u);
    $svc = app(\App\Services\PendientesExpedienteService::class);
    expect($svc->operacion($s->refresh(), $this->c))->toBe([]);
    $this->post(route('solicitudes.resolver', $s), $lock() + [
        'accion' => 'devolver', 'motivo' => 'Revisar nueva documentación', 'responsable_id' => $this->u->id,
    ])->assertSessionHasNoErrors();
    expect(collect($svc->operacion($s->refresh(), $this->c))->firstWhere('tipo', $clave)['desde'])->toBe(2);
    $enviar();
    expect($primera->refresh()->snapshot)->toEqual($legada)
        ->and($s->revisiones()->latest('numero')->first()->snapshot['expediente_version'])->toBe(0);
    $control = fn () => collect(app(\App\Services\SolicitudRequisitosService::class)->evaluar($s->refresh(), $this->u)['requisitos'])
        ->firstWhere('etiqueta', 'Carta de referencia');
    expect($control()['cumplido'])->toBeFalse();
    $this->post(route('clientes.documentos.store', $this->c), ['tipo' => 'adicional', 'tipo_institucional' => $clave, 'nombre' => 'Carta de referencia',
        'archivo' => \Illuminate\Http\UploadedFile::fake()->createWithContent('carta.pdf', "%PDF-1.4\n% QA\n%%EOF")])->assertSessionHasNoErrors();
    expect($control()['cumplido'])->toBeTrue();
});
