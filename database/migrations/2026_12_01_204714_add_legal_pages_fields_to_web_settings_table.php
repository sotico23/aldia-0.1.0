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
        Schema::table('web_settings', function (Blueprint $table) {
            // Términos y Condiciones
            $table->boolean('web_terminos_visible')->default(true);
            $table->string('web_terminos_label', 255)->nullable();
            $table->string('web_terminos_subtitle', 500)->nullable();
            $table->longText('web_terminos_content')->nullable();

            // Política de Privacidad
            $table->boolean('web_privacidad_visible')->default(true);
            $table->string('web_privacidad_label', 255)->nullable();
            $table->string('web_privacidad_subtitle', 500)->nullable();
            $table->longText('web_privacidad_content')->nullable();

            // Contacto
            $table->boolean('web_contacto_visible')->default(true);
            $table->string('web_contacto_label', 255)->nullable();
            $table->string('web_contacto_subtitle', 500)->nullable();
            $table->longText('web_contacto_content')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('web_settings', function (Blueprint $table) {
            $table->dropColumn([
                'web_terminos_visible',
                'web_terminos_label',
                'web_terminos_subtitle',
                'web_terminos_content',
                'web_privacidad_visible',
                'web_privacidad_label',
                'web_privacidad_subtitle',
                'web_privacidad_content',
                'web_contacto_visible',
                'web_contacto_label',
                'web_contacto_subtitle',
                'web_contacto_content',
            ]);
        });
    }
};
