<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('asientos', function (Blueprint $table): void {
            $table->string('numero', 258)->change();
        });
    }

    public function down(): void
    {
        // Keep existing journal numbers intact when rolling back.
    }
};
