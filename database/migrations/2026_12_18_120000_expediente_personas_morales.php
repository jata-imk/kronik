<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function camposPersonales(bool $nullable): void
    {
        Schema::table('clientes', function (Blueprint $t) use ($nullable) {
            $t->string('primer_nombre', 127)->nullable($nullable)->change();
            $t->string('apellido_paterno', 127)->nullable($nullable)->change();
            $t->date('fecha_nacimiento')->nullable($nullable)->change();
            $t->bigInteger('pais_nacimiento_id')->nullable($nullable)->change();
            $t->string('sexo', 15)->nullable($nullable)->change();
        });
        Schema::table('clientes_datos_fiscales', fn (Blueprint $t) => $t->string('curp')->nullable($nullable)->change());
    }

    public function up(): void
    {
        $this->camposPersonales(true);
        Schema::table('clientes', fn (Blueprint $t) => $t->string('nombre_comercial')->nullable());
        Schema::create('cliente_constituciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cliente_id')->unique()->constrained('clientes')->restrictOnDelete();
            $t->date('fecha')->nullable();
            $t->string('lugar')->nullable();
            $t->json('datos')->nullable();
            $t->boolean('sin_socios')->default(false);
            $t->timestamps();
        });
        Schema::create('cliente_participaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $t->foreignId('persona_id')->constrained('personas')->restrictOnDelete();
            $t->string('rol', 20);
            $t->string('tipo_persona', 7);
            $t->string('nombre', 511);
            $t->string('rfc', 13)->nullable();
            $t->string('email')->nullable();
            $t->string('codigo_pais', 5)->nullable();
            $t->string('telefono', 15)->nullable();
            $t->decimal('porcentaje', 9, 6)->nullable();
            $t->date('desde');
            $t->date('hasta')->nullable();
            $t->timestamps();
            $t->index(['cliente_id', 'persona_id', 'rol']);
        });
        Schema::table('cliente_documentos', function (Blueprint $t) {
            $t->foreignId('participacion_id')->nullable()->constrained('cliente_participaciones')->restrictOnDelete();
            $t->string('clase_pm', 32)->nullable();
        });
        Schema::create('cliente_poderes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('participacion_id')->constrained('cliente_participaciones')->restrictOnDelete();
            $t->foreignId('documento_id')->constrained('cliente_documentos')->restrictOnDelete();
            $t->date('finalizado_en')->nullable();
            $t->text('facultades');
            $t->date('desde');
            $t->date('hasta')->nullable();
            $t->json('datos')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('cliente_constituciones')->exists() || DB::table('cliente_participaciones')->exists()
            || DB::table('cliente_documentos')->whereNotNull('clase_pm')->exists()
            || DB::table('clientes')->whereNotNull('nombre_comercial')->orWhereNull('primer_nombre')->orWhereNull('apellido_paterno')
                ->orWhereNull('sexo')->orWhereNull('pais_nacimiento_id')->orWhereNull('fecha_nacimiento')->exists()
            || DB::table('clientes_datos_fiscales')->whereNull('curp')->exists()) {
            throw new RuntimeException('Hay expedientes con datos del 04. Conserve el esquema y el historial.');
        }
        Schema::drop('cliente_poderes');
        Schema::table('cliente_documentos', fn (Blueprint $t) => $t->dropConstrainedForeignId('participacion_id'));
        Schema::table('cliente_documentos', fn (Blueprint $t) => $t->dropColumn('clase_pm'));
        Schema::drop('cliente_participaciones');
        Schema::drop('cliente_constituciones');
        Schema::table('clientes', fn (Blueprint $t) => $t->dropColumn('nombre_comercial'));
        $this->camposPersonales(false);
    }
};
