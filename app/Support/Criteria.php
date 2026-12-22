<?php

namespace App\Support;

/** The one shape used for search criteria everywhere: AI, basic mode, chips, saved searches and jobs. */
class Criteria
{
    public const EMPTY = [
        'required_functions' => [], 'match_mode' => 'all', 'min_total_years' => null, 'min_years_by_function' => [],
        'required_skills' => [], 'preferred_skills' => [], 'education' => null, 'city' => null,
    ];

    /**
     * Clean untrusted criteria. Protected characteristics are dropped and named in $ignored.
     *
     * @param  list<string>  $slugs  allowed function slugs
     */
    public static function normalise(array $raw, array $slugs, array &$ignored = []): array
    {
        $text = function (mixed $value) use (&$ignored): ?string {
            if (! is_scalar($value) || trim((string) $value) === '') {
                return null;
            }
            [$clean, $found] = FairUse::strip(mb_substr(trim((string) $value), 0, 100));
            $ignored = array_values(array_unique([...$ignored, ...$found]));

            return $found ? null : $clean;
        };
        $list = fn (mixed $values) => collect(is_array($values) ? $values : [])->map($text)->filter()->unique(fn ($v) => mb_strtolower($v))->take(20)->values()->all();
        $years = fn (mixed $v) => is_numeric($v) && $v > 0 ? min(50, round((float) $v, 1)) : null;

        $byFunction = collect(is_array($raw['min_years_by_function'] ?? null) ? $raw['min_years_by_function'] : [])
            ->only($slugs)->map($years)->filter()->all();
        $functions = array_values(array_intersect($slugs, [...(array) ($raw['required_functions'] ?? []), ...array_keys($byFunction)]));
        $required = $list($raw['required_skills'] ?? []);

        return [
            'required_functions' => $functions,
            'match_mode' => ($raw['match_mode'] ?? 'all') === 'any' ? 'any' : 'all',
            'min_total_years' => $years($raw['min_total_years'] ?? null),
            'min_years_by_function' => $byFunction,
            'required_skills' => $required,
            'preferred_skills' => array_values(array_udiff($list($raw['preferred_skills'] ?? []), $required, 'strcasecmp')),
            'education' => $text($raw['education'] ?? null),
            'city' => $text($raw['city'] ?? null),
        ];
    }

    public static function isEmpty(array $criteria): bool
    {
        return ! collect($criteria)->except('match_mode')->filter(fn ($v) => $v !== null && $v !== [])->count();
    }
}
