<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\ImportBatch;
use App\Models\JobOpening;
use App\Services\CandidateDeleter;
use App\Services\CvImportService;
use App\Services\QueryParser;
use App\Services\Shortlister;
use App\Support\Criteria;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class ImportReport extends Component
{
    use WithPagination;

    #[Locked]
    public int $batchId;

    public string $need = '';

    public string $jobId = '';

    public function mount(ImportBatch $batch)
    {
        $this->batchId = $batch->id;
        if ($batch->status === 'draft') {
            return $this->redirectRoute('upload');
        }
    }

    public function boot(): void
    {
        $this->authorize('upload cvs');
    }

    public function retry(int $id, CvImportService $imports): void
    {
        $imports->retry(ImportBatch::findOrFail($this->batchId)->cvFiles()->whereIn('status', ['failed', 'needs_review'])->findOrFail($id), freshText: true);
    }

    /** Say who is needed, so this import's matches can be put on their own list. */
    public function setNeed(QueryParser $parser): void
    {
        $this->authorize('shortlist');
        $batch = ImportBatch::findOrFail($this->batchId);
        if ($this->jobId !== '') {
            $job = JobOpening::findOrFail((int) $this->jobId);
        } else {
            $this->validate(['need' => 'required|string|max:1000'], ['need.required' => 'Write who you need, or choose a job.']);
            $criteria = $parser->parse($this->need)['criteria'];
            if (Criteria::isEmpty($criteria)) {
                $this->addError('need', 'No kind of work or skill was recognised. Try naming the work, such as "accounts" or "recruitment".');

                return;
            }
            $job = JobOpening::create(['title' => Str::limit(Str::squish($this->need), 80, ''), 'requirement_text' => $this->need, 'criteria' => $criteria, 'created_by' => auth()->id()]);
            ActivityLog::record('Created job', $job);
        }
        $batch->update(['job_opening_id' => $job->id]);
    }

    public function changeNeed(): void
    {
        $this->authorize('shortlist');
        ImportBatch::findOrFail($this->batchId)->update(['job_opening_id' => null]);
        $this->reset('need', 'jobId');
    }

    public function shortlistMatches(Shortlister $shortlister)
    {
        $this->authorize('shortlist');
        $batch = ImportBatch::with('job')->findOrFail($this->batchId);
        abort_unless((bool) $batch->job, 422);
        $n = $shortlister->add($batch->job, $shortlister->matches($batch->job, $batch->cvFiles()->pluck('candidate_id')->filter())['full']);
        session()->flash('status', "$n ".Str::plural('person', $n).' added to this list.');

        return $this->redirectRoute('job', $batch->job);
    }

    public function deleteImport(CandidateDeleter $deleter)
    {
        $this->authorize('delete candidates');
        $batch = ImportBatch::findOrFail($this->batchId);
        if ($this->running($batch) && ! $this->stalled($batch)) {
            $this->dispatch('toast', text: 'Wait until this import has finished, then delete it.', type: 'warning');

            return null;
        }
        set_time_limit(600);
        $people = $deleter->import($batch);
        session()->flash('status', "The import was deleted: $people ".str('person')->plural($people).' and their CV files.');

        return $this->redirectRoute('upload');
    }

    private function running(ImportBatch $batch): bool
    {
        return in_array($batch->status, ['importing', 'processing'], true);
    }

    /** If nothing moves for a while, the queue worker is probably not running. */
    private function stalled(ImportBatch $batch): bool
    {
        return $this->running($batch) && $batch->updated_at < now()->subMinutes(2) && ! $batch->cvFiles()->where('updated_at', '>', now()->subMinutes(2))->exists();
    }

    public function render()
    {
        $batch = ImportBatch::with('user', 'job')->findOrFail($this->batchId);
        $matches = $batch->job && ! $this->running($batch) ? app(Shortlister::class)->matches($batch->job, $batch->cvFiles()->pluck('candidate_id')->filter()) : null;
        $byStatus = $batch->cvFiles()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('livewire.import-report', [
            'batch' => $batch,
            'matches' => $matches ? array_map('count', $matches) : null,
            'onList' => $batch->job ? $batch->job->applications()->whereIn('candidate_id', $batch->cvFiles()->select('candidate_id')->whereNotNull('candidate_id'))->count() : 0,
            'jobs' => $batch->job ? collect() : JobOpening::where('status', 'open')->whereNotNull('criteria')->latest('id')->limit(50)->get(['id', 'title']),
            'byStatus' => $byStatus,
            'running' => $this->running($batch),
            'stalled' => $this->stalled($batch),
            'problems' => $batch->cvFiles()->whereIn('status', ['failed', 'needs_review'])->orderBy('id')->select('id', 'uuid', 'candidate_id', 'original_name', 'status', 'error_message')->paginate(20),
        ])->title($batch->name);
    }
}
