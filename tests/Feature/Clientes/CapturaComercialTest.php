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

test('la coincidencia externa es opaca y el origen resuelve una sola vez', function () {
    $origen = actorComercial(['create prospectos', 'reuse prospectos', 'resolve prospectos']);
    $solicitante = actorComercial(['create prospectos', 'read prospectos', 'reuse prospectos']);
    $this->actingAs($origen)->post(route('prospectos.store'), datosComerciales('Titular reservado'))->assertRedirect();
    $persona = Persona::sole();
    $datos = datosComerciales('Nombre aportado');
    $this->actingAs($solicitante)->postJson(route('prospectos.buscar'), $datos)
        ->assertExactJson(['locales' => [], 'requiere_confirmar_distinta' => false, 'aviso_externo' => true, 'revision_local' => null]);
    $this->postJson(route('prospectos.store'), $datos + ['persona_id' => $persona->id])->assertUnprocessable();
    $this->post(route('prospectos.store'), $datos)->assertRedirect();
    $this->post(route('prospectos.store'), $datos)->assertRedirect();
    $captura = CapturaComercial::where('estado', 'pendiente')->sole();
    expect($captura->persona_id)->toBeNull();
    $this->get(route('prospectos.index', ['captura' => $captura->id]))->assertOk()->assertDontSee('Titular reservado');
    $ruta = route('prospectos.resolver', $captura);
    $resolucion = ['accion' => 'vincular', 'persona_id' => $persona->id];
    $this->patch($ruta, $resolucion)->assertNotFound();
    $this->actingAs($origen)->patch($ruta, $resolucion)->assertRedirect();
    $this->patch($ruta, $resolucion)->assertRedirect();
    $this->patchJson($ruta, ['accion' => 'distinta'])->assertJsonValidationErrors('resolucion');
    expect($captura->fresh()->persona_id)->toBe($persona->id);
    expect(Activity::where('event', ActivityEvent::CommercialLinkResolved->value)->count())->toBe(1);
    $actividad = Activity::where('event', ActivityEvent::CommercialLinkResolved->value)->sole();
    expect($actividad->causer_id)->toBe($origen->id)
        ->and($actividad->properties->toJson())->not->toContain('Titular reservado', 'compartido@example.test');
});

test('un contacto compartido en la sucursal admite otra persona tras confirmación', function () {
    $actor = actorComercial(['create prospectos', 'reuse prospectos']);
    $this->actingAs($actor)->post(route('prospectos.store'), datosComerciales('Persona uno'))->assertRedirect();
    $moral = array_replace(datosComerciales('Empresa dos'), ['tipo_persona' => 'moral', 'atendio' => 'Representante']);
    $this->postJson(route('prospectos.store'), $moral)->assertJsonValidationErrors('nombre');
    $revision = $this->postJson(route('prospectos.buscar'), $moral)->assertOk()->json('revision_local');
    $this->postJson(route('prospectos.store'), $moral + ['confirmar_distinta' => true, 'revision_local' => str_repeat('a', 64)])
        ->assertJsonValidationErrors('nombre');
    $this->post(route('prospectos.store'), $moral + ['confirmar_distinta' => true, 'revision_local' => $revision])->assertRedirect();
    $this->postJson(route('prospectos.store'), datosComerciales('Persona tres') + [
        'confirmar_distinta' => true, 'revision_local' => $revision,
    ])->assertJsonValidationErrors('nombre');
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
    $this->post(route('prospectos.store'), $datos + ['persona_id' => $persona->id])->assertRedirect();
    $this->delete(route('clientes.destroy', $cliente))->assertRedirect();
    $this->assertDatabaseCount('clientes', 0)->assertDatabaseCount('persona_contactos', 0);
    expect($persona->fresh()->cliente_origen_id)->toBeNull()
        ->and(CapturaComercial::sole()->persona_id)->toBe($persona->id);
});

test('rechaza un contexto obsoleto y revierte una captura sin auditoría', function () {
    $actor = actorComercial(['create prospectos']);
    $datos = datosComerciales('Captura sin efecto');
    $this->actingAs($actor)->postJson(route('prospectos.store'), $datos + [
        'contexto' => [$actor->current_team_id, $actor->current_sucursal_id + 1],
    ])->assertJsonValidationErrors('contexto');
    app(\Spatie\Activitylog\ActivityLogStatus::class)->disable();
    $this->postJson(route('prospectos.store'), $datos)->assertStatus(503);
    $this->assertDatabaseCount('capturas_comerciales', 0)->assertDatabaseCount('personas', 0);
});

test('valida el mínimo comercial en español y normaliza el prefijo antes de persistir', function () {
    $actor = actorComercial(['create prospectos']);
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
