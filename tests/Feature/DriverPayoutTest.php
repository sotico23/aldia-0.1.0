<?php

use App\Models\DeliveryAsignacion;
use App\Models\DriverPayout;
use App\Models\Pedido;
use App\Models\PublicProfile;
use App\Models\Repartidor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    User::factory()->create();
    $this->merchant = User::factory()->create();
    $this->otherMerchant = User::factory()->create();
    $this->courier = User::factory()->create(['creator_id' => $this->merchant->id]);
    $this->driver = Repartidor::factory()->create([
        'owner_id' => $this->merchant->id,
        'user_id' => $this->courier->id,
        'driver_type' => Repartidor::TYPE_EMPLOYEE,
    ]);
    foreach (['flota.entregas.viewAny', 'flota.entregas.edit'] as $permission) {
        Permission::findOrCreate($permission, 'web');
        $this->merchant->givePermissionTo($permission);
        $this->otherMerchant->givePermissionTo($permission);
    }

    $this->order = function (User $owner, array $overrides = []): Pedido {
        return Pedido::factory()->create(array_replace([
            'owner_id' => $owner->id,
            'user_id' => $owner->id,
            'repartidor_id' => $this->courier->id,
            'estado' => 'entregado',
            'hora_entregado' => now()->addSecond(),
            'ganancia_repartidor' => 5000,
        ], $overrides));
    };
    $this->cash = function (): int {
        return $this->postJson('/api/v1/driver/payment-methods', [
            'type' => 'cash', 'label' => 'Retiro en local',
        ])->assertCreated()->json('id');
    };
});

test('reserva por comercio, permite retirar todo, deduplica reintentos y conserva pagos confirmados', function () {
    DB::table('settings')->where('key', 'driver_payout_eligible_from')
        ->update(['value' => now()->toDateTimeString()]);
    $order = ($this->order)($this->merchant);
    ($this->order)($this->merchant, ['hora_entregado' => now()->subDay()]);
    ($this->order)($this->otherMerchant, ['ganancia_repartidor' => 2000]);

    Sanctum::actingAs($this->courier);
    $methodId = ($this->cash)();
    $data = [
        'owner_id' => $this->merchant->id, 'method_id' => $methodId,
        'amount' => 3200, 'request_key' => (string) Str::uuid(),
    ];
    $id = $this->postJson('/api/v1/driver/payouts', $data)->assertCreated()->json('id');
    $this->postJson('/api/v1/driver/payouts', $data)->assertOk()->assertJsonPath('id', $id);
    $this->assertDatabaseHas('driver_payout_items', ['pedido_id' => $order->id, 'amount' => 3200]);
    $this->postJson('/api/v1/driver/payouts', array_replace($data, [
        'request_key' => (string) Str::uuid(), 'amount' => 1801,
    ]))->assertUnprocessable()->assertJsonValidationErrors('amount');

    $this->getJson('/api/v1/driver/payouts')->assertOk()
        ->assertJsonPath('balances.0.available', 1800)
        ->assertJsonPath('balances.1.available', 2000);
    $second = $this->postJson('/api/v1/driver/payouts', array_replace($data, [
        'request_key' => (string) Str::uuid(), 'amount' => null,
    ]))->assertCreated()->json('id');

    $this->actingAs($this->otherMerchant, 'web')->getJson('/entregas/solicitudes-de-pago')
        ->assertOk()->assertJsonCount(0, 'payouts.data');
    $this->patchJson("/entregas/solicitudes-de-pago/{$id}", [
        'status' => 'paid', 'note' => 'Ajeno',
    ])->assertNotFound();

    $this->actingAs($this->merchant, 'web')->getJson('/entregas/solicitudes-de-pago')
        ->assertOk()->assertJsonCount(2, 'payouts.data');
    $this->patchJson("/entregas/solicitudes-de-pago/{$id}", [
        'status' => 'paid', 'note' => 'Recibo 123',
    ])->assertOk();
    $this->patchJson("/entregas/solicitudes-de-pago/{$second}", [
        'status' => 'rejected', 'note' => 'Coordinar nuevo retiro',
    ])->assertOk();
    $this->patchJson("/entregas/solicitudes-de-pago/{$id}", [
        'status' => 'rejected', 'note' => 'No debe devolver el saldo pagado',
    ])->assertUnprocessable();

    Sanctum::actingAs($this->courier);
    $this->getJson('/api/v1/driver/payouts')->assertOk()
        ->assertJsonPath('balances.0.available', 1800)
        ->assertJsonPath('payouts.data.0.status', 'rejected')
        ->assertJsonPath('payouts.data.1.status', 'paid');
});

test('solo Master ve y resuelve solicitudes freelancer y conserva comercio, pedido y destino de pago', function () {
    $this->driver->update(['driver_type' => Repartidor::TYPE_FREELANCER]);
    $profile = PublicProfile::factory()->create(['user_id' => $this->merchant->id, 'title' => 'Tienda del Pool']);
    $order = ($this->order)($this->merchant, ['public_profile_id' => $profile->id]);
    DeliveryAsignacion::registrar($order, $this->courier->id, motivo: 'aceptado_pool');

    Sanctum::actingAs($this->courier);
    $payment = [
        'type' => 'bank', 'label' => 'Cuenta principal',
        'details' => [
            'holder' => 'Titular', 'tax_id' => '12345678-9', 'bank' => 'Banco de prueba',
            'account_type' => 'vista', 'account_number' => '010203',
        ],
    ];
    $this->postJson('/api/v1/driver/payment-methods', ['type' => 'bank', 'label' => 'Sin cuenta'])
        ->assertUnprocessable();
    $method = $this->postJson('/api/v1/driver/payment-methods', $payment)->assertCreated()->json('id');
    $this->postJson('/api/v1/driver/payment-methods', ['type' => 'binance_pay', 'label' => 'Binance', 'details' => ['pay_id' => '12345678']])
        ->assertCreated();
    $id = $this->postJson('/api/v1/driver/payouts', [
        'owner_id' => $this->merchant->id, 'method_id' => $method, 'request_key' => (string) Str::uuid(),
    ])->assertCreated()->json('id');
    $this->assertDatabaseMissing('driver_payouts', ['id' => $id, 'method' => json_encode($payment)]);
    expect(DB::table('driver_payment_methods')->where('id', $method)->value('details'))->not->toContain('010203');

    $payment['details']['account_number'] = '999888';
    $this->putJson("/api/v1/driver/payment-methods/{$method}", $payment)->assertOk();
    $this->deleteJson("/api/v1/driver/payment-methods/{$method}")->assertNoContent();

    $this->actingAs($this->merchant, 'web')->getJson('/entregas/solicitudes-de-pago')
        ->assertOk()->assertJsonCount(0, 'payouts.data');
    $this->patchJson("/entregas/solicitudes-de-pago/{$id}", ['status' => 'paid', 'note' => 'Pago'])
        ->assertNotFound();

    $master = User::factory()->create();
    $master->assignRole(Role::findOrCreate('Master', 'web'));
    $master->givePermissionTo('flota.entregas.viewAny');
    $this->actingAs($master, 'web')->getJson('/entregas/solicitudes-de-pago')
        ->assertOk()
        ->assertJsonPath('payouts.data.0.method.details.account_number', '010203')
        ->assertJsonPath('payouts.data.0.items.0.store_name', 'Tienda del Pool')
        ->assertJsonPath('payouts.data.0.items.0.origin', 'aceptado_pool')
        ->assertJsonPath('payouts.data.0.items.0.order_number', $order->numero_pedido);
    $this->patchJson("/entregas/solicitudes-de-pago/{$id}", ['status' => 'paid', 'note' => 'Operación 42'])
        ->assertOk();
    expect(DriverPayout::findOrFail($id)->resolved_by)->toBe($master->id);
});

test('los métodos se pueden guardar y consultar aunque falte la fecha de activación', function () {
    DB::table('settings')->where('key', 'driver_payout_eligible_from')->delete();
    ($this->order)($this->merchant);
    Sanctum::actingAs($this->courier);

    $method = ($this->cash)();
    $this->getJson('/api/v1/driver/payment-methods')->assertOk()->assertJsonPath('methods.0.id', $method);
    $this->getJson('/api/v1/driver/payouts')->assertOk()
        ->assertJsonPath('eligible_from', null)
        ->assertJsonCount(0, 'balances')
        ->assertJsonPath('methods.0.id', $method);
    $this->postJson('/api/v1/driver/payouts', [
        'owner_id' => $this->merchant->id, 'method_id' => $method, 'request_key' => (string) Str::uuid(),
    ])->assertUnprocessable()->assertJsonValidationErrors('amount');
});

test('un repartidor no puede editar ni utilizar el método de otro', function () {
    Sanctum::actingAs($this->courier);
    $method = ($this->cash)();

    $other = User::factory()->create();
    Repartidor::factory()->create(['user_id' => $other->id, 'owner_id' => $this->merchant->id]);
    Sanctum::actingAs($other);
    $this->getJson('/api/v1/driver/payment-methods')->assertOk()->assertJsonCount(0, 'methods');
    $this->getJson('/api/v1/driver/payouts')->assertOk()->assertJsonCount(0, 'methods');
    $this->putJson("/api/v1/driver/payment-methods/{$method}", ['type' => 'cash', 'label' => 'Ajeno'])
        ->assertNotFound();
    $this->deleteJson("/api/v1/driver/payment-methods/{$method}")->assertNotFound();
    $this->postJson('/api/v1/driver/payouts', [
        'owner_id' => $this->merchant->id, 'method_id' => $method, 'request_key' => (string) Str::uuid(),
    ])->assertNotFound();
});
