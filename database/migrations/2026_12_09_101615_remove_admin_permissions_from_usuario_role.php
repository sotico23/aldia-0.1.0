<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $tables = config('permission.table_names');

        DB::table($tables['role_has_permissions'])
            ->whereIn('role_id', DB::table($tables['roles'])->select('id')
                ->where('name', 'Usuario')->whereNull('owner_id'))
            ->whereIn('permission_id', DB::table($tables['permissions'])->select('id')
                ->where('name', 'like', 'admin.%'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Do not restore revoked administrative privileges.
    }
};
