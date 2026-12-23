<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Services\CandidateDeleter;
use App\Services\QueryParser;
use App\Services\Shortlister;
use App\Support\Criteria;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** One job and the people on its list. */
class JobBoard extends Component
{
    use WithPagination;

    #[Locked]
    public int $jobId;

    public bool $editing = false;

    public string $title = '';

    public string $requirement = '';

    public string $stage = '';

    /** @var list<string> application ids */
    public array $selected = [];

    public function mount(JobOpening $jobOpening): void
    {
        $this->jobId = $jobOpening->id;
    }

    public function boot(): void
    {
        $this->authorize('view cvs');
    }

    private function job(): JobOpening
    {
        return JobOpening::findOrFail($this->jobId);
    }

    private function toast(string $text, string $type = 'success'): void
    {
        $this->dispatch('toast', text: $text, type: $type);
    }

    // The job itself

    public function edit(): void
    {
        $this->title = $this->job()->title;
        $this->requirement = (string) $this->job()->requirement_text;
        $this->editing = true;
    }

    public function save(QueryParser $parser): void
    {
        $this->authorize('shortlist');
        $this->validate(['title' => 'required|string|max:200', 'requirement' => 'nullable|string|max:1000']);
        $job = $this->job();
        $job->update([
            'title' => $this->title, 'requirement_text' => $this->requirement ?: null,
            'criteria' => $this->requirement === (string) $job->requirement_text ? $job->criteria : (filled($this->requirement) ? $parser->parse($this->requirement)['criteria'] : null),
        ]);
        $this->editing = false;
    }

    public function toggleStatus(): void
    {
        $this->authorize('shortlist');
        $job = $this->job();
        $job->update(['status' => $job->status === 'open' ? 'closed' : 'open']);
    }

    /** Removes the job and its list only. The people and their CVs stay. */
    public function deleteJob()
    {
        $this->authorize('shortlist');
        $job = $this->job();
        ActivityLog::record('Deleted job', $job);
        $job->delete();
        session()->flash('status', 'The list was deleted. The people and their CVs are still in Candidates.');

        return $this->redirectRoute('jobs');
    }

    public function addMatches(Shortlister $shortlister): void
    {
        $this->authorize('shortlist');
        $job = $this->job();
        if (Criteria::isEmpty($job->criteria ?? Criteria::EMPTY)) {
            $this->toast('Press Edit and write who you need first.', 'warning');

            return;
        }
        $full = $shortlister->matches($job)['full'];
        $new = $full ? $shortlister->add($job, $full) : 0;
        $this->toast($new ? "$new added to the list." : ($full ? 'Everyone who fully matches is already on the list.' : 'Nobody fully matches yet. Press Search and choose to see partial matches.'), $new ? 'success' : 'info');
    }

    // The people on the list

    public function showStage(string $stage): void
    {
        $this->stage = isset(JobApplication::STAGES[$stage]) ? $stage : '';
        $this->selected = [];
        $this->resetPage();
    }

    private function shown()
    {
        return $this->job()->applications()->when($this->stage !== '', fn ($q) => $q->where('stage', $this->stage));
    }

    /** @return list<int> */
    private function chosen(): array
    {
        return $this->job()->applications()->whereIn('id', array_filter($this->selected, 'is_numeric'))->pluck('id')->all();
    }

    public function selectAll(): void
    {
        $this->selected = $this->shown()->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function move(int $id, string $stage): void
    {
        $this->authorize('shortlist');
        abort_unless(isset(JobApplication::STAGES[$stage]), 422);
        $application = $this->job()->applications()->with('candidate')->findOrFail($id);
        $application->update(['stage' => $stage]);
        ActivityLog::record('Changed stage', $application->candidate, JobApplication::STAGES[$stage]);
    }

    public function moveSelected(string $stage): void
    {
        $this->authorize('shortlist');
        abort_unless(isset(JobApplication::STAGES[$stage]), 422);
        $n = JobApplication::whereIn('id', $this->chosen())->update(['stage' => $stage]);
        ActivityLog::record('Changed stage', $this->job(), "$n people to ".JobApplication::STAGES[$stage]);
        $this->selected = [];
        $this->toast("$n moved to ".JobApplication::STAGES[$stage].'.');
    }

    public function remove(int $id): void
    {
        $this->authorize('shortlist');
        $this->job()->applications()->findOrFail($id)->delete();
        $this->selected = array_values(array_diff($this->selected, [(string) $id]));
    }

    public function removeSelected(): void
    {
        $this->authorize('shortlist');
        $n = JobApplication::whereIn('id', $this->chosen())->delete();
        ActivityLog::record('Removed from list', $this->job(), "$n people");
        $this->selected = [];
        $this->resetPage();
        $this->toast("$n taken off the list. Their CVs are kept.");
    }

    public function deleteSelected(CandidateDeleter $deleter): void
    {
        $this->authorize('delete candidates');
        set_time_limit(600);
        $n = $deleter->many(JobApplication::whereIn('id', $this->chosen())->pluck('candidate_id')->all());
        $this->selected = [];
        $this->resetPage();
        $this->toast("$n deleted, with their CV files.");
    }

    /** A ZIP of the ticked people, or of everyone shown when nobody is ticked. */
    public function zip(Shortlister $shortlister)
    {
        $this->authorize('download cvs');
        $ids = $this->selected ? $this->chosen() : $this->shown()->pluck('id')->all();
        $export = $shortlister->zip(auth()->user(), $this->job(), $ids, $this->selected ? count($ids).' chosen' : (JobApplication::STAGES[$this->stage] ?? null));
        $this->dispatch('zip-requested');
        if ($export?->status === 'ready') {
            return $this->redirectRoute('export', $export);
        }
        $this->toast($export ? 'Your ZIP is being prepared. It will appear under Your ZIP files.' : 'There are no CVs to download here.', $export ? 'info' : 'warning');

        return null;
    }

    public function render()
    {
        $job = $this->job();

        return view('livewire.job-board', [
            'job' => $job,
            'counts' => $job->applications()->toBase()->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage'),
            'people' => $this->shown()->with(['candidate:id,full_name,current_title,city,phone,phone_normalised,email,total_experience_months', 'candidate.latestCv' => fn ($q) => $q->select('cv_files.id', 'cv_files.candidate_id', 'uuid')])
                ->orderByDesc('score')->orderBy('id')->paginate(50),
        ])->title($job->title);
    }
}
