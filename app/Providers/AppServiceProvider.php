<?php

namespace App\Providers;

use App\Contracts\AiProvider;
use App\Services\Ai\AiGateway;
use App\Services\Ai\ClaudeProvider;
use App\Support\FunctionMatcher;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiProvider::class, ClaudeProvider::class);
        // Scoped, so a queue worker picks up dictionary changes on its next job.
        $this->app->scoped(FunctionMatcher::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Basic mode does no outside calls, so it needs no limit.
        RateLimiter::for('ai', fn () => app(AiGateway::class)->isAvailable() ? Limit::perMinute(max(1, config('cv.ai.per_minute')))->by('ai') : Limit::none());
    }
}
