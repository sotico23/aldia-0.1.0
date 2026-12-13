<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = Schema::getColumnListing('web_settings');

        Schema::table('web_settings', function (Blueprint $table) use ($columns): void {
            if (! in_array('nav_feedback_visible', $columns, true)) {
                $table->boolean('nav_feedback_visible')->default(true);
            }
            if (! in_array('nav_feedback_label', $columns, true)) {
                $table->string('nav_feedback_label')->nullable()->default('Feedback');
            }
            if (! in_array('nav_feedback_content', $columns, true)) {
                $table->longText('nav_feedback_content')->nullable();
            }
            if (! in_array('nav_feedback_image', $columns, true)) {
                $table->string('nav_feedback_image')->nullable();
            }
            if (! in_array('nav_feedback_subtitle', $columns, true)) {
                $table->string('nav_feedback_subtitle')->nullable();
            }
        });
    }

    public function down(): void
    {
        // A rollback must preserve columns and content created by earlier migrations.
    }
};
