<?php

namespace Tests\Support;

use App\Contracts\AiProvider;
use App\Services\Ai\AiResult;
use Closure;

class FakeAi implements AiProvider
{
    public int $extractCalls = 0;

    public int $queryCalls = 0;

    public array $received = [];

    public string|\Throwable|null $keyProblem = null;

    /** @param list<array|Closure> $answers used in order; the last one repeats */
    public function __construct(private array $answers) {}

    public function isConfigured(): bool
    {
        return true;
    }

    public function checkKey(#[\SensitiveParameter] string $key): ?string
    {
        $this->received[] = $key;

        return $this->keyProblem instanceof \Throwable ? throw $this->keyProblem : $this->keyProblem;
    }

    public function extractCv(string $cvText, array $functions): AiResult
    {
        $this->extractCalls++;

        return $this->answer($cvText);
    }

    public function understandQuery(string $query, array $functions): AiResult
    {
        $this->queryCalls++;

        return $this->answer($query);
    }

    private function answer(string $input): AiResult
    {
        $this->received[] = $input;
        $next = count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];

        return new AiResult($next instanceof Closure ? $next($input) : $next, 'fake', 100, 50);
    }

    public static function cv(array $overrides = []): array
    {
        return [...[
            'full_name' => 'Test Person', 'email' => null, 'phone' => null, 'city' => null, 'current_title' => null, 'summary' => null,
            'experiences' => [], 'skills' => [], 'software' => [], 'education' => [], 'certifications' => [], 'languages' => [],
        ], ...$overrides];
    }
}
