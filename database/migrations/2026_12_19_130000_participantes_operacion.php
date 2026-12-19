<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitud_participantes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('solicitud_id')->constrained('solicitudes');
            $t->foreignId('persona_id')->constrained('personas');
            $t->string('rol', 32);
            $t->foreignId('actor_id')->constrained('users');
            $t->foreignId('anterior_id')->nullable()->constrained('solicitud_participantes');
            $t->json('seleccion');
            $t->timestamp('retirado_en')->nullable();
            $t->timestamps();
        });
        Schema::create('solicitud_garantias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('participante_id')->unique()->constrained('solicitud_participantes');
            $t->unsignedBigInteger('origen_id')->nullable();
            $t->json('datos');
        });
    }

    public function down(): void
    {
        if (DB::table('solicitud_participantes')->exists()) {
            throw new RuntimeException('Conserva las participaciones registradas.');
        }
        Schema::drop('solicitud_garantias');
        Schema::drop('solicitud_participantes');
    }
};
