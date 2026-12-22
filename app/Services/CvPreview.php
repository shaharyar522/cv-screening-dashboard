<?php

namespace App\Services;

use App\Models\CvFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Page images of a CV, for people who may view CVs but not download the original file. */
class CvPreview
{
    private const MAX_PAGES = 12;

    /** @return list<string> absolute paths, in page order; empty when images cannot be made */
    public function pages(CvFile $cv): array
    {
        if ($cv->isImage()) {
            return [$cv->absolutePath()];
        }
        if (! $cv->isPdf()) {
            return [];
        }
        $disk = Storage::disk('local');
        $dir = $disk->path("pages/{$cv->uuid}");
        if (! is_file("$dir/done")) {
            $disk->makeDirectory("pages/{$cv->uuid}");
            try {
                $ok = Process::timeout(90)->run([config('cv.binaries.pdftoppm'), '-r', '100', '-png', '-l', (string) self::MAX_PAGES, $cv->absolutePath(), "$dir/p"])->successful();
            } catch (Throwable) {
                $ok = false;
            }
            if (! $ok) {
                return [];
            }
            touch("$dir/done");
        }
        $pages = glob("$dir/p*.png") ?: [];
        natsort($pages);

        return array_values($pages);
    }
}
