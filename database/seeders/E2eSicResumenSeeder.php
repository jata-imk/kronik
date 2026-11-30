<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Permission;
use App\Models\Sic;
use App\Models\SicApi;
use App\Models\SicEvento;
use App\Models\SicQuery;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\FechaEmpresa;
use App\Services\OriginacionPoliticaService;
use App\Services\SICs\SicEscenariosQa;
use App\Services\SICs\SicOperacionService;
use App\Services\SICs\SicResultado;
use App\Services\SolicitudService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\BulletScenario;

/**
 * Isolated synthetic E2E fixture for Entrega 8 (stored SIC report summary,
 * semicircular gauge, multi-model selector, voluminous sections, special states,
 * historical exact ID, and integrated solicitud navigation without provider calls).
 */
final class E2eSicResumenSeeder extends Seeder
{
    public const FIXTURE = 'storage/framework/testing/sic-resumen-e2e.json';

    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_SIC_RESUMEN'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('El fixture de resumen SIC E2E requiere el entorno aislado.');
        }

        $this->call(SicsSeeder::class);

        config([
            'originacion.aprobaciones_habilitadas' => true,
            'sic.qa_habilitado' => true,
            'sic.sandbox' => true,
            'sic.escenarios_qa_habilitados' => true,
            'sic.aprobacion_sintetica_habilitada' => true,
        ]);

        $admin = User::where('email', 'test@example.com')->firstOrFail();
        setPermissionsTeamId($admin->current_team_id);

        $operador = $this->usuario($admin, 'operador.sic@example.test', 'Operación SIC QA',
            Permission::where('guard_name', 'web')->pluck('name')->all());
        $lector = $this->usuario($admin, 'lector.sic@example.test', 'Consulta SIC QA',
            ['read clientes', 'read solicitudes', 'read historial-crediticio']);
        $sinSic = $this->usuario($admin, 'sin.sic@example.test', 'Solo Solicitudes QA',
            ['read clientes', 'read solicitudes']);

        auth()->setUser($operador);

        $producto = BulletScenario::producto($operador, 'periodicos');
        app(OriginacionPoliticaService::class)->crear($producto, [
            'version_anterior' => 1,
            'modalidad' => 'individual',
            'sic' => 'requerido',
            'sic_apis' => ['rc_fico_score', 'fico_score_v2'],
            'sic_sin_score' => 'evaluacion_manual',
            'monto_maximo' => '80000.00',
            'vigencia_dias' => 15,
            'documentos' => ['ine'],
            'confirmacion' => true,
            'criterio_capacidad' => 'Revisar reporte SIC almacenado y capacidad de pago sintética.',
        ], $operador);

        $cliente = BulletScenario::cliente($operador);
        Cliente::whereKey($cliente->id)->update(['primer_nombre' => 'Elena', 'apellido_paterno' => 'Resumen', 'apellido_materno' => 'QA']);
        $cliente->refresh();

        Storage::disk('e2e_dual')->put('sic-resumen-consentimiento.txt', 'Autorización sintética SIC para Entrega 8.');
        $consentimiento = $cliente->consentimientosSic()->create([
            'registrado_por' => $operador->id,
            'medio' => 'firma_autografa',
            'otorgado_en' => now()->subDay(),
            'evidencia_disk' => 'e2e_dual',
            'evidencia_path' => 'sic-resumen-consentimiento.txt',
            'evidencia_nombre_original' => 'sic-resumen-consentimiento.txt',
            'evidencia_mime_type' => 'text/plain',
            'evidencia_tamano_bytes' => 45,
        ]);

        $solicitudService = app(SolicitudService::class);
        $solicitud = $solicitudService->crear([
            'cliente_id' => $cliente->id,
            'clave_creacion' => (string) Str::uuid(),
            'producto_version_id' => $producto->id,
            'monto' => '25000.00',
            'plazo' => 3,
            'periodicidad' => 'mensual',
            'metodo' => 'bullet',
            'destino' => 'Capital de trabajo sintético.',
            'fecha_estimada' => app(FechaEmpresa::class)->hoy()->toDateString(),
        ], $operador)->fresh();
        $solicitud = $solicitudService->enviar($solicitud, $solicitud->lock_version, $operador)->fresh();
        $revision = $solicitud->revisiones()->latest('numero')->firstOrFail();

        $sic = Sic::where('clave', 'circulo-credito')->firstOrFail();
        $apiRc = SicApi::where('clave', 'rc_fico_score')->firstOrFail();
        $apiFico = SicApi::where('clave', 'fico_score_v2')->firstOrFail();
        $sicService = app(SicOperacionService::class);
        $identidadHash = $sicService->identidadHash($cliente);
        $consentimientoHash = $sicService->consentimientoHash($consentimiento);
        $escenarios = app(SicEscenariosQa::class);

        // 1. Voluminous multi-model report linked to the active solicitud revision.
        $escenarioRc = $escenarios->resolver('rc_fico_score', 'cdc_rc_fico_score_01');
        $bodyVoluminoso = $this->cuerpoVoluminoso();
        $voluminoso = $this->crearConsultaQa(
            $cliente, $sic, $apiRc, $operador, $consentimiento->id, $revision->id,
            $identidadHash, $consentimientoHash, $escenarioRc, $bodyVoluminoso, 'completada', 'success', 200
        );

        // 2. Zero records reported (distinguishable from absent sections).
        $escenarioCero = $escenarios->resolver('rc_fico_score', 'interno_con_score');
        $bodyCero = [
            'demo' => true,
            'folioConsulta' => 'E2E-CERO-002',
            'scores' => [['nombreScore' => 'FICO', 'valor' => 720, 'razones' => ['A1']]],
            'creditos' => [],
            'domicilios' => [],
            'consultas' => [],
        ];
        $ceroRegistros = $this->crearConsultaQa(
            $cliente, $sic, $apiRc, $operador, $consentimiento->id, null,
            $identidadHash, $consentimientoHash, $escenarioCero, $bodyCero, 'completada', 'success', 200
        );

        // 3. Sin score (HTTP 204 / no positive score).
        $escenarioSinScore = $escenarios->resolver('fico_score_v2', 'interno_sin_score');
        $sinScore = $this->crearConsultaQa(
            $cliente, $sic, $apiFico, $operador, $consentimiento->id, null,
            $identidadHash, $consentimientoHash, $escenarioSinScore,
            ['demo' => true, 'score' => ['nombreScore' => 'FICO', 'valor' => 0, 'razones' => ['E1']]],
            'completada', 'success', 200
        );

        // 4. Bloqueado (reason E2).
        $escenarioBloqueado = $escenarios->resolver('fico_score_v2', 'interno_bloqueado');
        $bloqueado = $this->crearConsultaQa(
            $cliente, $sic, $apiFico, $operador, $consentimiento->id, null,
            $identidadHash, $consentimientoHash, $escenarioBloqueado,
            ['demo' => true, 'score' => ['nombreScore' => 'FICO', 'valor' => 0, 'razones' => ['E2']]],
            'completada', 'success', 200
        );

        // 5. Incierto (timeout/interrupted, no resultado yet; reconcilable only by authorized operator).
        $escenarioIncierta = $escenarios->resolver('fico_score_v2', 'interno_incierta');
        $incierta = $this->crearConsultaQa(
            $cliente, $sic, $apiFico, $operador, $consentimiento->id, null,
            $identidadHash, $consentimientoHash, $escenarioIncierta,
            null, 'incierta', 'pending', null
        );

        // 6. Historical record with unknown scale (older ID) + a newer record for the same client to verify exact ID resolution.
        $clienteHistorico = BulletScenario::cliente($operador);
        Cliente::whereKey($clienteHistorico->id)->update(['primer_nombre' => 'Mateo', 'apellido_paterno' => 'Histórico', 'apellido_materno' => 'QA']);
        $historicoDesconocido = SicQuery::create([
            'cliente_id' => $clienteHistorico->id,
            'sic_id' => $sic->id,
            'sic_api_id' => $apiFico->id,
            'sucursal_id' => $clienteHistorico->sucursal_id,
            'fecha_consulta' => now()->subMonths(6),
            'status' => 'success',
            'response_data' => ['score' => 615],
        ]);
        $historicoReciente = SicQuery::create([
            'cliente_id' => $clienteHistorico->id,
            'sic_id' => $sic->id,
            'sic_api_id' => $apiFico->id,
            'sucursal_id' => $clienteHistorico->sucursal_id,
            'fecha_consulta' => now()->subDay(),
            'status' => 'success',
            'response_data' => ['score' => ['nombreScore' => 'FICO', 'valor' => 790]],
        ]);

        $fixtures = [
            'cliente' => $cliente->id,
            'solicitud' => $solicitud->id,
            'solicitud_folio' => $solicitud->folio ?? 'SOL-'.$solicitud->id,
            'voluminoso' => $voluminoso->id,
            'cero_registros' => $ceroRegistros->id,
            'sin_score' => $sinScore->id,
            'bloqueado' => $bloqueado->id,
            'incierta' => $incierta->id,
            'historico_desconocido' => $historicoDesconocido->id,
            'historico_reciente' => $historicoReciente->id,
        ];

        file_put_contents(base_path(self::FIXTURE), json_encode($fixtures, JSON_THROW_ON_ERROR));
    }

    private function crearConsultaQa(
        Cliente $cliente,
        Sic $sic,
        SicApi $api,
        User $actor,
        int $consentimientoId,
        ?int $revisionId,
        string $identidadHash,
        string $consentimientoHash,
        array $escenario,
        ?array $body,
        string $estadoOperacion,
        string $status,
        ?int $httpStatus,
    ): SicQuery {
        $service = app(SicOperacionService::class);
        $query = SicQuery::create([
            'cliente_id' => $cliente->id,
            'sic_id' => $sic->id,
            'sic_api_id' => $api->id,
            'fecha_consulta' => now()->subMinutes(10),
            'status' => $status,
            'ambiente' => 'qa',
            'estado_operacion' => $estadoOperacion,
            'http_status' => $httpStatus,
            'actor_id' => $actor->id,
            'team_id' => $actor->current_team_id,
            'sucursal_id' => $cliente->sucursal_id,
            'consentimiento_id' => $consentimientoId,
            'solicitud_revision_id' => $revisionId,
            'escenario_clave' => $escenario['clave'],
            'escenario_version' => $escenario['version'],
            'procedencia' => $escenario['procedencia'],
            'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => SicOperacionService::hash(['e2e', $escenario['clave'], Str::uuid()->toString()]),
            'identidad_hash' => $identidadHash,
            'consentimiento_hash' => $consentimientoHash,
        ]);

        $service->evidencia($query, 'escenario', $escenario);
        $service->evidencia($query, 'peticion', $escenario['peticion'] ?? []);
        if ($body !== null) {
            $service->evidencia($query, 'respuesta', $body);
            $service->evidencia($query, 'resultado', app(SicResultado::class)->normalizar($body));
        }

        SicEvento::create(['sic_query_id' => $query->id, 'estado' => 'preparada', 'actor_id' => $actor->id]);
        SicEvento::create(['sic_query_id' => $query->id, 'estado' => 'enviando', 'actor_id' => $actor->id]);
        SicEvento::create(['sic_query_id' => $query->id, 'estado' => $estadoOperacion, 'actor_id' => $estadoOperacion === 'incierta' ? null : $actor->id]);

        return $query;
    }

    private function cuerpoVoluminoso(): array
    {
        $creditos = [];
        for ($i = 1; $i <= 10; $i++) {
            $creditos[] = [
                'nombreOtorgante' => sprintf('Financiera Sintética %02d', $i),
                'cuentaActual' => sprintf('CTA-MX-%03d', $i),
                'tipoCredito' => $i % 2 === 0 ? 'TC' : 'PP',
                'tipoCuenta' => $i % 2 === 0 ? 'R' : 'F',
                'claveUnidadMonetaria' => 'MX',
                'saldoActual' => $i === 1 ? 0 : $i * 2150.5,
                'saldoVencido' => $i <= 3 ? 0 : ($i === 4 ? null : $i * 125.0),
                'limiteCredito' => $i * 5000,
                'fechaActualizacion' => sprintf('2026-10-%02d', min(28, $i + 10)),
                'numeroPagosVencidos' => $i <= 4 ? 0 : 1,
            ];
        }
        $creditos[] = [
            'nombreOtorgante' => 'Tarjeta Internacional Sintética A',
            'cuentaActual' => 'CTA-US-001',
            'tipoCredito' => 'TC',
            'claveUnidadMonetaria' => 'US',
            'saldoActual' => 840.25,
            'saldoVencido' => 0,
            'limiteCredito' => 2500,
            'fechaActualizacion' => '2026-10-20',
        ];
        $creditos[] = [
            'nombreOtorgante' => 'Tarjeta Internacional Sintética B',
            'cuentaActual' => 'CTA-US-002',
            'tipoCredito' => 'TC',
            'claveUnidadMonetaria' => 'US',
            'saldoActual' => 410.25,
            'saldoVencido' => 0,
            'limiteCredito' => 1500,
            'fechaActualizacion' => '2026-10-18',
        ];
        $creditos[] = [
            'nombreOtorgante' => 'Hipotecaria UDI Sintética A',
            'cuentaActual' => 'CTA-UD-001',
            'tipoCredito' => 'HV',
            'claveUnidadMonetaria' => 'UD',
            'saldoActual' => null,
            'saldoVencido' => null,
            'fechaActualizacion' => '2026-09-30',
        ];
        $creditos[] = [
            'nombreOtorgante' => 'Hipotecaria UDI Sintética B',
            'cuentaActual' => 'CTA-UD-002',
            'tipoCredito' => 'HV',
            'claveUnidadMonetaria' => 'UD',
            'saldoActual' => null,
            'saldoVencido' => null,
            'fechaActualizacion' => '2026-09-25',
        ];

        $domicilios = [];
        for ($i = 1; $i <= 8; $i++) {
            $domicilios[] = [
                'direccion' => sprintf('CALLE SINTETICA %d NUM %d', $i, $i * 100),
                'coloniaPoblacion' => sprintf('COLONIA PRUEBA %02d', $i),
                'delegacionMunicipio' => 'ALVARO OBREGON',
                'ciudad' => 'CIUDAD DE MEXICO',
                'estado' => 'CDMX',
                'CP' => sprintf('010%02d', $i),
                'fechaReporte' => sprintf('2026-0%d-15', min(9, $i)),
            ];
        }

        $fechasConsultas = [
            '2026-07-04', '2026-07-19', '2026-08-03', '2026-08-14', '2026-08-27',
            '2026-09-05', '2026-09-18', '2026-10-02', '2026-10-11', '2026-10-22',
            null, 'fecha-invalida',
        ];
        $consultas = [];
        foreach ($fechasConsultas as $idx => $fecha) {
            $consultas[] = [
                'fechaConsulta' => $fecha,
                'nombreOtorgante' => sprintf('Otorgante Consulta %02d', $idx + 1),
                'tipoCredito' => $idx % 2 === 0 ? 'PP' : 'TC',
                'claveUnidadMonetaria' => 'MX',
                'importeCredito' => $idx === 0 ? 0 : ($idx + 1) * 3000,
            ];
        }

        return [
            'demo' => true,
            'folioConsulta' => 'E2E-VOLUMINOSO-001',
            'persona' => ['primerNombre' => 'ELENA', 'apellidoPaterno' => 'RESUMEN', 'fechaNacimiento' => '1988-05-14'],
            'scores' => [
                ['nombreScore' => 'FICO Score', 'valor' => 685, 'razones' => ['A1', 'B2']],
                ['nombreScore' => 'FICO Score 4', 'valor' => 745, 'razones' => ['A1']],
                ['nombreScore' => 'Fintech Score', 'valor' => 730, 'razones' => ['F1']],
            ],
            'creditos' => $creditos,
            'domicilios' => $domicilios,
            'consultas' => $consultas,
            'empleos' => [
                ['nombreEmpresa' => 'Comercializadora Sintética del Centro', 'puesto' => 'Administración', 'fechaReporte' => '2026-09-15'],
                ['nombreEmpresa' => 'Servicios Sintéticos del Norte', 'puesto' => 'Operación', 'fechaReporte' => '2024-03-10'],
            ],
            'mensajes' => [
                ['mensaje' => 'Fixture sintético QA de Entrega 8. Sin datos reales ni valor de aprobación productiva.'],
            ],
        ];
    }

    private function usuario(User $admin, string $email, string $nombre, array $permisos): User
    {
        $usuario = User::factory()->create([
            'name' => $nombre,
            'email' => $email,
            'password' => bcrypt('password'),
            'is_super_admin' => false,
            'current_team_id' => $admin->current_team_id,
            'current_sucursal_id' => $admin->current_sucursal_id,
            'sucursal_principal_id' => $admin->current_sucursal_id,
        ]);
        $admin->currentTeam->users()->attach($usuario);
        $usuario->sucursales()->attach($admin->current_sucursal_id);
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }
}
