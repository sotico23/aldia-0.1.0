<?php

use App\Events\CommunicationMessageSent;
use App\Events\MensajeEnviado;
use App\Events\MensajesLeidos;
use App\Models\CommunicationMessage;
use App\Models\Pedido;
use App\Models\PublicProfile;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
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
