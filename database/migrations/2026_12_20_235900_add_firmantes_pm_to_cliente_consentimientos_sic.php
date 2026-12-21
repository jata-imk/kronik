<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cliente_consentimientos_sic', fn (Blueprint $t) => $t->longText('firmantes_pm')->nullable());
    }

    public function down(): void
    {
        Schema::table('cliente_consentimientos_sic', fn (Blueprint $t) => $t->dropColumn('firmantes_pm'));
    }
};
