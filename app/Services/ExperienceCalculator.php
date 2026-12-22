<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/** Works out durations from dates. Overlapping jobs are counted once; missing dates are "unknown", never zero. */
class ExperienceCalculator
{
    /**
     * @param  iterable<array{start:mixed,end:mixed,current:bool}>  $periods
     * @return array{months:?int, incomplete:bool} months is null when nothing could be dated
     */
    public function calculate(iterable $periods): array
    {
        $now = $this->index(CarbonImmutable::now());
        $ranges = [];
        $incomplete = false;

        foreach ($periods as $p) {
            $start = $this->index($p['start']);
            $end = $p['current'] ? $now : $this->index($p['end']);
            if ($start === null || $end === null || $start > $end || $start > $now) {
                $incomplete = true;

                continue;
            }
            // A job that starts and ends in the same month still counts as one month.
            $ranges[] = [$start, max($start + 1, min($end, $now))];
        }

        if (! $ranges) {
            return ['months' => null, 'incomplete' => $incomplete];
        }

        sort($ranges);
        $months = 0;
        [$from, $to] = array_shift($ranges);
        foreach ($ranges as [$s, $e]) {
            if ($s <= $to) {
                $to = max($to, $e);
            } else {
                $months += $to - $from;
                [$from, $to] = [$s, $e];
            }
        }

        return ['months' => $months + $to - $from, 'incomplete' => $incomplete];
    }

    /** Months since year 0, or null. Accepts a date object or a string starting YYYY-MM. */
    private function index(mixed $date): ?int
    {
        if ($date instanceof DateTimeInterface) {
            return (int) $date->format('Y') * 12 + (int) $date->format('n') - 1;
        }
        if (is_string($date) && preg_match('/^(\d{4})-(\d{2})/', $date, $m)) {
            return (int) $m[1] * 12 + (int) $m[2] - 1;
        }

        return null;
    }
}
