<div wire:poll.10s.visible="refreshInbox" class="space-y-5 p-4 sm:p-6">
    <header class="flex flex-wrap items-center gap-3">
        <a href="{{ $backUrl }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-border bg-background px-3 text-sm font-medium hover:bg-accent">
            <span aria-hidden="true">←</span> Volver
        </a>
        <h1 class="text-xl font-bold tracking-tight sm:text-2xl">Mensajes del Chat</h1>
    </header>

    <div class="grid min-w-0 gap-4 md:grid-cols-[minmax(15rem,1fr)_minmax(0,2fr)]">
        <section @class(['min-w-0 overflow-hidden rounded-xl border border-border bg-card', 'hidden md:block' => $thread]) aria-label="Conversaciones">
            <div class="space-y-3 border-b border-border p-4">
                <label for="chat-search" class="sr-only">Buscar conversaciones</label>
                <input id="chat-search" type="search" maxlength="100" wire:model.live.debounce.350ms="search"
                    placeholder="Buscar conversación" class="w-full rounded-lg border border-input bg-background px-3 py-2 text-sm focus-visible:outline-2 focus-visible:outline-primary">
                <div class="flex flex-wrap gap-2" aria-label="Filtrar conversaciones">
                    @foreach (['all' => 'Todos', 'unread' => 'No leídos'] as $key => $label)
                        <button type="button" wire:click="setFilter('{{ $key }}')" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}"
                            @class(['rounded-lg px-3 py-2 text-sm font-medium', 'bg-primary text-primary-foreground' => $filter === $key, 'bg-muted hover:bg-accent' => $filter !== $key])>
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>

            <ul class="max-h-[60vh] divide-y divide-border overflow-y-auto md:max-h-[62vh]">
                @forelse ($conversations as $conversation)
                    @php($selected = $thread?->kind === $conversation->kind && $thread?->thread_id === $conversation->thread_id)
                    <li wire:key="chat-{{ $conversation->kind }}-{{ $conversation->thread_id }}">
                        <button type="button" wire:click="openThread('{{ $conversation->kind }}', {{ $conversation->thread_id }})"
                            aria-current="{{ $selected ? 'true' : 'false' }}"
                            @class(['flex min-h-20 w-full items-center gap-3 px-4 py-3 text-left transition-colors hover:bg-accent', 'bg-accent' => $selected])>
                            <span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-xl bg-primary/10 text-sm font-bold text-primary">
                                {{ mb_strtoupper(mb_substr($conversation->contact_name ?: $conversation->title ?: 'C', 0, 1)) }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span @class(['block truncate text-sm', 'font-bold' => $conversation->unread, 'font-semibold' => ! $conversation->unread])>
                                    {{ $conversation->contact_name ?: $conversation->title ?: 'Conversación' }}
                                </span>
                                <span class="block truncate text-xs text-muted-foreground">
                                    {{ $conversation->preview ?: ($conversation->attachment ? 'Archivo adjunto' : 'Sin mensajes') }}
                                </span>
                                <span class="mt-0.5 block text-xs text-muted-foreground">
                                    {{ $labels[$conversation->kind] }} · {{ \Illuminate\Support\Carbon::parse($conversation->activity_at)->diffForHumans() }}
                                </span>
                            </span>
                            @if ($conversation->unread)
                                <span class="rounded-full bg-primary px-2 py-0.5 text-xs font-bold text-primary-foreground">
                                    <span class="sr-only">Sin leer:</span> {{ $conversation->unread }}
                                </span>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center text-sm text-muted-foreground">
                        {{ trim($search) !== '' ? 'No hay resultados para tu búsqueda.' : ($filter === 'unread' ? 'Estás al día. No hay conversaciones sin leer.' : 'Todavía no tienes conversaciones.') }}
                    </li>
                @endforelse
            </ul>
            @if ($conversations->hasPages())
                <div class="border-t border-border p-3">{{ $conversations->links() }}</div>
            @endif
        </section>

        @if ($thread)
            <section wire:key="history-{{ $thread->kind }}-{{ $thread->thread_id }}" class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-border bg-card" aria-label="Historial de la conversación">
                <header class="flex flex-wrap items-center gap-3 border-b border-border px-4 py-3">
                    <button type="button" wire:click="closeThread" class="rounded-lg border px-3 py-2 text-sm md:hidden">← Lista</button>
                    <div class="min-w-0 flex-1">
                        <h2 class="break-words text-sm font-bold">{{ $thread->contact_name ?: $thread->title ?: 'Conversación' }}</h2>
                        <p class="break-words text-xs text-muted-foreground">{{ $labels[$thread->kind] }} @if ($thread->title && $thread->title !== $thread->contact_name) · {{ $thread->title }} @endif</p>
                    </div>
                    @if ($conversationUrl)
                        <a href="{{ $conversationUrl }}" class="rounded-lg border border-border px-3 py-2 text-sm font-medium hover:bg-accent">Abrir chat</a>
                    @endif
                </header>
                @if ($messages->hasPages())
                    <div class="border-b border-border p-3">{{ $messages->links() }}</div>
                @endif
                <div class="flex max-h-[60vh] min-h-56 flex-col-reverse overflow-y-auto" aria-live="polite">
                    <div class="space-y-3 p-4">
                        @forelse ($messages->getCollection()->reverse() as $message)
                            @php($own = (int) $message->sender_id === $viewer->id)
                            @php($file = $attachmentUrl($message))
                            <article wire:key="history-message-{{ $message->id }}"
                                @class(['w-fit max-w-[90%] break-words rounded-xl px-3 py-2 text-sm sm:max-w-[80%]', 'ml-auto bg-primary/10' => $own, 'bg-muted' => ! $own])>
                                @if ($message->contenido ?? $message->body ?? null)
                                    <p class="whitespace-pre-wrap">{{ $message->contenido ?? $message->body }}</p>
                                @endif
                                @if ($file)
                                    <a href="{{ $file }}" target="_blank" rel="noopener noreferrer" class="font-medium text-primary underline">
                                        {{ $message->archivo_nombre ?? $message->file_name ?? 'Ver adjunto' }}
                                    </a>
                                @endif
                                <time class="mt-1 block text-xs text-muted-foreground">{{ \Illuminate\Support\Carbon::parse($message->created_at)->format('d/m/Y H:i') }}</time>
                            </article>
                        @empty
                            <p class="py-8 text-center text-sm text-muted-foreground">Aún no hay mensajes en este chat.</p>
                        @endforelse
                    </div>
                </div>
            </section>
        @else
            <section class="hidden min-h-96 flex-col items-center justify-center gap-3 rounded-xl border border-dashed border-border bg-muted/20 p-8 text-center md:flex">
                <span class="grid size-12 place-items-center rounded-xl bg-primary/10 text-primary" aria-hidden="true"><x-sidebar-icon name="MessageSquare" /></span>
                <p class="text-sm font-medium">Selecciona una conversación para ver su historial.</p>
            </section>
        @endif
    </div>
</div>
