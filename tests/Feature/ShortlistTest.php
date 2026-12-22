<?php

use App\Livewire\ImportReport;
use App\Livewire\JobBoard;
use App\Livewire\Jobs;
use App\Livewire\ReadyZips;
use App\Livewire\Settings;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\DownloadExport;
use App\Models\ImportBatch;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Files;

function threeCvs(): ImportBatch
{
    return import([
        'a.docx' => Files::docx(Files::cv('Ali Raza', "Accountant, Red Co\nJan 2020 - Jan 2022\n- Bookkeeping")),
        'b.docx' => Files::docx(Files::cv('Sana Butt', "Accounts Officer, Blue Co\nJan 2020 - Jan 2023\n- Bookkeeping and invoicing")),
        'c.docx' => Files::docx(Files::cv('Omar Shah', "Content Writer, Green Co\nJan 2020 - Jan 2022\n- Wrote blog articles")),
    ]);
}

function listOf(array $people, string $title = 'Accounts officer'): JobOpening
{
    $job = JobOpening::create(['title' => $title]);
    foreach ($people as $c) {
        JobApplication::create(['job_opening_id' => $job->id, 'candidate_id' => $c->id, 'stage' => 'shortlisted', 'score' => 90]);
    }

    return $job;
}

function withFile(string $name, array $extra = []): Candidate
{
    $c = person($name, [['Accountant', ['accounts'], '2020-01', '2022-01']], $extra);
    Storage::disk('local')->put($c->cvFiles()->first()->path, Files::pdf($name));

    return $c;
}

it('puts the matches of one import on their own list', function () {
    withFile('Older Person'); // also matches, but is not from this import
    $batch = threeCvs();
    $this->actingAs(user());
    $page = Livewire::test(ImportReport::class, ['batch' => $batch])->call('setNeed')->assertHasErrors('need')
        ->set('need', 'someone who is really very kind and lives near the blue sea')->call('setNeed')->assertHasErrors('need')->set('need', 'accounts, minimum 2 years')->call('setNeed')->assertHasNoErrors()->assertSee('2 full');
    $job = $batch->fresh()->job;
    expect($job->applications()->count())->toBe(0); // nobody is listed until a person presses the button
    $page->call('shortlistMatches')->assertRedirect(route('job', $job));
    expect($job->applications()->with('candidate')->get()->pluck('candidate.full_name')->sort()->values()->all())->toBe(['Ali Raza', 'Sana Butt']);
});

it('shows phone numbers that can be called, on the list and in search', function () {
    $c = withFile('Sara Khan', ['phone' => '0300 1234567']);
    $c->update(['phone_normalised' => '923001234567']);
    $job = listOf([$c]);
    $this->actingAs(user('Manager'))->get(route('job', $job))->assertOk()->assertSee('0300 1234567')->assertSee('tel:+923001234567')->assertSee('https://wa.me/923001234567');
    $this->get(route('search', ['q' => 'accounts']))->assertSee('tel:+923001234567');
});

it('makes a ZIP of the whole list or only the ticked people, named after the job', function () {
    $job = listOf([withFile('Sara Khan'), withFile('Ali Raza')]);
    $this->actingAs($me = user('Manager'));
    $page = Livewire::test(JobBoard::class, ['jobOpening' => $job])->call('zip');
    $all = DownloadExport::first();
    $page->assertRedirect(route('export', $all));
    expect($all->file_count)->toBe(2);
    expect($this->get(route('export', $all))->assertOk()->headers->get('content-disposition'))->toContain('Accounts officer');
    Livewire::test(JobBoard::class, ['jobOpening' => $job])->set('selected', [(string) $job->applications()->first()->id])->call('zip');
    expect(DownloadExport::where('name', 'like', '%1 chosen')->value('file_count'))->toBe(1);
    Livewire::test(ReadyZips::class, ['jobId' => $job->id])->assertSee('Download all 2 ZIPs')->call('delete', $all->id);
    expect(DownloadExport::count())->toBe(1);
    Storage::disk('local')->assertMissing($all->path);
    Livewire::actingAs(user('Manager'))->test(ReadyZips::class)->assertDontSee('Accounts officer');
});

it('makes one ZIP for each ticked list', function () {
    $a = listOf([withFile('Sara Khan')], 'Accounts');
    $b = listOf([withFile('Ali Raza')], 'Finance');
    $empty = listOf([], 'Empty');
    $this->actingAs(user());
    Livewire::test(Jobs::class)->set('selected', [(string) $a->id, (string) $b->id, (string) $empty->id])->call('zips')->assertSet('selected', []);
    expect(DownloadExport::pluck('name')->sort()->values()->all())->toBe(['Accounts', 'Finance']);
});

it('moves, removes and deletes people from a list', function () {
    $job = listOf([$one = withFile('Sara Khan'), withFile('Ali Raza'), withFile('Omar Shah')]);
    $other = JobApplication::create(['job_opening_id' => listOf([], 'Other')->id, 'candidate_id' => $one->id, 'stage' => 'new']);
    [$a, $b, $c] = $job->applications()->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();
    $this->actingAs(user('Admin'));
    $page = Livewire::test(JobBoard::class, ['jobOpening' => $job])->set('selected', [$a, $b, (string) $other->id])->call('moveSelected', 'interview');
    expect($job->applications()->where('stage', 'interview')->count())->toBe(2)->and($other->fresh()->stage)->toBe('new'); // another job's list is untouched
    $page->set('selected', [$b])->call('removeSelected');
    expect($job->applications()->count())->toBe(2)->and(Candidate::count())->toBe(3);
    $page->set('selected', [$c])->call('deleteSelected');
    expect(Candidate::count())->toBe(2)->and(CvFile::count())->toBe(2);
    $page->call('deleteJob')->assertRedirect(route('jobs'));
    expect(JobOpening::find($job->id))->toBeNull()->and(Candidate::count())->toBe(2);
});

it('adds all full matches without moving people back', function () {
    $c = withFile('Sara Khan');
    $job = listOf([$c]);
    $job->applications()->update(['stage' => 'selected']);
    withFile('Ali Raza');
    $this->actingAs(user());
    $page = Livewire::test(JobBoard::class, ['jobOpening' => $job])->call('addMatches');
    expect($job->applications()->count())->toBe(1); // no requirement written yet
    $page->call('edit')->set('requirement', 'accounts')->call('save')->call('addMatches');
    expect($job->applications()->count())->toBe(2)->and($job->applications()->where('candidate_id', $c->id)->value('stage'))->toBe('selected');
});

it('gives a Manager lists and downloads but not uploading, editing or deleting', function () {
    $c = withFile('Sara Khan');
    $job = listOf([$c]);
    Livewire::actingAs(user('Admin'))->test(Settings::class)->set('user', ['id' => null, 'name' => 'M', 'email' => 'm@example.com', 'password' => 'long-pass-123', 'role' => 'Manager'])->call('saveUser')->assertHasNoErrors();
    $this->actingAs(User::where('email', 'm@example.com')->first());
    $this->get(route('cv.download', $c->cvFiles()->first()))->assertOk();
    foreach (['upload', 'settings'] as $page) {
        $this->get(route($page))->assertForbidden();
    }
    $board = fn () => Livewire::test(JobBoard::class, ['jobOpening' => $job]);
    $board()->set('selected', [(string) $job->applications()->value('id')])->call('deleteSelected')->assertForbidden();
    $this->actingAs(user('Viewer'));
    $board()->assertSee('Sara Khan')->assertDontSee('Download all as ZIP')->assertDontSee('Your ZIP files');
    $board()->call('zip')->assertForbidden();
    $board()->call('removeSelected')->assertForbidden();
});
