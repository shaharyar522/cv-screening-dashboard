<?php

namespace App\Services;

use App\Exceptions\AiUnavailable;
use App\Exceptions\InvalidAiResponse;
use App\Models\Candidate;
use App\Models\JobFunction;
use App\Models\Skill;
use App\Services\Ai\AiGateway;
use App\Support\Criteria;
use App\Support\FairUse;
use App\Support\FunctionMatcher;
use App\Support\Text;

/** Turns a plain sentence in English, Urdu or Roman Urdu into search criteria. */
class QueryParser
{
    /** Words people type in a search that would be too loose to look for inside CVs. */
    private const QUERY_WORDS = [
        'accounts' => 'accounts?|accounting|accountants?|hisab(?: kitab)?|khata|اکاؤنٹس?|اکاونٹس?|اکاؤنٹنٹ|حساب کتاب',
        'finance' => 'finance|financial|فنانس|مالیات',
        'hr' => 'hr|h\.r\.?|human resources?|ایچ ?آر|انسانی وسائل',
        'recruitment' => 'recruit(?:ment|ers?|ing)|hiring|talent acquisition|bharti|bhartee|بھرتی|ریکروٹمنٹ',
        'purchasing' => 'purchas(?:e|es|ing|er)|procurement|khareedari|kharidari|khareed|خریداری|پرچیزنگ|پروکیورمنٹ',
        'inventory' => 'inventory|stock|store ?keeper|warehouse|godown|انوینٹری|اسٹاک',
        'admin' => 'admin|administration|administrator|ایڈمن|انتظامیہ',
        'sales' => 'sales|sales ?(?:man|person)|farokht|سیلز|فروخت',
        'marketing' => 'marketing|مارکیٹنگ',
        'content_writing' => 'content (?:writing|writers?)|copywrit(?:ing|ers?)|کانٹینٹ رائٹنگ|کانٹینٹ رائٹر',
        'it' => 'information technology|software (?:developers?|engineers?)|web developers?|آئی ٹی',
        'customer_service' => 'customer (?:service|support|care)|call cent(?:re|er)|کسٹمر سروس',
        'operations' => 'operations?|logistics|آپریشنز?',
    ];

    private const NUMBERS = [
        'ek' => 1, 'aik' => 1, 'one' => 1, 'do' => 2, 'two' => 2, 'teen' => 3, 'three' => 3, 'char' => 4, 'chaar' => 4, 'four' => 4, 'panch' => 5, 'paanch' => 5, 'five' => 5,
        'che' => 6, 'chay' => 6, 'six' => 6, 'saat' => 7, 'seven' => 7, 'aath' => 8, 'eight' => 8, 'nau' => 9, 'nine' => 9, 'das' => 10, 'ten' => 10,
        'ایک' => 1, 'دو' => 2, 'تین' => 3, 'چار' => 4, 'پانچ' => 5, 'چھ' => 6, 'سات' => 7, 'آٹھ' => 8, 'نو' => 9, 'دس' => 10,
    ];

    public function __construct(private AiGateway $ai, private FunctionMatcher $matcher) {}

    /** @return array{criteria:array, ignored:list<string>, mode:string} */
    public function parse(string $query): array
    {
        [$text, $ignored] = FairUse::strip(mb_substr($this->westernDigits($query), 0, 1000));
        $mode = 'basic';
        $raw = null;
        $positions = $this->functionPositions($text);

        if ($text !== '') {
            try {
                $functions = JobFunction::orderBy('id')->pluck('name', 'slug')->all();
                $raw = $this->ai->run('query', fn ($p) => $p->understandQuery($text, $functions), [
                    'required_functions' => 'present|array', 'match_mode' => 'required|in:all,any', 'min_total_years' => 'nullable|numeric',
                    'min_years_by_function' => 'present|array', 'required_skills' => 'present|array', 'preferred_skills' => 'present|array',
                    'education' => 'nullable|string', 'city' => 'nullable|string',
                ])->data;
                $mode = 'ai';
            } catch (AiUnavailable|InvalidAiResponse) {
                $raw = null;
            }
        }
        $raw ??= $this->basic($text, $positions);
        // The joining word is a fixed rule, so the same sentence always gives the same mode.
        if (count($positions) > 1) {
            $raw['match_mode'] = $this->matchMode($text, $positions);
        }

        return ['criteria' => Criteria::normalise($raw, array_keys($this->matcher->ids()), $ignored), 'ignored' => $ignored, 'mode' => $mode];
    }

    private function basic(string $text, array $positions): array
    {
        [$total, $byFunction] = $this->years($text, $positions);
        $city = $this->city($text);
        $education = $this->education($text, $city);
        [$required, $preferred] = $this->skills($text, $city);
        $criteria = [
            'required_functions' => array_keys($positions), 'match_mode' => 'all', 'min_total_years' => $total, 'min_years_by_function' => $byFunction,
            'required_skills' => $required, 'preferred_skills' => $preferred, 'education' => $education, 'city' => $city,
        ];

        // A short phrase we do not recognise is searched for as it is.
        if (Criteria::isEmpty($criteria)) {
            $words = trim(preg_replace('/\b(?:need|want|looking|for|find|show|me|a|an|the|with|experience|experienced|chahiye|chaiye|wala|wali|resource|person|candidates?|someone|who|knows?|in|of|jo|ko|ka|ki)\b/iu', ' ', $text));
            $words = trim(preg_replace('/\s+/u', ' ', $words), ' .,?!');
            if ($words !== '' && count(explode(' ', $words)) <= 4) {
                $criteria['required_skills'] = [$words];
            }
        }

        return $criteria;
    }

    /** @return array<string, int> function slug => where it is first named, in reading order */
    private function functionPositions(string $text): array
    {
        $patterns = [];
        $software = array_map('mb_strtolower', config('cv.software'));
        foreach ($this->matcher->terms() as $slug => $terms) {
            // A program name such as "QuickBooks" is a skill to look for, not a request for the whole function.
            $words = array_map(fn ($t) => preg_quote($t, '/'), array_filter($terms, fn ($t) => ! in_array(mb_strtolower($t), $software, true)));
            if (isset(self::QUERY_WORDS[$slug])) {
                $words[] = self::QUERY_WORDS[$slug];
            }
            $patterns[$slug] = $words ? '/(?<![\p{L}\p{N}])(?:'.implode('|', $words).')(?![\p{L}\p{N}])/iu' : null;
        }

        // Blank out phrases like "social media accounts" but keep every position the same.
        $text = preg_replace_callback('/\b(?:social media|client|customer|key)\s+accounts?\b/iu', fn ($m) => str_repeat(' ', strlen($m[0])), $text);
        $confirmed = $this->matcher->find($text);
        $found = [];
        foreach ($patterns as $slug => $pattern) {
            if ($pattern && preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                $word = mb_strtolower($m[0][0]);
                if (in_array($word, ['sourcing', 'screening'], true) && ! isset($confirmed[$slug])) {
                    continue;
                }
                $found[$slug] = $m[0][1];
            }
        }
        if (! isset($found['it']) && isset($patterns['it']) && preg_match('/(?<!\p{L})IT(?!\p{L})/u', $text, $m, PREG_OFFSET_CAPTURE)) {
            $found['it'] = $m[0][1];
        }
        asort($found);

        return $found;
    }

    /** "or" and "ya" mean ANY. "and", "aur", "+", "/" and commas mean ALL. */
    private function matchMode(string $text, array $positions): string
    {
        $between = substr($text, min($positions), max($positions) - min($positions));

        return preg_match('/(?<![\p{L}])(?:or|ya|یا)(?![\p{L}])/iu', $between) ? 'any' : 'all';
    }

    /** @return array{0:?float,1:array<string,float>} */
    private function years(string $text, array $positions): array
    {
        $words = implode('|', array_keys(self::NUMBERS));
        preg_match_all("/(?<![\p{L}\p{N}.])(?<n>\d{1,2}(?:\.\d)?|$words)\s*\+?\s*(?:(?:-|–|to|se)\s*\d{1,2}\s*)?\+?\s*(?:years?|yrs?|saal|سال)(?!\p{L})/iu", $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

        $total = null;
        $byFunction = [];
        foreach ($all as $i => $m) {
            $value = is_numeric($m['n'][0]) ? (float) $m['n'][0] : (float) self::NUMBERS[mb_strtolower($m['n'][0])];
            $start = $m[0][1];
            $end = $start + strlen($m[0][0]);
            $previousEnd = $i ? $all[$i - 1][0][1] + strlen($all[$i - 1][0][0]) : 0;
            $nextStart = $all[$i + 1][0][1] ?? strlen($text);
            $after = substr($text, $end, $nextStart - $end);
            $before = substr($text, $previousEnd, $start - $previousEnd);

            $range = null;
            if (preg_match('/^\s*(?:\'\s*)?(?:of\s+)?(?:\w+\s+)?(?:experience\s+)?(?:in|as|of|with)\s/iu', $after)) { // "3 years in accounts"
                $range = [$end, $end + strcspn($after, '.;')];
            } elseif (preg_match('/(?:\s|^)(?:ka|ki|ke|mein|main|me|میں|کا|کی|کے)\s+(?:kam az kam|kam se kam|minimum|at least|کم از کم)?\s*$/iu', $before)) { // "accounts ka 3 saal"
                $range = [$previousEnd, $start];
            }
            $tied = $range ? array_keys(array_filter($positions, fn ($p) => $p >= $range[0] && $p < $range[1])) : [];
            foreach ($tied as $slug) {
                $byFunction[$slug] = $value;
            }
            if (! $tied) {
                $total = max($total ?? 0, $value);
            }
        }

        return [$total, $byFunction];
    }

    private function city(string $text): ?string
    {
        $cities = [...config('cv.cities'), ...Candidate::whereNotNull('city')->distinct()->limit(500)->pluck('city')];
        usort($cities, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($cities as $city) {
            if (mb_strlen($city) > 2 && Text::hasPhrase($text, $city)) {
                return $city;
            }
        }
        $urdu = ['کراچی' => 'Karachi', 'لاہور' => 'Lahore', 'اسلام آباد' => 'Islamabad', 'راولپنڈی' => 'Rawalpindi', 'فیصل آباد' => 'Faisalabad', 'ملتان' => 'Multan', 'پشاور' => 'Peshawar'];
        foreach ($urdu as $name => $city) {
            if (str_contains($text, $name)) {
                return $city;
            }
        }

        return null;
    }

    private function education(string $text, ?string $city): ?string
    {
        if (! preg_match('/(?<!\p{L})(?:(?i:ph\.?d|masters?(?:\'s)?|bachelors?(?:\'s)?|mba|bba|b\.?\s?com|m\.?\s?com|b\.?sc|m\.?sc|m\.?phil|graduate|intermediate|matric|diploma|acca|cima)|BS|MS|BA|MA|CA)(?!\p{L})(?:\s+degree)?(?:\s+in\s+(\p{L}+))?/u', $text, $m)) {
            return null;
        }

        return isset($m[1]) && $city && str_starts_with(mb_strtolower($city), mb_strtolower($m[1])) ? trim(preg_replace('/\s+in\s+\p{L}+$/u', '', $m[0])) : $m[0];
    }

    /** @return array{0:list<string>,1:list<string>} required and preferred */
    private function skills(string $text, ?string $city): array
    {
        $functionTerms = array_map('mb_strtolower', array_merge(...array_values($this->matcher->terms())));
        // From saved CVs, use only names distinctive enough not to be ordinary words in a sentence.
        $saved = Skill::orderBy('id')->limit(20000)->pluck('name')
            ->filter(fn ($n) => mb_strlen($n) > 2 && Text::skill($n) === $n && (preg_match('/\s/u', $n) || preg_match('/.\p{Lu}|\d/u', $n)) && ! in_array(mb_strtolower($n), $functionTerms, true));

        $found = [];
        foreach (collect(config('cv.software'))->concat($saved)->unique(fn ($n) => mb_strtolower($n))->sortByDesc(fn ($n) => mb_strlen($n)) as $name) {
            $inside = collect($found)->contains(fn ($f) => Text::hasPhrase($f, $name));
            if (! $inside && mb_strtolower($name) !== mb_strtolower((string) $city) && mb_stripos($text, $name) !== false && Text::hasPhrase($text, $name)) {
                $found[] = $name;
            }
        }

        $required = $preferred = [];
        $clauses = preg_split('/[,.;]|\bwith\b|\bbut\b/iu', $text);
        foreach ($found as $name) {
            $clause = collect($clauses)->first(fn ($c) => Text::hasPhrase($c, $name)) ?? $text;
            preg_match('/\b(?:prefer(?:red|ably)?|a plus|bonus|nice to have|behtar|desirable|ho to acha)\b|بہتر/iu', $clause) ? $preferred[] = $name : $required[] = $name;
        }

        return [$required, $preferred];
    }

    private function westernDigits(string $text): string
    {
        return strtr($text, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '،' => ',', '۔' => '.']);
    }
}
