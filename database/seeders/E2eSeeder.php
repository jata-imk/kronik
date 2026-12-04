<?php

namespace Database\Seeders;

use App\Enums\ActivityEvent;
use App\Models\ConceptoComision;
use App\Models\Sucursal;
use App\Models\Team;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\Documentos\DocumentoPlantillaVersionService;
use App\Services\ProductoVersionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class E2eSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('E2eSeeder solo puede ejecutarse en el entorno e2e aislado.');
        }

        $this->call(SystemSeeder::class);
        $this->call(DevelopmentSeeder::class);
        \App\Models\EmpresaConfiguracion::where('singleton_key', 'default')->update([
            'estatus' => 'activa', 'tipo_persona' => 'fisica', 'rfc' => 'GODE561231GR8',
            'regimen_fiscal_id' => \App\Models\RegimenFiscal::where('clave', '612')->value('id'),
            'email' => 'operacion@example.test',
        ]);
        // Explicit activation belongs to the isolated navigation fixture, not the base catalogue.
        $this->call(ClienteAccesosMenubarSeeder::class);

        $admin = User::where('email', 'test@example.com')->firstOrFail();
        $previousTeam = getPermissionsTeamId();
        try {
            setPermissionsTeamId($admin->current_team_id);
            foreach ([
                'comunicaciones.lectura@example.test' => ['read comunicaciones'],
                'plantillas.lectura@example.test' => ['read plantillas-notificaciones'],
            ] as $email => $permissions) {
                $reader = User::factory()->create(['email' => $email, 'name' => 'Consulta Comunicaciones E2E',
                    'password' => 'password', 'current_team_id' => $admin->current_team_id,
                    'current_sucursal_id' => $admin->current_sucursal_id, 'sucursal_principal_id' => $admin->current_sucursal_id]);
                $reader->teams()->attach($admin->current_team_id);
                $reader->sucursales()->attach($admin->current_sucursal_id);
                $reader->givePermissionTo($permissions);
            }
        } finally {
            setPermissionsTeamId($previousTeam);
        }

        DB::transaction(function (): void {
            $admin = User::where('email', 'test@example.com')->firstOrFail();
            foreach ([
                ['Invitada E2E', 'invitada.e2e@example.test', 'E2E-INVITATION-ONLY'],
                ['Pendiente de equipo E2E', 'pendiente.equipo@example.test', 'E2E-TEAM-INVITATION-ONLY'],
            ] as [$inviteName, $inviteEmail, $inviteToken]) {
                $invited = User::forceCreate([
                    'name' => $inviteName, 'email' => $inviteEmail,
                    'password' => \Illuminate\Support\Str::random(64),
                    'status' => \App\Enums\UserStatus::Pending, 'email_verified_at' => null,
                    'current_team_id' => $admin->current_team_id,
                    'current_sucursal_id' => $admin->current_sucursal_id,
                    'sucursal_principal_id' => $admin->current_sucursal_id, 'invited_at' => now()->subMinutes(2),
                ]);
                $invited->teams()->attach($admin->current_team_id);
                $invited->sucursales()->attach($admin->current_sucursal_id);
                // Synthetic token exists only in the guarded, disposable E2E environment.
                DB::table('user_invitation_tokens')->insert([
                    'email' => $invited->email,
                    'token' => \Illuminate\Support\Facades\Hash::make($inviteToken), 'created_at' => now()->subMinutes(2),
                ]);
            }
            $secondBranch = Sucursal::updateOrCreate(
                ['clave' => 'NORTE'],
                [
                    'nombre' => 'Sucursal Norte',
                    'prefijo_folio' => 'NTE',
                    'consecutivo_solicitud' => 1,
                    'consecutivo_contrato' => 1,
                    'consecutivo_credito' => 1,
                    'consecutivo_recibo' => 1,
                    'activa' => true,
                ],
            );
            Sucursal::updateOrCreate(
                ['clave' => 'ARCHIVO'],
                [
                    'nombre' => 'Sucursal Archivada',
                    'prefijo_folio' => 'ARC',
                    'consecutivo_solicitud' => 1,
                    'consecutivo_contrato' => 1,
                    'consecutivo_credito' => 1,
                    'consecutivo_recibo' => 1,
                    'activa' => false,
                ],
            );

            $admin->sucursales()->syncWithoutDetaching([$secondBranch->id]);

            $operationsTeam = Team::updateOrCreate(
                ['user_id' => $admin->id, 'name' => 'Operaciones E2E'],
                ['personal_team' => false, 'activo' => true],
            );
            foreach ([
                ['Responsable E2E', 'responsable.e2e@example.test'],
                ['Integrante acciones E2E', 'integrante.acciones@example.test'],
            ] as [$memberName, $memberEmail]) {
                $responsible = User::forceCreate([
                    'name' => $memberName, 'email' => $memberEmail,
                    'password' => \Illuminate\Support\Str::random(64), 'status' => \App\Enums\UserStatus::Active,
                    'email_verified_at' => now(), 'current_team_id' => $admin->current_team_id,
                    'current_sucursal_id' => $admin->current_sucursal_id, 'sucursal_principal_id' => $admin->current_sucursal_id,
                ]);
                $responsible->teams()->attach([$admin->current_team_id, $operationsTeam->id]);
                $responsible->sucursales()->attach($admin->current_sucursal_id);
            }

            $roleModel = config('permission.models.role');
            $operator = User::where('email', 'integrante.acciones@example.test')->firstOrFail();
            foreach (['Operador E2E', 'Auditor E2E', 'Supervisión E2E de operaciones y seguimiento de colaboradores en varias sucursales'] as $name) {
                $role = $roleModel::firstOrCreate(['name' => $name, 'guard_name' => 'web', 'team_id' => $operationsTeam->id]);
                DB::table('model_has_roles')->insertOrIgnore(['role_id' => $role->id, 'model_type' => $operator->getMorphClass(),
                    'model_id' => $operator->id, 'team_id' => $operationsTeam->id]);
            }
            $roleModel::firstOrCreate(['name' => 'Rol vacío E2E', 'guard_name' => 'web', 'team_id' => $operationsTeam->id]);
            foreach ([$admin->current_sucursal_id, $secondBranch->id] as $branchId) {
                app(ActivityLogService::class)->log(ActivityEvent::Login, 'Actividad de equipo E2E '.$branchId,
                    causer: $admin, teamId: $operationsTeam->id, sucursalId: $branchId, inheritActorContext: false);
            }

            app(ActivityLogService::class)->log(
                event: ActivityEvent::Login,
                description: 'Actividad determinista E2E',
                causer: $admin,
            );

            $apertura = ConceptoComision::where('clave', 'APERTURA')->firstOrFail();
            $administracion = ConceptoComision::where('clave', 'ADMINISTRACION')->firstOrFail();
            $asistencia = ConceptoComision::firstOrCreate(
                ['clave' => 'ASISTENCIA_OPCIONAL'],
                ['nombre' => 'Asistencia opcional', 'descripcion' => 'Servicio elegible para escenarios E2E.', 'activo' => true],
            );

            $producto = app(ProductoVersionService::class)->crear([
                'clave' => 'CS-ESENCIAL',
                'nombre' => 'Crédito Simple Esencial',
                'descripcion' => 'Financiamiento flexible para necesidades personales y de negocio.',
                'version' => [
                    'monto_minimo' => '5000', 'monto_maximo' => '150000',
                    'tasa_ordinaria_anual' => '36', 'tasa_moratoria_anual' => '72',
                    'dias_gracia_mora' => 3, 'cat_aplica' => true, 'cat_no_aplica_motivo' => null,
                    'vigente_desde' => null,
                    'periodicidades' => [
                        ['periodicidad' => 'quincenal', 'plazo_minimo' => 6, 'plazo_maximo' => 48, 'plazo_predeterminado' => 24],
                        ['periodicidad' => 'mensual', 'plazo_minimo' => 3, 'plazo_maximo' => 24, 'plazo_predeterminado' => 12],
                    ],
                    'reglas' => [
                        'metodos_amortizacion' => ['cuota_nivelada', 'capital_fijo'],
                        'permite_prepago_parcial' => true, 'permite_liquidacion_anticipada' => true,
                        'monto_minimo_prepago' => '500', 'aplicacion_prepago' => 'reducir_plazo',
                    ],
                    'comisiones' => [
                        [
                            'concepto_comision_id' => $apertura->id,
                            'tipo_importe' => 'fijo',
                            'importe' => '500',
                            'base_calculo' => 'no_aplica',
                            'momento_cobro' => 'inicio',
                            'modalidad_cobro' => 'pago_separado',
                            'obligatoria' => true,
                            'incluye_cat' => true,
                        ],
                        [
                            'concepto_comision_id' => $administracion->id,
                            'tipo_importe' => 'porcentaje',
                            'importe' => '1',
                            'base_calculo' => 'monto_credito',
                            'momento_cobro' => 'cada_pago',
                            'modalidad_cobro' => null,
                            'obligatoria' => true,
                            'incluye_cat' => true,
                        ],
                        [
                            'concepto_comision_id' => $asistencia->id,
                            'tipo_importe' => 'fijo',
                            'importe' => '250',
                            'base_calculo' => 'no_aplica',
                            'momento_cobro' => 'inicio',
                            'modalidad_cobro' => 'pago_separado',
                            'obligatoria' => false,
                            'incluye_cat' => true,
                        ],
                    ],
                ],
            ], $admin->id);
            app(ProductoVersionService::class)->activar(
                $producto->versiones()->first(),
                app(\App\Services\FechaEmpresa::class)->hoy()->toDateString(),
            );

            foreach ([
                [
                    'clave' => 'sic-muestra', 'nombre' => 'Consentimiento SIC de muestra', 'tipo' => 'consentimiento_sic',
                    'descripcion' => 'Plantilla sintética para comprobar el flujo documental E2E.',
                    'contenido_html' => '<h1>Consentimiento SIC</h1><p><strong>Muestra sin valor jurídico.</strong></p><p>Yo, {{cliente.nombre_completo}}, autorizo una consulta de prueba.</p>',
                ],
                [
                    'clave' => 'garantia-muestra', 'nombre' => 'Constancia de garantía de muestra', 'tipo' => 'garantia',
                    'descripcion' => 'Documento sintético para garantías del expediente.',
                    'contenido_html' => '<h1>Constancia de garantía</h1><p><strong>Muestra sin valor jurídico.</strong></p><p>{{garantia.descripcion}} por {{garantia.valor_estimado}}.</p>',
                ],
                [
                    'clave' => 'contrato-muestra', 'nombre' => 'Contrato de muestra', 'tipo' => 'contrato',
                    'descripcion' => 'Solo edición y previsualización hasta Backlog 04.',
                    'contenido_html' => '<h1>Contrato de crédito</h1><p><strong>Muestra sin valor jurídico.</strong></p><p>Preparado para {{cliente.nombre_completo}}.</p>',
                ],
            ] as $documentTemplate) {
                $template = app(DocumentoPlantillaVersionService::class)->create([
                    ...$documentTemplate,
                    'encabezado_html' => '<p>{{empresa.razon_social}}</p>',
                    'pie_html' => '<p>Generado el {{documento.fecha_generacion}}</p>',
                    'resumen_cambios' => 'Fixture sintético inicial',
                ], $admin->id);
                app(DocumentoPlantillaVersionService::class)->activate($template->versiones()->first());
            }
        });
        if (filter_var(env('E2E_ORIGINACION_DUAL'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2eSolicitudDualSeeder::class);
        }
        if (filter_var(env('E2E_CHECKLIST_DOCUMENTAL'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2eSolicitudChecklistDocumentalSeeder::class);
        }
        if (filter_var(env('E2E_BULLET_FIXTURES'), FILTER_VALIDATE_BOOL) || filter_var(env('E2E_HISTORICO_FIXTURES'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2eBulletSeeder::class);
        }
        if (filter_var(env('E2E_POLITICA_ORIGINACION'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2ePoliticaOriginacionSeeder::class);
        }
        if (filter_var(env('E2E_RECORRIDO_SOLICITUD'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2eRecorridoSolicitudSeeder::class);
        }
        if (filter_var(env('E2E_SIC_RESUMEN'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2eSicResumenSeeder::class);
        }
        if (filter_var(env('E2E_TABLERO_FIXTURES'), FILTER_VALIDATE_BOOL)) {
            $this->call(E2eTableroSeeder::class);
        }
        if (filter_var(env('E2E_SIC_FIXTURES'), FILTER_VALIDATE_BOOL)) {
            $admin = User::where('email', 'test@example.com')->firstOrFail();
            $cliente = \App\Models\Cliente::where('primer_nombre', 'Ana')->firstOrFail();
            \Illuminate\Support\Facades\Storage::disk('e2e_dual')->put('sic-consentimiento.txt', 'Consentimiento sintético E2E, sin valor jurídico.');
            $cliente->consentimientosSic()->create(['registrado_por' => $admin->id, 'medio' => 'firma_autografa', 'otorgado_en' => now()->subDay(),
                'evidencia_disk' => 'e2e_dual', 'evidencia_path' => 'sic-consentimiento.txt', 'evidencia_nombre_original' => 'sic-consentimiento.txt',
                'evidencia_mime_type' => 'text/plain', 'evidencia_tamano_bytes' => 50]);
        }
    }
}
