<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->foreignId('cliente_id')->nullable()->change();
            $table->foreignId('persona_id')->nullable()->index()->constrained('personas')->restrictOnDelete();
        });
        DB::table('solicitudes')->update(['persona_id' => DB::raw('(SELECT persona_id FROM clientes WHERE clientes.id = solicitudes.cliente_id)')]);
    }

    public function down(): void
    {
        if (DB::table('solicitudes')->whereNull('cliente_id')->exists()) {
            throw new RuntimeException('Hay solicitudes sin expediente. Conserva el esquema de identidad.');
        }
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropForeign(['persona_id']);
            $table->dropIndex(['persona_id']);
            $table->dropColumn('persona_id');
            $table->foreignId('cliente_id')->nullable(false)->change();
        });
    }
};
