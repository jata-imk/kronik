<?php

use App\Enums\ActivityEvent;
use App\Models\Activity;
use App\Models\CapturaComercial;
use App\Models\Cliente;
use App\Models\Persona;
use App\Models\Solicitud;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->withoutVite();
    activarEmpresaPrueba();
    config(['identidad-clientes.escritura_habilitada' => true]);
    $this->actor = actingAsSuperAdmin();
    $this->actingAs($this->actor)->post(route('prospectos.store'), [
        'nombre' => 'Ana García', 'tipo_persona' => 'fisica', 'email' => 'ana@example.test',
        'operacion' => (string) Str::uuid(),
    ])->assertSessionHasNoErrors();
    $this->datos = ['captura_id' => CapturaComercial::sole()->id, 'clave_creacion' => (string) Str::uuid()];
});

test('convierte una vez y conserva identidad al cancelar y solicitar de nuevo', function () {
    foreach ([1, 2] as $intento) {
        $this->post(route('solicitudes.store'), $this->datos)->assertSessionHasNoErrors();
    }
    $solicitud = Solicitud::sole();
    expect($solicitud->cliente_id)->toBeNull()->and($solicitud->persona->categoria)->toBe('cliente');
    $this->get(route('solicitudes.show', $solicitud))->assertOk();
    $this->get(route('solicitudes.edit', $solicitud))->assertOk();
    $this->get(route('solicitudes.paquete.show', $solicitud))->assertNotFound();
    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'cancelar', 'lock_version' => 0,
        'motivo' => 'Cancelación de prueba'])->assertSessionHasNoErrors();
    expect(Persona::sole()->categoria)->toBe('cliente');
    $this->post(route('solicitudes.store'), [...$this->datos, 'clave_creacion' => (string) Str::uuid()])->assertSessionHasNoErrors();
    expect(Solicitud::count())->toBe(2);
    $evento = Activity::where('event', ActivityEvent::PersonConverted->value)->sole();
    expect($evento->causer_id)->toBe($this->actor->id)->and($evento->subject_id)->toBe($solicitud->persona_id)
        ->and($evento->properties->toJson())->not->toContain('ana@example.test');
});

test('rechaza expediente ajeno y completa el propio conservando la persona', function () {
    $this->post(route('solicitudes.store'), $this->datos)->assertSessionHasNoErrors();
    $s = Solicitud::sole();
    $otro = Cliente::factory()->create(['sucursal_id' => $s->sucursal_id]);
    $this->post(route('solicitudes.vincular', $s), ['cliente_id' => $otro->id, 'lock_version' => 0])->assertSessionHasErrors('cliente_id');
    expect($s->fresh()->cliente_id)->toBeNull();
    $this->post(route('clientes.store', ['solicitud' => $s->id, 'version' => 0]), clientePayload(clienteFiscalCatalogs()))
        ->assertSessionHasNoErrors();
    expect($s->fresh()->cliente->persona_id)->toBe($s->persona_id)->and(Persona::count())->toBe(1);
});

test('la falla del alta revierte la conversión y la actividad', function () {
    $this->withoutExceptionHandling();
    $this->mock(\App\Services\ActivityLogService::class, function ($mock) {
        $mock->shouldReceive('log')->once()->withArgs(fn ($event) => $event === ActivityEvent::PersonConverted)->passthru();
        $mock->shouldReceive('log')->once()->withArgs(fn ($event) => $event === ActivityEvent::ApplicationCreated)->andThrow(new RuntimeException('Fallo simulado'));
    });
    expect(fn () => $this->post(route('solicitudes.store'), $this->datos))->toThrow(RuntimeException::class, 'Fallo simulado');
    expect(Persona::sole()->categoria)->toBeNull()->and(Solicitud::count())->toBe(0)
        ->and(Activity::where('event', ActivityEvent::PersonConverted->value)->count())->toBe(0);
});

test('comprueba otra vez la pertenencia al enviar y mantiene la categoría tras rechazo', function () {
    $this->post(route('solicitudes.store'), $this->datos)->assertSessionHasNoErrors();
    $s = Solicitud::sole();
    $this->post(route('clientes.store', ['solicitud' => $s->id, 'version' => 0]),
        clientePayload(clienteFiscalCatalogs(), ['rfc' => 'XAXX010101000']))->assertSessionHasNoErrors();
    $s->refresh();
    $original = $s->cliente_id;
    $datos = solicitudDatos($s->cliente, solicitudProducto($this->actor->id));
    unset($datos['cliente_id'], $datos['clave_creacion']);
    $this->put(route('solicitudes.update', $s), $datos + ['lock_version' => 1])->assertSessionHasNoErrors();
    $s->update(['cliente_id' => Cliente::factory()->create(['sucursal_id' => $s->sucursal_id])->id]);
    $this->post(route('solicitudes.enviar', $s), ['lock_version' => 2])->assertSessionHasErrors('expediente');
    expect($s->revisiones()->count())->toBe(0);
    $s->update(['cliente_id' => $original]);
    $this->post(route('solicitudes.enviar', $s), ['lock_version' => 2])->assertSessionHasNoErrors();
    expect($s->revisiones()->sole()->snapshot['avisos_expediente'])->toContain('RFC genérico: identidad fiscal propia pendiente.');
    $this->post(route('solicitudes.resolver', $s), ['lock_version' => 3, 'accion' => 'rechazar', 'motivo' => 'Prueba de rechazo'])->assertSessionHasNoErrors();
    expect($s->persona->categoria)->toBe('cliente')->and($s->revisiones()->count())->toBe(1);
});

test('la sucursal de atención conserva la solicitud aunque el expediente sea de otra oficina', function () {
    $this->post(route('solicitudes.store'), $this->datos)->assertSessionHasNoErrors();
    $primera = Solicitud::sole();
    $this->post(route('clientes.store', ['solicitud' => $primera->id, 'version' => 0]), clientePayload(clienteFiscalCatalogs()))
        ->assertSessionHasNoErrors();
    $actor = actingAsSuperAdmin();
    $datos = ['nombre' => 'Ana García', 'tipo_persona' => 'fisica', 'email' => 'ana@example.test', 'operacion' => (string) Str::uuid()];
    $revision = $this->actingAs($actor)->postJson(route('prospectos.buscar'), $datos)->assertOk()->json('revision');
    $this->post(route('prospectos.store'), $datos + ['persona_id' => $primera->persona_id, 'revision' => $revision])->assertSessionHasNoErrors();
    $captura = CapturaComercial::where('sucursal_id', $actor->current_sucursal_id)->sole();
    $this->post(route('solicitudes.store'), ['captura_id' => $captura->id, 'clave_creacion' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $otra = Solicitud::latest('id')->first();
    expect($otra->sucursal_id)->toBe($actor->current_sucursal_id)->and($otra->cliente_id)->toBe($primera->fresh()->cliente_id)
        ->and($otra->cliente->sucursal_id)->toBe($primera->sucursal_id)
        ->and(Activity::where('event', ActivityEvent::ApplicationCreated->value)->where('subject_id', $otra->id)->sole()->sucursal_id)->toBe($actor->current_sucursal_id);
});

test('vincula desde otra solicitud de la misma persona una vez y audita el contexto', function () {
    $this->actor->sucursales()->detach();
    $this->post(route('solicitudes.store'), $this->datos)->assertSessionHasNoErrors();
    $primera = Solicitud::sole();
    $this->post(route('solicitudes.store'), [...$this->datos, 'clave_creacion' => (string) Str::uuid()])->assertSessionHasNoErrors();
    $otra = Solicitud::latest('id')->first();
    $this->post(route('clientes.store', ['solicitud' => $primera->id, 'version' => 0]), clientePayload(clienteFiscalCatalogs()))->assertSessionHasNoErrors();
    $datos = ['cliente_id' => $primera->fresh()->cliente_id, 'lock_version' => 0];
    $this->post(route('solicitudes.vincular', $otra), $datos)->assertSessionHasNoErrors();
    $this->post(route('solicitudes.vincular', $otra), $datos)->assertSessionHasErrors('solicitud');
    $evento = Activity::where('event', ActivityEvent::ApplicationLinked->value)->where('subject_id', $otra->id)->sole();
    expect($evento->causer_id)->toBe($this->actor->id)->and($evento->sucursal_id)->toBe($otra->sucursal_id)
        ->and($otra->fresh()->cliente_id)->toBe($datos['cliente_id']);
});

test('exige autorización, escritura activa y captura confirmada de la oficina', function () {
    $this->actor->forceFill(['is_super_admin' => false])->save();
    grantTeamPermissions($this->actor, $this->actor->currentTeam, ['read solicitudes', 'read clientes']);
    $this->post(route('solicitudes.store'), $this->datos)->assertForbidden();
    grantTeamPermissions($this->actor, $this->actor->currentTeam, ['create solicitudes']);
    config(['identidad-clientes.escritura_habilitada' => false]);
    $this->post(route('solicitudes.store'), $this->datos)->assertForbidden();
    config(['identidad-clientes.escritura_habilitada' => true]);
    $captura = CapturaComercial::sole();
    $captura->update(['estado' => 'pendiente', 'persona_id' => null]);
    $this->post(route('solicitudes.store'), $this->datos)->assertSessionHasErrors('captura_id');
    $this->actingAs(actingAsSuperAdmin())->post(route('solicitudes.store'), $this->datos)->assertNotFound();
    expect(Solicitud::count())->toBe(0);
});
