<?php

use App\Enums\ActivityEvent;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Activity;
use App\Models\Cliente;
use App\Models\CommunicationConsent;
use App\Models\DocumentoPlantilla;
use App\Models\Persona;
use App\Models\PersonaContacto;
use App\Models\Solicitud;
use App\Models\Sucursal;
use App\Services\ActivityLogService;
use App\Services\SICs\SicOperacionService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\ActivityLogStatus;

test('el expediente web y API conserva sus contratos al sincronizar la identidad', function (string $canal, bool $moral) {
    config(['identidad-clientes.escritura_habilitada' => true]);
    $catalogos = clienteFiscalCatalogs();
    $actor = actingAsSuperAdmin();
    $fiscal = $moral ? ['tipo_persona' => 'moral', 'regimen_fiscal_id' => $catalogos['regimenMoral']->id, 'razon_social' => 'Empresa de prueba', 'rfc' => 'XAXX010101000'] : [];
    $this->actingAs($actor)->postJson(route($canal.'clientes.store'), clientePayload($catalogos, $fiscal))
        ->assertStatus($canal === 'api.' ? 201 : 302);
    $cliente = Cliente::sole();
    $persona = $cliente->persona;
    expect($persona->nombre)->toBe($moral ? 'Empresa de prueba' : 'Ana García')
        ->and($persona->tipo_persona)->toBe($moral ? 'moral' : 'fisica')
        ->and($persona->cliente_origen_id)->toBe($cliente->id)
        ->and($persona->contactos()->count())->toBe(2);

    $datos = $moral ? ['datos_fiscales' => ['razon_social' => 'Empresa actualizada']] : ['primer_nombre' => 'Amalia'];
    $this->patchJson(route($canal.'clientes.update', $cliente), [...$datos, 'email' => 'nuevo@example.test'])
        ->assertStatus($canal === 'api.' ? 200 : 302);
    expect($cliente->fresh()->persona_id)->toBe($persona->id)
        ->and($persona->fresh()->nombre)->toBe($moral ? 'Empresa actualizada' : 'Amalia García')
        ->and($persona->contactos()->where('tipo', 'email')->sole()->valor)->toBe('nuevo@example.test');

    $this->getJson(route('api.clientes.show', $cliente))->assertOk()->assertJsonMissingPath('data.persona_id');
    $versionInertia = app(HandleInertiaRequests::class)->version(request()) ?? '';
    $this->getJson(route('clientes.show', $cliente), ['X-Inertia' => 'true', 'X-Inertia-Version' => $versionInertia])
        ->assertOk()->assertJsonPath('props.cliente.id', $cliente->id)->assertJsonMissingPath('props.cliente.persona_id');
    $actor->forceFill(['is_super_admin' => false])->save();
    $this->patchJson(route($canal.'clientes.update', $cliente), ['email' => 'denegado@example.test'])->assertForbidden();
    expect($persona->contactos()->where('tipo', 'email')->sole()->valor)->toBe('nuevo@example.test');
    assertDomainAudit(['cliente.created', 'cliente.updated'], $actor, $cliente->sucursal_id, ['nuevo@example.test']);
})->with([['', false], ['api.', true]]);

test('una edición sin cambios legados audita la sincronización de identidad una sola vez', function () {
    config(['identidad-clientes.escritura_habilitada' => false]);
    $catalogos = clienteFiscalCatalogs();
    $actor = actingAsSuperAdmin();
    $this->actingAs($actor)->postJson(route('api.clientes.store'), clientePayload($catalogos))->assertCreated();
    $cliente = Cliente::sole();
    expect($cliente->persona_id)->toBeNull();
    config(['identidad-clientes.escritura_habilitada' => true]);

    foreach (range(1, 2) as $intento) {
        $this->patchJson(route('api.clientes.update', $cliente), ['email' => $cliente->email])->assertOk();
    }
    $evento = ActivityEvent::ClientIdentityRepaired->value;
    $actividad = Activity::where('event', $evento)->sole();
    assertDomainAudit([$evento], $actor, $cliente->sucursal_id, [$cliente->email]);
    expect($actividad->subject_id)->toBe($cliente->id)
        ->and($actividad->properties['related']['id'])->toBe($cliente->fresh()->persona_id)
        ->and(Activity::where('event', ActivityEvent::ClientUpdated->value)->exists())->toBeFalse();
});

test('el alta, reparación y baja de identidades revierten si falta la auditoría', function () {
    config(['identidad-clientes.escritura_habilitada' => false]);
    $payload = clientePayload(clienteFiscalCatalogs());
    $this->actingAs(actingAsSuperAdmin())->postJson(route('api.clientes.store'), $payload)->assertCreated();
    $cliente = Cliente::sole();
    config(['identidad-clientes.escritura_habilitada' => true]);
    app(ActivityLogStatus::class)->disable();

    $this->postJson(route('api.clientes.store'), $payload)->assertStatus(503)
        ->assertJsonPath('message', 'La auditoría de identidad no está disponible. Intenta de nuevo.');
    $this->patchJson(route('api.clientes.update', $cliente), ['email' => $cliente->email])->assertStatus(503);
    $edicion = route('clientes.edit', $cliente);
    $this->from($edicion)->patch(route('clientes.update', $cliente), ['email' => $cliente->email], ['X-Inertia' => 'true'])
        ->assertStatus(303)->assertRedirect($edicion)
        ->assertSessionHasErrors(['cliente' => 'La auditoría de identidad no está disponible. Intenta de nuevo.']);
    expect($cliente->fresh()->persona_id)->toBeNull()->and(Cliente::count())->toBe(1)
        ->and(Persona::count())->toBe(0)->and(PersonaContacto::count())->toBe(0);

    app(ActivityLogStatus::class)->enable();
    $this->patchJson(route('api.clientes.update', $cliente), ['email' => $cliente->email])->assertOk();
    Storage::fake('local');
    Storage::disk('local')->put('evidencia.pdf', 'Evidencia sintética');
    $cliente->documentos()->where('tipo', 'ine')->update(['disk' => 'local', 'path' => 'evidencia.pdf']);
    app(ActivityLogStatus::class)->disable();

    $this->deleteJson(route('api.clientes.destroy', $cliente))->assertStatus(503);
    $this->artisan('clientes:identidad-rellenar')->expectsOutputToContain('Activa ACTIVITY_LOGGER_ENABLED')->assertFailed();
    expect($cliente->fresh()->persona_id)->not->toBeNull()->and(Persona::count())->toBe(1);
    Storage::disk('local')->assertExists('evidencia.pdf');

    app(ActivityLogStatus::class)->enable();
    config(['activitylog.database_connection' => 'auditoria_separada']);
    $this->deleteJson(route('api.clientes.destroy', $cliente))->assertStatus(503);
    $this->artisan('clientes:identidad-rellenar')->expectsOutputToContain('Configura ACTIVITY_LOGGER_DB_CONNECTION')->assertFailed();
    config(['activitylog.database_connection' => null]);
    expect($cliente->fresh()->persona_id)->not->toBeNull()
        ->and(Activity::where('event', ActivityEvent::ClientDeleted->value)->exists())->toBeFalse();
    Storage::disk('local')->assertExists('evidencia.pdf');
});

test('el relleno conserva claves, archivos y propietarios en un inventario histórico', function () {
    Storage::fake('local');
    $actor = actingAsSuperAdmin();
    $sucursal = $actor->current_sucursal_id;
    $titular = Cliente::factory()->create(['sucursal_id' => $sucursal, 'email' => 'compartido@example.test']);
    $aval = Cliente::factory()->create(['sucursal_id' => Sucursal::factory()->create()->id, 'email' => $titular->email]);
    $titular->referencias()->create(['tipo' => 'personal', 'nombre' => 'Referencia', 'telefono' => '5512345678']);
    $vinculo = $titular->vinculos()->create(['cliente_vinculado_id' => $aval->id, 'rol' => 'aval']);
    $garantia = $titular->garantias()->create(['propietario_cliente_id' => $aval->id, 'tipo' => 'prendaria', 'descripcion' => 'Prueba']);
    Storage::disk('local')->put('evidencia.pdf', 'Documento sintético');
    $documento = $titular->documentos()->create(['tipo' => 'ine', 'estado' => 'recibido', 'disk' => 'local', 'path' => 'evidencia.pdf']);
    $plantilla = DocumentoPlantilla::create(['clave' => 'identidad-qa', 'nombre' => 'Identidad QA', 'tipo' => 'consentimiento_sic', 'creada_por' => $actor->id]);
    $version = $plantilla->versiones()->create(['numero' => 1, 'estado' => 'activa', 'contenido_html' => '<p>Prueba</p>', 'contenido_hash' => str_repeat('a', 64)]);
    Storage::disk('local')->put('generado.pdf', 'Original generado');
    $generado = $titular->documentosGenerados()->create(['documento_plantilla_version_id' => $version->id,
        'documentable_type' => 'clientes', 'documentable_id' => $titular->id, 'estado' => 'generado',
        'idempotency_key' => Str::uuid(), 'datos_utilizados' => [], 'disk' => 'local', 'path' => 'generado.pdf', 'solicitado_en' => now()]);
    [, , , $consentimiento] = sicQaFixture($titular, $actor);
    $consentimientoComunicacion = CommunicationConsent::create(['team_id' => $actor->current_team_id,
        'cliente_id' => $titular->id, 'channel' => 'email', 'purpose' => 'account_service', 'contact_hash' => str_repeat('b', 64),
        'source' => 'prueba', 'evidence_reference' => 'QA-02', 'recorded_by' => $actor->id, 'granted_at' => now()]);
    $consulta = historicalSicQuery($titular, ['consentimiento_id' => $consentimiento->id]);
    $consulta->results()->create(['tipo_registro' => 'score', 'data' => ['ejemplo' => true]]);
    app(SicOperacionService::class)->evidencia($consulta, 'historico', ['solo_prueba' => true]);
    $solicitud = Solicitud::create(['cliente_id' => $titular->id, 'sucursal_id' => $sucursal, 'creada_por' => $actor->id,
        'responsable_id' => $actor->id, 'clave_creacion' => (string) Str::uuid(), 'creacion_hash' => str_repeat('a', 64), 'estado' => 'cancelada']);

    expect(Artisan::call('clientes:identidad-conciliar', ['--capturar' => true]))->toBe(0);
    $archivo = Storage::disk('local')->files('conciliacion-identidad')[0];
    $referencia = pathinfo($archivo, PATHINFO_FILENAME);
    expect(Storage::disk('local')->get($archivo))->not->toContain($titular->email, 'evidencia.pdf', 'NO_EXPONER_RESPUESTA');

    $this->artisan('clientes:identidad-rellenar', ['--lote' => 1])->assertSuccessful();
    expect($titular->fresh()->persona->categoria)->toBe('cliente')->and($aval->fresh()->persona->categoria)->toBeNull()
        ->and($aval->fresh()->persona_id)->not->toBe($titular->fresh()->persona_id)
        ->and(PersonaContacto::where('tipo', 'email')->where('valor', $titular->email)->count())->toBe(2);
    $this->artisan('clientes:identidad-conciliar', ['--comparar' => $referencia])->expectsOutput('La identidad, los titulares y los archivos coinciden.')->assertSuccessful();
    expect($solicitud->fresh()->cliente_id)->toBe($titular->id)->and($consulta->fresh()->consentimiento_id)->toBe($consentimiento->id)
        ->and($vinculo->fresh()->cliente_vinculado_id)->toBe($aval->id)->and($garantia->fresh()->propietario_cliente_id)->toBe($aval->id)
        ->and($documento->fresh()->path)->toBe('evidencia.pdf')->and($generado->fresh()->cliente_id)->toBe($titular->id)
        ->and(Storage::disk('local')->get($generado->path))->toBe('Original generado')
        ->and($consentimientoComunicacion->fresh()->cliente_id)->toBe($titular->id);

    $garantia->update(['propietario_cliente_id' => $titular->id]);
    $consentimientoComunicacion->update(['contact_hash' => str_repeat('c', 64)]);
    Storage::disk('local')->put('evidencia.pdf', 'Otros bytes');
    $this->artisan('clientes:identidad-conciliar', ['--comparar' => $referencia])
        ->expectsOutput('Inventario con diferencias en cliente_garantias, cliente_documentos, communication_consents.')->assertFailed();

    $actividad = Activity::where('event', ActivityEvent::ClientIdentityBatch->value)->firstOrFail();
    expect($actividad->causer_id)->toBeNull()->and($actividad->team_id)->toBeNull()->and($actividad->sucursal_id)->toBeNull()
        ->and($actividad->properties['result'])->toBe('aplicado')
        ->and($actividad->properties->toJson())->not->toContain($titular->email, 'evidencia.pdf');
    expect(Activity::where('event', ActivityEvent::ClientIdentityReconciled->value)->get()->pluck('properties.result')->all())
        ->toBe(['capturada', 'coincide', 'con_diferencias']);

    $baseAnterior = json_decode(Storage::disk('local')->get($archivo), true, flags: JSON_THROW_ON_ERROR);
    $baseAnterior['version'] = 1;
    Storage::disk('local')->put($archivo, json_encode($baseAnterior, JSON_THROW_ON_ERROR));
    $this->artisan('clientes:identidad-conciliar', ['--comparar' => $referencia])
        ->expectsOutput('El formato de la referencia cambió. Captura otra a partir de la copia original anterior al relleno.')->assertFailed();
    expect(Activity::where('event', ActivityEvent::ClientIdentityReconciled->value)->latest('id')->first()->properties['result'])
        ->toBe('referencia_incompatible');
});

test('un lote fallido revierte la identidad y se reanuda desde el último confirmado', function () {
    $sucursal = Sucursal::factory()->create();
    [$primero, $segundo] = Cliente::factory()->count(2)->create(['sucursal_id' => $sucursal->id])->all();
    $auditoria = app(ActivityLogService::class);
    $this->mock(ActivityLogService::class, function ($mock) use ($auditoria, $segundo) {
        $mock->shouldReceive('log')->andReturnUsing(function ($evento, $descripcion, $sujeto, $metadatos) use ($auditoria, $segundo) {
            if ($metadatos['result'] === 'aplicado' && str_ends_with($metadatos['state'], '-'.$segundo->id)) {
                throw new RuntimeException('Fallo sintético de auditoría');
            }

            return $auditoria->log($evento, $descripcion, metadata: $metadatos, inheritActorContext: false);
        });
    });
    $this->artisan('clientes:identidad-rellenar', ['--lote' => 1])->assertFailed();
    expect($primero->fresh()->persona_id)->not->toBeNull()->and($segundo->fresh()->persona_id)->toBeNull()
        ->and(Persona::count())->toBe(1)->and(PersonaContacto::count())->toBe(2);
    expect(Activity::where('event', ActivityEvent::ClientIdentityBatch->value)->get()->pluck('properties.result')->all())
        ->toBe(['aplicado', 'fallido']);

    $this->app->instance(ActivityLogService::class, $auditoria);
    $this->artisan('clientes:identidad-rellenar', ['--desde-id' => $primero->id, '--hasta-id' => $segundo->id])->assertSuccessful();
    $identidades = Persona::orderBy('id')->get()->toArray();
    $contactos = PersonaContacto::orderBy('id')->get()->toArray();
    $this->artisan('clientes:identidad-rellenar')->assertSuccessful();
    expect(Persona::orderBy('id')->get()->toArray())->toBe($identidades)
        ->and(PersonaContacto::orderBy('id')->get()->toArray())->toBe($contactos);
});

test('la reversión conserva el vínculo y permite recuperar cambios capturados con la bandera apagada', function () {
    config(['identidad-clientes.escritura_habilitada' => false]);
    $catalogos = clienteFiscalCatalogs();
    $this->actingAs(actingAsSuperAdmin())->postJson(route('api.clientes.store'), clientePayload($catalogos))->assertCreated();
    $cliente = Cliente::sole();
    expect($cliente->persona_id)->toBeNull();
    $this->artisan('clientes:identidad-rellenar')->assertSuccessful();
    $persona = $cliente->fresh()->persona;

    config(['identidad-clientes.escritura_habilitada' => true]);
    $this->patchJson(route('api.clientes.update', $cliente), ['email' => 'activo@example.test'])->assertOk();
    config(['identidad-clientes.escritura_habilitada' => false]);
    $this->patchJson(route('api.clientes.update', $cliente), ['email' => 'en-pausa@example.test'])->assertOk();
    expect($cliente->fresh()->email)->toBe('en-pausa@example.test')
        ->and($persona->contactos()->where('tipo', 'email')->sole()->valor)->toBe('activo@example.test');

    $this->artisan('clientes:identidad-rellenar')->assertSuccessful();
    expect($cliente->fresh()->persona_id)->toBe($persona->id)
        ->and($persona->contactos()->where('tipo', 'email')->sole()->valor)->toBe('en-pausa@example.test');
    $this->deleteJson(route('api.clientes.destroy', $cliente))->assertNoContent();
    expect(Cliente::count())->toBe(0)->and(Persona::count())->toBe(0)->and(PersonaContacto::count())->toBe(0);
});

test('el relleno identifica un enlace cruzado sin reasignar expedientes', function () {
    $sucursal = Sucursal::factory()->create();
    $titular = Cliente::factory()->create(['sucursal_id' => $sucursal->id]);
    $otro = Cliente::factory()->create(['sucursal_id' => $sucursal->id]);
    $persona = new Persona;
    $persona->forceFill(['cliente_origen_id' => $titular->id])->save();
    $otro->forceFill(['persona_id' => $persona->id])->save();

    $this->artisan('clientes:identidad-rellenar')->assertFailed();
    expect($titular->fresh()->persona_id)->toBeNull()->and($otro->fresh()->persona_id)->toBe($persona->id)
        ->and(Persona::count())->toBe(1)->and(PersonaContacto::count())->toBe(0);
});
