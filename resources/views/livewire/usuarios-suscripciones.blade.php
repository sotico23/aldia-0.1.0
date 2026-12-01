<div class="space-y-6">
    @if(! $embedded)
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900">
                    Pruebas Gratuitas y Suscripciones
                </h1>
                <p class="text-sm text-slate-500">
                    Monitorea usuarios en período de prueba, días restantes y suscripciones activas.
                </p>
            </div>
            <a
                href="{{ route('usuarios-roles.index') }}"
                class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            >
                Volver a Roles y Permisos
            </a>
        </div>
    @endif

    @if($flashMessage)
        <div class="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <span>{{ $flashMessage }}</span>
            <button
                type="button"
                wire:click="$set('flashMessage', null)"
                class="text-xs font-semibold text-emerald-700 hover:underline"
            >
                Cerrar
            </button>
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-medium text-slate-500">En prueba activa</p>
            <p class="mt-1 text-2xl font-bold text-emerald-600">{{ $stats['trial_active'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-medium text-slate-500">Por vencer (≤ 5 días)</p>
            <p class="mt-1 text-2xl font-bold text-amber-600">{{ $stats['expiring_soon'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-medium text-slate-500">Prueba finalizada</p>
            <p class="mt-1 text-2xl font-bold text-rose-600">{{ $stats['trial_expired'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-medium text-slate-500">Suscritos activos</p>
            <p class="mt-1 text-2xl font-bold text-indigo-600">{{ $stats['subscribed'] }}</p>
        </div>
    </div>

    {{-- Filters & Search --}}
    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap gap-2">
            @foreach([
                'all' => 'Todos',
                'trial_active' => 'En prueba',
                'trial_expired' => 'Prueba vencida',
                'subscribed' => 'Suscritos',
            ] as $key => $label)
                <button
                    type="button"
                    wire:click="setFilter('{{ $key }}')"
                    class="rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $filter === $key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>

        <div class="w-full sm:w-72">
            <input
                type="text"
                wire:model.live.debounce.300ms="search"
                placeholder="Buscar por nombre o correo..."
                class="w-full rounded-lg border border-slate-300 px-3 py-1.5 text-sm focus:border-slate-500 focus:outline-none"
            />
        </div>
    </div>

    {{-- Table --}}
    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Usuario</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Tiempo restante</th>
                        <th class="px-4 py-3">Plan / Pasarela</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($users as $user)
                        @php
                            $subscription = $subscriptionsByBusiness->get($user->id);
                            $isSubscribed = $subscription && $subscription->status === 'active'
                                && ($subscription->expires_at === null || $subscription->expires_at->isFuture());
                            $trialEndsAt = $user->trial_ends_at;
                            $trialDaysRemaining = $trialEndsAt
                                ? (int) now()->startOfDay()->diffInDays($trialEndsAt->copy()->startOfDay(), false)
                                : null;
                            $subDaysRemaining = $isSubscribed && $subscription->expires_at
                                ? (int) now()->startOfDay()->diffInDays($subscription->expires_at->copy()->startOfDay(), false)
                                : null;
                        @endphp
                        <tr wire:key="user-sub-{{ $user->id }}" class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ $user->name }}</div>
                                <div class="text-xs text-slate-500">{{ $user->email }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if($isSubscribed)
                                    <span class="inline-flex items-center rounded-full bg-indigo-100 px-2.5 py-0.5 text-xs font-semibold text-indigo-800">
                                        Suscrito
                                    </span>
                                @elseif($trialEndsAt && $trialEndsAt->isFuture())
                                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                                        En prueba
                                    </span>
                                @elseif($trialEndsAt)
                                    <span class="inline-flex items-center rounded-full bg-rose-100 px-2.5 py-0.5 text-xs font-semibold text-rose-800">
                                        Prueba vencida
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                                        Sin prueba
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($isSubscribed)
                                    @if($subscription->expires_at)
                                        <div class="font-semibold text-slate-900">
                                            {{ max(0, $subDaysRemaining) }} días restantes
                                        </div>
                                        <div class="text-xs text-slate-500">
                                            Vence {{ $subscription->expires_at->format('d/m/Y') }}
                                        </div>
                                    @else
                                        <span class="text-xs text-slate-600">Sin vencimiento</span>
                                    @endif
                                @elseif($trialEndsAt)
                                    @if($trialDaysRemaining > 0)
                                        <div class="font-semibold {{ $trialDaysRemaining <= 5 ? 'text-amber-600' : 'text-emerald-700' }}">
                                            {{ $trialDaysRemaining }} {{ $trialDaysRemaining === 1 ? 'día restante' : 'días restantes' }}
                                        </div>
                                    @elseif($trialDaysRemaining === 0 && $trialEndsAt->isFuture())
                                        <div class="font-semibold text-amber-600">Vence hoy</div>
                                    @else
                                        <div class="font-semibold text-rose-600">
                                            Venció hace {{ abs($trialDaysRemaining) }} {{ abs($trialDaysRemaining) === 1 ? 'día' : 'días' }}
                                        </div>
                                    @endif
                                    <div class="text-xs text-slate-500">
                                        Fin prueba: {{ $trialEndsAt->format('d/m/Y') }}
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($subscription)
                                    <div class="font-medium text-slate-800">
                                        {{ $subscription->plan?->name ?? ($subscription->metadata['nombre_plan'] ?? 'Plan') }}
                                    </div>
                                    <div class="text-xs text-slate-500">
                                        {{ strtoupper((string) $subscription->gateway) }}
                                        · {{ number_format((float) $subscription->price, 0, ',', '.') }}
                                        {{ $subscription->metadata['currency'] ?? '' }}
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">Sin suscripción</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if(! $isSubscribed)
                                    <div class="inline-flex gap-1.5">
                                        <button
                                            type="button"
                                            wire:click="extendTrial({{ $user->id }}, 7)"
                                            class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50"
                                        >
                                            +7 días
                                        </button>
                                        <button
                                            type="button"
                                            wire:click="extendTrial({{ $user->id }}, 15)"
                                            class="rounded border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-100"
                                        >
                                            +15 días
                                        </button>
                                    </div>
                                @else
                                    <span class="text-xs text-slate-400">Activa</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">
                                No se encontraron usuarios con ese criterio.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">
                {{ $users->links() }}
            </div>
        @endif
    </div>
</div>
