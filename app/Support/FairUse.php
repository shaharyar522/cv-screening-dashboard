<?php

namespace App\Support;

/** Personal characteristics that must never be extracted, searched, scored or ranked on. */
class FairUse
{
    private const TERMS = [
        'gender' => 'males?|females?|gender|man(?! management)|men|woman|women|ladies|lady|girls?|boys?|gents?|larka|larki|larke|aurat|mard|khatoon|khawateen|عورت|مرد|لڑکا|لڑکی|خاتون|خواتین',
        'age' => 'aged?|age limit|years? old|(?<!& )(?<!and )young|date of birth|dob|umar|umr|saal ki umar|jawan|عمر|under \d{2}|below \d{2} years?(?! of experience)',
        'religion' => 'religion|muslims?|christians?|hindus?|sikhs?|jewish|sunni|shia|non-muslims?|mazhab|مذہب|مسلمان',
        'marital status' => 'marital status|married|unmarried|divorced|widow(?:ed)?|shadi ?shuda|ghair shadi ?shuda|kunwar[ai]|شادی شدہ',
        'ethnicity' => 'ethnicity|race|caste|punjabi(?! language)|pathan|pashtun|sindhi(?! language)|baloch|muhajir|zaat',
        'disability' => 'disabilit(?:y|ies)|disabled|handicapped|mazoor|معذور',
        'photo' => 'photo(?! ?edit)|photograph|good[- ]?looking|beautiful|handsome|khoobsurat|smart looking',
        'nationality' => 'nationality|nationals?|citizens?|citizenship|pakistani|indian|british|bangladeshi',
    ];

    /**
     * Remove protected characteristics from a search.
     *
     * @return array{0:string,1:list<string>} clean text, and the characteristics that were ignored
     */
    public static function strip(string $text): array
    {
        $found = [];
        // "between 25 and 30 years old", "age 25-30", "25 saal umar"
        $text = preg_replace_callback('/\b(?:(?:age|aged|umar|umr)\D{0,12})(\d{2})(?:\s*(?:-|–|to|and|se)\s*\d{2})?(?:\s*(?:years?|saal))?|\b\d{2}(?:\s*(?:-|–|to|and|se)\s*\d{2})?\s*(?:years? old|saal (?:ki )?(?:umar|umr))/iu', function () use (&$found) {
            $found[] = 'age';

            return ' ';
        }, $text);
        foreach (self::TERMS as $name => $pattern) {
            $text = preg_replace("/(?<![\p{L}\p{N}])(?:$pattern)(?![\p{L}\p{N}])/iu", ' ', $text, -1, $count);
            if ($count) {
                $found[] = $name;
            }
        }

        return [trim(preg_replace('/\s+/u', ' ', $text)), array_values(array_unique($found))];
    }

    public static function isProtected(string $term): bool
    {
        return self::strip($term)[1] !== [];
    }

    /** Drop labelled personal lines, such as "Date of Birth: ...", before a CV is analysed. */
    public static function redact(string $cvText): string
    {
        return preg_replace('/^[^\S\n]*\W{0,3}(?:date of birth|d\.?o\.?b\.?|birth ?date|age|gender|sex|religion|marital status|nationality|ethnicity|caste|disabilit(?:y|ies))\s*[:\-–].*$|^[^\S\n]*\W{0,3}(?:date of birth|marital status)\b.{0,60}$/imu', '', $cvText);
    }
}
