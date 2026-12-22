<?php

use App\Contracts\AiProvider;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\CandidateMatcher;
use App\Services\CandidateWriter;
use App\Services\CvImportService;
use App\Support\Criteria;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;
use Tests\Support\FakeAi;

pest()->extend(DatabaseTestCase::class)->beforeEach(function () {
    Storage::fake('local');
    $this->withoutVite();
})->in('Feature');

function user(string $role = 'HR'): User
{
    return tap(User::factory()->create(), fn ($u) => $u->assignRole($role));
}

function useAi(array|Closure ...$answers): FakeAi
{
    $fake = new FakeAi($answers);
    app()->instance(AiProvider::class, $fake);

    return $fake;
}

/** Import files through the real service. $files is name => content. */
function import(array $files, ?User $user = null): ImportBatch
{
    $service = app(CvImportService::class);
    $batch = $service->draftFor($user ?? user());
    foreach ($files as $name => $content) {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $content);
        $service->stage($batch, $path, $name);
    }
    $service->start($batch);

    return $batch->refresh();
}

/** Save a candidate with jobs: [title, functions, start, end or 'now' or null] */
function person(string $name, array $jobs = [], array $extra = [], string $status = 'ready'): Candidate
{
    $candidate = Candidate::create(['full_name' => $name, ...collect($extra)->except('skills', 'education')->all()]);
    CvFile::factory()->create(['candidate_id' => $candidate->id, 'status' => $status, 'extracted_text' => $extra['skills'] ?? null ? implode(', ', $extra['skills']) : 'text']);
    $writer = app(CandidateWriter::class);
    $writer->replaceExperiences($candidate, array_map(fn ($j) => [
        'job_title' => $j[0], 'functions' => $j[1], 'start_date' => $j[2] ?? null, 'end_date' => ($j[3] ?? null) === 'now' ? null : ($j[3] ?? null), 'is_current' => ($j[3] ?? null) === 'now', 'evidence' => $j[0],
    ], $jobs), 'manual');
    $writer->replaceSkills($candidate, $extra['skills'] ?? []);
    $writer->replaceEducation($candidate, array_map(fn ($d) => ['degree' => $d], $extra['education'] ?? []));
    $writer->refreshDerived($candidate);

    return $candidate;
}

function find(array $criteria): array
{
    return app(CandidateMatcher::class)->search([...Criteria::EMPTY, ...$criteria]);
}

function names(array $rows): array
{
    return array_column($rows, 'name');
}
