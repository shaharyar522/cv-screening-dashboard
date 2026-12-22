<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CvFile extends Model
{
    use HasFactory;

    public const FINISHED = ['ready', 'needs_review', 'failed'];

    public const STATUS_LABELS = [
        'queued' => 'Waiting', 'extracting_text' => 'Reading text', 'ocr' => 'Reading scan', 'analysing' => 'Analysing',
        'ready' => 'Ready', 'needs_review' => 'Needs review', 'failed' => 'Failed',
    ];

    protected $guarded = [];

    protected $hidden = ['extracted_text'];

    protected $casts = ['analysed_at' => 'datetime'];

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function candidate(): BelongsTo
    {
        return $this->belongsTo(Candidate::class);
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    public function absolutePath(): string
    {
        return Storage::disk('local')->path($this->path);
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function moveTo(string $status, ?string $error = null): void
    {
        $this->update(['status' => $status, 'error_message' => $error]);
        if (in_array($status, self::FINISHED, true)) {
            $this->batch?->refreshCounts();
        }
    }

    /** Remove the stored file and any page images made from it. */
    public function deleteStoredFiles(): void
    {
        Storage::disk('local')->delete($this->path);
        Storage::disk('local')->deleteDirectory("pages/{$this->uuid}");
    }
}
