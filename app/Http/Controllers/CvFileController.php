<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\CvFile;
use App\Models\DownloadExport;
use App\Services\CvPreview;
use App\Support\DownloadName;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvFileController extends Controller
{
    private const PRIVATE = ['Cache-Control' => 'private, no-store'];

    /** The original PDF or image, shown inside the page. */
    public function inline(CvFile $cvFile): StreamedResponse
    {
        Gate::authorize('download', $cvFile);
        abort_unless(($cvFile->isPdf() || $cvFile->isImage()) && Storage::disk('local')->exists($cvFile->path), 404);

        return Storage::disk('local')->response($cvFile->path, DownloadName::for($cvFile->load('candidate')), ['Content-Type' => $cvFile->mime, ...self::PRIVATE]);
    }

    public function page(CvFile $cvFile, int $page, CvPreview $preview): BinaryFileResponse
    {
        Gate::authorize('view', $cvFile);
        $path = $preview->pages($cvFile)[$page - 1] ?? null;
        abort_unless($path && is_file($path), 404);

        return response()->file($path, self::PRIVATE);
    }

    public function download(CvFile $cvFile): StreamedResponse
    {
        Gate::authorize('download', $cvFile);
        abort_unless(Storage::disk('local')->exists($cvFile->path), 404);
        ActivityLog::record('Downloaded CV', $cvFile);

        return Storage::disk('local')->download($cvFile->path, DownloadName::for($cvFile->load('candidate')), ['Content-Type' => $cvFile->mime, ...self::PRIVATE]);
    }

    public function export(DownloadExport $export): StreamedResponse
    {
        Gate::authorize('view', $export);
        abort_unless($export->status === 'ready' && $export->expires_at?->isFuture() && Storage::disk('local')->exists((string) $export->path), 404, 'This ZIP is no longer available. ZIP files are deleted after 24 hours.');
        ActivityLog::record('Downloaded ZIP', null, "{$export->file_count} CVs");

        return Storage::disk('local')->download($export->path, ($export->name ?: 'CVs').' '.$export->created_at->format('Y-m-d Hi').'.zip', self::PRIVATE);
    }
}
