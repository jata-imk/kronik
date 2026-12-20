<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', fn (Blueprint $table) => $table->json('comisiones_opcionales')->nullable());
    }

    public function down(): void
    {
        Schema::table('solicitudes', fn (Blueprint $table) => $table->dropColumn('comisiones_opcionales'));
    }
};
