<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('communication_messages', function (Blueprint $table) {
            $table->foreignId('legacy_order_message_id')->nullable()->unique()
                ->constrained('mensajes_conversacion')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('communication_messages', function (Blueprint $table) {
            $table->dropUnique(['legacy_order_message_id']);
            $table->dropConstrainedForeignId('legacy_order_message_id');
        });
    }
};
