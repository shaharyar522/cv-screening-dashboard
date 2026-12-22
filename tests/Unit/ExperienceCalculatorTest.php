<?php

use App\Services\ExperienceCalculator;
use Carbon\CarbonImmutable;

beforeEach(fn () => CarbonImmutable::setTestNow('2026-01-15'));
afterEach(fn () => CarbonImmutable::setTestNow());

function months(array ...$periods): array
{
    return (new ExperienceCalculator)->calculate(array_map(fn ($p) => ['start' => $p[0], 'end' => $p[1], 'current' => $p[2] ?? false], $periods));
}

it('adds separate jobs', fn () => expect(months(['2018-01', '2019-01'], ['2020-01', '2020-07'])['months'])->toBe(18));
it('counts overlapping jobs once', fn () => expect(months(['2018-01', '2020-01'], ['2019-01', '2021-01'])['months'])->toBe(36));
it('counts a job inside another once', fn () => expect(months(['2018-01', '2022-01'], ['2019-01', '2020-01'])['months'])->toBe(48));
it('counts a current job up to now', fn () => expect(months(['2025-01', null, true])['months'])->toBe(12));
it('gives at least one month', fn () => expect(months(['2020-05', '2020-05'])['months'])->toBe(1));
it('says unknown, not zero, without dates', fn () => expect(months([null, null]))->toBe(['months' => null, 'incomplete' => true]));
it('keeps known time when another job has no dates', fn () => expect(months(['2020-01', '2021-01'], ['2022-01', null]))->toBe(['months' => 12, 'incomplete' => true]));
it('ignores impossible dates', fn () => expect(months(['2022-01', '2020-01']))->toBe(['months' => null, 'incomplete' => true]));
it('does not count future months', fn () => expect(months(['2025-01', '2030-01'])['months'])->toBe(12));
