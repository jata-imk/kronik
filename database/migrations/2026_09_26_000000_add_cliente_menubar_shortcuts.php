<?php

use Database\Seeders\ClienteAccesosMenubarSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Pinned to its original shortcuts; later ones ship with their own migrations.
        (new ClienteAccesosMenubarSeeder)->instalar(['clientes.expediente.show', 'solicitudes.create']);
    }

    public function down(): void
    {
        // Keep user-editable menu entries; deleting them could remove later customization.
    }
};
