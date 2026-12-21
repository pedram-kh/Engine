<?php

declare(strict_types=1);

namespace App\Modules\Portal;

use App\Modules\Portal\Console\CheckStorageOrigin;
use App\Modules\Portal\Console\PruneSeenRecords;
use App\Modules\Portal\Console\SweepOnboardingUploads;
use App\Modules\Portal\Events\ClientCodeIssued;
use App\Modules\Portal\Events\ClientPersonInvited;
use App\Modules\Portal\Events\FileRequested;
use App\Modules\Portal\Features\ClientOnboardingEnabled;
use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Listeners\SendClientCode;
use App\Modules\Portal\Listeners\SendClientInvitation;
use App\Modules\Portal\Listeners\SendFileRequestedMail;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\WaveClientShare;
use App\Modules\Portal\Policies\ClientAccessPolicy;
use App\Modules\Portal\Policies\ClientSharingPolicy;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

/** PL-4: the client portal (the brand's own people looking at what the agency shares). */
final class PortalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Auth::provider('portal_people', static fn ($app, array $config) => new EloquentUserProvider($app['hash'], $config['person_model']));

        Gate::policy(ClientPerson::class, ClientAccessPolicy::class);
        Gate::policy(WaveClientShare::class, ClientSharingPolicy::class);
        Feature::define(PortalEnabled::NAME, PortalEnabled::default());
        Feature::define(ClientOnboardingEnabled::NAME, ClientOnboardingEnabled::default());
        if ($this->app->runningInConsole()) {
            $this->commands([CheckStorageOrigin::class, PruneSeenRecords::class, SweepOnboardingUploads::class]);
        }

        Event::listen(ClientPersonInvited::class, SendClientInvitation::class);
        Event::listen(FileRequested::class, SendFileRequestedMail::class);
        Event::listen(ClientCodeIssued::class, SendClientCode::class);
        // PL-5.1 S6: one person's answers, per minute (a person cannot hammer a write; a retry with the same request id is free of effect).
        RateLimiter::for('portal-answers', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(60)->by('portal-answers:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        RateLimiter::for('portal-comments', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(30)->by('portal-comments:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        // Staging walk C1, C14: "I have read this reply", one small write per opened conversation.
        RateLimiter::for('portal-replies-read', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(120)->by('portal-replies-read:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        // PL-6X.1: one person's questionnaire writes (an autosave per field, so a higher ceiling than a comment) and file calls.
        RateLimiter::for('portal-questionnaire', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(240)->by('portal-questionnaire:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        RateLimiter::for('portal-questionnaire-files', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(60)->by('portal-questionnaire-files:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        // PL-6X.2: one person's Team and Files writes. 10 writes a minute is the burst limit; the day limits are counted in the services.
        RateLimiter::for('portal-team-write', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(10)->by('portal-team-write:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        RateLimiter::for('portal-files', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(60)->by('portal-files:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        // PL-8 (plan §4.4): one person's ad play links (a link per video opened; thumbnails come inside the read answers).
        // PL-8 Part 2 (plan §4.4): Submit, 6 a minute per person.
        RateLimiter::for('portal-ads-submit', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(6)->by('portal-ads-submit:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
        RateLimiter::for('portal-ads-media', static function (Request $request): Limit {
            $person = $request->attributes->get('client_person');

            return Limit::perMinute(120)->by('portal-ads-media:'.($person instanceof ClientPerson ? $person->id : $request->ip()));
        });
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
