<?php

namespace App\Livewire;

use App\Support\NotificationSounds;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Throwable;

#[Layout('layouts.system-settings')]
#[Title('Sonidos de notificaciones')]
class NotificationSoundSettings extends Component
{
    use WithFileUploads;

    public array $uploads = [];

    public function mount(): void
    {
        $this->authorizeSettings();
    }

    public function saveSound(string $platform, string $event): void
    {
        $this->authorizeSlot($platform, $event);
        $field = "uploads.{$platform}.{$event}";
        $this->validate([
            $field => [
                'required', 'file', 'max:2048', 'extensions:mp3,wav,ogg,opus,m4a,aac',
                'mimetypes:audio/mpeg,audio/wav,audio/x-wav,audio/vnd.wave,audio/ogg,application/ogg,audio/opus,audio/aac,audio/x-aac,audio/mp4,audio/x-m4a',
            ],
        ], ["{$field}.required" => 'Selecciona un archivo de audio para guardar el sonido.']);

        $upload = $this->uploads[$platform][$event];
        $filename = Str::uuid().'.'.strtolower($upload->getClientOriginalExtension());
        $disk = Storage::disk('local');
        $path = $upload->storeAs(NotificationSounds::DIRECTORY, $filename, 'local');
        if ($path === false) {
            throw ValidationException::withMessages([$field => 'No se pudo guardar el archivo de audio.']);
        }

        try {
            $previous = NotificationSounds::replace($platform, $event, $filename);
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($previous !== null) {
            $disk->delete(NotificationSounds::DIRECTORY.'/'.$previous);
        }
        unset($this->uploads[$platform][$event]);
        session()->flash("sound-status.{$platform}.{$event}", 'Sonido guardado.');
    }

    public function resetSound(string $platform, string $event): void
    {
        $this->authorizeSlot($platform, $event);
        $previous = NotificationSounds::replace($platform, $event, null);
        if ($previous !== null) {
            Storage::disk('local')->delete(NotificationSounds::DIRECTORY.'/'.$previous);
        }
        unset($this->uploads[$platform][$event]);
        session()->flash("sound-status.{$platform}.{$event}", 'Sonido predeterminado restaurado.');
    }

    public function render()
    {
        return view('livewire.notification-sound-settings', [
            'platforms' => NotificationSounds::PLATFORMS,
            'eventsByPlatform' => NotificationSounds::PLATFORM_EVENTS,
            'sounds' => NotificationSounds::catalog(),
        ]);
    }

    private function authorizeSlot(string $platform, string $event): void
    {
        $this->authorizeSettings();
        abort_unless(isset(NotificationSounds::PLATFORMS[$platform], NotificationSounds::EVENTS[$event]), 404);
    }

    private function authorizeSettings(): void
    {
        abort_unless(auth()->user()?->can('admin.web-settings.edit'), 403);
    }
}
