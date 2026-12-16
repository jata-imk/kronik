<?php

use App\Services\ContactoComercial;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persona_contactos', function (Blueprint $table) {
            $table->string('clave_busqueda', 64)->nullable()->index();
        });
        DB::table('persona_contactos')->chunkById(500, function ($contactos) {
            foreach ($contactos as $contacto) {
                DB::table('persona_contactos')->where('id', $contacto->id)->update([
                    'clave_busqueda' => ContactoComercial::clave($contacto->tipo, $contacto->valor, $contacto->codigo_pais),
                ]);
            }
        });

        Schema::create('capturas_comerciales_control', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
        });
        DB::table('capturas_comerciales_control')->insert(['id' => 1]);
        Schema::create('capturas_comerciales', function (Blueprint $table) {
            $table->id();
            $table->uuid('operacion');
            $table->foreignId('persona_id')->nullable()->constrained('personas')->restrictOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('team_id')->constrained()->restrictOnDelete();
            $table->foreignId('capturista_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sucursal_revision_id')->nullable()->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('resolutor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('team_resolucion_id')->nullable()->constrained('teams')->restrictOnDelete();
            $table->foreignId('sucursal_resolucion_id')->nullable()->constrained('sucursales')->restrictOnDelete();
            $table->timestamp('resuelta_at')->nullable();
            $table->string('estado', 24);
            $table->string('confirmacion_local', 64)->nullable();
            $table->string('tipo_persona', 7);
            $table->string('nombre', 511);
            $table->string('atendio')->nullable();
            $table->string('email')->nullable();
            $table->string('telefono', 15)->nullable();
            $table->string('codigo_pais', 4)->nullable();
            $table->string('clave_email', 64)->nullable()->index();
            $table->string('clave_telefono', 64)->nullable()->index();
            $table->timestamps();
            $table->unique(['capturista_id', 'team_id', 'sucursal_id', 'operacion'], 'captura_comercial_operacion_unique');
            $table->index(['sucursal_id', 'estado']);
            $table->index(['sucursal_revision_id', 'estado']);
        });
    }

    public function down(): void
    {
        if (DB::table('capturas_comerciales')->exists()) {
            throw new RuntimeException('Hay capturas comerciales conservadas. Retira el acceso comercial sin eliminar su esquema.');
        }

        Schema::dropIfExists('capturas_comerciales');
        Schema::dropIfExists('capturas_comerciales_control');
        Schema::table('persona_contactos', function (Blueprint $table) {
            $table->dropIndex(['clave_busqueda']);
            $table->dropColumn('clave_busqueda');
        });
    }
};
