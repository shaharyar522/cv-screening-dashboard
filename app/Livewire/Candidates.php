<?php

namespace App\Livewire;

use App\Models\Candidate;
use App\Models\Category;
use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\JobFunction;
use App\Services\CandidateDeleter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Candidates extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $name = '';

    #[Url(except: '')]
    public string $function = '';

    #[Url(except: '')]
    public string $years = '';

    #[Url(except: '')]
    public string $city = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '-created_at')]
    public string $sort = '-created_at';

    /** @var list<string> candidate ids */
    public array $selected = [];

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'selected')) {
            return;
        }
        $this->selected = [];
        $this->resetPage();
    }

    public function sortBy(string $column): void
    {
        $this->sort = $this->sort === $column ? "-$column" : $column;
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset();
        $this->resetPage();
    }

    public function selectAll(): void
    {
        $this->authorize('delete candidates');
        $this->selected = $this->matching()->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    public function deleteSelected(CandidateDeleter $deleter): void
    {
        $this->authorize('delete candidates');
        set_time_limit(600);
        $n = $deleter->many(array_map('intval', array_filter($this->selected, 'is_numeric')));
        $this->selected = [];
        $this->resetPage();
        $this->dispatch('toast', text: "$n ".Str::plural('person', $n).' deleted, with their CV files.');
    }

    public function deleteEverything(string $word, CandidateDeleter $deleter): void
    {
        $this->authorize('delete candidates');
        if (strtoupper(trim($word)) !== 'DELETE') {
            $this->dispatch('toast', text: 'Nothing was deleted. Type DELETE to confirm.', type: 'warning');

            return;
        }
        if (ImportBatch::where('status', 'importing')->where('updated_at', '>', now()->subMinutes(10))->exists()) {
            $this->dispatch('toast', text: 'Files are being unpacked right now. Try again when the import has started reading.', type: 'warning');

            return;
        }
        set_time_limit(600);
        $n = $deleter->everything();
        $this->selected = [];
        $this->resetPage();
        $this->dispatch('toast', text: "All CVs were deleted ($n ".Str::plural('person', $n).').');
    }

    private function matching(): Builder
    {
        $like = fn (string $v) => '%'.addcslashes(trim($v), '%_\\').'%';

        return Candidate::query()
            ->when(trim($this->name) !== '', fn ($q) => $q->where(fn ($q) => $q->where('full_name', 'like', $like($this->name))->orWhere('current_title', 'like', $like($this->name))->orWhere('email', 'like', $like($this->name))))
            ->when($this->function !== '', fn ($q) => $q->whereHas('experiences.functions', fn ($q) => $q->where('slug', $this->function)))
            ->when(is_numeric($this->years), fn ($q) => $q->where('total_experience_months', '>=', (int) ($this->years * 12)))
            ->when($this->city !== '', fn ($q) => $q->where('city', $this->city))
            ->when($this->category !== '', fn ($q) => $q->where('category_id', (int) $this->category))
            ->when($this->status !== '', fn ($q) => $q->whereHas('cvFiles', fn ($q) => $q->where('status', $this->status)));
    }

    public function render()
    {
        $this->authorize('viewAny', Candidate::class);
        $column = ltrim($this->sort, '-');
        $column = in_array($column, ['full_name', 'current_title', 'city', 'total_experience_months', 'created_at'], true) ? $column : 'created_at';

        return view('livewire.candidates', [
            'candidates' => $this->matching()->with(['category', 'latestCv' => fn ($q) => $q->select('cv_files.id', 'cv_files.candidate_id', 'uuid', 'status')])
                ->orderBy($column, str_starts_with($this->sort, '-') ? 'desc' : 'asc')->orderByDesc('id')->paginate(25),
            'functions' => JobFunction::orderBy('id')->pluck('name', 'slug'),
            'fileCount' => CvFile::count(),
            'cities' => Candidate::whereNotNull('city')->distinct()->orderBy('city')->limit(500)->pluck('city'),
            'categories' => Category::orderBy('name')->pluck('name', 'id'),
        ])->title('Candidates');
    }
}
