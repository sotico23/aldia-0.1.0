<?php

use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\DeliveryRate;
use App\Models\Inventario;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\PublicProfile;
use App\Models\Repartidor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function eatsStore(array $overrides = []): PublicProfile
{
    $owner = User::factory()->create();

    return PublicProfile::factory()->create(array_merge([
        'user_id' => $owner->id,
        'owner_id' => $owner->getOwnerId(),
        'slug' => 'tienda-eats',
        'title' => 'Tienda Eats',
        'is_active' => true,
    ], $overrides));
}

function eatsProduct(PublicProfile $store, array $overrides = []): Producto
{
    return Producto::factory()->create(array_merge([
        'user_id' => $store->user_id,
        'owner_id' => $store->owner_id,
        'public_profile_id' => $store->id,
        'nombre' => 'Pizza Eats',
        'precio_venta' => 10000,
        'activo' => true,
        'mostrar_en_perfil' => true,
    ], $overrides));
}

test('the stores endpoint only returns active shops even for an authenticated buyer', function () {
    $store = eatsStore();
    eatsStore(['slug' => 'tienda-cerrada', 'is_active' => false]);

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/marketplace/stores')
        ->assertOk()
        ->assertJsonCount(1, 'stores')
        ->assertJsonPath('stores.0.slug', $store->slug)
        ->assertJsonPath('stores.0.title', 'Tienda Eats');
});

test('the products endpoint exposes the live storefront set and filters it', function () {
    $store = eatsStore();
    eatsProduct($store, ['nombre' => 'Pizza Margarita']);
    eatsProduct($store, ['nombre' => 'Empanada de pino', 'public_profile_id' => null]);
    eatsProduct(eatsStore(['slug' => 'otra-tienda']), ['nombre' => 'Producto ajeno']);

    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/marketplace/stores/tienda-eats/products')
        ->assertOk()
        ->assertJsonCount(2, 'productos')
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/v1/marketplace/stores/tienda-eats/products?search=pizza')
        ->assertOk()
        ->assertJsonCount(1, 'productos')
        ->assertJsonPath('productos.0.nombre', 'Pizza Margarita');
});

test('the store detail returns categories, warehouses and stock', function () {
    $store = eatsStore();
    $category = Categoria::factory()->create([
        'user_id' => $store->user_id,
        'owner_id' => $store->owner_id,
        'public_profile_id' => $store->id,
        'nombre' => 'Pizzas',
        'activo' => true,
    ]);
    $warehouse = Almacen::factory()->create([
        'user_id' => $store->user_id,
        'owner_id' => $store->owner_id,
        'activo' => true,
    ]);
    $product = eatsProduct($store, ['categoria_id' => $category->id]);
    Inventario::factory()->create([
        'producto_id' => $product->id,
        'owner_id' => $store->owner_id,
        'almacen_id' => $warehouse->id,
        'cantidad' => 25,
    ]);

    $this->getJson('/api/v1/marketplace/stores/tienda-eats')
        ->assertOk()
        ->assertJsonPath('categorias.0.nombre', 'Pizzas')
        ->assertJsonPath('almacenes.0.id', $warehouse->id);

    $this->getJson('/api/v1/marketplace/stores/tienda-eats/products')
        ->assertOk()
        ->assertJsonPath('productos.0.categoria_nombre', 'Pizzas')
        ->assertJsonPath('productos.0.stock', 25);
});

test('an authenticated buyer can place an order and see it in their list', function () {
    $store = eatsStore();
    $product = eatsProduct($store);
    $buyer = User::factory()->create();
    Sanctum::actingAs($buyer);

    $response = $this->postJson('/api/v1/marketplace/orders', [
        'public_profile_id' => $store->id,
        'nombre_cliente' => 'Camila González',
        'telefono_cliente' => '+56 9 1234 5678',
        'direccion_entrega' => 'Av. Providencia 2321',
        'metodo_pago' => 'Efectivo',
        'items' => [
            ['producto_id' => $product->id, 'cantidad' => 2],
        ],
    ])->assertCreated();

    $response->assertJsonPath('order.total', 20000)
        ->assertJsonPath('order.items.0.cantidad', 2)
        ->assertJsonPath('order.estado', 'pendiente');

    $this->assertDatabaseCount('pedidos', 1);
    $this->assertDatabaseCount('pedido_items', 1);

    $this->getJson('/api/v1/marketplace/orders')
        ->assertOk()
        ->assertJsonCount(1, 'orders')
        ->assertJsonPath('orders.0.store_name', 'Tienda Eats');
});

test('a buyer cannot cancel another buyer order and can cancel their own', function () {
    $store = eatsStore();
    $buyer = User::factory()->create();
    $other = User::factory()->create();
    $order = Pedido::factory()->create([
        'user_id' => $store->user_id,
        'owner_id' => $store->owner_id,
        'public_profile_id' => $store->id,
        'cliente_id' => $buyer->id,
        'estado' => 'pendiente',
    ]);

    Sanctum::actingAs($other);
    $this->postJson("/api/v1/marketplace/orders/{$order->id}/cancel")->assertNotFound();

    Sanctum::actingAs($buyer);
    $this->postJson("/api/v1/marketplace/orders/{$order->id}/cancel")
        ->assertOk()
        ->assertJsonPath('order.estado', 'cancelado');
});

test('the mobile orders list reflects changes made in received orders', function () {
    $store = eatsStore();
    $seller = User::findOrFail($store->user_id);
    $seller->givePermissionTo(Permission::findOrCreate('comercial.oportunidades.viewAny'));
    $buyer = User::factory()->create();
    $order = Pedido::factory()->create([
        'user_id' => $seller->id,
        'owner_id' => $store->owner_id,
        'public_profile_id' => $store->id,
        'cliente_id' => $buyer->id,
        'estado' => 'pendiente',
    ]);
    Bus::fake();
    Notification::fake();

    foreach (['pendiente', 'confirmado', 'preparando', 'enviado', 'entregado', 'cancelado'] as $estado) {
        $this->actingAs($seller, 'web')
            ->from(route('pedidos-recibidos.show', $order))
            ->put(route('pedidos-recibidos.estado', $order), ['estado' => $estado])
            ->assertRedirect(route('pedidos-recibidos.show', $order))
            ->assertSessionHasNoErrors();

        Sanctum::actingAs($buyer);
        $this->getJson(route('api.marketplace.orders'))
            ->assertOk()
            ->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $order->id)
            ->assertJsonPath('orders.0.estado', $estado);
    }
});

test('Master sees sales metrics and Explore promotes only the three active sales leaders', function () {
    $first = eatsStore(['slug' => 'primera', 'title' => 'Primera']);
    $second = eatsStore(['slug' => 'segunda', 'title' => 'Segunda']);
    $third = eatsStore(['slug' => 'tercera', 'title' => 'Tercera']);
    $unranked = eatsStore(['slug' => 'sin-ventas']);
    $closed = eatsStore(['slug' => 'cerrada', 'is_active' => false]);

    foreach ([[$first, 3], [$second, 2], [$third, 1], [$closed, 4]] as [$store, $count]) {
        $product = eatsProduct($store);
        $orders = Pedido::factory()->count($count)->create([
            'public_profile_id' => $store->id,
            'user_id' => $store->user_id,
            'owner_id' => $store->owner_id,
            'estado' => 'entregado',
        ]);
        foreach ($orders as $order) {
            PedidoItem::create([
                'pedido_id' => $order->id,
                'producto_id' => $product->id,
                'nombre_producto' => $product->nombre,
                'precio_unitario' => 100,
                'cantidad' => 2,
                'subtotal' => 200,
                'owner_id' => $store->owner_id,
            ]);
        }
    }

    Pedido::factory()->create([
        'public_profile_id' => $unranked->id,
        'user_id' => $unranked->user_id,
        'owner_id' => $unranked->owner_id,
        'estado' => 'cancelado',
    ]);

    $marketplace = '/api/v1/marketplace/stores';
    $response = $this->getJson($marketplace)->assertOk()->assertJsonCount(4, 'stores');
    expect(array_column($response->json('stores'), 'slug'))->toBe(['primera', 'segunda', 'tercera', 'sin-ventas']);
    expect(array_column($response->json('stores'), 'featured_rank'))->toBe([1, 2, 3]);
    $response->assertJsonMissingPath('stores.0.delivered_orders');
    $this->getJson($marketplace.'?search=Segunda')->assertOk()
        ->assertJsonCount(1, 'stores')->assertJsonMissingPath('stores.0.featured_rank');

    $endpoint = '/api/v1/shop/master/marketplace';
    $this->getJson($endpoint)->assertUnauthorized();
    $user = User::factory()->create();
    $this->withToken($user->createToken('shop')->plainTextToken)->getJson($endpoint)->assertForbidden();

    $master = User::factory()->create();
    $master->assignRole(Role::findOrCreate('Master', 'web'));
    $result = $this->withToken($master->createToken('shop')->plainTextToken)->getJson($endpoint)
        ->assertOk()
        ->assertJsonPath('registered_stores', 5)
        ->assertJsonPath('active_stores', 4)
        ->assertJsonPath('delivered_orders', 10)
        ->assertJsonPath('featured_stores.2.slug', 'tercera')
        ->assertJsonPath('stores.0.is_active', false)
        ->assertJsonPath('stores.0.delivered_orders', 4);
    expect((float) $result->json('products.0.units'))->toBe(8.0);
});

test('marketplace charges shipping once and applies free shipping only in the configured commune', function () {
    $store = eatsStore();
    $regional = eatsProduct($store, [
        'envio_gratis' => true,
        'envio_gratis_comuna' => 'Ñuñoa',
        'precio_envio' => 3500,
    ]);
    $paid = eatsProduct($store, ['precio_envio' => 1900]);
    Sanctum::actingAs(User::factory()->create());

    foreach (['nunoa' => 1900, 'Maipú' => 3500] as $comuna => $expected) {
        $this->postJson('/api/v1/marketplace/orders', [
            'public_profile_id' => $store->id,
            'nombre_cliente' => 'Cliente',
            'direccion_entrega' => 'Calle 123',
            'comuna' => $comuna,
            'items' => [
                ['producto_id' => $regional->id, 'cantidad' => 2],
                ['producto_id' => $paid->id, 'cantidad' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('order.costo_envio', $expected)
            ->assertJsonPath('order.total', 30000 + $expected);
    }
});

test('warehouse location filters and nearby ordering apply before product pagination', function () {
    $store = eatsStore();
    $near = Almacen::factory()->create([
        'owner_id' => $store->owner_id, 'user_id' => $store->user_id, 'activo' => true,
        'region' => 'Región Metropolitana', 'comuna' => 'Santiago',
        'latitud' => -33.45, 'longitud' => -70.66,
    ]);
    $far = Almacen::factory()->create([
        'owner_id' => $store->owner_id, 'user_id' => $store->user_id, 'activo' => true,
        'region' => 'Valparaíso', 'comuna' => 'Viña del Mar',
        'latitud' => -33.02, 'longitud' => -71.55,
    ]);
    $nearProduct = eatsProduct($store, ['nombre' => 'Z producto cercano']);
    $farProduct = eatsProduct($store, ['nombre' => 'A producto lejano']);
    $outOfStock = eatsProduct($store, ['nombre' => 'B producto agotado']);
    foreach ([[$nearProduct, $near, 2], [$nearProduct, $far, 4], [$farProduct, $far, 10], [$outOfStock, $near, 0]] as [$product, $warehouse, $stock]) {
        Inventario::factory()->create([
            'producto_id' => $product->id,
            'owner_id' => $store->owner_id,
            'almacen_id' => $warehouse->id,
            'cantidad' => $stock,
        ]);
    }

    $endpoint = '/api/v1/marketplace/stores/'.$store->slug;
    $this->getJson($endpoint)->assertOk()->assertJsonFragment([
        'region' => 'Valparaíso', 'comuna' => 'Viña del Mar', 'latitud' => -33.02,
    ]);

    $query = http_build_query(['nearby_warehouse_ids' => [$near->id, $far->id], 'per_page' => 1]);
    $this->getJson($endpoint.'/products?'.$query)->assertOk()
        ->assertJsonPath('productos.0.id', $nearProduct->id);
    $this->getJson($endpoint.'/products?'.$query.'&page=2')->assertOk()
        ->assertJsonPath('productos.0.id', $farProduct->id);

    $query = http_build_query(['region' => 'Región Metropolitana', 'comuna' => 'Santiago', 'almacen_id' => $near->id]);
    $this->getJson($endpoint.'/products?'.$query)->assertOk()
        ->assertJsonCount(1, 'productos')
        ->assertJsonPath('productos.0.id', $nearProduct->id)
        ->assertJsonPath('productos.0.stock', 2);

    $query = http_build_query(['region' => 'Valparaíso', 'comuna' => 'Viña del Mar']);
    $this->getJson($endpoint.'/products?'.$query)->assertOk()
        ->assertJsonCount(2, 'productos')
        ->assertJsonPath('productos.0.id', $farProduct->id);
});

test('Eats cotiza por destino, valida el total y paga el despacho salvo pago manual', function () {
    $store = eatsStore(['pickup_lat' => -33, 'pickup_lng' => -70]);
    $product = eatsProduct($store, ['precio_envio' => 1500]);
    $base = ['owner_id' => $store->owner_id, 'is_active' => true];
    DeliveryRate::create($base + ['calculation_type' => 'comuna', 'commune' => 'Ñuñoa', 'cost' => 3200]);
    DeliveryRate::create($base + ['calculation_type' => 'rango_km', 'km_from' => 0, 'km_to' => 2, 'cost' => 2200]);
    DeliveryRate::create($base + ['calculation_type' => 'valor_fijo_km', 'cost' => 1000]);
    Sanctum::actingAs(User::factory()->create());
    $url = '/api/v1/marketplace/orders';
    $data = ['public_profile_id' => $store->id, 'productos' => [$product->id]];
    $this->postJson($url.'/shipping', $data + ['comuna' => 'nunoa'])->assertOk()->assertJsonPath('costo_envio', 3200);
    $this->postJson($url.'/shipping', $data)->assertOk()->assertJsonPath('requiere_ubicacion', true);
    $this->postJson($url.'/shipping', $data + ['destino_lat' => -33.01, 'destino_lng' => -70])->assertOk()->assertJsonPath('costo_envio', 2200);
    $this->postJson($url.'/shipping', $data + ['destino_lat' => -33.03, 'destino_lng' => -70])->assertOk()->assertJsonPath('costo_envio', 3340);

    $order = $data + ['nombre_cliente' => 'Cliente', 'comuna' => 'Nunoa', 'items' => [['producto_id' => $product->id, 'cantidad' => 2]]];
    $this->postJson($url, $order + ['envio_cotizado' => 0])->assertUnprocessable();
    $this->postJson($url, $order + ['envio_cotizado' => 3200])->assertCreated()->assertJsonPath('order.total', 23200);
    $pedido = Pedido::withoutGlobalScopes()->sole();
    $driver = Repartidor::factory()->make(['comision_pct' => 65]);
    expect($pedido->gananciaPara($driver))->toEqual(3200);
    $pedido->ganancia_repartidor = 4200;
    expect($pedido->gananciaPara($driver))->toEqual(4200);
});

test('Eats permite cotizar antes del login y distingue cobertura de tarifa cero', function () {
    $store = eatsStore();
    $product = eatsProduct($store, ['precio_envio' => 1900]);
    $data = ['public_profile_id' => $store->id, 'productos' => [$product->id], 'comuna' => 'San Miguel'];
    $url = '/api/v1/marketplace/orders/shipping';
    $this->postJson($url, $data)->assertOk()->assertJsonPath('costo_envio', 1900);
    DeliveryRate::create(['owner_id' => $store->owner_id, 'calculation_type' => 'comuna', 'commune' => 'San_Miguel', 'cost' => 0, 'is_active' => true]);
    $this->postJson($url, $data)->assertOk()->assertJsonPath('costo_envio', 0);
    $this->postJson($url, ['comuna' => 'Otra'] + $data)->assertUnprocessable();
});

test('checkout lista comunas activas del comercio con el mismo importe que la cotización', function () {
    $store = eatsStore();
    $product = eatsProduct($store);
    $base = ['owner_id' => $store->owner_id, 'calculation_type' => 'comuna', 'is_active' => true, 'cost' => 4000];
    DeliveryRate::create(['commune' => 'Paine', 'cost' => 6500] + $base);
    DeliveryRate::create(['commune' => 'Padre_Hurtado'] + $base);
    DeliveryRate::create(['commune' => 'Padre Hurtado', 'cost' => 3500] + $base);
    DeliveryRate::create(['commune' => 'Oculta', 'is_active' => false] + $base);
    DeliveryRate::create(['commune' => 'Ajena', 'owner_id' => User::factory()->create()->id] + $base);

    $this->getJson('/api/v1/marketplace/stores/tienda-eats')->assertOk()
        ->assertJsonCount(2, 'delivery_rates')
        ->assertJsonPath('delivery_rates.0.commune', 'Padre Hurtado')
        ->assertJsonPath('delivery_rates.0.cost', 3500)
        ->assertJsonPath('delivery_rates.1.commune', 'Paine')
        ->assertJsonPath('delivery_rates.1.cost', 6500);
    $this->postJson('/api/v1/marketplace/orders/shipping', [
        'public_profile_id' => $store->id, 'productos' => [$product->id], 'comuna' => 'Padre Hurtado',
    ])->assertOk()->assertJsonPath('costo_envio', 3500);
});
