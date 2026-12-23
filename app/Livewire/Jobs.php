<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\JobOpening;
use App\Services\QueryParser;
use App\Services\Shortlister;
use Livewire\Component;
use Livewire\WithPagination;

class Jobs extends Component
{
    use WithPagination;

    public string $title = '';

    public string $requirement = '';

    /** @var list<string> job ids */
    public array $selected = [];

    public function boot(): void
    {
        $this->authorize('view cvs');
    }

    public function create(QueryParser $parser)
    {
        $this->authorize('shortlist');
        $this->validate(['title' => 'required|string|max:200', 'requirement' => 'nullable|string|max:1000'], ['title.required' => 'Give the job a title.']);
        $job = JobOpening::create([
            'title' => $this->title, 'requirement_text' => $this->requirement ?: null,
            'criteria' => filled($this->requirement) ? $parser->parse($this->requirement)['criteria'] : null, 'created_by' => auth()->id(),
        ]);
        ActivityLog::record('Created job', $job);

        return $this->redirectRoute('job', $job);
    }

    /** One ZIP for each ticked list. */
    public function zips(Shortlister $shortlister)
    {
        $this->authorize('download cvs');
        $jobs = JobOpening::whereIn('id', array_slice(array_filter($this->selected, 'is_numeric'), 0, 20))->get();
        $made = $jobs->map(fn ($job) => $shortlister->zip(auth()->user(), $job))->filter();
        $this->selected = [];
        $this->dispatch('zip-requested');
        $n = $made->count();
        $this->dispatch('toast', text: $n ? "$n ".($n === 1 ? 'ZIP is' : 'ZIPs are').' below, under Your ZIP files.' : 'These lists have no CVs yet.', type: $n ? 'success' : 'warning');
    }

    public function render()
    {
        return view('livewire.jobs', [
            'jobs' => JobOpening::with('creator')->withCount(['applications', 'applications as selected_count' => fn ($q) => $q->where('stage', 'selected')])->orderByDesc('status')->latest('id')->paginate(20),
        ])->title('Jobs and shortlists');
    }
}
