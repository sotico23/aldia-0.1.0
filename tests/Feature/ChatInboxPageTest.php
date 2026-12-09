<?php

use App\Livewire\ChatInboxPage;
use App\Models\Cliente;
use App\Models\Conversacion;
use App\Models\Conversation;
use App\Models\Mensaje;
use App\Models\MensajeConversacion;
use App\Models\Message;
use App\Models\PublicProfile;
use App\Models\User;
use Livewire\Livewire;

test('the authenticated inbox preserves the site sidebar and offers a return link', function () {
    $user = User::factory()->create();
    $this->get(route('chat.history'))->assertRedirect(route('login'));

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->get(route('chat.history'))
        ->assertOk()
        ->assertSee('Mensajes del Chat')
        ->assertSee('Volver')
        ->assertSee('No leídos')
        ->assertSeeHtml('id="app-left-sidebar"');
});

test('the inbox lists historical messages from all three sources and filters unread threads', function () {
    $viewer = User::factory()->create(['name' => 'Comprador']);
    $contact = User::factory()->create(['name' => 'Contacto interno', 'creator_id' => $viewer->id]);
    $seller = User::factory()->create(['name' => 'Vendedora']);
    $store = PublicProfile::factory()->create(['user_id' => $seller->id, 'title' => 'Tienda de prueba']);
    $marketplace = Conversation::withoutEvents(fn () => Conversation::create([
        'buyer_id' => $viewer->id,
        'store_profile_id' => $store->id,
    ]));
    Message::withoutEvents(fn () => Message::create([
        'conversation_id' => $marketplace->id,
        'sender_id' => $seller->id,
        'body' => 'Consulta anterior',
        'read_at' => now(),
    ]));
    $order = Conversacion::factory()->create([
        'public_profile_id' => $store->id,
        'comprador_id' => $viewer->id,
        'vendedor_id' => $seller->id,
    ]);
    MensajeConversacion::withoutEvents(fn () => MensajeConversacion::create([
        'conversacion_id' => $order->id,
        'sender_id' => $seller->id,
        'receiver_id' => $viewer->id,
        'contenido' => 'Envio preparado',
        'file_name' => 'comprobante.pdf',
        'file_path' => 'chat/comprobante.pdf',
    ]));
    $direct = Mensaje::withoutEvents(fn () => Mensaje::factory()->create([
        'sender_id' => $contact->id,
        'receiver_id' => $viewer->id,
        'contenido' => 'Mensaje anterior',
        'leido' => false,
    ]));

    $inbox = Livewire::actingAs($viewer)->test(ChatInboxPage::class)
        ->assertSee('Mensaje anterior')
        ->assertSee('Consulta anterior')
        ->assertSee('Envio preparado')
        ->call('setFilter', 'unread')
        ->assertSee('Mensaje anterior')
        ->assertSee('Envio preparado')
        ->assertDontSee('Consulta anterior')
        ->set('search', 'Contacto interno')
        ->assertSee('Mensaje anterior')
        ->assertDontSee('Envio preparado')
        ->call('openThread', 'internal', $contact->id)
        ->assertSee('Mensaje anterior')
        ->assertSet('threadId', $contact->id);

    expect($direct->fresh()->leido)->toBeTrue();

    $inbox->call('closeThread')
        ->assertDontSee('Mensaje anterior')
        ->set('search', '')
        ->call('openThread', 'order', $order->id)
        ->assertSee('comprobante.pdf')
        ->assertSee('/api/v1/marketplace/order-message-attachments/');
});

test('a nonparticipant cannot open a thread or mark it as read', function () {
    $owner = User::factory()->create();
    $participant = User::factory()->create(['creator_id' => $owner->id]);
    $outsider = User::factory()->create();
    $message = Mensaje::factory()->create([
        'sender_id' => $owner->id,
        'receiver_id' => $participant->id,
        'contenido' => 'Conversacion privada',
        'leido' => false,
    ]);

    Livewire::actingAs($outsider)->test(ChatInboxPage::class)
        ->assertDontSee('Conversacion privada')
        ->call('openThread', 'internal', $owner->id)
        ->assertNotFound();

    expect($message->fresh()->leido)->toBeFalse();
});

test('a client can filter the Livewire inbox without opening other restricted pages', function () {
    $user = User::factory()->create();
    $user->syncRoles(['Cliente']);
    Cliente::factory()->create(['user_id' => $user->id, 'owner_id' => $user->id]);

    $page = $this->actingAs($user)->get(route('chat.history'))
        ->assertOk()->assertSee('Mensajes del Chat')->assertSee(route('cliente.dashboard'));

    preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $snapshots);
    $snapshot = collect($snapshots[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => json_decode($value, true)['memo']['name'] === 'chat-inbox-page');
    expect($snapshot)->not->toBeNull();

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => 'setFilter', 'params' => ['unread']]],
        ]],
    ], ['X-Livewire' => 'true'])->assertOk();

    $this->get(route('mensajes.index'))->assertRedirect(route('cliente.dashboard'));
});
