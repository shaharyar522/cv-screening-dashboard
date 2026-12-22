<?php

namespace App\Services;

use App\Exports\CandidatesExport;
use App\Jobs\BuildDownloadZip;
use App\Models\CvFile;
use App\Models\DownloadExport;
use App\Models\JobOpening;
use App\Models\User;
use App\Support\DownloadName;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel;
use RuntimeException;
use ZipArchive;

class BulkDownloadService
{
    public function __construct(private Excel $excel) {}

    /** @param list<array> $results rows from CandidateMatcher */
    public function request(User $user, array $results, ?string $name = null, ?JobOpening $job = null): DownloadExport
    {
        $rows = collect($results)->filter(fn ($r) => $r['cv_file_id'])
            ->map(fn ($r) => ['cv' => $r['cv_file_id'], 'score' => $r['score'], 'months' => $r['months'], 'matched' => $r['matched'], 'missing' => [...$r['missing'], ...$r['unknown']]])->values()->all();
        $export = DownloadExport::create(['user_id' => $user->id, 'payload' => $rows, 'file_count' => count($rows), 'name' => $name, 'job_opening_id' => $job?->id]);

        count($rows) <= config('cv.zip_sync_limit') ? BuildDownloadZip::dispatchSync($export->id, false) : BuildDownloadZip::dispatch($export->id, true);

        return $export->refresh();
    }

    public function build(DownloadExport $export): void
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');
        $path = "exports/{$export->id}.zip";
        $disk->delete($path); // left over from an attempt that stopped half way

        $zip = new ZipArchive;
        if ($zip->open($disk->path($path), ZipArchive::CREATE) !== true) {
            throw new RuntimeException('Could not create the ZIP file.');
        }
        $files = CvFile::with('candidate')->whereIn('id', array_column($export->payload, 'cv'))->get()->keyBy('id');
        $used = ['summary.xlsx' => true];
        $rows = [];
        $added = 0;
        foreach ($export->payload as $row) {
            $cv = $files->get($row['cv']);
            if (! $cv || ! $disk->exists($cv->path)) {
                continue; // deleted since it was selected
            }
            $name = DownloadName::unique(DownloadName::for($cv), $used);
            $zip->addFile($disk->path($cv->path), $name);
            $zip->setCompressionName($name, ZipArchive::CM_STORE); // CVs are already compressed
            $rows[] = self::summaryRow($cv, $row);
            $added++;
        }
        $zip->addFromString('summary.xlsx', $this->excel->raw(new CandidatesExport($rows), Excel::XLSX));
        if (! $zip->close()) {
            throw new RuntimeException('Could not save the ZIP file.');
        }

        $export->update(['status' => 'ready', 'path' => $path, 'file_count' => $added, 'expires_at' => now()->addHours(config('cv.zip_expiry_hours'))]);
    }

    /** @return list<mixed> in the order of CandidatesExport::headings() */
    public static function summaryRow(CvFile $cv, array $row): array
    {
        $c = $cv->candidate;

        return [
            $c?->full_name ?: $cv->original_name, $c?->phone, $c?->email, $c?->current_title,
            $row['months'] === null ? 'Unknown' : round($row['months'] / 12, 1),
            $row['score'] ?? 'Not scored', implode('; ', $row['matched']), implode('; ', $row['missing']),
        ];
    }
}
