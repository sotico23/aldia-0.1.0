<?php

use App\Jobs\ProcessTelegramSalesEvent;
use App\Livewire\Ventas\Index;
use App\Models\ChannelCredential;
use App\Models\ChannelLink;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\TelegramSalesAutomation;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

function stagingTelegramStore(string $bot, string $chat): User
{
    $user = User::factory()->create(['is_active' => true]);
    foreach (['comercial.productos.viewAny', 'ventas.ventas.viewAny', 'ventas.ventas.create'] as $permission) {
        $user->givePermissionTo(Permission::findOrCreate($permission));
    }
    ChannelCredential::create([
        'owner_id' => $user->getOwnerId(),
        'telegram_mode' => 'custom',
        'telegram_bot_token' => $bot.':staging',
        'telegram_webhook_key' => 'staging-'.$bot,
        'telegram_webhook_secret' => 'test-secret-'.$bot,
    ]);
    ChannelLink::create([
        'owner_id' => $user->getOwnerId(),
        'channel' => 'telegram',
        'bot_scope' => 'tenant:'.$user->getOwnerId(),
        'external_id' => $chat,
        'linked_by_user_id' => $user->id,
        'linked_at' => now(),
    ]);

    return $user;
}

function stagingTelegramUpdate(int $update, int $chat, array $message): array
{
    return [
        'update_id' => $update,
        'message' => ['chat' => ['id' => $chat, 'type' => 'private'], 'from' => ['id' => $chat], ...$message],
    ];
}

function stagingTelegramTicket(array $event, int $seconds = 180): string
{
    return Crypt::encryptString(json_encode([...$event, 'expires' => now()->addSeconds($seconds)->timestamp], JSON_THROW_ON_ERROR));
}

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    config([
        'services.telegram_sales.webhook' => 'https://automation.example.test/webhook/staging',
        'services.telegram_sales.secret' => 'header-for-staging',
        'services.telegram_sales.official' => false,
    ]);
});

test('el bot de staging consulta solo stock y precio de la tienda vinculada', function () {
    $first = stagingTelegramStore('111', '101');
    $second = stagingTelegramStore('222', '202');
    config(['services.telegram_sales.stores' => [(string) $first->getOwnerId(), (string) $second->getOwnerId()]]);
    foreach ([[$first, 17, 2200], [$second, 52, 9900]] as [$store, $stock, $price]) {
        $product = Producto::factory()->create(['owner_id' => $store->getOwnerId(), 'nombre' => 'Café', 'precio_venta' => $price, 'activo' => true]);
        Inventario::factory()->create(['owner_id' => $store->getOwnerId(), 'producto_id' => $product->id, 'cantidad' => $stock]);
    }

    Http::fake(['api.telegram.org/*/sendMessage' => Http::response(['ok' => true])]);
    $firstUrl = route('webhooks.telegram.tenant', ['key' => 'staging-111']);
    $firstUpdate = stagingTelegramUpdate(1, 101, ['text' => '/stock Café']);
    $this->postJson($firstUrl, $firstUpdate, ['X-Telegram-Bot-Api-Secret-Token' => 'incorrecto'])->assertForbidden();
    $this->postJson($firstUrl, stagingTelegramUpdate(2, 999, ['text' => '/precio Café']), ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret-111'])->assertOk();
    Queue::assertNothingPushed();

    $this->postJson($firstUrl, $firstUpdate, ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret-111'])->assertOk();
    $this->postJson($firstUrl, $firstUpdate, ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret-111'])->assertOk();
    $this->postJson(route('webhooks.telegram.tenant', ['key' => 'staging-222']), stagingTelegramUpdate(1, 202, ['text' => '/precio Café']), ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret-222'])->assertOk();
    Queue::assertPushed(ProcessTelegramSalesEvent::class, 2);

    $endpoint = route('api.telegram-automation.execute');
    $events = Queue::pushed(ProcessTelegramSalesEvent::class)->pluck('event');
    $a = $events->firstWhere('store_id', $first->getOwnerId());
    $b = $events->firstWhere('store_id', $second->getOwnerId());

    $this->postJson($endpoint)->assertUnauthorized();
    $this->withToken(stagingTelegramTicket($a, -1))->postJson($endpoint)->assertUnauthorized();
    $this->withToken(stagingTelegramTicket([...$a, 'user_id' => $second->id]))->postJson($endpoint)->assertForbidden();
    $this->withToken(stagingTelegramTicket($a))->postJson($endpoint, ['store_id' => $second->id])
        ->assertOk()->assertJsonPath('message', 'Stock de Café: 17,00 unidades');
    $this->withToken(stagingTelegramTicket($b))->postJson($endpoint, ['store_id' => $first->id])
        ->assertOk()->assertJsonPath('message', 'Precio de Café: 9.900,00');
});

test('una foto genera un borrador privado y mantiene la confirmación en Ventas', function () {
    $owner = stagingTelegramStore('111', '101');
    $other = stagingTelegramStore('222', '202');
    config([
        'services.telegram_sales.stores' => [(string) $owner->getOwnerId()],
        'services.sale_vision.endpoint' => 'https://models.example.test/api/chat/completions',
        'services.sale_vision.model' => 'vision-staging',
        'services.sale_vision.key' => 'staging-vision-key',
    ]);
    $product = Producto::factory()->create(['owner_id' => $owner->getOwnerId(), 'nombre' => 'Café', 'precio_venta' => 1200, 'activo' => true]);
    Http::fake([
        'api.telegram.org/bot111:staging/getFile*' => Http::response(['result' => ['file_path' => 'photos/test.jpg', 'file_size' => 16]]),
        'api.telegram.org/file/bot111:staging/photos/test.jpg' => Http::response("\xFF\xD8\xFFfake"),
        'models.example.test/api/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => '{"items":[{"query":"Café","cantidad":2},{"query":"Desconocido","cantidad":3}]}']]],
        ]),
    ]);
    $this->postJson(route('webhooks.telegram.tenant', ['key' => 'staging-111']),
        stagingTelegramUpdate(1, 101, ['photo' => [['file_id' => 'photo-1']]]),
        ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret-111'])->assertOk();
    $event = Queue::pushed(ProcessTelegramSalesEvent::class)->sole()->event;
    $endpoint = route('api.telegram-automation.execute');
    $this->withToken(stagingTelegramTicket($event))->postJson($endpoint)
        ->assertOk()->assertJsonPath('message', fn (string $message) => str_contains($message, $event['id']));
    $this->postJson($endpoint)->assertOk();
    Http::assertSentCount(3);
    $this->assertDatabaseCount((new Venta)->getTable(), 0);

    $this->actingAs($other);
    Livewire::withQueryParams(['borrador_bot' => $event['id']])->test(Index::class)->assertSet('formOpen', false);
    $this->actingAs($owner);
    $draftRoute = route('ventas.index', ['borrador_bot' => $event['id']]);
    $this->get($draftRoute, ['X-Inertia' => 'true'])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', $draftRoute);
    Livewire::withQueryParams(['borrador_bot' => $event['id']])->test(Index::class)
        ->assertSet('formOpen', true)
        ->assertSet('form.productos.0.producto_id', (string) $product->id)
        ->assertSet('form.productos.0.cantidad', 2)
        ->assertSet('form.productos.1.producto_id', '');
});

test('n8n recibe una credencial temporal acotada al evento y no recibe el token del bot', function () {
    $owner = stagingTelegramStore('111', '101');
    config(['services.telegram_sales.stores' => [(string) $owner->getOwnerId()]]);
    Http::fake([
        'automation.example.test/webhook/staging' => Http::response(['message' => 'Stock de Café: 17 unidades']),
        'api.telegram.org/bot111:staging/sendMessage' => Http::response(['ok' => true]),
    ]);

    $this->postJson(route('webhooks.telegram.tenant', ['key' => 'staging-111']),
        stagingTelegramUpdate(1, 101, ['text' => '/stock Café']),
        ['X-Telegram-Bot-Api-Secret-Token' => 'test-secret-111'])->assertOk();

    $job = Queue::pushed(ProcessTelegramSalesEvent::class)->sole();
    $job->handle(app(TelegramSalesAutomation::class));

    Http::assertSent(function ($request) use ($owner) {
        if ($request->url() !== 'https://automation.example.test/webhook/staging') {
            return false;
        }
        $claims = json_decode(Crypt::decryptString($request['ticket']), true);

        return $request->hasHeader('X-RedCliente-Webhook', 'header-for-staging')
            && $claims['store_id'] === $owner->getOwnerId()
            && $claims['user_id'] === $owner->id
            && $claims['query'] === 'Café'
            && ! str_contains($request->body(), '111:staging')
            && ! array_key_exists('bot_token', $claims);
    });
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/sendMessage')
        && $request['chat_id'] === '101'
        && $request['text'] === 'Stock de Café: 17 unidades');
});
