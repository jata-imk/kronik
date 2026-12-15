<?php

use App\Models\Cliente;
use App\Models\OriginacionPolitica;
use App\Models\ProductoVersion;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\OriginacionPoliticaService;
use App\Services\ProductoVersionService;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->withoutVite();
});

test('la pestaña de originación resume las reglas guardadas sin duplicar instrucciones ni referencias históricas', function () {
    $admin = actingAsSuperAdmin();
    $version = solicitudProducto($admin->id);
    politicaHistorica($version, $admin);
    $lector = User::factory()->withPersonalTeam()->create();
    $equipo = $lector->ownedTeams()->firstOrFail();
    $lector->forceFill(['current_team_id' => $equipo->id])->save();
    grantTeamPermissions($lector, $equipo, ['read productos-crediticios']);
    $antes = Activity::count();

    $this->actingAs($lector)->get(route('productos-crediticios.index', [
        'producto_id' => $version->producto_crediticio_id, 'version_id' => $version->id, 'modo' => 'consulta',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('productoSeleccionado.versionSeleccionada.originacion.condiciones_resumen', [
            'modalidad' => 'individual', 'sic' => 'manual_permitido', 'monto_maximo' => '50000.00',
            'vigencia_dias' => 15, 'documentos' => ['ine'],
        ])
        ->missing('productoSeleccionado.versionSeleccionada.politica_actual.condiciones')
        ->where('productoSeleccionado.versionSeleccionada.originacion.accion.parametros.modo', 'consulta'));
    expect(Activity::count())->toBe($antes);
});

/** New-policy payload without the retired internal reference and with empty evaluation instructions. */
function politicaSinTextos(string $perfil = 'individual', array $extra = []): array
{
    $dual = $perfil === 'dual';

    return ['version_anterior' => 0, 'modalidad' => $dual ? 'dual' : 'individual', 'sic' => $dual ? 'requerido' : 'manual_permitido',
        ...($dual ? ['sic_apis' => ['fico_score_v2', 'fintech'], 'sic_sin_score' => 'evaluacion_manual'] : []),
        'monto_maximo' => '40000.00', 'vigencia_dias' => 20, 'documentos' => ['ine', 'comprobante_domicilio'],
        'criterio_capacidad' => '', 'confirmacion' => true, ...$extra];
}

/** Legacy policy as stored before ADR 0049, with the internal reference still in its immutable conditions. */
function politicaHistorica(ProductoVersion $version, User $actor): OriginacionPolitica
{
    $condiciones = ['modalidad' => 'individual', 'sic' => 'manual_permitido', 'monto_maximo' => '50000.00', 'vigencia_dias' => 15,
        'documentos' => ['ine'], 'referencia_validacion' => 'Acta histórica QA-7', 'criterio_capacidad' => 'Revisar ingresos históricos.'];

    return OriginacionPolitica::create(['producto_version_id' => $version->id, 'numero' => 1, 'creada_por' => $actor->id,
        'condiciones' => $condiciones, 'snapshot_hash' => hash('sha256', json_encode($condiciones))]);
}

function segundaVersion(ProductoVersion $v1, User $actor, string $montoMaximo = '30000.00'): ProductoVersion
{
    $v2 = app(ProductoVersionService::class)->nuevaVersion($v1->producto, $v1, $actor->id);
    $v2->forceFill(['monto_maximo' => $montoMaximo])->save();

    return $v2->fresh();
}

test('alta de cada perfil acepta instrucciones vacías sin referencia interna', function (string $perfil) {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $version = solicitudProducto($actor->id);
    $this->actingAs($actor)->post(route('originacion-politicas.store', $version),
        politicaSinTextos($perfil, ['referencia_validacion' => 'Folio que ya no se captura']))->assertSessionHasNoErrors();
    $politica = OriginacionPolitica::sole();
    expect($politica->condiciones)->not->toHaveKey('referencia_validacion')
        ->and($politica->condiciones['criterio_capacidad'])->toBeNull()
        ->and($politica->condiciones['modalidad'])->toBe($perfil)
        ->and($politica->creada_por)->toBe($actor->id)
        ->and($politica->origen_politica_id)->toBeNull();
    expect(Activity::where('event', 'originacion.politica_created')->count())->toBe(1)
        ->and(Activity::where('event', 'originacion.politica_inherited')->count())->toBe(0);
})->with(['individual', 'dual']);

test('instrucciones de evaluación son opcionales pero limitadas y los errores están en español', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $version = solicitudProducto($actor->id);
    $this->actingAs($actor)->post(route('originacion-politicas.store', $version), politicaSinTextos('individual', ['criterio_capacidad' => str_repeat('a', 1001)]))
        ->assertSessionHasErrors('criterio_capacidad');
    expect(session('errors')->first('criterio_capacidad'))->toContain('instrucciones de evaluación')->not->toContain('validation.');
    $this->post(route('originacion-politicas.store', $version), politicaSinTextos('individual', ['criterio_capacidad' => '  Revisar estados de cuenta.  ']))->assertSessionHasNoErrors();
    expect(OriginacionPolitica::sole()->condiciones['criterio_capacidad'])->toBe('Revisar estados de cuenta.');
    $this->post(route('originacion-politicas.store', $version), politicaSinTextos('individual', ['version_anterior' => 1, 'confirmacion' => false]))
        ->assertSessionHasErrors('confirmacion');
    expect(session('errors')->first('confirmacion'))->not->toContain('validation.');
});

test('confirmar una política requiere permiso de gestión aunque se pueda consultar', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $admin = actingAsSuperAdmin();
    $version = solicitudProducto($admin->id);
    $lector = User::factory()->withPersonalTeam()->create();
    $lector->forceFill(['current_team_id' => $lector->ownedTeams()->first()->id])->save();
    grantTeamPermissions($lector, $lector->currentTeam, ['read productos-crediticios']);
    $this->actingAs($lector)->get(route('originacion-politicas.show', ['version' => $version->id, 'modo' => 'nueva']))
        ->assertInertia(fn (Assert $p) => $p->where('puedeCrear', false)->where('modoPolitica', 'consulta')->where('herencia', null));
    $this->post(route('originacion-politicas.store', $version), politicaSinTextos())->assertForbidden();
    expect(fn () => app(OriginacionPoliticaService::class)->crear($version, politicaSinTextos(), $lector))
        ->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
    expect(OriginacionPolitica::count())->toBe(0);
});

test('heredar v1/P2 a v2/P1 identifica el origen, señala el tope fuera de rango y conserva las anteriores', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $v1 = solicitudProducto($actor->id);
    $service = app(OriginacionPoliticaService::class);
    $p1 = politicaHistorica($v1, $actor);
    $p2 = $service->crear($v1, [...politicaSolicitudDatos(), 'version_anterior' => 1, 'vigencia_dias' => 25], $actor);
    $v2 = segundaVersion($v1, $actor);

    $this->actingAs($actor)->get(route('originacion-politicas.show', ['version' => $v2->id, 'modo' => 'nueva']))
        ->assertInertia(fn (Assert $p) => $p->where('herencia.politica_id', $p2->id)->where('herencia.numero', 2)
            ->where('herencia.version_numero', 1)->where('herencia.condiciones.vigencia_dias', 25)->where('politica', null));
    expect($service->resumen($v2, $actor)['herencia_disponible'])->toBeTrue()->and($service->resumen($v2, $actor)['estado'])->toBe('pendiente');

    $heredada = [...$p2->condiciones, 'version_anterior' => 0, 'origen_politica_id' => $p2->id, 'confirmacion' => true];
    $this->post(route('originacion-politicas.store', $v2), $heredada)->assertSessionHasErrors('monto_maximo');
    expect(session('errors')->first('monto_maximo'))->toContain('límite heredado')->toContain('$50,000.00 MXN')->toContain('$30,000.00 MXN');
    $this->post(route('originacion-politicas.store', $v2), [...$heredada, 'confirmacion' => false])->assertSessionHasErrors('confirmacion');
    expect(OriginacionPolitica::where('producto_version_id', $v2->id)->count())->toBe(0);

    $this->post(route('originacion-politicas.store', $v2), [...$heredada, 'monto_maximo' => '30000.00'])->assertSessionHasNoErrors();
    $nueva = OriginacionPolitica::where('producto_version_id', $v2->id)->sole();
    expect($nueva->numero)->toBe(1)->and($nueva->origen_politica_id)->toBe($p2->id)
        ->and($nueva->condiciones['vigencia_dias'])->toBe(25)->and($nueva->condiciones['monto_maximo'])->toBe('30000.00')
        ->and($nueva->condiciones)->not->toHaveKey('referencia_validacion');
    // Previous policies keep their conditions and historical reference.
    expect($p1->fresh()->condiciones['referencia_validacion'])->toBe('Acta histórica QA-7')
        ->and($p2->fresh()->condiciones)->toBe($p2->condiciones);
    $evento = Activity::where('event', 'originacion.politica_inherited')->sole();
    expect($evento->causer_id)->toBe($actor->id)->and($evento->properties['related'])->toBe(['type' => 'originacion_politica', 'id' => $nueva->id])
        ->and($evento->toJson())->not->toContain('Acta histórica')->not->toContain('Revisar ingresos');
    $this->get(route('originacion-politicas.show', ['version' => $v2->id, 'politica_id' => $nueva->id]))
        ->assertInertia(fn (Assert $p) => $p->where('politicaSeleccionada.origen.numero', 2)
            ->where('politicaSeleccionada.origen.producto_version.numero', 1)->where('politicaSeleccionada.creador.name', $actor->name)
            ->where('herencia', null));
    $this->get(route('originacion-politicas.show', ['version' => $v1->id, 'politica_id' => $p1->id]))
        ->assertInertia(fn (Assert $p) => $p->where('politicaSeleccionada.condiciones.referencia_validacion', 'Acta histórica QA-7'));
});

test('herencia rechaza orígenes ajenos, superados o una versión que ya tiene política', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $service = app(OriginacionPoliticaService::class);
    $v1 = solicitudProducto($actor->id);
    $p1 = $service->crear($v1, politicaSolicitudDatos(), $actor);
    $p2 = $service->crear($v1, [...politicaSolicitudDatos(), 'version_anterior' => 1], $actor);
    $ajeno = $service->crear(solicitudProducto($actor->id), politicaSolicitudDatos(), $actor);
    $v2 = segundaVersion($v1, $actor, '60000.00');
    $datos = fn (int $origen, int $anterior = 0) => [...politicaSinTextos(), 'version_anterior' => $anterior, 'origen_politica_id' => $origen];

    $this->actingAs($actor);
    foreach ([$ajeno->id, $p1->id, 999999] as $origen) {
        $this->post(route('originacion-politicas.store', $v2), $datos($origen))->assertSessionHasErrors('origen_politica_id');
        expect(session('errors')->first('origen_politica_id'))->toContain('versión anterior más reciente');
    }
    // A newer version cannot be the source of an older one.
    $this->post(route('originacion-politicas.store', $v2), $datos($p2->id))->assertSessionHasNoErrors();
    $p2v2 = OriginacionPolitica::where('producto_version_id', $v2->id)->sole();
    $this->post(route('originacion-politicas.store', $v2), $datos($p2->id, 1))->assertSessionHasErrors('origen_politica_id');
    expect(session('errors')->first('origen_politica_id'))->toContain('parte de la vigente');
    expect(fn () => $service->crear($v1, $datos($p2v2->id, 2), $actor))->toThrow(ValidationException::class);
    expect(OriginacionPolitica::count())->toBe(4);
});

test('una política nueva en la misma versión parte de la vigente y no ofrece herencia', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $service = app(OriginacionPoliticaService::class);
    $v1 = solicitudProducto($actor->id);
    $service->crear($v1, politicaSolicitudDatos(), $actor);
    $v2 = segundaVersion($v1, $actor, '60000.00');
    $p1 = $service->crear($v2, politicaSinTextos(), $actor);
    $this->actingAs($actor)->get(route('originacion-politicas.show', ['version' => $v2->id, 'modo' => 'nueva']))
        ->assertInertia(fn (Assert $p) => $p->where('herencia', null)->where('politica.id', $p1->id)->where('modoPolitica', 'nueva'));
    $resumen = $service->resumen($v2, $actor);
    expect($resumen)->toMatchArray(['estado' => 'vigente', 'politica_id' => $p1->id, 'numero' => 1, 'herencia_disponible' => false, 'version_retirada' => false]);
    $p2 = $service->crear($v2, [...$p1->condiciones, 'version_anterior' => 1, 'vigencia_dias' => 9, 'confirmacion' => true], $actor);
    expect($p2->numero)->toBe(2)->and($p2->origen_politica_id)->toBeNull()->and($p1->fresh()->condiciones['vigencia_dias'])->toBe(20);
});

test('versión retirada se consulta, no admite altas y puede ser origen de herencia', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $service = app(OriginacionPoliticaService::class);
    $v1 = solicitudProducto($actor->id);
    $p1 = $service->crear($v1, politicaSolicitudDatos(), $actor);
    $v2 = segundaVersion($v1, $actor, '60000.00');
    $this->travel(1)->days();
    app(ProductoVersionService::class)->activar($v2, app(\App\Services\FechaEmpresa::class)->hoy()->toDateString());
    expect($v1->fresh()->estado->value)->toBe('retirada');
    $this->actingAs($actor)->get(route('originacion-politicas.show', ['version' => $v1->id, 'politica_id' => $p1->id, 'modo' => 'nueva']))
        ->assertInertia(fn (Assert $p) => $p->where('puedeCrear', false)->where('modoPolitica', 'consulta')->where('politicaSeleccionada.id', $p1->id));
    expect($service->resumen($v1->fresh(), $actor))->toMatchArray(['estado' => 'vigente', 'version_retirada' => true]);
    $this->post(route('originacion-politicas.store', $v1), [...politicaSinTextos(), 'version_anterior' => 1])->assertSessionHasErrors('politica');
    $this->post(route('originacion-politicas.store', $v2), [...politicaSinTextos(), 'origen_politica_id' => $p1->id])->assertSessionHasNoErrors();
    expect(OriginacionPolitica::where('producto_version_id', $v2->id)->sole()->origen_politica_id)->toBe($p1->id);
});

test('enviar sin política avisa, la configuración posterior exige devolver y reenviar y aprueba sin instrucciones', function () {
    activarEmpresaPrueba();
    \Illuminate\Support\Facades\Storage::fake('local');
    config(['originacion.aprobaciones_habilitadas' => true]);
    $user = actingAsSuperAdmin();
    $cliente = Cliente::factory()->create(['sucursal_id' => $user->current_sucursal_id]);
    $regimen = \App\Models\RegimenFiscal::create(['clave' => '612', 'descripcion' => 'Régimen de prueba', 'fisica' => true,
        'moral' => false, 'fecha_inicio_vigencia' => '2020-01-01', 'fecha_fin_vigencia' => '2099-12-31']);
    $cliente->datosFiscales()->create(['tipo_persona' => 'fisica', 'regimen_fiscal_id' => $regimen->id,
        'curp' => 'GODE561231HDFRRN09', 'rfc' => 'GODE561231GR8', 'razon_social' => 'Persona de prueba']);
    $cliente->documentos()->create(['tipo' => 'ine', 'version' => 1, 'estado' => 'validado', 'es_actual' => true,
        'disk' => 'local', 'path' => 'prueba/ine.pdf', 'mime_type' => 'application/pdf', 'nombre_original' => 'ine.pdf',
        'tamano_bytes' => 10, 'revisado_en' => now(), 'revisado_por' => $user->id]);
    \Illuminate\Support\Facades\Storage::disk('local')->put('prueba/ine.pdf', 'fixture');
    $version = solicitudProducto($user->id);

    $this->actingAs($user)->post(route('solicitudes.store'), solicitudDatos($cliente, $version))->assertSessionHasNoErrors();
    $solicitud = Solicitud::sole();
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $p) => $p->where('originacion.estado', 'pendiente')
        ->where('originacion.mensaje', fn ($m) => str_contains($m, 'deberá devolverse y reenviarse')));
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => $solicitud->fresh()->lock_version])->assertSessionHasNoErrors();

    app(OriginacionPoliticaService::class)->crear($version, [...politicaSinTextos(), 'documentos' => ['ine']], $user);
    $requisitos = app(\App\Services\SolicitudRequisitosService::class)->evaluar($solicitud->fresh(), $user);
    expect(collect($requisitos['requisitos'])->firstWhere('clave', 'politica')['cumplido'])->toBeFalse()
        ->and($requisitos['puede_aprobar'])->toBeFalse();

    $this->post(route('solicitudes.resolver', $solicitud), ['accion' => 'devolver', 'lock_version' => $solicitud->fresh()->lock_version,
        'motivo' => 'Incorporar la política configurada después del envío.', 'responsable_id' => $user->id])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.enviar', $solicitud), ['lock_version' => $solicitud->fresh()->lock_version])->assertSessionHasNoErrors();
    $revision = $solicitud->revisiones()->latest('numero')->first();
    expect($revision->numero)->toBe(2)->and($revision->snapshot['politica_originacion']['condiciones']['criterio_capacidad'])->toBeNull()
        ->and($solicitud->revisiones()->where('numero', 1)->first()->snapshot['politica_originacion'])->toBeNull();

    $this->post(route('solicitudes.dictaminar', $solicitud), solicitudDictamenDatos($solicitud->fresh()->lock_version))->assertSessionHasNoErrors();
    $this->post(route('solicitudes.dictaminar', $solicitud), [...solicitudDictamenDatos($solicitud->fresh()->lock_version, 'pld'), 'resultado' => 'sin_observaciones', 'nivel_riesgo' => 'bajo'])->assertSessionHasNoErrors();
    $this->post(route('solicitudes.aprobar', $solicitud), ['lock_version' => $solicitud->fresh()->lock_version,
        'motivo' => 'Aprobación con política sin instrucciones.'])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado->value)->toBe('aprobada');
    $resolucion = $solicitud->resoluciones()->where('accion', 'aprobar')->sole();
    expect($resolucion->evidencia)->not->toBeEmpty();
    $this->get(route('solicitudes.show', $solicitud))->assertInertia(fn (Assert $p) => $p->where('originacion.estado', 'vigente'));
});

test('herencia solo acepta la política vigente de la versión anterior más reciente con política', function () {
    $this->seed(ModulesAndPermissionsSeeder::class);
    $actor = actingAsSuperAdmin();
    $service = app(OriginacionPoliticaService::class);
    $v1 = solicitudProducto($actor->id);
    $p1 = $service->crear($v1, politicaSolicitudDatos(), $actor);
    $v2 = segundaVersion($v1, $actor, '60000.00');
    $p2v2 = $service->crear($v2, politicaSinTextos(), $actor);
    $v3 = segundaVersion($v2, $actor, '60000.00');
    expect($service->origenHerencia($v3)?->id)->toBe($p2v2->id)
        ->and($service->resumen($v3, $actor)['herencia_disponible'])->toBeTrue();
    $this->actingAs($actor)->post(route('originacion-politicas.store', $v3), [...politicaSinTextos(), 'origen_politica_id' => $p1->id])
        ->assertSessionHasErrors('origen_politica_id');
    expect(session('errors')->first('origen_politica_id'))->toContain('versión anterior más reciente');
    $this->post(route('originacion-politicas.store', $v3), [...politicaSinTextos(), 'origen_politica_id' => $p2v2->id])->assertSessionHasNoErrors();
    expect(OriginacionPolitica::where('producto_version_id', $v3->id)->sole()->origen_politica_id)->toBe($p2v2->id)
        ->and($service->resumen($v1->fresh(), $actor)['herencia_disponible'])->toBeFalse();
});
