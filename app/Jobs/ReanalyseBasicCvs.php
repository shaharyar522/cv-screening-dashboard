<?php

namespace App\Jobs;

use App\Models\CvFile;
use App\Services\Ai\AiGateway;
use App\Services\CvImportService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReanalyseBasicCvs implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1500;

    public int $uniqueFor = 1800;

    public function handle(AiGateway $ai, CvImportService $imports): void
    {
        if ($ai->isAvailable()) {
            CvFile::where('analysis_mode', 'basic')->whereIn('status', CvFile::FINISHED)->whereNotNull('extracted_text')->lazyById(100)->each(fn ($cv) => $imports->retry($cv));
        }
    }
}
