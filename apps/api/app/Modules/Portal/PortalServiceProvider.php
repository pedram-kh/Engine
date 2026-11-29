<?php

declare(strict_types=1);

namespace App\Modules\Portal;

use App\Modules\Portal\Listeners\BlockPortalMailOutsideProduction;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** PL-4: the client portal (the brand's own people looking at what the agency shares). */
final class PortalServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // PL-4.1 ruling 10: registered first, always, in every environment (it is a no-op in production).
        Event::listen(MessageSending::class, BlockPortalMailOutsideProduction::class);
    }
}
