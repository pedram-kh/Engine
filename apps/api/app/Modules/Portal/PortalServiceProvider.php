<?php

declare(strict_types=1);

namespace App\Modules\Portal;

use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Listeners\BlockPortalMailOutsideProduction;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Policies\ClientAccessPolicy;
use Illuminate\Contracts\Foundation\CachesRoutes;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Pennant\Feature;

/** PL-4: the client portal (the brand's own people looking at what the agency shares). */
final class PortalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(ClientPerson::class, ClientAccessPolicy::class);
        Feature::define(PortalEnabled::NAME, PortalEnabled::default());

        // PL-4.1 ruling 10: registered first, always, in every environment (it is a no-op in production).
        Event::listen(MessageSending::class, BlockPortalMailOutsideProduction::class);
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
