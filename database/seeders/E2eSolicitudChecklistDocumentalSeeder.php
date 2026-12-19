<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\DocumentoPlantilla;
use App\Models\ProductoVersion;
use App\Models\RegimenFiscal;
use App\Models\User;
use App\Services\FechaEmpresa;
use App\Services\OriginacionPoliticaService;
use App\Services\SolicitudService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class E2eSolicitudChecklistDocumentalSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('e2e') || ! filter_var(env('E2E_DATABASE'), FILTER_VALIDATE_BOOL)
            || ! filter_var(env('E2E_CHECKLIST_DOCUMENTAL'), FILTER_VALIDATE_BOOL)) {
            throw new RuntimeException('El checklist documental requiere el entorno E2E aislado.');
        }

        $admin = User::where('email', 'test@example.com')->firstOrFail();
        setPermissionsTeamId($admin->current_team_id);
        foreach (['operador', 'lector'] as $perfil) {
            $usuario = User::factory()->create([
                'email' => $perfil.'.checklist@example.test',
                'password' => bcrypt('password'),
                'current_team_id' => $admin->current_team_id,
                'current_sucursal_id' => $admin->current_sucursal_id,
                'sucursal_principal_id' => $admin->current_sucursal_id,
            ]);
            $admin->currentTeam->users()->attach($usuario);
            $usuario->sucursales()->attach($admin->current_sucursal_id);
            $usuario->givePermissionTo(['read clientes', 'read solicitudes']);
            if ($perfil === 'operador') {
                $usuario->givePermissionTo(['update clientes', 'read documentos', 'read evaluacion-solicitudes', 'create evaluacion-solicitudes',
                    'read cumplimiento', 'create cumplimiento']);
            }
        }

        $cliente = Cliente::factory()->create([
            'primer_nombre' => 'Caso', 'apellido_paterno' => 'Checklist',
            'sucursal_id' => $admin->current_sucursal_id,
        ]);
        \Tests\Support\DomicilioSolicitud::crear($cliente);
        $cliente->datosFiscales()->create(['tipo_persona' => 'fisica',
            'regimen_fiscal_id' => RegimenFiscal::where('fisica', true)->firstOrFail()->id,
            'curp' => 'GODE561231HDFRRN09', 'rfc' => 'GODE561231GR8', 'razon_social' => 'Checklist sintético']);
        $this->crearDocumentosFinales($cliente, $admin);
        $imagen = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        Storage::disk('e2e_dual')->put('checklist/ine.png', $imagen);
        $cliente->documentos()->create(['tipo' => 'ine', 'version' => 1, 'estado' => 'recibido', 'es_actual' => true,
            'disk' => 'e2e_dual', 'path' => 'checklist/ine.png', 'mime_type' => 'image/png',
            'nombre_original' => 'identificacion-sintetica-con-nombre-largo-para-el-recorrido-documental.png',
            'tamano_bytes' => strlen($imagen), 'recibido_en' => now()]);
        // Another type, outside the request policy, proves that the full dossier is visible.
        $cliente->documentos()->create(['tipo' => 'comprobante_ingresos', 'version' => 1, 'estado' => 'validado', 'es_actual' => true,
            'disk' => 'e2e_dual', 'path' => 'checklist/ine.png', 'mime_type' => 'image/png',
            'nombre_original' => 'ingresos-sinteticos.png', 'vence_en' => '2000-01-01',
            'tamano_bytes' => strlen($imagen), 'recibido_en' => now()]);

        $producto = ProductoVersion::whereHas('producto', fn ($q) => $q->where('clave', 'CS-ESENCIAL'))
            ->orderByDesc('id')->firstOrFail();
        app(OriginacionPoliticaService::class)->crear($producto, [
            'version_anterior' => 0, 'modalidad' => 'individual', 'sic' => 'manual_permitido',
            'monto_maximo' => '50000.00', 'vigencia_dias' => 15, 'documentos' => ['ine', 'comprobante_domicilio'],
            'confirmacion' => true, 'criterio_capacidad' => 'Revisar el expediente sintético en la prueba de navegador.',
            'referencia_validacion' => 'Prueba automática aislada del checklist documental.',
        ], $admin);
        $solicitudes = app(SolicitudService::class);
        $solicitud = $solicitudes->crear([
            'cliente_id' => $cliente->id, 'clave_creacion' => (string) Str::uuid(), 'producto_version_id' => $producto->id,
            'monto' => '10000.00', 'plazo' => 12, 'periodicidad' => 'mensual', 'metodo' => 'cuota_nivelada',
            'destino' => 'Recorrido documental sintético.', 'fecha_estimada' => app(FechaEmpresa::class)->hoy()->toDateString(),
        ], $admin);
        $solicitudes->enviar($solicitud, 0, $admin);
    }

    private function crearDocumentosFinales(Cliente $cliente, User $admin): void
    {
        $plantilla = DocumentoPlantilla::create([
            'clave' => 'checklist-e2e-paginacion',
            'nombre' => 'Documento de prueba para paginación',
            'tipo' => 'consentimiento_sic',
            'creada_por' => $admin->id,
        ]);
        $contenido = '<p>Documento sintético para verificar la paginación.</p>';
        $version = $plantilla->versiones()->create([
            'numero' => 1,
            'estado' => 'activa',
            'contenido_html' => $contenido,
            'contenido_hash' => hash('sha256', $contenido),
        ]);
        foreach (range(1, 11) as $numero) {
            $cliente->documentosGenerados()->create([
                'documento_plantilla_version_id' => $version->id,
                'documentable_type' => $cliente->getMorphClass(),
                'documentable_id' => $cliente->id,
                'estado' => 'generado',
                'idempotency_key' => Str::uuid(),
                'datos_utilizados' => [],
                'nombre_archivo' => "final-sintetico-{$numero}.pdf",
                'solicitado_en' => now()->subMinutes($numero),
            ]);
        }
    }
}
