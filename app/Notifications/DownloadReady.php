<?php

namespace App\Notifications;

use App\Models\DownloadExport;
use Illuminate\Notifications\Notification;

class DownloadReady extends Notification
{
    public function __construct(private DownloadExport $export) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'success', 'title' => 'Your ZIP is ready', 'message' => "Your ZIP of {$this->export->file_count} CVs".($this->export->name ? " for {$this->export->name}" : '').' is ready.', 'export_id' => $this->export->id];
    }
}
