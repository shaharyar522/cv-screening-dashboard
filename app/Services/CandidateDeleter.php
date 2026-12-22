<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\DownloadExport;
use App\Models\ImportBatch;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Removes a person completely: details, notes, stored files, page images and any ZIP that contains the CV. */
class CandidateDeleter
{
    private const FILE_COLUMNS = ['id', 'uuid', 'path', 'candidate_id', 'import_batch_id'];

    public function candidate(Candidate $candidate, string $reason = 'Deleted candidate'): void
    {
        $files = $candidate->cvFiles()->get();
        DB::transaction(function () use ($candidate, $files, $reason) {
            ActivityLog::record($reason, $candidate);
            $candidate->delete();
            $this->forgetInReports($files);
        });
        $this->removeFiles($files);
    }

    /**
     * Remove many people at once.
     *
     * @param  list<int>  $ids
     */
    public function many(array $ids, string $reason = 'Deleted candidates'): int
    {
        $deleted = 0;
        foreach (array_chunk($ids, 500) as $part) {
            $files = CvFile::whereIn('candidate_id', $part)->get(self::FILE_COLUMNS);
            $deleted += DB::transaction(function () use ($part, $files) {
                $n = Candidate::whereIn('id', $part)->delete();
                $this->forgetInReports($files);

                return $n;
            });
            $this->removeFiles($files);
        }
        ActivityLog::record($reason, null, "$deleted people");

        return $deleted;
    }

    /** Remove an import: everyone who came only from it, and its files. People who also came from elsewhere stay. */
    public function import(ImportBatch $batch): int
    {
        $ids = $batch->cvFiles()->whereNotNull('candidate_id')->distinct()->pluck('candidate_id');
        $elsewhere = CvFile::whereIn('candidate_id', $ids)->where(fn ($q) => $q->where('import_batch_id', '!=', $batch->id)->orWhereNull('import_batch_id'))->pluck('candidate_id');
        $people = $this->many($ids->diff($elsewhere)->values()->all(), 'Deleted import');
        $batch->cvFiles()->get(self::FILE_COLUMNS)->each(fn ($file) => $this->file($file));
        foreach ($batch->stagedUploads as $upload) {
            Storage::disk('local')->delete($upload->path);
        }
        $batch->delete();

        return $people;
    }

    /** Remove every CV, person, import and prepared ZIP. Users, settings, jobs and saved searches stay. */
    public function everything(): int
    {
        $people = Candidate::count();
        DB::transaction(function () {
            DB::table('jobs')->delete(); // Waiting work is about CVs that no longer exist.
            CvFile::query()->delete();
            Candidate::query()->delete();
            ImportBatch::query()->delete();
            DownloadExport::query()->delete();
            DB::table('notifications')->delete();
        });
        foreach (['cvs', 'pages', 'exports', 'staged'] as $folder) {
            Storage::disk('local')->deleteDirectory($folder);
        }
        ActivityLog::record('Deleted all CVs', null, "$people people");

        return $people;
    }

    public function file(CvFile $file, string $reason = 'Deleted CV'): void
    {
        DB::transaction(function () use ($file, $reason) {
            ActivityLog::record($reason, $file);
            $file->delete();
            $this->forgetInReports(collect([$file]));
        });
        $this->removeFiles(collect([$file]));
    }

    /** Import reports list duplicate file names, which can contain a person's name. */
    private function forgetInReports(Collection $files): void
    {
        $ids = $files->pluck('id');
        foreach (ImportBatch::whereNotNull('report')->lazyById() as $batch) {
            $report = $batch->report;
            $kept = array_map(fn ($d) => $ids->contains($d['cv_file_id'] ?? null) ? ['name' => '(deleted)', 'cv_file_id' => null] : $d, $report['duplicates'] ?? []);
            if ($kept !== ($report['duplicates'] ?? [])) {
                $batch->update(['report' => [...$report, 'duplicates' => $kept]]);
            }
        }
        ImportBatch::whereIn('id', $files->pluck('import_batch_id')->filter())->get()->each->refreshCounts();
    }

    private function removeFiles(Collection $files): void
    {
        $files->each->deleteStoredFiles();
        $ids = $files->pluck('id');
        foreach (DownloadExport::all() as $export) {
            if ($ids->intersect(array_column($export->payload, 'cv'))->isNotEmpty()) {
                $export->path && Storage::disk('local')->delete($export->path);
                $export->delete();
            }
        }
    }
}
