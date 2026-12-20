<?php

namespace App\Services;

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Scopes\OwnerScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MarketplaceDirectory
{
    public function data(Request $request): array
    {
        $search = $request->string('q')->trim()->substr(0, 100)->toString();
        $category = $request->string('category')->trim()->substr(0, 255)->toString();
        $sort = $request->input('sort');
        $sort = in_array($sort, ['asc', 'desc', 'new'], true) ? $sort : 'mix';

        $stores = PublicProfile::withoutGlobalScope(OwnerScope::class)->where('is_active', true)->with('user');
        $slots = DB::table('store_ad_slots')->where('expires_at', '>', now())->orderBy('id')->pluck('public_profile_id')->filter();
        $ads = (clone $stores)->whereKey($slots->all())->get()->sortBy(fn ($store) => $slots->search($store->id))->values();
        $ranking = (clone $stores)->whereNotIn('public_profiles.id', $ads->modelKeys())
            ->select('public_profiles.*')->selectSub(Pedido::withoutGlobalScope(OwnerScope::class)
            ->selectRaw('COUNT(*)')->where('estado', 'entregado')
            ->whereColumn('pedidos.public_profile_id', 'public_profiles.id'), 'sales')
            ->orderByDesc('sales')->orderBy('id')->limit(4)->get();

        $catalog = Producto::withoutGlobalScope(OwnerScope::class)
            ->join('public_profiles as shop', function ($join): void {
                $join->on('shop.owner_id', '=', 'productos.owner_id')->where('shop.is_active', true)
                    ->whereRaw('shop.id = COALESCE(productos.public_profile_id, (SELECT MIN(p.id) FROM public_profiles p WHERE p.owner_id = productos.owner_id AND p.is_active = ?))', [true]);
            })
            ->leftJoin('categorias as cat', function ($join): void {
                $join->on('cat.id', '=', 'productos.categoria_id')->on('cat.owner_id', '=', 'shop.owner_id')
                    ->where('cat.activo', true)->where('cat.mostrar_en_perfil', true)
                    ->where(fn ($q) => $q->whereNull('cat.public_profile_id')->orWhereColumn('cat.public_profile_id', 'shop.id'));
            })
            ->where('productos.activo', true)->where('productos.mostrar_en_perfil', true);
        $categories = (clone $catalog)->whereNotNull('cat.nombre')->distinct()->orderBy('cat.nombre')->pluck('cat.nombre');
        $catalog->select(['productos.id', 'productos.nombre', 'productos.imagen', 'productos.precio_venta', 'cat.nombre as categoria', 'shop.slug', 'shop.title as tienda'])
            ->when($category !== '', fn ($q) => $q->where('cat.nombre', $category))
            ->when($search !== '', fn ($q) => $q->where(fn (Builder $q) => $q->where('productos.nombre', 'like', "%{$search}%")->orWhere('shop.title', 'like', "%{$search}%")->orWhere('cat.nombre', 'like', "%{$search}%")));
        if ($sort === 'mix') {
            $catalog->orderByRaw('ROW_NUMBER() OVER (PARTITION BY shop.id ORDER BY productos.id DESC)');
        } elseif ($sort !== 'new') {
            $catalog->orderBy('productos.precio_venta', $sort);
        }
        $products = $catalog->orderByDesc('productos.id')->paginate(24)->withQueryString()->through(fn ($p) => [
            'id' => $p->id, 'name' => $p->nombre, 'price' => (float) $p->precio_venta, 'store' => $p->tienda, 'slug' => $p->slug,
            'image' => ! $p->imagen ? null : (Str::startsWith($p->imagen, ['https://', 'http://']) ? $p->imagen : asset('storage/'.ltrim($p->imagen, '/'))),
            'category' => $p->categoria,
        ]);

        return [
            'ads' => $ads->map(fn ($store) => $this->card($store)),
            'profiles' => ['data' => $ranking->map(fn ($store) => $this->card($store))],
            'matches' => $search === '' ? [] : (clone $stores)->where('title', 'like', "%{$search}%")->orderBy('title')->limit(10)->get(['id', 'slug', 'title'])->map(fn ($s) => $s->only(['id', 'slug', 'title'])),
            'products' => $products, 'categories' => $categories, 'filters' => ['q' => $search, 'category' => $category, 'sort' => $sort],
        ];
    }

    private function card(PublicProfile $profile): array
    {
        return [
            ...$profile->only(['id', 'title', 'description', 'slug']),
            'ranked' => (int) $profile->sales > 0,
            'user' => [
                'name' => $profile->user?->name, 'ciudad' => $profile->user?->ciudad, 'region' => $profile->user?->region,
                'profile_photo_url' => $profile->user?->profilePhotoUrl(), 'cover_photo_url' => $profile->user?->coverPhotoUrl(),
            ],
        ];
    }
}
