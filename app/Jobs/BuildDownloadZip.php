<?php

namespace App\Jobs;

use App\Models\DownloadExport;
use App\Notifications\DownloadReady;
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
        DownloadExport::whereKey($this->exportId)->update(['status' => 'failed']);
    }
}
