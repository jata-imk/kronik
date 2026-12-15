<?php

use Database\Seeders\ClienteAccesosMenubarSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Only the new shortcut: screens an administrator removed from earlier shortcuts stay removed.
        (new ClienteAccesosMenubarSeeder)->instalar(['clientes.solicitudes.index']);
    }

    public function down(): void
    {
        // Keep user-editable menu entries; deleting them could remove later customization.
    }
};
