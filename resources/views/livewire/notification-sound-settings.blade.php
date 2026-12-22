<div class="space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">Sonidos de notificaciones</h1>
            <p class="mt-1 text-sm text-muted-foreground">MP3, WAV, OGG, Opus, M4A o AAC. Hasta 2 MB por archivo.</p>
        </div>
        <a href="{{ route('configuracion-web.index') }}" class="rounded-lg border px-4 py-2 text-sm font-medium">Volver a Configuración Web</a>
    </header>

    @foreach ($platforms as $platform => $label)
        <section class="space-y-3" aria-labelledby="sounds-{{ $platform }}">
            <h2 id="sounds-{{ $platform }}" class="text-lg font-semibold">{{ $label }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($eventsByPlatform[$platform] as $event => $eventLabel)
                    @php($field = "uploads.{$platform}.{$event}")
                    <form wire:key="sound-{{ $platform }}-{{ $event }}" wire:submit="saveSound('{{ $platform }}', '{{ $event }}')" class="min-w-0 space-y-3 rounded-xl border bg-card p-4">
                        <label for="audio-{{ $platform }}-{{ $event }}" class="block text-sm font-semibold">
                            {{ $eventLabel }}
                        </label>

                        @if ($sound = $sounds[$platform][$event])
                            <audio wire:key="preview-{{ $platform }}-{{ $event }}-{{ md5($sound) }}" class="w-full" controls preload="none" src="{{ $sound }}" aria-label="Escuchar {{ $eventLabel }}"></audio>
                        @else
                            <p class="text-sm text-muted-foreground">Sonido predeterminado</p>
                        @endif

                        <input id="audio-{{ $platform }}-{{ $event }}" type="file" wire:model="{{ $field }}"
                            accept=".mp3,.wav,.ogg,.opus,.m4a,.aac" class="block w-full text-sm">
                        @error($field)
                            <p role="alert" class="text-sm text-red-600">{{ $message }}</p>
                        @enderror
                        <p wire:loading wire:target="{{ $field }}" role="status" class="text-sm text-muted-foreground">Subiendo audio…</p>

                        <div class="flex flex-wrap gap-2">
                            <button type="submit" wire:loading.attr="disabled" wire:target="{{ $field }},saveSound"
                                class="rounded-lg bg-primary px-3 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50">
                                Guardar sonido
                            </button>
                            @if ($sound)
                                <button type="button" wire:click="resetSound('{{ $platform }}', '{{ $event }}')" wire:loading.attr="disabled"
                                    class="rounded-lg border px-3 py-2 text-sm font-medium">
                                    Restaurar predeterminado
                                </button>
                            @endif
                        </div>
                        @if ($status = session("sound-status.{$platform}.{$event}"))
                            <p role="status" class="text-sm text-emerald-700">{{ $status }}</p>
                        @endif
                    </form>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
