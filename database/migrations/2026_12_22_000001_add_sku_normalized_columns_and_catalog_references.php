<?php

use App\Support\SkuNormalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->string('marca', 120)->nullable()->after('descripcion');
            $table->string('presentacion', 160)->nullable()->after('marca');
            $table->string('codigo_normalizado', 50)->nullable()->after('codigo');
        });

        Schema::table('sku_variantes', function (Blueprint $table) {
            $table->string('sku_normalizado', 50)->nullable()->after('sku');
        });

        Schema::create('sku_catalog_references', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_normalizado', 50)->unique();
            $table->string('codigo', 50);
            $table->string('nombre', 255);
            $table->string('marca', 120)->nullable();
            $table->string('presentacion', 160)->nullable();
            $table->string('categoria_sugerida', 120)->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });

        DB::table('productos')
            ->select(['id', 'codigo'])
            ->orderBy('id')
            ->chunkById(500, function ($productos): void {
                foreach ($productos as $producto) {
                    $normalizado = SkuNormalizer::normalize($producto->codigo);

                    DB::table('productos')
                        ->where('id', $producto->id)
                        ->update(['codigo_normalizado' => $normalizado !== '' ? $normalizado : null]);
                }
            });

        DB::table('sku_variantes')
            ->select(['id', 'sku'])
            ->orderBy('id')
            ->chunkById(500, function ($skus): void {
                foreach ($skus as $sku) {
                    $normalizado = SkuNormalizer::normalize($sku->sku);

                    DB::table('sku_variantes')
                        ->where('id', $sku->id)
                        ->update(['sku_normalizado' => $normalizado !== '' ? $normalizado : null]);
                }
            });

        Schema::table('productos', function (Blueprint $table) {
            $table->dropUnique('productos_codigo_unique');
            $table->index('codigo_normalizado', 'productos_codigo_normalizado_index');
        });

        Schema::table('sku_variantes', function (Blueprint $table) {
            $table->dropUnique('sku_variantes_sku_unique');
            $table->index('sku_normalizado', 'sku_variantes_sku_normalizado_index');
        });

        $hayColisionesProductos = $this->hayColisiones('productos', 'codigo_normalizado');
        if (! $hayColisionesProductos) {
            Schema::table('productos', function (Blueprint $table) {
                $table->unique(['owner_id', 'codigo_normalizado'], 'productos_owner_codigo_normalizado_unique');
            });
        } else {
            Log::warning('Migración SKU: existen códigos normalizados duplicados por empresa; ejecuta productos:reparar-codigos antes de crear el índice único.');
        }

        $hayColisionesSkus = $this->hayColisiones('sku_variantes', 'sku_normalizado');
        if (! $hayColisionesSkus) {
            Schema::table('sku_variantes', function (Blueprint $table) {
                $table->unique(['owner_id', 'sku_normalizado'], 'sku_variantes_owner_sku_normalizado_unique');
            });
        } else {
            Log::warning('Migración SKU: existen SKUs de variante normalizados duplicados por empresa; ejecuta productos:reparar-codigos antes de crear el índice único.');
        }
    }

    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            if ($this->tieneIndice('productos', 'productos_owner_codigo_normalizado_unique')) {
                $table->dropUnique('productos_owner_codigo_normalizado_unique');
            }
            $table->dropIndex('productos_codigo_normalizado_index');
            $table->unique('codigo', 'productos_codigo_unique');
            $table->dropColumn(['marca', 'presentacion', 'codigo_normalizado']);
        });

        Schema::table('sku_variantes', function (Blueprint $table) {
            if ($this->tieneIndice('sku_variantes', 'sku_variantes_owner_sku_normalizado_unique')) {
                $table->dropUnique('sku_variantes_owner_sku_normalizado_unique');
            }
            $table->dropIndex('sku_variantes_sku_normalizado_index');
            $table->unique('sku', 'sku_variantes_sku_unique');
            $table->dropColumn('sku_normalizado');
        });

        Schema::dropIfExists('sku_catalog_references');
    }

    private function tieneIndice(string $tabla, string $indice): bool
    {
        foreach (Schema::getIndexes($tabla) as $meta) {
            if (($meta['name'] ?? null) === $indice) {
                return true;
            }
        }

        return false;
    }

    private function hayColisiones(string $tabla, string $columna): bool
    {
        return DB::table($tabla)
            ->select(['owner_id', $columna])
            ->whereNotNull($columna)
            ->groupBy('owner_id', $columna)
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();
    }
};
