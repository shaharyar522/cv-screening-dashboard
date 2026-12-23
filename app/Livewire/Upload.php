<?php

namespace App\Livewire;

use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\Setting;
use App\Services\CvImportService;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

class Upload extends Component
{
    public string $categoryForAll = '';

    public function boot(): void
    {
        $this->authorize('upload cvs');
    }

    private function draft(): ImportBatch
    {
        return app(CvImportService::class)->draftFor(auth()->user());
    }

    public function updatedCategoryForAll(string $value): void
    {
        $this->draft()->stagedUploads()->where('kind', 'cv')->update(['category_id' => $this->category($value)]);
    }

    public function setCategory(string $id, string $value): void
    {
        $this->draft()->stagedUploads()->findOrFail($id)->update(['category_id' => $this->category($value)]);
    }

    public function setFolderCategory(string $id, int $row, string $value): void
    {
        $upload = $this->draft()->stagedUploads()->findOrFail($id);
        $folders = $upload->folders;
        if (isset($folders[$row])) {
            $folders[$row]['category_id'] = $this->category($value);
            $upload->update(['folders' => $folders]);
        }
    }

    public function remove(string $id): void
    {
        $upload = $this->draft()->stagedUploads()->findOrFail($id);
        Storage::disk('local')->delete($upload->path);
        $upload->delete();
    }

    public function start(CvImportService $imports)
    {
        $batch = $this->draft();
        if ($batch->stagedUploads()->doesntExist()) {
            $this->dispatch('toast', text: 'Add at least one CV or ZIP first.', type: 'warning');

            return null;
        }
        // Files that finished uploading after "one category for all" was chosen still need it.
        if ($category = $this->category($this->categoryForAll)) {
            $batch->stagedUploads()->where('kind', 'cv')->whereNull('category_id')->update(['category_id' => $category]);
        }
        $imports->start($batch);

        return $this->redirectRoute('import', $batch);
    }

    private function category(string $value): ?int
    {
        return $value === '' ? null : Category::whereKey((int) $value)->value('id');
    }

    public function render()
    {
        $uploads = $this->draft()->stagedUploads()->orderBy('created_at')->orderBy('id')->get();

        return view('livewire.upload', [
            'zips' => $uploads->where('kind', 'zip'),
            'files' => $uploads->where('kind', 'cv'),
            'categories' => Category::orderBy('name')->get(),
            'limits' => Setting::read('limits'),
            'recent' => ImportBatch::where('status', '!=', 'draft')->with('user')->latest()->limit(5)->get(),
        ])->title('Upload CVs');
    }
}
