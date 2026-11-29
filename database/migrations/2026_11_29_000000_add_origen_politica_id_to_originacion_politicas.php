<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Additive: existing policies keep a null origin; inherited ones reference the exact source policy.
        Schema::table('originacion_politicas', function (Blueprint $table) {
            $table->foreignId('origen_politica_id')->nullable()->after('creada_por')
                ->constrained('originacion_politicas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('originacion_politicas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('origen_politica_id');
        });
    }
};
