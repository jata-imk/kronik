<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ofertas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('propuesta_id')->unique()->constrained();
            $t->char('huella', 64);
            $t->foreignId('autorizador_id')->constrained('users');
            $t->foreignId('team_id')->constrained();
            $t->foreignId('cotizacion_id')->nullable()->unique()->constrained('cotizaciones');
            $t->foreignId('solicitud_id')->nullable()->constrained('solicitudes');
            $t->foreignId('anterior_id')->nullable()->unique()->constrained('ofertas');
            $t->date('vence')->nullable();
            $t->foreignId('aceptacion_por')->nullable()->constrained('users');
            $t->timestamp('ejercida_en')->nullable();
            $t->date('reserva_hasta')->nullable();
            $t->date('aprobacion_hasta')->nullable();
            $t->string('cierre')->nullable();
            $t->timestamps();
        });
        Schema::create('producto_suspensiones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('producto_id')->constrained('productos_crediticios');
            $t->foreignId('version_id')->nullable()->constrained('producto_versiones');
            $t->foreignId('actor_id')->constrained('users');
            $t->text('motivo');
            $t->foreignId('reanudo_id')->nullable()->constrained('users');
            $t->text('motivo_reanudacion')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('producto_suspensiones');
        Schema::dropIfExists('ofertas');
    }
};
