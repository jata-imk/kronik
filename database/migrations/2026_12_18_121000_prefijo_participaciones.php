<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cliente_participaciones', 'codigo_pais')) {
            Schema::table('cliente_participaciones', fn (Blueprint $t) => $t->string('codigo_pais', 5)->nullable());
        }
    }

    public function down(): void
    {
        if (DB::table('cliente_participaciones')->whereNotNull('codigo_pais')->exists()) {
            throw new RuntimeException('Hay teléfonos de participantes con prefijo. Conserve el esquema y el historial.');
        }
        Schema::table('cliente_participaciones', fn (Blueprint $t) => $t->dropColumn('codigo_pais'));
    }
};
