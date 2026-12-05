<?php

use App\Events\NotificationCreated;
use App\Models\Almacen;
use App\Models\Empleado;
use App\Models\Inventario;
use App\Models\Notification;
use App\Models\Producto;
use App\Models\User;
use App\Notifications\NuevaVentaPosNotification;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

test('una notificación persistida publica NotificationCreated en el canal del usuario', function () {
    $user = User::factory()->create();

    Event::fake([NotificationCreated::class]);

    Notification::create([
        'id' => (string) Str::uuid(),
        'type' => NuevaVentaPosNotification::class,
        'notifiable_type' => (new User)->getMorphClass(),
        'notifiable_id' => $user->id,
        'data' => [
            'title' => 'Nueva venta POS #POS-1',
            'titulo' => 'Nueva venta POS #POS-1',
            'message' => 'Se registró una venta por $10.000.',
            'tipo' => 'nueva_venta_pos',
        ],
    ]);

    Event::assertDispatched(
        NotificationCreated::class,
        fn (NotificationCreated $event) => $event->broadcastOn()[0]->name === 'private-notifications.'.$user->id
            && $event->broadcastWith()['type'] === 'notification.created'
            && $event->broadcastWith()['title'] === 'Nueva venta POS #POS-1',
    );
});

test('una venta POS notifica al dueño y emite el evento en tiempo real', function () {
    $owner = User::factory()->create();
    $owner->syncRoles([]);

    foreach (['ventas.pos.viewAny', 'ventas.pos.create'] as $permiso) {
        $owner->givePermissionTo(Permission::firstOrCreate([
            'name' => $permiso,
            'guard_name' => 'web',
        ]));
    }

    $ownerId = $owner->getOwnerId();
    $almacen = Almacen::factory()->create(['owner_id' => $ownerId]);
    $producto = Producto::factory()->create([
        'owner_id' => $ownerId,
        'categoria_id' => null,
        'precio_venta' => 10000,
        'precio_compra' => 3000,
    ]);
    Inventario::factory()->create([
        'producto_id' => $producto->id,
        'almacen_id' => $almacen->id,
        'owner_id' => $ownerId,
        'cantidad' => 100,
    ]);
    $empleado = Empleado::factory()->create([
        'owner_id' => $ownerId,
        'user_id' => $owner->id,
        'creator_id' => $owner->id,
        'estado' => 'activo',
    ]);

    Event::fake([NotificationCreated::class]);

    $this->actingAs($owner)
        ->post(route('pos.store'), [
            'cliente_id' => '',
            'empleado_id' => $empleado->id,
            'metodo_pago' => 'tarjeta',
            'tipo_documento' => 'boleta',
            'items' => [
                [
                    'producto_id' => $producto->id,
                    'cantidad' => 1,
                    'precio' => $producto->precio_venta,
                ],
            ],
            'subtotal' => $producto->precio_venta,
            'iva' => 1900,
            'total' => $producto->precio_venta + 1900,
            'almacen_id' => $almacen->id,
        ])
        ->assertRedirect();

    expect($owner->notifications()->where('type', NuevaVentaPosNotification::class)->count())->toBe(1);

    Event::assertDispatched(
        NotificationCreated::class,
        fn (NotificationCreated $event) => $event->broadcastOn()[0]->name === 'private-notifications.'.$owner->id
            && str_contains($event->broadcastWith()['title'], 'Nueva venta POS'),
    );
});
