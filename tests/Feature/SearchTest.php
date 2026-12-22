<?php

use App\Livewire\SearchPage;
use App\Models\CvFile;
use App\Models\Search;
use App\Services\QueryParser;
use App\Support\Criteria;
use Livewire\Livewire;

it('puts people in the right tabs for ALL and ANY', function () {
    person('All Three', [['Office Manager', ['accounts', 'hr', 'purchasing'], '2020-01', '2023-01']]);
    person('Two Of Three', [['Accountant', ['accounts'], '2020-01', '2021-01'], ['HR Officer', ['hr'], '2021-01', '2022-01']]);
    person('None', [['Writer', ['content_writing'], '2020-01', '2021-01']]);
    CvFile::factory()->create(['status' => 'needs_review', 'original_name' => 'scan.pdf', 'error_message' => 'Almost no text']);
    CvFile::factory()->create(['status' => 'failed', 'original_name' => 'broken.pdf', 'error_message' => 'Damaged']);

    $all = find(['required_functions' => ['accounts', 'hr', 'purchasing']]);
    expect(names($all['full']))->toBe(['All Three'])->and(names($all['partial']))->toBe(['Two Of Three'])->and($all['partial'][0]['missing'])->toBe(['Purchasing'])
        ->and(names($all['check']))->toEqualCanonicalizing(['scan.pdf', 'broken.pdf'])
        ->and($all['counts'])->toMatchArray(['searched' => 5, 'full' => 1, 'partial' => 1, 'check' => 2, 'any_full' => 2]);

    $any = find(['required_functions' => ['accounts', 'hr', 'purchasing'], 'match_mode' => 'any']);
    expect(names($any['full']))->toBe(['All Three', 'Two Of Three'])->and($any['partial'])->toBe([]);
});

it('sends unknown durations to Check manually and short ones to Partial', function () {
    person('Enough', [['Accountant', ['accounts'], '2018-01', '2022-01']]);
    person('Too Short', [['Accountant', ['accounts'], '2021-01', '2022-01']]);
    person('No Dates', [['Accountant', ['accounts']]]);
    foreach ([['min_total_years' => 2], ['min_years_by_function' => ['accounts' => 2]]] as $rule) {
        $r = find(['required_functions' => ['accounts'], ...$rule]);
        expect([names($r['full']), names($r['partial']), names($r['check'])])->toBe([['Enough'], ['Too Short'], ['No Dates']]);
    }
});

it('scores job evidence above a skills list', function () {
    person('Did It', [['Accountant', ['accounts'], '2020-01', '2022-01']]);
    person('Lists It', [['Writer', ['content_writing'], '2020-01', '2022-01']], ['skills' => ['Bookkeeping']]);
    $r = find(['required_functions' => ['accounts']]);
    expect($r['full'][0])->toMatchArray(['name' => 'Did It', 'score' => 100])
        ->and($r['partial'][0])->toMatchArray(['name' => 'Lists It', 'score' => 40, 'missing' => ['Accounts: only named in skills, no job shows it']]);
});

it('matches skills, education and city, and shows what is missing', function () {
    person('Good Fit', [['Accountant', ['accounts'], '2020-01', '2022-01']], ['skills' => ['QuickBooks', 'Xero'], 'city' => 'Lahore', 'education' => ['B.Com']]);
    person('Other City', [['Accountant', ['accounts'], '2020-01', '2022-01']], ['skills' => ['Tally'], 'city' => 'Karachi', 'education' => ['Matric']]);
    $r = find(['required_functions' => ['accounts'], 'required_skills' => ['quickbooks'], 'preferred_skills' => ['Xero'], 'education' => 'bachelor', 'city' => 'Lahore']);
    expect($r['full'][0]['name'])->toBe('Good Fit')->and($r['full'][0]['score'])->toBeGreaterThan(90)
        ->and(implode('|', $r['partial'][0]['missing']))->toContain('quickbooks', 'bachelor', 'Lahore (lives in Karachi)', 'Xero (preferred)');
});

it('gives the same result every time', function () {
    foreach (range(1, 5) as $i) {
        person("P$i", [['Accountant', ['accounts'], '2020-01', '2022-01']]);
    }
    $c = ['required_functions' => ['accounts', 'hr'], 'match_mode' => 'any'];
    expect(find($c))->toBe(find($c));
});

it('understands plain requests without AI', function (string $query, array $expected) {
    $parsed = app(QueryParser::class)->parse($query);
    expect($parsed['mode'])->toBe('basic')->and($parsed['criteria'])->toMatchArray($expected);
})->with([
    ['Need a resource with experience in Accounts, HR and Purchasing, minimum 2 years', ['required_functions' => ['accounts', 'hr', 'purchasing'], 'match_mode' => 'all', 'min_total_years' => 2.0]],
    ['accounts aur purchasing ka 3 saal experience chahiye', ['required_functions' => ['accounts', 'purchasing'], 'match_mode' => 'all', 'min_years_by_function' => ['accounts' => 3.0, 'purchasing' => 3.0]]],
    ['accounts ya hr', ['required_functions' => ['accounts', 'hr'], 'match_mode' => 'any']],
    ['HR or recruitment', ['required_functions' => ['hr', 'recruitment'], 'match_mode' => 'any']],
    ['Accounts/HR/Purchasing', ['required_functions' => ['accounts', 'hr', 'purchasing'], 'match_mode' => 'all']],
    ['Accounts + HR', ['match_mode' => 'all']],
    ['اکاؤنٹس اور خریداری کا ۳ سال تجربہ', ['required_functions' => ['accounts', 'purchasing'], 'match_mode' => 'all', 'min_years_by_function' => ['accounts' => 3.0, 'purchasing' => 3.0]]],
    ['3 years in accounts and 1 year in HR', ['min_years_by_function' => ['accounts' => 3.0, 'hr' => 1.0]]],
    ['accountant with QuickBooks, Xero preferred, MBA, Lahore', ['required_functions' => ['accounts'], 'required_skills' => ['QuickBooks'], 'preferred_skills' => ['Xero'], 'education' => 'MBA', 'city' => 'Lahore']],
    ['do saal ka recruiter', ['required_functions' => ['recruitment'], 'min_total_years' => 2.0]],
    ['social media accounts', ['required_functions' => []]],
]);

it('uses the AI for the query but a fixed rule for ALL and ANY', function () {
    $ai = useAi(['required_functions' => ['accounts', 'hr'], 'match_mode' => 'all', 'min_total_years' => 2, 'min_years_by_function' => [], 'required_skills' => ['female', 'Excel'], 'preferred_skills' => [], 'education' => null, 'city' => null]);
    $parsed = app(QueryParser::class)->parse('female accounts or HR person with Excel, 2 years');
    expect($parsed['mode'])->toBe('ai')->and($parsed['criteria']['match_mode'])->toBe('any')->and($parsed['criteria']['required_skills'])->toBe(['Excel'])
        ->and($parsed['ignored'])->toBe(['gender'])->and($ai->received[0])->not->toContain('female');
});

it('runs from the search page, edits chips and saves', function () {
    person('Sara Khan', [['Accountant', ['accounts'], '2020-01', '2022-01']]);
    person('Zain Malik', [['HR Officer', ['hr'], '2020-01', '2022-01']]);
    $page = Livewire::actingAs(user())->test(SearchPage::class)->set('query', 'female accounts and HR')->call('run')
        ->assertSee('0 full, 2 partial')->assertSee('gender')->assertSee('ANY would give 2 full matches')
        ->call('setMode', 'any')->assertSee('2 full, 0 partial')->assertSee('Sara Khan')
        ->call('removeFunction', 'hr')->assertSee('1 full')->assertDontSee('Zain Malik')
        ->set('saveName', 'Accounts people')->call('save');
    $saved = Search::where('name', 'Accounts people')->first();
    expect($saved->criteria['required_functions'])->toBe(['accounts']);
    person('New Person', [['Accountant', ['accounts'], '2020-01', '2022-01']]);
    $this->get(route('search', ['saved' => $saved->id]))->assertOk()->assertSee('2 full')->assertSee('New Person');
});

it('asks for a description when the box is empty', function () {
    Livewire::actingAs(user())->test(SearchPage::class)->call('run')->assertHasErrors('query');
    expect(Criteria::isEmpty(Criteria::EMPTY))->toBeTrue();
});
