<?php

use App\Events\DeliveryOrderPoolUpdated;
use App\Events\DeliveryPositionUpdated;
use App\Models\DeliveryConfig;
use App\Models\DeliveryPosition;
use App\Models\Empleado;
use App\Models\Entrega;
use App\Models\Pedido;
use App\Models\PedidoStatusLog;
use App\Models\Repartidor;
use App\Models\User;
use App\Models\Venta;
use App\Notifications\ActualizacionEstadoPedidoNotification;
use App\Notifications\DeliveryPedidoAceptadoNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Repartidor', 'guard_name' => 'web']);

    // Primer usuario creado se convierte en Super Admin; se crea un dummy
    // para absorber ese rol y que los demas usuarios queden en niveles bajos.
    User::factory()->create(['email' => 'dummy-setup@test.local']);

    $this->owner = User::factory()->create();

    $this->repartidorUser = User::factory()->create([
        'creator_id' => $this->owner->id,
        'has_explicit_role' => true,
    ]);
    $this->repartidorUser->assignRole('Repartidor');

    $this->repartidor = Repartidor::factory()->create([
        'owner_id' => $this->owner->id,
        'user_id' => $this->repartidorUser->id,
        'estado' => 'disponible',
        'lat' => -33.45,
        'lng' => -70.66,
        'radio_km' => 10,
    ]);

    $this->actingAsRepartidor = function () {
        Sanctum::actingAs($this->repartidorUser);
    };

    $this->crearPedidoPool = function (array $overrides = []) {
        return Pedido::factory()->create(array_merge([
            'owner_id' => $this->owner->id,
            'user_id' => $this->owner->id,
            'estado' => 'preparando',
            'destino_lat' => -33.452,
            'destino_lng' => -70.665,
        ], $overrides));
    };
});

// ============================================================================
// Autenticacion y autorizacion
// ============================================================================

test('delivery endpoints requieren autenticacion', function () {
    $this->getJson('/api/v1/delivery/me')->assertStatus(401);
});

test('delivery endpoints rechazan usuarios sin rol Repartidor', function () {
    $usuario = User::factory()->create();
    Sanctum::actingAs($usuario);

    $this->getJson('/api/v1/delivery/me')->assertStatus(403);
});

test('delivery endpoints rechazan repartidor sin perfil activo', function () {
    $sinPerfil = User::factory()->create([
        'creator_id' => $this->owner->id,
        'has_explicit_role' => true,
    ]);
    $sinPerfil->assignRole('Repartidor');
    Sanctum::actingAs($sinPerfil);

    $this->getJson('/api/v1/delivery/me')->assertStatus(403);
});

// ============================================================================
// POST /location
// ============================================================================

test('location actualiza posicion, guarda historico y emite broadcast', function () {
    ($this->actingAsRepartidor)();

    Event::fake();

    $response = $this->postJson('/api/v1/delivery/location', [
        'lat' => -33.4489,
        'lng' => -70.6693,
    ]);

    $response->assertStatus(200)
        ->assertJson(['success' => true, 'estado' => 'disponible']);

    $this->repartidor->refresh();
    expect((float) $this->repartidor->lat)->toBe(-33.4489);
    expect((float) $this->repartidor->lng)->toBe(-70.6693);
    expect($this->repartidor->last_position_at)->not->toBeNull();

    expect(DeliveryPosition::count())->toBe(1);

    Event::assertDispatched(DeliveryPositionUpdated::class, function ($event) {
        return $event->position->repartidor_id === $this->repartidor->id;
    });
});

test('location valida el rango de coordenadas', function () {
    ($this->actingAsRepartidor)();

    $this->postJson('/api/v1/delivery/location', [
        'lat' => 999,
        'lng' => -70.66,
    ])->assertStatus(422);
});

// ============================================================================
// GET /me
// ============================================================================

test('me devuelve perfil, config del pool y pedido activo', function () {
    DeliveryConfig::factory()->create([
        'owner_id' => $this->owner->id,
        'modo' => 'pool',
    ]);

    $pedido = ($this->crearPedidoPool)([
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
    ]);

    ($this->actingAsRepartidor)();

    $this->getJson('/api/v1/delivery/me')
        ->assertStatus(200)
        ->assertJsonPath('repartidor.estado', 'disponible')
        ->assertJsonPath('repartidor.radio_km', '10.00')
        ->assertJsonPath('config.modo', 'pool')
        ->assertJsonPath('pedido_activo.id', $pedido->id);
});

// ============================================================================
// POST /availability
// ============================================================================

test('availability libera el pedido activo al pasar a ocupado', function () {
    $pedido = ($this->crearPedidoPool)([
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
    ]);

    ($this->actingAsRepartidor)();

    Event::fake();

    $this->postJson('/api/v1/delivery/availability', ['estado' => 'ocupado'])
        ->assertStatus(200)
        ->assertJsonPath('estado', 'ocupado')
        ->assertJsonPath('pedido_liberado', $pedido->id);

    $pedido->refresh();
    expect($pedido->repartidor_id)->toBeNull();
    expect($pedido->hora_aceptado)->toBeNull();
    expect($pedido->pool_entrada_at)->not->toBeNull();

    Event::assertDispatched(DeliveryOrderPoolUpdated::class, fn ($event) => $event->motivo === 'liberado');
});

test('availability no libera pedidos ya en envio', function () {
    $pedido = ($this->crearPedidoPool)([
        'estado' => 'enviado',
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
        'hora_recogido' => now(),
    ]);

    ($this->actingAsRepartidor)();

    $this->postJson('/api/v1/delivery/availability', ['estado' => 'ocupado'])
        ->assertStatus(200);

    $pedido->refresh();
    expect((int) $pedido->repartidor_id)->toBe($this->repartidorUser->id);
});

// ============================================================================
// GET /orders
// ============================================================================

test('me expone el vehículo personal, sus fotos y la capacidad del repartidor', function () {
    Storage::fake('public');
    $foto = 'repartidores/'.$this->owner->id.'/vehiculo/moto.jpg';
    Storage::disk('public')->put($foto, 'contenido');

    $this->repartidor->update([
        'usa_vehiculo_personal' => true,
        'vehiculo_tipo' => 'moto',
        'vehiculo_marca' => 'Honda',
        'vehiculo_modelo' => 'CB 190',
        'vehiculo_anio' => 2022,
        'vehiculo_color' => 'Rojo',
        'vehiculo_patente' => 'AB123CD',
        'vehiculo_capacidad_carga' => 45.5,
        'vehiculo_fotos' => [$foto],
        'capacidad_max' => 3,
    ]);

    ($this->actingAsRepartidor)();

    $this->getJson('/api/v1/delivery/me')
        ->assertOk()
        ->assertJsonPath('repartidor.capacidad_max', 3)
        ->assertJsonPath('repartidor.usa_vehiculo_personal', true)
        ->assertJsonPath('repartidor.vehiculo.usa_vehiculo_personal', true)
        ->assertJsonPath('repartidor.vehiculo.tipo', 'moto')
        ->assertJsonPath('repartidor.vehiculo.marca', 'Honda')
        ->assertJsonPath('repartidor.vehiculo.modelo', 'CB 190')
        ->assertJsonPath('repartidor.vehiculo.anio', 2022)
        ->assertJsonPath('repartidor.vehiculo.color', 'Rojo')
        ->assertJsonPath('repartidor.vehiculo.patente', 'AB123CD')
        ->assertJsonPath('repartidor.vehiculo.capacidad_carga', 45.5)
        ->assertJsonPath('repartidor.vehiculo.capacidad_max', 3)
        ->assertJsonPath('repartidor.vehiculo.fotos.0', \App\Support\RepartidorVehiclePhotos::url($foto));
});

test('me prioriza la foto de la ficha del empleado', function () {
    ($this->actingAsRepartidor)();
    $this->repartidorUser->update(['profile_photo_path' => 'perfil/avatar.jpg']);
    $this->getJson('/api/v1/delivery/me')->assertOk()
        ->assertJsonPath('repartidor.profile_photo_url', asset('storage/perfil/avatar.jpg'));

    Empleado::factory()->create([
        'user_id' => $this->repartidorUser->id,
        'owner_id' => $this->owner->id,
        'foto' => 'empleados/repartidor.jpg',
    ]);

    $this->getJson('/api/v1/delivery/me')->assertOk()
        ->assertJsonPath('repartidor.profile_photo_url', url(Storage::disk('public')->url('empleados/repartidor.jpg')));
});

test('orders coloca primero los pedidos recién publicados aunque se crearan antes', function () {
    ($this->actingAsRepartidor)();
    $nuevo = ($this->crearPedidoPool)(['created_at' => now()->subDay(), 'pool_entrada_at' => now()]);
    $anterior = ($this->crearPedidoPool)(['pool_entrada_at' => now()->subHour()]);
    $reenvio = ($this->crearPedidoPool)(['pool_entrada_at' => now()->subHours(2), 'pool_visible_at' => now()->subMinute()]);

    $this->getJson('/api/v1/delivery/orders')->assertOk()
        ->assertJsonPath('pool.0.id', $nuevo->id)
        ->assertJsonPath('pool.1.id', $reenvio->id)
        ->assertJsonPath('pool.2.id', $anterior->id);
});

test('orders filtra por radio y conserva pedidos sin coordenadas', function () {
    ($this->crearPedidoPool)(); // -33.452,-70.665 ~ 0.5km
    ($this->crearPedidoPool)([
        'destino_lat' => -33.05,
        'destino_lng' => -70.9,
    ]); // ~49km, fuera del radio de 10km
    ($this->crearPedidoPool)([
        'destino_lat' => null,
        'destino_lng' => null,
    ]); // sin coordenadas, no puede calcularse distancia

    ($this->actingAsRepartidor)();

    $response = $this->getJson('/api/v1/delivery/orders')
        ->assertStatus(200);

    $pool = $response->json('pool');
    expect($pool)->toHaveCount(2);
    $distancias = collect($pool)->pluck('distancia_km');
    expect($distancias->containsStrict(null))->toBeTrue()
        ->and($distancias->filter(fn ($km) => $km !== null)->sole())->toBeLessThan(10);
});

test('orders incluye los pedidos activos del repartidor', function () {
    $pedidoActivo = ($this->crearPedidoPool)([
        'estado' => 'enviado',
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
        'hora_recogido' => now(),
    ]);

    ($this->actingAsRepartidor)();

    $this->getJson('/api/v1/delivery/orders')
        ->assertStatus(200)
        ->assertJsonPath('pedidos_activos.0.id', $pedidoActivo->id);
});

test('orders oculta el pool cuando el modo de asignacion es manual', function () {
    DeliveryConfig::factory()->create([
        'owner_id' => $this->owner->id,
        'modo' => 'manual',
    ]);

    ($this->crearPedidoPool)();

    ($this->actingAsRepartidor)();

    $this->getJson('/api/v1/delivery/orders')
        ->assertStatus(200)
        ->assertJsonCount(0, 'pool');
});

test('orders muestra una entrega publicada expresamente en la bolsa en modo manual', function () {
    DeliveryConfig::factory()->create([
        'owner_id' => $this->owner->id,
        'modo' => 'manual',
    ]);
    ($this->crearPedidoPool)();
    $published = ($this->crearPedidoPool)();
    Entrega::factory()->create([
        'owner_id' => $this->owner->id,
        'pedido_id' => $published->id,
        'estado' => 'pendiente',
        'estado_asignacion' => 'libre',
        'conductor_id' => null,
        'repartidor_id' => null,
    ]);

    ($this->actingAsRepartidor)();

    $this->getJson('/api/v1/delivery/orders')
        ->assertOk()
        ->assertJsonCount(1, 'pool')
        ->assertJsonPath('pool.0.id', $published->id);
});

// ============================================================================
// POST /orders/{pedido}/accept
// ============================================================================

test('accept asigna el pedido y lo muestra en activos sin cambiar su estado', function (string $estado) {
    $pedido = ($this->crearPedidoPool)(['estado' => $estado]);

    ($this->actingAsRepartidor)();

    Event::fake();
    Notification::fake();

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/accept")
        ->assertStatus(200)
        ->assertJsonPath('pedido.repartidor_id', $this->repartidorUser->id);

    $pedido->refresh();
    expect((int) $pedido->repartidor_id)->toBe($this->repartidorUser->id);
    expect($pedido->estado)->toBe($estado);
    expect($pedido->hora_aceptado)->not->toBeNull();

    $this->getJson('/api/v1/delivery/orders')
        ->assertSuccessful()
        ->assertJsonCount(0, 'pool')
        ->assertJsonPath('pedidos_activos.0.id', $pedido->id)
        ->assertJsonPath('pedidos_activos.0.estado', $estado);

    Event::assertDispatched(DeliveryOrderPoolUpdated::class, fn ($event) => $event->motivo === 'aceptado');
    Notification::assertSentTo($this->owner, DeliveryPedidoAceptadoNotification::class);
})->with(['pendiente', 'preparando']);

test('accept rechaza la doble aceptacion del mismo pedido', function () {
    $pedido = ($this->crearPedidoPool)();

    ($this->actingAsRepartidor)();

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/accept")->assertStatus(200);
    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/accept")
        ->assertStatus(409)
        ->assertJsonPath('message', 'El pedido ya no está disponible en el pool.');
});

test('accept rechaza pedidos fuera del estado del pool', function () {
    $pedido = ($this->crearPedidoPool)(['estado' => 'confirmado']);

    ($this->actingAsRepartidor)();

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/accept")->assertStatus(409);
});

test('accept requiere que el repartidor este disponible', function () {
    $pedido = ($this->crearPedidoPool)();
    $this->repartidor->update(['estado' => 'ocupado']);

    ($this->actingAsRepartidor)();

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/accept")
        ->assertStatus(409)
        ->assertJsonPath('message', 'Debes estar conectado (Online) y disponible para aceptar repartos.');
});

// ============================================================================
// POST /orders/{pedido}/pickup y /delivered
// ============================================================================

test('pickup solo puede ejecutarlo el repartidor asignado', function () {
    $pedido = ($this->crearPedidoPool)();
    $otroRepartidorUser = User::factory()->create([
        'creator_id' => $this->owner->id,
        'has_explicit_role' => true,
    ]);
    $otroRepartidorUser->assignRole('Repartidor');
    Repartidor::factory()->create([
        'owner_id' => $this->owner->id,
        'user_id' => $otroRepartidorUser->id,
        'estado' => 'disponible',
        'lat' => -33.45,
        'lng' => -70.66,
    ]);
    Sanctum::actingAs($otroRepartidorUser);

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/pickup")->assertStatus(403);
});

test('pickup registra el retiro y notifica al comprador', function (string $estado) {
    $cliente = User::factory()->create();
    $pedido = ($this->crearPedidoPool)([
        'estado' => $estado,
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
        'cliente_id' => $cliente->id,
    ]);

    ($this->actingAsRepartidor)();

    Notification::fake();

    $this->getJson('/api/v1/delivery/orders')
        ->assertOk()
        ->assertJsonPath('pedidos_activos.0.estado', $estado)
        ->assertJsonPath('pedidos_activos.0.hora_recogido', null);

    $this->post("/api/v1/delivery/orders/{$pedido->id}/delivered", [
        'foto_entrega' => UploadedFile::fake()->image('entrega.jpg'),
    ], ['Accept' => 'application/json'])->assertConflict();

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/pickup")
        ->assertStatus(200)
        ->assertJsonPath('pedido.estado', 'enviado');

    $pedido->refresh();
    expect($pedido->estado)->toBe('enviado');
    expect($pedido->hora_recogido)->not->toBeNull();

    Notification::assertSentTo($cliente, ActualizacionEstadoPedidoNotification::class);
    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/pickup")->assertConflict();
})->with(['preparando', 'enviado']);

test('delivered solo puede ejecutarlo el repartidor asignado', function () {
    $pedido = ($this->crearPedidoPool)(['estado' => 'enviado']);

    ($this->actingAsRepartidor)();

    $this->post("/api/v1/delivery/orders/{$pedido->id}/delivered", [
        'foto_entrega' => UploadedFile::fake()->image('entrega.jpg'),
    ], ['Accept' => 'application/json'])
        ->assertStatus(403)
        ->assertJsonPath('message', 'Este reparto no está asignado a ti.');
});

test('delivered completa el pedido y libera la disponibilidad', function () {
    Storage::fake('local');
    $cliente = User::factory()->create();
    $pedido = ($this->crearPedidoPool)([
        'estado' => 'enviado',
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
        'hora_recogido' => now(),
        'cliente_id' => $cliente->id,
        'ganancia_repartidor' => 1700,
    ]);
    $this->repartidor->update(['estado' => 'ocupado']);

    ($this->actingAsRepartidor)();

    Notification::fake();

    $this->post("/api/v1/delivery/orders/{$pedido->id}/delivered", [
        'foto_entrega' => UploadedFile::fake()->image('entrega.jpg'),
    ], ['Accept' => 'application/json'])
        ->assertStatus(200)
        ->assertJsonPath('pedido.estado', 'entregado')
        ->assertJsonPath('pedido.ganancia_estimada', 1700);

    $pedido->refresh();
    expect($pedido->estado)->toBe('entregado');
    expect((float) $pedido->ganancia_repartidor)->toBe(1700.0);
    expect($pedido->fecha_entrega)->not->toBeNull();
    expect($pedido->hora_entregado)->not->toBeNull();
    Storage::disk('local')->assertExists($pedido->delivery_photo_path);

    $this->repartidor->refresh();
    expect($this->repartidor->estado)->toBe('disponible');

    Notification::assertSentTo($cliente, ActualizacionEstadoPedidoNotification::class);
});

// ============================================================================
// POST /orders/{pedido}/reject
// ============================================================================

test('reject devuelve el pedido al pool con log y motivo', function () {
    $pedido = ($this->crearPedidoPool)([
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
    ]);

    ($this->actingAsRepartidor)();

    Event::fake();

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/reject", [
        'motivo' => 'Dirección lejana',
    ])->assertStatus(200);

    $pedido->refresh();
    expect($pedido->repartidor_id)->toBeNull();
    expect($pedido->hora_aceptado)->toBeNull();
    expect($pedido->pool_entrada_at)->not->toBeNull();
    expect($pedido->pool_reenvios)->toBe(1);

    $log = PedidoStatusLog::where('pedido_id', $pedido->id)
        ->where('field', 'repartidor')
        ->first();
    expect($log)->not->toBeNull();
    expect($log->from)->toBe((string) $this->repartidorUser->id);
    expect($log->to)->toBe('pool');
    expect($log->motivo)->toBe('Dirección lejana');

    Event::assertDispatched(DeliveryOrderPoolUpdated::class, fn ($event) => $event->motivo === 'rechazado');
});

test('reject no puede ejecutarlo un repartidor distinto al asignado', function () {
    $otroRepartidorUser = User::factory()->create([
        'creator_id' => $this->owner->id,
        'has_explicit_role' => true,
    ]);
    $otroRepartidorUser->assignRole('Repartidor');
    Repartidor::factory()->create([
        'owner_id' => $this->owner->id,
        'user_id' => $otroRepartidorUser->id,
        'estado' => 'disponible',
    ]);

    $pedido = ($this->crearPedidoPool)([
        'repartidor_id' => $this->repartidorUser->id,
        'hora_aceptado' => now(),
    ]);

    Sanctum::actingAs($otroRepartidorUser);

    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/reject")->assertStatus(403);
});

// ============================================================================
// Aislamiento multi-tenant
// ============================================================================

test('los pedidos quedan aislados por tenant', function () {
    $otroOwner = User::factory()->create();
    $otroRepartidorUser = User::factory()->create([
        'creator_id' => $otroOwner->id,
        'has_explicit_role' => true,
    ]);
    $otroRepartidorUser->assignRole('Repartidor');
    Repartidor::factory()->create([
        'owner_id' => $otroOwner->id,
        'user_id' => $otroRepartidorUser->id,
        'estado' => 'disponible',
    ]);

    $pedidoAjeno = ($this->crearPedidoPool)();

    Sanctum::actingAs($otroRepartidorUser);

    $this->getJson('/api/v1/delivery/orders')
        ->assertStatus(200)
        ->assertJsonCount(0, 'pool');

    $this->postJson("/api/v1/delivery/orders/{$pedidoAjeno->id}/accept")
        ->assertStatus(403)
        ->assertJsonPath('message', 'Este pedido está reservado para la flota interna de la empresa.');
});

// ============================================================================
// GET/POST /reports (reportes viales) — evita ReflectionException y cierre del APK
// ============================================================================

test('road reports index requiere autenticacion', function () {
    $this->getJson('/api/v1/delivery/reports')->assertStatus(401);
});

test('road reports index devuelve lista vacia sin causar error de controlador', function () {
    ($this->actingAsRepartidor)();

    $this->getJson('/api/v1/delivery/reports')
        ->assertStatus(200)
        ->assertJsonStructure(['reports']);
});

test('road reports store crea un reporte vial y lo devuelve', function () {
    ($this->actingAsRepartidor)();

    $response = $this->postJson('/api/v1/delivery/reports', [
        'type' => 'accidente',
        'lat' => -33.4489,
        'lng' => -70.6693,
        'descripcion' => 'Choque múltiple en la calzada.',
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('report.type', 'accidente')
        ->assertJsonPath('report.lat', -33.4489)
        ->assertJsonPath('report.lng', -70.6693)
        ->assertJsonPath('report.descripcion', 'Choque múltiple en la calzada.');

    expect($response->json('report.id'))->not->toBeNull();
});

test('road reports store rechaza coordenadas invalidas', function () {
    ($this->actingAsRepartidor)();

    $this->postJson('/api/v1/delivery/reports', [
        'type' => 'accidente',
        'lat' => 999,
        'lng' => -70.6693,
    ])->assertStatus(422);
});

test('la oferta de venta se retira, mejora y queda protegida al aceptarla desde la apk', function () {
    foreach (['viewAny', 'create', 'edit', 'delete'] as $action) {
        $this->owner->givePermissionTo(Permission::findOrCreate('flota.entregas.'.$action));
    }
    $this->actingAs($this->owner);
    $venta = Venta::factory()->for($this->owner, 'user')->create(['owner_id' => $this->owner->id, 'estado' => 'pendiente']);
    $this->post(route('entregas.store'), ['venta_id' => $venta->id, 'estado_asignacion' => 'libre', 'estado' => 'pendiente', 'direccion' => 'Calle 1', 'ganancia_repartidor' => 1800])->assertSessionHasNoErrors();
    $pedido = Entrega::where('venta_id', $venta->id)->sole()->pedido;
    $url = route('entregas.pool.resend', $pedido->id);
    $this->patch(route('entregas.pool.update', $pedido->id), ['direccion' => 'Calle 2'])->assertSessionHasNoErrors();
    expect($pedido->fresh()->direccion_cliente)->toBe('Calle 2');
    $this->post($url, ['ganancia_repartidor' => 1800])->assertSessionHasErrors('ganancia_repartidor');
    $this->delete(route('entregas.pool.destroy', $pedido->id))->assertRedirect();
    $this->patch(route('entregas.update', $pedido->entrega), ['estado' => 'pendiente', 'notas' => 'Portón verde', 'estado_asignacion' => 'libre'])->assertSessionHasNoErrors();
    expect($pedido->fresh()->pool_bloqueado)->toBeTruthy();
    ($this->actingAsRepartidor)();
    $this->getJson('/api/v1/delivery/orders')->assertOk()->assertJsonMissing(['numero_pedido' => $pedido->numero_pedido]);
    $this->actingAs($this->owner, 'web');
    Event::fake([DeliveryOrderPoolUpdated::class]);
    $this->post($url, ['ganancia_repartidor' => 2400])->assertSessionHasNoErrors();
    Event::assertDispatched(DeliveryOrderPoolUpdated::class);
    expect((int) $pedido->fresh()->ganancia_repartidor)->toBe(2400);
    $this->get(route('entregas.index', ['tab' => 'pool', 'pool_search' => $venta->numero]))->assertInertia(fn ($page) => $page->where('pool_offers.data.0.estado', 'En espera')->where('pool_offers.data.0.pago', 2400));
    ($this->actingAsRepartidor)();
    $this->getJson('/api/v1/delivery/orders')->assertOk()->assertJsonFragment(['numero_pedido' => $pedido->numero_pedido, 'ganancia_estimada' => 2400]);
    $this->postJson("/api/v1/delivery/orders/{$pedido->id}/accept")->assertOk();
    $this->actingAs($this->owner, 'web');
    $this->get(route('entregas.index'))->assertInertia(fn ($page) => $page->where('pool_offers.data.0.estado', 'Aceptada')->where('pool_offers.data.0.editable', false));
    $this->post($url, ['ganancia_repartidor' => 3000])->assertSessionHasErrors('oferta');
    $this->delete(route('entregas.pool.destroy', $pedido->id))->assertSessionHasErrors('oferta');
});
