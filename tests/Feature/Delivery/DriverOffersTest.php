<?php

use App\Models\DriverOrderOffer;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    Role::firstOrCreate(['name' => 'Repartidor', 'guard_name' => 'web']);
    User::factory()->create(['email' => 'dummy-setup@test.local']);

    // Empresa vendedora del pedido marketplace.
    $this->seller = User::factory()->create();

    // Freelancer independiente (su owner_id es él mismo).
    $this->driverUser = User::factory()->create([
        'has_explicit_role' => true,
    ]);
    $this->driverUser->forceFill(['owner_id' => $this->driverUser->id])->save();
    $this->driverUser->assignRole('Repartidor');

    $this->driver = Repartidor::factory()->create([
        'owner_id' => $this->driverUser->id,
        'user_id' => $this->driverUser->id,
        'driver_type' => Repartidor::TYPE_FREELANCER,
        'approval_status' => Repartidor::APPROVAL_APPROVED,
        'is_online' => true,
        'estado' => 'disponible',
        'lat' => -33.45,
        'lng' => -70.66,
        'radio_km' => 10,
    ]);

    $this->pedido = Pedido::factory()->create([
        'owner_id' => $this->seller->id,
        'user_id' => $this->seller->id,
        'estado' => 'preparando',
        'dispatch_mode' => Pedido::DISPATCH_MARKETPLACE,
        'destino_lat' => -33.452,
        'destino_lng' => -70.665,
        'direccion_cliente' => 'Calle 123',
        'repartidor_id' => null,
        'hora_aceptado' => null,
        'pool_bloqueado' => false,
        'pool_visible_at' => null,
    ]);
});

test('un freelancer ve y acepta una oferta marketplace de otra empresa', function () {
    Sanctum::actingAs($this->driverUser);

    $response = $this->getJson('/api/v1/driver/offers')->assertOk();
    $response->assertJsonCount(1, 'offers');

    $offerId = $response->json('offers.0.offer_id');
    expect($offerId)->not->toBeNull();

    $this->postJson("/api/v1/driver/offers/{$offerId}/respond", ['action' => 'accept'])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect((int) $this->pedido->fresh()->repartidor_id)->toBe($this->driverUser->id);
});

test('un freelancer puede tomar desde el pool un pedido marketplace de otra empresa',
    function () {
        Sanctum::actingAs($this->driverUser);

        $this->postJson("/api/v1/delivery/orders/{$this->pedido->id}/accept")
            ->assertOk()
            ->assertJsonPath('success', true);

        expect((int) $this->pedido->fresh()->repartidor_id)->toBe($this->driverUser->id);
    });

test('tomar un pedido del pool cancela las ofertas pendientes de otras empresas',
    function () {
        $otroUser = User::factory()->create(['has_explicit_role' => true]);
        $otroUser->forceFill(['owner_id' => $otroUser->id])->save();
        $otroUser->assignRole('Repartidor');
        $otroRepartidor = Repartidor::factory()->create([
            'owner_id' => $otroUser->id,
            'user_id' => $otroUser->id,
            'driver_type' => Repartidor::TYPE_FREELANCER,
            'approval_status' => Repartidor::APPROVAL_APPROVED,
            'is_online' => true,
            'estado' => 'disponible',
        ]);

        $oferta = DriverOrderOffer::create([
            'owner_id' => $this->seller->id,
            'pedido_id' => $this->pedido->id,
            'repartidor_id' => $otroRepartidor->id,
            'status' => DriverOrderOffer::STATUS_PENDING,
            'distancia_km' => 1,
            'ganancia_estimada' => 2000,
            'expires_at' => now()->addSeconds(45),
        ]);

        Sanctum::actingAs($this->driverUser);
        $this->postJson("/api/v1/delivery/orders/{$this->pedido->id}/accept")
            ->assertOk();

        expect($oferta->fresh()->status)->toBe(DriverOrderOffer::STATUS_CANCELLED);
    });
