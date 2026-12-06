<?php

use App\Events\CommunicationMessageSent;
use App\Events\MensajeEnviado;
use App\Events\MensajesLeidos;
use App\Models\CommunicationMessage;
use App\Models\MensajeConversacion;
use App\Models\Pedido;
use App\Models\PublicProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Event::fake([CommunicationMessageSent::class, MensajeEnviado::class, MensajesLeidos::class]);
    Notification::fake();
    $this->seller = User::factory()->create();
    $this->buyer = User::factory()->create();
    $this->seller->givePermissionTo(
        Permission::findOrCreate('comercial.mensajes-marketplace.viewAny'),
        Permission::findOrCreate('comercial.mensajes-marketplace.create'),
    );
    $store = PublicProfile::factory()->create([
        'user_id' => $this->seller->id, 'owner_id' => $this->seller->id,
    ]);
    $this->order = Pedido::factory()->create([
        'user_id' => $this->seller->id, 'owner_id' => $this->seller->id,
        'cliente_id' => $this->buyer->id, 'public_profile_id' => $store->id,
    ]);
});

test('mobile buyers and web sellers read and modify the same order conversation', function () {
    $order = $this->order->id;
    Sanctum::actingAs($this->buyer);
    $this->getJson(route('api.marketplace.order-chats'))->assertOk()
        ->assertJsonPath('data.0.id', $order)->assertJsonPath('data.0.tipo', 'compra');

    $message = $this->postJson(route('api.marketplace.order-messages.store', $order), ['contenido' => '¿Cuándo llega?'])
        ->assertCreated()->json('mensaje.id');
    $conversation = $this->order->conversacion()->sole();
    $this->assertDatabaseHas(CommunicationMessage::class, ['legacy_order_message_id' => $message, 'content' => '¿Cuándo llega?']);

    $this->actingAs($this->seller, 'web')->getJson(route('conversaciones-pedidos.mensajes', $conversation))
        ->assertOk()->assertJsonPath('mensajes.0.contenido', '¿Cuándo llega?');
    $reply = $this->postJson(route('conversaciones-pedidos.enviar', $conversation), ['contenido' => 'Mañana'])
        ->assertCreated()->json('mensaje.id');
    $this->putJson(route('conversaciones-pedidos.editar', [$conversation, $reply]), ['contenido' => 'El viernes'])
        ->assertOk()->assertJsonPath('mensaje.contenido', 'El viernes');

    Sanctum::actingAs($this->seller);
    $this->getJson(route('api.marketplace.order-chats'))->assertOk()->assertJsonPath('data.0.tipo', 'venta');
    Sanctum::actingAs($this->buyer);
    $this->getJson(route('api.marketplace.order-messages.index', $order))
        ->assertOk()->assertJsonPath('mensajes.1.contenido', 'El viernes');
    $this->putJson(route('api.marketplace.order-messages.update', [$order, $message]), ['contenido' => 'Gracias'])
        ->assertOk()->assertJsonPath('mensaje.contenido', 'Gracias');
    $this->assertDatabaseHas(CommunicationMessage::class, ['legacy_order_message_id' => $message, 'content' => 'Gracias']);

    $this->deleteJson(route('api.marketplace.order-messages.destroy', [$order, $reply]))->assertNotFound();
    $this->deleteJson(route('api.marketplace.order-messages.destroy', [$order, $message]))->assertOk();
    $this->assertDatabaseMissing(CommunicationMessage::class, ['legacy_order_message_id' => $message]);
    $this->actingAs($this->seller, 'web')->getJson(route('conversaciones-pedidos.mensajes', $conversation))
        ->assertOk()->assertJsonCount(1, 'mensajes')->assertJsonPath('mensajes.0.id', $reply);
});

test('a nonparticipant cannot open or write to an order chat', function () {
    Sanctum::actingAs(User::factory()->create());
    $this->getJson(route('api.marketplace.order-chats'))->assertOk()->assertJsonCount(0, 'data');
    $this->getJson(route('api.marketplace.order-messages.index', $this->order))->assertNotFound();
    $this->postJson(route('api.marketplace.order-messages.store', $this->order), ['contenido' => 'Mensaje'])->assertNotFound();
    $this->assertDatabaseCount('conversaciones', 0);
});

test('order attachments can be sent without text and read in the sellers web chat', function (string $filename, string $mime, bool $image) {
    $this->freezeTime();
    Storage::fake('public');
    Sanctum::actingAs($this->buyer);

    $response = $this->post(route('api.marketplace.order-messages.store', $this->order), [
        'archivo' => UploadedFile::fake()->create($filename, 12, $mime),
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('mensaje.file_name', $filename)
        ->assertJsonPath('mensaje.is_image', $image);

    Storage::disk('public')->assertExists($response->json('mensaje.file_path'));
    $conversation = $this->order->conversacion()->sole();

    $this->actingAs($this->seller, 'web')->getJson(route('conversaciones-pedidos.mensajes', $conversation))
        ->assertOk()
        ->assertJsonPath('mensajes.0.file_name', $filename)
        ->assertJsonPath('mensajes.0.file_url', $response->json('mensaje.file_url'))
        ->assertJsonPath('mensajes.0.leido', true);
})->with([
    ['Factura PDF.pdf', 'application/pdf', false],
    ['Detalle Word.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', false],
    ['Foto cámara.jpg', 'image/jpeg', true],
]);

test('the mobile chat attachment link streams files without a public storage symlink', function (string $name, string $bytes, string $mime) {
    Storage::fake('public');
    Sanctum::actingAs($this->buyer);
    $upload = $this->post(route('api.marketplace.order-messages.store', $this->order), [
        'archivo' => UploadedFile::fake()->createWithContent($name, $bytes),
    ], ['Accept' => 'application/json'])->assertCreated();
    $id = $upload->json('mensaje.id');
    $url = $upload->json('mensaje.file_url');

    expect(parse_url($url, PHP_URL_PATH))->toBe("/api/v1/marketplace/order-message-attachments/{$id}");

    auth()->forgetGuards();
    $response = $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', $mime)
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline;')
        ->and($response->streamedContent())->toBe($bytes);

    $this->get(route('api.marketplace.order-messages.attachment', $id))->assertForbidden();
    $this->get($url.'&extra=changed')->assertForbidden();
    $this->travel(11)->minutes();
    $this->get($url)->assertForbidden();
})->with([
    ['factura.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF", 'application/pdf'],
    ['foto.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a/rkAAAAASUVORK5CYII='), 'image/png'],
]);

test('the order chat rejects attachments outside the supported formats', function () {
    Storage::fake('public');
    Sanctum::actingAs($this->buyer);
    $this->post(route('api.marketplace.order-messages.store', $this->order), [
        'archivo' => UploadedFile::fake()->create('archivo.html', 1, 'text/html'),
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('archivo');
    $this->assertDatabaseCount('mensajes_conversacion', 0);
});

test('the mobile chat still returns its history if recording a read receipt fails', function () {
    $conversation = $this->order->ensureOrderConversation();
    $conversation->mensajes()->create([
        'owner_id' => $this->seller->id,
        'sender_id' => $this->seller->id,
        'receiver_id' => $this->buyer->id,
        'contenido' => 'Te envié el documento.',
        'file_path' => 'chat/factura.pdf',
    ]);

    Event::listen('eloquent.updating: '.MensajeConversacion::class, function () {
        throw new QueryException('sqlite', 'update receipt', [], new RuntimeException('Read receipt unavailable'));
    });

    Sanctum::actingAs($this->buyer);
    $this->getJson(route('api.marketplace.order-messages.index', $this->order))
        ->assertOk()
        ->assertJsonPath('mensajes.0.contenido', 'Te envié el documento.')
        ->assertJsonPath('mensajes.0.file_name', 'factura.pdf')
        ->assertJsonPath('mensajes.0.leido', false);
});
