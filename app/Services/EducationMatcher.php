<?php

namespace App\Services;

use App\Support\Text;

/** Compares a requested education with the education written in a CV. */
class EducationMatcher
{
    private const LEVELS = [
        5 => 'ph\.?\s?d\.?|doctorate',
        4 => 'masters?(?:\'s)?|postgraduate|m\.?\s?phil\.?|mba|m\.?\s?com\.?|m\.?\s?sc\.?|m\.?\s?a\.?|m\.?s\.?|llm|acca|aca|fca|cima',
        3 => 'bachelors?(?:\'s)?|graduat(?:e|ion)|undergraduate|bba|b\.?\s?com\.?|b\.?\s?sc\.?|b\.?\s?a\.?|b\.?s\.?|b\.?\s?tech\.?|b\.?\s?e\.?|llb|bscs|bsit|degree',
        2 => 'intermediate|f\.?\s?sc\.?|f\.?a\.?|i\.?\s?com\.?|ics|a[- ]?levels?|hssc|dae|diploma',
        1 => 'matric(?:ulation)?|ssc|o[- ]?levels?|gcses?',
    ];

    /** Words that ask for a level rather than one particular degree. */
    private const GENERIC = '/(?<!\p{L})(?:bachelors?(?:\'s)?|masters?(?:\'s)?|graduat(?:e|ion)|postgraduate|degree|intermediate|matric(?:ulation)?|ph\.?d\.?|doctorate|in|of|or|higher|above|minimum|at least|holder|level|qualification|education)(?!\p{L})/iu';

    public static function level(string $text): ?int
    {
        foreach (self::LEVELS as $level => $pattern) {
            if (preg_match("/(?<![\p{L}\p{N}])(?:$pattern)(?![\p{L}\p{N}])/iu", $text)) {
                return $level;
            }
        }

        return null;
    }

    public static function looksLikeDegree(string $line): bool
    {
        // Short forms such as "MA" or "BE" must be capitals here, or ordinary words would match.
        return preg_match('/(?<!\p{L})(?:(?i:ph\.?d|masters?|bachelors?|mba|bba|b\.?\s?com|m\.?\s?com|b\.?\s?sc|m\.?\s?sc|m\.?\s?phil|intermediate|f\.?\s?sc|i\.?\s?com|matric(?:ulation)?|diploma|llb|acca|cima|a[- ]levels?|o[- ]levels?)|BS|MS|BA|MA|FA|ICS|BSCS|BSIT|SSC|HSSC|DAE|GCSE)(?!\p{L})/u', $line) === 1;
    }

    /** @param list<string> $entries degrees and certifications. Null means the CV gives no education. */
    public static function matches(string $wanted, array $entries): ?bool
    {
        if (! $entries) {
            return null;
        }
        $level = self::level($wanted);
        $field = trim(preg_replace(['/[.\']/u', '/\s+/u'], ['', ' '], preg_replace(self::GENERIC, ' ', $wanted)));

        foreach ($entries as $entry) {
            $plain = str_replace(['.', "'"], '', $entry);
            $fieldOk = $field === '' || collect(explode(' ', $field))->every(fn ($word) => Text::hasPhrase($plain, trim($word, ',')));
            $generic = preg_match(self::GENERIC, $wanted) === 1;
            $levelOk = ! $generic || $level === null || (self::level($entry) ?? 0) >= $level;
            if ($fieldOk && $levelOk) {
                return true;
            }
        }

        return false;
    }
}
