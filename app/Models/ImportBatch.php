<?php

namespace App\Models;

use App\Notifications\Notice;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class ImportBatch extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = ['report' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function stagedUploads(): HasMany
    {
        return $this->hasMany(StagedUpload::class);
    }

    public function cvFiles(): HasMany
    {
        return $this->hasMany(CvFile::class);
    }

    /**
     * Recount from the real rows, so retries can never make the numbers drift.
     * It waits for the current transaction to be saved, and locks the import, so that two
     * workers finishing the last two CVs together cannot both miss the other one.
     */
    public function refreshCounts(): void
    {
        DB::afterCommit(function () {
            $finished = DB::transaction(fn () => $this->recount(), attempts: 5);
            if ($this->exists) {
                $this->refresh();
            }
            if ($finished) {
                $this->announce();
            }
        });
    }

    /** Tells the person who uploaded, once for each import. A retry later does not announce it again. */
    private function announce(): void
    {
        if (! $this->user || $this->user->notifications()->where('data->import_id', $this->id)->exists()) {
            return;
        }
        $review = $this->cvFiles()->where('status', 'needs_review')->count();
        $ready = $this->cvFiles()->where('status', 'ready')->count();
        $parts = array_filter(["$ready ready to search", $review ? "$review to check" : null, $this->failed ? "$this->failed failed" : null, $this->duplicates ? "$this->duplicates already in the system" : null]);
        [$type, $title] = match (true) {
            $ready === 0 && $this->failed > 0 => ['error', 'Import failed'],
            $review + $this->failed > 0 => ['warning', 'Import finished, please check'],
            default => ['success', 'Import finished'],
        };
        $this->user->notify(new Notice($type, $title, implode(', ', $parts).'.', ['import_id' => $this->id]));
    }

    /** Returns true when this call is the one that finished the import. */
    private function recount(): bool
    {
        $batch = static::query()->whereKey($this->getKey())->lockForUpdate()->first();
        if (! $batch) {
            return false;
        }
        $before = $batch->status;
        $byStatus = $batch->cvFiles()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $duplicates = count($batch->report['duplicates'] ?? []);
        $rejected = count($batch->report['rejected'] ?? []);
        $done = (int) collect(CvFile::FINISHED)->sum(fn ($s) => $byStatus[$s] ?? 0);

        $batch->forceFill([
            'total' => $byStatus->sum() + $duplicates + $rejected,
            'processed' => $done + $duplicates + $rejected,
            'failed' => ($byStatus['failed'] ?? 0) + $rejected,
            'duplicates' => $duplicates,
        ]);
        // Only leave or enter "finished" from the processing side; never while files are still being unpacked.
        if (in_array($batch->status, ['processing', 'finished'], true)) {
            $batch->status = $byStatus->sum() > $done ? 'processing' : 'finished';
        }
        $batch->save();

        return $before === 'processing' && $batch->status === 'finished';
    }
}
