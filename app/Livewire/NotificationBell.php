<?php

namespace App\Livewire;

use Livewire\Component;

class NotificationBell extends Component
{
    public function markRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render()
    {
        return view('livewire.notification-bell', [
            'unread' => auth()->user()->unreadNotifications()->count(),
            // Links stop working after 24 hours, when the ZIP is deleted.
            'items' => auth()->user()->notifications()->where('created_at', '>', now()->subHours(config('cv.zip_expiry_hours')))->limit(8)->get(),
        ]);
    }
}
