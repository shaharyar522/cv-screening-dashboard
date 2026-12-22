<?php

namespace App\Jobs;

use App\Exceptions\CvProblem;
use App\Models\CvFile;
use App\Services\TextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ExtractCvText implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 1500;

    public array $backoff = [10, 60];

    public function __construct(public int $cvFileId) {}

    public function handle(TextExtractor $extractor): void
    {
        $cv = CvFile::find($this->cvFileId);
        if (! $cv || in_array($cv->status, ['analysing', ...CvFile::FINISHED], true)) {
            return; // deleted, or already read by an earlier copy of this job
        }

        try {
            $cv->moveTo('extracting_text');
            $text = $extractor->extract($cv->absolutePath(), $cv->mime, fn () => $cv->moveTo('ocr'));
        } catch (CvProblem $e) {
            $cv->moveTo($e->status, $e->getMessage());

            return;
        }
        $cv->update(['extracted_text' => $text]);
        $cv->moveTo('analysing');
        AnalyseCv::dispatch($cv->id);
    }

    public function failed(?Throwable $e): void
    {
        CvFile::find($this->cvFileId)?->moveTo('failed', 'Something went wrong while reading this CV. Press Retry.');
    }
}
