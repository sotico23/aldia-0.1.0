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
            // Imagen de icono mostrada junto al enlace "Feedback" en el header público
            $table->string('nav_feedback_icon_image')->nullable();

            // Descarga de APKs (autoadministrable desde Configuración Web > Páginas, solo Masters)
            $table->boolean('apk_download_visible')->default(false);
            $table->string('apk_east_title')->nullable();
            $table->longText('apk_east_subtitle')->nullable();
            $table->string('apk_east_file')->nullable(); // ruta del archivo APK (clientes "east")
            $table->integer('apk_east_photos_count')->default(3); // 3 o 5 fotos
            $table->string('apk_east_photo_1')->nullable();
            $table->string('apk_east_photo_2')->nullable();
            $table->string('apk_east_photo_3')->nullable();
            $table->string('apk_east_photo_4')->nullable();
            $table->string('apk_east_photo_5')->nullable();
            $table->string('apk_repartidor_title')->nullable();
            $table->longText('apk_repartidor_subtitle')->nullable();
            $table->string('apk_repartidor_file')->nullable(); // ruta del archivo APK (repartidores)
            $table->integer('apk_repartidor_photos_count')->default(3); // 3 o 5 fotos
            $table->string('apk_repartidor_photo_1')->nullable();
            $table->string('apk_repartidor_photo_2')->nullable();
            $table->string('apk_repartidor_photo_3')->nullable();
            $table->string('apk_repartidor_photo_4')->nullable();
            $table->string('apk_repartidor_photo_5')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('web_settings', function (Blueprint $table) {
            $table->dropColumn([
                'nav_feedback_icon_image',
                'apk_download_visible',
                'apk_east_title',
                'apk_east_subtitle',
                'apk_east_file',
                'apk_east_photos_count',
                'apk_east_photo_1',
                'apk_east_photo_2',
                'apk_east_photo_3',
                'apk_east_photo_4',
                'apk_east_photo_5',
                'apk_repartidor_title',
                'apk_repartidor_subtitle',
                'apk_repartidor_file',
                'apk_repartidor_photos_count',
                'apk_repartidor_photo_1',
                'apk_repartidor_photo_2',
                'apk_repartidor_photo_3',
                'apk_repartidor_photo_4',
                'apk_repartidor_photo_5',
            ]);
        });
    }
};
