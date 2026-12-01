<?php

namespace App\Livewire;

use App\Models\Subscription;
use App\Models\User;
use App\Scopes\BusinessScope;
use App\Scopes\OwnerScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Pruebas y Suscripciones')]
class UsuariosSuscripciones extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $filter = 'all';

    #[Url]
    public bool $embedded = false;

    public ?string $flashMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('Master'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->resetPage();
    }

    public function extendTrial(int $userId, int $days): void
    {
        abort_unless(auth()->user()?->hasRole('Master'), 403);

        $user = User::withoutGlobalScope(OwnerScope::class)->findOrFail($userId);
        $baseDate = $user->trial_ends_at && $user->trial_ends_at->isFuture()
            ? $user->trial_ends_at
            : now();

        $user->update([
            'trial_starts_at' => $user->trial_starts_at ?? now(),
            'trial_ends_at' => $baseDate->copy()->addDays($days),
        ]);

        $this->flashMessage = "Se extendió la prueba de {$user->name} en {$days} días.";
    }

    public function render(): View
    {
        $now = now();

        $baseUsers = User::withoutGlobalScope(OwnerScope::class)
            ->whereNull('creator_id')
            ->whereHas('roles', fn (Builder $q) => $q->where('name', 'Usuario'));

        $stats = [
            'trial_active' => (clone $baseUsers)
                ->whereNotNull('trial_ends_at')
                ->where('trial_ends_at', '>', $now)
                ->whereDoesntHave('subscriptions', fn (Builder $q) => $q->withoutGlobalScope(BusinessScope::class)->where('status', 'active'))
                ->count(),
            'trial_expired' => (clone $baseUsers)
                ->whereNotNull('trial_ends_at')
                ->where('trial_ends_at', '<=', $now)
                ->whereDoesntHave('subscriptions', fn (Builder $q) => $q->withoutGlobalScope(BusinessScope::class)->where('status', 'active'))
                ->count(),
            'subscribed' => Subscription::withoutGlobalScope(BusinessScope::class)
                ->where('status', 'active')
                ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
                ->distinct('business_id')
                ->count('business_id'),
            'expiring_soon' => (clone $baseUsers)
                ->whereNotNull('trial_ends_at')
                ->whereBetween('trial_ends_at', [$now, $now->copy()->addDays(5)])
                ->whereDoesntHave('subscriptions', fn (Builder $q) => $q->withoutGlobalScope(BusinessScope::class)->where('status', 'active'))
                ->count(),
        ];

        $query = (clone $baseUsers)
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $term = '%'.trim($this->search).'%';
                $q->where(fn (Builder $sub) => $sub->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($this->filter === 'trial_active', function (Builder $q) use ($now): void {
                $q->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '>', $now)
                    ->whereDoesntHave('subscriptions', fn (Builder $s) => $s->withoutGlobalScope(BusinessScope::class)->where('status', 'active'));
            })
            ->when($this->filter === 'trial_expired', function (Builder $q) use ($now): void {
                $q->whereNotNull('trial_ends_at')
                    ->where('trial_ends_at', '<=', $now)
                    ->whereDoesntHave('subscriptions', fn (Builder $s) => $s->withoutGlobalScope(BusinessScope::class)->where('status', 'active'));
            })
            ->when($this->filter === 'subscribed', function (Builder $q): void {
                $q->whereHas('subscriptions', fn (Builder $s) => $s->withoutGlobalScope(BusinessScope::class)->where('status', 'active'));
            })
            ->orderByDesc('created_at');

        $users = $query->paginate(15);

        $subscriptionsByBusiness = Subscription::withoutGlobalScope(BusinessScope::class)
            ->with('plan')
            ->whereIn('business_id', $users->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->groupBy('business_id')
            ->map(fn ($group) => $group->firstWhere('status', 'active') ?? $group->first());

        $layout = $this->embedded ? 'layouts.embedded-livewire' : 'components.app-layout';

        return view('livewire.usuarios-suscripciones', [
            'users' => $users,
            'subscriptionsByBusiness' => $subscriptionsByBusiness,
            'stats' => $stats,
        ])->layout($layout, ['title' => 'Pruebas y Suscripciones']);
    }
}
