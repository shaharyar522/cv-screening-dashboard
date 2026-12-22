<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DownloadExport;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\User;
use App\Support\Criteria;
use App\Support\DownloadName;
use Illuminate\Support\Collection;

/** Puts people on a job's list when someone asks for it, and makes ZIPs of that list. */
class Shortlister
{
    public function __construct(private CandidateMatcher $matcher, private BulkDownloadService $downloads) {}

    /**
     * Search results for a job, optionally only for some people.
     *
     * @return array{full:list<array>, partial:list<array>, check:list<array>}
     */
    public function matches(JobOpening $job, ?Collection $candidateIds = null): array
    {
        $results = $this->matcher->search($job->criteria ?? Criteria::EMPTY);
        $only = $candidateIds?->flip();

        return collect($results)->only('full', 'partial', 'check')
            ->map(fn ($rows) => array_values(array_filter($rows, fn ($r) => $r['candidate_id'] && (! $only || $only->has($r['candidate_id'])))))->all();
    }

    /** @param list<array> $rows from the matcher. Returns how many people are new on the list. */
    public function add(JobOpening $job, array $rows): int
    {
        $new = 0;
        foreach (array_filter($rows, fn ($r) => $r['candidate_id']) as $row) {
            $application = JobApplication::firstOrNew(['job_opening_id' => $job->id, 'candidate_id' => $row['candidate_id']]);
            $new += $application->exists ? 0 : 1;
            $application->score = $row['score'];
            // Do not move someone back who is already further along.
            if (! $application->exists || $application->stage === 'new') {
                $application->stage = 'shortlisted';
            }
            $application->save();
        }
        ActivityLog::record('Shortlisted', $job, "$new new candidates");

        return $new;
    }

    /** One ZIP for one list. With $ids, only those applications. Null when there is no CV to put in it. */
    public function zip(User $user, JobOpening $job, ?array $ids = null, ?string $label = null): ?DownloadExport
    {
        $applications = $job->applications()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderByDesc('score')->orderBy('id')
            ->with(['candidate:id,total_experience_months', 'candidate.latestCv' => fn ($q) => $q->select('cv_files.id', 'cv_files.candidate_id')])->get()->filter(fn ($a) => $a->candidate->latestCv);
        if ($applications->isEmpty()) {
            return null;
        }
        $known = collect($this->matches($job, $applications->pluck('candidate_id')))->flatten(1)->keyBy('candidate_id');
        $rows = $applications->map(fn ($a) => [
            'cv_file_id' => $a->candidate->latestCv->id, 'score' => $a->score,
            'months' => $known[$a->candidate_id]['months'] ?? $a->candidate->total_experience_months,
            'matched' => $known[$a->candidate_id]['matched'] ?? [], 'missing' => $known[$a->candidate_id]['missing'] ?? [], 'unknown' => $known[$a->candidate_id]['unknown'] ?? [],
        ])->values()->all();
        ActivityLog::record('Requested ZIP', $job, count($rows).' CVs');

        return $this->downloads->request($user, $rows, DownloadName::safe(mb_substr($job->title, 0, 100).($label ? " - $label" : '')), $job);
    }
}
