<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\ChatInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Mensajes del Chat')]
class ChatInboxPage extends Component
{
    use WithPagination;

    public string $search = '';

    public string $filter = 'all';

    #[Locked]
    public ?string $threadKind = null;

    #[Locked]
    public ?int $threadId = null;

    #[Locked]
    public string $backUrl;

    public function mount(): void
    {
        $origin = request()->getSchemeAndHttpHost();
        $referrer = request()->headers->get('referer', '');
        $user = $this->viewer();
        $fallback = match (true) {
            $user->isCliente() => route('cliente.dashboard'),
            $user->isProveedor() => route('proveedor.dashboard'),
            default => route('dashboard'),
        };
        $this->backUrl = str_starts_with($referrer, $origin.'/')
            && parse_url($referrer, PHP_URL_PATH) !== parse_url(route('chat.history'), PHP_URL_PATH)
            ? $referrer
            : $fallback;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        abort_unless(in_array($filter, ['all', 'unread'], true), 404);
        $this->filter = $filter;
        $this->resetPage();
    }

    public function openThread(string $kind, int $id, ChatInbox $inbox): void
    {
        $user = $this->viewer();
        $thread = $inbox->threads($user)->where('kind', $kind)->where('thread_id', $id)->first();
        abort_unless($thread, 404);

        $this->threadKind = $kind;
        $this->threadId = $id;
        $this->resetPage('historyPage');
        $inbox->markRead($user, $thread);
    }

    public function closeThread(): void
    {
        $this->threadKind = null;
        $this->threadId = null;
        $this->resetPage('historyPage');
    }

    public function refreshInbox(ChatInbox $inbox): void
    {
        $user = $this->viewer();
        if ($thread = $this->selectedThread($inbox, $user)) {
            $inbox->markRead($user, $thread);
        }
    }

    public function render(): View
    {
        $inbox = app(ChatInbox::class);
        $user = $this->viewer();
        $thread = $this->selectedThread($inbox, $user);
        $search = mb_substr(trim($this->search), 0, 100);

        return view('livewire.chat-inbox-page', [
            'viewer' => $user,
            'labels' => ChatInbox::LABELS,
            'thread' => $thread,
            'conversations' => $inbox->threads($user)
                ->when($this->filter === 'unread', fn (Builder $query) => $query->where('unread', '>', 0))
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $matches) => $matches
                    ->whereLike('title', '%'.$search.'%')
                    ->orWhereLike('contact_name', '%'.$search.'%')
                    ->orWhereLike('preview', '%'.$search.'%')))
                ->orderByDesc('activity_at')->orderBy('kind')->orderByDesc('thread_id')->paginate(20),
            'messages' => $thread ? $inbox->history($user, $thread)->paginate(30, pageName: 'historyPage') : null,
            'conversationUrl' => $thread ? $inbox->conversationUrl($user, $thread) : null,
            'attachmentUrl' => $thread ? fn (object $message) => $inbox->attachmentUrl($thread, $message) : null,
        ])->layout('components.app-layout', [
            'breadcrumbs' => [['title' => 'Mensajes del Chat']],
        ]);
    }

    private function selectedThread(ChatInbox $inbox, User $user): ?object
    {
        if ($this->threadId === null) {
            return null;
        }

        return $inbox->threads($user)->where('kind', $this->threadKind)
            ->where('thread_id', $this->threadId)->first();
    }

    private function viewer(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
