<?php

namespace App\Support;

class Text
{
    /** Clean extracted text: valid UTF-8, no control characters, tidy spaces, line breaks kept. */
    public static function clean(string $text): string
    {
        $text = mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        $text = strtr($text, ["\r\n" => "\n", "\r" => "\n", "\f" => "\n", "\u{A0}" => ' ', "\u{AD}" => '', "\u{200B}" => '', "\u{FEFF}" => '', 'ﬁ' => 'fi', 'ﬂ' => 'fl', 'ﬀ' => 'ff', 'ﬃ' => 'ffi', 'ﬄ' => 'ffl']);
        $text = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text);
        $text = preg_replace('/ ?\n ?/u', "\n", $text);

        return trim(preg_replace('/\n{3,}/u', "\n\n", $text));
    }

    /** For comparing a quote with the CV: case, whitespace and typographic quotes and dashes do not matter. */
    public static function comparable(string $text): string
    {
        $text = strtr(self::clean($text), ['’' => "'", '‘' => "'", '“' => '"', '”' => '"', '–' => '-', '—' => '-', '•' => '', '●' => '', '▪' => '']);

        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }

    /** Does $text contain $term as whole words? Spaces in the term match any whitespace. */
    public static function hasPhrase(string $text, string $term): bool
    {
        return preg_match(self::phrasePattern($term), $text) === 1;
    }

    public static function phrasePattern(string $term): string
    {
        $body = implode('\s+', array_map(fn ($w) => preg_quote($w, '/'), preg_split('/\s+/u', trim($term))));

        return '/(?<![\p{L}\p{N}])'.$body.'(?![\p{L}\p{N}])/iu';
    }

    public static function normalisePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        $digits = preg_replace('/^00/', '', $digits);
        if (preg_match('/^(92|44)0(\d{10})$/', $digits, $m)) { // +92 (0) 300 ...
            $digits = $m[1].$m[2];
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '03')) {
            $digits = '92'.substr($digits, 1);
        } elseif (strlen($digits) === 11 && $digits[0] === '0') {
            $digits = '44'.substr($digits, 1);
        }

        return strlen($digits) >= 7 && strlen($digits) <= 15 ? $digits : null;
    }

    public static function months(?int $months): string
    {
        if ($months === null) {
            return 'Duration unknown';
        }
        [$y, $m] = [intdiv($months, 12), $months % 12];
        $parts = array_filter([$y ? $y.' '.($y === 1 ? 'year' : 'years') : null, $m ? $m.' '.($m === 1 ? 'month' : 'months') : null]);

        return $parts ? implode(' ', $parts) : 'Less than a month';
    }

    /** A tidy skill name, or null for things that are not skills, such as dates and "2 years". */
    public static function skill(string $value): ?string
    {
        $value = preg_replace('/[\p{Co}\p{Cf}\p{Cc}]+/u', ' ', self::clean($value));
        $value = preg_replace('/^(?:tools?|software|skills?|others?)\s*:\s*/iu', '', trim($value));
        if (substr_count($value, '(') !== substr_count($value, ')')) {
            $value = str_contains($value, '(') ? explode('(', $value)[0] : str_replace(')', '', $value);
        }
        $value = preg_replace('/^[^\p{L}\p{N}(.]+|[^\p{L}\p{N})+#\p{M}]+$/u', '', $value);
        $value = trim(preg_replace('/\s+/u', ' ', $value));
        $month = '(?:jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?)';
        $notSkill = "/^(?:\P{L}*|\(.*\)|(?:\d+\s*\+?\s*)?(?:years?|months?|saal)|(?:$month|present|current|ongoing)?[\s\W\d]*(?:$month|present|current|ongoing)?[\s\W\d]*)$/iu";

        return $value === '' || mb_strlen($value) < 2 && ! in_array($value, ['C', 'R'], true) || preg_match($notSkill, $value) ? null : $value;
    }
}
