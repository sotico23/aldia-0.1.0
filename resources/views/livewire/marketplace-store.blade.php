@php
    $etiquetasMetodosPago = $etiquetasMetodosPago ?? [
        'efectivo' => 'Efectivo',
        'transferencia' => 'Transferencia bancaria',
        'webpay' => 'Webpay (Tarjeta débito / crédito)',
        'paypal' => 'PayPal',
        'mercadopago' => 'Mercado Pago',
        'binance_pay' => 'Binance Pay',
        'cripto' => 'Criptomonedas',
    ];
    $paymentDetails = $paymentDetails ?? [
        'bank_accounts' => [],
        'binance_pay' => null,
        'crypto_wallets' => [],
    ];
    $productoDetalle = $productoDetalle ?? null;
    $imagenesDetalle = $imagenesDetalle ?? [];
    $videoDetalle = $videoDetalle ?? null;
    $stockDetalle = $stockDetalle ?? 0;
    $indiceImagenDetalle = $indiceImagenDetalle ?? 0;
@endphp
<div
    x-data="{
        carritoAbierto: false,
        filtrosAbiertos: false,
        metodoPago: @js($metodosPago[0] ?? 'efectivo'),
        copiado: '',
        copiarTexto(valor, etiqueta) {
            if (!valor) return;
            navigator.clipboard?.writeText(valor);
            this.copiado = etiqueta;
            setTimeout(() => { if (this.copiado === etiqueta) this.copiado = ''; }, 2000);
        }
    }"
    x-cloak
    class="min-h-screen bg-slate-50 pb-20"
>
    <style>
        [x-cloak] { display: none !important; }
    </style>

    {{-- ==================== CABECERA DE LA TIENDA ==================== --}}
    <div class="border-b border-slate-200 bg-white shadow-sm">
        <div class="mx-auto max-w-screen-2xl px-4 sm:px-6 lg:px-8">
            {{-- Portada --}}
            <div class="relative h-48 w-full overflow-hidden rounded-b-xl bg-gradient-to-r from-slate-200 to-slate-300 sm:h-64 md:h-80">
                @if ($store->user?->coverPhotoUrl())
                    <img
                        src="{{ $store->user->coverPhotoUrl() }}"
                        alt="Portada de {{ $store->title }}"
                        class="h-full w-full object-cover"
                    >
                @endif
                <div class="absolute inset-0 bg-gradient-to-t from-black/40 via-transparent to-transparent"></div>
            </div>

            {{-- Datos del perfil --}}
            <div class="relative -mt-12 mb-4 flex min-w-0 flex-col items-center gap-3 px-3 pb-4 md:-mt-16 md:flex-row md:items-end md:px-6">
                <div class="relative h-24 w-24 shrink-0 overflow-hidden rounded-full border-4 border-white bg-white shadow-md sm:h-32 sm:w-32">
                    @if ($store->user?->profilePhotoUrl())
                        <img
                            src="{{ $store->user->profilePhotoUrl() }}"
                            alt="{{ $store->title }}"
                            class="h-full w-full object-cover"
                        >
                    @else
                        <div class="flex h-full w-full items-center justify-center bg-slate-100 text-4xl font-bold text-slate-300">
                            {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($store->title, 0, 1)) }}
                        </div>
                    @endif
                    <span class="absolute right-1 bottom-1 h-4 w-4 rounded-full border-2 border-white bg-emerald-500"></span>
                </div>

                <div class="w-full min-w-0 flex-1 text-center md:pb-2 md:text-left">
                    <h1 class="flex flex-wrap items-center justify-center gap-2 text-2xl font-bold tracking-tight text-slate-900 sm:justify-start sm:text-3xl">
                        <span class="min-w-0 [overflow-wrap:anywhere]">{{ $store->title }}</span>

                        @if ($store->verification_method)
                            <span class="inline-flex max-w-full items-center gap-1 rounded-full bg-emerald-50 px-2 py-1 text-xs font-semibold text-emerald-800 ring-1 ring-emerald-200">
                                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s7-3.5 7-10V5l-7-3-7 3v7c0 6.5 7 10 7 10Z M9 12l2 2 4-4"/>
                                </svg>
                                <span>{{ $store->verification_method === 'in_person' ? 'Tienda verificada en persona' : 'Tienda verificada por videollamada' }}</span>
                            </span>
                        @elseif ($store->is_verified)
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-emerald-200">
                                Verificada
                            </span>
                        @endif

                        @if ($store->is_official)
                            <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-[11px] font-bold text-amber-700 ring-1 ring-amber-200">
                                Oficial
                            </span>
                        @endif
                    </h1>

                    @php
                        $valoracionActual = (int) ($userReaction->rating ?? 0);
                        $reaccionActual = (int) ($userReaction->like ?? 0);
                    @endphp
                    <div class="mt-1 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm text-slate-500 sm:justify-start">
                        <div class="inline-flex items-center" role="group" aria-label="Valorar tienda">
                            @foreach (range(1, 5) as $estrella)
                                <button
                                    type="button"
                                    wire:click="valorar({{ $estrella }})"
                                    wire:loading.attr="disabled"
                                    @disabled(! $usuarioAutenticado)
                                    aria-label="{{ $estrella }} {{ $estrella === 1 ? 'estrella' : 'estrellas' }}"
                                    aria-pressed="{{ $valoracionActual === $estrella ? 'true' : 'false' }}"
                                    class="inline-flex size-8 items-center justify-center rounded hover:text-amber-500 disabled:cursor-not-allowed {{ $estrella <= $valoracionActual ? 'text-amber-500' : 'text-slate-400' }}"
                                >
                                    <svg class="size-4" viewBox="0 0 20 20" fill="{{ $estrella <= $valoracionActual ? 'currentColor' : 'none' }}" stroke="currentColor" aria-hidden="true">
                                        <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.91c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118L2.98 9.1c-.784-.57-.38-1.81.588-1.81h4.91a1 1 0 00.95-.69l1.62-4.674z"/>
                                    </svg>
                                </button>
                            @endforeach
                        </div>
                        <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-1" aria-live="polite">
                            <span class="font-semibold text-slate-700">{{ $promedio }}</span>
                            <span>{{ $store->rating_count ?? 0 }} {{ $store->rating_count === 1 ? 'valoración' : 'valoraciones' }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex w-full min-w-0 flex-wrap items-center justify-center gap-2 md:w-auto md:pb-2">
                    @foreach ([1 => 'Me gusta', -1 => 'No me gusta'] as $reaccion => $etiqueta)
                        <button
                            type="button"
                            wire:click="reaccionar({{ $reaccionActual === $reaccion ? 0 : $reaccion }})"
                            wire:loading.attr="disabled"
                            @disabled(! $usuarioAutenticado)
                            aria-pressed="{{ $reaccionActual === $reaccion ? 'true' : 'false' }}"
                            class="inline-flex h-10 items-center gap-2 rounded-lg px-3 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-60 {{ $reaccionActual === $reaccion ? 'bg-slate-200 text-slate-900' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                        >
                            @if ($reaccion === 1)
                                <svg class="h-4 w-4" fill="{{ $reaccionActual === 1 ? 'currentColor' : 'none' }}" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"/>
                                </svg>
                            @else
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 3v12m0-12H3v12h4m0-12h12a2 2 0 0 1 2 2.3l-1.5 9a2 2 0 0 1-2 1.7H14l.5 3a2 2 0 0 1-2 2h-.5L7 15"/>
                                </svg>
                            @endif
                            <span aria-live="polite">{{ $reaccion === 1 ? ($store->likes_count ?? 0) : ($store->dislikes_count ?? 0) }} {{ $etiqueta }}</span>
                        </button>
                    @endforeach

                    <a
                        href="{{ route('chat.start', $store->slug) }}"
                        class="inline-flex h-10 items-center gap-2 rounded-lg bg-slate-100 px-4 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-200"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Mensaje
                    </a>
                </div>
            </div>
        </div>

        {{-- Pestañas --}}
        <div class="mx-auto flex max-w-screen-2xl flex-wrap gap-1 border-t border-slate-200 px-2 sm:px-6 lg:px-8">
            <button
                type="button"
                wire:click="setTab('productos')"
                class="min-w-0 rounded-t-lg px-2 py-3 text-xs font-bold sm:px-4 sm:text-sm transition-colors {{ $tabActivo === 'productos' ? 'border-b-4 border-primary text-primary' : 'text-slate-500 hover:bg-slate-50' }}"
            >
                Productos
            </button>
            <button
                type="button"
                wire:click="setTab('informacion')"
                class="min-w-0 rounded-t-lg px-2 py-3 text-xs font-bold sm:px-4 sm:text-sm transition-colors {{ $tabActivo === 'informacion' ? 'border-b-4 border-primary text-primary' : 'text-slate-500 hover:bg-slate-50' }}"
            >
                Información
            </button>
            <button
                type="button"
                wire:click="setTab('opiniones')"
                class="min-w-0 rounded-t-lg px-2 py-3 text-xs font-bold sm:px-4 sm:text-sm transition-colors {{ $tabActivo === 'opiniones' ? 'border-b-4 border-primary text-primary' : 'text-slate-500 hover:bg-slate-50' }}"
            >
                Opiniones
                @if ($reviews->isNotEmpty())
                    <span class="ml-1.5 rounded-full bg-primary/10 px-2 py-0.5 text-[10px] text-primary">{{ $reviews->count() }}</span>
                @endif
            </button>
        </div>
    </div>

    {{-- ==================== CONTENIDO ==================== --}}
    <div class="mx-auto w-full max-w-screen-2xl px-4 pt-6 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-12">

            {{-- Filtros --}}
            <aside class="min-w-0 w-full lg:col-span-3 xl:col-span-2">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <button type="button" @click="filtrosAbiertos = !filtrosAbiertos" :aria-expanded="filtrosAbiertos" aria-controls="store-filters" class="flex min-h-11 w-full items-center justify-between text-sm font-bold lg:hidden">
                        <span>Filtros de productos</span>
                        <span x-text="filtrosAbiertos ? 'Ocultar' : 'Mostrar'" class="text-xs text-primary"></span>
                    </button>
                    <div id="store-filters" class="hidden lg:block" :class="{ '!block': filtrosAbiertos }">
                    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
                        <h2 class="flex items-center gap-2 text-sm font-bold text-slate-900">
                            <svg class="h-4 w-4 text-primary" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17a1 1 0 01-1 1H4a1 1 0 01-1-1V4z"/>
                            </svg>
                            Filtros
                        </h2>
                        @if ($filtroAlmacen || $filtroCategoria)
                            <button
                                type="button"
                                wire:click="setFiltroAlmacen(null); setFiltroCategoria(null)"
                                class="text-[11px] font-semibold text-primary hover:underline"
                            >
                                Limpiar
                            </button>
                        @endif
                    </div>

                    {{-- Almacenes --}}
                    <div>
                        <p class="mb-2 text-[11px] font-bold tracking-wider text-slate-500 uppercase">Almacenes</p>
                        <div class="space-y-1.5">
                            <button
                                type="button"
                                wire:click="setFiltroAlmacen(null)"
                                class="flex w-full items-center justify-between rounded-lg border px-3 py-2 text-left text-sm transition-colors {{ $filtroAlmacen === null ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                            >
                                <span class="font-medium">Todos los almacenes</span>
                            </button>

                            @foreach ($almacenes as $almacen)
                                <button
                                    type="button"
                                    wire:key="filtro-almacen-{{ $almacen->id }}"
                                    wire:click="setFiltroAlmacen({{ $almacen->id }})"
                                    class="flex w-full items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left text-sm transition-colors {{ $filtroAlmacen === $almacen->id ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                                >
                                    <span class="truncate font-medium">{{ $almacen->nombre }}</span>
                                    @if ($filtroAlmacen === $almacen->id)
                                        <svg class="h-4 w-4 shrink-0 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    @endif
                                </button>
                            @endforeach

                            @if ($almacenes->isEmpty())
                                <p class="py-2 text-center text-xs text-slate-400">Sin almacenes</p>
                            @endif
                        </div>
                    </div>

                    {{-- Categorías --}}
                    @if ($categorias->isNotEmpty())
                        <div class="mt-5 border-t border-slate-100 pt-4">
                            <p class="mb-2 text-[11px] font-bold tracking-wider text-slate-500 uppercase">Categorías</p>
                            <div class="space-y-1.5">
                                <button
                                    type="button"
                                    wire:click="setFiltroCategoria(null)"
                                    class="flex w-full items-center justify-between rounded-lg border px-3 py-2 text-left text-sm transition-colors {{ $filtroCategoria === null ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                                >
                                    <span class="font-medium">Todas las categorías</span>
                                </button>

                                @foreach ($categorias as $categoria)
                                    <button
                                        type="button"
                                        wire:key="filtro-categoria-{{ $categoria->id }}"
                                        wire:click="setFiltroCategoria({{ $categoria->id }})"
                                        class="flex w-full items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left text-sm transition-colors {{ $filtroCategoria === $categoria->id ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-100 bg-slate-50 text-slate-600 hover:bg-slate-100' }}"
                                    >
                                        <span class="truncate font-medium">{{ $categoria->nombre }}</span>
                                        @if ($filtroCategoria === $categoria->id)
                                            <svg class="h-4 w-4 shrink-0 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                            </svg>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    </div>
                </div>
            </aside>

            {{-- Columna principal --}}
            <main class="min-w-0 w-full space-y-5 lg:col-span-9 xl:col-span-10">

                {{-- -------------------- PRODUCTOS -------------------- --}}
                @if ($tabActivo === 'productos')
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <div class="mb-4 flex flex-col gap-2 border-b border-slate-100 pb-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 class="text-lg font-bold text-slate-900">Catálogo</h2>
                                <p class="text-xs text-slate-500">
                                    {{ $totalProductos }} {{ $totalProductos === 1 ? 'producto' : 'productos' }} disponibles
                                    @if ($filtroAlmacen || $filtroCategoria)
                                        <span class="text-primary">(filtrados)</span>
                                    @endif
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            x-on:click="carritoAbierto = true"
                            x-bind:aria-expanded="carritoAbierto"
                            aria-controls="store-cart"
                            class="mb-4 inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary px-4 py-3 text-sm font-bold text-white shadow-sm hover:bg-primary/90 sm:w-auto"
                        >
                            <svg class="size-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l3 12h10l3-8H6m3 13h.01M17 20h.01"/>
                            </svg>
                            <span>Ver carrito ({{ rtrim(rtrim(number_format($unidadesCarrito, 2, '.', ''), '0'), '.') }})</span>
                            @if ($unidadesCarrito > 0)
                                <span aria-hidden="true">·</span>
                                <span>${{ number_format($totalCarrito, 0, ',', '.') }}</span>
                            @endif
                        </button>

                        @if ($productos->isEmpty())
                            <div class="py-12 text-center text-slate-400">
                                <svg class="mx-auto mb-3 h-10 w-10 opacity-50" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z"/>
                                </svg>
                                <p class="text-sm font-medium">No hay productos disponibles</p>
                                <p class="mt-1 text-xs">Prueba cambiando los filtros</p>
                            </div>
                        @else
                            <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,11rem),1fr))] gap-3 sm:gap-4">
                                @foreach ($productos as $producto)
                                    @include('livewire.partials.product-card', [
                                        'producto' => $producto,
                                        'stock' => $this->stock($producto),
                                        'imagen' => $this->imagenProducto($producto),
                                    ])
                                @endforeach
                            </div>

                            {{-- Cargar más / scroll infinito --}}
                            @if ($productos->count() < $totalProductos)
                                <div
                                    x-data="{
                                        cargando: false,
                                        init() {
                                            const observer = new IntersectionObserver((entries) => {
                                                if (! entries[0].isIntersecting || this.cargando) {
                                                    return;
                                                }

                                                this.cargando = true;
                                                $wire.cargarMas().finally(() => {
                                                    this.cargando = false;
                                                });
                                            }, { rootMargin: '300px' });

                                            observer.observe(this.$refs.sentinel);
                                        }
                                    }"
                                    class="pt-6 text-center"
                                >
                                    <div x-ref="sentinel" class="h-1 w-full"></div>

                                    <button
                                        type="button"
                                        wire:click="cargarMas"
                                        wire:loading.attr="disabled"
                                        wire:target="cargarMas"
                                        class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition-colors hover:border-primary/50 hover:bg-primary/5 hover:text-primary disabled:opacity-60"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                                        </svg>
                                        Cargar más productos
                                    </button>

                                    <p wire:loading wire:target="cargarMas" class="mt-2 text-xs text-slate-500">
                                        Cargando...
                                    </p>
                                </div>
                            @endif
                        @endif
                    </div>
                @endif

                {{-- -------------------- INFORMACIÓN -------------------- --}}
                @if ($tabActivo === 'informacion')
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <h2 class="mb-4 text-lg font-bold text-slate-900">Información de la tienda</h2>

                        <div class="space-y-3 text-sm">
                            @if ($store->description)
                                <p class="whitespace-pre-line [overflow-wrap:anywhere] text-slate-600">{{ $store->description }}</p>
                            @endif

                            @if ($store->user?->comuna || $store->user?->region)
                                <p class="text-slate-600">
                                    <span class="font-semibold text-slate-800">Ubicación:</span>
                                    {{ $store->user->comuna ?: $store->user->region }}
                                </p>
                            @endif

                            @if ($store->email)
                                <p class="text-slate-600">
                                    <span class="font-semibold text-slate-800">Email:</span>
                                    {{ $store->email }}
                                </p>
                            @endif

                            @if ($store->phone)
                                <p class="text-slate-600">
                                    <span class="font-semibold text-slate-800">Teléfono:</span>
                                    {{ $store->phone }}
                                </p>
                            @endif
                        </div>

                        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                            <div class="mb-4 border-b border-slate-100 pb-3">
                                <h3 class="flex items-center gap-2 text-base font-bold text-slate-900">
                                    <svg class="h-4 w-4 text-primary" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/>
                                    </svg>
                                    Almacenes y ubicación
                                </h3>
                            </div>

                            @if ($almacenes->isEmpty())
                                <div class="py-6 text-center text-slate-400">
                                    <p class="text-xs">Esta tienda aún no tiene sucursales configuradas</p>
                                </div>
                            @else
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    @foreach ($almacenes as $almacen)
                                        <div class="rounded-lg border border-slate-100 bg-slate-50 p-3.5" wire:key="almacen-{{ $almacen->id }}">
                                            <div class="flex items-start justify-between gap-2">
                                                <p class="text-sm font-bold text-slate-900">{{ $almacen->nombre }}</p>
                                                @if ($almacen->tipo)
                                                    <span class="shrink-0 rounded-full bg-white px-2 py-0.5 text-[10px] font-bold tracking-wider text-slate-500 uppercase ring-1 ring-slate-200">
                                                        {{ $almacen->tipo }}
                                                    </span>
                                                @endif
                                            </div>

                                            @if ($almacen->codigo)
                                                <p class="mt-0.5 text-[10px] font-bold tracking-wider text-slate-400 uppercase">{{ $almacen->codigo }}</p>
                                            @endif

                                            @if ($almacen->direccion)
                                                <p class="mt-2 text-sm break-words text-slate-700">{{ $almacen->direccion }}</p>
                                            @endif

                                            @if ($almacen->telefono)
                                                <p class="mt-1 text-sm text-slate-700">{{ $almacen->telefono }}</p>
                                            @endif

                                            @if ($almacen->responsable)
                                                <p class="mt-1 text-sm text-slate-700">
                                                    <span class="font-semibold text-slate-800">Responsable:</span>
                                                    {{ $almacen->responsable }}
                                                </p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        {{-- Métodos de pago aceptados --}}
                        <div class="mt-6 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                            <div class="mb-4 border-b border-slate-100 pb-3">
                                <h3 class="text-base font-bold text-slate-900">Métodos de pago aceptados</h3>
                                <div class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach ($metodosPago as $metodo)
                                        <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200">
                                            {{ $etiquetasMetodosPago[$metodo] ?? ucfirst($metodo) }}
                                        </span>
                                    @endforeach
                                </div>
                            </div>

                            @if (! empty($paymentDetails['bank_accounts']))
                                <div class="mb-4">
                                    <p class="mb-2 text-xs font-bold tracking-wider text-slate-500 uppercase">Cuentas bancarias para transferencia</p>
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        @foreach ($paymentDetails['bank_accounts'] as $account)
                                            <div class="rounded-lg border border-slate-100 bg-slate-50 p-3 text-xs text-slate-700">
                                                <p class="font-bold text-slate-900">{{ $account['bank_name'] }} · {{ $account['account_type'] }}</p>
                                                <p class="mt-1 font-mono font-semibold">N° {{ $account['account_number'] }}</p>
                                                <p class="mt-0.5">Titular: {{ $account['holder_name'] }}@if (! empty($account['holder_rut'])) · RUT: {{ $account['holder_rut'] }}@endif</p>
                                                @if (! empty($account['email']))
                                                    <p>Email: {{ $account['email'] }}</p>
                                                @endif
                                                @if (! empty($account['notes']))
                                                    <p class="mt-1 text-slate-500">{{ $account['notes'] }}</p>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if (! empty($paymentDetails['binance_pay']))
                                <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50/50 p-3 text-xs text-slate-700">
                                    <p class="font-bold text-slate-900">Binance Pay</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-4">
                                        @if (! empty($paymentDetails['binance_pay']['qr_url']))
                                            <img src="{{ $paymentDetails['binance_pay']['qr_url'] }}" alt="QR Binance Pay" class="h-28 w-28 rounded-lg border bg-white object-contain p-1">
                                        @endif
                                        <div class="space-y-1">
                                            @if (! empty($paymentDetails['binance_pay']['pay_id']))
                                                <p><span class="font-semibold">Pay ID / UID:</span> <span class="font-mono">{{ $paymentDetails['binance_pay']['pay_id'] }}</span></p>
                                            @endif
                                            @if (! empty($paymentDetails['binance_pay']['holder_label']))
                                                <p><span class="font-semibold">Alias:</span> {{ $paymentDetails['binance_pay']['holder_label'] }}</p>
                                            @endif
                                            @if (! empty($paymentDetails['binance_pay']['notes']))
                                                <p class="text-slate-600">{{ $paymentDetails['binance_pay']['notes'] }}</p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endif

                            @if (! empty($paymentDetails['crypto_wallets']))
                                <div>
                                    <p class="mb-2 text-xs font-bold tracking-wider text-slate-500 uppercase">Billeteras Cripto</p>
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        @foreach ($paymentDetails['crypto_wallets'] as $wallet)
                                            <div class="flex gap-3 rounded-lg border border-slate-100 bg-slate-50 p-3 text-xs text-slate-700">
                                                @if (! empty($wallet['qr_url']))
                                                    <img src="{{ $wallet['qr_url'] }}" alt="QR {{ $wallet['currency'] }}" class="h-16 w-16 shrink-0 rounded border bg-white object-contain p-0.5">
                                                @endif
                                                <div class="min-w-0 flex-1 space-y-0.5">
                                                    <p class="font-bold text-slate-900">{{ $wallet['wallet_name'] }} · {{ $wallet['currency'] }}@if (! empty($wallet['network'])) ({{ $wallet['network'] }})@endif</p>
                                                    @if (! empty($wallet['address']))
                                                        <p class="font-mono break-all text-slate-800">{{ $wallet['address'] }}</p>
                                                    @endif
                                                    @if (! empty($wallet['pay_id']))
                                                        <p>Memo/Tag: {{ $wallet['pay_id'] }}</p>
                                                    @endif
                                                    @if (! empty($wallet['notes']))
                                                        <p class="text-slate-500">{{ $wallet['notes'] }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- -------------------- OPINIONES -------------------- --}}
                @if ($tabActivo === 'opiniones')
                    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5">
                        <h2 class="mb-4 flex items-center justify-between text-lg font-bold text-slate-900">
                            Opiniones de clientes
                            <span class="text-sm font-normal text-slate-500">
                                {{ $reviews->count() }} {{ $reviews->count() === 1 ? 'opinión' : 'opiniones' }}
                            </span>
                        </h2>

                        @if ($usuarioAutenticado && $haComprado)
                            <form wire:submit="guardarOpinion" class="mb-5 rounded-lg border border-slate-200 bg-slate-50 p-3">
                                <label for="nuevoComentario" class="mb-1.5 block text-sm font-semibold text-slate-800">
                                    {{ $yaOpino ? 'Actualiza tu opinión' : 'Déjanos tu opinión' }}
                                </label>
                                <textarea
                                    id="nuevoComentario"
                                    wire:model="nuevoComentario"
                                    rows="3"
                                    class="w-full rounded-lg border border-slate-200 bg-white p-2.5 text-sm text-slate-800 focus:border-primary focus:outline-none"
                                    placeholder="Cuéntanos tu experiencia con esta tienda"
                                ></textarea>
                                @error('nuevoComentario')
                                    <p class="mt-1 text-xs text-rose-600">{{ $message }}</p>
                                @enderror
                                <button
                                    type="submit"
                                    class="mt-2 inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition-colors hover:bg-primary/90"
                                >
                                    Publicar opinión
                                </button>
                            </form>
                        @endif

                        @if ($reviews->isEmpty())
                            <div class="py-8 text-center text-slate-400">
                                <p class="font-medium">No hay opiniones aún</p>
                                <p class="mt-1 text-sm">Sé el primero en opinar</p>
                            </div>
                        @else
                            <div class="space-y-3">
                                @foreach ($reviews as $review)
                                    <div class="rounded-lg border border-slate-100 bg-slate-50 p-3.5" wire:key="review-{{ $review->id }}">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-sm font-bold text-slate-900">{{ $review->user?->name ?? 'Cliente' }}</p>
                                            <span class="text-[11px] text-slate-400">{{ $review->created_at?->diffForHumans() }}</span>
                                        </div>
                                        <p class="mt-1 text-sm whitespace-pre-line [overflow-wrap:anywhere] text-slate-600">{{ $review->comentario }}</p>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif
            </main>
        </div>
    </div>

    {{-- ==================== CARRITO FLOTANTE ==================== --}}
    <button
        type="button"
        x-on:click="carritoAbierto = true"
        class="fixed right-4 bottom-4 z-40 inline-flex items-center gap-2 rounded-full bg-primary px-5 py-3 text-sm font-bold text-white shadow-lg transition-transform hover:scale-105 sm:right-6 sm:bottom-6 xl:right-70"
    >
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z"/>
        </svg>
        Carrito
        @if ($unidadesCarrito > 0)
            <span class="inline-flex min-w-5 items-center justify-center rounded-full bg-white px-1.5 text-xs font-bold text-primary">
                {{ rtrim(rtrim(number_format($unidadesCarrito, 2, '.', ''), '0'), '.') }}
            </span>
        @endif
    </button>

    {{-- Panel lateral del carrito --}}
    <div
        x-show="carritoAbierto"
        x-transition.opacity
        class="fixed inset-0 z-[60] bg-slate-900/40"
        x-on:click="carritoAbierto = false"
    ></div>

    <aside
        x-show="carritoAbierto"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="translate-x-full"
        x-transition:enter-end="translate-x-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="translate-x-0"
        x-transition:leave-end="translate-x-full"
        x-trap.inert.noscroll="carritoAbierto"
        role="dialog"
        aria-modal="true"
        id="store-cart"
        aria-label="Tu carrito"
        @keydown.escape.stop.window="carritoAbierto = false"
        class="fixed inset-y-0 right-0 z-[70] flex h-dvh w-full max-w-md flex-col bg-white shadow-2xl"
    >
        <div class="flex shrink-0 items-center justify-between border-b border-slate-200 px-4 py-3">
            <h2 class="text-base font-bold text-slate-900">Tu carrito</h2>
            <button type="button" x-on:click="carritoAbierto = false" class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100" aria-label="Cerrar carrito">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-3">
            @if (empty($itemsCarrito))
                <div class="flex h-full flex-col items-center justify-center text-center text-slate-400">
                    <svg class="mb-3 h-10 w-10" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272"/>
                    </svg>
                    <p class="text-sm font-medium">Tu carrito está vacío</p>
                </div>
            @else
                <ul class="space-y-3">
                    @foreach ($itemsCarrito as $item)
                        <li class="flex gap-3 rounded-lg border border-slate-100 bg-slate-50 p-2.5" wire:key="carrito-{{ $item['producto']->id }}">
                            <div class="h-14 w-14 shrink-0 overflow-hidden rounded-md bg-slate-200">
                                @if ($this->imagenProducto($item['producto']))
                                    <img src="{{ $this->imagenProducto($item['producto']) }}" alt="{{ $item['producto']->nombre }}" class="h-full w-full object-cover">
                                @endif
                            </div>

                            <div class="min-w-0 flex-1">
                                <p class="line-clamp-2 text-sm font-semibold text-slate-900">{{ $item['producto']->nombre }}</p>
                                <p class="text-xs text-slate-500">${{ number_format((float) $item['producto']->precio_venta, 0, ',', '.') }} c/u</p>

                                <div class="mt-1.5 flex items-center gap-2">
                                    <div class="inline-flex items-center rounded-md border border-slate-200 bg-white">
                                        <button type="button" wire:click="decrementar({{ $item['producto']->id }})" class="px-2 py-1 text-slate-600 hover:bg-slate-100" aria-label="Quitar una unidad">−</button>
                                        <span class="min-w-8 text-center text-xs font-semibold">{{ rtrim(rtrim(number_format($item['cantidad'], 2, '.', ''), '0'), '.') }}</span>
                                        <button type="button" wire:click="incrementar({{ $item['producto']->id }})" class="px-2 py-1 text-slate-600 hover:bg-slate-100" aria-label="Agregar una unidad">+</button>
                                    </div>

                                    <button type="button" wire:click="quitar({{ $item['producto']->id }})" class="text-[11px] font-semibold text-rose-600 hover:underline">
                                        Quitar
                                    </button>
                                </div>
                            </div>

                            <p class="shrink-0 text-sm font-bold text-slate-900">
                                ${{ number_format($item['subtotal'], 0, ',', '.') }}
                            </p>
                        </li>
                    @endforeach
                </ul>

                <div class="mt-4 space-y-1 border-t border-slate-200 pt-3 text-sm text-slate-600">
                    <div class="flex justify-between"><span>Subtotal</span><span>${{ number_format($subtotalCarrito, 0, ',', '.') }}</span></div>
                    <div class="flex justify-between"><span>Envío</span><span>{{ $envioCarrito ? '$'.number_format($envioCarrito, 0, ',', '.') : 'Gratis' }}</span></div>
                    <div class="flex justify-between"><span>IVA</span><span>${{ number_format($totalCarrito - $subtotalCarrito - $envioCarrito, 0, ',', '.') }}</span></div>
                </div>
                <div class="mt-2 flex items-center justify-between">
                    <span class="text-sm font-semibold text-slate-600">Total</span>
                    <span class="text-lg font-bold text-slate-900">${{ number_format($totalCarrito, 0, ',', '.') }}</span>
                </div>
            @endif
        </div>

        @if (! empty($itemsCarrito))
            <div class="max-h-[55%] shrink-0 overflow-y-auto border-t border-slate-200 px-4 py-3">
                @if ($usuarioAutenticado)
                    <form method="POST" action="{{ route('tienda.checkout', $store->slug) }}" class="space-y-2">
                        @csrf
                        <input type="hidden" name="public_profile_id" value="{{ $store->id }}">

                        @foreach ($itemsCarrito as $item)
                            <input type="hidden" name="items[{{ $loop->index }}][producto_id]" value="{{ $item['producto']->id }}">
                            <input type="hidden" name="items[{{ $loop->index }}][cantidad]" value="{{ $item['cantidad'] }}">
                        @endforeach

                        <p class="text-xs font-bold tracking-wider text-slate-500 uppercase">Datos de entrega</p>

                        <input
                            type="text"
                            name="nombre_cliente"
                            value="{{ auth()->user()->name }}"
                            required
                            placeholder="Nombre completo"
                            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-primary focus:outline-none"
                        >

                        <input
                            type="text"
                            name="telefono_cliente"
                            placeholder="Teléfono"
                            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-primary focus:outline-none"
                        >

                        <input
                            type="text"
                            name="direccion_cliente"
                            placeholder="Dirección de entrega"
                            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-primary focus:outline-none"
                        >

                        <label class="block text-sm">
                            Comuna de entrega
                            <input
                                type="text"
                                name="comuna"
                                wire:model.live.debounce.350ms="comunaEntrega"
                                maxlength="100"
                                required
                                class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-primary focus:outline-none"
                            >
                        </label>

                        <select
                            name="metodo_pago"
                            x-model="metodoPago"
                            class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm focus:border-primary focus:outline-none"
                        >
                            @foreach ($metodosPago as $metodo)
                                <option value="{{ $metodo }}">{{ $etiquetasMetodosPago[$metodo] ?? ucfirst($metodo) }}</option>
                            @endforeach
                        </select>

                        <template x-if="copiado">
                            <p class="text-[11px] font-semibold text-emerald-600" x-text="'✓ ' + copiado + ' copiado'"></p>
                        </template>

                        {{-- Detalle de cuentas bancarias si elige Transferencia --}}
                        @if (! empty($paymentDetails['bank_accounts']))
                            <div x-show="metodoPago === 'transferencia'" class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs text-slate-700">
                                <p class="font-bold text-slate-900">Datos para transferencia:</p>
                                @foreach ($paymentDetails['bank_accounts'] as $account)
                                    <div class="rounded border border-slate-200 bg-white p-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-slate-900">{{ $account['bank_name'] }} · {{ $account['account_type'] }}</span>
                                            <button type="button" x-on:click="copiarTexto(@js($account['account_number']), 'Cuenta')" class="text-[11px] font-semibold text-primary hover:underline">Copiar</button>
                                        </div>
                                        <p class="font-mono text-slate-800">N° {{ $account['account_number'] }}</p>
                                        <p class="text-[11px] text-slate-600">{{ $account['holder_name'] }}@if (! empty($account['holder_rut'])) · {{ $account['holder_rut'] }}@endif</p>
                                        @if (! empty($account['email']))
                                            <p class="text-[11px] text-slate-500">{{ $account['email'] }}</p>
                                        @endif
                                        @if (! empty($account['notes']))
                                            <p class="mt-0.5 text-[11px] text-slate-500">{{ $account['notes'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        {{-- Detalle de Binance Pay --}}
                        @if (! empty($paymentDetails['binance_pay']))
                            <div x-show="metodoPago === 'binance_pay'" class="space-y-2 rounded-lg border border-amber-200 bg-amber-50/70 p-2.5 text-xs text-slate-700">
                                <p class="font-bold text-slate-900">Paga con Binance Pay</p>
                                @if (! empty($paymentDetails['binance_pay']['qr_url']))
                                    <div class="flex justify-center">
                                        <img src="{{ $paymentDetails['binance_pay']['qr_url'] }}" alt="QR de Binance Pay" class="h-36 w-36 rounded-lg border bg-white object-contain p-1">
                                    </div>
                                @endif
                                @if (! empty($paymentDetails['binance_pay']['pay_id']))
                                    <div class="flex items-center justify-between gap-2 rounded border border-amber-200 bg-white px-2 py-1.5">
                                        <span>Pay ID: <strong class="font-mono">{{ $paymentDetails['binance_pay']['pay_id'] }}</strong></span>
                                        <button type="button" x-on:click="copiarTexto(@js($paymentDetails['binance_pay']['pay_id']), 'Binance Pay ID')" class="text-[11px] font-semibold text-primary hover:underline">Copiar</button>
                                    </div>
                                @endif
                                @if (! empty($paymentDetails['binance_pay']['holder_label']))
                                    <p class="text-[11px]">Alias: {{ $paymentDetails['binance_pay']['holder_label'] }}</p>
                                @endif
                                @if (! empty($paymentDetails['binance_pay']['notes']))
                                    <p class="text-[11px] text-slate-600">{{ $paymentDetails['binance_pay']['notes'] }}</p>
                                @endif
                            </div>
                        @endif

                        {{-- Detalle de Billeteras Cripto --}}
                        @if (! empty($paymentDetails['crypto_wallets']))
                            <div x-show="metodoPago === 'cripto'" class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-xs text-slate-700">
                                <p class="font-bold text-slate-900">Billeteras cripto aceptadas:</p>
                                @foreach ($paymentDetails['crypto_wallets'] as $wallet)
                                    <div class="space-y-1 rounded border border-slate-200 bg-white p-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-semibold text-slate-900">{{ $wallet['wallet_name'] }} · {{ $wallet['currency'] }}@if (! empty($wallet['network'])) ({{ $wallet['network'] }})@endif</span>
                                            @if (! empty($wallet['address']))
                                                <button type="button" x-on:click="copiarTexto(@js($wallet['address']), @js($wallet['currency']))" class="text-[11px] font-semibold text-primary hover:underline">Copiar</button>
                                            @endif
                                        </div>
                                        @if (! empty($wallet['address']))
                                            <p class="font-mono text-[11px] break-all text-slate-800">{{ $wallet['address'] }}</p>
                                        @endif
                                        @if (! empty($wallet['pay_id']))
                                            <p class="text-[11px] text-slate-600">Memo / Tag: {{ $wallet['pay_id'] }}</p>
                                        @endif
                                        @if (! empty($wallet['qr_url']))
                                            <img src="{{ $wallet['qr_url'] }}" alt="QR {{ $wallet['currency'] }}" class="mt-1 h-24 w-24 rounded border object-contain p-0.5">
                                        @endif
                                        @if (! empty($wallet['notes']))
                                            <p class="text-[11px] text-slate-500">{{ $wallet['notes'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <button
                            type="submit"
                            class="mt-1 w-full rounded-lg bg-primary px-4 py-2.5 text-sm font-bold text-white transition-colors hover:bg-primary/90"
                        >
                            Confirmar pedido
                        </button>
                    </form>
                @else
                    <a
                        href="{{ route('login') }}"
                        class="block w-full rounded-lg bg-primary px-4 py-2.5 text-center text-sm font-bold text-white transition-colors hover:bg-primary/90"
                    >
                        Inicia sesión para comprar
                    </a>
                @endif

                <button
                    type="button"
                    wire:click="vaciar"
                    class="mt-2 w-full rounded-lg px-4 py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100"
                >
                    Vaciar carrito
                </button>
            </div>
        @endif
    </aside>

    {{-- ==================== MODAL DE DETALLE DE PRODUCTO ==================== --}}
    @if ($productoDetalle)
        @php
            $imagenDetalleActiva = $imagenesDetalle[$indiceImagenDetalle] ?? ($imagenesDetalle[0] ?? null);
        @endphp

        <div
            wire:key="producto-detalle-{{ $productoDetalle->id }}"
            x-on:keydown.escape.window="$wire.cerrarDetalle()"
            class="fixed inset-0 z-[80] flex items-end justify-center bg-slate-900/50 p-0 sm:items-center sm:p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="producto-detalle-titulo"
        >
            <button
                type="button"
                wire:click="cerrarDetalle"
                class="absolute inset-0 h-full w-full cursor-default"
                aria-label="Cerrar detalles del producto"
            ></button>

            <div class="relative z-10 flex max-h-[92dvh] w-full max-w-4xl flex-col overflow-hidden rounded-t-2xl bg-white shadow-2xl sm:max-h-[90dvh] sm:rounded-2xl">
                <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 sm:px-6">
                    <h2 id="producto-detalle-titulo" class="min-w-0 truncate text-base font-bold text-slate-900 sm:text-lg">
                        {{ $productoDetalle->nombre }}
                    </h2>
                    <button
                        type="button"
                        wire:click="cerrarDetalle"
                        class="shrink-0 rounded-lg p-2 text-slate-500 transition-colors hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Cerrar detalle"
                    >
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div class="grid min-h-0 flex-1 overflow-y-auto md:grid-cols-2">
                    <div class="bg-slate-50 p-4 sm:p-6">
                        <div class="flex aspect-square items-center justify-center overflow-hidden rounded-xl border border-slate-200 bg-white">
                            @if ($imagenDetalleActiva)
                                <img
                                    src="{{ $imagenDetalleActiva }}"
                                    alt="{{ $productoDetalle->nombre }}"
                                    class="h-full w-full object-contain"
                                >
                            @else
                                <div class="flex h-full w-full items-center justify-center text-5xl font-bold text-slate-300">
                                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($productoDetalle->nombre, 0, 1)) }}
                                </div>
                            @endif
                        </div>

                        @if (count($imagenesDetalle) > 1)
                            <div class="mt-3 grid grid-cols-5 gap-2">
                                @foreach ($imagenesDetalle as $indice => $imagen)
                                    <button
                                        type="button"
                                        wire:click="seleccionarImagenDetalle({{ $indice }})"
                                        class="aspect-square overflow-hidden rounded-lg border-2 bg-white transition-all {{ $indiceImagenDetalle === $indice ? 'border-primary' : 'border-transparent hover:border-slate-300' }}"
                                        aria-label="Ver imagen {{ $loop->iteration }} de {{ $productoDetalle->nombre }}"
                                        aria-pressed="{{ $indiceImagenDetalle === $indice ? 'true' : 'false' }}"
                                    >
                                        <img
                                            src="{{ $imagen }}"
                                            alt="{{ $productoDetalle->nombre }} - imagen {{ $loop->iteration }}"
                                            class="h-full w-full object-cover"
                                        >
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @if ($videoDetalle)
                            <div class="mt-4">
                                <p class="mb-2 text-[10px] font-bold tracking-widest text-slate-400 uppercase">Video</p>
                                <video
                                    controls
                                    playsinline
                                    preload="metadata"
                                    class="aspect-video w-full rounded-xl border border-slate-200 bg-black"
                                    src="{{ $videoDetalle }}"
                                >
                                    Tu navegador no puede reproducir este video.
                                </video>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-col gap-5 p-4 sm:p-6">
                        <div class="flex flex-wrap items-end gap-2">
                            <span class="text-3xl font-black text-slate-900">
                                ${{ number_format((float) $productoDetalle->precio_venta, 0, ',', '.') }}
                            </span>
                            @if ($productoDetalle->unidad_medida)
                                <span class="pb-1 text-sm font-semibold text-slate-500">
                                    / {{ $productoDetalle->unidad_medida }}
                                </span>
                            @endif
                        </div>

                        <div class="space-y-1.5">
                            <p class="text-[10px] font-bold tracking-widest text-slate-400 uppercase">Descripción</p>
                            <p class="text-sm leading-relaxed whitespace-pre-line [overflow-wrap:anywhere] text-slate-600">
                                {{ $productoDetalle->descripcion ?: 'Este producto aún no tiene una descripción disponible.' }}
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-3 rounded-xl border border-slate-100 bg-slate-50 p-4 text-sm">
                            <div>
                                <p class="text-[10px] font-bold tracking-widest text-slate-400 uppercase">Código</p>
                                <p class="font-bold text-slate-800">{{ $productoDetalle->codigo }}</p>
                            </div>
                            <div>
                                <p class="text-[10px] font-bold tracking-widest text-slate-400 uppercase">Disponibilidad</p>
                                <p class="font-bold {{ $productoDetalle->is_service || $stockDetalle > 0 ? 'text-emerald-600' : 'text-slate-500' }}">
                                    @if ($productoDetalle->is_service)
                                        Servicio
                                    @elseif ($stockDetalle > 0)
                                        {{ number_format($stockDetalle, 0, ',', '.') }} disponibles
                                    @else
                                        Sin stock
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="mt-auto pt-2">
                            @if ($productoDetalle->is_service || $stockDetalle > 0)
                                <button
                                    type="button"
                                    wire:click="agregarDesdeDetalle"
                                    wire:loading.attr="disabled"
                                    wire:target="agregarDesdeDetalle"
                                    class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-bold text-white shadow-sm transition-colors hover:bg-primary/90 disabled:opacity-60"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z"/>
                                    </svg>
                                    Agregar al carrito
                                </button>
                            @else
                                <button
                                    type="button"
                                    disabled
                                    class="min-h-12 w-full cursor-not-allowed rounded-xl bg-slate-100 px-4 text-sm font-bold text-slate-400"
                                >
                                    Agotado
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
