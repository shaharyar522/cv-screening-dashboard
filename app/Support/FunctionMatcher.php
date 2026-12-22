<?php

namespace App\Support;

use App\Models\JobFunction;

/** Finds business functions in text using the synonym dictionary. Matches whole words and phrases only. */
class FunctionMatcher
{
    /** Phrases that look like a function but are not, removed before matching. */
    private const NOISE = [
        '/\b(?:social media|client|customer|key|user|email|e-mail|facebook|instagram|google|ads?|adwords|twitter|linkedin|tiktok|youtube|online|corporate)\s+(?:and\s+\w+\s+)?accounts?\b/iu',
        '/\baccounts?\s+(?:on|for|across)\s+(?:social|facebook|instagram|twitter|linkedin|tiktok|youtube)\b/iu',
        '/\b\d+\s*hrs?\b/iu',
        '/\bsales\s+tax\b/iu',
    ];

    /** Words that only count when the text around them shows which meaning applies. */
    private const CONTEXT = [
        'recruitment' => ['words' => ['sourcing', 'screening'], 'needs' => '/\b(?:candidates?|talent|recruit\w*|hiring|hire|resumes?|cvs?|applicants?|interviews?|vacanc\w+|staffing)\b/iu'],
        'purchasing' => ['words' => ['sourcing', 'quotations'], 'needs' => '/\b(?:suppliers?|vendors?|materials?|procure\w*|purchas\w*|goods|products?)\b/iu'],
    ];

    /** @var array<string, list<string>>|null slug => terms */
    private ?array $terms = null;

    /** @var array<int, string>|null */
    private ?array $ids = null;

    /** @return array<string, list<string>> */
    public function terms(): array
    {
        return $this->terms ??= JobFunction::with('synonyms')->orderBy('id')->get()
            ->mapWithKeys(fn ($f) => [$f->slug => $f->synonyms->pluck('term')->sortByDesc(fn ($t) => mb_strlen($t))->values()->all()])->all();
    }

    /** @return array<string, int> slug => id */
    public function ids(): array
    {
        return $this->ids ??= JobFunction::orderBy('id')->pluck('id', 'slug')->all();
    }

    public function forget(): void
    {
        $this->terms = $this->ids = null;
    }

    /** @return array<string, string> function slug => the term that was found */
    public function find(string $text): array
    {
        $text = preg_replace(self::NOISE, ' ', $text);
        $found = [];
        foreach ($this->terms() as $slug => $terms) {
            foreach ($terms as $term) {
                $context = self::CONTEXT[$slug] ?? null;
                if ($context && in_array(mb_strtolower($term), $context['words'], true) && ! preg_match($context['needs'], preg_replace(Text::phrasePattern($term), ' ', $text))) {
                    continue;
                }
                if (Text::hasPhrase($text, $term)) {
                    $found[$slug] = $term;
                    break;
                }
            }
        }
        // "sourcing" may also mean purchasing when suppliers or materials are nearby.
        if (! isset($found['purchasing']) && isset($this->ids()['purchasing']) && Text::hasPhrase($text, 'sourcing') && preg_match(self::CONTEXT['purchasing']['needs'], $text)) {
            $found['purchasing'] = 'sourcing';
        }

        return $found;
    }
}
