<?php

use App\Models\Candidate;
use App\Models\CvFile;
use Illuminate\Support\Facades\Process;
use Tests\Support\Files;

beforeEach(function () {
    foreach (['tesseract' => '--version', 'pdftoppm' => '-v'] as $program => $flag) {
        try {
            $ok = Process::run([config("cv.binaries.$program"), $flag])->successful();
        } catch (Throwable) {
            $ok = false;
        }
        $ok || $this->markTestSkipped("$program is not installed");
    }
});

it('reads scanned CVs with OCR', function (string $kind) {
    $text = Files::cv('Nadia Aslam', "Procurement Officer, Green Valley Mills\nJan 2019 - Jan 2022\nPurchase orders and vendor management");
    import([$kind === 'pdf' ? 'scan.pdf' : 'scan.png' => $kind === 'pdf' ? Files::scannedPdf($text) : Files::png($text)]);

    expect(CvFile::first()->extracted_text)->toContain('Procurement Officer')
        ->and(Candidate::first()->full_name)->toBe('Nadia Aslam')
        ->and(names(find(['required_functions' => ['purchasing']])['full']))->toBe(['Nadia Aslam']);
})->with(['pdf', 'png']);
