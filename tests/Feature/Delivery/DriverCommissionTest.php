<?php

use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Repartidor', 'guard_name' => 'web']);
    User::factory()->create(['email' => 'dummy-setup@test.local']);

    $this->admin = User::factory()->create();
    foreach (['delivery.repartidores.viewAny', 'delivery.repartidores.edit'] as $permission) {
        $this->admin->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }

    // Empresa vendedora del pedido marketplace.
    $this->seller = User::factory()->create();

    $this->driverUser = User::factory()->create([
        'has_explicit_role' => true,
        'creator_id' => $this->admin->id,
    ]);
    $this->driverUser->forceFill(['owner_id' => $this->admin->id])->save();
    $this->driverUser->assignRole('Repartidor');

    $this->driver = Repartidor::factory()->create([
        'owner_id' => $this->admin->id,
        'user_id' => $this->driverUser->id,
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_APPROVED,
        'comision_pct' => 80,
        'is_online' => true,
        'estado' => 'disponible',
        'lat' => -33.45,
        'lng' => -70.66,
        'radio_km' => 10,
    ]);
});

function datosRepartidor(array $extra = []): array
{
    return [
        'estado' => 'disponible',
        'radio_km' => 10,
        'capacidad_max' => 5,
        'comision_pct' => 65,
        ...$extra,
    ];
}

test('el admin puede cambiar la comisión y el panel la muestra', function () {
    $this->actingAs($this->admin)
        ->put(route('repartidores.update', $this->driver), datosRepartidor())
        ->assertRedirect();

    expect((float) $this->driver->fresh()->comision_pct)->toBe(65.0);

    $this->actingAs($this->admin)
        ->get(route('repartidores.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('repartidores.0.comision_pct', 65));
});

test('el panel valida que la comisión esté entre 0 y 100', function () {
    $this->actingAs($this->admin)
        ->put(route('repartidores.update', $this->driver), datosRepartidor(['comision_pct' => 150]))
        ->assertSessionHasErrors('comision_pct');

    expect((float) $this->driver->fresh()->comision_pct)->toBe(80.0);
});

test('la comisión editada llega a la app en /delivery/me y /driver/earnings', function () {
    $this->actingAs($this->admin)
        ->put(route('repartidores.update', $this->driver), datosRepartidor());

    Sanctum::actingAs($this->driverUser);

    $this->getJson('/api/v1/delivery/me')
        ->assertOk()
        ->assertJsonPath('repartidor.comision_pct', 65);

    $this->getJson('/api/v1/driver/earnings')
        ->assertOk()
        ->assertJsonPath('resumen.comision_pct', 65);
});

test('la comisión editada se aplica a nuevas ofertas del pool', function () {
    $this->actingAs($this->admin)
        ->put(route('repartidores.update', $this->driver), datosRepartidor());

    Pedido::factory()->create([
        'owner_id' => $this->seller->id,
        'user_id' => $this->seller->id,
        'estado' => 'preparando',
        'dispatch_mode' => Pedido::DISPATCH_MARKETPLACE,
        'destino_lat' => -33.452,
        'destino_lng' => -70.665,
        'costo_envio' => 1000,
        'ganancia_repartidor' => null,
        'repartidor_id' => null,
        'hora_aceptado' => null,
        'pool_bloqueado' => false,
        'pool_visible_at' => null,
    ]);

    Sanctum::actingAs($this->driverUser);
    $response = $this->getJson('/api/v1/driver/offers')
        ->assertOk()
        ->assertJsonCount(1, 'offers');

    // 65% de un costo de envío de 1000.
    expect((float) $response->json('offers.0.ganancia_estimada'))->toBe(650.0);
});

test('un pedido ya entregado conserva la ganancia congelada al cambiar la comisión',
    function () {
        $pedido = Pedido::factory()->create([
            'owner_id' => $this->admin->id,
            'user_id' => $this->driverUser->id,
            'repartidor_id' => $this->driverUser->id,
            'estado' => 'entregado',
            'hora_entregado' => now(),
            'costo_envio' => 1000,
            'ganancia_repartidor' => 800,
        ]);

        $this->actingAs($this->admin)
            ->put(route('repartidores.update', $this->driver), datosRepartidor());

        Sanctum::actingAs($this->driverUser);
        $this->getJson('/api/v1/driver/earnings')
            ->assertOk()
            ->assertJsonPath('resumen.total_ganado', 800)
            ->assertJsonPath('resumen.comision_pct', 65);
    });

test('master sincroniza la comisión global con perfiles existentes y nuevos', function (float $pct) {
    Role::findOrCreate('Master', 'web');
    $this->admin->assignRole('Master');
    Sanctum::actingAs($this->admin);
    $this->postJson('/api/v1/master/config', ['default_commission_pct' => $pct])->assertOk();
    expect((float) $this->driver->refresh()->comision_pct)->toBe($pct)
        ->and($this->driver->gananciaEstimada(10000))->toEqual(round(100 * $pct));

    $nuevo = Repartidor::factory()->create(['owner_id' => $this->seller->id, 'comision_pct' => null]);
    expect((float) $nuevo->comision_pct)->toBe($pct);
    $this->postJson('/api/v1/master/config', ['default_commission_pct' => 101])->assertUnprocessable();

    Sanctum::actingAs($this->driverUser);
    $this->getJson('/api/v1/delivery/me')->assertOk()->assertJsonPath('repartidor.comision_pct', fn ($v) => (float) $v === $pct);
    $this->postJson('/api/v1/master/config', ['default_commission_pct' => 99])->assertForbidden();
})->with([0.0, 50.25, 100.0]);

test('master muestra flota global, retiros reales, pool visible y entregas por hora de entrega', function () {
    Role::findOrCreate('Master', 'web');
    $this->admin->assignRole('Master');
    Repartidor::factory()->create(['owner_id' => $this->seller->id, 'approval_status' => Repartidor::APPROVAL_PENDING, 'is_online' => false]);
    $base = ['owner_id' => $this->seller->id, 'repartidor_id' => $this->driverUser->id];
    Pedido::factory()->create($base + ['estado' => 'enviado', 'hora_recogido' => now()]);
    Pedido::factory()->create($base + ['estado' => 'enviado', 'hora_recogido' => null]);
    Pedido::factory()->create($base + ['estado' => 'entregado', 'created_at' => today()->subDay(), 'hora_entregado' => now()]);
    Pedido::factory()->create($base + ['estado' => 'entregado', 'hora_entregado' => today()->subDay()]);
    Pedido::factory()->create(['estado' => 'preparando', 'repartidor_id' => null]);
    Pedido::factory()->create(['estado' => 'preparando', 'pool_bloqueado' => true]);
    Sanctum::actingAs($this->admin);
    $this->getJson('/api/v1/master/dashboard')->assertOk()
        ->assertJsonPath('metrics.repartidores.total', 2)
        ->assertJsonPath('metrics.repartidores.online', 1)
        ->assertJsonPath('metrics.repartidores.pendientes', 1)
        ->assertJsonPath('metrics.pedidos.activos', 1)
        ->assertJsonPath('metrics.pedidos.pool', 1)
        ->assertJsonPath('metrics.pedidos.entregas_hoy', 1);
});
