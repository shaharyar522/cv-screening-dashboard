<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Services\CvImportService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessImportBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1800;

    public array $backoff = [10, 60];

    public function __construct(public int $batchId) {}

    public function handle(CvImportService $service): void
    {
        $batch = ImportBatch::find($this->batchId);
        if ($batch && in_array($batch->status, ['importing', 'processing'], true)) {
            // Once unpacked, a retry only has to queue the CVs that are still waiting.
            $batch->status === 'importing' ? $service->process($batch) : $batch->cvFiles()->where('status', 'queued')->pluck('id')->each(fn ($id) => ExtractCvText::dispatch($id));
        }
    }

    public function failed(?Throwable $e): void
    {
        ImportBatch::whereKey($this->batchId)->where('status', 'importing')->update(['status' => 'failed']);
    }
}
