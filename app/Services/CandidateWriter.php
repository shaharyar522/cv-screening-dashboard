<?php

namespace App\Services;

use App\Models\Candidate;
use App\Models\DuplicateFlag;
use App\Models\Experience;
use App\Models\Skill;
use App\Support\FairUse;
use App\Support\FunctionMatcher;
use App\Support\Text;
use Illuminate\Support\Facades\DB;

/** The one place that writes candidate details, used by analysis, manual editing and merging. */
class CandidateWriter
{
    public function __construct(private FunctionMatcher $matcher, private ExperienceCalculator $calculator) {}

    /** @param list<array> $rows same shape as the AI "experiences" list */
    public function replaceExperiences(Candidate $candidate, array $rows, string $source): void
    {
        $candidate->experiences()->delete();
        foreach ($rows as $row) {
            $experience = $candidate->experiences()->create([
                'job_title' => mb_substr($row['job_title'] ?: 'Job title not found', 0, 250),
                'company' => isset($row['company']) ? mb_substr($row['company'], 0, 250) : null,
                'start_date' => $this->date($row['start_date'] ?? null),
                'end_date' => ($row['is_current'] ?? false) ? null : $this->date($row['end_date'] ?? null),
                'is_current' => (bool) ($row['is_current'] ?? false),
                'responsibilities' => $row['responsibilities'] ?? [],
                'evidence' => $row['evidence'] ?? null,
            ]);
            $this->syncFunctions($experience, $row['functions'] ?? [], $source);
        }
    }

    private function syncFunctions(Experience $experience, array $slugs, string $source): void
    {
        $ids = $this->matcher->ids();
        $links = [];
        foreach ($slugs as $slug) {
            if (isset($ids[$slug])) {
                $links[$ids[$slug]] = ['source' => $source];
            }
        }
        if ($source === 'ai') { // The dictionary adds what a job title plainly says.
            foreach (array_keys($this->matcher->find($experience->job_title)) as $slug) {
                $links[$ids[$slug]] ??= ['source' => 'dictionary'];
            }
        }
        if (count($links) > 1) {
            unset($links[$ids['other'] ?? 0]);
        }
        $experience->functions()->sync($links);
    }

    /** @param list<string> $names */
    public function replaceSkills(Candidate $candidate, array $names): void
    {
        $ids = collect($names)->map(fn ($n) => Text::skill((string) $n))
            ->filter(fn ($n) => $n !== null && ! FairUse::isProtected($n))
            ->map(fn ($n) => Skill::named($n)->id)->unique()->values();
        $candidate->skills()->sync($ids);
    }

    public function replaceEducation(Candidate $candidate, array $rows): void
    {
        $candidate->educations()->delete();
        foreach ($rows as $row) {
            if (filled($row['degree'] ?? null)) {
                $candidate->educations()->create([
                    'degree' => mb_substr($row['degree'], 0, 250),
                    'institute' => filled($row['institute'] ?? null) ? mb_substr($row['institute'], 0, 250) : null,
                    'year' => filled($row['year'] ?? null) ? mb_substr((string) $row['year'], 0, 20) : null,
                ]);
            }
        }
    }

    public function replaceCertifications(Candidate $candidate, array $names): void
    {
        $candidate->certifications()->delete();
        foreach (array_filter($names, 'filled') as $name) {
            $candidate->certifications()->create(['name' => mb_substr($name, 0, 250)]);
        }
    }

    /** Recalculate everything worked out from other fields. Call after any change. */
    public function refreshDerived(Candidate $candidate): void
    {
        $candidate->load('experiences', 'skills', 'certifications');
        $candidate->phone_normalised = Text::normalisePhone($candidate->phone);
        $candidate->total_experience_months = $this->calculator->calculate(
            $candidate->experiences->map(fn ($e) => ['start' => $e->start_date, 'end' => $e->end_date, 'current' => $e->is_current])
        )['months'];
        $candidate->save();

        $text = implode("\n", [...$candidate->skills->pluck('name'), ...$candidate->certifications->pluck('name'), $candidate->current_title]);
        $ids = $this->matcher->ids();
        $mentions = [];
        foreach ($this->matcher->find($text) as $slug => $term) {
            $mentions[$ids[$slug]] = ['term' => $term];
        }
        $candidate->functionMentions()->sync($mentions);

        $this->flagDuplicates($candidate);
    }

    private function flagDuplicates(Candidate $candidate): void
    {
        foreach (['email' => 'Same email', 'phone_normalised' => 'Same phone number'] as $field => $reason) {
            if (blank($candidate->$field)) {
                continue;
            }
            foreach (Candidate::where($field, $candidate->$field)->whereKeyNot($candidate->id)->limit(20)->pluck('id') as $other) {
                DuplicateFlag::firstOrCreate(
                    ['candidate_id' => min($candidate->id, $other), 'other_candidate_id' => max($candidate->id, $other)],
                    ['reason' => $reason],
                );
            }
        }
    }

    /** After the dictionary changes, apply it again to saved candidates. AI and manual choices are kept. */
    public function reapplyDictionary(Candidate $candidate): void
    {
        $ids = $this->matcher->ids();
        foreach ($candidate->experiences()->with('functions')->get() as $experience) {
            $sources = $experience->functions->pluck('pivot.source');
            if ($sources->contains('manual')) {
                continue;
            }
            $text = $sources->contains('ai') ? $experience->job_title : $experience->job_title."\n".implode("\n", $experience->responsibilities ?? [])."\n".$experience->evidence;
            $links = $experience->functions->where('pivot.source', 'ai')->mapWithKeys(fn ($f) => [$f->id => ['source' => 'ai']])->all();
            foreach (array_keys($this->matcher->find($text)) as $slug) {
                $links[$ids[$slug]] ??= ['source' => 'dictionary'];
            }
            if (! $links && isset($ids['other'])) {
                $links[$ids['other']] = ['source' => 'dictionary'];
            }
            $experience->functions()->sync($links);
        }
        $this->refreshDerived($candidate);
    }

    /** Move everything from $from to $into, then remove $from. Existing details of $into win. */
    public function merge(Candidate $into, Candidate $from): void
    {
        DB::transaction(function () use ($into, $from) {
            foreach (['full_name', 'email', 'phone', 'city', 'current_title', 'summary', 'category_id'] as $field) {
                if (blank($into->$field)) {
                    $into->$field = $from->$field;
                }
            }
            $key = fn ($e) => mb_strtolower($e->job_title).'|'.$e->start_date?->format('Y-m');
            $have = $into->experiences->map($key);
            foreach ($from->experiences as $experience) {
                if (! $have->contains($key($experience))) {
                    $experience->update(['candidate_id' => $into->id]);
                }
            }
            $into->skills()->syncWithoutDetaching($from->skills->pluck('id'));
            foreach (['educations' => 'degree', 'certifications' => 'name'] as $relation => $column) {
                $known = $into->$relation->pluck($column)->map(fn ($v) => mb_strtolower($v));
                foreach ($from->$relation as $row) {
                    if (! $known->contains(mb_strtolower($row->$column))) {
                        $row->update(['candidate_id' => $into->id]);
                    }
                }
            }
            $jobs = $into->applications()->pluck('job_opening_id');
            $from->applications()->whereNotIn('job_opening_id', $jobs)->update(['candidate_id' => $into->id]);
            $from->notes()->update(['candidate_id' => $into->id]);
            $from->cvFiles()->update(['candidate_id' => $into->id]);

            // The joined history came from two CVs, so re-reading one of them must not replace it.
            $into->markEdited(['experiences', 'skills', 'educations', 'certifications']);
            $into->save();
            $from->refresh()->delete();
            $this->refreshDerived($into->refresh());
        });
    }

    private function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^((?:19|20)\d{2})-(0[1-9]|1[0-2])/', $value, $m) ? "$m[1]-$m[2]-01" : null;
    }
}
