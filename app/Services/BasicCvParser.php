<?php

namespace App\Services;

use App\Support\FunctionMatcher;
use App\Support\Text;

/** Basic mode: reads a CV with patterns and the synonym dictionary, without AI. Same output shape as the AI. */
class BasicCvParser
{
    private const MONTHS = 'jan(?:uary)?|feb(?:ruary)?|mar(?:ch)?|apr(?:il)?|may|june?|july?|aug(?:ust)?|sept?(?:ember)?|oct(?:ober)?|nov(?:ember)?|dec(?:ember)?';

    private const HEADINGS = [
        'experience' => '(?:[\p{L}&]+\s+){0,2}(?:experiences?|employment(?: history| record)?|work history|career history)',
        'education' => '(?:academic|educational)?\s*(?:education|qualifications?|academics?|background)(?:\s+(?:and|&)\s+\w+)?',
        'skills' => '(?:(?:key|technical|core|professional|computer|soft|other)\s+)*(?:skills?|competenc(?:y|ies)|expertise|software)(?:\s+(?:and|&)\s+\w+)?',
        'certifications' => '(?:certifications?|certificates?|courses|trainings?|professional development)(?:\s+(?:and|&)\s+\w+)?',
        'languages' => 'languages?(?:\s+(?:known|skills))?',
        'summary' => '(?:(?:professional|career|personal|executive)\s+)?(?:summary|profile|objectives?|about me|statement)',
        'other' => '(?:references?|hobbies|interests|personal (?:information|details)|projects|achievements|awards|contact(?: details| information)?)',
    ];

    public function __construct(private FunctionMatcher $matcher) {}

    public function parse(string $text): array
    {
        $sections = $this->sections($text);
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
        $experiences = $this->experiences($sections['experience'] ?? null, $text);
        $name = $this->name($lines);

        preg_match('/[\w.+\-]+@[\w\-]+(?:\.[\w\-]+)+/u', $text, $email);
        preg_match('/(?<![\d\/])(?:\+|00)?\(?\d{1,4}\)?(?:[\s.\-()]{0,3}\d){7,12}(?!\d)/', $text, $phone);

        return [
            'full_name' => $name,
            'email' => isset($email[0]) ? mb_strtolower(rtrim($email[0], '.')) : null,
            'phone' => isset($phone[0]) && Text::normalisePhone($phone[0]) ? trim($phone[0]) : null,
            'city' => $this->city($lines),
            'current_title' => $this->title($lines, $name) ?? ($experiences[0]['job_title'] ?? null),
            'summary' => isset($sections['summary']) ? mb_substr(preg_replace('/\s+/u', ' ', trim($sections['summary'])), 0, 400) ?: null : null,
            'experiences' => $experiences,
            'skills' => $this->skills($sections['skills'] ?? ''),
            'software' => $this->software($text),
            'education' => $this->education($sections['education'] ?? $text),
            'certifications' => array_slice($this->list($sections['certifications'] ?? ''), 0, 15),
            'languages' => array_slice($this->list($sections['languages'] ?? ''), 0, 10),
        ];
    }

    /** @return array<string,string> */
    private function sections(string $text): array
    {
        $out = [];
        $current = 'top';
        foreach (explode("\n", $text) as $line) {
            $heading = mb_trim($line, " \t:-–—•*#_|");
            foreach (self::HEADINGS as $key => $pattern) {
                if (mb_strlen($heading) < 45 && preg_match("/^$pattern$/iu", $heading)) {
                    $current = $key;

                    continue 2;
                }
                // "Skills: Excel, QuickBooks" on one line
                if (in_array($key, ['skills', 'languages', 'certifications'], true) && preg_match("/^\W{0,3}$pattern\s*:\s*(.+)$/iu", $line, $m)) {
                    $out[$key] = ($out[$key] ?? '').end($m)."\n";
                    $current = 'top';

                    continue 2;
                }
            }
            $out[$current] = ($out[$current] ?? '').$line."\n";
        }

        return $out;
    }

    private function experiences(?string $section, string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $section ?? $text)), fn ($l) => $l !== ''));
        $named = '(?:\d{1,2}(?:st|nd|rd|th)?[\s.\-]+)?(?:'.self::MONTHS.')[.,\-\'’]*\s*';
        $month = "(?:$named|(?:\d{1,2}[\/.\-]){1,2})?";
        $to = "(?:{$month}(?:19|20)\d{2}|present|current(?:ly)?|now|to date|till date|date|ongoing|continu(?:e|ed|ing))";
        // Some PDFs lose the dash ("July 2024September 2024"), so it may be missing after a named month.
        $range = "/[(\[]?\s*(?|(?<from>{$month}(?:19|20)\d{2})\s*(?:-|–|—|−|to|till|until)\s*(?<to>$to)|(?<from>{$named}(?:19|20)\d{2})[^\p{L}\p{N}]{0,3}(?<to>{$named}(?:19|20)\d{2}|present|current(?:ly)?))\s*[)\]]?/iu";

        $hits = [];
        foreach ($lines as $i => $line) {
            if (preg_match($range, $line, $m)) {
                $hits[] = [$i, $m];
            }
        }

        // Without an "Experience" heading, dated study periods must not become jobs.
        if ($section === null) {
            $near = fn (int $i) => implode("\n", array_slice($lines, max(0, $i - 1), $i > 0 ? 3 : 2));
            $hits = array_values(array_filter($hits, fn ($h) => $this->matcher->find($near($h[0])) !== [] && ! $this->isStudy($near($h[0]))));
        } elseif (! $hits) {
            // In a two-column CV the jobs can end up away from their heading, so look at the whole text.
            $elsewhere = array_filter($this->experiences(null, $text), fn ($job) => $job['start_date'] !== null);
            if ($elsewhere) {
                return array_values($elsewhere);
            }
        }

        $jobs = [];
        $headStarts = [];
        foreach ($hits as [$i, $m]) {
            $rest = mb_trim(str_replace($m[0], ' ', $lines[$i]), " \t,|:-–—•()");
            $title = $rest;
            $headStart = $i;
            if (mb_strlen($rest) < 3) { // The dates are alone on their line: the title is above, or else below.
                $above = $i > 0 && ! $this->looksLikeDuty($lines[$i - 1]) ? $lines[$i - 1] : null;
                $title = $above ?? ($lines[$i + 1] ?? '');
                $headStart = $above !== null ? $i - 1 : $i;
                if ($above !== null && $i > 1 && ! $this->matcher->find($above) && $this->matcher->find($lines[$i - 2]) && ! $this->looksLikeDuty($lines[$i - 2])) {
                    $title = $lines[$i - 2].', '.$above;
                    $headStart = $i - 2;
                }
            } elseif (! $this->matcher->find($rest) && $i > 0 && $this->matcher->find($lines[$i - 1]) && ! $this->looksLikeDuty($lines[$i - 1])) {
                $title = $lines[$i - 1].', '.$rest;
                $headStart = $i - 1;
            }
            $headStarts[] = $headStart;
            $jobs[] = [$i, $title, $m];
        }

        $out = [];
        foreach ($jobs as $n => [$i, $title, $m]) {
            $end = $headStarts[$n + 1] ?? count($lines);
            $duties = array_slice($lines, $i + 1, max(0, $end - $i - 1));
            [$jobTitle, $company] = $this->splitTitle($title);
            $current = ! preg_match('/\d{4}/', $m['to']);
            $out[] = $this->job($jobTitle, $company, $this->date($m['from']), $current ? null : $this->date($m['to']), $current, $duties, $lines[$headStarts[$n]]);
        }
        if ($out) {
            return $out;
        }

        // No dates at all: keep lines that read like job titles, with unknown duration.
        foreach ($section !== null ? $lines : [] as $i => $line) {
            if (mb_strlen($line) < 90 && ! $this->looksLikeDuty($line) && $this->matcher->find($line)) {
                [$jobTitle, $company] = $this->splitTitle($line);
                $out[] = $this->job($jobTitle, $company, null, null, false, array_slice($lines, $i + 1, 6), $line);
                if (count($out) >= 6) {
                    break;
                }
            }
        }

        return $out;
    }

    private function job(string $title, ?string $company, ?string $start, ?string $end, bool $current, array $duties, string $evidence): array
    {
        $functions = array_keys($this->matcher->find($title."\n".implode("\n", $duties)));
        // The duty that shows the most kinds of work is better proof than the job title.
        $proof = collect($duties)->sortByDesc(fn ($d) => count($this->matcher->find($d)))->first();
        if ($proof !== null && $this->matcher->find($proof)) {
            $evidence = mb_ltrim($proof, '•●▪-*–— ');
        }

        return [
            'job_title' => mb_substr($title ?: 'Job title not found', 0, 200),
            'company' => $company ? mb_substr($company, 0, 200) : null,
            'start_date' => $start, 'end_date' => $end, 'is_current' => $current,
            'functions' => $functions ?: ['other'],
            'responsibilities' => array_map(fn ($d) => mb_substr(mb_ltrim($d, '•●▪-*–— '), 0, 250), array_slice($duties, 0, 6)),
            'evidence' => mb_substr($evidence, 0, 250),
        ];
    }

    private function looksLikeDuty(string $line): bool
    {
        return preg_match('/^[•●▪\-*–]/u', $line) === 1 || mb_strlen($line) > 90 || str_ends_with($line, '.');
    }

    private function isStudy(string $line): bool
    {
        return preg_match('/\b(?:university|college|school|bachelor|master|bba|mba|b\.?com|m\.?com|intermediate|matric|degree|diploma)\b/i', $line) === 1;
    }

    private function splitTitle(string $line): array
    {
        $parts = preg_split('/\s*(?:\||,| at | @ | – | — | - )\s*/iu', mb_trim($line, " \t,|:-–—•"), 2);

        return [trim($parts[0]), isset($parts[1]) && trim($parts[1]) !== '' ? mb_trim($parts[1], " \t,|:-–—") : null];
    }

    private function date(string $value): ?string
    {
        if (! preg_match('/(?:19|20)\d{2}/', $value, $year)) {
            return null;
        }
        $month = 1;
        // "04/2020" is month and year; "03/04/2020" is day, month and year.
        if (preg_match('/(?:^|[\/.\-])(\d{1,2})[\/.\-](?:19|20)\d{2}/', trim($value), $m) && $m[1] >= 1 && $m[1] <= 12) {
            $month = (int) $m[1];
        } elseif (preg_match('/(?<![a-z])(?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)/i', $value, $m)) {
            $month = array_search(strtolower($m[0]), ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'], true) + 1;
        }

        return sprintf('%s-%02d', $year[0], $month);
    }

    private function name(array $lines): ?string
    {
        foreach (array_slice($lines, 0, 8) as $line) {
            $line = trim(preg_replace('/^name\s*[:\-]\s*/iu', '', $line));
            if (preg_match('/^\p{L}[\p{L}.\'’\-]*(?:\s+\p{L}[\p{L}.\'’\-]*){1,4}$/u', $line)
                && ! preg_match('/\b(?:curriculum|vitae|resume|cv|profile|summary|objective|contact|address|experience|education|skills|about|personal|details|information)\b/iu', $line)
                && ! $this->matcher->find($line)) {
                return mb_convert_case($line, MB_CASE_TITLE);
            }
        }

        return null;
    }

    private function title(array $lines, ?string $name): ?string
    {
        foreach (array_slice($lines, 0, 8) as $line) {
            if (mb_strlen($line) < 70 && mb_strtolower($line) !== mb_strtolower((string) $name) && ! preg_match('/[@\d]/', $line) && ! $this->looksLikeDuty($line) && $this->matcher->find($line)) {
                return $this->splitTitle($line)[0];
            }
        }

        return null;
    }

    private function city(array $lines): ?string
    {
        $top = implode("\n", array_slice($lines, 0, 15));
        $best = null;
        foreach (config('cv.cities') as $city) {
            if (preg_match(Text::phrasePattern($city), $top, $m, PREG_OFFSET_CAPTURE) && ($best === null || $m[0][1] < $best[1])) {
                $best = [$city, $m[0][1]];
            }
        }

        return $best[0] ?? null;
    }

    private function education(string $section): array
    {
        $out = [];
        foreach (explode("\n", $section) as $line) {
            $line = mb_trim($line, " \t•●▪-*–—");
            if (mb_strlen($line) > 2 && mb_strlen($line) < 200 && EducationMatcher::looksLikeDegree($line)) {
                preg_match_all('/(?:19|20)\d{2}/', $line, $years);
                [$degree, $institute] = $this->splitTitle(trim(preg_replace('/\(?\s*(?:(?:19|20)\d{2}\s*(?:-|–|to)?\s*)+\)?/u', ' ', $line)));
                $out[] = ['degree' => mb_substr($degree, 0, 200), 'institute' => $institute ? mb_substr($institute, 0, 200) : null, 'year' => $years[0] ? end($years[0]) : null];
            }
        }

        return array_slice($out, 0, 8);
    }

    /** @return list<string> the longest name only, so "MS Excel" is not also saved as "Excel" */
    private function software(string $text): array
    {
        $found = [];
        foreach (collect(config('cv.software'))->sortByDesc(fn ($s) => mb_strlen($s)) as $name) {
            if (Text::hasPhrase($text, $name) && ! collect($found)->contains(fn ($f) => Text::hasPhrase($f, $name))) {
                $found[] = $name;
            }
        }

        return $found;
    }

    /** @return list<string> */
    private function skills(string $section): array
    {
        $headings = '/^(?:'.implode('|', self::HEADINGS).'|key achievements|responsibilities|duties)$/iu';

        return array_values(array_unique(array_filter(array_map(Text::skill(...), $this->list($section)), fn ($s) => $s !== null && ! preg_match($headings, $s))));
    }

    /** @return list<string> */
    private function list(string $section): array
    {
        $items = preg_split('/[\n,;|•●▪]+/u', $section);
        $items = array_map(fn ($i) => mb_trim($i, " \t.-*–:"), $items);

        return array_slice(array_values(array_unique(array_filter($items, fn ($i) => mb_strlen($i) > 1 && mb_strlen($i) <= 60))), 0, 40);
    }
}
