<?php

namespace App\Console\Commands;

use App\Support\SkuNormalizer;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RepararCodigosProductos extends Command
{
    protected $signature = 'productos:reparar-codigos
                            {--apply : Aplica limpieza de espacios/NBSP y corrige owner_id según el usuario creador (no resuelve colisiones automáticamente)}';

    protected $description = 'Diagnostica y repara códigos SKU con espacios/invisibles y owner_id NULL o erróneo en productos y variantes';

    private bool $apply = false;

    /**
     * @var array<int, array{id: int, creator_id: ?int}>
     */
    private array $users = [];

    /**
     * @var array<int, ?int>
     */
    private array $productOwnerPropuesto = [];

    public function handle(): int
    {
        $this->apply = (bool) $this->option('apply');
        $this->users = DB::table('users')
            ->get(['id', 'creator_id'])
            ->mapWithKeys(fn ($user): array => [
                (int) $user->id => [
                    'id' => (int) $user->id,
                    'creator_id' => $user->creator_id !== null ? (int) $user->creator_id : null,
                ],
            ])
            ->all();

        $this->info($this->apply
            ? 'Modo APPLY: se aplicarán reparaciones seguras (las colisiones no se modifican).'
            : 'Modo diagnóstico (dry-run). Usa --apply para aplicar reparaciones seguras.');

        $this->newLine();
        $colisionesProductos = $this->revisarProductos();
        $colisionesVariantes = $this->revisarSkusVariantes();

        if ($this->apply) {
            $this->crearIndicesUnicosSiCorresponde($colisionesProductos, $colisionesVariantes);
        }

        $this->newLine();
        $this->info('Diagnóstico finalizado.');
        if (! $this->apply) {
            $this->line('No se modificaron datos.');
        }

        return self::SUCCESS;
    }

    private function revisarProductos(): int
    {
        $filas = DB::table('productos')
            ->select(['id', 'owner_id', 'user_id', 'codigo', 'deleted_at'])
            ->orderBy('id')
            ->get();

        $this->info('=== Productos ===');
        $this->line('Productos analizados: '.$filas->count());

        $items = [];
        $conLimpiezaCodigo = 0;
        $conOwnerNull = 0;
        $conOwnerMismatch = 0;
        $conOwnerInexistente = 0;

        foreach ($filas as $fila) {
            $codigoOriginal = is_string($fila->codigo) ? $fila->codigo : null;
            $codigoDisplay = SkuNormalizer::display($codigoOriginal);
            $normalizado = SkuNormalizer::normalize($codigoOriginal);
            $ownerOriginal = $fila->owner_id !== null ? (int) $fila->owner_id : null;
            $ownerPropuesto = $ownerOriginal;
            $ownerEsperado = $fila->user_id !== null ? $this->resolverOwnerId((int) $fila->user_id) : null;

            $problemaOwner = null;
            if ($ownerOriginal === null) {
                $problemaOwner = 'owner_id NULL';
                $conOwnerNull++;
            } elseif ($ownerEsperado !== null && $ownerOriginal !== $ownerEsperado) {
                $problemaOwner = 'owner_id no coincide con user_id (esperado '.$ownerEsperado.')';
                $conOwnerMismatch++;
            } elseif (! isset($this->users[$ownerOriginal])) {
                $problemaOwner = 'owner_id inexistente en users';
                $conOwnerInexistente++;
            }

            if ($this->apply && $problemaOwner !== null && $ownerEsperado !== null) {
                $ownerPropuesto = $ownerEsperado;
            }

            $codigoPropuesto = $codigoOriginal;
            if ($codigoDisplay !== $codigoOriginal) {
                $conLimpiezaCodigo++;
                if ($this->apply && $codigoDisplay !== null) {
                    $codigoPropuesto = $codigoDisplay;
                }
            }

            $items[] = [
                'id' => (int) $fila->id,
                'owner_original' => $ownerOriginal,
                'owner_propuesto' => $ownerPropuesto,
                'user_id' => $fila->user_id !== null ? (int) $fila->user_id : null,
                'codigo_original' => $codigoOriginal,
                'codigo_propuesto' => $codigoPropuesto,
                'normalizado' => $normalizado,
                'problema_owner' => $problemaOwner,
                'limpieza_codigo' => $codigoDisplay !== $codigoOriginal,
                'trashed' => $fila->deleted_at !== null,
            ];
        }

        $grupos = [];
        foreach ($items as $indice => $item) {
            if ($item['normalizado'] === '') {
                continue;
            }
            $clave = ($item['owner_propuesto'] ?? 'NULL').'|'.$item['normalizado'];
            $grupos[$clave][] = $indice;
        }

        $colisiones = [];
        foreach ($grupos as $clave => $indices) {
            if (count($indices) > 1) {
                $colisiones[$clave] = $indices;
                foreach ($indices as $indice) {
                    $items[$indice]['colision'] = $clave;
                }
            }
        }

        $this->line('Códigos con espacios/caracteres invisibles: '.$conLimpiezaCodigo);
        $this->line('owner_id NULL: '.$conOwnerNull);
        $this->line('owner_id que no coincide con user_id: '.$conOwnerMismatch);
        $this->line('owner_id inexistente: '.$conOwnerInexistente);
        $this->line('Grupos con colisión normalizada por empresa: '.count($colisiones).' ('.array_sum(array_map('count', $colisiones)).' filas)');

        $mostradas = 0;
        foreach ($items as $item) {
            if (! $item['limpieza_codigo'] && $item['problema_owner'] === null && ! isset($item['colision'])) {
                continue;
            }

            if ($mostradas >= 200) {
                $this->warn('... salida truncada; hay más casos.');
                break;
            }

            $partes = ['producto #'.$item['id']];
            if ($item['trashed']) {
                $partes[] = '[eliminado]';
            }
            if ($item['user_id'] !== null) {
                $partes[] = 'user_id='.$item['user_id'];
            }
            $partes[] = 'owner_id='.($item['owner_original'] ?? 'NULL');

            if ($item['limpieza_codigo']) {
                $partes[] = 'codigo='.(json_encode($item['codigo_original']) ?: '""').' -> '.(json_encode($item['codigo_propuesto']) ?: 'null');
                $partes[] = 'normalizado='.$item['normalizado'];
            }
            if ($item['problema_owner'] !== null) {
                $partes[] = $item['problema_owner'];
            }
            if (isset($item['colision'])) {
                $otros = collect($colisiones[$item['colision']])
                    ->map(fn (int $i): int => $items[$i]['id'])
                    ->implode(',');
                $partes[] = 'COLISION con productos #'.$otros;
            }

            $this->line('  '.implode(' | ', $partes));
            $mostradas++;
        }

        $actualizados = 0;
        $errores = 0;
        foreach ($items as $item) {
            $this->productOwnerPropuesto[$item['id']] = $item['owner_propuesto'];

            if (! $this->apply || isset($item['colision'])) {
                continue;
            }

            $cambios = [];
            if ($item['codigo_propuesto'] !== $item['codigo_original']) {
                $cambios['codigo'] = $item['codigo_propuesto'];
            }
            if ($item['owner_propuesto'] !== $item['owner_original']) {
                $cambios['owner_id'] = $item['owner_propuesto'];
            }
            if (Schema::hasColumn('productos', 'codigo_normalizado')) {
                $cambios['codigo_normalizado'] = $item['normalizado'] !== '' ? $item['normalizado'] : null;
            }

            if ($cambios === []) {
                continue;
            }

            try {
                DB::table('productos')->where('id', $item['id'])->update($cambios);
            } catch (QueryException $exception) {
                $errores++;
                $this->error('  No se pudo actualizar producto #'.$item['id'].': '.$exception->getMessage());

                continue;
            }

            if (isset($cambios['codigo']) || isset($cambios['owner_id'])) {
                $actualizados++;
            }
        }

        if ($this->apply) {
            $this->info('Productos actualizados: '.$actualizados.($errores > 0 ? ' (errores: '.$errores.')' : ''));
        }

        $this->newLine();

        return count($colisiones);
    }

    private function revisarSkusVariantes(): int
    {
        if (! Schema::hasTable('sku_variantes')) {
            return 0;
        }

        $filas = DB::table('sku_variantes')
            ->select(['id', 'owner_id', 'producto_id', 'sku'])
            ->orderBy('id')
            ->get();

        $this->info('=== Variantes SKU ===');
        $this->line('Variantes analizadas: '.$filas->count());

        $items = [];
        $conLimpiezaSku = 0;
        $conOwnerMismatch = 0;

        foreach ($filas as $fila) {
            $skuOriginal = is_string($fila->sku) ? $fila->sku : null;
            $skuDisplay = SkuNormalizer::display($skuOriginal);
            $normalizado = SkuNormalizer::normalize($skuOriginal);
            $ownerOriginal = $fila->owner_id !== null ? (int) $fila->owner_id : null;
            $ownerProducto = $this->productOwnerPropuesto[(int) $fila->producto_id] ?? null;

            if ($ownerProducto === null) {
                $ownerProducto = DB::table('productos')->where('id', $fila->producto_id)->value('owner_id');
                $ownerProducto = $ownerProducto !== null ? (int) $ownerProducto : null;
            }

            $ownerPropuesto = $ownerOriginal;
            $problemaOwner = null;
            if ($ownerOriginal === null) {
                $problemaOwner = 'owner_id NULL';
            } elseif ($ownerProducto !== null && $ownerOriginal !== $ownerProducto) {
                $problemaOwner = 'owner_id distinto al producto (esperado '.$ownerProducto.')';
                $conOwnerMismatch++;
            } elseif (! isset($this->users[$ownerOriginal])) {
                $problemaOwner = 'owner_id inexistente en users';
            }

            if ($this->apply && $problemaOwner !== null && $ownerProducto !== null) {
                $ownerPropuesto = $ownerProducto;
            }

            $skuPropuesto = $skuOriginal;
            if ($skuDisplay !== $skuOriginal) {
                $conLimpiezaSku++;
                if ($this->apply && $skuDisplay !== null) {
                    $skuPropuesto = $skuDisplay;
                }
            }

            $items[] = [
                'id' => (int) $fila->id,
                'producto_id' => (int) $fila->producto_id,
                'owner_original' => $ownerOriginal,
                'owner_propuesto' => $ownerPropuesto,
                'sku_original' => $skuOriginal,
                'sku_propuesto' => $skuPropuesto,
                'normalizado' => $normalizado,
                'problema_owner' => $problemaOwner,
                'limpieza_sku' => $skuDisplay !== $skuOriginal,
            ];
        }

        $grupos = [];
        foreach ($items as $indice => $item) {
            if ($item['normalizado'] === '') {
                continue;
            }
            $clave = ($item['owner_propuesto'] ?? 'NULL').'|'.$item['normalizado'];
            $grupos[$clave][] = $indice;
        }

        $colisiones = [];
        foreach ($grupos as $clave => $indices) {
            if (count($indices) > 1) {
                $colisiones[$clave] = $indices;
                foreach ($indices as $indice) {
                    $items[$indice]['colision'] = $clave;
                }
            }
        }

        $this->line('SKUs con espacios/caracteres invisibles: '.$conLimpiezaSku);
        $this->line('owner_id distinto al producto: '.$conOwnerMismatch);
        $this->line('Grupos con colisión normalizada por empresa: '.count($colisiones).' ('.array_sum(array_map('count', $colisiones)).' filas)');

        $mostradas = 0;
        foreach ($items as $item) {
            if (! $item['limpieza_sku'] && $item['problema_owner'] === null && ! isset($item['colision'])) {
                continue;
            }

            if ($mostradas >= 200) {
                $this->warn('... salida truncada; hay más casos.');
                break;
            }

            $partes = [
                'sku_variante #'.$item['id'],
                'producto_id='.$item['producto_id'],
                'owner_id='.($item['owner_original'] ?? 'NULL'),
            ];
            if ($item['limpieza_sku']) {
                $partes[] = 'sku='.(json_encode($item['sku_original']) ?: '""').' -> '.(json_encode($item['sku_propuesto']) ?: 'null');
                $partes[] = 'normalizado='.$item['normalizado'];
            }
            if ($item['problema_owner'] !== null) {
                $partes[] = $item['problema_owner'];
            }
            if (isset($item['colision'])) {
                $otros = collect($colisiones[$item['colision']])
                    ->map(fn (int $i): int => $items[$i]['id'])
                    ->implode(',');
                $partes[] = 'COLISION con variantes #'.$otros;
            }

            $this->line('  '.implode(' | ', $partes));
            $mostradas++;
        }

        $actualizados = 0;
        $errores = 0;
        foreach ($items as $item) {
            if (! $this->apply || isset($item['colision'])) {
                continue;
            }

            $cambios = [];
            if ($item['sku_propuesto'] !== $item['sku_original']) {
                $cambios['sku'] = $item['sku_propuesto'];
            }
            if ($item['owner_propuesto'] !== $item['owner_original']) {
                $cambios['owner_id'] = $item['owner_propuesto'];
            }
            if (Schema::hasColumn('sku_variantes', 'sku_normalizado')) {
                $cambios['sku_normalizado'] = $item['normalizado'] !== '' ? $item['normalizado'] : null;
            }

            if ($cambios === []) {
                continue;
            }

            try {
                DB::table('sku_variantes')->where('id', $item['id'])->update($cambios);
            } catch (QueryException $exception) {
                $errores++;
                $this->error('  No se pudo actualizar sku_variante #'.$item['id'].': '.$exception->getMessage());

                continue;
            }

            if (isset($cambios['sku']) || isset($cambios['owner_id'])) {
                $actualizados++;
            }
        }

        if ($this->apply) {
            $this->info('Variantes actualizadas: '.$actualizados.($errores > 0 ? ' (errores: '.$errores.')' : ''));
        }

        $this->newLine();

        return count($colisiones);
    }

    private function crearIndicesUnicosSiCorresponde(int $colisionesProductos, int $colisionesVariantes): void
    {
        if (! Schema::hasColumn('productos', 'codigo_normalizado')) {
            $this->warn('Columnas normalizadas no existen todavía; ejecuta las migraciones para crear los índices únicos.');

            return;
        }

        if ($colisionesProductos === 0 && ! $this->tieneIndice('productos', 'productos_owner_codigo_normalizado_unique')) {
            try {
                Schema::table('productos', function ($table): void {
                    $table->unique(['owner_id', 'codigo_normalizado'], 'productos_owner_codigo_normalizado_unique');
                });
                $this->info('Índice único productos_owner_codigo_normalizado_unique creado.');
            } catch (QueryException $exception) {
                $this->warn('No se pudo crear el índice único de productos: '.$exception->getMessage());
            }
        } elseif ($colisionesProductos > 0) {
            $this->warn('Quedan colisiones en productos; NO se creó el índice único. Resuélvelas manualmente.');
        }

        if ($colisionesVariantes === 0 && ! $this->tieneIndice('sku_variantes', 'sku_variantes_owner_sku_normalizado_unique')) {
            try {
                Schema::table('sku_variantes', function ($table): void {
                    $table->unique(['owner_id', 'sku_normalizado'], 'sku_variantes_owner_sku_normalizado_unique');
                });
                $this->info('Índice único sku_variantes_owner_sku_normalizado_unique creado.');
            } catch (QueryException $exception) {
                $this->warn('No se pudo crear el índice único de variantes: '.$exception->getMessage());
            }
        } elseif ($colisionesVariantes > 0) {
            $this->warn('Quedan colisiones en variantes; NO se creó el índice único. Resuélvelas manualmente.');
        }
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

    private function resolverOwnerId(int $userId): ?int
    {
        $actual = $this->users[$userId] ?? null;

        if ($actual === null) {
            return null;
        }

        $visitados = [];
        $siguiente = $actual['creator_id'];
        $ultimo = $actual['id'];

        while ($siguiente !== null) {
            if (isset($visitados[$siguiente])) {
                return $ultimo;
            }
            $visitados[$siguiente] = true;

            $fila = $this->users[$siguiente] ?? null;
            if ($fila === null) {
                return $siguiente;
            }

            $ultimo = $fila['id'];
            $siguiente = $fila['creator_id'];
        }

        return $ultimo;
    }
}
