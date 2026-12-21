<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expediente_configuraciones', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('numero')->unique();
            $t->json('reglas');
            $t->unsignedBigInteger('actor_id');
            $t->timestamp('created_at');
        });
        Schema::create('cliente_renovaciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cliente_id')->constrained('clientes')->cascadeOnDelete();
            $t->unsignedBigInteger('actor_id');
            $t->unsignedBigInteger('team_id')->nullable();
            $t->unsignedBigInteger('sucursal_id');
            $t->text('datos');
            $t->date('confirmada');
            $t->date('vence')->nullable();
            $t->unsignedInteger('configuracion');
            $t->uuid('operacion')->unique();
            $t->timestamp('created_at');
            $t->index(['cliente_id', 'id']);
            $t->index(['vence', 'cliente_id']);
        });
        Schema::table('cliente_documentos', function (Blueprint $t) {
            $t->string('tipo_institucional', 64)->nullable();
            $t->unsignedBigInteger('titular_persona_id')->nullable();
            $t->string('rol_titular', 32)->nullable();
            $t->date('fecha_recepcion')->nullable();
            $t->unsignedInteger('configuracion')->nullable();
            $t->uuid('operacion')->nullable()->unique();
            $t->index(['cliente_id', 'es_actual', 'tipo_institucional', 'vence_en'], 'expediente_vigencias');
        });
        Schema::create('solicitud_documentos_confirmados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('participante_id')->constrained('solicitud_participantes')->cascadeOnDelete();
            $t->foreignId('documento_id')->constrained('cliente_documentos')->restrictOnDelete();
            $t->unsignedBigInteger('actor_id');
            $t->timestamp('created_at');
            $t->unique(['participante_id', 'documento_id'], 'documento_confirmado');
        });
    }

    public function down(): void
    {
        if (DB::table('expediente_configuraciones')->exists() || DB::table('cliente_renovaciones')->exists()
            || DB::table('cliente_documentos')->whereNotNull('configuracion')->exists() || DB::table('solicitud_documentos_confirmados')->exists()) {
            throw new RuntimeException('Conserva las versiones y evidencias registradas antes de revertir el esquema.');
        }
        Schema::drop('solicitud_documentos_confirmados');
        Schema::table('cliente_documentos', function (Blueprint $t) {
            $t->dropIndex('expediente_vigencias');
            $t->dropUnique(['operacion']);
            $t->dropColumn(['tipo_institucional', 'titular_persona_id', 'rol_titular', 'fecha_recepcion', 'configuracion', 'operacion']);
        });
        Schema::drop('cliente_renovaciones');
        Schema::drop('expediente_configuraciones');
    }
};
