<?php

use App\Exceptions\AiUnavailable;
use App\Livewire\AiKeyForm;
use App\Livewire\Candidates;
use App\Livewire\ImportReport;
use App\Livewire\SearchPage;
use App\Livewire\Settings;
use App\Models\ActivityLog;
use App\Models\Candidate;
use App\Models\CvFile;
use App\Models\ImportBatch;
use App\Models\Setting;
use App\Services\Ai\AiGateway;
use App\Services\Ai\ClaudeProvider;
use App\Support\AiKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Files;

const KEY = 'sk-ant-api03-abcdefghijklmnopqrstuvwxyz';

function twoCvs(): ImportBatch
{
    return import(['a.docx' => Files::docx(Files::cv('Ali Raza', "Accountant, Red Co\nJan 2020 - Jan 2022\n- Bookkeeping")), 'b.docx' => Files::docx(Files::cv('Sana Butt', "HR Officer, Blue Co\nJan 2020 - Jan 2022\n- Payroll and recruitment"))]);
}

it('saves a pasted AI key encrypted and never sends it back', function () {
    useAi([]);
    $this->actingAs(user('Admin'));
    Livewire::test(AiKeyForm::class)->call('save', ' '.KEY.' ')->assertRedirect(route('settings', ['tab' => 'ai']))->assertDontSee(KEY);
    expect(AiKey::get())->toBe(KEY)->and(DB::table('settings')->where('key', 'ai_key')->value('value'))->not->toContain('sk-ant')
        ->and((new ClaudeProvider)->isConfigured())->toBeTrue()->and(ActivityLog::pluck('details')->join(' '))->not->toContain('sk-ant');
    $this->get(route('settings', ['tab' => 'ai']))->assertOk()->assertSee('A key is saved')->assertDontSee(KEY);
    Livewire::test(AiKeyForm::class)->call('remove');
    expect(AiKey::get())->toBeNull();
});

it('does not save a key that is mistyped or refused', function () {
    useAi([])->keyProblem = 'The AI key was not accepted.';
    $this->actingAs(user('Admin'));
    Livewire::test(AiKeyForm::class)->call('save', 'hello')->assertSee('does not look like')->call('save', KEY)->assertSee('was not saved');
    expect(AiKey::get())->toBeNull();
});

it('tests the AI and explains a problem', function () {
    $this->actingAs(user('Admin'));
    useAi(['required_functions' => ['accounts']]);
    Livewire::test(AiKeyForm::class)->call('test')->assertSee('AI is working');
    useAi(fn () => throw new AiUnavailable('The AI account has no credit left.'));
    Livewire::test(AiKeyForm::class)->call('test')->assertSee('no credit left');
    expect(app(AiGateway::class)->basicModeReason())->toBe('The AI account has no credit left.');
});

it('keeps the AI key and deleting away from HR', function () {
    $c = person('Sara Khan');
    $this->actingAs(user('HR'));
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Turn on AI');
    $this->get(route('candidates'))->assertOk()->assertDontSee('Delete all CVs');
    Livewire::test(AiKeyForm::class)->assertForbidden();
    Livewire::test(Candidates::class)->set('selected', [(string) $c->id])->call('deleteSelected')->assertForbidden();
    Livewire::test(Candidates::class)->call('deleteEverything', 'DELETE')->assertForbidden();
    expect(Candidate::count())->toBe(1);
});

it('uses the model chosen in Settings', function () {
    $this->actingAs(user('Admin'));
    Livewire::test(Settings::class)->call('show', 'ai')->set('aiModel', 'something-else')->call('saveAi')->assertHasErrors('aiModel')->set('aiModel', 'claude-haiku-5-5')->call('saveAi')->assertHasNoErrors();
    expect(AiKey::model('query'))->toBe('claude-haiku-5-5');
    Setting::write('ai_model', '');
    expect(AiKey::model('query'))->toBe(config('cv.ai.model_query'));
});

it('deletes only the selected people and their files', function () {
    twoCvs();
    $this->actingAs(user('Admin'));
    [$gone, $kept] = CvFile::orderBy('id')->get();
    Livewire::test(Candidates::class)->set('selected', [(string) $gone->candidate_id])->call('deleteSelected')->assertSet('selected', []);
    expect(Candidate::pluck('id')->all())->toBe([$kept->candidate_id])->and(CvFile::count())->toBe(1);
    Storage::disk('local')->assertMissing($gone->path)->assertExists($kept->path);
});

it('selects everyone who matches the filters, and forgets the selection when they change', function () {
    twoCvs();
    $this->actingAs(user('Admin'));
    Livewire::test(Candidates::class)->set('name', 'Sana')->call('selectAll')->assertCount('selected', 1)->set('name', '')->assertCount('selected', 0)->call('selectAll')->assertCount('selected', 2);
});

it('deletes everything only after the word DELETE, and allows the same file again', function () {
    twoCvs();
    import(['bad.pdf' => "%PDF-1.4\nbroken"]);
    $this->actingAs($admin = user('Admin'));
    $page = Livewire::test(Candidates::class)->call('deleteEverything', 'yes');
    expect(Candidate::count())->toBe(2);
    $page->call('deleteEverything', 'delete');
    expect([Candidate::count(), CvFile::count(), ImportBatch::count(), DB::table('experiences')->count()])->toBe([0, 0, 0, 0])
        ->and(Storage::disk('local')->allFiles())->toBe([])->and($admin->fresh())->not->toBeNull();
    twoCvs();
    expect(CvFile::where('status', 'ready')->count())->toBe(2);
});

it('deletes one import but keeps people who also came from another', function () {
    $first = twoCvs();
    $other = person('Kept Person');
    $shared = CvFile::where('import_batch_id', $first->id)->first();
    $other->cvFiles()->update(['candidate_id' => $shared->candidate_id]);
    $this->actingAs(user('HR'));
    Livewire::test(ImportReport::class, ['batch' => $first])->call('deleteImport')->assertForbidden();
    $this->actingAs(user('Admin'));
    Livewire::test(ImportReport::class, ['batch' => $first])->call('deleteImport')->assertRedirect(route('upload'));
    expect(ImportBatch::find($first->id))->toBeNull()->and(Candidate::find($shared->candidate_id))->not->toBeNull()->and(CvFile::count())->toBe(1);
    Storage::disk('local')->assertMissing($shared->path);
});

it('deletes from search results and builds a search by clicking', function () {
    twoCvs();
    $this->actingAs(user('Admin'));
    $page = Livewire::test(SearchPage::class)->call('toggleFunction', 'accounts')->assertSee('Ali Raza')->call('setField', 'education', 'Bachelor')->call('setField', 'min_total_years', '2')
        ->assertSee('Clear all')->call('setField', 'education', '')->call('setField', 'min_total_years', '')->call('showTab', 'full')->call('selectAll');
    $n = count($page->get('selected'));
    $page->call('deleteSelected')->assertSet('selected', []);
    expect(Candidate::count())->toBe(2 - $n)->and($n)->toBeGreaterThan(0);
    $page->call('clearAll')->assertSet('query', '')->assertSee('Or choose what you need');
});
