<?php

namespace App\Services;

use App\Exceptions\CvProblem;
use App\Support\Text;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\IOFactory;
use Smalot\PdfParser\Parser;
use Throwable;

/** Turns a stored CV file into plain text, using OCR when there is no text layer. */
class TextExtractor
{
    /** @param callable|null $onOcr called just before OCR starts */
    public function extract(string $path, string $mime, ?callable $onOcr = null): string
    {
        $text = match (true) {
            $mime === 'application/pdf' => $this->pdf($path),
            str_starts_with($mime, 'image/') => '',
            str_contains($mime, 'wordprocessingml') => $this->docx($path),
            $mime === 'application/msword' => $this->doc($path),
            default => throw new CvProblem('This file type is not supported.'),
        };
        $text = Text::clean($text);

        $canOcr = $mime === 'application/pdf' || str_starts_with($mime, 'image/');
        if (mb_strlen($text) < config('cv.min_text_length') && $canOcr) {
            $onOcr && $onOcr();
            $text = Text::clean($this->ocr($path, $mime));
        }
        if (mb_strlen($text) < config('cv.min_text_length')) {
            throw CvProblem::review('Almost no text could be read from this CV. Please open it and check it yourself.');
        }
        if (mb_strlen($text) > config('cv.max_text_length')) {
            throw CvProblem::review('This document is far too long to be a CV. Please open it and check it yourself.');
        }

        return $text;
    }

    private function pdf(string $path): string
    {
        $result = $this->run([config('cv.binaries.pdftotext'), '-enc', 'UTF-8', $path, '-'], 60);
        if ($result?->successful()) {
            return $result->output();
        }
        if ($result && preg_match('/password|encrypted/i', $result->errorOutput())) {
            throw new CvProblem('This PDF is protected with a password. Ask for an unprotected copy.');
        }

        try {
            return (new Parser)->parseFile($path)->getText();
        } catch (Throwable) {
            throw new CvProblem('This PDF is damaged and cannot be opened. Ask for a new copy.');
        }
    }

    private function docx(string $path): string
    {
        try {
            $text = '';
            foreach (IOFactory::load($path)->getSections() as $section) {
                foreach ([...$section->getHeaders(), $section] as $part) {
                    $text .= $this->wordText($part)."\n";
                }
            }

            return $text;
        } catch (Throwable) {
            throw new CvProblem('This Word file is damaged and cannot be opened. Ask for a new copy.');
        }
    }

    private function wordText(object $element): string
    {
        if (method_exists($element, 'getRows')) {
            return collect($element->getRows())->map(fn ($row) => collect($row->getCells())->map(fn ($c) => trim($this->wordText($c)))->implode(' | '))->implode("\n")."\n";
        }
        if (method_exists($element, 'getElements')) {
            $inline = $element instanceof TextRun;

            return collect($element->getElements())->map(fn ($e) => $this->wordText($e))->implode($inline ? '' : "\n").($inline ? "\n" : '');
        }
        if ($element instanceof TextBreak) {
            return "\n";
        }
        if (method_exists($element, 'getTextObject')) {
            return $this->wordText($element->getTextObject());
        }
        $text = method_exists($element, 'getText') ? $element->getText() : '';

        return is_object($text) ? $this->wordText($text) : (string) $text;
    }

    /** Old .doc files are converted with LibreOffice when it is installed. */
    private function doc(string $path): string
    {
        return $this->inTempDir(function (string $dir) use ($path) {
            copy($path, "$dir/cv.doc");
            $result = $this->run([config('cv.binaries.libreoffice'), '-env:UserInstallation=file:///'.ltrim(str_replace([DIRECTORY_SEPARATOR, ' '], ['/', '%20'], $dir), '/').'/profile', '--headless', '--convert-to', 'docx', '--outdir', $dir, "$dir/cv.doc"], 120);
            if (! $result?->successful() || ! is_file("$dir/cv.docx")) {
                throw new CvProblem('Unsupported: old Word files (.doc) need LibreOffice on the server. Save the CV as PDF or DOCX and upload it again.');
            }

            return $this->docx("$dir/cv.docx");
        });
    }

    private function ocr(string $path, string $mime): string
    {
        return $this->inTempDir(function (string $dir) use ($path, $mime) {
            $images = [$path];
            if ($mime === 'application/pdf') {
                $made = $this->run([config('cv.binaries.pdftoppm'), '-r', '200', '-gray', '-png', '-l', (string) config('cv.ocr_max_pages'), $path, "$dir/page"], 180);
                $images = glob("$dir/page*.png");
                if (! $made?->successful() || ! $images) {
                    throw CvProblem::review('This looks like a scanned CV and its pages could not be read. Please open it and check it yourself.');
                }
                natsort($images);
            }

            $text = '';
            foreach ($images as $image) {
                $result = $this->run([config('cv.binaries.tesseract'), $image, 'stdout', '-l', config('cv.binaries.tesseract_lang')], 180);
                if ($result === null) {
                    throw CvProblem::review('This is a scanned CV, and the scan reader (Tesseract OCR) is not installed. Please open it and check it yourself.');
                }
                $text .= $result->output()."\n";
            }

            return $text;
        });
    }

    /** Null when the program is not installed or did not finish. */
    private function run(array $command, int $timeout): ?ProcessResult
    {
        try {
            $result = Process::timeout($timeout)->run($command);

            // Windows (1 with this message) and Linux (127) report a missing program differently.
            return $result->exitCode() === 127 || str_contains($result->errorOutput(), 'is not recognized') || str_contains($result->errorOutput(), 'cannot find the path') ? null : $result;
        } catch (Throwable) {
            return null;
        }
    }

    private function inTempDir(callable $work): mixed
    {
        $dir = storage_path('app/private/tmp/'.Str::uuid());
        File::ensureDirectoryExists($dir);
        try {
            return $work($dir);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
