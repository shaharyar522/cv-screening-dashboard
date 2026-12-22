<?php

namespace App\Livewire;

use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\JobApplication;
use App\Models\Search;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Dashboard extends Component
{
    public function render()
    {
        $this->authorize('view cvs');

        return view('livewire.dashboard', [
            'stats' => [
                ['Total CVs', CvFile::count(), route('candidates')],
                ['New this week', CvFile::where('created_at', '>=', now()->subWeek())->count(), route('candidates')],
                ['Needs review', CvFile::whereIn('status', ['needs_review', 'failed'])->count(), route('review')],
                ['Shortlisted', JobApplication::whereIn('stage', ['shortlisted', 'interview', 'selected'])->distinct()->count('candidate_id'), route('jobs')],
            ],
            'byFunction' => DB::table('experience_job_function as l')->join('experiences as e', 'e.id', '=', 'l.experience_id')->join('job_functions as f', 'f.id', '=', 'l.job_function_id')
                ->groupBy('f.id', 'f.name', 'f.slug')->orderByDesc('n')->orderBy('f.id')->get(['f.name', 'f.slug', DB::raw('count(distinct e.candidate_id) as n')]),
            'candidateCount' => Candidate::count(),
            'imports' => ImportBatch::where('status', '!=', 'draft')->with('user')->latest()->limit(5)->get(),
            'searches' => Search::where('user_id', auth()->id())->whereNull('name')->latest()->limit(6)->get(),
        ])->title('Dashboard');
    }
}
