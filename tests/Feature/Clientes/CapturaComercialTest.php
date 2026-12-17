<?php

use App\Enums\ActivityEvent;
use App\Models\Activity;
use App\Models\CapturaComercial;
use App\Models\Persona;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    config(['identidad-clientes.escritura_habilitada' => true]);
    activarEmpresaPrueba();
});

function actorComercial(array $permisos): \App\Models\User
{
    $actor = actingAsSuperAdmin();
    $actor->forceFill(['is_super_admin' => false])->save();
    grantTeamPermissions($actor, $actor->currentTeam, $permisos);

    return $actor;
}

function datosComerciales(string $nombre): array
{
    return ['nombre' => $nombre, 'tipo_persona' => 'fisica', 'email' => 'compartido@example.test',
        'operacion' => (string) Str::uuid()];
}

test('vincula directamente o después desde la sucursal de atención sin duplicar ni pedir al origen', function () {
    $origen = actorComercial(['create clientes']);
    $actor = actorComercial(['create clientes']);
    $this->actingAs($origen)->post(route('prospectos.store'), datosComerciales('Titular'))->assertRedirect();
    $datos = datosComerciales('Cliente');
    $busqueda = $this->actingAs($actor)->postJson(route('prospectos.buscar'), $datos)->assertOk()
        ->assertJsonCount(1, 'candidatos')->assertJsonMissingPath('candidatos.0.email')->json();
    $id = Persona::sole()->id;
    $decision = ['revision' => $busqueda['revision'], 'persona_id' => $id];
    $this->post(route('prospectos.store'), $datos + ['pendiente' => true])->assertRedirect();
    $captura = CapturaComercial::whereNull('persona_id')->sole();
    $ruta = route('prospectos.resolver', $captura);
    $this->actingAs($origen)->patch($ruta, $decision + ['accion' => 'vincular'])->assertNotFound();
    $this->actingAs($actor)->post(route('prospectos.store'), datosComerciales('Cliente') + $decision)->assertRedirect();
    foreach ([1, 2] as $intento) {
        $this->patch($ruta, $decision + ['accion' => 'vincular'])->assertRedirect();
    }
    $this->assertDatabaseCount('persona_sucursal', 2)->assertDatabaseCount('personas', 1);
    expect($captura->fresh()->persona_id)->toBe($id);
    $capturado = Activity::where('event', ActivityEvent::CommercialCaptured->value)->first();
    expect($capturado)->not->toBeNull()
        ->and($capturado->causer_id)->toBe($origen->id)
        ->and($capturado->sucursal_id)->toBe($origen->current_sucursal_id)
        ->and($capturado->properties->toJson())->not->toContain('compartido@example.test');
    $evento = Activity::where('event', ActivityEvent::CommercialLinked->value)->sole();
    expect($evento->causer_id)->toBe($actor->id)->and($evento->sucursal_id)->toBe($actor->current_sucursal_id)
        ->and($evento->properties['related']['id'])->toBe($id)
        ->and($evento->properties->toJson())->not->toContain('compartido@example.test');
    expect(Activity::where('event', ActivityEvent::CommercialLinkResolved->value)->count())->toBe(1);
});

test('un contacto compartido en la sucursal admite otra persona tras confirmación', function () {
    $actor = actorComercial(['create clientes']);
    $this->actingAs($actor)->post(route('prospectos.store'), datosComerciales('Persona uno'))->assertRedirect();
    $moral = array_replace(datosComerciales('Empresa dos'), ['tipo_persona' => 'moral', 'atendio' => 'Representante']);
    $this->postJson(route('prospectos.store'), $moral)->assertJsonValidationErrors('nombre');
    $revision = $this->postJson(route('prospectos.buscar'), $moral)->assertOk()->json('revision');
    $this->postJson(route('prospectos.store'), $moral + ['confirmar_distinta' => true, 'revision' => str_repeat('a', 64)])
        ->assertJsonValidationErrors('nombre');
    $this->post(route('prospectos.store'), $moral + ['confirmar_distinta' => true, 'revision' => $revision])->assertRedirect();
    $this->postJson(route('prospectos.store'), datosComerciales('Persona tres') + [
        'confirmar_distinta' => true, 'revision' => $revision,
    ])->assertJsonValidationErrors('nombre');
    expect(Activity::where('event', ActivityEvent::CommercialDistinct->value)->count())->toBe(1);
    $this->assertDatabaseCount('personas', 2)->assertDatabaseCount('persona_contactos', 2);
});

test('conserva la persona comercial al eliminar su expediente de origen', function () {
    $actor = actingAsSuperAdmin();
    $datos = datosComerciales('Identidad reutilizada');
    $this->actingAs($actor)->postJson(route('api.clientes.store'), array_replace(
        clientePayload(clienteFiscalCatalogs()), ['email' => $datos['email']],
    ))->assertCreated();
    $cliente = \App\Models\Cliente::sole();
    $persona = Persona::sole();
    $this->post(route('prospectos.store'), $datos + ['persona_id' => $persona->id, 'revision' => $this->postJson(route('prospectos.buscar'), $datos)->json('revision')])->assertRedirect();
    $this->delete(route('clientes.destroy', $cliente))->assertRedirect();
    $this->assertDatabaseCount('clientes', 0)->assertDatabaseCount('persona_contactos', 0);
    expect($persona->fresh()->cliente_origen_id)->toBeNull()
        ->and(CapturaComercial::sole()->persona_id)->toBe($persona->id);
});

test('rechaza un contexto obsoleto y revierte una captura sin auditoría', function () {
    $actor = actorComercial(['create clientes']);
    $datos = datosComerciales('Captura sin efecto');
    $this->actingAs($actor)->postJson(route('prospectos.store'), $datos + [
        'contexto' => [$actor->current_team_id, $actor->current_sucursal_id + 1],
    ])->assertJsonValidationErrors('contexto');
    app(\Spatie\Activitylog\ActivityLogStatus::class)->disable();
    $this->postJson(route('prospectos.store'), $datos)->assertStatus(503);
    $this->assertDatabaseCount('capturas_comerciales', 0)->assertDatabaseCount('personas', 0);
});

test('valida el mínimo comercial en español y normaliza el prefijo antes de persistir', function () {
    $actor = actorComercial(['create clientes']);
    $this->actingAs($actor)->postJson(route('prospectos.store'), [
        'nombre' => 'Persona de prueba', 'tipo_persona' => 'fisica', 'operacion' => 'inválida',
    ])->assertUnprocessable()
        ->assertJsonPath('errors.telefono.0', 'Ingresa un teléfono o un correo electrónico.')
        ->assertJsonPath('errors.operacion.0', 'La referencia de la captura es inválida. Abre el formulario de nuevo.');
    $this->post(route('prospectos.store'), [
        'nombre' => 'Persona de prueba', 'tipo_persona' => 'fisica', 'operacion' => (string) Str::uuid(),
        'codigo_pais' => '+1234', 'telefono' => '0123456',
    ])->assertRedirect();
    expect(CapturaComercial::sole()->codigo_pais)->toBe('1234');
});

test('cambiar de sucursal desde una ficha devuelve a Prospectos sin la selección anterior', function (string $ruta) {
    $actor = actingAsSuperAdmin();
    $sucursal = \App\Models\Sucursal::factory()->create(['activa' => true]);

    $this->actingAs($actor)
        ->from(url('/').$ruta.'?captura=5&modo=revision')
        ->put(route('current-sucursal.update'), ['sucursal_id' => $sucursal->id])
        ->assertRedirect(route('prospectos.index'));
})->with(['/prospectos', '/prospectos/']);

test('el vínculo abre el expediente sin exponer operaciones ni conceder edición en otra sucursal', function () {
    $origen = actingAsSuperAdmin();
    $datos = datosComerciales('Enlace comercial');
    $this->actingAs($origen)->postJson(route('api.clientes.store'), array_replace(
        clientePayload(clienteFiscalCatalogs()), ['email' => $datos['email']]))->assertCreated();
    $cliente = \App\Models\Cliente::sole();
    $actor = actorComercial(['read clientes', 'update clientes', 'read solicitudes', 'read creditos']);
    $this->actingAs($actor)->getJson(route('api.clientes.show', $cliente))->assertForbidden();
    $this->getJson(route('api.clientes.index'))->assertJsonCount(0, 'data');
    $busqueda = $this->postJson(route('prospectos.buscar'), $datos)->assertOk()->json();
    $this->post(route('prospectos.store'), $datos + ['persona_id' => $cliente->persona_id, 'revision' => $busqueda['revision']])->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson(route('api.clientes.show', $cliente))->assertOk();
    $this->getJson(route('api.clientes.index', ['scope' => 'current']))->assertJsonCount(1, 'data');
    $this->get(route('clientes.expediente.show', $cliente))->assertInertia(fn ($page) => $page
        ->where('can.update', false)->where('can.read_documents', true)->where('can.download_documents', true));
    $this->get(route('clientes.edit', $cliente))->assertForbidden();
    $solicitud = \App\Models\Solicitud::create(['cliente_id' => $cliente->id, 'sucursal_id' => $cliente->sucursal_id,
        'creada_por' => $origen->id, 'responsable_id' => $origen->id, 'clave_creacion' => (string) Str::uuid(), 'creacion_hash' => str_repeat('a', 64)]);
    $this->get(route('solicitudes.index', ['scope' => 'all']))->assertInertia(fn ($page) => $page->where('solicitudes.total', 0));
    $this->get(route('solicitudes.show', $solicitud))->assertForbidden();
    $this->get(route('creditos.index', ['sucursal_id' => $cliente->sucursal_id]))->assertForbidden();
    expect($cliente->fresh()->sucursal_id)->toBe($origen->current_sucursal_id);
});

test('la primera atención histórica usa la fecha e identificador de la misma confirmación', function () {
    if (\Illuminate\Support\Facades\DB::getDriverName() !== 'sqlite' || \Illuminate\Support\Facades\DB::getDatabaseName() !== ':memory:') {
        $this->markTestSkipped('Recreación limitada a SQLite en memoria.');
    }
    $actor = actingAsSuperAdmin();
    $persona = Persona::create(['nombre' => 'Persona histórica', 'tipo_persona' => 'fisica']);
    foreach (['2026-12-15', '2026-12-13'] as $fecha) {
        $primera = CapturaComercial::create(datosComerciales('Persona histórica') + [
            'capturista_id' => $actor->id, 'team_id' => $actor->current_team_id, 'sucursal_id' => $actor->current_sucursal_id,
            'persona_id' => $persona->id, 'estado' => 'vinculada', 'created_at' => '2026-12-10', 'resuelta_at' => $fecha.' 00:00:00',
        ]);
    }
    $migration = require database_path('migrations/2026_12_15_130000_create_persona_sucursal.php');
    $migration->down();
    $migration->up();
    $this->assertDatabaseCount('persona_sucursal', 1)->assertDatabaseHas('persona_sucursal', [
        'primera_captura_id' => $primera->id, 'created_at' => '2026-12-13 00:00:00',
    ]);
});
