<?php

namespace App\Services;

use App\Exceptions\CvProblem;
use App\Models\Setting;
use App\Support\FileType;
use Generator;
use ZipArchive;

/**
 * Reads CVs out of a ZIP safely. Paths inside the ZIP are never used to write to disk,
 * and sizes are measured while reading, because the sizes a ZIP claims can be false.
 */
class ZipExtractor
{
    /** @return array<string,int> top-level folder => number of CVs ('' is the ZIP root) */
    public function folders(string $zipPath): array
    {
        $folders = [];
        foreach ($this->entries($zipPath) as [$name, $problem]) {
            if ($problem === null) {
                $folder = $this->topFolder($name);
                $folders[$folder] = ($folders[$folder] ?? 0) + 1;
            }
        }
        ksort($folders, SORT_NATURAL | SORT_FLAG_CASE);

        return $folders;
    }

    /**
     * Yields each file as [name, folder, temporary path or null, problem or null].
     * The temporary file is deleted when the next one is asked for.
     */
    public function extract(string $zipPath, string $tempDir): Generator
    {
        $zip = $this->open($zipPath);
        $maxCv = Setting::limit('max_cv_mb') * 1048576;
        $budget = Setting::limit('max_extracted_mb') * 1048576;
        $temp = $tempDir.'/entry';

        try {
            foreach ($this->entries($zipPath) as $index => [$name, $problem]) {
                if ($problem === null) {
                    [$written, $problem] = $this->copyEntry($zip, $index, $temp, min($maxCv, $budget));
                    $budget -= $written;
                    if ($budget <= 0) {
                        throw new CvProblem('The files in this ZIP are too large when unpacked. Split it into smaller ZIP files.');
                    }
                }
                yield [$name, $this->topFolder($name), $problem === null ? $temp : null, $problem];
                @unlink($temp);
            }
        } finally {
            $zip->close();
            @unlink($temp);
        }
    }

    /** @return array{0:int,1:?string} bytes read, and the problem if there was one */
    private function copyEntry(ZipArchive $zip, int $index, string $temp, int $max): array
    {
        $in = @$zip->getStreamIndex($index);
        if (! $in) {
            return [0, 'It is protected with a password or damaged.'];
        }
        $out = fopen($temp, 'wb');
        $written = 0;
        $problem = null;
        while (! feof($in)) {
            $chunk = @fread($in, 65536);
            if ($chunk === false) {
                $problem = 'It is damaged inside the ZIP.';
                break;
            }
            $written += strlen($chunk);
            if ($written > $max) {
                $problem = 'It is larger than the limit of '.Setting::limit('max_cv_mb').' MB for one CV.';
                break;
            }
            fwrite($out, $chunk);
        }
        fclose($in);
        fclose($out);

        return [$written, $problem];
    }

    /** @return Generator<int, array{0:string,1:?string}> index => [name, problem] */
    private function entries(string $zipPath): Generator
    {
        $zip = $this->open($zipPath);
        try {
            $max = Setting::limit('max_zip_files');
            $files = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) ($stat['name'] ?? ''));
                $base = basename($name);
                if (str_ends_with($name, '/') || $base === '' || $base[0] === '.' || str_contains("/$name", '/__MACOSX/') || preg_match('~(^|/)\.[^./]~', $name) || in_array(strtolower($base), ['thumbs.db', 'desktop.ini'], true)) {
                    continue;
                }
                if (++$files > $max) {
                    throw new CvProblem("This ZIP has more than $max files. Split it into smaller ZIP files.");
                }
                yield $i => [$this->utf8($name), match (true) {
                    preg_match('~(^|/)\.\.(/|$)|^/|^[a-z]:|\x00~i', $name) === 1 => 'It was blocked because its path inside the ZIP is unsafe.',
                    FileType::isArchiveName($base) => 'It is an archive inside the ZIP. Upload it separately.',
                    ! in_array(FileType::extension($base), FileType::CV_EXTENSIONS, true) => 'It is not a CV file type (PDF, DOC, DOCX, JPG or PNG).',
                    // A CV never compresses this much; a zip bomb does.
                    $stat['size'] > 1048576 && $stat['size'] > 200 * max(1, $stat['comp_size']) => 'It was blocked because it unpacks to a suspicious size.',
                    default => null,
                }];
            }
        } finally {
            $zip->close();
        }
    }

    private function open(string $path): ZipArchive
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new CvProblem('This ZIP file is damaged and cannot be opened.');
        }

        return $zip;
    }

    private function topFolder(string $name): string
    {
        $parts = array_values(array_filter(explode('/', $name), fn ($p) => $p !== '' && $p !== '..' && $p !== '.'));

        return count($parts) > 1 ? mb_substr($parts[0], 0, 120) : '';
    }

    private function utf8(string $name): string
    {
        return mb_check_encoding($name, 'UTF-8') ? $name : mb_convert_encoding($name, 'UTF-8', 'CP850');
    }
}
