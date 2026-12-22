<?php

use App\Jobs\BuildDownloadZip;
use App\Livewire\SearchPage;
use App\Models\CvFile;
use App\Models\DownloadExport;
use App\Services\BulkDownloadService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

function withFiles(int $count, string $name = 'Ali Raza'): void
{
    foreach (range(1, $count) as $i) {
        $c = person($name, [['Accountant', ['accounts'], '2020-01', '2022-01']], ['current_title' => '=Accountant', 'phone' => '+92 300 123456'.$i]);
        Storage::disk('local')->put($c->cvFiles()->first()->path, "file $i");
    }
}

it('builds a ZIP with the right files, unique names and a safe summary', function () {
    withFiles(3);
    $user = user();
    Livewire::actingAs($user)->test(SearchPage::class, [])->set('query', 'accounts')->call('run')->call('downloadAllFull')->assertRedirect();
    $export = DownloadExport::first();
    expect($export->status)->toBe('ready');
    $this->get(route('export', $export))->assertOk()->assertDownload();
    $this->actingAs(user())->get(route('export', $export))->assertForbidden();

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($export->path));
    $names = array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
    expect($names)->toEqualCanonicalizing(['Ali Raza - =Accountant.pdf', 'Ali Raza - =Accountant (2).pdf', 'Ali Raza - =Accountant (3).pdf', 'summary.xlsx']);
    $contents = array_map(fn ($n) => $zip->getFromName($n), array_diff($names, ['summary.xlsx']));
    expect($contents)->toEqualCanonicalizing(['file 1', 'file 2', 'file 3']);

    $xlsx = Storage::disk('local')->path('s.xlsx');
    file_put_contents($xlsx, $zip->getFromName('summary.xlsx'));
    $zip->close();
    $sheet = IOFactory::load($xlsx)->getActiveSheet();
    expect($sheet->getCell('A1')->getValue())->toBe('Name')->and((string) $sheet->getCell('B2')->getValue())->toStartWith('+92 300')->and($sheet->getCell('B2')->getDataType())->toBe('s')
        ->and((string) $sheet->getCell('D2')->getValue())->toBe("'=Accountant")->and($sheet->getCell('F2')->getValue())->toEqual(100)->and($sheet->getHighestRow())->toBe(4);
});

it('builds large ZIPs in the queue, tells the user, and removes them after 24 hours', function () {
    config(['cv.zip_sync_limit' => 1]);
    withFiles(2);
    $user = user();
    Queue::fake();
    $export = app(BulkDownloadService::class)->request($user, find(['required_functions' => ['accounts']])['full']);
    Queue::assertPushed(BuildDownloadZip::class);
    (new BuildDownloadZip($export->id))->handle(app(BulkDownloadService::class));
    $export->refresh();
    expect($user->unreadNotifications()->count())->toBe(1);
    Storage::disk('local')->assertExists($export->path);

    $this->travel(25)->hours();
    $this->actingAs($user)->get(route('export', $export))->assertNotFound();
    $this->artisan('cv:cleanup');
    Storage::disk('local')->assertMissing($export->path);
});

it('exports only the selected people to Excel', function () {
    withFiles(2);
    Livewire::actingAs(user())->test(SearchPage::class)->set('query', 'accounts')->call('run')->call('exportExcel')->assertFileDownloaded();
});

it('downloads one CV with a readable name', function () {
    withFiles(1, 'Sara Khan');
    $this->actingAs(user())->get(route('cv.download', CvFile::first()))->assertOk()->assertHeader('content-disposition', 'attachment; filename="Sara Khan - =Accountant.pdf"');
});
