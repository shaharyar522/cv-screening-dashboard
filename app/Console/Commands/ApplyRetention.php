<?php

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\Setting;
use App\Services\CandidateDeleter;
use Illuminate\Console\Command;

class ApplyRetention extends Command
{
    protected $signature = 'cv:retention';

    protected $description = 'Delete candidates older than the retention period set by Admin';

    public function handle(CandidateDeleter $deleter): int
    {
        $months = (int) Setting::read('retention_months');
        if ($months < 1) {
            $this->info('Automatic deletion is off.');

            return self::SUCCESS;
        }
        $before = now()->subMonths($months);
        // A newer CV from the same person keeps the record alive.
        Candidate::where('created_at', '<', $before)->whereDoesntHave('cvFiles', fn ($q) => $q->where('created_at', '>=', $before))
            ->lazyById()->each(fn ($c) => $deleter->candidate($c, 'Deleted by retention rule'));
        CvFile::whereNull('candidate_id')->where('created_at', '<', $before)->lazyById()->each(fn ($f) => $deleter->file($f, 'Deleted by retention rule'));

        return self::SUCCESS;
    }
}
