<?php

namespace App\Livewire;

use App\Exports\CandidatesExport;
use App\Models\ActivityLog;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\Experience;
use App\Models\JobFunction;
use App\Models\JobOpening;
use App\Models\Search;
use App\Models\Skill;
use App\Services\BulkDownloadService;
use App\Services\CandidateDeleter;
use App\Services\CandidateMatcher;
use App\Services\QueryParser;
use App\Services\Shortlister;
use App\Support\Criteria;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class SearchPage extends Component
{
    use WithPagination;

    public string $query = '';

    /** Changed only through the methods below, which clean every value. */
    #[Locked]
    public array $criteria = Criteria::EMPTY;

    #[Locked]
    public array $ignored = [];

    #[Locked]
    public ?int $searchId = null;

    public string $tab = 'full';

    /** @var list<string> result keys */
    public array $selected = [];

    public string $jobId = '';

    public string $saveName = '';

    public ?string $previewUuid = null;

    public function boot(): void
    {
        $this->authorize('view cvs');
    }

    public function mount(): void
    {
        $this->jobId = (string) (request()->integer('job') ?: JobOpening::where('status', 'open')->orderBy('id')->value('id'));
        if ($id = request()->integer('saved')) {
            $search = Search::where('user_id', auth()->id())->findOrFail($id);
            $this->query = (string) $search->query_text;
            $this->searchId = $search->id;
            $this->use($search->criteria);
            $search->update(['result_counts' => $this->results['counts']]);
        } elseif ($id = request()->integer('job')) {
            $job = JobOpening::findOrFail($id);
            $this->query = (string) $job->requirement_text;
            $job->criteria ? $this->use($job->criteria) : $this->run();
        } elseif (filled(request('q'))) {
            $this->query = mb_substr((string) request('q'), 0, 1000);
            $this->run();
        }
    }

    public function run(): void
    {
        $this->validate(['query' => 'required|string|max:1000'], ['query.required' => 'Describe the person you need first.']);
        $parsed = app(QueryParser::class)->parse($this->query);
        $this->ignored = $parsed['ignored'];
        $this->searchId = null;
        $this->use($parsed['criteria']);

        if (! Criteria::isEmpty($this->criteria)) {
            $this->dispatch('criteria-ready');
            $this->searchId = Search::create([
                'user_id' => auth()->id(), 'query_text' => $this->query, 'criteria' => $this->criteria, 'result_counts' => $this->results['counts'],
            ])->id;
            ActivityLog::record('Searched CVs');
        }
    }

    private function use(array $criteria): void
    {
        $this->criteria = Criteria::normalise($criteria, JobFunction::pluck('slug')->all(), $this->ignored);
        unset($this->results);
        $this->selected = [];
        $this->resetPage();
        $counts = $this->results['counts'];
        $this->tab = $counts['full'] || ! ($counts['partial'] + $counts['check']) ? 'full' : ($counts['partial'] ? 'partial' : 'check');
    }

    #[Computed]
    public function results(): array
    {
        return app(CandidateMatcher::class)->search($this->criteria);
    }

    // Editing the criteria

    public function setMode(string $mode): void
    {
        $this->use([...$this->criteria, 'match_mode' => $mode]);
    }

    public function addFunction(string $slug): void
    {
        $this->use([...$this->criteria, 'required_functions' => [...$this->criteria['required_functions'], $slug]]);
    }

    public function toggleFunction(string $slug): void
    {
        in_array($slug, $this->criteria['required_functions'], true) ? $this->removeFunction($slug) : $this->addFunction($slug);
    }

    public function clearAll(): void
    {
        $this->query = '';
        $this->ignored = [];
        $this->searchId = null;
        $this->use(Criteria::EMPTY);
    }

    public function removeFunction(string $slug): void
    {
        $years = $this->criteria['min_years_by_function'];
        unset($years[$slug]);
        $this->use([...$this->criteria, 'required_functions' => array_diff($this->criteria['required_functions'], [$slug]), 'min_years_by_function' => $years]);
    }

    public function setFunctionYears(string $slug, string $years): void
    {
        $this->use([...$this->criteria, 'min_years_by_function' => [...$this->criteria['min_years_by_function'], $slug => $years]]);
    }

    public function setField(string $field, string $value): void
    {
        abort_unless(in_array($field, ['min_total_years', 'education', 'city'], true), 422);
        $this->use([...$this->criteria, $field => $value]);
    }

    public function addSkill(string $kind, string $skill): void
    {
        abort_unless(in_array($kind, ['required_skills', 'preferred_skills'], true), 422);
        $this->use([...$this->criteria, $kind => [...$this->criteria[$kind], $skill]]);
    }

    public function removeSkill(string $kind, int $index): void
    {
        abort_unless(in_array($kind, ['required_skills', 'preferred_skills'], true), 422);
        $skills = $this->criteria[$kind];
        unset($skills[$index]);
        $this->use([...$this->criteria, $kind => $skills]);
    }

    public function showTab(string $tab): void
    {
        $this->tab = in_array($tab, ['full', 'partial', 'check'], true) ? $tab : 'full';
        $this->resetPage();
    }

    // Working with results

    public function selectAll(): void
    {
        $this->selected = array_column($this->results[$this->tab], 'key');
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function preview(string $uuid): void
    {
        $cv = CvFile::where('uuid', $uuid)->firstOrFail();
        $this->authorize('view', $cv);
        ActivityLog::record('Viewed CV', $cv);
        $this->previewUuid = $cv->uuid;
    }

    /** @return list<array> */
    private function chosen(): array
    {
        $keys = array_flip(array_filter($this->selected, 'is_string'));

        return array_values(array_filter([...$this->results['full'], ...$this->results['partial'], ...$this->results['check']], fn ($r) => isset($keys[$r['key']])));
    }

    public function downloadSelected()
    {
        return $this->zip($this->chosen(), 'Select at least one CV first.');
    }

    public function downloadAllFull()
    {
        return $this->zip($this->results['full'], 'There are no full matches to download.');
    }

    private function zip(array $rows, string $empty)
    {
        $this->authorize('download cvs');
        if (! $rows) {
            $this->dispatch('toast', text: $empty, type: 'warning');

            return null;
        }
        $export = app(BulkDownloadService::class)->request(auth()->user(), $rows);
        ActivityLog::record('Requested ZIP', null, count($rows).' CVs');
        if ($export->status === 'ready') {
            return $this->redirectRoute('export', $export);
        }
        $this->dispatch('toast', text: 'Your ZIP is being prepared. The bell at the top will show it when it is ready.', type: 'info');

        return null;
    }

    public function deleteSelected(CandidateDeleter $deleter): void
    {
        $this->authorize('delete candidates');
        set_time_limit(600);
        $rows = collect($this->chosen());
        $n = $rows->count();
        $deleter->many($rows->pluck('candidate_id')->filter()->values()->all());
        CvFile::whereIn('id', $rows->whereNull('candidate_id')->pluck('cv_file_id'))->get()->each(fn ($cv) => $deleter->file($cv));
        $this->use($this->criteria);
        $this->dispatch('toast', text: "$n deleted, with their CV files.");
    }

    public function exportExcel()
    {
        $this->authorize('download cvs');
        $results = collect($this->chosen() ?: $this->results[$this->tab])->filter(fn ($r) => $r['cv_file_id']);
        $files = CvFile::with('candidate')->select('id', 'candidate_id', 'original_name')->whereIn('id', $results->pluck('cv_file_id'))->get()->keyBy('id');
        $rows = $results->map(fn ($r) => BulkDownloadService::summaryRow($files[$r['cv_file_id']], [...$r, 'missing' => [...$r['missing'], ...$r['unknown']]]))->values()->all();
        ActivityLog::record('Exported to Excel', null, count($rows).' candidates');

        return Excel::download(new CandidatesExport($rows), 'Candidates '.now()->format('Y-m-d').'.xlsx');
    }

    public function shortlist(?string $key = null): void
    {
        $this->authorize('shortlist');
        $job = JobOpening::where('status', 'open')->find((int) $this->jobId);
        if (! $job) {
            $this->dispatch('toast', text: 'Choose a job or shortlist first.', type: 'warning');

            return;
        }
        $rows = $key === null ? $this->chosen() : array_filter([...$this->results['full'], ...$this->results['partial'], ...$this->results['check']], fn ($r) => $r['key'] === $key);
        $rows = array_values(array_filter($rows, fn ($r) => $r['candidate_id']));
        $rows && app(Shortlister::class)->add($job, $rows);
        $this->dispatch('toast', text: $rows ? count($rows).' added to "'.$job->title.'".' : 'Select at least one candidate first.', type: $rows ? 'success' : 'warning');
    }

    public function save(): void
    {
        $this->validate(['saveName' => 'required|string|max:100'], ['saveName.required' => 'Give this search a name.']);
        Search::updateOrCreate(['user_id' => auth()->id(), 'name' => $this->saveName], ['query_text' => $this->query, 'criteria' => $this->criteria, 'result_counts' => $this->results['counts']]);
        $this->saveName = '';
        $this->dispatch('toast', text: 'Search saved. Run it again any time from this page.');
    }

    public function deleteSaved(int $id): void
    {
        Search::where('user_id', auth()->id())->findOrFail($id)->delete();
    }

    public function render()
    {
        $perPage = 20;
        $all = $this->results[$this->tab];
        $page = max(1, min($this->getPage(), (int) ceil(count($all) / $perPage) ?: 1));
        $rows = array_slice($all, ($page - 1) * $perPage, $perPage);

        return view('livewire.search-page', [
            'rows' => $rows,
            'pages' => new LengthAwarePaginator($rows, count($all), $perPage, $page),
            'quotes' => Experience::whereIn('id', array_filter(array_column($rows, 'experience_id')))->get(['id', 'job_title', 'company', 'evidence'])->keyBy('id'),
            'phones' => Candidate::whereIn('id', array_filter(array_column($rows, 'candidate_id')))->get(['id', 'phone', 'phone_normalised'])->keyBy('id'),
            'functions' => JobFunction::orderBy('id')->pluck('name', 'slug'),
            'jobs' => JobOpening::where('status', 'open')->orderBy('id')->get(['id', 'title']),
            'saved' => Search::where('user_id', auth()->id())->whereNotNull('name')->latest()->limit(20)->get(),
            'cities' => Candidate::whereNotNull('city')->distinct()->orderBy('city')->limit(300)->pluck('city'),
            'skillNames' => Skill::whereHas('candidates')->withCount('candidates')->orderByDesc('candidates_count')->orderBy('name')->limit(200)->pluck('name'),
            'cvCount' => CvFile::count(),
            'hasCriteria' => ! Criteria::isEmpty($this->criteria),
            'previewCv' => $this->previewUuid ? CvFile::with('candidate')->where('uuid', $this->previewUuid)->first() : null,
        ])->title('Search');
    }
}
