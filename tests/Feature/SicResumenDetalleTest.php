<?php

use App\Models\Activity;
use App\Models\Cliente;
use App\Models\SicQuery;
use App\Models\Solicitud;
use App\Services\SICs\SicOperacionService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

test('leer un reporte SIC almacenado conserva ID exacto, escalas, saldos por moneda y no emite consulta al proveedor', function () {
    [$actor, $cliente, $data] = sicQaFixture();
    $data['api'] = 'rc_fico_score';
    Http::preventStrayRequests();
    Http::fake(['*' => Http::response([
        'folioConsulta' => 'CDC-RESUMEN-001',
        'scores' => [
            ['nombreScore' => 'FICO Score', 'valor' => 690, 'razones' => ['A1']],
            ['nombreScore' => 'Fintech Score', 'valor' => 740, 'razones' => ['F1']],
        ],
        'creditos' => [
            ['nombreOtorgante' => 'Otorgante A', 'claveUnidadMonetaria' => 'MX', 'saldoActual' => 1500, 'saldoVencido' => 0, 'tipoCredito' => 'PP'],
            ['nombreOtorgante' => 'Otorgante B', 'claveUnidadMonetaria' => 'US', 'saldoActual' => 0, 'saldoVencido' => 0, 'tipoCredito' => 'TC'],
            ['nombreOtorgante' => 'Otorgante C', 'claveUnidadMonetaria' => 'UD', 'saldoActual' => null, 'saldoVencido' => null, 'tipoCredito' => 'PP'],
        ],
        'domicilios' => [],
    ])]);

    $service = app(SicOperacionService::class);
    $primera = $service->preparar($cliente, $data, $actor);
    $service->ejecutar($primera->id);
    Http::assertSentCount(1);

    // A second consultation exists for the same client; opening the first must never substitute it.
    $segunda = historicalSicQuery($cliente, ['response_data' => ['score' => 500]]);
    // A historical consultation whose payload says FICO still has unverified provenance and must not draw a gauge.
    $tercera = historicalSicQuery($cliente, ['response_data' => ['score' => ['nombreScore' => 'FICO', 'valor' => 790]]]);

    Http::fake(fn () => throw new RuntimeException('No debe consultarse al proveedor al leer el reporte almacenado.'));
    Queue::fake();

    $respuesta = $this->actingAs($actor)->get(route('consultas-sic.show', $primera))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('HistorialCrediticio/Show')
            ->where('consulta.id', $primera->id)
            ->where('resumen.scores.0.modelo', 'FICO Score')
            ->where('resumen.scores.0.escala.medidor', true)
            ->where('resumen.scores.0.escala.minimo', 300)
            ->where('resumen.scores.0.escala.maximo', 850)
            ->where('resumen.scores.0.escala.bandas', [])
            ->where('resumen.scores.1.modelo', 'Fintech Score')
            ->where('resumen.scores.1.escala.medidor', false)
            ->where('resumen.secciones_estado.creditos.estado', 'con_registros')
            ->where('resumen.secciones_estado.domicilios.estado', 'cero_registros')
            ->where('resumen.secciones_estado.consultas.estado', 'ausente')
            ->where('resumen.monedas.1.saldo_actual_cero', true)
            ->where('resumen.monedas.2.saldo_actual', null));
    expect($respuesta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    $this->actingAs($actor)->get(route('consultas-sic.show', $segunda))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('consulta.id', $segunda->id)
            ->where('consulta.ambiente', null)
            ->where('resumen.scores.0.modelo', 'Valor heredado sin modelo acreditado')
            ->where('resumen.scores.0.escala.medidor', false)
            ->where('resumen.scores.0.escala.motivo', 'procedencia_no_verificada'));

    $this->actingAs($actor)->get(route('consultas-sic.show', $tercera))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('consulta.id', $tercera->id)
            ->where('consulta.ambiente', null)
            ->where('resumen.scores.0.modelo', 'FICO')
            ->where('resumen.scores.0.valor', '790')
            ->where('resumen.scores.0.escala.medidor', false)
            ->where('resumen.scores.0.escala.motivo', 'procedencia_no_verificada'));

    Http::assertNothingSent();
    Queue::assertNothingPushed();
    expect(SicQuery::count())->toBe(3)
        ->and(Activity::where('event', 'cliente.sic.evidence_viewed')->count())->toBe(3);
});

test('recorrido integrado de la solicitud enlaza el resultado SIC exacto y respeta permisos y aislamiento de cliente', function () {
    [$admin, $solicitud, $cliente] = prepararSolicitudAprobable($this, sic: 'requerido', prepararCliente: function ($cliente, $actor) use (&$data) {
        [, , $data] = sicQaFixture($cliente, $actor);
    });
    $revision = $solicitud->revisiones()->latest('numero')->firstOrFail();
    $data['solicitud_revision_id'] = $revision->id;
    Http::fake(['*' => Http::response(['score' => ['nombreScore' => 'FICO', 'valor' => 710, 'razones' => ['A1']]])]);
    $service = app(SicOperacionService::class);
    $consulta = $service->preparar($cliente, $data, $admin);
    $service->ejecutar($consulta->id);

    $recorrido = $this->actingAs($admin)->get(route('solicitudes.show', $solicitud))
        ->assertOk()->viewData('page')['props']['recorrido'];
    $pistaSic = collect($recorrido['revision']['pistas'])->firstWhere('clave', 'sic');
    expect($pistaSic['estado'])->toBe('cumplido')
        ->and($pistaSic['accion'])->toBe([
            'ruta' => 'consultas-sic.show',
            'parametros' => ['consulta' => $consulta->id, 'solicitud' => $solicitud->id],
            'etiqueta' => 'Ver resultado SIC',
        ])
        ->and($pistaSic['tipo_accion'])->toBe('consultar');

    // Contextual return to the exact solicitud works from detail and client history.
    $this->actingAs($admin)->get(route('consultas-sic.show', ['consulta' => $consulta->id, 'solicitud' => $solicitud->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('consulta.id', $consulta->id)
            ->where('volverSolicitud.id', $solicitud->id)
            ->where('volverSolicitud.url', route('solicitudes.show', ['solicitud' => $solicitud, 'enfocar' => 'requisitos'])));

    $this->actingAs($admin)->get(route('clientes.historial-crediticio.show', ['cliente' => $cliente->id, 'solicitud' => $solicitud->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('volverSolicitud.id', $solicitud->id));

    // A foreign solicitud ID is never leaked on another client's consultation.
    $otroCliente = Cliente::factory()->create(['sucursal_id' => $admin->current_sucursal_id]);
    $ajena = historicalSicQuery($otroCliente, ['response_data' => ['score' => 600]]);
    $this->actingAs($admin)->get(route('consultas-sic.show', ['consulta' => $ajena->id, 'solicitud' => $solicitud->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('volverSolicitud', null));

    // Operator without read historial-crediticio does not get the SIC link and receives 403 on direct access.
    $sinSic = \App\Models\User::factory()->create([
        'current_team_id' => $admin->current_team_id,
        'current_sucursal_id' => $admin->current_sucursal_id,
        'sucursal_principal_id' => $admin->current_sucursal_id,
    ]);
    $admin->currentTeam->users()->attach($sinSic);
    $sinSic->sucursales()->attach($admin->current_sucursal_id);
    grantTeamPermissions($sinSic, $admin->currentTeam, ['read clientes', 'read solicitudes']);

    $recorridoSinSic = $this->actingAs($sinSic)->get(route('solicitudes.show', $solicitud))
        ->assertOk()->viewData('page')['props']['recorrido'];
    expect(collect($recorridoSinSic['revision']['pistas'])->firstWhere('clave', 'sic')['accion'])->toBeNull();
    $this->actingAs($sinSic)->get(route('consultas-sic.show', $consulta))->assertForbidden();

    // Read-only SIC user can open the stored report and return to solicitud without reconciliation controls.
    $lectorSic = \App\Models\User::factory()->create([
        'current_team_id' => $admin->current_team_id,
        'current_sucursal_id' => $admin->current_sucursal_id,
        'sucursal_principal_id' => $admin->current_sucursal_id,
    ]);
    $admin->currentTeam->users()->attach($lectorSic);
    $lectorSic->sucursales()->attach($admin->current_sucursal_id);
    grantTeamPermissions($lectorSic, $admin->currentTeam, ['read clientes', 'read solicitudes', 'read historial-crediticio']);

    $this->actingAs($lectorSic)->get(route('consultas-sic.show', ['consulta' => $consulta->id, 'solicitud' => $solicitud->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('consulta.id', $consulta->id)
            ->where('volverSolicitud.id', $solicitud->id)
            ->where('puedeConciliar', false));
});

test('estados especiales sin_score, bloqueado e incierta se entregan diferenciados y sin medidor', function (string $caso, string $estadoOperacion, ?string $estadoResultado) {
    [$actor, $cliente, $data] = sicQaFixture();
    config(['sic.escenarios_qa_habilitados' => true]);
    Http::preventStrayRequests();
    $service = app(SicOperacionService::class);
    $q = $service->preparar($cliente, [...$data, 'escenario_qa' => 'interno_'.$caso], $actor);
    $service->ejecutar($q->id);

    $this->actingAs($actor)->get(route('consultas-sic.show', $q))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($estadoOperacion, $estadoResultado) {
            $page->where('consulta.estado_operacion', $estadoOperacion)
                ->where('escenarioQa.procedencia', 'simulacion_interna');
            if ($estadoResultado === null) {
                $page->where('resultado', null)->where('resumen', null);
            } else {
                $page->where('resultado.estado', $estadoResultado);
                if ($estadoResultado === 'bloqueado') {
                    $page->where('resumen.scores.0.escala.medidor', false);
                }
            }
        });
})->with([
    ['sin_score', 'completada', 'sin_score'],
    ['bloqueado', 'completada', 'bloqueado'],
    ['incierta', 'incierta', null],
]);
