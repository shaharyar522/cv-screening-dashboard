<?php

use App\Livewire\NotificationBell;
use App\Livewire\SearchPage;
use App\Models\ActivityLog;
use App\Services\CvImportService;
use Livewire\Livewire;
use Tests\Support\Files;

it('sends strict security headers and does not keep pages after signing out', function () {
    $this->get(route('login'))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    $page = $this->actingAs(user())->get(route('dashboard'))->assertOk();
    $policy = $page->headers->get('Content-Security-Policy');
    expect($policy)->toContain("connect-src 'self'")->toContain("object-src 'none'")->not->toMatch("/script-src[^;]*'unsafe-inline'/");
    preg_match("/'nonce-([^']+)'/", $policy, $m);
    // Every script on the page carries the one-time code, or the browser would refuse it.
    preg_match_all('/<script\b[^>]*>/', $page->getContent(), $scripts);
    expect($scripts[0])->not->toBeEmpty()->each->toContain('nonce="'.$m[1].'"');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
});

it('records failed sign-ins without what was typed, and why someone was signed out', function () {
    $user = user();
    $this->post(route('login'), ['email' => $user->email, 'password' => 'wrong-secret']);
    $this->post(route('login'), ['email' => 'stranger@example.com', 'password' => 'wrong-secret']);
    $logs = ActivityLog::where('action', 'Failed sign-in')->get();
    expect($logs->pluck('user_id')->all())->toBe([$user->id, null])->and($logs->toJson())->not->toContain('wrong-secret')->not->toContain('stranger');
    $this->actingAs($user)->post(route('logout'), ['idle' => 1])->assertRedirect(route('login'))->assertSessionHas('status');
    expect(ActivityLog::where('action', 'Signed out after no activity')->where('user_id', $user->id)->exists())->toBeTrue();
});

it('signs out an idle computer, but not someone who chose to stay signed in', function () {
    $user = user();
    $this->actingAs($user)->get(route('dashboard'))->assertSee('data-idle="30"', false)->assertSee('idle-out');
    $this->withCookie(auth()->guard()->getRecallerName(), 'x')->get(route('dashboard'))->assertDontSee('data-idle', false);
});

it('tells the uploader once when an import finishes, and only that person', function () {
    $user = user();
    $bell = Livewire::actingAs($user)->test(NotificationBell::class);
    $batch = import(['a.pdf' => Files::pdf(Files::cv('Sara Khan', "Accountant, City Traders\nJan 2019 - Jan 2022\nMonthly accounts")), 'bad.pdf' => "%PDF-1.4\nbroken"], $user);
    expect($user->notifications()->count())->toBe(1)->and($user->notifications()->first()->data)->toMatchArray(['type' => 'warning', 'import_id' => $batch->id]);
    $bell->call('check')->assertDispatched('toast', type: 'warning')->assertSee('Import finished');
    app(CvImportService::class)->retry($batch->cvFiles()->where('status', 'failed')->first(), true);
    expect($user->notifications()->count())->toBe(1);
    Livewire::actingAs(user())->test(NotificationBell::class)->assertDontSee('Import finished');
});

it('explains missing and forbidden pages in plain words', function () {
    $this->actingAs(user('Viewer'));
    $this->get(route('settings'))->assertForbidden()->assertSee('You cannot open this page');
    $this->get(route('candidate', 999999))->assertNotFound()->assertSee('It may have been deleted')->assertDontSee('No query results');
});

it('shows a clear start when there is nothing to search', function () {
    Livewire::actingAs(user())->test(SearchPage::class)->assertSee('There are no CVs to search yet')->assertDontSee('Kind of work');
});
