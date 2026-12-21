<?php

use App\Models\SicQuery;
use App\Services\SICs\SicOperacionService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

test('SIC QA conserva el RFC genérico y sus requisitos usando transporte simulado', function (string $api, string $rfc) {
    [$actor, $cliente, $data] = sicQaFixture();
    $cliente->datosFiscales()->create(['tipo_persona' => 'fisica', 'rfc' => $rfc, 'curp' => 'GODE561231HDFRRN09']);
    $data['api'] = $api;
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response(['score' => ['valor' => 680]])]);
    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    $query = SicQuery::sole();
    $hash = $query->identidad_hash;
    app(SicOperacionService::class)->ejecutar($query->id);
    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => ($api === 'rc_fico_score' ? $request->data()['RFC'] : $request->data()['persona']['RFC']) === $rfc);
    expect($query->fresh()->identidad_hash)->toBe($hash)->and($query->fresh()->estado_operacion)->toBe('completada');
    expect(\App\Models\Activity::all()->toJson())->not->toContain($rfc);
})->with(['fico_score_v2', 'fintech', 'rc_fico_score'])->with(\App\Rules\Rfc::genericos());

test('corregir genérico cancela el envío SIC anterior sin reescribir la evidencia', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $cliente->datosFiscales()->create(['tipo_persona' => 'fisica', 'rfc' => 'XAXX010101000', 'curp' => 'GODE561231HDFRRN09']);
    Http::fake();
    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    $query = SicQuery::sole();
    $service = app(SicOperacionService::class);
    $peticion = $service->leer($query, 'peticion');
    $originalHash = $query->identidad_hash;
    $this->patchJson(route('api.clientes.update', $cliente), ['datos_fiscales' => ['rfc' => 'GALA910418AB8']])->assertOk();
    expect($service->identidadHash($cliente->fresh()))->not->toBe($originalHash);
    $service->ejecutar($query->id);
    Http::assertNothingSent();
    expect($query->fresh()->identidad_hash)->toBe($originalHash)
        ->and($service->leer($query, 'peticion'))->toBe($peticion)
        ->and($query->fresh()->estado_operacion)->toBe('cancelada');
});

test('suspender cancela una consulta preparada antes de llamar al proveedor', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    Http::fake();
    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    $query = SicQuery::sole();
    \App\Models\EmpresaConfiguracion::first()->update(['estatus' => 'suspendida']);
    app(SicOperacionService::class)->ejecutar($query->id);
    app(SicOperacionService::class)->ejecutar($query->id);
    Http::assertNothingSent();
    expect($query->fresh()->estado_operacion)->toBe('cancelada');
    $event = \App\Models\Activity::where('event', 'empresa.operacion_bloqueada')->sole();
    expect($event->causer_id)->toBeNull()->and($event->team_id)->toBe($query->team_id)
        ->and($event->sucursal_id)->toBe($query->sucursal_id)->and($event->properties['related']['id'])->toBe($actor->id);
    $requested = \App\Models\Activity::where('event', 'sic.requested')->sole();
    $cancelled = \App\Models\Activity::where('event', 'sic.cancelled')->sole();
    expect($requested->causer_id)->toBe($actor->id)->and($cancelled->causer_id)->toBeNull()
        ->and($cancelled->subject_id)->toBe($query->id)->and($cancelled->team_id)->toBe($query->team_id)
        ->and($cancelled->properties['related']['id'])->toBe($actor->id);
});

test('SIC incierto por worker conserva contexto incluso null y una sola transición ante reentrega', function (bool $unknown) {
    [$actor, $cliente, $data] = sicQaFixture();
    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    $query = SicQuery::sole();
    $query->update(['estado_operacion' => 'enviando', 'sucursal_id' => $unknown ? null : $query->sucursal_id]);
    $expectedTeam = $query->team_id;
    $expectedBranch = $query->sucursal_id;
    $actor->forceFill(['current_team_id' => \App\Models\Team::factory()->create()->id, 'current_sucursal_id' => null])->save();
    $job = new \App\Jobs\ConsultarSicQa($query->id);
    $job->failed(new RuntimeException('TOKEN-RESERVADO'));
    $job->failed(new RuntimeException('TOKEN-RESERVADO'));
    expect(app(SicOperacionService::class)->marcarInciertas())->toBe(0);
    $event = \App\Models\Activity::where('event', 'sic.uncertain')->sole();
    expect($event->causer_id)->toBeNull()->and($event->subject_id)->toBe($query->id)
        ->and($event->team_id)->toBe($expectedTeam)->and($event->sucursal_id)->toBe($expectedBranch)
        ->and($event->properties['related']['id'])->toBe($actor->id)
        ->and($event->toJson())->not->toContain('TOKEN-RESERVADO', 'QA-FAKE', 'consentimiento.pdf');
})->with([false, true]);

test('fallo de auditoría SIC revierte estado y evento de dominio', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $query = app(SicOperacionService::class)->preparar($cliente, $data, $actor);
    $query->update(['estado_operacion' => 'enviando']);
    $domainBefore = \App\Models\SicEvento::where('sic_query_id', $query->id)->count();
    $this->mock(\App\Services\ActivityLogService::class)->shouldReceive('log')->andThrow(new RuntimeException('Auditoría no disponible'));
    expect(fn () => app(SicOperacionService::class)->marcarIncierta($query->id))->toThrow(RuntimeException::class)
        ->and($query->fresh()->estado_operacion)->toBe('enviando')->and(\App\Models\SicEvento::where('sic_query_id', $query->id)->count())->toBe($domainBefore)
        ->and(\App\Models\Activity::where('event', 'sic.uncertain')->count())->toBe(0);
});

test('SIC QA preserves encrypted evidence and never duplicates a provider POST', function (string $api) {
    [$actor, $cliente, $data] = sicQaFixture();
    $data['api'] = $api;
    Http::fake(['*' => Http::response(['folioConsulta' => '123', 'score' => ['nombreScore' => 'FICO', 'valor' => 680, 'razones' => ['A1']]])]);
    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    $q = SicQuery::firstOrFail();
    $service = app(SicOperacionService::class);
    $service->ejecutar($q->id);
    $service->ejecutar($q->id);
    $this->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/sandbox/') && $r->header('x-api-key')[0] === 'QA-FAKE');
    Http::assertSent(function ($request) use ($api) {
        $payload = $request->data();
        $persona = $api === 'rc_fico_score' ? $payload : $payload['persona'];

        return ($persona['domicilio']['ciudad'] ?? null) === 'CIUDAD DE MEXICO'
            && $persona['domicilio']['coloniaPoblacion'] === 'CENTRO AREA 1'
            && $persona['domicilio']['delegacionMunicipio'] === 'ALVARO OBREGON'
            && ($api !== 'fintech' || $payload['folioOtorgante'] === '20210304');
    });
    expect($cliente->direcciones()->first()->divisionAdministrativaTres->nombre)->toBe('Centro (Área 1)')
        ->and($cliente->direcciones()->first()->codigoPostal->datos_adicionales['nombre_ciudad'])->toBe('Ciudad de México');
    expect($q->fresh()->estado_operacion)->toBe('completada');
    $sending = \App\Models\Activity::where('event', 'sic.sending')->sole();
    expect($sending->causer_id)->toBeNull()->and($sending->team_id)->toBe($q->team_id)->and($sending->sucursal_id)->toBe($q->sucursal_id);
    $code = match ($api) {
        'fico_score_v2' => 'cliente.sic.fico_score_v2.queried', 'fintech' => 'cliente.sic.fintech_score.queried', default => 'cliente.sic.credit_report_fico.queried'
    };
    expect(\App\Models\Activity::where('event', $code)->count())->toBe(1);
    expect(\Illuminate\Support\Facades\DB::table('sic_evidencias')->where('tipo', 'respuesta')->value('contenido'))->not->toContain('680');
    $this->get(route('consultas-sic.show', $q))->assertOk();
    $this->assertDatabaseCount('sic_queries', 1);
})->with(['fico_score_v2', 'fintech', 'rc_fico_score']);

test('SIC rejects a missing or invalid required postal city in Spanish before recording or sending', function (string $api, ?string $city) {
    [$actor, $cliente, $data] = sicQaFixture();
    $data['api'] = $api;
    $cliente->direcciones()->first()->codigoPostal->update(['datos_adicionales' => ['nombre_ciudad' => $city]]);
    Http::fake();

    $this->actingAs($actor)->postJson(route('circulo-credito.store', $cliente), $data)->assertUnprocessable()
        ->assertJsonPath('errors.sic.0', 'El código postal seleccionado no tiene una ciudad válida para este servicio SIC. Revisa el catálogo postal antes de consultar.');

    $this->assertDatabaseCount('sic_queries', 0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
})->with(['fico_score_v2', 'rc_fico_score'])->with([null, '  ', str_repeat('A', 66)]);

test('Fintech can omit the optional city without inventing one from the municipality', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $data['api'] = 'fintech';
    $cliente->direcciones()->first()->codigoPostal->update(['datos_adicionales' => []]);
    Http::fake(['*' => Http::response(['score' => ['valor' => 680]])]);

    $this->actingAs($actor)->post(route('circulo-credito.store', $cliente), $data)->assertSessionHasNoErrors();
    $query = SicQuery::firstOrFail();
    app(SicOperacionService::class)->ejecutar($query->id);

    Http::assertSent(fn ($request) => ! array_key_exists('ciudad', $request->data()['persona']['domicilio']));
    Http::assertSentCount(1);
    expect($query->fresh()->estado_operacion)->toBe('completada');
});

test('Fintech rejects missing sandbox scenario configuration in Spanish without sending', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $data['api'] = 'fintech';
    config(['sic.servicios.fintech.folio_sandbox' => null]);
    Http::fake();

    $this->actingAs($actor)->postJson(route('circulo-credito.store', $cliente), $data)->assertUnprocessable()
        ->assertJsonPath('errors.sic.0', 'El escenario de simulación Fintech no está configurado. Solicita al administrador técnico revisar la configuración de QA.');
    $this->assertDatabaseCount('sic_queries', 0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('SIC QA validates consent again before sending and cancels without network', function () {
    [$actor, $cliente, $data, $c] = sicQaFixture();
    Http::fake();
    $q = app(SicOperacionService::class)->preparar($cliente, $data, $actor);
    $c->update(['revocado_en' => now()]);
    app(SicOperacionService::class)->ejecutar($q->id);
    Http::assertNothingSent();
    expect($q->fresh()->estado_operacion)->toBe('cancelada');
});

test('SIC QA timeout is uncertain and never retried', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('No guardar mensaje sensible'));
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $service->ejecutar($q->id);
    $service->ejecutar($q->id);
    expect($q->fresh()->estado_operacion)->toBe('incierta')->and($q->fresh()->mensaje_error)->toBeNull();
});

test('SIC QA interprets provider reasons without turning every zero into nohit', function () {
    $service = new \App\Services\SICs\SicResultado;
    expect($service->normalizar(['score' => ['valor' => 0, 'razon' => ['E2']]])['estado'])->toBe('bloqueado');
    expect($service->normalizar(['score' => ['valor' => 0, 'razon' => ['E1']]])['razones'])->toBe(['E1']);
    expect($service->normalizar(['unexpected' => true])['estado'])->toBe('formato_desconocido');
});

test('uncertain SIC blocks new requests until an authorized documented reconciliation', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('sensible'));
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $service->ejecutar($q->id);
    $new = [...$data, 'idempotency_key' => (string) Str::uuid()];
    $this->actingAs($actor);
    $this->postJson(route('circulo-credito.store', $cliente), $new)->assertUnprocessable()->assertJsonValidationErrors('sic');
    $this->post(route('consultas-sic.conciliar', $q), ['motivo' => 'El proveedor confirmó que no se puede acreditar un resultado.',
        'referencia' => 'TICKET-QA-123', 'confirmacion_revision' => true])->assertSessionHasNoErrors();
    expect($q->fresh()->estado_operacion)->toBe('conciliada_sin_resultado');
    $this->post(route('circulo-credito.store', $cliente), $new)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('sic_queries', 2);
    Queue::assertPushed(\App\Jobs\ConsultarSicQa::class, 2);
});

test('interrupted SIC sends become uncertain without resending and encrypted evidence is immutable', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $q->forceFill(['estado_operacion' => 'enviando', 'updated_at' => now()->subMinutes(3)])->save();
    Http::fake();
    expect($service->marcarInciertas())->toBe(1)->and($service->marcarInciertas())->toBe(0);
    $service->ejecutar($q->id);
    Http::assertNothingSent();
    expect(fn () => $q->evidencias()->first()->delete())->toThrow(\Illuminate\Validation\ValidationException::class);
});

test('historical results without response remain readable after encryption and plaintext removal', function () {
    [$actor, $cliente] = sicQaFixture();
    $q = historicalSicQuery($cliente, ['response_data' => null, 'mensaje_error' => null]);
    $q->results()->create(['tipo_registro' => 'score', 'data' => ['valor' => 710, 'nombreScore' => 'Modelo histórico']]);
    $this->artisan('sic:cifrar-historico --retirar-texto-plano')->assertSuccessful();
    expect(app(\App\Services\SICs\SicResultado::class)->historico($q)['scores'][0]['valor'])->toBe('710');
    $this->actingAs($actor)->get(route('consultas-sic.show', $q))->assertOk();
});

test('SIC historical encryption is resumable and preserves IDs before clearing plaintext', function () {
    [$actor, $cliente] = sicQaFixture();
    $q = historicalSicQuery($cliente, ['response_data' => ['score' => ['valor' => 700]]]);
    $q->results()->create(['tipo_registro' => 'score', 'data' => ['valor' => 700]]);
    $this->artisan('sic:cifrar-historico')->assertSuccessful();
    $this->artisan('sic:cifrar-historico')->assertSuccessful();
    $this->artisan('sic:cifrar-historico --retirar-texto-plano')->assertSuccessful();
    expect($q->fresh()->response_data)->toBeNull()->and($q->fresh()->results->first()->data)->toBeNull();
    expect(app(SicOperacionService::class)->leer($q, 'historico')['score']['valor'])->toBe(700);
});

test('required SIC approves only current revision evidence and invalidates revoked consent', function () {
    [$actor, $solicitud, $cliente] = prepararSolicitudAprobable($this, sic: 'requerido', prepararCliente: function ($cliente, $actor) use (&$data, &$consent) {
        [, , $data, $consent] = sicQaFixture($cliente, $actor);
    });
    $revision = $solicitud->revisiones()->latest('numero')->firstOrFail();
    $data['solicitud_revision_id'] = $revision->id;
    Http::fake(['*' => Http::response(['score' => ['nombreScore' => 'FICO', 'valor' => 680]])]);
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $service->ejecutar($q->id);
    $requisito = app(\App\Services\SICs\SicRequisito::class);
    $reglas = ['sic_apis' => ['fico_score_v2'], 'sic_sin_score' => 'bloquear'];
    $evidencia = $requisito->evaluar($revision->id, $cliente, $reglas);
    expect($evidencia['consulta_id'])->toBe($q->id)->and($evidencia['ambiente'])->toBe('qa');
    expect($requisito->evaluar($revision->id + 1, $cliente, $reglas))->toBeNull();
    expect($requisito->evaluar($revision->id, $cliente, [...$reglas, 'sic_apis' => ['fintech']]))->toBeNull();
    $this->post(route('solicitudes.aprobar', $solicitud), ['lock_version'=>3,'motivo'=>'Dictamen anterior al reporte'])->assertSessionHasErrors('aprobacion');
    $this->post(route('solicitudes.dictaminar',$solicitud),solicitudDictamenDatos(3))->assertSessionHasErrors('reporte_sic_id');
    $this->post(route('solicitudes.dictaminar',$solicitud),['reporte_sic_id'=>$q->id]+solicitudDictamenDatos(3))->assertSessionHasNoErrors();
    Http::assertSentCount(1);
    $this->post(route('solicitudes.aprobar', $solicitud), ['lock_version' => 4, 'motivo' => 'Aprobación QA con SIC vigente y revisión manual.'])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(\App\Enums\SolicitudEstado::Aprobada);
    $consent->update(['revocado_en' => now()]);
    expect($requisito->evaluar($revision->id, $cliente, $reglas, $evidencia))->toBeNull();
});

test('SIC provider failures preserve evidence without approval and reject unsafe configuration', function (int $status, mixed $body) {
    [$actor, $cliente, $data] = sicQaFixture();
    Http::fake(['*' => Http::response($body, $status)]);
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $service->ejecutar($q->id);
    expect($q->fresh()->estado_operacion)->toBe('error')->and($q->fresh()->http_status)->toBe($status);
    expect($service->leer($q, 'respuesta'))->not->toBeNull();
    config(['sic.sandbox' => false]);
    expect(fn () => $service->preparar($cliente, [...$data, 'idempotency_key' => (string) Str::uuid()], $actor))->toThrow(\Illuminate\Validation\ValidationException::class);
    Http::assertSentCount(1);
})->with([[401, ['message' => 'Unauthorized']], [500, 'Provider unavailable'], [200, ['unexpected' => 'schema']]]);

test('late SIC response is preserved without converting an uncertain attempt into approval evidence', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    Http::fake(function () use ($q) {
        $q->fresh()->forceFill(['estado_operacion' => 'incierta'])->save();

        return Http::response(['score' => ['nombreScore' => 'FICO', 'valor' => 680]]);
    });
    $service->ejecutar($q->id);
    expect($q->fresh()->estado_operacion)->toBe('incierta')->and($service->leer($q, 'resultado'))->toBeNull();
    expect($service->leer($q, 'respuesta_tardia')['score']['valor'])->toBe(680);
    $late = \App\Models\Activity::where('event', 'sic.late_response')->sole();
    expect($late->causer_id)->toBeNull()->and($late->subject_id)->toBe($q->id)->and($late->sucursal_id)->toBe($q->sucursal_id);
    Http::assertSentCount(1);
});

test('incomplete SIC address is rejected in Spanish before creating or sending an attempt', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $cliente->direcciones()->first()->divisionAdministrativaDos->update(['nombre' => '']);
    Http::fake();
    $this->actingAs($actor)->postJson(route('circulo-credito.store', $cliente), $data)->assertUnprocessable()
        ->assertJsonPath('errors.sic.0', 'Completa nombre, apellido, nacimiento y domicilio mexicano con municipio, colonia, estado y código postal válido antes de consultar.');
    $this->assertDatabaseCount('sic_queries', 0);
    Http::assertNothingSent();
    Queue::assertNothingPushed();
});

test('conciliar un cliente trasladado exige la sucursal original del intento', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $this->actingAs($actor);
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $q->update(['estado_operacion' => 'incierta']);
    $original = $actor->current_sucursal_id;
    $target = \App\Models\Sucursal::factory()->create();
    $cliente->update(['sucursal_id' => $target->id]);
    $actor->forceFill(['current_sucursal_id' => $target->id])->save();
    expect($service->puedeConciliar($q->fresh(), $actor->fresh()))->toBeFalse();
    $actor->forceFill(['current_sucursal_id' => $original])->save();
    $actor->forceFill(['is_super_admin' => false])->save();
    $actor->sucursales()->sync([$original]);
    grantTeamPermissions($actor, $actor->currentTeam, ['read clientes', 'update clientes', 'read historial-crediticio', 'create circulo-credito', 'reconcile circulo-credito']);
    $this->actingAs($actor->fresh())->get(route('clientes.show', $cliente))->assertForbidden();
    $this->get(route('consultas-sic.show', $q))->assertInertia(fn ($page) => $page->where('puedeVerExpediente', false));
    $this->get(route('clientes.historial-crediticio.index'))->assertInertia(fn ($page) => $page->where('consultas.data.0.puede_ver_expediente', false));
    $this->post(route('consultas-sic.conciliar', $q), ['motivo' => 'Revisión sintética del intento original.', 'referencia' => 'QA-TRASLADO', 'confirmacion_revision' => true])->assertRedirect()->assertSessionHasNoErrors();
    $log = \App\Models\Activity::where('event', \App\Enums\ActivityEvent::SicAttemptReconciled->value)->sole();
    expect($q->fresh()->sucursal_id)->toBe($original)->and($log->sucursal_id)->toBe($original);
    Http::assertNothingSent();
});

test('cola SIC conserva equipo y sucursal originales aunque el iniciador cambie preferencias', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, $data, $actor);
    $otherTeam = \App\Models\Team::factory()->create(['user_id' => $actor->id]);
    $otherBranch = \App\Models\Sucursal::factory()->create();
    $actor->forceFill(['current_team_id' => $otherTeam->id, 'current_sucursal_id' => $otherBranch->id])->save();
    setPermissionsTeamId($otherTeam->id);
    Http::fake(['*' => Http::response(['folioConsulta' => '123', 'score' => ['nombreScore' => 'FICO', 'valor' => 680]])]);
    $service->ejecutar($q->id);
    $service->ejecutar($q->id);
    Http::assertSentCount(1);
    expect($q->fresh()->estado_operacion)->toBe('completada')->and(getPermissionsTeamId())->toBe($otherTeam->id)
        ->and($actor->fresh()->current_sucursal_id)->toBe($otherBranch->id);
    $event = \App\Models\Activity::where('event', \App\Enums\ActivityEvent::ClientSicFicoScoreV2Queried->value)->sole();
    expect($event->team_id)->toBe($q->team_id)->and($event->sucursal_id)->toBe($q->sucursal_id)
        ->and($event->causer_id)->toBeNull()->and($event->properties['related']['id'])->toBe($actor->id);
});

test('PF reutiliza al reenviar sin pagar otro envío y descarta el reporte al cambiar la identidad', function () {
    [$actor, $solicitud, $cliente] = prepararSolicitudAprobable($this, sic: 'requerido', prepararCliente: function ($cliente, $actor) use (&$datos) {
        [, , $datos] = sicQaFixture($cliente, $actor);
    });
    $revision = $solicitud->revisiones()->sole();
    Http::fakeSequence()->push(['score'=>['nombreScore'=>'FICO','valor'=>680]])->push([],503)->push([],204);
    $service = app(SicOperacionService::class);
    $consultar = function ($r) use ($service,$datos,$actor,$cliente) {
        $q = $service->preparar($cliente->fresh(), [...$datos,'idempotency_key'=>(string)Str::uuid(),'solicitud_revision_id'=>$r->id], $actor);
        $service->ejecutar($q->id);
        return $q->id;
    };
    $id = $consultar($revision);
    $this->post(route('solicitudes.resolver',$solicitud),['lock_version'=>3,'accion'=>'devolver','motivo'=>'Verificar ingresos','responsable_id'=>$actor->id])->assertSessionHasNoErrors();
    $cliente->forceFill(['ingresos_mensuales'=>50000])->save();
    $this->post(route('solicitudes.enviar',$solicitud),['lock_version'=>$solicitud->refresh()->lock_version])->assertSessionHasNoErrors();
    $nueva = $solicitud->revisiones()->latest('numero')->first();
    $evaluar = fn () => app(\App\Services\SICs\SicRequisito::class)->evaluar($nueva->id,$cliente->fresh(),['sic_apis'=>['fico_score_v2'],'sic_sin_score'=>'bloquear']);
    expect($evaluar()['revision_origen'])->toBe($revision->id);
    Http::assertSentCount(1);
    $consultar($nueva);
    expect($evaluar()['consulta_id'])->toBe($id);
    $nombre=$cliente->primer_nombre;
    $cliente->forceFill(['primer_nombre'=>'Otra'])->save();
    expect($evaluar())->toBeNull();
    $cliente->forceFill(['primer_nombre'=>$nombre])->save();
    $consultar($nueva);
    expect($evaluar())->toBeNull();
    Http::assertSentCount(3);
});

test('el evaluador sin acceso a ambas evidencias no puede dictaminar aunque conozca el reporte', function (string $permiso) {
    [$admin,$s,$cliente] = prepararSolicitudAprobable($this, sic:'requerido', prepararCliente:function ($cliente,$actor) use (&$datos) {
        [,,$datos]=sicQaFixture($cliente,$actor);
    });
    $service=app(SicOperacionService::class);
    $q=$service->preparar($cliente,[...$datos,'solicitud_revision_id'=>$s->revisiones()->sole()->id,'escenario_qa'=>'interno_con_score'],$admin);
    $service->ejecutar($q->id);
    $evaluador=\App\Models\User::factory()->create(['current_team_id'=>$admin->current_team_id,'current_sucursal_id'=>$admin->current_sucursal_id,'sucursal_principal_id'=>$admin->current_sucursal_id]);
    $admin->currentTeam->users()->attach($evaluador);
    $evaluador->sucursales()->attach($admin->current_sucursal_id);
    grantTeamPermissions($evaluador,$admin->currentTeam,['read solicitudes','read evaluacion-solicitudes','create evaluacion-solicitudes','read clientes',...($permiso==='read historial-crediticio'?[$permiso]:[])]);
    if($permiso==='read historial-crediticio'){
        \Illuminate\Support\Facades\Gate::before(fn($actor,$ability,$args)=> $actor->is($evaluador) && $ability==='view' && ($args[0]??null) instanceof \App\Models\Cliente ? false : null);
    }
    $antes=$s->dictamenes()->count();
    $this->actingAs($evaluador)->post(route('solicitudes.dictaminar',$s),['reporte_sic_id'=>$q->id]+solicitudDictamenDatos(3))
        ->assertSessionHasErrors(['reporte_sic_id'=>'Necesitas permiso para consultar el historial crediticio y el expediente del cliente antes de evaluar este reporte.']);
    expect($s->dictamenes()->count())->toBe($antes);
})->with(['read clientes','read historial-crediticio']);
