<?php

namespace App\Services\Api\Bot;

use App\Exceptions\StockInsufficientException;
use App\Models\Almacen;
use App\Models\Cliente;
use App\Models\DetalleVenta;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\Venta;
use App\Services\Inventory\SalesInventoryService;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VentaBotService
{
    private const MAX_LIMIT = 100;

    public function __construct(private readonly SalesInventoryService $inventory) {}

    public function paginate(int $ownerId, array $filters): array
    {
        $limit = min(max((int) ($filters['limit'] ?? 50), 1), self::MAX_LIMIT);
        $offset = max((int) ($filters['offset'] ?? 0), 0);

        $query = Venta::where('owner_id', $ownerId)->with('cliente');

        if (! empty($filters['search'])) {
            $term = '%'.$filters['search'].'%';
            $query->where(fn ($q) => $q
                ->where('numero', 'like', $term)
                ->orWhereHas('cliente', fn ($c) => $c->where('nombre', 'like', $term)));
        }

        if (! empty($filters['estado'])) {
            $query->where('estado', $filters['estado']);
        }

        if (! empty($filters['fecha_desde'])) {
            $query->whereDate('fecha', '>=', $filters['fecha_desde']);
        }

        if (! empty($filters['fecha_hasta'])) {
            $query->whereDate('fecha', '<=', $filters['fecha_hasta']);
        }

        if (! empty($filters['cliente_id'])) {
            $query->where('cliente_id', (int) $filters['cliente_id']);
        }

        $total = (clone $query)->count();

        $items = $query->orderByDesc('fecha')
            ->orderByDesc('id')
            ->limit($limit)
            ->offset($offset)
            ->get();

        return [
            'items' => $items,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ];
    }

    public function find(int $ownerId, int $id): ?Venta
    {
        return Venta::with('cliente', 'detalleVentas.producto')
            ->where('owner_id', $ownerId)
            ->find($id);
    }

    public function create(int $ownerId, int $actingUserId, array $data): Venta
    {
        return DB::transaction(function () use ($ownerId, $actingUserId, $data): Venta {
            $detalles = $data['detalles'] ?? [];

            $subtotal = collect($detalles)->sum(fn (array $d): float => (float) $d['cantidad'] * (float) $d['precio_unitario']);
            $iva = round($subtotal * (float) (config('taxes.iva_rate') ?? 0.19), 2);
            $total = round($subtotal + $iva, 2);

            $venta = Venta::create([
                'owner_id' => $ownerId,
                'user_id' => $actingUserId,
                'cliente_id' => $data['cliente_id'] ?? null,
                'fecha' => $data['fecha'] ?? now()->toDateString(),
                'subtotal' => $subtotal,
                'iva' => $iva,
                'total' => $total,
                'metodo_pago' => $data['metodo_pago'] ?? 'efectivo',
                'tipo_documento' => $data['tipo_documento'] ?? 'boleta',
                'es_pos' => $data['es_pos'] ?? false,
                'estado' => $data['estado'] ?? 'pendiente',
                'notas' => $data['notas'] ?? null,
                'currency' => $data['currency'] ?? 'CLP',
                'numero' => $data['numero'] ?? $this->generateNumero(),
            ]);

            foreach ($detalles as $detalle) {
                DetalleVenta::create([
                    'venta_id' => $venta->id,
                    'owner_id' => $ownerId,
                    'producto_id' => $detalle['producto_id'],
                    'cantidad' => $detalle['cantidad'],
                    'precio_unitario' => $detalle['precio_unitario'],
                    'subtotal' => (float) $detalle['cantidad'] * (float) $detalle['precio_unitario'],
                ]);

                $this->decrementarStock($ownerId, (int) $detalle['producto_id'], (float) $detalle['cantidad']);
            }

            return $venta->load('cliente', 'detalleVentas.producto');
        });
    }

    /**
     * Registra una venta rápida a partir de texto en lenguaje natural.
     *
     * Los totales, precios y cantidades SIEMPRE se calculan/validan en el
     * servidor. La única entrada de negocio es el nombre del cliente y la
     * lista de productos solicitados.
     *
     * @param  array{cliente_texto?: string|null, items: array<int, array{producto: string, cantidad: float|int|string}>}  $data
     * @return array<string, mixed>
     */
    public function crearVentaRapida(int $ownerId, int $actingUserId, array $data): array
    {
        $clienteTexto = trim((string) ($data['cliente_texto'] ?? ''));
        $cliente = null;

        if ($clienteTexto !== '') {
            $cliente = $this->resolverCliente($ownerId, $clienteTexto);

            if ($cliente instanceof Collection) {
                return [
                    'status' => 'clarification',
                    'tipo' => 'cliente',
                    'message' => $cliente->isEmpty()
                        ? "No encontré un cliente que coincida con \"{$clienteTexto}\"."
                        : "Encontré varios clientes para \"{$clienteTexto}\". ¿Cuál corresponde?",
                    'cliente_texto' => $clienteTexto,
                    'candidatos' => $cliente->map(fn (Cliente $candidato): array => [
                        'id' => $candidato->id,
                        'nombre' => $candidato->nombre,
                    ])->values()->all(),
                ];
            }
        }

        $items = $this->resolverItems($ownerId, $data['items']);

        if (isset($items['status'])) {
            return $items;
        }

        return DB::transaction(function () use ($ownerId, $actingUserId, $cliente, $items): array {
            $lineas = [];
            $subtotalProductos = 0.0;

            foreach ($items as $item) {
                /** @var Producto $producto */
                $producto = $item['producto'];
                $cantidad = (float) $item['cantidad'];
                $precioUnitario = (float) $producto->precio_venta;
                $importe = round($cantidad * $precioUnitario, 2);
                $subtotalProductos += $importe;

                $lineas[] = [
                    'producto' => $producto,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precioUnitario,
                    'subtotal' => $importe,
                    'asignaciones' => $this->descontarStock($ownerId, $producto, $cantidad),
                ];
            }

            // Los envases retornables se cobran igual que en la venta web.
            // SalesInventoryService crea el DetalleVenta del envase y mueve su
            // inventario; aquí solo se suma su precio al total del servidor.
            $envases = [];
            $subtotalEnvases = 0.0;

            foreach ($lineas as $linea) {
                $producto = $linea['producto'];

                if (! $producto->envase_retornable
                    || ! $producto->envase_producto_id
                    || (int) $producto->envase_producto_id === (int) $producto->id) {
                    continue;
                }

                $envase = Producto::withoutGlobalScopes()->find($producto->envase_producto_id);

                if (! $envase || (float) $envase->precio_venta <= 0) {
                    continue;
                }

                $importe = round($linea['cantidad'] * (float) $envase->precio_venta, 2);
                $subtotalEnvases += $importe;
                $envases[] = [
                    'producto_id' => $envase->id,
                    'producto' => $envase->nombre,
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => (float) $envase->precio_venta,
                    'subtotal' => $importe,
                ];
            }

            $subtotal = round($subtotalProductos + $subtotalEnvases, 2);
            $iva = round($subtotal * (float) (config('taxes.iva_rate') ?? 0.19), 2);
            $total = round($subtotal + $iva, 2);

            $venta = Venta::create([
                'owner_id' => $ownerId,
                'user_id' => $actingUserId,
                'cliente_id' => $cliente?->id,
                'fecha' => now()->toDateString(),
                'subtotal' => $subtotal,
                'iva' => $iva,
                'total' => $total,
                'metodo_pago' => 'efectivo',
                'tipo_documento' => 'boleta',
                'es_pos' => false,
                'estado' => 'pagada',
                'notas' => 'Venta rápida registrada desde Telegram.',
                'currency' => 'CLP',
                'numero' => $this->generateNumero(),
            ]);

            $itemsDescontados = [];

            foreach ($lineas as $linea) {
                $detalle = new DetalleVenta([
                    'venta_id' => $venta->id,
                    'producto_id' => $linea['producto']->id,
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio_unitario'],
                    'subtotal' => $linea['subtotal'],
                    'cantidad_retornada' => 0,
                ]);
                $detalle->owner_id = $ownerId;
                $detalle->setRelation('producto', $linea['producto']);
                $detalle->save();

                $itemsDescontados[] = [
                    'producto_id' => $linea['producto']->id,
                    'producto' => $linea['producto']->nombre,
                    'codigo' => $linea['producto']->codigo,
                    'cantidad' => $linea['cantidad'],
                    'precio_unitario' => $linea['precio_unitario'],
                    'subtotal' => $linea['subtotal'],
                ];
            }

            $almacenIds = collect($lineas)
                ->flatMap(fn (array $linea): array => collect($linea['asignaciones'])->pluck('almacen_id')->all())
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($almacenIds === []) {
                $almacenPrincipal = Almacen::where('owner_id', $ownerId)->orderBy('id')->value('id');

                if ($almacenPrincipal) {
                    $almacenIds = [(int) $almacenPrincipal];
                }
            }

            // El stock principal ya se descontó arriba con lockForUpdate; el
            // servicio existente se usa para entregar/retornar envases y dejar
            // sus movimientos y DetalleVenta asociados.
            $this->inventory->processSaleInventory(
                venta: $venta,
                items: collect($lineas)->map(fn (array $linea): array => [
                    'producto_id' => $linea['producto']->id,
                    'cantidad' => $linea['cantidad'],
                    'cantidad_retornada' => 0,
                    'almacen_id' => $linea['asignaciones'][0]['almacen_id'] ?? null,
                ])->values()->all(),
                ownerId: $ownerId,
                userId: $actingUserId,
                almacenIds: $almacenIds,
                decrementMainStock: false,
            );

            $clienteNombre = $cliente?->nombre ?? 'Cliente genérico';

            return [
                'status' => 'ok',
                'message' => "Venta {$venta->numero} registrada para {$clienteNombre}.",
                'venta_id' => $venta->id,
                'numero' => $venta->numero,
                'cliente_id' => $cliente?->id,
                'cliente' => $clienteNombre,
                'items_descontados' => $itemsDescontados,
                'envases' => $envases,
                'subtotal' => $subtotal,
                'iva' => $iva,
                'total' => $this->formatearMonto($total),
                'total_numerico' => $total,
                'moneda' => 'CLP',
            ];
        });
    }

    public function update(Venta $venta, array $data): Venta
    {
        $venta->update(Arr::only($data, ['estado', 'notas', 'metodo_pago', 'fecha', 'tipo_documento']));

        return $venta->load('cliente', 'detalleVentas.producto');
    }

    public function cancel(Venta $venta): Venta
    {
        $venta->update(['estado' => 'cancelada']);

        return $venta->fresh();
    }

    /**
     * Resuelve un cliente por nombre exacto, LIKE o coincidencia tolerante a
     * acentos. Devuelve una Collection cuando hay cero o varias opciones para
     * que el bot pregunte antes de registrar la venta.
     */
    private function resolverCliente(int $ownerId, string $texto): Cliente|Collection
    {
        $base = Cliente::withoutGlobalScopes()->where('owner_id', $ownerId);

        $exactos = (clone $base)
            ->whereRaw('LOWER(nombre) = ?', [Str::lower($texto)])
            ->limit(10)
            ->get();

        if ($exactos->count() === 1) {
            return $exactos->first();
        }

        if ($exactos->count() > 1) {
            return $exactos;
        }

        $coincidencias = (clone $base)
            ->where('nombre', 'like', '%'.$texto.'%')
            ->orderBy('nombre')
            ->limit(10)
            ->get();

        if ($coincidencias->count() === 1) {
            return $coincidencias->first();
        }

        if ($coincidencias->count() > 1) {
            return $coincidencias;
        }

        $normalizado = $this->normalizarTexto($texto);

        if ($normalizado === '') {
            return collect();
        }

        $candidatos = (clone $base)
            ->orderBy('nombre')
            ->limit(1000)
            ->get()
            ->filter(fn (Cliente $cliente): bool => str_contains($this->normalizarTexto($cliente->nombre), $normalizado))
            ->values();

        return $candidatos->count() === 1 ? $candidatos->first() : $candidatos->take(10);
    }

    /**
     * @param  array<int, array{producto: string, cantidad: float|int|string}>  $items
     * @return array<int, array{producto: Producto, cantidad: float}>|array<string, mixed>
     */
    private function resolverItems(int $ownerId, array $items): array
    {
        $resueltos = [];

        foreach (array_values($items) as $index => $item) {
            $texto = trim((string) ($item['producto'] ?? ''));
            $cantidad = (float) ($item['cantidad'] ?? 0);

            if ($texto === '' || $cantidad <= 0) {
                return [
                    'status' => 'clarification',
                    'tipo' => 'producto',
                    'item_index' => $index,
                    'item' => ['producto' => $texto, 'cantidad' => $cantidad],
                    'message' => 'Cada ítem necesita un nombre de producto y una cantidad mayor que cero.',
                    'candidatos' => [],
                ];
            }

            $producto = $this->resolverProducto($ownerId, $texto);

            if ($producto instanceof Collection) {
                return [
                    'status' => 'clarification',
                    'tipo' => 'producto',
                    'item_index' => $index,
                    'item' => ['producto' => $texto, 'cantidad' => $cantidad],
                    'message' => $producto->isEmpty()
                        ? "No encontré el producto \"{$texto}\"."
                        : "Encontré varios productos para \"{$texto}\". ¿Cuál corresponde?",
                    'candidatos' => $producto->map(fn (Producto $candidato): array => [
                        'id' => $candidato->id,
                        'nombre' => $candidato->nombre,
                        'codigo' => $candidato->codigo,
                        'precio_venta' => (float) $candidato->precio_venta,
                    ])->values()->all(),
                ];
            }

            $indiceExistente = null;

            foreach ($resueltos as $indice => $resuelto) {
                if ($resuelto['producto']->id === $producto->id) {
                    $indiceExistente = $indice;
                    break;
                }
            }

            if ($indiceExistente === null) {
                $resueltos[] = ['producto' => $producto, 'cantidad' => $cantidad];
            } else {
                $resueltos[$indiceExistente]['cantidad'] += $cantidad;
            }
        }

        return $resueltos;
    }

    /**
     * Resuelve un producto por código/nombre exacto, LIKE o tokens tolerantes
     * a acentos, mayúsculas y plurales simples.
     */
    private function resolverProducto(int $ownerId, string $texto): Producto|Collection
    {
        $base = Producto::withoutGlobalScopes()->where('owner_id', $ownerId);

        $porCodigo = (clone $base)
            ->whereRaw('LOWER(codigo) = ?', [Str::lower($texto)])
            ->limit(10)
            ->get();

        if ($porCodigo->count() === 1) {
            return $porCodigo->first();
        }

        if ($porCodigo->count() > 1) {
            return $porCodigo;
        }

        $porNombre = (clone $base)
            ->whereRaw('LOWER(nombre) = ?', [Str::lower($texto)])
            ->limit(10)
            ->get();

        if ($porNombre->count() === 1) {
            return $porNombre->first();
        }

        if ($porNombre->count() > 1) {
            return $porNombre;
        }

        $coincidencias = (clone $base)
            ->where(function ($query) use ($texto): void {
                $query->where('nombre', 'like', '%'.$texto.'%')
                    ->orWhere('codigo', 'like', '%'.$texto.'%');
            })
            ->orderBy('nombre')
            ->limit(10)
            ->get();

        if ($coincidencias->count() === 1) {
            return $coincidencias->first();
        }

        if ($coincidencias->count() > 1) {
            return $coincidencias;
        }

        $tokens = $this->tokensBusqueda($texto);

        if ($tokens === []) {
            return collect();
        }

        $candidatos = (clone $base)
            ->orderBy('nombre')
            ->limit(1000)
            ->get()
            ->filter(function (Producto $producto) use ($tokens): bool {
                $textoProducto = $this->normalizarTexto($producto->nombre.' '.$producto->codigo);

                foreach ($tokens as $token) {
                    if (! $this->tokenCoincide($textoProducto, $token)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();

        return $candidatos->count() === 1 ? $candidatos->first() : $candidatos->take(10);
    }

    /**
     * Descuenta stock con bloqueo pesimista y reparte la cantidad entre los
     * almacenes disponibles del tenant.
     *
     * @return array<int, array{almacen_id: int|null, cantidad: float}>
     *
     * @throws StockInsufficientException
     */
    private function descontarStock(int $ownerId, Producto $producto, float $cantidad): array
    {
        $inventarios = Inventario::withoutGlobalScopes()
            ->where('producto_id', $producto->id)
            ->where(fn ($query) => $query->where('owner_id', $ownerId)->orWhereNull('owner_id'))
            ->orderByDesc('cantidad')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $disponible = (float) $inventarios->sum(fn (Inventario $inventario): float => (float) $inventario->cantidad);

        if ($disponible + 0.0001 < $cantidad) {
            throw new StockInsufficientException(
                productName: $producto->nombre,
                requested: $cantidad,
                available: max($disponible, 0),
                productId: (int) $producto->id,
            );
        }

        $restante = $cantidad;
        $asignaciones = [];

        foreach ($inventarios as $inventario) {
            if ($restante <= 0.0001) {
                break;
            }

            $disponibleFila = (float) $inventario->cantidad;

            if ($disponibleFila <= 0) {
                continue;
            }

            $tomar = min($restante, $disponibleFila);
            $inventario->decrement('cantidad', $tomar);

            $asignaciones[] = [
                'almacen_id' => $inventario->almacen_id,
                'cantidad' => $tomar,
            ];

            $restante -= $tomar;
        }

        return $asignaciones;
    }

    private function normalizarTexto(string $texto): string
    {
        $texto = Str::ascii(Str::lower(trim($texto)));
        $texto = preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '';
        $texto = preg_replace('/\s+/', ' ', $texto) ?? '';

        return trim($texto);
    }

    /**
     * @return array<int, string>
     */
    private function tokensBusqueda(string $texto): array
    {
        $normalizado = $this->normalizarTexto($texto);

        if ($normalizado === '') {
            return [];
        }

        // "15kg" -> "15 kg" para que coincida con "15 Kg".
        $normalizado = preg_replace('/(?<=\d)(?=[a-z])|(?<=[a-z])(?=\d)/', ' ', $normalizado) ?? $normalizado;
        $tokens = preg_split('/\s+/', trim($normalizado)) ?: [];

        return array_values(array_unique(array_filter(
            $tokens,
            fn (string $token): bool => mb_strlen($token) >= 2,
        )));
    }

    private function tokenCoincide(string $textoProducto, string $token): bool
    {
        $variantes = [$token];

        if (mb_strlen($token) > 4) {
            if (str_ends_with($token, 'es')) {
                $variantes[] = mb_substr($token, 0, -2);
            } elseif (str_ends_with($token, 's')) {
                $variantes[] = mb_substr($token, 0, -1);
            }
        }

        foreach ($variantes as $variante) {
            if ($variante !== '' && str_contains($textoProducto, $variante)) {
                return true;
            }
        }

        return false;
    }

    private function formatearMonto(float $monto): string
    {
        return '$ '.number_format($monto, 0, ',', '.');
    }

    protected function generateNumero(): string
    {
        do {
            $numero = 'FV-'.Str::upper(Str::random(8));
        } while (Venta::withoutGlobalScopes()->where('numero', $numero)->exists());

        return $numero;
    }

    protected function decrementarStock(int $ownerId, int $productoId, float $cantidad): void
    {
        $inventario = Inventario::where('owner_id', $ownerId)
            ->where('producto_id', $productoId)
            ->first();

        if ($inventario) {
            $inventario->decrement('cantidad', $cantidad);
        }
    }

    public function serialize(Venta $venta): array
    {
        return [
            'id' => $venta->id,
            'numero' => $venta->numero,
            'fecha' => $venta->fecha?->toDateString(),
            'cliente_id' => $venta->cliente_id,
            'cliente_nombre' => $venta->cliente?->nombre,
            'subtotal' => (float) $venta->subtotal,
            'iva' => (float) $venta->iva,
            'descuento' => (float) ($venta->descuento ?? 0),
            'total' => (float) $venta->total,
            'metodo_pago' => $venta->metodo_pago,
            'tipo_documento' => $venta->tipo_documento,
            'estado' => $venta->estado,
            'es_pos' => (bool) $venta->es_pos,
            'notas' => $venta->notas,
        ];
    }

    public function serializeDetail(Venta $venta): array
    {
        return $this->serialize($venta) + [
            'items' => $venta->detalleVentas->map(fn (DetalleVenta $detalle): array => [
                'producto_id' => $detalle->producto_id,
                'producto' => $detalle->producto?->nombre,
                'cantidad' => (float) $detalle->cantidad,
                'precio_unitario' => (float) $detalle->precio_unitario,
                'subtotal' => (float) $detalle->subtotal,
            ])->values(),
        ];
    }
}
