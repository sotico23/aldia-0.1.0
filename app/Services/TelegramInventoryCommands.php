<?php

namespace App\Services;

use App\Helpers\SearchHelper;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Inventario;
use App\Models\InventoryMovement;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\User;
use App\Scopes\OwnerScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TelegramInventoryCommands
{
    private const RESOURCES = [
        'producto' => [Producto::class, 'comercial.productos', 'productos'],
        'categoria' => [Categoria::class, 'comercial.categorias', 'categorias'],
        'almacen' => [Almacen::class, 'inventario.almacenes', 'almacenes'],
    ];

    private const FIELDS = [
        'producto' => ['CODIGO', 'NOMBRE', 'PRECIO', 'CATEGORIAID'],
        'categoria' => ['NOMBRE', 'DESCRIPCION'],
        'almacen' => ['NOMBRE', 'DIRECCION'],
    ];

    private const HELP = <<<'MENU'
📦 RedCliente — Inventario
/stock texto | /precio texto
/productos | /categorias | /almacenes
/producto crear CODIGO | NOMBRE | PRECIO | CATEGORIAID
/producto ver ID
/producto editar ID | CODIGO | NOMBRE | PRECIO | CATEGORIAID
/producto eliminar ID
/categoria crear NOMBRE | DESCRIPCION
/categoria ver ID
/categoria editar ID | NOMBRE | DESCRIPCION
/categoria eliminar ID
/almacen crear NOMBRE | DIRECCION
/almacen ver ID
/almacen editar ID | NOMBRE | DIRECCION
/almacen eliminar ID
/ajustarstock PRODUCTOID | ALMACENID | CANTIDAD
/ayuda | /help | /start
MENU;

    public static function menu(): string
    {
        return self::HELP;
    }

    public static function command(string $message): string
    {
        return Str::lower((string) preg_replace('/@[^\s]+$/', '', Str::before(trim($message), ' ')));
    }

    public function run(array $event, User $actor): string
    {
        $message = trim($event['query']);
        $command = ltrim(self::command($message), '/');
        $body = trim(Str::after($message, ' '));
        if (! str_contains($message, ' ')) {
            $body = '';
        }

        if (in_array($command, ['stock', 'precio'], true)) {
            return $this->lookup($actor, $command, $body);
        }
        if (in_array($command, ['ajustarstock', 'ajustar_stock'], true)) {
            return $this->write($event, fn (): string => $this->adjust($actor, $body));
        }

        foreach (self::RESOURCES as $singular => [, $permission, $plural]) {
            if ($command === $plural) {
                Gate::forUser($actor)->authorize($permission.'.viewAny');

                return $this->listing($actor, $singular);
            }
            if ($command === $singular) {
                return $this->resource($actor, $event, $singular, $permission, $body);
            }
        }

        return self::menu();
    }

    private function lookup(User $actor, string $command, string $body): string
    {
        Gate::forUser($actor)->authorize('comercial.productos.viewAny');
        if ($body === '' || mb_strlen($body) > 200) {
            return "Uso: /{$command} texto. Escribe el nombre o código del producto.";
        }

        $base = $this->query($actor, Producto::class)->where('activo', true);
        $literal = Str::lower($body);
        $products = (clone $base)->where(fn (Builder $query) => $query
            ->whereRaw('LOWER(codigo) = ?', [$literal])
            ->orWhereRaw('LOWER(nombre) = ?', [$literal]))->limit(6)->get();
        if ($products->isEmpty()) {
            $products = $base->where('nombre', 'like', '%'.SearchHelper::escapeLike($body).'%')->limit(6)->get();
        }
        if ($products->isEmpty()) {
            return 'No encontré ese producto en tu tienda.';
        }
        if ($products->count() !== 1) {
            return "Hay varias coincidencias. Vuelve a consultar con el código exacto.\n".$products
                ->map(fn (Producto $product): string => $this->describe($product))->implode("\n");
        }

        $product = $products->first();
        $inventories = $this->query($actor, Inventario::class)
            ->where('producto_id', $product->id)
            ->whereIn('almacen_id', $this->query($actor, Almacen::class)->select('id'))
            ->with(['almacen' => fn ($query) => $query->where('owner_id', $actor->getOwnerId())])->get();
        $total = $this->decimal((float) $inventories->sum('cantidad'));
        $detail = $inventories->take(20)->map(fn (Inventario $inventory): string => "{$inventory->almacen?->nombre} | ".$this->decimal((float) $inventory->cantidad))->implode("\n");
        $heading = $command === 'stock'
            ? "Stock de {$product->nombre}: {$total} unidades"
            : "Precio de {$product->nombre}: ".$this->decimal((float) $product->precio_venta);

        return $heading."\n".($detail === '' ? 'Sin existencias en almacenes accesibles.' : $detail);
    }

    private function resource(User $actor, array $event, string $entity, string $permission, string $body): string
    {
        [$model] = self::RESOURCES[$entity];
        $verb = Str::lower(Str::before($body, ' '));
        $suffix = ['crear' => 'create', 'ver' => 'viewAny', 'editar' => 'edit', 'eliminar' => 'delete'][$verb] ?? null;
        if ($suffix === null) {
            return self::menu();
        }

        Gate::forUser($actor)->authorize("{$permission}.{$suffix}");
        $fields = match ($verb) {
            'crear' => self::FIELDS[$entity],
            'editar' => ['ID', ...self::FIELDS[$entity]],
            default => ['ID'],
        };
        $params = str_contains($body, ' ') ? array_map('trim', explode('|', Str::after($body, ' '))) : [];
        if (count($params) !== count($fields) || in_array('', $params, true)
            || ($verb !== 'crear' && ! $this->validId($params[0]))) {
            return "Uso: /{$entity} {$verb} ".implode(' | ', $fields);
        }

        $id = $verb === 'crear' ? null : (int) array_shift($params);
        if ($verb === 'ver') {
            $record = $this->resourceQuery($actor, $entity)->find($id);

            return $record ? $this->describe($record) : 'El ID no existe o no pertenece a tu tienda.';
        }

        return $this->write($event, function () use ($actor, $entity, $model, $verb, $id, $params): string {
            $record = $id === null ? null : $this->resourceQuery($actor, $entity)->lockForUpdate()->find($id);
            if ($id !== null && ! $record) {
                return 'El ID no existe o no pertenece a tu tienda.';
            }

            if ($verb === 'eliminar') {
                if ($this->inUse($actor, $record)) {
                    return 'El registro está en uso. Retira las referencias o las existencias antes de eliminarlo.';
                }
                $record->delete();

                return "Eliminado {$entity} #{$id}.";
            }

            $values = $this->values($actor, $entity, $params, $id);
            if ($record) {
                $record->update($values);
            } else {
                $record = $this->query($actor, $model)->create([
                    ...$values,
                    ...$this->defaults($actor, $entity),
                    'owner_id' => $actor->getOwnerId(),
                    'user_id' => $actor->id,
                ]);
            }

            return ($id === null ? 'Creado: ' : 'Actualizado: ').$this->describe($record);
        });
    }

    private function values(User $actor, string $entity, array $params, ?int $id): array
    {
        if ($entity === 'producto') {
            [$code, $name, $price, $category] = $params;
            $categoryId = $category === '0' ? null : $category;

            return Validator::make([
                'codigo' => $code, 'nombre' => $name, 'precio_venta' => $price, 'categoria_id' => $categoryId,
            ], [
                'codigo' => ['required', 'string', 'max:50', Rule::unique('productos', 'codigo')->ignore($id)],
                'nombre' => ['required', 'string', 'max:255'],
                'precio_venta' => ['required', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
                'categoria_id' => ['nullable', 'integer', 'min:1', Rule::exists('categorias', 'id')
                    ->where('owner_id', $actor->getOwnerId())->where('tipo', 'producto')],
            ], [
                'codigo.unique' => 'El código no está disponible.',
                'categoria_id.exists' => 'La categoría no existe o no pertenece a tu tienda.',
                'precio_venta.regex' => 'Usa un precio válido, sin separadores de miles y con punto para decimales.',
            ])->validate();
        }

        [$name, $detail] = $params;
        $column = $entity === 'categoria' ? 'descripcion' : 'direccion';

        return Validator::make(['nombre' => $name, $column => $detail], [
            'nombre' => ['required', 'string', 'max:255', 'not_regex:/<[^>]*>/'],
            $column => ['required', 'string', 'max:500'],
        ])->validate();
    }

    private function defaults(User $actor, string $entity): array
    {
        return match ($entity) {
            'producto' => [
                'activo' => true,
                'precio_compra' => 0,
                'stock_minimo' => 0,
                'unidad_medida' => 'unidad',
                'peso_base' => 0,
                'contenido_por_unidad' => 0,
            ],
            'categoria' => ['tipo' => 'producto', 'activo' => true, 'public_profile_id' => PublicProfile::where('user_id', $actor->getOwnerId())->value('id')],
            'almacen' => ['tipo' => 'principal', 'activo' => true, 'codigo' => 'TG-'.Str::upper(Str::random(16))],
        };
    }

    private function adjust(User $actor, string $body): string
    {
        Gate::forUser($actor)->authorize('inventario.inventarios.edit');
        $params = array_map('trim', explode('|', $body));
        if (count($params) !== 3 || ! $this->validId($params[0]) || ! $this->validId($params[1])
            || ! preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $params[2])) {
            return 'Uso: /ajustarstock PRODUCTOID | ALMACENID | CANTIDAD. Indica el saldo final, desde cero.';
        }

        [$productId, $warehouseId, $quantity] = $params;
        $product = $this->query($actor, Producto::class)->where('is_service', false)->lockForUpdate()->find($productId);
        $warehouse = $this->query($actor, Almacen::class)->lockForUpdate()->find($warehouseId);
        if (! $product || ! $warehouse) {
            return 'El producto o almacén no existe o no pertenece a tu tienda.';
        }

        $keys = ['owner_id' => $actor->getOwnerId(), 'producto_id' => $product->id, 'almacen_id' => $warehouse->id];
        $inventory = Inventario::where($keys)->lockForUpdate()->first();
        if (! $inventory) {
            Gate::forUser($actor)->authorize('inventario.inventarios.create');
            $inventory = new Inventario([...$keys, 'cantidad_minima' => $product->stock_minimo]);
        }
        $difference = round((float) $quantity - (float) $inventory->cantidad, 3);
        $inventory->cantidad = $quantity;
        $inventory->save();
        if ($difference !== 0.0) {
            InventoryMovement::create([
                'owner_id' => $actor->getOwnerId(),
                'user_id' => $actor->id,
                'product_id' => $product->id,
                'source_warehouse_id' => $difference < 0 ? $warehouse->id : null,
                'destination_warehouse_id' => $difference > 0 ? $warehouse->id : null,
                'quantity' => abs($difference),
                'type' => $difference > 0 ? 'INGRESO' : 'EGRESO',
                'description' => 'Ajuste de saldo desde Telegram',
            ]);
        }

        return "Stock fijado: {$product->nombre} | {$warehouse->nombre} | ".$this->decimal((float) $inventory->cantidad);
    }

    private function inUse(User $actor, Model $record): bool
    {
        $owner = $actor->getOwnerId();

        return match (true) {
            $record instanceof Categoria => Producto::where('owner_id', $owner)->where('categoria_id', $record->id)->exists(),
            $record instanceof Producto => Inventario::where('owner_id', $owner)->where('producto_id', $record->id)->where('cantidad', '!=', 0)->exists(),
            $record instanceof Almacen => Inventario::where('owner_id', $owner)->where('almacen_id', $record->id)->where('cantidad', '!=', 0)->exists()
                || InventoryMovement::where('owner_id', $owner)->where(fn (Builder $query) => $query
                    ->where('source_warehouse_id', $record->id)->orWhere('destination_warehouse_id', $record->id))->exists(),
            default => true,
        };
    }

    private function listing(User $actor, string $entity): string
    {
        $records = $this->resourceQuery($actor, $entity)->orderByDesc('id')->limit(16)->get();
        if ($records->isEmpty()) {
            return 'No hay registros disponibles en tu tienda.';
        }

        return $records->take(15)->map(fn (Model $record): string => $this->describe($record))->implode("\n")
            .($records->count() > 15 ? "\nSe muestran los 15 registros más recientes." : '');
    }

    private function describe(Model $record): string
    {
        $prefix = "#{$record->id} | ";

        return $prefix.match (true) {
            $record instanceof Producto => "{$record->codigo} | {$record->nombre} | ".$this->decimal((float) $record->precio_venta).' | Categoría #'.($record->categoria_id ?: '0'),
            $record instanceof Categoria => "{$record->nombre} | ".Str::limit((string) $record->descripcion, 100),
            default => "{$record->nombre} | ".Str::limit((string) $record->direccion, 100),
        };
    }

    private function resourceQuery(User $actor, string $entity): Builder
    {
        $query = $this->query($actor, self::RESOURCES[$entity][0]);

        return $entity === 'categoria' ? $query->where('tipo', 'producto') : $query;
    }

    private function query(User $actor, string $model): Builder
    {
        $query = $model::withoutGlobalScope(OwnerScope::class)->where('owner_id', $actor->getOwnerId());
        if ($model === Almacen::class && $actor->highestRoleLevel() === 3) {
            $query->whereKey($actor->currentWarehouseId() ?? 0);
        }

        return $query;
    }

    private function write(array $event, callable $operation): string
    {
        $key = "telegram-inventory:{$event['store_id']}:{$event['user_id']}:{$event['id']}";

        return Cache::lock($key.':lock', 30)->get(fn (): string => Cache::remember(
            $key,
            now()->addMinutes(10),
            fn (): string => DB::transaction($operation, 3),
        )) ?: 'Este comando ya se está procesando.';
    }

    private function validId(string $value): bool
    {
        return ctype_digit($value) && strlen($value) <= 18 && (int) $value > 0;
    }

    private function decimal(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }
}
