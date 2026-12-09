<?php

declare(strict_types=1);

namespace App\Modules\Editing;

use App\Modules\Editing\Console\SweepEditingUploads;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Features\EditingEnabled;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

/**
 * PL-7: video editing (editors, jobs, final ads, review). See docs/reviews/pl-7-plan.md.
 */
final class EditingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Feature::define(EditingEnabled::NAME, EditingEnabled::default());
        Feature::define(ClientAdReviewEnabled::NAME, ClientAdReviewEnabled::default());   // PL-8

        // PL-7.1 (plan §2): messages are where a person creates rows freely (30 a minute and 500 a day each); claim, assign, notes, due
        // dates and the spec are deliberate writes (60 a minute); starting a kit upload, 20 an hour. Parts and links reuse `footage-*`.
        RateLimiter::for('editing-comments', static fn (Request $r): array => [
            Limit::perMinute(30)->by('editing-comments:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
            Limit::perDay(500)->by('editing-comments-day:'.($r->user()?->getAuthIdentifier() ?? $r->ip())),
        ]);
        RateLimiter::for('editing-write', static fn (Request $r): Limit => Limit::perMinute(60)->by('editing-write:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('editing-kit', static fn (Request $r): Limit => Limit::perHour(20)->by('editing-kit:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));

        if ($this->app->runningInConsole()) {
            $this->commands([SweepEditingUploads::class]);   // PL-7.2
        }

        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }
        Route::middleware('api')->prefix('api/v1')->group(__DIR__.'/Routes/api.php');
    }
}
