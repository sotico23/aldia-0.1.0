<?php

namespace App\Livewire;

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\StoreReaction;
use App\Models\StoreReview;
use App\Scopes\OwnerScope;
use App\Services\PaymentGatewayResolver;
use App\Support\MarketplaceCart;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class MarketplaceStore extends Component
{
    #[Locked]
    public string $slug;

    #[Locked]
    public int $productoDestacado = 0;

    public string $tabActivo = 'productos';

    public ?int $filtroAlmacen = null;

    public ?int $filtroCategoria = null;

    public int $perPage = 24;

    /** @var array<int, float> */
    public array $carrito = [];

    public string $nuevoComentario = '';

    public string $comunaEntrega = '';

    protected $queryString = [
        'tabActivo' => ['except' => 'productos'],
        'filtroAlmacen' => ['except' => null],
        'filtroCategoria' => ['except' => null],
    ];

    private ?PublicProfile $storeCache = null;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->productoDestacado = request()->integer('producto');
        $this->hydrate();
    }

    public function hydrate(): void
    {
        if ($store = $this->store()) {
            MarketplaceCart::reconcilePayment($store->id);
        }

        $this->carrito = session()->get($this->carritoKey(), []);
    }

    public function setTab(string $tab): void
    {
        $this->tabActivo = $tab;
    }

    public function setFiltroAlmacen(?int $almacenId): void
    {
        $this->filtroAlmacen = $almacenId;
        $this->perPage = 24;
    }

    public function setFiltroCategoria(?int $categoriaId): void
    {
        $this->filtroCategoria = $categoriaId;
        $this->perPage = 24;
    }

    public function cargarMas(): void
    {
        if ($this->perPage >= $this->productosQuery()->count()) {
            return;
        }

        $this->perPage += 24;
    }

    public function agregar(int $productoId): void
    {
        $producto = $this->productoDeLaTienda($productoId);

        if (! $producto) {
            return;
        }

        $actual = (float) ($this->carrito[$productoId] ?? 0);
        $stock = $this->stock($producto);

        if (! $producto->is_service && $actual + 1 > $stock) {
            return;
        }

        $this->carrito[$productoId] = $actual + 1;
        $this->persistirCarrito();
    }

    public function incrementar(int $productoId): void
    {
        $this->agregar($productoId);
    }

    public function decrementar(int $productoId): void
    {
        $actual = (float) ($this->carrito[$productoId] ?? 0);

        if ($actual <= 1) {
            $this->quitar($productoId);

            return;
        }

        $this->carrito[$productoId] = $actual - 1;
        $this->persistirCarrito();
    }

    public function quitar(int $productoId): void
    {
        unset($this->carrito[$productoId]);

        $this->persistirCarrito();
    }

    public function vaciar(): void
    {
        $this->carrito = [];

        $this->persistirCarrito();
    }

    public function reaccionar(int $reaction): void
    {
        if (! in_array($reaction, [StoreReaction::LIKE, StoreReaction::NEUTRAL, StoreReaction::DISLIKE], true)) {
            return;
        }

        $this->guardarReaccion(['like' => $reaction]);
    }

    public function valorar(int $rating): void
    {
        if ($rating < 1 || $rating > 5) {
            return;
        }

        $this->guardarReaccion(['rating' => $rating]);
    }

    /** @param array{like?: int, rating?: int} $vote */
    private function guardarReaccion(array $vote): void
    {
        $userId = Auth::id();
        $store = $this->store();

        if ($userId === null || ! $store) {
            return;
        }

        StoreReaction::saveVote($store->id, $userId, $vote);
        $this->storeCache = null;
    }

    public function guardarOpinion(): void
    {
        $store = $this->store();

        if (! $store || ! Auth::check() || ! $this->haComprado($store)) {
            return;
        }

        $this->validate([
            'nuevoComentario' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        StoreReview::updateOrCreate(
            [
                'user_id' => Auth::id(),
                'public_profile_id' => $store->id,
            ],
            ['comentario' => $this->nuevoComentario],
        );

        $this->nuevoComentario = '';
        $this->tabActivo = 'opiniones';
        $this->dispatch('opinion-guardada');
    }

    public function store(): ?PublicProfile
    {
        if ($this->storeCache instanceof PublicProfile) {
            return $this->storeCache;
        }

        return $this->storeCache = PublicProfile::withoutGlobalScope(OwnerScope::class)
            ->withReactionStats()
            ->where('slug', $this->slug)
            ->where('is_active', true)
            ->with(['user', 'categorias' => function ($query) {
                $query->withoutGlobalScope(OwnerScope::class)
                    ->where('activo', true)
                    ->orderBy('nombre');
            }])
            ->first();
    }

    /**
     * @return Collection<int, Almacen>
     */
    public function almacenes(): Collection
    {
        $store = $this->store();

        if (! $store) {
            return collect();
        }

        return Almacen::withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $store->owner_id)
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();
    }

    /**
     * @return Collection<int, Categoria>
     */
    public function categorias(): Collection
    {
        $store = $this->store();

        if (! $store) {
            return collect();
        }

        return Categoria::withoutGlobalScope(OwnerScope::class)
            ->where('public_profile_id', $store->id)
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();
    }

    public function productos(): Collection
    {
        return $this->productosQuery()
            ->when($this->productoDestacado > 0, fn ($query) => $query->reorder()->orderByRaw('CASE WHEN productos.id = ? THEN 0 ELSE 1 END', [$this->productoDestacado])->orderBy('nombre'))
            ->limit($this->perPage)
            ->get();
    }

    public function totalProductos(): int
    {
        return $this->productosQuery()->count();
    }

    public function stock(Producto $producto): float
    {
        $inventarios = $producto->inventarios;

        if ($this->filtroAlmacen) {
            $inventarios = $inventarios->where('almacen_id', $this->filtroAlmacen);
        }

        return (float) $inventarios->sum('cantidad');
    }

    public function imagenProducto(Producto $producto): ?string
    {
        if (! $producto->imagen) {
            return null;
        }

        if (str_starts_with($producto->imagen, 'http')) {
            return $producto->imagen;
        }

        return asset('storage/'.ltrim($producto->imagen, '/'));
    }

    /**
     * @return array<int, array{producto: Producto, cantidad: float, subtotal: float}>
     */
    public function itemsCarrito(): array
    {
        if ($this->carrito === []) {
            return [];
        }

        $productos = $this->productosQuery()
            ->whereIn('id', array_keys($this->carrito))
            ->get()
            ->keyBy('id');

        $items = [];

        foreach ($this->carrito as $productoId => $cantidad) {
            $producto = $productos->get((int) $productoId);

            if (! $producto || $cantidad <= 0) {
                continue;
            }

            $items[] = [
                'producto' => $producto,
                'cantidad' => (float) $cantidad,
                'subtotal' => (float) $producto->precio_venta * (float) $cantidad,
            ];
        }

        return $items;
    }

    public function totalCarrito(): float
    {
        return (float) collect($this->itemsCarrito())->sum('subtotal');
    }

    public function unidadesCarrito(): float
    {
        return (float) array_sum($this->carrito);
    }

    public function promedioValoracion(): string
    {
        $store = $this->store();

        if (! $store || $store->rating_count <= 0) {
            return 'Sin valoraciones';
        }

        return number_format($store->rating_total / $store->rating_count, 1);
    }

    public function haComprado(PublicProfile $store): bool
    {
        if (! Auth::check()) {
            return false;
        }

        return Pedido::where('user_id', Auth::id())
            ->where('public_profile_id', $store->id)
            ->exists();
    }

    public function metodosPago(): array
    {
        $store = $this->store();

        if (! $store) {
            return [];
        }

        return app(PaymentGatewayResolver::class)->availableStorefrontMethodsForOwner($store->user_id);
    }

    /**
     * @return array<string, string>
     */
    public function etiquetasMetodosPago(): array
    {
        return [
            'efectivo' => 'Efectivo',
            'transferencia' => 'Transferencia bancaria',
            'webpay' => 'Webpay (Tarjeta débito / crédito)',
            'paypal' => 'PayPal',
            'mercadopago' => 'Mercado Pago',
            'binance_pay' => 'Binance Pay',
            'cripto' => 'Criptomonedas',
        ];
    }

    public function render(): View
    {
        $store = $this->store();

        if (! $store) {
            abort(404);
        }

        $reviews = StoreReview::where('public_profile_id', $store->id)
            ->with('user')
            ->latest()
            ->get();

        $itemsCarrito = collect($this->itemsCarrito());
        $subtotal = (float) $itemsCarrito->sum('subtotal');
        $envio = (int) $itemsCarrito->max(fn (array $item) => $item['producto']->costoEnvioPara($this->comunaEntrega));

        return view('livewire.marketplace-store', [
            'store' => $store,
            'userReaction' => Auth::check() ? $store->reactions()->where('user_id', Auth::id())->first() : null,
            'almacenes' => $this->almacenes(),
            'categorias' => $this->categorias(),
            'productos' => $this->productos(),
            'totalProductos' => $this->totalProductos(),
            'reviews' => $reviews,
            'itemsCarrito' => $itemsCarrito->all(),
            'subtotalCarrito' => $subtotal,
            'envioCarrito' => $envio,
            'totalCarrito' => $subtotal + $subtotal * config('taxes.iva_rate') + $envio,
            'unidadesCarrito' => $this->unidadesCarrito(),
            'promedio' => $this->promedioValoracion(),
            'haComprado' => $this->haComprado($store),
            'yaOpino' => Auth::check() && $reviews->contains('user_id', Auth::id()),
            'metodosPago' => $this->metodosPago(),
            'etiquetasMetodosPago' => $this->etiquetasMetodosPago(),
            'paymentDetails' => app(PaymentGatewayResolver::class)->publicPaymentDetailsForProfile($store),
            'usuarioAutenticado' => Auth::check(),
        ]);
    }

    protected function productosQuery(): Builder
    {
        $store = $this->store();

        if (! $store) {
            return Producto::withoutGlobalScope(OwnerScope::class)->whereRaw('1 = 0');
        }

        return Producto::withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $store->owner_id)
            ->where(function ($query) use ($store) {
                $query->where('public_profile_id', $store->id)
                    ->orWhereNull('public_profile_id');
            })
            ->when($this->filtroAlmacen, function ($query) {
                $query->whereHas('inventarios', function ($inventarioQuery) {
                    $inventarioQuery->withoutGlobalScope(OwnerScope::class)
                        ->where('almacen_id', $this->filtroAlmacen);
                });
            })
            ->when($this->filtroCategoria, function ($query) {
                $query->where('categoria_id', $this->filtroCategoria);
            })
            ->with([
                'inventarios' => fn ($query) => $query->withoutGlobalScope(OwnerScope::class),
            ])
            ->orderBy('nombre');
    }

    protected function productoDeLaTienda(int $productoId): ?Producto
    {
        return $this->productosQuery()->whereKey($productoId)->first();
    }

    protected function persistirCarrito(): void
    {
        session()->put($this->carritoKey(), $this->carrito);
    }

    protected function carritoKey(): string
    {
        $store = $this->store();

        return MarketplaceCart::key($store?->id ?? $this->slug);
    }
}
