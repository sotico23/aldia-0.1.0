<?php

use App\Models\AutomationExecution;
use App\Models\Cliente;
use App\Models\CommissionRule;
use App\Models\Producto;
use App\Models\SystemIntegration;
use App\Models\User;
use App\Models\Venta;
use App\Services\ClienteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function tenantHeaders(User $owner, ?int $actingUserId = null): array
{
    $headers = [
        'Accept' => 'application/json',
        'Authorization' => 'Bearer '.$owner->api_token,
        'X-Owner-ID' => (string) $owner->id,
    ];

    if ($actingUserId !== null) {
        $headers['X-User-ID'] = (string) $actingUserId;
    }

    return $headers;
}

beforeEach(function () {
    $this->owner = User::factory()->create(['api_token' => Str::random(60)]);
    $this->otherOwner = User::factory()->create(['api_token' => Str::random(60)]);
    $this->employee = User::factory()->create(['creator_id' => $this->owner->id]);
});

// CRITICAL RULE 1: strict tenant isolation, even against owner-scope bypass roles.

test('tenant B cannot read tenant A clients', function () {
    $clienteA = Cliente::factory()->create(['owner_id' => $this->owner->id, 'nombre' => 'Cliente Secreto A']);

    $this->getJson("/api/v1/bot/clientes/{$clienteA->id}", tenantHeaders($this->otherOwner))
        ->assertStatus(404)
        ->assertJsonPath('message', 'Cliente no encontrado.');
});

test('tenant B cannot update or delete tenant A clients', function () {
    $clienteA = Cliente::factory()->create(['owner_id' => $this->owner->id, 'activo' => true]);

    $this->putJson("/api/v1/bot/clientes/{$clienteA->id}", ['nombre' => 'Robado'], tenantHeaders($this->otherOwner))
        ->assertStatus(404);

    $this->deleteJson("/api/v1/bot/clientes/{$clienteA->id}", [], tenantHeaders($this->otherOwner))
        ->assertStatus(404);

    expect($clienteA->fresh()->nombre)->not->toBe('Robado');
    expect($clienteA->fresh()->activo)->toBeTrue();
});

test('a platform (super admin) token resolves context from X-Owner-ID and cannot leak data', function () {
    Cliente::factory()->create(['owner_id' => $this->owner->id, 'nombre' => 'De A']);
    Cliente::factory()->create(['owner_id' => $this->otherOwner->id, 'nombre' => 'De B']);

    // X-Owner-ID of itself: only tenant A data.
    $this->getJson('/api/v1/bot/clientes', tenantHeaders($this->owner))
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.items.0.nombre', 'De A');

    // X-Owner-ID pointing to tenant B: only tenant B data (context resolved per header).
    $headers = tenantHeaders($this->owner);
    $headers['X-Owner-ID'] = (string) $this->otherOwner->id;

    $this->getJson('/api/v1/bot/clientes', $headers)
        ->assertJsonPath('data.total', 1)
        ->assertJsonPath('data.items.0.nombre', 'De B');
});

test('a created client is always assigned to the claimed tenant', function () {
    $this->postJson('/api/v1/bot/clientes', [
        'nombre' => 'Cliente del tenant B',
    ], tenantHeaders($this->otherOwner))
        ->assertStatus(201);

    $cliente = Cliente::first();
    expect($cliente->owner_id)->toBe($this->otherOwner->id);
});

// Regression: ClienteService::buscarClientes must not leak via ungrouped OR clauses.

test('ClienteService::buscarClientes does not leak records across tenants', function () {
    $this->actingAs($this->employee);

    Cliente::factory()->create(['owner_id' => $this->owner->id, 'nombre' => 'Juan Pérez Soto']);
    Cliente::factory()->create(['owner_id' => $this->otherOwner->id, 'nombre' => 'Juan Pérez Gómez']);

    $resultados = (new ClienteService)->buscarClientes('Juan');

    expect($resultados)->toHaveCount(1);
    expect($resultados->first()->owner_id)->toBe($this->owner->id);
});

// CRITICAL RULE 1 (Ventas): tenant isolation over the sales module.

test('tenant B cannot read, update or cancel tenant A sales', function () {
    $ventaA = Venta::factory()->create(['owner_id' => $this->owner->id, 'estado' => 'pendiente']);

    $this->getJson("/api/v1/bot/ventas/{$ventaA->id}", tenantHeaders($this->otherOwner))
        ->assertStatus(404)
        ->assertJsonPath('message', 'Venta no encontrada.');

    $this->putJson("/api/v1/bot/ventas/{$ventaA->id}", ['estado' => 'pagada'], tenantHeaders($this->otherOwner))
        ->assertStatus(404);

    $this->deleteJson("/api/v1/bot/ventas/{$ventaA->id}", [], tenantHeaders($this->otherOwner))
        ->assertStatus(404);

    expect($ventaA->fresh()->estado)->toBe('pendiente');
});

test('a sale created via the bot is always assigned to the claimed tenant', function () {
    $producto = Producto::factory()->create(['owner_id' => $this->otherOwner->id, 'categoria_id' => null]);

    $this->postJson('/api/v1/bot/ventas', [
        'detalles' => [
            ['producto_id' => $producto->id, 'cantidad' => 1, 'precio_unitario' => 500],
        ],
    ], tenantHeaders($this->otherOwner))
        ->assertStatus(201);

    $venta = Venta::first();
    expect($venta->owner_id)->toBe($this->otherOwner->id);
});

test('automation API keys authorize only their own business', function () {
    $key = Str::random(64);
    $this->owner->forceFill(['n8n_api_key' => $key])->save();

    $headers = ['X-API-Key' => $key];
    $this->getJson(route('api.internal.automation.config', $this->owner->id), $headers)->assertOk();
    $this->getJson(route('api.internal.automation.config', $this->otherOwner->id), $headers)->assertForbidden();
});

test('the global automation key requires an allowed business', function () {
    $key = Str::random(64);
    SystemIntegration::create([
        'provider' => 'n8n',
        'base_url' => 'https://n8n.example.test',
        'api_key' => $key,
        'is_active' => true,
    ]);
    config(['services.n8n.allowed_business_ids' => [$this->owner->id]]);

    $headers = ['X-API-Key' => $key];
    $this->getJson(route('api.internal.automation.config', $this->owner->id), $headers)->assertOk();
    $this->getJson(route('api.internal.automation.config', $this->otherOwner->id), $headers)->assertForbidden();
});

test('driver registration requires an invitation to join a business', function () {
    $this->postJson(route('api.v1.driver.register'), [
        'name' => 'Test Driver',
        'email' => 'driver@example.test',
        'password' => 'test-password',
        'password_confirmation' => 'test-password',
        'telefono' => '+56912345678',
        'vehiculo_tipo' => 'moto',
        'owner_id' => $this->otherOwner->id,
    ])->assertUnprocessable()->assertJsonValidationErrors('owner_id');

    $this->assertDatabaseMissing('users', ['email' => 'driver@example.test']);
});

test('workflow completion is authorized for the business of the token', function () {
    $key = Str::random(64);
    $this->owner->forceFill(['n8n_api_key' => $key])->save();

    $this->postJson('/api/internal/webhook/workflow-complete', [
        'business_id' => $this->otherOwner->id,
        'workflow' => 'isolation-check',
        'status' => 'success',
    ], ['X-N8N-TOKEN' => $key])->assertForbidden();

    expect(AutomationExecution::where('workflow', 'isolation-check')->exists())->toBeFalse();
});

test('commission rules use the authenticated business', function () {
    $this->employee->syncRoles([]);
    $this->employee->givePermissionTo([
        Permission::findOrCreate('finanzas.wallets.viewAny'),
        Permission::findOrCreate('finanzas.wallets.edit'),
    ]);

    $this->actingAs($this->employee)->post(route('billeteras.commission-rules.store'), [
        'tenant_id' => $this->otherOwner->id,
        'commission_type' => 'fixed',
        'commission_value' => 1000,
    ])->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(CommissionRule::query()->sole()->tenant_id)->toBe($this->owner->id);
});
