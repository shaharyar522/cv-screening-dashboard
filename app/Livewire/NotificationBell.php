<?php

namespace App\Livewire;

use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Locked;
use Livewire\Component;

class NotificationBell extends Component
{
    /** @var list<string> unread messages this page has already announced */
    #[Locked]
    public array $known = [];

    public function mount(): void
    {
        $this->known = $this->unread()->pluck('id')->all();
    }

    private function unread()
    {
        return auth()->user()->unreadNotifications()->limit(20);
    }

    /** Runs every few seconds. Something new is also shown on screen. */
    public function check(): void
    {
        foreach ($this->unread()->get()->whereNotIn('id', $this->known)->take(3) as $n) {
            $item = $this->item($n);
            $this->dispatch('toast', text: $item['message'], type: $item['type'], title: $item['title'], url: $item['url'], action: $item['action']);
        }
        $this->known = $this->unread()->pluck('id')->all();
    }

    public function markRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        $this->known = [];
    }

    private function item(DatabaseNotification $n): array
    {
        $data = $n->data;
        $export = $data['export_id'] ?? null;
        $import = $data['import_id'] ?? null;
        // A ZIP can only be downloaded for 24 hours.
        $url = match (true) {
            $export && $n->created_at->gt(now()->subHours(config('cv.zip_expiry_hours'))) => route('export', $export),
            $import && auth()->user()->can('upload cvs') => route('import', $import),
            default => null,
        };

        return ['id' => $n->id, 'type' => $data['type'] ?? 'success', 'title' => $data['title'] ?? 'Your ZIP is ready', 'message' => $data['message'],
            'url' => $url, 'action' => $url ? ($export ? 'Download' : 'Open') : null, 'new' => ! $n->read_at, 'when' => $n->created_at->diffForHumans()];
    }

    public function render()
    {
        return view('livewire.notification-bell', [
            'unread' => auth()->user()->unreadNotifications()->count(),
            'items' => auth()->user()->notifications()->where('created_at', '>', now()->subDays(14))->limit(10)->get()->map($this->item(...)),
        ]);
    }
}
