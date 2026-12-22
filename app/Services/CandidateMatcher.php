<?php

namespace App\Services;

use App\Models\JobFunction;
use App\Models\Setting;
use App\Models\Skill;
use App\Support\Criteria;
use App\Support\Text;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Compares saved CV data with criteria. Never calls the AI. */
class CandidateMatcher
{
    private const MET = 2;

    private const UNKNOWN = 1;

    private const MISSING = 0;

    public function __construct(private ExperienceCalculator $calculator, private ScoreCalculator $scorer) {}

    /**
     * @return array{full:list<array>, partial:list<array>, check:list<array>, counts:array<string,int>}
     */
    public function search(array $criteria): array
    {
        $out = ['full' => [], 'partial' => [], 'check' => [], 'counts' => $this->emptyCounts()];
        if (Criteria::isEmpty($criteria)) {
            return $out;
        }

        $weights = Setting::read('weights');
        $functionNames = JobFunction::pluck('name', 'slug');
        $slugById = JobFunction::pluck('slug', 'id');
        $wanted = $criteria['required_functions'];
        $wantedIds = $slugById->filter(fn ($s) => in_array($s, $wanted, true));

        $skillHits = [];
        foreach ([...$criteria['required_skills'], ...$criteria['preferred_skills']] as $skill) {
            $skillHits[$skill] = $this->candidatesWithSkill($skill);
        }

        $candidates = $this->candidates($criteria, $wantedIds->keys(), $skillHits);
        $ids = $candidates->pluck('id');
        $narrow = $ids->count() < 3000;
        $forCandidates = fn (Builder $q, string $column = 'candidate_id') => $narrow ? $q->whereIn($column, $ids) : $q;

        $links = $wantedIds->isEmpty() ? collect() : DB::table('experience_job_function')->whereIn('job_function_id', $wantedIds->keys())
            ->get(['experience_id', 'job_function_id'])->groupBy('experience_id');
        $experiences = $forCandidates(DB::table('experiences'))->orderBy('id')->get(['id', 'candidate_id', 'start_date', 'end_date', 'is_current', DB::raw('evidence is not null as has_evidence')])->groupBy('candidate_id');
        $mentions = $wantedIds->isEmpty() ? collect() : $forCandidates(DB::table('candidate_function_mentions'))->whereIn('job_function_id', $wantedIds->keys())->get()->groupBy('candidate_id');
        $files = $forCandidates(DB::table('cv_files')->whereNotNull('candidate_id'))->orderBy('id')->get(['id', 'candidate_id', 'uuid', 'status'])->keyBy('candidate_id');
        $education = $criteria['education'] === null ? collect() : $forCandidates(DB::table('educations'))->select('candidate_id', 'degree as text')
            ->unionAll($forCandidates(DB::table('certifications'))->select('candidate_id', 'name as text'))->get()->groupBy('candidate_id');

        $anyFull = 0;
        foreach ($candidates as $c) {
            $jobs = $experiences->get($c->id, collect());
            $states = $matched = $missing = $unknown = [];
            $note = function (int $state, string $label, ?string $missingLabel = null) use (&$states, &$matched, &$missing, &$unknown) {
                $states[] = $state;
                match ($state) {
                    self::MET => $matched[] = $label,
                    self::UNKNOWN => $unknown[] = $missingLabel ?? $label,
                    self::MISSING => $missing[] = $missingLabel ?? $label,
                };
            };

            // Functions
            $functionStates = $quality = [];
            $yearRatios = [];
            $relevant = [];
            $core = false;
            $mentioned = $mentions->get($c->id, collect())->keyBy(fn ($m) => $slugById[$m->job_function_id]);
            foreach ($wanted as $slug) {
                $name = $functionNames[$slug] ?? $slug;
                $minimum = $criteria['min_years_by_function'][$slug] ?? null;
                $own = $jobs->filter(fn ($j) => $links->get($j->id)?->contains(fn ($l) => $slugById[$l->job_function_id] === $slug) ?? false);
                foreach ($own as $job) {
                    $relevant[$job->id] = $job;
                }

                if ($own->isEmpty() && ! $mentioned->has($slug)) {
                    $functionStates[$slug] = self::MISSING;
                    $quality[$slug] = 0.0;
                    $missing[] = $minimum ? "$name: ".$this->years($minimum) : $name;
                    $minimum && $yearRatios[$slug] = 0.0;

                    continue;
                }
                $core = true;
                $quality[$slug] = $own->isEmpty() ? ScoreCalculator::FROM_LIST : ScoreCalculator::FROM_JOB;
                $time = $this->duration($own);
                $label = "$name: ".Text::months($time['months']);
                if ($own->isEmpty()) { // Worth reading, but no job proves the experience.
                    $functionStates[$slug] = self::MISSING;
                    $minimum && $yearRatios[$slug] = 0.0;
                    $missing[] = "$name: only named in skills, no job shows it";

                    continue;
                }
                [$state, $ratio] = $minimum ? $this->compare($time, $minimum, false) : [self::MET, null];
                $functionStates[$slug] = $state;
                $ratio !== null && $yearRatios[$slug] = $ratio;
                match ($state) {
                    self::MET => $matched[] = $label,
                    self::UNKNOWN => $unknown[] = "$name: ".$this->years($minimum).' needed, duration unknown',
                    self::MISSING => $missing[] = "$name: ".$this->years($minimum).' needed, has '.lcfirst(Text::months($time['months'])),
                };
            }
            $all = $functionStates ? min($functionStates) : null;
            $any = $functionStates ? max($functionStates) : null;

            // Total experience
            if ($criteria['min_total_years'] !== null) {
                $time = $this->duration($jobs);
                [$state, $ratio] = $this->compare($time, $criteria['min_total_years'], $jobs->isEmpty());
                $yearRatios['total'] = $ratio;
                $need = 'Total experience: '.$this->years($criteria['min_total_years']);
                $note($state, 'Total experience: '.Text::months($time['months']), $state === self::UNKNOWN ? "$need needed, duration unknown" : "$need needed, has ".lcfirst(Text::months($time['months'])));
            }

            // Skills
            $skillQuality = ['required' => [], 'preferred' => []];
            foreach (['required', 'preferred'] as $kind) {
                foreach ($criteria["{$kind}_skills"] as $skill) {
                    $hit = $skillHits[$skill][$c->id] ?? null;
                    $skillQuality[$kind][] = $hit ?? 0.0;
                    if ($kind === 'required') {
                        $core = $core || $hit !== null;
                        $note($hit !== null ? self::MET : self::MISSING, $skill);
                    } else { // Preferred skills change the score, never the tab.
                        $hit !== null ? $matched[] = "$skill (preferred)" : $missing[] = "$skill (preferred)";
                    }
                }
            }

            // Education and city
            $educationOk = $cityOk = null;
            if ($criteria['education'] !== null) {
                $educationOk = EducationMatcher::matches($criteria['education'], $education->get($c->id, collect())->pluck('text')->all());
                $note($this->state($educationOk), $criteria['education'], $educationOk === null ? "{$criteria['education']}: education not found in CV" : null);
            }
            if ($criteria['city'] !== null) {
                $cityOk = blank($c->city) ? null : Text::hasPhrase($c->city, $criteria['city']) || Text::hasPhrase($criteria['city'], $c->city);
                $note($this->state($cityOk), $criteria['city'], $cityOk === null ? "{$criteria['city']}: city not found in CV" : ($cityOk ? null : "{$criteria['city']} (lives in {$c->city})"));
            }

            $withMode = fn (?int $group) => $group === null ? $states : [...$states, $group];
            if ($functionStates && min($withMode($any)) === self::MET) {
                $anyFull++;
            }
            $final = $withMode($criteria['match_mode'] === 'any' ? $any : $all);
            $core = $core || (! $wanted && ! $criteria['required_skills'] && in_array(self::MET, $final, true));

            $file = $files->get($c->id);
            $unread = $jobs->isEmpty() && $file?->status === 'needs_review';
            $worst = $final ? min($final) : self::MET;
            // Only preferred skills were asked for: at least one must be there.
            if (! $final && ! array_filter($skillQuality['preferred'])) {
                $worst = self::MISSING;
                $core = false;
            }
            $tab = match (true) {
                $worst === self::MET => 'full',
                $unread => 'check',
                $worst === self::UNKNOWN => 'check',
                $core => 'partial',
                default => null,
            };
            if ($tab === null) {
                continue;
            }
            if ($unread && $tab === 'check') {
                array_unshift($unknown, 'Work experience could not be read');
            }

            $functionPart = null;
            if ($quality) {
                $average = array_sum($quality) / count($quality);
                $functionPart = $criteria['match_mode'] === 'any' ? 0.8 * max($quality) + 0.2 * $average : $average;
            }
            if ($criteria['match_mode'] === 'any' && $criteria['min_years_by_function']) { // Judge years on the best function only.
                $own = array_intersect_key($yearRatios, array_flip($wanted));
                $yearRatios = array_filter([...array_diff_key($yearRatios, $own), 'best' => $own ? max($own) : null], fn ($v) => $v !== null);
            }
            $mean = fn (array $values) => $values ? array_sum($values) / count($values) : null;
            $months = $this->duration($wanted ? collect($relevant) : $jobs)['months'];
            $proof = collect($relevant ?: $jobs->all())->sortByDesc('has_evidence')->first();

            $out[$tab][] = [
                'key' => 'c'.$c->id, 'candidate_id' => $c->id, 'cv_file_id' => $file?->id, 'uuid' => $file?->uuid, 'cv_status' => $file?->status,
                'name' => $c->full_name, 'title' => $c->current_title, 'city' => $c->city,
                'months' => $months, 'experience_id' => $proof?->has_evidence ? $proof->id : null,
                'score' => $this->scorer->score([
                    'functions' => $functionPart,
                    'years' => $mean($yearRatios),
                    'required_skills' => $mean($skillQuality['required']),
                    'preferred_skills' => $mean($skillQuality['preferred']),
                    'education' => $criteria['education'] === null ? null : (float) ($educationOk === true),
                    'city' => $criteria['city'] === null ? null : (float) ($cityOk === true),
                ], $weights),
                'matched' => $matched, 'missing' => $missing, 'unknown' => $unknown,
            ];
        }

        foreach ($this->unreadableFiles() as $file) {
            $out['check'][] = [
                'key' => 'f'.$file->id, 'candidate_id' => null, 'cv_file_id' => $file->id, 'uuid' => $file->uuid, 'cv_status' => $file->status,
                'name' => $file->original_name, 'title' => null, 'city' => null, 'months' => null, 'experience_id' => null, 'score' => null,
                'matched' => [], 'missing' => [], 'unknown' => [$file->error_message ?: 'This CV could not be read'],
            ];
        }

        foreach (['full', 'partial', 'check'] as $tab) {
            usort($out[$tab], fn ($a, $b) => [$b['score'] ?? -1, $b['months'] ?? -1, $a['key']] <=> [$a['score'] ?? -1, $a['months'] ?? -1, $b['key']]);
            $out['counts'][$tab] = count($out[$tab]);
        }
        $out['counts']['any_full'] = $anyFull;

        return $out;
    }

    /** Load only people who could match, plus those whose CV was not read well enough to tell. */
    private function candidates(array $criteria, Collection $functionIds, array $skillHits): Collection
    {
        $query = DB::table('candidates')->select('id', 'full_name', 'current_title', 'city')->orderBy('id');
        if ($functionIds->isNotEmpty() || $criteria['required_skills']) {
            $withSkill = collect($criteria['required_skills'])->flatMap(fn ($s) => array_keys($skillHits[$s]))->unique()->values();
            $query->where(fn ($q) => $q
                ->whereIn('id', DB::table('experiences')->join('experience_job_function as l', 'l.experience_id', '=', 'experiences.id')->whereIn('l.job_function_id', $functionIds)->select('candidate_id'))
                ->orWhereIn('id', DB::table('candidate_function_mentions')->whereIn('job_function_id', $functionIds)->select('candidate_id'))
                ->orWhereIn('id', $withSkill)
                ->orWhere(fn ($q) => $q
                    ->whereNotExists(fn ($s) => $s->from('experiences')->whereColumn('experiences.candidate_id', 'candidates.id'))
                    ->whereExists(fn ($s) => $s->from('cv_files')->whereColumn('cv_files.candidate_id', 'candidates.id')->where('status', 'needs_review'))));
        }

        return $query->get();
    }

    /** @return array<int, float> candidate id => strength of the proof */
    private function candidatesWithSkill(string $skill): array
    {
        $hits = [];
        $skillIds = Skill::where('name', 'like', '%'.addcslashes($skill, '%_\\').'%')->pluck('name', 'id')->filter(fn ($name) => Text::hasPhrase($name, $skill))->keys();
        foreach (DB::table('candidate_skill')->whereIn('skill_id', $skillIds)->pluck('candidate_id') as $id) {
            $hits[$id] = 0.7;
        }

        $files = DB::table('cv_files')->whereNotNull('candidate_id');
        $tokens = preg_split('/\s+/u', $skill);
        if (collect($tokens)->every(fn ($t) => preg_match('/^[\p{L}\p{N}]{3,}$/u', $t))) {
            $files->whereFullText('extracted_text', '"'.$skill.'"', ['mode' => 'boolean']);
        } else { // The full-text index skips short words and symbols, such as "HR" or "C++".
            $files->where('extracted_text', 'regexp', '(^|[^[:alnum:]])'.preg_quote($skill).'([^[:alnum:]]|$)');
        }
        foreach ($files->pluck('candidate_id') as $id) {
            $hits[$id] = 0.7;
        }

        if ($hits) {
            $like = '%'.addcslashes($skill, '%_\\').'%';
            $inJobs = DB::table('experiences')->where(fn ($q) => $q->where('job_title', 'like', $like)->orWhere('evidence', 'like', $like)->orWhere('responsibilities', 'like', $like))
                ->get(['candidate_id', 'job_title', 'evidence', 'responsibilities']);
            foreach ($inJobs as $job) {
                if (isset($hits[$job->candidate_id]) && Text::hasPhrase("$job->job_title\n$job->evidence\n$job->responsibilities", $skill)) {
                    $hits[$job->candidate_id] = 1.0;
                }
            }
        }

        return $hits;
    }

    private function unreadableFiles(): Collection
    {
        return DB::table('cv_files')->whereNull('candidate_id')->whereIn('status', ['needs_review', 'failed'])->orderBy('id')->get(['id', 'uuid', 'original_name', 'error_message', 'status']);
    }

    private function emptyCounts(): array
    {
        $waiting = DB::table('cv_files')->whereNotIn('status', ['ready', 'needs_review', 'failed'])->whereNull('candidate_id')->count();
        $searched = DB::table('candidates')->count() + DB::table('cv_files')->whereNull('candidate_id')->whereIn('status', ['needs_review', 'failed'])->count();

        return ['searched' => $searched, 'full' => 0, 'partial' => 0, 'check' => 0, 'any_full' => 0, 'still_reading' => $waiting];
    }

    private function duration(Collection $jobs): array
    {
        return $this->calculator->calculate($jobs->map(fn ($j) => ['start' => $j->start_date, 'end' => $j->end_date, 'current' => (bool) $j->is_current]));
    }

    /** @return array{0:int,1:float} state, and how much of the minimum was reached */
    private function compare(array $time, float $minimumYears, bool $noJobs): array
    {
        $needed = $minimumYears * 12;
        $months = $time['months'];
        if ($months !== null && $months >= $needed) {
            return [self::MET, 1.0];
        }

        // Undated jobs could make up the difference, so a person has to look.
        return [$months === null || $time['incomplete'] || $noJobs ? self::UNKNOWN : self::MISSING, ($months ?? 0) / $needed];
    }

    private function state(?bool $ok): int
    {
        return $ok === null ? self::UNKNOWN : ($ok ? self::MET : self::MISSING);
    }

    private function years(float $years): string
    {
        return rtrim(rtrim(number_format($years, 1), '0'), '.').($years == 1 ? ' year' : ' years');
    }
}
