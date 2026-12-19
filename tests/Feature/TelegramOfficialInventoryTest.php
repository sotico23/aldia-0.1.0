<?php

use App\Jobs\ProcessTelegramSalesEvent;
use App\Models\Almacen;
use App\Models\Categoria;
use App\Models\ChannelLink;
use App\Models\Inventario;
use App\Models\InventoryMovement;
use App\Models\Producto;
use App\Models\SystemIntegration;
use App\Models\User;
use App\Services\TelegramInventoryCommands;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config([
        'services.telegram_sales.webhook' => 'https://n8n.example.test/webhook/official',
        'services.telegram_sales.secret' => 'mock-relay',
        'services.telegram_sales.official' => true,
        'services.telegram_sales.stores' => [],
    ]);
    SystemIntegration::create([
        'provider' => 'telegram', 'is_active' => true, 'telegram_bot_token' => '555:staging-only',
        'telegram_webhook_secret' => 'staging-signature',
    ]);
    Http::preventStrayRequests();
    Queue::fake();
});

function officialInventoryActor(int $chat, bool $canWrite = true): User
{
    $actor = User::factory()->create(['is_active' => true]);
    $role = Role::findOrCreate('Bot inventory tester');
    $role->update(['level' => 2]);
    $actor->assignRole($role);
    foreach (['comercial.productos', 'comercial.categorias', 'inventario.almacenes', 'inventario.inventarios'] as $prefix) {
        foreach ($canWrite ? ['viewAny', 'create', 'edit', 'delete'] : ['viewAny'] as $suffix) {
            $actor->givePermissionTo(Permission::findOrCreate("{$prefix}.{$suffix}"));
        }
    }

    ChannelLink::create([
        'owner_id' => $actor->getOwnerId(), 'linked_by_user_id' => $actor->id,
        'channel' => 'telegram', 'bot_scope' => 'global', 'external_id' => (string) $chat, 'linked_at' => now(),
    ]);

    return $actor;
}

test('el webhook oficial mantiene el comando y separa chats conocidos de chats sin vínculo', function () {
    $actor = officialInventoryActor(101);
    Http::fake(['api.telegram.org/bot555:staging-only/sendMessage' => Http::response(['ok' => true])]);
    $url = route('webhooks.telegram.global');
    $update = fn (int $id, int $chat, string $text): array => [
        'update_id' => $id, 'message' => ['text' => $text, 'chat' => ['id' => $chat, 'type' => 'private'], 'from' => ['id' => $chat]],
    ];
    $signature = ['X-Telegram-Bot-Api-Secret-Token' => 'staging-signature'];
    $this->postJson($url, $update(1, 101, '/stock Café'))->assertForbidden();
    $this->postJson($url, $update(1, 404, '/start'), $signature)->assertOk();
    Queue::assertNothingPushed();
    Http::assertSent(fn ($request) => str_contains($request['text'], '📦 RedCliente — Inventario')
        && str_contains($request['text'], 'Vincula este chat'));

    $this->postJson($url, $update(1, 101, '/stock@RedClienteBot Café'), $signature)->assertOk();
    $event = Queue::pushed(ProcessTelegramSalesEvent::class)->sole()->event;
    expect($event)->toMatchArray(['store_id' => $actor->getOwnerId(), 'user_id' => $actor->id,
        'action' => 'inventory', 'query' => '/stock@RedClienteBot Café']);
});

test('los listados de Telegram leen el catálogo actual de la tienda vinculada', function () {
    $actor = officialInventoryActor(101, false);
    $other = officialInventoryActor(202, false);
    $commands = app(TelegramInventoryCommands::class);
    $product = Producto::factory()->create(['owner_id' => $actor->getOwnerId(), 'nombre' => 'Producto inicial']);
    $foreign = Producto::factory()->create(['owner_id' => $other->getOwnerId()]);
    $category = Categoria::factory()->create(['owner_id' => $actor->getOwnerId(), 'tipo' => 'producto']);

    expect($commands->run(['query' => '/productos'], $actor))->toContain('Producto inicial')->not->toContain($foreign->codigo);
    $product->update(['nombre' => 'Producto actualizado']);
    expect($commands->run(['query' => '/productos'], $actor))->toContain('Producto actualizado')->not->toContain('Producto inicial');
    expect($commands->run(['query' => '/categorias'], $actor))->toContain($category->nombre);
});

test('un producto creado desde Telegram aparece en el listado', function () {
    $actor = officialInventoryActor(101);
    $commands = app(TelegramInventoryCommands::class);
    $commands->run(['query' => '/producto crear TG123 | Producto nuevo | 2500 | 0', 'id' => (string) Str::ulid(), 'bot_id' => '555', 'chat_id' => '101', 'store_id' => $actor->getOwnerId(), 'user_id' => $actor->id], $actor);
    expect($commands->run(['query' => '/productos'], $actor))->toContain('TG123');
});

test('el circuito oficial ejecuta CRUD y ajustes bajo el contexto ligado sin cruzar tiendas', function () {
    $owner = officialInventoryActor(101);
    $other = officialInventoryActor(202, false);
    $foreignCategory = Categoria::factory()->create(['owner_id' => $other->id, 'tipo' => 'producto']);
    $foreignWarehouse = Almacen::factory()->create(['owner_id' => $other->id]);
    $foreignProduct = Producto::factory()->create(['owner_id' => $other->id, 'nombre' => 'Café Piloto', 'activo' => true, 'precio_venta' => 9999]);
    Inventario::factory()->create(['owner_id' => $other->id, 'producto_id' => $foreignProduct->id, 'almacen_id' => $foreignWarehouse->id, 'cantidad' => 60]);

    $run = function (string $text, User $actor, int $chat = 101, ?string $id = null): string {
        $ticket = Crypt::encryptString(json_encode([
            'store_id' => $actor->getOwnerId(), 'user_id' => $actor->id, 'chat_id' => (string) $chat,
            'scope' => 'global', 'action' => 'inventory', 'query' => $text, 'bot_id' => '555',
            'id' => $id ?? (string) Str::ulid(), 'expires' => now()->addMinute()->timestamp,
        ], JSON_THROW_ON_ERROR));

        return $this->withToken($ticket)->postJson(route('api.telegram-automation.execute'), ['store_id' => 9999])->assertOk()->json('message');
    };

    foreach (['/start', '/ayuda', '/help', '/otro'] as $help) {
        expect($run($help, $owner))->toContain('📦 RedCliente — Inventario', '/ajustarstock PRODUCTOID | ALMACENID | CANTIDAD');
    }
    expect($run('/producto editar 21 | ABC', $owner))->toContain('Uso:');
    expect($run('/categoria ver '.$foreignCategory->id, $owner))->toContain('no pertenece a tu tienda');
    expect($run('/categoria crear Café | Piloto', $other, 202))->toContain('no tiene permiso');

    $commandId = (string) Str::ulid();
    $created = $run('/categoria crear Piloto | Categoría temporal', $owner, id: $commandId);
    expect($run('/categoria crear Piloto | Categoría temporal', $owner, id: $commandId))->toBe($created);
    $category = Categoria::where('owner_id', $owner->id)->where('nombre', 'Piloto')->sole();
    expect($run('/categoria editar '.$category->id.' | Piloto | Editada', $owner))->toContain('Actualizado');
    expect($run('/categorias', $owner))->toContain('Editada');

    expect($run('/almacen crear Bodega Piloto | Calle 1', $owner))->toContain('Creado');
    $warehouse = Almacen::where('owner_id', $owner->id)->where('nombre', 'Bodega Piloto')->sole();
    expect($run('/almacen editar '.$warehouse->id.' | Bodega Piloto | Calle 2', $owner))->toContain('Actualizado');
    expect($run('/almacen ver '.$warehouse->id, $owner))->toContain('Calle 2');
    expect($run('/almacenes', $owner))->toContain('Bodega Piloto')->not->toContain($foreignWarehouse->nombre);

    expect($run('/producto crear BOT01 | Café Piloto | 2500 | '.$foreignCategory->id, $owner))->toContain('categoría no existe');
    expect($run('/producto crear BOT01 | Café Piloto | 2500 | '.$category->id, $owner))->toContain('Creado');
    $product = Producto::where('owner_id', $owner->id)->where('codigo', 'BOT01')->sole();
    expect($run('/producto editar '.$product->id.' | BOT01 | Café Piloto | 3000 | '.$category->id, $owner))->toContain('Actualizado');
    expect($run('/producto ver '.$product->id, $owner))->toContain('3.000,00');
    expect($run('/productos', $owner))->toContain('BOT01')->not->toContain($foreignProduct->codigo);

    expect($run('/ajustarstock '.$foreignProduct->id.' | '.$warehouse->id.' | 77', $owner))->toContain('no pertenece');
    expect($run('/ajustarstock '.$product->id.' | '.$foreignWarehouse->id.' | 77', $owner))->toContain('no pertenece');
    expect($run('/ajustarstock '.$product->id.' | '.$warehouse->id.' | 12.5', $owner))->toContain('12,50');
    expect($run('/stock Café Piloto', $owner))->toContain('12,50 unidades')->not->toContain('60,00');
    expect($run('/precio Café Piloto', $owner))->toContain('3.000,00', 'Bodega Piloto');
    expect($run('/stock Café Piloto', $other, 202))->toContain('60,00 unidades')->not->toContain('12,50');
    expect($run('/precio Café Piloto', $other, 202))->toContain('9.999,00')->not->toContain('Bodega Piloto');

    expect($run('/producto eliminar '.$product->id, $owner))->toContain('está en uso');
    expect($run('/ajustarstock '.$product->id.' | '.$warehouse->id.' | 0', $owner))->toContain('0,00');
    expect(InventoryMovement::where('owner_id', $owner->id)->where('product_id', $product->id)->count())->toBe(2);
    expect($run('/producto eliminar '.$product->id, $owner))->toContain('Eliminado');
    expect($run('/categoria eliminar '.$category->id, $owner))->toContain('Eliminado');
    $run('/almacen crear Bodega Vacía | Calle 3', $owner);
    $emptyWarehouse = Almacen::where('owner_id', $owner->id)->where('nombre', 'Bodega Vacía')->sole();
    expect($run('/almacen eliminar '.$emptyWarehouse->id, $owner))->toContain('Eliminado');
    $this->assertDatabaseHas('inventarios', ['owner_id' => $other->id, 'producto_id' => $foreignProduct->id, 'cantidad' => 60]);
});
