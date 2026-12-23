<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** A short message for the bell. Never put CV content in it. */
class Notice extends Notification
{
    /** @param 'success'|'info'|'warning'|'error' $type */
    public function __construct(private string $type, private string $title, private string $message, private array $extra = []) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => $this->type, 'title' => $this->title, 'message' => $this->message, ...$this->extra];
    }
}
