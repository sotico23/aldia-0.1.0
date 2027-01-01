<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Las credenciales personales de WhatsApp guardadas antes de persistir
     * whatsapp_mode quedaron con el valor por defecto "global". Si el negocio
     * ya tenía su propio token y Phone Number ID, debe conservar el modo custom.
     */
    public function up(): void
    {
        DB::table('channel_credentials')
            ->where('whatsapp_mode', 'global')
            ->whereNotNull('whatsapp_access_token')
            ->where('whatsapp_access_token', '!=', '')
            ->whereNotNull('whatsapp_phone_number_id')
            ->where('whatsapp_phone_number_id', '!=', '')
            ->update(['whatsapp_mode' => 'custom']);
    }

    public function down(): void
    {
        // No se revierte: el modo guardado refleja la configuración efectiva.
    }
};
