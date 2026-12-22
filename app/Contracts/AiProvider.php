<?php

namespace App\Contracts;

use App\Services\Ai\AiResult;

/**
 * Add another AI company by implementing this and binding it in AppServiceProvider.
 *
 * Both calls throw AiUnavailable when the service cannot be used,
 * and InvalidAiResponse when it answers with something unusable.
 */
interface AiProvider
{
    public function isConfigured(): bool;

    /** Free check of a key before it is saved. Returns what is wrong, or null when the key is accepted. */
    public function checkKey(#[\SensitiveParameter] string $key): ?string;

    /** @param array<string,string> $functions slug => name */
    public function extractCv(string $cvText, array $functions): AiResult;

    /** @param array<string,string> $functions slug => name */
    public function understandQuery(string $query, array $functions): AiResult;
}
