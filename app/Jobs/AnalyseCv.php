<?php

namespace App\Jobs;

use App\Models\CvFile;
use App\Services\CvAnalyser;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

class AnalyseCv implements ShouldQueue
{
    use Queueable;

    // Waiting for the rate limit is not a failure, so only real errors are counted.
    public int $maxExceptions = 3;

    public int $timeout = 900;

    public array $backoff = [10, 60];

    public function __construct(public int $cvFileId) {}

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(12);
    }

    public function middleware(): array
    {
        return [new RateLimited('ai')];
    }

    public function handle(CvAnalyser $analyser): void
    {
        $cv = CvFile::find($this->cvFileId);
        if ($cv && $cv->status === 'analysing') {
            $analyser->analyse($cv);
        }
    }

    public function failed(?Throwable $e): void
    {
        CvFile::find($this->cvFileId)?->moveTo('failed', 'Something went wrong while analysing this CV. Press Retry.');
    }
}
