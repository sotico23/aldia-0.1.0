<?php

use App\Services\ChannelConfigService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(ChannelConfigService::class)->revokeDuplicateTelegramLinks();
    }

    public function down(): void
    {
        // Limpieza de datos sin rollback: revocar duplicados no se deshace.
    }
};
