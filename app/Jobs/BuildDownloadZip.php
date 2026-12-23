<?php

namespace App\Jobs;

use App\Models\DownloadExport;
use App\Notifications\DownloadReady;
use App\Notifications\Notice;
use App\Services\BulkDownloadService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class BuildDownloadZip implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 1500;

    public function __construct(public string $exportId, public bool $notify = true) {}

    public function handle(BulkDownloadService $service): void
    {
        $export = DownloadExport::with('user')->find($this->exportId);
        if (! $export || $export->status === 'ready') {
            return;
        }
        $service->build($export);
        if ($this->notify) {
            $export->user->notify(new DownloadReady($export));
        }
    }

    public function failed(?Throwable $e): void
    {
        $export = DownloadExport::with('user')->find($this->exportId);
        $export?->update(['status' => 'failed']);
        $export?->user?->notify(new Notice('error', 'ZIP failed', 'Your ZIP'.($export->name ? " for {$export->name}" : '').' could not be made. Please try again.'));
    }
}
