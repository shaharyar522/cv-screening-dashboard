<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\DuplicateFlag;
use App\Services\CandidateDeleter;
use App\Services\CandidateWriter;
use App\Services\CvImportService;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class NeedsReview extends Component
{
    use WithPagination;

    #[Url(except: 'cvs')]
    public string $tab = 'cvs';

    public function boot(): void
    {
        $this->authorize('view cvs');
    }

    public function show(string $tab): void
    {
        $this->tab = $tab === 'duplicates' ? 'duplicates' : 'cvs';
        $this->resetPage();
    }

    public function retry(int $id, CvImportService $imports): void
    {
        $cv = CvFile::whereIn('status', ['failed', 'needs_review'])->findOrFail($id);
        $this->authorize('update', $cv);
        $imports->retry($cv, freshText: true);
        $this->dispatch('toast', text: 'The CV is being read again.', type: 'info');
    }

    /** For CVs the system cannot read: HR types the details while looking at the CV. */
    public function enterManually(int $id)
    {
        $this->authorize('create', Candidate::class);
        $cv = CvFile::whereNull('candidate_id')->findOrFail($id);
        $candidate = Candidate::create(['category_id' => $cv->category_id]);
        $cv->update(['candidate_id' => $candidate->id]);
        ActivityLog::record('Entered details by hand', $candidate);

        return $this->redirectRoute('candidate', $candidate);
    }

    public function markReviewed(int $id): void
    {
        $cv = CvFile::where('status', 'needs_review')->whereNotNull('candidate_id')->findOrFail($id);
        $this->authorize('update', $cv);
        $cv->moveTo('ready');
    }

    public function deleteCv(int $id, CandidateDeleter $deleter): void
    {
        $cv = CvFile::whereNull('candidate_id')->findOrFail($id);
        $this->authorize('delete', $cv);
        $deleter->file($cv);
    }

    public function keepBoth(int $id): void
    {
        $this->authorize('edit candidates');
        DuplicateFlag::findOrFail($id)->update(['status' => 'kept']);
    }

    public function merge(int $id, int $keepId, CandidateWriter $writer): void
    {
        $this->authorize('edit candidates');
        $flag = DuplicateFlag::with('candidate', 'other')->where('status', 'open')->findOrFail($id);
        abort_unless(in_array($keepId, [$flag->candidate_id, $flag->other_candidate_id], true), 422);
        [$keep, $remove] = $flag->candidate_id === $keepId ? [$flag->candidate, $flag->other] : [$flag->other, $flag->candidate];
        $writer->merge(Candidate::with('experiences', 'educations', 'certifications')->findOrFail($keep->id), Candidate::with('experiences', 'educations', 'certifications', 'skills')->findOrFail($remove->id));
        ActivityLog::record('Merged duplicate', $keep);
        $this->dispatch('toast', text: 'The two records are now one. Both CV files were kept.');
    }

    public function render()
    {
        $cvs = CvFile::whereIn('status', ['needs_review', 'failed']);
        $duplicates = DuplicateFlag::where('status', 'open');

        return view('livewire.needs-review', [
            'cvCount' => $cvs->count(),
            'duplicateCount' => $duplicates->count(),
            'cvs' => $this->tab === 'cvs' ? $cvs->with('candidate:id,full_name')->select('id', 'uuid', 'candidate_id', 'original_name', 'status', 'error_message', 'created_at')->latest('id')->paginate(20) : null,
            'duplicates' => $this->tab === 'duplicates' ? $duplicates->with('candidate.latestCv', 'other.latestCv')->latest('id')->paginate(10) : null,
        ])->title('Needs review');
    }
}
