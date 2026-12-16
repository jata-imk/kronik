<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persona_sucursal', function (Blueprint $table) {
            $table->foreignId('persona_id')->constrained('personas')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('sucursales')->restrictOnDelete();
            $table->foreignId('primera_captura_id')->nullable()->constrained('capturas_comerciales')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['persona_id', 'sucursal_id']);
            $table->index(['sucursal_id', 'persona_id']);
        });
        DB::table('persona_sucursal')->insertUsing(['persona_id', 'sucursal_id', 'primera_captura_id', 'created_at'],
            DB::table('capturas_comerciales')->whereNotNull('persona_id')
                ->selectRaw('persona_id, sucursal_id, min(id), min(coalesce(resuelta_at,created_at))')->groupBy('persona_id', 'sucursal_id'));
        DB::table('persona_sucursal')->insertUsing(['persona_id', 'sucursal_id'],
            DB::table('clientes as c')->whereNotNull('c.persona_id')->whereNotNull('c.sucursal_id')
                ->whereNotExists(fn ($q) => $q->from('persona_sucursal')->whereColumn('persona_id', 'c.persona_id')->whereColumn('sucursal_id', 'c.sucursal_id'))
                ->select('c.persona_id', 'c.sucursal_id'));
    }

    public function down(): void
    {
        Schema::dropIfExists('persona_sucursal');
    }
};
