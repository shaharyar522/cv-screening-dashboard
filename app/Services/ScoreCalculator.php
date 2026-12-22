<?php

namespace App\Services;

/** Turns how well each part matched into a score out of 100. The same input always gives the same score. */
class ScoreCalculator
{
    /** Proof from a real job is worth more than a word in a skills list. */
    public const FROM_JOB = 1.0;

    public const FROM_LIST = 0.4;

    /**
     * @param  array<string, ?float>  $parts  0 to 1 for each part; null when HR did not ask for it
     * @param  array<string, int|float>  $weights
     */
    public function score(array $parts, array $weights): int
    {
        $asked = array_filter($parts, fn ($v) => $v !== null);
        $available = array_sum(array_intersect_key($weights, $asked));
        if ($available <= 0) {
            return 0;
        }
        $points = 0;
        foreach ($asked as $name => $value) {
            $points += ($weights[$name] ?? 0) * max(0, min(1, $value));
        }

        return (int) round($points / $available * 100);
    }
}
