<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campos de revisión documental de repartidores (administración RedCliente).
 *
 * - resubmission_count / resubmitted_at → historial de reenvíos tras rechazo u observación
 * - reviewed_at / reviewed_by / review_notes → auditoría de la decisión de revisión
 * - is_blocked / blocked_at / blocked_reason → bloqueo operativo independiente de approval_status
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('repartidores', function (Blueprint $table): void {
            if (! Schema::hasColumn('repartidores', 'resubmission_count')) {
                $table->unsignedInteger('resubmission_count')->default(0)->after('rejected_reason');
            }
            if (! Schema::hasColumn('repartidores', 'resubmitted_at')) {
                $table->timestamp('resubmitted_at')->nullable()->after('resubmission_count');
            }
            if (! Schema::hasColumn('repartidores', 'reviewed_at')) {
                $table->timestamp('reviewed_at')->nullable()->after('resubmitted_at');
            }
            if (! Schema::hasColumn('repartidores', 'reviewed_by')) {
                $table->unsignedBigInteger('reviewed_by')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('repartidores', 'review_notes')) {
                $table->text('review_notes')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('repartidores', 'is_blocked')) {
                $table->boolean('is_blocked')->default(false)->after('review_notes');
            }
            if (! Schema::hasColumn('repartidores', 'blocked_at')) {
                $table->timestamp('blocked_at')->nullable()->after('is_blocked');
            }
            if (! Schema::hasColumn('repartidores', 'blocked_reason')) {
                $table->text('blocked_reason')->nullable()->after('blocked_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repartidores', function (Blueprint $table): void {
            foreach ([
                'resubmission_count',
                'resubmitted_at',
                'reviewed_at',
                'reviewed_by',
                'review_notes',
                'is_blocked',
                'blocked_at',
                'blocked_reason',
            ] as $column) {
                if (Schema::hasColumn('repartidores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
