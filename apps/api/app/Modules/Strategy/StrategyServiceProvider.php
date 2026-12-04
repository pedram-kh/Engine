<?php

declare(strict_types=1);

namespace App\Modules\Strategy;

use App\Modules\Campaigns\Events\AssignmentTransitioned;
use App\Modules\Strategy\Console\SweepFootage;
use App\Modules\Strategy\Console\SweepHandoff;
use App\Modules\Strategy\Console\SweepPendingConceptImages;
use App\Modules\Strategy\Console\SweepPendingScriptImages;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\S3FootageStorage;
use App\Modules\Strategy\Listeners\ReconcileWaveTrackerOnAssignmentChange;
use App\Modules\Strategy\Models\WaveClientAnswer;
use App\Modules\Strategy\Models\WaveClientComment;
use App\Modules\Strategy\Models\WaveConcept;
use App\Modules\Strategy\Models\WaveConceptDecision;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveConceptLink;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WavePersona;
use App\Modules\Strategy\Models\WavePersonaAngle;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveStrategyNote;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Strategy\Policies\WaveConceptPolicy;
use App\Modules\Strategy\Policies\WaveStrategyPolicy;
use App\Modules\Strategy\Services\ClientActivityNotifier;
use App\Modules\Strategy\Services\ClientAnswerService;
use App\Modules\Strategy\Services\ClientCommentService;
use App\Modules\Strategy\Services\StrategyWaveMarketGuard;
use App\Modules\Strategy\Services\StrategyWaveState;
use App\Modules\Waves\Contracts\WaveMarketGuard;
use App\Modules\Waves\Contracts\WaveStrategyState;
use App\Modules\Waves\Models\Wave;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

final class StrategyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Bound whether or not the flag is on: a wave edit that removes a market with personas is refused either way.
        $this->app->bind(WaveMarketGuard::class, StrategyWaveMarketGuard::class);
        // PL-2.5: what the tracker and the wave edit may ask of Strategy; inert while the flag is OFF.
        $this->app->bind(WaveStrategyState::class, StrategyWaveState::class);
        // PL-6.3: footage goes straight to the media disk's store; tests replace this with an in-memory store.
        $this->app->bind(FootageStorage::class, S3FootageStorage::class);
    }

    public function boot(): void
    {
        Feature::define(StrategyEnabled::NAME, StrategyEnabled::default());
        Feature::define(CreatorsScriptsEnabled::NAME, CreatorsScriptsEnabled::default());
        Feature::define(HandoffEnabled::NAME, HandoffEnabled::default());
        Gate::policy(WaveUsp::class, WaveStrategyPolicy::class);
        Gate::policy(WavePersona::class, WaveStrategyPolicy::class);
        Gate::policy(WavePersonaAngle::class, WaveStrategyPolicy::class);
        Gate::policy(WaveStrategyNote::class, WaveStrategyPolicy::class);
        Gate::policy(WaveClientComment::class, WaveStrategyPolicy::class);
        Gate::policy(WaveCreator::class, WaveStrategyPolicy::class);
        Gate::policy(WaveScript::class, WaveStrategyPolicy::class);
        Gate::policy(WaveConcept::class, WaveConceptPolicy::class);
        Gate::policy(WaveConceptImage::class, WaveConceptPolicy::class);
        Gate::policy(WaveConceptLink::class, WaveConceptPolicy::class);
        Gate::policy(WaveConceptDecision::class, WaveConceptPolicy::class);
        // PL-3.1: the one listener on a path every campaign runs; six binding conditions, see the class.
        Event::listen(AssignmentTransitioned::class, [ReconcileWaveTrackerOnAssignmentChange::class, 'handle']);
        if ($this->app->runningInConsole()) {
            $this->commands([SweepPendingConceptImages::class, SweepPendingScriptImages::class, SweepHandoff::class, SweepFootage::class]);
        }
        // PL-5.1 S10: after a commit, tell the agency (the listeners never fail the write: each is wrapped where it runs). The
        // lists are static, so a provider that boots twice in one process (tests build many apps) forgets before it registers.
        ClientAnswerService::forgetListeners();
        ClientCommentService::forgetListeners();
        ClientAnswerService::afterCommit(static fn (WaveClientAnswer $a, Wave $w, bool $written) => $written ? app(ClientActivityNotifier::class)->answered($a, $w) : null);
        ClientAnswerService::afterCardNotMoved(static fn (WaveClientAnswer $a, Wave $w, string $code) => app(ClientActivityNotifier::class)->cardNotMoved($a, $w, $code));
        ClientCommentService::afterCommit(static fn (WaveClientComment $c, Wave $w) => app(ClientActivityNotifier::class)->commented($c, $w));
        // PL-5.1 S8: an agency user's comment writes, per minute.
        // PL-6.3: footage. Signing parts is the busy one (a 2 GB video is 128 parts); a link to a clip is rare and deliberate.
        RateLimiter::for('footage-parts', static fn (Request $r): Limit => Limit::perMinute(240)->by('footage-parts:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('footage-write', static fn (Request $r): Limit => Limit::perMinute(60)->by('footage-write:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('footage-link', static fn (Request $r): Limit => Limit::perMinute(30)->by('footage-link:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        RateLimiter::for('agency-comments', static fn (Request $r): Limit => Limit::perMinute(60)->by('agency-comments:'.($r->user()?->getAuthIdentifier() ?? $r->ip())));
        $this->registerRoutes();
    }

    private function registerRoutes(): void
    {
        if ($this->app instanceof CachesRoutes && $this->app->routesAreCached()) {
            return;
        }

        Route::middleware('api')
            ->prefix('api/v1')
            ->group(__DIR__.'/Routes/api.php');
    }
}
