<div class="space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                Configuración del sistema
            </p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-foreground">
                Ajustes del Servidor y Base de Datos
            </h1>
            <p class="mt-1 max-w-2xl text-sm text-muted-foreground">
                Estos valores se guardan en la base de datos, se cifran cuando son sensibles y se
                inyectan en la configuración de Laravel en tiempo de ejecución.
            </p>
        </div>

        <a
            href="{{ route('configuracion-web.index') }}"
            class="inline-flex items-center justify-center rounded-lg border border-border bg-background px-4 py-2 text-sm font-medium text-foreground shadow-xs transition-colors hover:bg-accent hover:text-accent-foreground"
        >
            ← Volver a Configuración Web
        </a>
    </header>

    @if (session('system-settings-status'))
        <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-600 dark:text-emerald-400">
            {{ session('system-settings-status') }}
        </div>
    @endif

    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-700 dark:text-amber-400">
        Los ajustes guardados tienen prioridad sobre la configuración inicial. Las peticiones nuevas los usan
        automáticamente. Reinicia los workers de cola y Reverb si cambias sus conexiones o credenciales.
        Recarga la página para actualizar la conexión del navegador.
    </div>

    <div class="space-y-6">
        @foreach ($groups as $groupId => $group)
            <form wire:key="system-settings-{{ $groupId }}" wire:submit="save('{{ $groupId }}')" class="overflow-hidden rounded-2xl border border-border/60 bg-card shadow-xs">
                <div class="border-b border-border/60 bg-muted/30 px-5 py-4 sm:px-6">
                    <h2 class="text-base font-bold text-foreground">{{ $group['label'] ?? $groupId }}</h2>

                    @if (! empty($group['description']))
                        <p class="mt-1 text-sm text-muted-foreground">{{ $group['description'] }}</p>
                    @endif
                </div>

                <div class="space-y-5 p-5 sm:p-6">
                    @if ($groupId === 'database')
                        <label class="flex items-start gap-3 rounded-xl border border-border/60 bg-muted/20 p-4">
                            <input
                                type="checkbox"
                                wire:model="databaseOverrideEnabled"
                                class="mt-0.5 h-4 w-4 rounded border-border text-primary focus:ring-primary"
                            >
                            <span>
                                <span class="block text-sm font-semibold text-foreground">
                                    Usar estas credenciales para conectar la aplicación
                                </span>
                                <span class="mt-0.5 block text-xs text-muted-foreground">
                                    Al activarlo, las credenciales se validan antes de guardarse y se inyectan al
                                    arrancar la aplicación. Si la conexión falla, no se guardará nada.
                                </span>
                            </span>
                        </label>
                    @endif

                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        @foreach ($group['fields'] as $key => $field)
                            @php
                                $isSecret = (bool) ($field['secret'] ?? false);
                                $type = $field['type'] ?? 'text';
                                $errorKey = $isSecret ? "secrets.{$key}" : "values.{$key}";
                                $hasError = $errors->has($errorKey);
                            @endphp

                            <div @class(['sm:col-span-2' => $type === 'select' && in_array($key, ['DB_CONNECTION', 'MAIL_MAILER', 'BROADCAST_CONNECTION'], true)])>
                                <div class="mb-1.5 flex flex-wrap items-center gap-2">
                                    <label for="setting-{{ $key }}" class="text-sm font-semibold text-foreground">
                                        {{ $field['label'] ?? $key }}
                                    </label>

                                    @if ($isSecret)
                                        <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold tracking-wide text-muted-foreground uppercase">
                                            Cifrado
                                        </span>

                                        @if ($hasStoredSecret[$key] ?? false)
                                            <span class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold tracking-wide text-emerald-600 uppercase dark:text-emerald-400">
                                                Guardado
                                            </span>
                                        @elseif ($envConfigured[$key] ?? false)
                                            <span class="rounded-full bg-sky-500/10 px-2 py-0.5 text-[10px] font-bold tracking-wide text-sky-600 uppercase dark:text-sky-400">
                                                Desde .env
                                            </span>
                                        @endif
                                    @endif
                                </div>

                                @if ($type === 'select')
                                    <select
                                        id="setting-{{ $key }}"
                                        wire:model="values.{{ $key }}"
                                        @class([
                                            'w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none',
                                            'border-rose-500/60' => $hasError,
                                            'border-border' => ! $hasError,
                                        ])
                                    >
                                        <option value="">— Usar valor de .env —</option>

                                        @foreach ($field['options'] ?? [] as $optionValue => $optionLabel)
                                            <option value="{{ $optionValue }}">{{ $optionLabel }}</option>
                                        @endforeach
                                    </select>
                                @elseif ($isSecret)
                                    <div class="flex gap-2">
                                        <input
                                            id="setting-{{ $key }}"
                                            type="password"
                                            wire:model="secrets.{{ $key }}"
                                            autocomplete="new-password"
                                            placeholder="{{ ($hasStoredSecret[$key] ?? false) ? '•••••••• (guardado)' : 'Sin configurar' }}"
                                            @class([
                                                'w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none',
                                                'border-rose-500/60' => $hasError,
                                                'border-border' => ! $hasError,
                                            ])
                                        >

                                        @if ($hasStoredSecret[$key] ?? false)
                                            <button
                                                type="button"
                                                wire:click="clearSecret('{{ $key }}')"
                                                wire:confirm="¿Eliminar este valor almacenado? Se usará el valor del archivo .env si existe."
                                                class="shrink-0 rounded-lg border border-rose-500/40 px-3 py-2 text-xs font-semibold text-rose-600 transition-colors hover:bg-rose-500/10 dark:text-rose-400"
                                            >
                                                Eliminar
                                            </button>
                                        @endif
                                    </div>
                                @else
                                    <input
                                        id="setting-{{ $key }}"
                                        type="{{ $type === 'number' ? 'number' : ($type === 'email' ? 'email' : 'text') }}"
                                        wire:model="values.{{ $key }}"
                                        @class([
                                            'w-full rounded-lg border bg-background px-3 py-2 text-sm text-foreground shadow-xs transition-colors focus:border-primary focus:ring-2 focus:ring-primary/20 focus:outline-none',
                                            'border-rose-500/60' => $hasError,
                                            'border-border' => ! $hasError,
                                        ])
                                    >
                                @endif

                                @if (! empty($field['help']))
                                    <p class="mt-1.5 text-xs text-muted-foreground">{{ $field['help'] }}</p>
                                @endif

                                @if ($isSecret)
                                    <p class="mt-1.5 text-xs text-muted-foreground">
                                        Déjalo vacío para conservar el valor actual.
                                        {{ $key === 'VITE_GOOGLE_MAPS_API_KEY' ? 'La clave se usa en el navegador.' : 'Nunca se muestra en texto plano.' }}
                                    </p>
                                @endif

                                @error($errorKey)
                                    <p class="mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                                @enderror
                            </div>
                        @endforeach
                    </div>
                    @if ($groupId === 'prospecting')
                        <p class="text-xs text-muted-foreground">La prueba del motor usa los ajustes guardados.</p>
                    @elseif ($groupId === 'queue')
                        <p class="text-xs text-muted-foreground">La prueba verifica la conexión. El supervisor del servidor controla el worker.</p>
                    @endif

                    @if ($status = session("system-settings-group-status.{$groupId}"))
                        <p role="status" class="text-sm font-medium text-emerald-600 dark:text-emerald-400">{{ $status }}</p>
                    @endif

                    @error($groupId === 'database' ? 'database' : "connection.{$groupId}")
                        <p role="alert" class="text-sm font-medium text-rose-600 dark:text-rose-400">{{ $message }}</p>
                    @enderror

                    @if ($groupId === 'app')
                        <p data-google-maps-status role="status" class="text-sm font-medium text-foreground" wire:ignore></p>
                    @endif

                    <div class="flex flex-wrap justify-end gap-3">
                        @if ($groupId === 'app')
                            <button
                                type="button"
                                data-google-maps-test="{{ $googleMapsKey }}"
                                class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-foreground transition-colors hover:bg-accent disabled:opacity-60"
                            >Probar conexión</button>
                        @else
                            <button
                                type="button"
                                wire:click="checkConnection('{{ $groupId }}')"
                                wire:loading.attr="disabled"
                                class="rounded-lg border border-border px-4 py-2 text-sm font-semibold text-foreground transition-colors hover:bg-accent disabled:opacity-60"
                            >
                                <span wire:loading.remove wire:target="checkConnection('{{ $groupId }}')">Probar conexión</span>
                                <span wire:loading wire:target="checkConnection('{{ $groupId }}')">Probando…</span>
                            </button>
                        @endif
                        <button
                            type="submit"
                            wire:loading.attr="disabled"
                            class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground transition-opacity hover:opacity-90 disabled:opacity-60"
                        >
                            <span wire:loading.remove wire:target="save('{{ $groupId }}')">Guardar Configuración</span>
                            <span wire:loading wire:target="save('{{ $groupId }}')">Guardando…</span>
                        </button>
                    </div>
                </div>
            </form>
        @endforeach
    </div>
</div>
