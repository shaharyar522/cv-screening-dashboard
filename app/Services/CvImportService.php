<?php

namespace App\Services;

use App\Exceptions\CvProblem;
use App\Jobs\AnalyseCv;
use App\Jobs\ExtractCvText;
use App\Jobs\ProcessImportBatch;
use App\Models\Category;
use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\Setting;
use App\Models\StagedUpload;
use App\Models\User;
use App\Support\FileType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** One import path for separate files and ZIPs. */
class CvImportService
{
    public function __construct(private ZipExtractor $zips) {}

    public function draftFor(User $user): ImportBatch
    {
        return ImportBatch::firstOrCreate(['user_id' => $user->id, 'status' => 'draft'], ['name' => 'Import']);
    }

    /** Accept one completed upload. A ZIP or a CV is recognised by its content, whichever box it was dropped in. */
    public function stage(ImportBatch $batch, string $tempPath, string $originalName): StagedUpload
    {
        $originalName = mb_substr(basename(str_replace('\\', '/', $originalName)), 0, 250);
        $size = filesize($tempPath);
        $isZip = FileType::isZip($tempPath);
        $folders = null;

        if ($isZip) {
            if ($size > Setting::limit('max_zip_mb') * 1048576) {
                throw new CvProblem('The ZIP is larger than the limit of '.Setting::limit('max_zip_mb').' MB.');
            }
            foreach ($this->zips->folders($tempPath) as $folder => $count) {
                $folders[] = ['folder' => (string) $folder, 'count' => $count, 'category_id' => $this->suggestCategory((string) $folder)];
            }
            if (! $folders) {
                throw new CvProblem('No CVs were found in this ZIP.');
            }
        } else {
            $this->assertCv($tempPath, $originalName);
            if ($batch->stagedUploads()->where('kind', 'cv')->count() >= Setting::limit('max_files')) {
                throw new CvProblem('You can add up to '.Setting::limit('max_files').' separate files at a time. Start this import, then add more.');
            }
        }

        $path = 'staged/'.Str::uuid();
        Storage::disk('local')->makeDirectory('staged');
        File::move($tempPath, Storage::disk('local')->path($path));

        return $batch->stagedUploads()->create(['original_name' => $originalName, 'path' => $path, 'size' => $size, 'kind' => $isZip ? 'zip' : 'cv', 'folders' => $folders]);
    }

    /** An existing category with the folder's name, or null. New folder names become categories when the import starts. */
    private function suggestCategory(string $folder): ?int
    {
        return Category::where('name', $folder === '' ? 'Uncategorised' : $folder)->value('id');
    }

    public function start(ImportBatch $batch): void
    {
        // The status check in the update makes a double click harmless.
        $started = ImportBatch::whereKey($batch->id)->where('status', 'draft')->update([
            'status' => 'importing', 'name' => 'Import '.now()->format('j M Y, g:i a'), 'created_at' => now(),
        ]);
        if ($started) {
            ProcessImportBatch::dispatch($batch->id);
        }
    }

    /** Unpack everything staged in a batch. Safe to run again after a crash. */
    public function process(ImportBatch $batch): void
    {
        $report = ['duplicates' => [], 'rejected' => []];
        foreach ($batch->stagedUploads()->orderBy('created_at')->orderBy('id')->get() as $upload) {
            $source = Storage::disk('local')->path($upload->path);
            if ($upload->kind === 'cv') {
                $this->importFile($batch, $source, $upload->original_name, $upload->category_id, $upload->id, $report);

                continue;
            }

            $categories = $this->folderCategories($upload);
            $tempDir = storage_path('app/private/tmp/'.Str::uuid());
            File::ensureDirectoryExists($tempDir);
            try {
                foreach ($this->zips->extract($source, $tempDir) as [$name, $folder, $temp, $problem]) {
                    if ($problem !== null) {
                        $report['rejected'][] = ['name' => $name, 'reason' => $problem];
                    } else {
                        $this->importFile($batch, $temp, $name, $categories[$folder] ?? null, $upload->id.'|'.$name, $report);
                    }
                }
            } catch (CvProblem $e) {
                $report['rejected'][] = ['name' => $upload->original_name, 'reason' => $e->getMessage()];
            } finally {
                File::deleteDirectory($tempDir);
            }
        }

        $batch->update(['report' => $report, 'status' => 'processing']);
        foreach ($batch->stagedUploads as $upload) {
            Storage::disk('local')->delete($upload->path);
            $upload->delete();
        }
        $batch->refreshCounts();

        $batch->cvFiles()->where('status', 'queued')->orderBy('id')->pluck('id')->each(fn ($id) => ExtractCvText::dispatch($id));
    }

    /** Read a CV again. With $freshText false, saved text is reused and only the analysis is repeated. */
    public function retry(CvFile $cv, bool $freshText = false): void
    {
        $reuse = filled($cv->extracted_text) && ! $freshText;
        $cv->moveTo($reuse ? 'analysing' : 'queued');
        $cv->batch?->refreshCounts();
        $reuse ? AnalyseCv::dispatch($cv->id) : ExtractCvText::dispatch($cv->id);
    }

    private function importFile(ImportBatch $batch, string $path, string $name, ?int $categoryId, string $sourceKey, array &$report): void
    {
        $display = mb_substr(basename($name), 0, 250);
        try {
            $mime = $this->assertCv($path, $display);
        } catch (CvProblem $e) {
            $report['rejected'][] = ['name' => $name, 'reason' => $e->getMessage()];

            return;
        }

        $sha = hash_file('sha256', $path);
        $sourceKey = hash('sha256', $sourceKey);
        if ($existing = CvFile::where('sha256', $sha)->first()) {
            $this->noteDuplicate($report, $batch, $existing, $name, $sourceKey);

            return;
        }

        $uuid = (string) Str::uuid();
        $stored = 'cvs/'.substr($uuid, 0, 2)."/$uuid";
        Storage::disk('local')->makeDirectory(dirname($stored));
        File::copy($path, Storage::disk('local')->path($stored));
        try {
            $batch->cvFiles()->create([
                'category_id' => $categoryId, 'uuid' => $uuid, 'source_key' => $sourceKey, 'original_name' => $display,
                'path' => $stored, 'mime' => $mime, 'size' => filesize($path), 'sha256' => $sha,
            ]);
        } catch (UniqueConstraintViolationException) { // Another import saved the same file a moment ago.
            Storage::disk('local')->delete($stored);
            $this->noteDuplicate($report, $batch, CvFile::where('sha256', $sha)->firstOrFail(), $name, $sourceKey);
        }
    }

    private function noteDuplicate(array &$report, ImportBatch $batch, CvFile $existing, string $name, string $sourceKey): void
    {
        // The same source file in the same batch means this job is being retried, not that the CV was uploaded twice.
        if ($existing->import_batch_id !== $batch->id || $existing->source_key !== $sourceKey) {
            $report['duplicates'][] = ['name' => $name, 'cv_file_id' => $existing->id];
        }
    }

    /** @return array<string,?int> */
    private function folderCategories(StagedUpload $upload): array
    {
        $map = [];
        foreach ($upload->folders ?? [] as $row) {
            $id = $row['category_id'] ?? null;
            if (! $id) {
                $name = $row['folder'] === '' ? 'Uncategorised' : $row['folder'];
                $id = Category::where('name', $name)->value('id') ?? Category::create(['name' => $name, 'slug' => $this->freeSlug($name)])->id;
            }
            $map[$row['folder']] = (int) $id;
        }

        return $map;
    }

    private function freeSlug(string $name): string
    {
        $slug = $base = Str::slug(str_replace('&', 'and', $name)) ?: 'category';
        for ($i = 2; Category::where('slug', $slug)->exists(); $i++) {
            $slug = "$base-$i";
        }

        return $slug;
    }

    private function assertCv(string $path, string $name): string
    {
        if (! in_array(FileType::extension($name), FileType::CV_EXTENSIONS, true)) {
            throw new CvProblem('It is not a CV file type (PDF, DOC, DOCX, JPG or PNG).');
        }
        if (filesize($path) > Setting::limit('max_cv_mb') * 1048576) {
            throw new CvProblem('It is larger than the limit of '.Setting::limit('max_cv_mb').' MB for one CV.');
        }

        return FileType::cvMime($path, $name) ?? throw new CvProblem('It is damaged, or its content does not match its file type.');
    }
}
