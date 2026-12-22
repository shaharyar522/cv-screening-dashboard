<?php

namespace App\Livewire;

use App\Models\DownloadExport;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The signed-in person's ZIPs from the last 24 hours, for one list or for all. */
class ReadyZips extends Component
{
    #[Locked]
    public ?int $jobId = null;

    public function boot(): void
    {
        $this->authorize('download cvs');
    }

    #[On('zip-requested')]
    public function changed(): void {}

    public function delete(string $id): void
    {
        $export = DownloadExport::where('user_id', auth()->id())->findOrFail($id);
        $export->path && Storage::disk('local')->delete($export->path);
        $export->delete();
    }

    public function render()
    {
        return view('livewire.ready-zips', [
            'exports' => DownloadExport::where('user_id', auth()->id())->when($this->jobId, fn ($q) => $q->where('job_opening_id', $this->jobId))
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->latest()->limit(20)->get(['id', 'name', 'status', 'file_count', 'created_at']),
        ]);
    }
}
