<?php

use App\Events\DeliveryOrderAssigned;
use App\Events\DeliveryOrderPoolUpdated;
use App\Events\MensajeInternoEnviado;
use App\Events\NotificationCreated;
use App\Livewire\NotificationSoundSettings;
use App\Models\Mensaje;
use App\Models\Pedido;
use App\Models\User;
use App\Notifications\NuevoMensajeInternoNotification;
use App\Support\NotificationSounds;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

function soundUpload(): UploadedFile
{
    $samples = str_repeat("\0", 64);
    $wav = 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8)
        .'data'.pack('V', strlen($samples)).$samples;

    return UploadedFile::fake()->createWithContent('sound.wav', $wav);
}

test('a sound can be uploaded independently for each app and event and restored', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Master', 'web'));
    $this->actingAs($admin)->get(route('configuracion-web.sounds'))->assertOk()
        ->assertSee('APK Repartidores')->assertSee('Sonidos de notificaciones');

    $panel = Livewire::actingAs($admin)->test(NotificationSoundSettings::class)
        ->set('uploads.web.message', soundUpload())
        ->call('saveSound', 'web', 'message')
        ->assertHasNoErrors()
        ->set('uploads.eats.message', soundUpload())
        ->call('saveSound', 'eats', 'message')
        ->assertHasNoErrors()
        ->set('uploads.web.purchase', soundUpload())
        ->call('saveSound', 'web', 'purchase')
        ->assertHasNoErrors();

    $sounds = NotificationSounds::forEvent('message');
    expect($sounds['web'])->not->toBeNull()
        ->and($sounds['eats'])->not->toBe($sounds['web'])
        ->and($sounds['drivers'])->toBeNull();

    $this->getJson(route('api.notification-sounds.index'))
        ->assertOk()
        ->assertJsonPath('data.web.message', $sounds['web'])
        ->assertJsonPath('data.eats.purchase', null);
    $this->get($sounds['web'])->assertOk()->assertHeader('Content-Type', 'audio/wav');

    $payload = (new NotificationCreated(new DatabaseNotification(['data' => ['tipo' => 'mensaje_chat']])))->getEventData();
    expect($payload['sound_category'])->toBe('message')
        ->and($payload['sound_urls'])->toBe($sounds);

    $purchase = (new NotificationCreated(new DatabaseNotification(['data' => ['tipo' => 'nuevo_pedido']])))->getEventData();
    expect($purchase['sound_category'])->toBe('purchase')
        ->and($purchase['sound_urls']['web'])->not->toBeNull()
        ->and($purchase['sound_urls']['web'])->not->toBe($sounds['web']);

    $message = new Mensaje(['receiver_id' => $admin->id, 'contenido' => 'Hola']);
    $message->created_at = now();
    $message->setRelation('sender', $admin);
    $event = new MensajeInternoEnviado($message);
    expect($event->broadcastOn()[0]->name)->toBe('private-user.'.$admin->id)
        ->and($event->broadcastOn()[1]->name)->toBe('private-notifications.'.$admin->id)
        ->and($event->broadcastWith()['sound_urls'])->toBe($sounds)
        ->and((new NuevoMensajeInternoNotification($message))->toArray($admin)['web_sound_via_message_event'])->toBeTrue();

    $panel->call('resetSound', 'web', 'message')->assertHasNoErrors();
    $this->get($sounds['web'])->assertNotFound();
    expect(NotificationSounds::forEvent('message')['eats'])->toBe($sounds['eats']);
});

test('the audio panel rejects non-audio uploads and unauthorized changes', function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Master', 'web'));

    Livewire::actingAs($admin)->test(NotificationSoundSettings::class)
        ->set('uploads.drivers.pool', UploadedFile::fake()->create('nota.txt', 1, 'text/plain'))
        ->call('saveSound', 'drivers', 'pool')
        ->assertHasErrors('uploads.drivers.pool');

    $user = User::factory()->create();
    $user->syncRoles([]);
    $user->syncPermissions([]);
    Livewire::actingAs($user)->test(NotificationSoundSettings::class)->assertForbidden();
});

test('driver assignment and pool messages expose distinct configured sounds', function () {
    Storage::fake('local');
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('Master', 'web'));

    Livewire::actingAs($admin)->test(NotificationSoundSettings::class)
        ->set('uploads.drivers.assigned', soundUpload())
        ->call('saveSound', 'drivers', 'assigned')
        ->assertHasNoErrors()
        ->set('uploads.drivers.pool', soundUpload())
        ->call('saveSound', 'drivers', 'pool')
        ->assertHasNoErrors();

    $catalog = NotificationSounds::catalog();
    $assigned = (new DeliveryOrderAssigned)->broadcastWith();
    $pool = (new DeliveryOrderPoolUpdated(Pedido::factory()->make(), 'pool'))->broadcastWith();

    expect($assigned['sound_urls']['drivers'])->toBe($catalog['drivers']['assigned'])
        ->and($pool['sound_urls']['drivers'])->toBe($catalog['drivers']['pool'])
        ->and($pool['sound_urls']['drivers'])->not->toBe($assigned['sound_urls']['drivers']);
});
