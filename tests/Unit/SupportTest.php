<?php

use App\Models\Candidate;
use App\Models\CvFile;
use App\Services\EducationMatcher;
use App\Services\ScoreCalculator;
use App\Support\DownloadName;
use App\Support\FairUse;
use App\Support\Text;

it('normalises phone numbers', function (string $in, ?string $out) {
    expect(Text::normalisePhone($in))->toBe($out);
})->with([['+92 300 1234567', '923001234567'], ['0300-1234567', '923001234567'], ['0092 300 1234567', '923001234567'], ['+92 (0)300 1234567', '923001234567'], ['07700 900123', '447700900123'], ['12', null]]);

it('removes protected characteristics from searches', function (string $query, string $kind) {
    expect(FairUse::strip($query)[1])->toContain($kind);
})->with([['female accountant', 'gender'], ['accountant age 25-30', 'age'], ['married HR officer', 'marital status'], ['Muslim recruiter', 'religion'], ['HR under 30', 'age'], ['larki accounts ke liye', 'gender'], ['Pakistani nationals only', 'nationality']]);

it('leaves normal searches alone', function (string $query) {
    expect(FairUse::strip($query))->toBe([$query, []]);
})->with(['Accounts, HR and Purchasing, minimum 2 years', 'accounts aur purchasing ka 3 saal experience chahiye', 'Ernst & Young audit background', 'photo editing and Photoshop', 'man management skills']);

it('removes labelled personal lines from CV text', function () {
    expect(FairUse::redact("Sara Khan\nDate of Birth: 1 Jan 1995\nReligion - Islam\nMarital Status Single\nAccounts Officer"))->not->toContain('1995', 'Islam', 'Single')->toContain('Sara Khan', 'Accounts Officer');
});

it('scores only the parts that were asked for', function () {
    $weights = ['functions' => 50, 'years' => 20, 'required_skills' => 15, 'preferred_skills' => 5, 'education' => 5, 'city' => 5];
    $score = fn ($parts) => (new ScoreCalculator)->score($parts, $weights);
    expect($score(['functions' => 1.0, 'years' => null]))->toBe(100)
        ->and($score(['functions' => 0.5]))->toBe(50)
        ->and($score(['functions' => 1.0, 'years' => 0.0]))->toBe(71)
        ->and($score([]))->toBe(0);
});

it('makes safe, unique download names', function () {
    $cv = new CvFile(['mime' => 'application/pdf', 'original_name' => '1782905662266.pdf']);
    $cv->setRelation('candidate', new Candidate(['full_name' => 'Ali ../Raza:', 'current_title' => 'HR / Admin']));
    expect(DownloadName::for($cv))->toBe('Ali .. Raza - HR Admin.pdf');
    $cv->setRelation('candidate', null);
    expect(DownloadName::for($cv))->toBe('1782905662266.pdf');
    $used = [];
    expect([DownloadName::unique('A.pdf', $used), DownloadName::unique('a.pdf', $used), DownloadName::unique('A.pdf', $used)])->toBe(['A.pdf', 'a (2).pdf', 'A (3).pdf']);
});

it('compares education', function (string $wanted, array $has, ?bool $result) {
    expect(EducationMatcher::matches($wanted, $has))->toBe($result);
})->with([['bachelor', ['B.Com'], true], ['bachelor', ['MBA Finance'], true], ['masters', ['BBA'], false], ['MBA', ['MBA (HR)'], true], ['MBA', ['BBA'], false], ['B.Com', ['BCom Punjab University'], true], ['ACCA', ['ACCA Part Qualified'], true], ['degree', [], null], ['bachelor in accounting', ['BS Accounting'], true], ['bachelor in accounting', ['BS Biology'], false]]);
