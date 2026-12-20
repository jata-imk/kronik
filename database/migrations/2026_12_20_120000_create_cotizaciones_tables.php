<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_generados', function (Blueprint $table) {
            $table->foreignId('documento_plantilla_version_id')->nullable()->change();
            $table->foreignId('cliente_id')->nullable()->change();
        });

        Schema::create('cotizaciones', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 40)->nullable()->unique();
            $table->timestamp('folio_asignado_en')->nullable();
            $table->boolean('folio_historico')->default(false);
            $table->foreignId('antecedente_id')->nullable()->constrained('cotizaciones')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->unsignedBigInteger('team_id')->nullable()->index();
            $table->foreignId('persona_id')->nullable()->constrained('personas')->restrictOnDelete();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('captura_comercial_id')->nullable()->constrained('capturas_comerciales')->restrictOnDelete();
            $table->boolean('mostrar_nombre_pdf')->default(true);
            $table->string('nombre_visible_pdf', 200)->nullable();
            $table->string('atendio_visible_pdf', 160)->nullable();
            $table->foreignId('producto_crediticio_id')->constrained('productos_crediticios')->restrictOnDelete();
            $table->foreignId('producto_version_id')->constrained('producto_versiones')->restrictOnDelete();
            $table->unsignedInteger('producto_version_numero');
            $table->char('producto_snapshot_hash', 64)->nullable();
            $table->foreignId('documento_plantilla_version_id')->nullable()->constrained('documento_plantilla_versiones')->restrictOnDelete();
            $table->char('plantilla_contenido_hash', 64)->nullable();
            $table->uuid('documento_generado_id')->nullable()->unique();
            $table->foreign('documento_generado_id')->references('id')->on('documentos_generados')->restrictOnDelete();
            $table->boolean('condiciones_personalizadas')->default(false);
            $table->boolean('incluir_impuestos')->default(false);
            $table->string('fiscalidad_estado', 30);
            $table->boolean('cat_disponible')->default(false);
            $table->decimal('monto', 15, 2);
            $table->unsignedSmallInteger('plazo');
            $table->string('periodicidad', 20);
            $table->string('metodo', 30);
            $table->date('fecha_emision');
            $table->date('fecha_disposicion_estimada');
            $table->longText('escenario_snapshot');
            $table->char('condiciones_hash', 64)->index();
            $table->char('escenario_hash', 64)->index();
            $table->uuid('clave_creacion');
            $table->char('creacion_hash', 64);
            $table->foreignId('creada_por')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['creada_por', 'clave_creacion'], 'cotizaciones_creada_por_clave_creacion_unique');
            $table->index(['sucursal_id', 'created_at']);
            $table->index(['persona_id', 'created_at']);
            $table->index(['cliente_id', 'created_at']);
        });

        if (Schema::hasTable('folio_ambitos') && Schema::hasTable('folio_secuencias')) {
            foreach (DB::table('folio_ambitos')->pluck('id') as $ambitoId) {
                DB::table('folio_secuencias')->insertOrIgnore([
                    'ambito_id' => $ambitoId,
                    'tipo' => 'cotizacion',
                    'siguiente' => 1,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (DB::table('cotizaciones')->exists()) {
            throw new RuntimeException('Hay cotizaciones emitidas. Conserva el esquema para no perder folios ni evidencia.');
        }
        if (DB::table('documentos_generados')->whereNull('cliente_id')->orWhereNull('documento_plantilla_version_id')->exists()) {
            throw new RuntimeException('Hay documentos generados sin cliente o plantilla. Conserva el esquema.');
        }

        Schema::dropIfExists('cotizaciones');

        Schema::table('documentos_generados', function (Blueprint $table) {
            $table->foreignId('documento_plantilla_version_id')->nullable(false)->change();
            $table->foreignId('cliente_id')->nullable(false)->change();
        });
    }
};
