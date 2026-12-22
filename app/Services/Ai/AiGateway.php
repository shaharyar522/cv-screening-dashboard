<?php

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Exceptions\AiUnavailable;
use App\Exceptions\InvalidAiResponse;
use App\Models\AiUsage;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Decides whether AI can be used right now, checks its answers and records tokens. */
class AiGateway
{
    public function __construct(private AiProvider $provider) {}

    public function isOn(): bool
    {
        return $this->provider->isConfigured() && Setting::read('ai_enabled');
    }

    public function isAvailable(): bool
    {
        return $this->isOn() && ! Cache::has('ai.down');
    }

    /** Why the app is in Basic mode, or null when AI is working. */
    public function basicModeReason(): ?string
    {
        return match (true) {
            ! $this->provider->isConfigured() => 'No AI key is set.',
            ! Setting::read('ai_enabled') => 'AI is switched off in Settings.',
            Cache::has('ai.down') => (string) Cache::get('ai.down'),
            default => null,
        };
    }

    /**
     * @param  callable(AiProvider): AiResult  $call
     * @param  array  $rules  Validation rules for the answer
     */
    public function run(string $purpose, callable $call, array $rules): AiResult
    {
        if (! $this->isAvailable()) {
            throw new AiUnavailable($this->basicModeReason() ?? '');
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                $result = $call($this->provider);
                AiUsage::create(['purpose' => $purpose, 'model' => $result->model, 'input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens, 'created_at' => now()]);
                if (validator($result->data, $rules)->fails()) {
                    throw new InvalidAiResponse('AI answer did not match the expected structure.');
                }

                return $result;
            } catch (InvalidAiResponse $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            } catch (AiUnavailable $e) {
                // Pause AI briefly so hundreds of queued CVs do not each wait for a dead service.
                Cache::put('ai.down', $e->getMessage(), now()->addMinutes(2));
                Log::warning('AI unavailable', ['reason' => $e->getMessage()]);
                throw $e;
            }
        }
    }
}
