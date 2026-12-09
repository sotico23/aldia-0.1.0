<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_invitations', function (Blueprint $table): void {
            $table->string('token_hash', 64)->primary();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_invitations');
    }
};
