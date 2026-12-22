<?php

namespace App\Console\Commands;

use App\Models\Candidate;
use App\Services\CandidateWriter;
use App\Support\FunctionMatcher;
use Illuminate\Console\Command;

class RefreshCandidates extends Command
{
    protected $signature = 'cv:refresh {--dictionary : Also apply the synonym dictionary again}';

    protected $description = 'Recalculate experience totals, so people still in a job gain time';

    public function handle(CandidateWriter $writer, FunctionMatcher $matcher): int
    {
        $matcher->forget(); // the dictionary may have changed since it was loaded
        Candidate::query()->lazyById(200)->each(fn ($c) => $this->option('dictionary') ? $writer->reapplyDictionary($c) : $writer->refreshDerived($c));

        return self::SUCCESS;
    }
}
