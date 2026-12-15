<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cliente_origen_id')->nullable()->unique();
            $table->string('tipo_persona', 7)->nullable();
            $table->string('nombre', 511)->nullable();
            $table->timestamps();
        });

        Schema::create('persona_contactos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('persona_id')->constrained('personas')->cascadeOnDelete();
            $table->string('origen', 30);
            $table->string('tipo', 10);
            $table->string('valor');
            $table->string('codigo_pais', 4)->nullable();
            $table->timestamps();
            $table->unique(['persona_id', 'origen', 'tipo']);
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->foreignId('persona_id')->nullable()->unique()->constrained('personas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('personas')->exists()) {
            throw new RuntimeException('Hay identidades conservadas. Desactiva la sincronización para revertir la activación.');
        }

        Schema::table('clientes', function (Blueprint $table) {
            $table->dropForeign(['persona_id']);
            $table->dropUnique(['persona_id']);
            $table->dropColumn('persona_id');
        });
        Schema::dropIfExists('persona_contactos');
        Schema::dropIfExists('personas');
    }
};
