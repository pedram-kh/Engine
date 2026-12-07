<?php

declare(strict_types=1);

namespace App\Modules\Editing;

use App\Modules\Editing\Features\EditingEnabled;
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
    }
}
