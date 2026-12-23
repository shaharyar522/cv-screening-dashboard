<?php

namespace App\Livewire;

use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\Search;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Dashboard extends Component
{
    /** Open lists, busiest first, each with the number of people at every stage. */
    private function lists()
    {
        $jobs = JobOpening::where('status', 'open')->withCount('applications')->orderByDesc('applications_count')->latest('id')->limit(5)->get();
        $stages = JobApplication::whereIn('job_opening_id', $jobs->modelKeys())->toBase()->selectRaw('job_opening_id, stage, count(*) as n')->groupBy('job_opening_id', 'stage')->get()->groupBy('job_opening_id');

        return $jobs->each(fn ($job) => $job->stages = ($stages[$job->id] ?? collect())->pluck('n', 'stage'));
    }

    public function render()
    {
        $this->authorize('view cvs');

        return view('livewire.dashboard', [
            'stats' => [
                ['Total CVs', CvFile::count(), route('candidates'), 'file'],
                ['New this week', CvFile::where('created_at', '>=', now()->subWeek())->count(), route('candidates'), 'upload'],
                ['Needs review', CvFile::whereIn('status', ['needs_review', 'failed'])->count(), route('review'), 'alert'],
                ['Shortlisted', JobApplication::whereIn('stage', ['shortlisted', 'interview', 'selected'])->distinct()->count('candidate_id'), route('jobs'), 'people'],
            ],
            'byFunction' => DB::table('experience_job_function as l')->join('experiences as e', 'e.id', '=', 'l.experience_id')->join('job_functions as f', 'f.id', '=', 'l.job_function_id')
                ->groupBy('f.id', 'f.name', 'f.slug')->orderByDesc('n')->orderBy('f.id')->limit(8)->get(['f.name', 'f.slug', DB::raw('count(distinct e.candidate_id) as n')]),
            'empty' => ! CvFile::exists(),
            'lists' => $this->lists(),
            'imports' => ImportBatch::where('status', '!=', 'draft')->with('user')->latest()->limit(5)->get(),
            'searches' => Search::where('user_id', auth()->id())->whereNull('name')->latest()->limit(6)->get(),
        ])->title('Dashboard');
    }
}
