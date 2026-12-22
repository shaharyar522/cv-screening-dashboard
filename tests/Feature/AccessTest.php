<?php

use App\Livewire\CandidateProfile;
use App\Livewire\Candidates;
use App\Livewire\JobBoard;
use App\Livewire\Jobs;
use App\Livewire\NeedsReview;
use App\Livewire\SearchPage;
use App\Livewire\Settings;
use App\Models\ActivityLog;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\DuplicateFlag;
use App\Models\JobApplication;
use App\Models\JobFunction;
use App\Models\JobOpening;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Files;

function stored(string $name = 'Sara Khan'): Candidate
{
    $c = person($name, [['Accountant', ['accounts'], '2020-01', '2022-01']]);
    Storage::disk('local')->put($c->cvFiles()->first()->path, Files::pdf("$name\nAccountant"));

    return $c;
}

it('keeps guests out of everything', function () {
    $cv = stored()->cvFiles()->first();
    foreach ([route('dashboard'), route('search'), route('candidates'), route('cv.file', $cv), route('cv.download', $cv), route('cv.page', [$cv, 1]), route('settings'), route('upload')] as $url) {
        $this->get($url)->assertRedirect(route('login'));
    }
    $this->get('/register')->assertNotFound();
});

it('lets a Viewer look but not download, change or upload', function () {
    $c = stored();
    $cv = $c->cvFiles()->first();
    $this->actingAs(user('Viewer'));
    $this->get(route('candidate', $c))->assertOk()->assertDontSee(route('cv.download', $cv));
    $this->get(route('cv.page', [$cv, 1]))->assertOk()->assertHeader('content-type', 'image/png');
    foreach ([route('cv.file', $cv), route('cv.download', $cv), route('upload'), route('settings')] as $url) {
        $this->get($url)->assertForbidden();
    }
    $search = fn () => Livewire::test(SearchPage::class)->set('query', 'accounts')->call('run');
    $search()->call('downloadAllFull')->assertForbidden();
    $search()->call('exportExcel')->assertForbidden();
    $search()->call('shortlist', 'c'.$c->id)->assertForbidden();
    $profile = fn () => Livewire::test(CandidateProfile::class, ['candidate' => $c]);
    $profile()->call('edit')->assertForbidden();
    $profile()->set('note', 'x')->call('addNote')->assertForbidden();
    $profile()->call('delete')->assertForbidden();
});

it('lets only Admin delete, and deletes everything', function () {
    $c = stored();
    $cv = $c->cvFiles()->first();
    Livewire::actingAs(user('HR'))->test(CandidateProfile::class, ['candidate' => $c])->call('delete')->assertForbidden();
    Livewire::actingAs(user('Admin'))->test(CandidateProfile::class, ['candidate' => $c])->call('delete')->assertRedirect(route('candidates'));
    Storage::disk('local')->assertMissing($cv->path);
    expect(Candidate::count())->toBe(0)->and(CvFile::count())->toBe(0)->and(ActivityLog::where('action', 'Deleted candidate')->exists())->toBeTrue();
});

it('opens every page for Admin', function () {
    $c = stored();
    person('Unread Person', [], [], 'needs_review');
    $this->actingAs(user('Admin'));
    foreach ([route('dashboard'), route('search'), route('search', ['q' => 'accounts and HR']), route('candidates'), route('candidate', $c), route('jobs'), route('job', JobOpening::first()), route('review'), route('review', ['tab' => 'duplicates']), route('upload'), route('account'), route('help', 'english'), route('help', 'roman-urdu')] as $url) {
        $this->get($url)->assertOk();
    }
    foreach (array_keys(Settings::TABS) as $tab) {
        $this->get(route('settings', ['tab' => $tab]))->assertOk();
    }
});

it('signs in, limits attempts and blocks switched-off users', function () {
    $user = user();
    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertRedirect(route('dashboard'));
    $user->update(['is_active' => false]);
    auth()->forgetGuards(); // a real second request loads the user again
    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
    foreach (range(1, 5) as $i) {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password']);
    }
    $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('Too many');
});

it('sends a password reset link', function () {
    Notification::fake();
    $user = user();
    $this->post(route('password.email'), ['email' => $user->email])->assertSessionHas('status');
    Notification::assertSentTo($user, ResetPassword::class);
});

it('manages users, and protects the last Admin', function () {
    $admin = user('Admin');
    $page = Livewire::actingAs($admin)->test(Settings::class)->set('user', ['id' => null, 'name' => 'New HR', 'email' => 'new@example.com', 'password' => 'abcdef12345', 'role' => 'HR'])->call('saveUser')->assertHasNoErrors();
    expect(User::where('email', 'new@example.com')->first()->hasRole('HR'))->toBeTrue();
    $page->call('toggleUser', $admin->id);
    expect($admin->refresh()->is_active)->toBeTrue();
    Livewire::actingAs(user('HR'))->test(Settings::class)->assertForbidden();
});

it('applies new synonyms to saved CVs', function () {
    import(['a.pdf' => Files::pdf(Files::cv('Tariq Mehmood', "Khata Munshi, Old Bazaar Traders\nJan 2015 - Jan 2020\nDaily records of the shop"))]);
    expect(find(['required_functions' => ['accounts']])['counts']['full'])->toBe(0);
    $id = JobFunction::where('slug', 'accounts')->value('id');
    Livewire::actingAs(user('Admin'))->test(Settings::class)->set("newTerms.$id", 'Khata Munshi')->call('addTerm', $id)->call('applyDictionary');
    expect(names(find(['required_functions' => ['accounts']])['full']))->toBe(['Tariq Mehmood']);
});

it('moves people through a job and keeps notes', function () {
    $c = stored();
    $this->actingAs(user());
    Livewire::test(Jobs::class)->set('title', 'Accounts officer')->set('requirement', 'accounts, 1 year')->call('create')->assertRedirect();
    $job = JobOpening::where('title', 'Accounts officer')->first();
    expect($job->criteria['required_functions'])->toBe(['accounts']);
    $this->get(route('search', ['job' => $job->id]))->assertOk()->assertSee('Sara Khan');
    Livewire::test(SearchPage::class)->set('query', 'accounts')->call('run')->set('jobId', (string) $job->id)->call('shortlist', 'c'.$c->id);
    $a = JobApplication::first();
    expect($a->stage)->toBe('shortlisted')->and($a->score)->toBe(100);
    Livewire::test(JobBoard::class, ['jobOpening' => $job])->assertSee('Sara Khan')->call('move', $a->id, 'interview');
    expect($a->refresh()->stage)->toBe('interview');
    Livewire::test(CandidateProfile::class, ['candidate' => $c])->set('note', 'Call on Monday')->call('addNote')->assertSee('Call on Monday');
});

it('merges duplicates only when HR asks', function () {
    $a = person('Ali Raza', [['Accountant', ['accounts'], '2020-01', '2021-01']], ['email' => 'ali@example.com']);
    $b = person('Ali Raza', [['HR Officer', ['hr'], '2021-01', '2022-01']], ['email' => 'ali@example.com', 'city' => 'Lahore']);
    Livewire::actingAs(user())->test(NeedsReview::class)->call('show', 'duplicates')->assertSee('Same email')->call('merge', DuplicateFlag::first()->id, $a->id);
    $a->refresh();
    expect(Candidate::count())->toBe(1)->and($a->city)->toBe('Lahore')->and($a->total_experience_months)->toBe(24)->and($a->cvFiles()->count())->toBe(2)
        ->and(names(find(['required_functions' => ['accounts', 'hr']])['full']))->toBe(['Ali Raza']);
});

it('lets HR enter details for an unreadable CV', function () {
    $cv = CvFile::factory()->create(['status' => 'needs_review', 'candidate_id' => null]);
    Livewire::actingAs(user())->test(NeedsReview::class)->call('enterManually', $cv->id)->assertRedirect();
    expect($cv->refresh()->candidate_id)->not->toBeNull();
});

it('filters the candidate list', function () {
    stored();
    person('Zain Malik', [['HR Officer', ['hr'], '2010-01', '2022-01']], ['city' => 'Karachi']);
    Livewire::actingAs(user())->test(Candidates::class)->set('function', 'hr')->assertSee('Zain Malik')->assertDontSee('Sara Khan')
        ->call('clear')->set('years', '5')->assertSee('Zain Malik')->assertDontSee('Sara Khan')->call('clear')->call('sortBy', 'full_name')->assertSeeInOrder(['Sara Khan', 'Zain Malik']);
});

it('deletes old candidates only when a retention period is set', function () {
    $c = stored();
    $this->travel(13)->months();
    $this->artisan('cv:retention');
    expect(Candidate::count())->toBe(1);
    Setting::write('retention_months', 12);
    $this->artisan('cv:retention');
    expect(Candidate::count())->toBe(0);
});
