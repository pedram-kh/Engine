<?php

declare(strict_types=1);

namespace App\Modules\Ai;

use App\Modules\Ai\Console\CheckAiProvider;
use App\Modules\Ai\Console\PruneAiTexts;
use App\Modules\Ai\Console\SweepAiRuns;
use App\Modules\Ai\Console\TranslateSampleScripts;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Provider\AiProvider;
use App\Modules\Ai\Providers\Anthropic\AnthropicAiProvider;
use App\Modules\Ai\Providers\Fake\FakeAiProvider;
use App\Modules\Ai\Providers\Off\OffAiProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

/** PL-9.1: AI drafts. The one place that chooses the provider; nothing else names the real one (`AiProviderTest`). */
final class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AiProvider::class, static function (Application $app): AiProvider {
            $environment = (string) $app->environment();
            $model = config('integrations.ai.model');
            $key = config('integrations.ai.anthropic.api_key');

            return match (config('integrations.ai.driver')) {
                'fake' => new FakeAiProvider($environment),
                'anthropic' => new AnthropicAiProvider(
                    $app->make(Factory::class),
                    is_string($key) ? $key : null,
                    is_string($model) ? $model : null,
                    $environment,
                    config('integrations.ai.production_route_ruled') === true,
                ),
                default => new OffAiProvider,   // 'off', and any word we do not know
            };
        });
    }

    public function boot(): void
    {
        Feature::define(AiEnabled::NAME, AiEnabled::default());

        $who = static fn (Request $r): string => (string) ($r->user()?->getAuthIdentifier() ?? $r->ip());
        // Plan §4: twenty drafts asked per person per hour, whatever the money allows.
        RateLimiter::for('ai-ask', static fn (Request $r): Limit => Limit::perHour(20)->by('ai-ask:'.$who($r)));
        RateLimiter::for('ai-write', static fn (Request $r): Limit => Limit::perMinute(60)->by('ai-write:'.$who($r)));

        if ($this->app->runningInConsole()) {
            $this->commands([SweepAiRuns::class, PruneAiTexts::class, CheckAiProvider::class, TranslateSampleScripts::class]);
        }
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }
        Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/Routes/api.php');
    }
}
