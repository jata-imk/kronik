<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('propuestas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('creada_por')->constrained('users');
            $t->unsignedBigInteger('team_id');
            $t->foreignId('sucursal_id')->constrained('sucursales');
            $t->foreignId('persona_id')->constrained('personas');
            $t->foreignId('producto_version_id')->constrained('producto_versiones');
            $t->foreignId('politica_id')->constrained('originacion_politicas');
            $t->foreignId('antecedente_id')->nullable()->constrained('cotizaciones');
            $t->foreignId('anterior_id')->nullable()->constrained('propuestas');
            $t->uuid('clave_creacion');
            $t->unique(['creada_por', 'clave_creacion']);
            $t->string('nombre');
            $t->longText('snapshot');
            $t->char('snapshot_hash', 64);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('propuestas');
    }
};
