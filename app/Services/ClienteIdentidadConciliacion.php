<?php

namespace App\Services;

use App\Models\Cliente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ClienteIdentidadConciliacion
{
    private const COLUMNAS = [
        'clientes' => ['sucursal_id', 'primer_nombre', 'segundo_nombre', 'apellido_paterno', 'apellido_materno', 'telefono_codigo_pais', 'telefono', 'email'],
        'clientes_datos_fiscales' => ['cliente_id', 'tipo_persona', 'razon_social', 'rfc', 'curp'],
        'direcciones' => ['entidad_tipo', 'entidad_id', 'tipo'],
        'cliente_referencias' => ['cliente_id', 'tipo'],
        'cliente_vinculos' => ['cliente_id', 'cliente_vinculado_id', 'rol'],
        'cliente_garantias' => ['cliente_id', 'propietario_cliente_id', 'tipo'],
        'cliente_documentos' => ['cliente_id', 'reemplaza_documento_id', 'tipo', 'version', 'es_actual', 'estado', 'disk', 'path'],
        'documentos_generados' => ['cliente_id', 'documentable_type', 'documentable_id', 'documento_plantilla_version_id', 'estado', 'disk', 'path', 'archivo_hash'],
        'cliente_consentimientos_sic' => ['cliente_id', 'medio', 'registrado_por', 'otorgado_en', 'vence_en', 'revocado_en', 'evidencia_disk', 'evidencia_path'],
        'sic_queries' => ['cliente_id', 'sic_id', 'sic_api_id', 'consentimiento_id', 'solicitud_revision_id', 'identidad_hash', 'consentimiento_hash'],
        'sic_query_results' => ['sic_query_id', 'tipo_registro'],
        'sic_evidencias' => ['sic_query_id', 'tipo', 'contenido_hash'],
        'sic_eventos' => ['sic_query_id', 'estado', 'actor_id'],
        'solicitudes' => ['cliente_id', 'sucursal_id'],
        'solicitud_revisiones' => ['solicitud_id'],
        'solicitud_paquetes' => ['solicitud_id', 'solicitud_revision_id', 'solicitud_resolucion_id', 'snapshot_hash'],
        'solicitud_firmas' => ['solicitud_paquete_id', 'disk', 'path', 'archivo_hash', 'original_hash'],
        'creditos' => ['cliente_id', 'solicitud_id', 'sucursal_id', 'team_id'],
        'communication_events' => ['cliente_id', 'credito_id', 'sucursal_id', 'team_id'],
        'communication_consents' => ['cliente_id', 'team_id', 'channel', 'purpose', 'contact_hash', 'evidence_reference', 'granted_at', 'revoked_at'],
        'communication_deliveries' => ['cliente_id', 'credito_id', 'team_id', 'communication_event_id', 'channel', 'recipient_hash'],
    ];

    private const ARCHIVOS = [
        'cliente_documentos' => ['disk', 'path'],
        'documentos_generados' => ['disk', 'path'],
        'cliente_consentimientos_sic' => ['evidencia_disk', 'evidencia_path'],
        'solicitud_firmas' => ['disk', 'path'],
    ];

    public function __construct(private readonly ClienteIdentidadService $identidad) {}

    public function inventario(): array
    {
        $clave = config('app.key');
        if (! is_string($clave) || $clave === '') {
            throw new RuntimeException('Configura la clave de la aplicación antes de conciliar.');
        }

        $tablas = [];
        foreach (self::COLUMNAS as $tabla => $columnas) {
            $filas = DB::table($tabla)->select('id', ...$columnas);
            if ($tabla === 'direcciones') {
                $filas->whereIn('entidad_tipo', ['clientes', Cliente::class]);
            }
            $huella = hash_init('sha256', HASH_HMAC, $clave);
            $cantidad = 0;
            $faltantes = 0;

            foreach ($filas->lazyById(250) as $fila) {
                $registro = (array) $fila;
                if (isset(self::ARCHIVOS[$tabla])) {
                    [$disco, $ruta] = self::ARCHIVOS[$tabla];
                    $registro['archivo'] = $this->huellaArchivo($fila->$disco, $fila->$ruta);
                    $faltantes += (int) ($registro['archivo'] === false);
                }
                hash_update($huella, json_encode($registro, JSON_THROW_ON_ERROR)."\n");
                $cantidad++;
            }

            $tablas[$tabla] = ['filas' => $cantidad, 'archivos_faltantes' => $faltantes, 'huella' => hash_final($huella)];
        }

        return $tablas;
    }

    public function incidencias(): array
    {
        $expedientes = 0;
        foreach (Cliente::with('persona')->lazyById(250) as $cliente) {
            $expedientes += (int) ! $this->identidad->coincide($cliente);
        }

        $personas = DB::table('personas')->leftJoin('clientes', function ($join) {
            $join->on('clientes.id', '=', 'personas.cliente_origen_id')->on('clientes.persona_id', '=', 'personas.id');
        })->whereNotNull('personas.cliente_origen_id')->whereNull('clientes.id')->count();

        return ['expedientes' => $expedientes, 'personas' => $personas];
    }

    private function huellaArchivo(?string $disco, ?string $ruta): string|false|null
    {
        if ($disco === null && $ruta === null) {
            return null;
        }
        if (blank($disco) || blank($ruta) || ! Storage::disk($disco)->exists($ruta)) {
            return false;
        }

        $archivo = Storage::disk($disco)->readStream($ruta);
        if (! is_resource($archivo)) {
            return false;
        }

        try {
            $huella = hash_init('sha256');
            if (hash_update_stream($huella, $archivo) !== Storage::disk($disco)->size($ruta) || ! feof($archivo)) {
                return false;
            }

            return hash_final($huella);
        } finally {
            fclose($archivo);
        }
    }
}
