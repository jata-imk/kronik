<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communication_channels', function (Blueprint $table) {
            $table->string('from_name', 120)->nullable()->after('sender');
            $table->string('reply_to', 255)->nullable()->after('from_name');
        });

        // El canal de correo usa siempre MAIL_FROM_ADDRESS desde config/mail.php;
        // no conservar remitentes libres anteriores en la columna sender (reservada a WhatsApp).
        DB::table('communication_channels')
            ->where('channel', 'email')
            ->whereNotNull('sender')
            ->update(['sender' => null]);
    }

    public function down(): void
    {
        Schema::table('communication_channels', function (Blueprint $table) {
            $table->dropColumn(['from_name', 'reply_to']);
        });
    }
};
