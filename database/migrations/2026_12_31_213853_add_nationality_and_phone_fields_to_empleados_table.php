<?php

use App\Support\LatamCountries;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->string('nacionalidad_codigo', 2)->nullable()->after('nacionalidad');
            $table->string('telefono_pais', 2)->nullable()->after('telefono');
            $table->string('telefono_numero', 20)->nullable()->after('telefono_pais');
        });

        $ownerCountries = DB::table('users')->pluck('country', 'id')->all();

        DB::table('empleados')
            ->select(['id', 'owner_id', 'nacionalidad', 'telefono'])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use ($ownerCountries): void {
                foreach ($rows as $row) {
                    $defaultCountry = LatamCountries::resolveCode($ownerCountries[$row->owner_id] ?? null);
                    $data = [];

                    if (filled($row->nacionalidad)) {
                        $pais = LatamCountries::findByText($row->nacionalidad);

                        if ($pais !== null) {
                            $data['nacionalidad_codigo'] = $pais['code'];
                        }
                    }

                    if (filled($row->telefono)) {
                        $parsed = LatamCountries::parsePhone($row->telefono, $defaultCountry);

                        if ($parsed !== null) {
                            $data['telefono_pais'] = $parsed['code'];
                            $data['telefono_numero'] = $parsed['local'];
                            $data['telefono'] = LatamCountries::toE164($parsed, $parsed['local']);
                        }
                    }

                    if ($data !== []) {
                        DB::table('empleados')->where('id', $row->id)->update($data);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('empleados', function (Blueprint $table) {
            $table->dropColumn(['nacionalidad_codigo', 'telefono_pais', 'telefono_numero']);
        });
    }
};
