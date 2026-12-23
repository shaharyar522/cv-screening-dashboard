<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\Candidate;
use App\Models\Category;
use App\Models\JobApplication;
use App\Models\JobFunction;
use App\Models\JobOpening;
use App\Services\CandidateDeleter;
use App\Services\CandidateWriter;
use App\Services\CvImportService;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CandidateProfile extends Component
{
    private const FIELDS = ['full_name', 'email', 'phone', 'city', 'current_title', 'summary'];

    #[Locked]
    public int $candidateId;

    public bool $editing = false;

    public array $form = [];

    public string $note = '';

    public string $jobId = '';

    public ?int $cvId = null;

    public function mount(Candidate $candidate): void
    {
        $this->authorize('view', $candidate);
        $this->candidateId = $candidate->id;
        ActivityLog::record('Viewed candidate', $candidate);
    }

    private function candidate(): Candidate
    {
        return Candidate::findOrFail($this->candidateId);
    }

    public function edit(): void
    {
        $c = $this->candidate()->load('experiences.functions', 'skills', 'educations', 'certifications');
        $this->authorize('update', $c);
        $this->form = [
            ...$c->only([...self::FIELDS, 'category_id']),
            'skills' => $c->skills->pluck('name')->join(', '),
            'certifications' => $c->certifications->pluck('name')->join("\n"),
            'educations' => $c->educations->map->only('degree', 'institute', 'year')->all(),
            'experiences' => $c->experiences->map(fn ($e) => [
                'job_title' => $e->job_title, 'company' => $e->company, 'start_date' => $e->start_date?->format('Y-m'), 'end_date' => $e->end_date?->format('Y-m'), 'is_current' => $e->is_current,
                'functions' => $e->functions->pluck('slug')->all(), 'responsibilities' => implode("\n", $e->responsibilities ?? []), 'evidence' => $e->evidence,
            ])->all(),
        ];
        $this->resetValidation();
        $this->editing = true;
    }

    public function addExperience(): void
    {
        $this->form['experiences'][] = ['job_title' => '', 'company' => '', 'start_date' => '', 'end_date' => '', 'is_current' => false, 'functions' => [], 'responsibilities' => '', 'evidence' => null];
    }

    public function addEducation(): void
    {
        $this->form['educations'][] = ['degree' => '', 'institute' => '', 'year' => ''];
    }

    public function removeRow(string $list, int $index): void
    {
        if (in_array($list, ['experiences', 'educations'], true)) {
            unset($this->form[$list][$index]);
            $this->form[$list] = array_values($this->form[$list]);
        }
    }

    public function save(CandidateWriter $writer): void
    {
        $candidate = $this->candidate();
        $this->authorize('update', $candidate);
        $month = ['nullable', 'regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/'];
        $this->validate([
            'form.full_name' => 'nullable|string|max:250', 'form.email' => 'nullable|email|max:250', 'form.phone' => 'nullable|string|max:60', 'form.city' => 'nullable|string|max:120',
            'form.current_title' => 'nullable|string|max:250', 'form.summary' => 'nullable|string|max:2000', 'form.category_id' => 'nullable|exists:categories,id',
            'form.skills' => 'nullable|string|max:5000', 'form.certifications' => 'nullable|string|max:3000',
            'form.experiences' => 'array|max:50', 'form.experiences.*.job_title' => 'required|string|max:250', 'form.experiences.*.company' => 'nullable|string|max:250',
            'form.experiences.*.start_date' => $month, 'form.experiences.*.end_date' => $month, 'form.experiences.*.functions' => 'array', 'form.experiences.*.functions.*' => 'exists:job_functions,slug',
            'form.experiences.*.responsibilities' => 'nullable|string|max:5000',
            'form.educations' => 'array|max:20', 'form.educations.*.degree' => 'required|string|max:250', 'form.educations.*.institute' => 'nullable|string|max:250', 'form.educations.*.year' => 'nullable|string|max:20',
        ], [
            'form.experiences.*.job_title.required' => 'Enter a job title.', 'form.educations.*.degree.required' => 'Enter a degree.',
            'form.experiences.*.start_date.regex' => 'Choose a month and year.', 'form.experiences.*.end_date.regex' => 'Choose a month and year.', 'form.email.email' => 'Enter a valid email address.',
        ]);

        $before = $this->form;
        $this->edit(); // the saved values, in the same shape
        $saved = $this->form;
        $this->form = $before;

        // Only what HR really changed is protected from being replaced by a later re-analysis.
        $changed = array_values(array_filter(array_keys($saved), fn ($key) => $saved[$key] != $before[$key] && ! (blank($saved[$key]) && blank($before[$key]))));
        foreach (self::FIELDS as $field) {
            $candidate->$field = filled($before[$field]) ? trim($before[$field]) : null;
        }
        $candidate->category_id = $before['category_id'] ?: null;
        $candidate->markEdited(array_values(array_diff($changed, ['category_id'])));
        $candidate->save();

        $lines = fn (?string $text, string $pattern) => array_values(array_filter(array_map('trim', preg_split($pattern, (string) $text)), fn ($v) => $v !== ''));
        if (in_array('experiences', $changed, true)) {
            $quotes = $candidate->experiences()->pluck('evidence')->filter()->all();
            $writer->replaceExperiences($candidate, array_map(fn ($e) => [
                ...$e, 'responsibilities' => $lines($e['responsibilities'], '/\n/'),
                'evidence' => in_array($e['evidence'] ?? null, $quotes, true) ? $e['evidence'] : null, // quotes come only from the CV
            ], $before['experiences']), 'manual');
        }
        in_array('skills', $changed, true) && $writer->replaceSkills($candidate, $lines($before['skills'], '/[,\n]/'));
        in_array('educations', $changed, true) && $writer->replaceEducation($candidate, $before['educations']);
        in_array('certifications', $changed, true) && $writer->replaceCertifications($candidate, $lines($before['certifications'], '/\n/'));
        $writer->refreshDerived($candidate);

        ActivityLog::record('Edited candidate', $candidate, $changed ? implode(', ', $changed) : null);
        $this->editing = false;
        $this->dispatch('toast', text: 'Changes saved.');
    }

    public function markReviewed(): void
    {
        $candidate = $this->candidate();
        $this->authorize('update', $candidate);
        $candidate->cvFiles()->where('status', 'needs_review')->get()->each(fn ($cv) => $cv->moveTo('ready'));
        ActivityLog::record('Marked as reviewed', $candidate);
    }

    public function reanalyse(CvImportService $imports): void
    {
        $candidate = $this->candidate();
        $this->authorize('update', $candidate);
        if ($cv = $candidate->latestCv()->whereIn('status', ['ready', 'needs_review', 'failed'])->first()) {
            $imports->retry($cv, freshText: true);
            ActivityLog::record('Read CV again', $candidate);
            $this->dispatch('toast', text: 'The CV is being read again. Your own corrections are kept.', type: 'info');
        }
    }

    public function addNote(): void
    {
        $candidate = $this->candidate();
        $this->authorize('shortlist', $candidate);
        $this->validate(['note' => 'required|string|max:3000'], ['note.required' => 'Write a note first.']);
        $candidate->notes()->create(['user_id' => auth()->id(), 'body' => $this->note]);
        $this->note = '';
    }

    public function deleteNote(int $id): void
    {
        $this->authorize('shortlist', $this->candidate());
        $this->candidate()->notes()->when(! auth()->user()->hasRole('Admin'), fn ($q) => $q->where('user_id', auth()->id()))->findOrFail($id)->delete();
    }

    public function addToJob(): void
    {
        $candidate = $this->candidate();
        $this->authorize('shortlist', $candidate);
        $job = JobOpening::where('status', 'open')->findOrFail((int) $this->jobId);
        JobApplication::firstOrCreate(['job_opening_id' => $job->id, 'candidate_id' => $candidate->id], ['stage' => 'shortlisted']);
        ActivityLog::record('Shortlisted', $candidate, $job->title);
        $this->jobId = '';
    }

    public function setStage(int $applicationId, string $stage): void
    {
        $candidate = $this->candidate();
        $this->authorize('shortlist', $candidate);
        abort_unless(isset(JobApplication::STAGES[$stage]), 422);
        $candidate->applications()->findOrFail($applicationId)->update(['stage' => $stage]);
        ActivityLog::record('Changed stage', $candidate, JobApplication::STAGES[$stage]);
    }

    public function delete(CandidateDeleter $deleter)
    {
        $candidate = $this->candidate();
        $this->authorize('delete', $candidate);
        $deleter->candidate($candidate);
        session()->flash('status', 'The candidate and their files were deleted.');

        return $this->redirectRoute('candidates');
    }

    public function render()
    {
        $candidate = $this->candidate()->load('experiences.functions', 'skills', 'educations', 'certifications', 'category', 'notes.user', 'applications.jobOpening', 'cvFiles');
        $this->authorize('view', $candidate);
        $files = $candidate->cvFiles->sortByDesc('id')->values();

        return view('livewire.candidate-profile', [
            'candidate' => $candidate,
            'files' => $files,
            'cv' => $files->firstWhere('id', $this->cvId) ?? $files->first(),
            'functions' => JobFunction::orderBy('id')->pluck('name', 'slug'),
            'categories' => Category::orderBy('name')->pluck('name', 'id'),
            'jobs' => JobOpening::where('status', 'open')->whereNotIn('id', $candidate->applications->pluck('job_opening_id'))->orderBy('title')->pluck('title', 'id'),
        ])->title($candidate->displayName());
    }
}
