<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\Permission;
use App\Models\ProductoVersion;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\Credito\DesembolsoService;
use App\Services\FechaEmpresa;
use App\Services\OriginacionPoliticaService;
use App\Services\SolicitudService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Support\BulletScenario;

/** Isolated browser fixture with one synthetic request per stepper state (Entrega 5). */
final class E2eRecorridoSolicitudSeeder extends Seeder
{
    public const FIXTURE = 'framework/testing/recorrido-solicitud-e2e.json';

    private function empresa(User $operador): Cliente
    {
        $empresa = BulletScenario::cliente($operador);
        $persona = \App\Models\Persona::create(['tipo_persona' => 'moral', 'nombre' => 'Transportes del Sureste QA']);
        $empresa->forceFill(['persona_id' => $persona->id, 'primer_nombre' => null, 'apellido_paterno' => null])->save();
        $empresa->datosFiscales()->update(['tipo_persona' => 'moral', 'razon_social' => $persona->nombre, 'rfc' => 'XAXX010101000', 'curp' => null]);
        $empresa->direcciones()->update(['tipo' => 'fiscal']);
        $acta = $empresa->documentos()->sole();
        $acta->update(['tipo' => 'adicional', 'clase_pm' => 'acta', 'nombre' => 'Acta de prueba']);
        $db = \Illuminate\Support\Facades\DB::connection();
        $db->table('cliente_constituciones')->insert(['cliente_id' => $empresa->id, 'fecha' => '2010-01-01', 'lugar' => 'México', 'datos' => '{}']);
        foreach (['Juan QA', 'María QA'] as $nombre) {
            $pf = \App\Models\Persona::create(['tipo_persona' => 'fisica', 'nombre' => $nombre]);
            $id = $db->table('cliente_participaciones')->insertGetId(['cliente_id' => $empresa->id, 'persona_id' => $pf->id, 'nombre' => $nombre, 'rol' => 'representante', 'tipo_persona' => 'fisica', 'desde' => '2020-01-01']);
            $db->table('cliente_poderes')->insert(['participacion_id' => $id, 'documento_id' => $acta->id, 'desde' => '2020-01-01', 'facultades' => 'Prueba de representación', 'datos' => '{}']);
        }

        if (config('sic.e2e_fixtures')) {
            $poderes = app(\App\Services\ClienteConsentimientoSicService::class)->firmantes($empresa->fresh(), [$db->table('cliente_poderes')->where('participacion_id', $id)->value('id')], now()->toDateString());
            \Illuminate\Support\Facades\Storage::disk('e2e_dual')->put('sic-empresa.txt', 'QA');
            $empresa->consentimientosSic()->create(['registrado_por' => $operador->id, 'medio' => 'firma_autografa', 'otorgado_en' => now()->subMinute(), 'firmantes_pm' => $poderes, 'evidencia_disk' => 'e2e_dual', 'evidencia_path' => 'sic-empresa.txt', 'evidencia_nombre_original' => 'sic-empresa.txt', 'evidencia_mime_type' => 'text/plain', 'evidencia_tamano_bytes' => 2]);
        }

        return $empresa;
    }

    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_RECORRIDO_SOLICITUD'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('El recorrido de solicitud E2E requiere el entorno aislado.');
        }
        $admin = User::where('email', 'test@example.com')->firstOrFail();
        setPermissionsTeamId($admin->current_team_id);
        $operador = $this->usuario($admin, 'operador.recorrido@example.test', 'Operación recorrido QA',
            Permission::where('guard_name', 'web')->pluck('name')->all());
        $lector = $this->usuario($admin, 'lector.recorrido@example.test', 'Consulta recorrido QA',
            ['read clientes', 'read solicitudes', 'read documentos', 'read creditos']);
        auth()->setUser($operador);
        BulletScenario::habilitar();
        BulletScenario::pdfSintetico();
        $service = app(SolicitudService::class);
        $producto = BulletScenario::producto($operador, 'periodicos');
        $fixtures = [];

        $fixtures['borrador'] = $this->solicitud($operador, $producto, 'Bruno', 'Borrador')->id;

        $documental = BulletScenario::producto($operador, 'periodicos');
        app(OriginacionPoliticaService::class)->crear($documental, [
            'version_anterior' => 1, 'modalidad' => 'individual', 'sic' => 'manual_permitido', 'monto_maximo' => '50000.00',
            'vigencia_dias' => 15, 'reserva_dias' => 12, 'documentos' => ['ine', 'comprobante_domicilio'], 'confirmacion' => true,
            'pm_manual' => true, 'documentos_pm' => ['fiscal'], 'criterio_capacidad' => 'Revisar ingresos y egresos sintéticos.',
        ], $operador);
        $revision = $this->solicitud($operador, $documental, 'Renata', 'Revisión');
        $fixtures['versionOferta'] = $documental->id;
        $clienteOferta = BulletScenario::cliente($operador);
        if (! $clienteOferta->persona_id) {
            $persona = \App\Models\Persona::create(['tipo_persona' => 'fisica', 'nombre' => $clienteOferta->denominacion()]);
            $clienteOferta->forceFill(['persona_id' => $persona->id])->save();
        }
        $fixtures['clienteOferta'] = $clienteOferta->id;
        $fixtures['empresaOferta'] = $this->empresa($operador)->id;
        $fixtures['revision'] = $service->enviar($revision, $revision->lock_version, $operador)->id;

        $lista = $this->solicitud($operador, $producto, 'Laura', 'Aprobable');
        $lista = $service->enviar($lista, $lista->lock_version, $operador);
        foreach (['evaluacion', 'pld'] as $tipo) {
            $lista = $service->dictaminar($lista, ['lock_version' => $lista->lock_version, 'tipo_dictamen' => $tipo,
                'resultado' => $tipo === 'pld' ? 'sin_observaciones' : 'favorable', ...($tipo === 'pld' ? ['nivel_riesgo' => 'bajo'] : []),
                'fundamento' => 'Dictamen sintético del recorrido.'], $operador);
        }
        $fixtures['aprobable'] = $lista->id;

        $fixtures['aprobada'] = BulletScenario::aprobar($this->solicitud($operador, $producto, 'Adrián', 'Aprobado'), $operador)->id;

        $devuelta = BulletScenario::aprobar($this->solicitud($operador, $producto, 'Diana', 'Devuelta'), $operador);
        $fixtures['devuelta'] = $service->resolver($devuelta, ['accion' => 'devolver', 'lock_version' => $devuelta->lock_version,
            'motivo' => 'Actualizar el monto solicitado según la última conversación.', 'responsable_id' => $operador->id], $operador)->id;

        $fixtures['vencida'] = $this->enFecha(CarbonImmutable::now()->subDays(20), function () use ($operador) {
            $version = BulletScenario::producto($operador, 'periodicos');

            return BulletScenario::aprobar($this->solicitud($operador, $version, 'Víctor', 'Vencido'), $operador)->id;
        });

        $firma = BulletScenario::aprobar($this->solicitud($operador, $producto, 'Fernanda', 'Firma'), $operador);
        BulletScenario::formalizar($firma, $operador, aceptar: false);
        $fixtures['firma_recibida'] = $firma->id;

        $formalizada = BulletScenario::aprobar($this->solicitud($operador, $producto, 'Óscar', 'Formalizado'), $operador);
        BulletScenario::formalizar($formalizada, $operador);
        $fixtures['formalizada'] = $formalizada->id;

        $desembolsada = BulletScenario::aprobar($this->solicitud($operador, $producto, 'Elena', 'Desembolsada'), $operador);
        $paquete = BulletScenario::formalizar($desembolsada, $operador);
        $credito = app(DesembolsoService::class)->registrar($desembolsada->fresh(), BulletScenario::desembolso($desembolsada, $paquete), $operador);
        $fixtures['desembolsada'] = $desembolsada->id;
        $fixtures['credito'] = $credito->id;

        $rechazada = $this->solicitud($operador, $producto, 'Raúl', 'Rechazado');
        $rechazada = $service->enviar($rechazada, $rechazada->lock_version, $operador);
        $fixtures['rechazada'] = $service->resolver($rechazada, ['accion' => 'rechazar', 'lock_version' => $rechazada->lock_version,
            'motivo' => 'La capacidad de pago sintética no cubre la cuota propuesta.'], $operador)->id;

        $cancelada = BulletScenario::aprobar($this->solicitud($operador, $producto, 'Camila', 'Cancelada'), $operador);
        $fixtures['cancelada'] = $service->resolver($cancelada, ['accion' => 'cancelar', 'lock_version' => $cancelada->lock_version,
            'motivo' => 'El cliente desistió antes de firmar el contrato sintético.'], $operador)->id;

        file_put_contents(storage_path(self::FIXTURE), json_encode($fixtures, JSON_THROW_ON_ERROR));
    }

    private function usuario(User $admin, string $email, string $nombre, array $permisos): User
    {
        $usuario = User::factory()->create([
            'name' => $nombre, 'email' => $email, 'password' => bcrypt('password'), 'is_super_admin' => false,
            'current_team_id' => $admin->current_team_id, 'current_sucursal_id' => $admin->current_sucursal_id,
            'sucursal_principal_id' => $admin->current_sucursal_id,
        ]);
        $admin->currentTeam->users()->attach($usuario);
        $usuario->sucursales()->attach($admin->current_sucursal_id);
        $usuario->givePermissionTo($permisos);

        return $usuario;
    }

    private function solicitud(User $actor, ProductoVersion $producto, string $nombre, string $apellido): Solicitud
    {
        $cliente = BulletScenario::cliente($actor);
        Cliente::whereKey($cliente->id)->update(['primer_nombre' => $nombre, 'apellido_paterno' => $apellido]);

        return app(SolicitudService::class)->crear([
            'cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid(), 'producto_version_id' => $producto->id,
            'monto' => '12000.00', 'plazo' => 2, 'periodicidad' => 'mensual', 'metodo' => 'bullet',
            'destino' => 'Capital de trabajo sintético.', 'fecha_estimada' => app(FechaEmpresa::class)->hoy()->toDateString(),
        ], $actor)->fresh();
    }

    private function enFecha(CarbonImmutable $fecha, \Closure $callback): mixed
    {
        Carbon::setTestNow($fecha);
        CarbonImmutable::setTestNow($fecha);
        try {
            return $callback();
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }
}
