<?php

use App\Jobs\ExtractCvText;
use App\Jobs\ProcessImportBatch;
use App\Livewire\ImportReport;
use App\Livewire\Upload;
use App\Models\Candidate;
use App\Models\Category;
use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\Setting;
use App\Services\CvImportService;
use App\Services\TextExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\Files;

function accountsCv(string $name = 'Sara Khan'): string
{
    return Files::pdf(Files::cv($name, "Accounts Officer, Blue Lake Traders\nJan 2020 - Jan 2023\n- Handled bank reconciliation and ledger entries for all branches"));
}

it('makes searchable candidates from one PDF, several files and a ZIP', function () {
    import(['1782905662266.pdf' => accountsCv('Sara Khan')]);
    import(['a.pdf' => accountsCv('Bilal Ahmed'), 'b.docx' => Files::docx(Files::cv('Hina Tariq', "Accounts Officer, Red Stone\nMar 2019 - Mar 2021\nBank reconciliation"))]);
    import(['cvs.zip' => Files::zip(['HR/c.pdf' => accountsCv('Omar Farooq')])]);

    expect(names(find(['required_functions' => ['accounts']])['full']))->toEqualCanonicalizing(['Sara Khan', 'Bilal Ahmed', 'Hina Tariq', 'Omar Farooq']);
    $sara = Candidate::where('full_name', 'Sara Khan')->first();
    expect($sara->email)->toBe('sara.khan@example.com')->and($sara->city)->toBe('Lahore')->and($sara->total_experience_months)->toBe(36);
});

it('detects the same CV uploaded separately and inside a ZIP', function () {
    import(['x.pdf' => accountsCv()]);
    $batch = import(['y.zip' => Files::zip(['Accounts Manager/renamed.pdf' => accountsCv()])]);

    expect(CvFile::count())->toBe(1)->and($batch->duplicates)->toBe(1)->and($batch->report['duplicates'][0]['name'])->toBe('Accounts Manager/renamed.pdf')->and($batch->status)->toBe('finished');
});

it('handles a messy ZIP safely', function () {
    $good = accountsCv();
    $batch = import(['mix.zip' => Files::zip([
        'HR/good.pdf' => $good, 'HR/deep/again.pdf' => $good, 'HR & Accounts Manager/other.pdf' => accountsCv('Zain Malik'), 'root.pdf' => accountsCv('Root Person'),
        '.DS_Store' => 'x', 'HR/.DS_Store' => 'x', '__MACOSX/HR/._good.pdf' => 'x', 'Thumbs.db' => 'x',
        'HR/broken.pdf' => "%PDF-1.4\nthis is not really a pdf", 'HR/virus.pdf' => 'MZ executable', '../../evil.pdf' => accountsCv('Evil Path'), 'inner.zip' => Files::zip(['a.pdf' => $good]), 'notes.txt' => 'hello',
    ])]);

    $rejected = collect($batch->report['rejected'])->pluck('reason', 'name');
    expect(CvFile::where('status', 'ready')->count())->toBe(3)
        ->and(CvFile::where('status', 'failed')->value('error_message'))->toContain('damaged')
        ->and($batch->duplicates)->toBe(1)
        ->and($rejected['../../evil.pdf'])->toContain('unsafe')
        ->and($rejected['HR/virus.pdf'])->toContain('does not match')
        ->and($rejected['inner.zip'])->toContain('archive')
        ->and($rejected)->toHaveKey('notes.txt')->toHaveCount(4)
        ->and($batch->total)->toBe(9)->and($batch->processed)->toBe(9)->and($batch->failed)->toBe(5)
        ->and(Candidate::where('full_name', 'Zain Malik')->first()->category->name)->toBe('HR & Accounts Manager')
        ->and(Candidate::where('full_name', 'Root Person')->first()->category->name)->toBe('Uncategorised')
        ->and(file_exists(dirname(Storage::disk('local')->path('')).'/evil.pdf'))->toBeFalse();
});

it('blocks zip bombs and oversized files', function () {
    Setting::write('limits', [...config('cv.defaults.limits'), 'max_cv_mb' => 1]);
    $batch = import(['b.zip' => Files::zip(['bomb.pdf' => '%PDF-'.str_repeat('0', 5_000_000), 'big.pdf' => '%PDF-'.random_bytes(1_200_000), 'ok.pdf' => accountsCv()])]);

    $rejected = collect($batch->report['rejected'])->pluck('reason', 'name');
    expect($rejected['bomb.pdf'])->toContain('suspicious')->and($rejected['big.pdf'])->toContain('larger')->and(CvFile::count())->toBe(1);
});

it('accepts a ZIP and a PDF in the same upload and counts folders', function () {
    $user = user();
    $batch = app(CvImportService::class)->draftFor($user);
    foreach (['mixed.zip' => Files::zip(['HR/1.pdf' => accountsCv('One Person'), 'HR/2.pdf' => accountsCv('Two Person'), 'Drivers/3.pdf' => accountsCv('Three Person')]), 'single.pdf' => accountsCv('Four Person')] as $name => $content) {
        $path = tempnam(sys_get_temp_dir(), 'cv');
        file_put_contents($path, $content);
        app(CvImportService::class)->stage($batch, $path, $name);
    }
    $zip = $batch->stagedUploads()->where('kind', 'zip')->first();
    expect(collect($zip->folders)->pluck('count', 'folder')->all())->toBe(['Drivers' => 1, 'HR' => 2]);

    $recruiter = Category::where('name', 'Recruiter')->value('id');
    Livewire::actingAs($user)->test(Upload::class)->assertSee('mixed.zip')->assertSee('single.pdf')
        ->call('setFolderCategory', $zip->id, 1, (string) $recruiter)->call('start')->assertRedirect();

    expect(CvFile::count())->toBe(4)->and(CvFile::where('category_id', $recruiter)->count())->toBe(2)->and(Category::where('name', 'Drivers')->exists())->toBeTrue();
});

it('receives a file in chunks', function () {
    $user = user();
    $pdf = accountsCv();
    $pieces = str_split($pdf, (int) ceil(strlen($pdf) / 3));
    $id = (string) Str::uuid();
    foreach ($pieces as $i => $piece) {
        $this->actingAs($user)->postJson(route('uploads.chunk'), ['upload_id' => $id, 'name' => 'me.pdf', 'size' => strlen($pdf), 'index' => $i, 'total' => count($pieces), 'chunk' => UploadedFile::fake()->createWithContent('chunk', $piece)])
            ->assertOk()->assertJson(['done' => $i === count($pieces) - 1]);
    }
    $upload = ImportBatch::first()->stagedUploads()->first();
    expect(Storage::disk('local')->get($upload->path))->toBe($pdf);

    $this->postJson(route('uploads.chunk'), ['upload_id' => (string) Str::uuid(), 'name' => 'fake.pdf', 'size' => 5, 'index' => 0, 'total' => 1, 'chunk' => UploadedFile::fake()->createWithContent('chunk', 'hello')])
        ->assertStatus(422)->assertJsonPath('message', 'It is damaged, or its content does not match its file type.');
});

it('does not import twice when the job is repeated', function () {
    $batch = import(['z.zip' => Files::zip(['HR/a.pdf' => accountsCv()])]);
    (new ProcessImportBatch($batch->id))->handle(app(CvImportService::class));
    CvFile::all()->each(fn ($cv) => (new ExtractCvText($cv->id))->handle(app(TextExtractor::class)));
    expect(CvFile::count())->toBe(1)->and(Candidate::count())->toBe(1)->and($batch->refresh()->duplicates)->toBe(0);
});

it('shows a readable reason and lets HR retry a failed CV', function () {
    $batch = import(['bad.pdf' => "%PDF-1.4\nbroken"]);
    $cv = CvFile::first();
    expect($cv->status)->toBe('failed');
    Storage::disk('local')->put($cv->path, accountsCv());
    Livewire::actingAs(user())->test(ImportReport::class, ['batch' => $batch])->assertSee('damaged')->call('retry', $cv->id);
    expect($cv->refresh()->status)->toBe('ready')->and($batch->refresh()->failed)->toBe(0);
});

it('counts an import only after the last CV is really saved', function () {
    $batch = ImportBatch::factory()->create(['status' => 'processing']);
    $cv = CvFile::factory()->create(['import_batch_id' => $batch->id, 'status' => 'analysing']);
    DB::transaction(function () use ($cv, $batch) {
        $cv->moveTo('ready');
        expect($batch->fresh()->status)->toBe('processing');
    });
    expect($batch->fresh()->status)->toBe('finished')->and($batch->fresh()->processed)->toBe(1);
});
