<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Support\Facades\DB;

/**
 * PL-6X.1 ruling 13: where the staging seed and its clean-up may run. Production: never. Local: only when the person says `--force-local`.
 * The databases named "catalyst" and "catalyst_demo" are never touched, whatever the environment. Any other environment (staging, testing)
 * is allowed. Returns the reason to refuse, or null.
 */
final class StagingGuard
{
    public static function refusal(bool $forceLocal): ?string
    {
        $env = (string) app()->environment();
        if ($env === 'production') {
            return 'This command never runs in production.';
        }
        if ($env === 'local' && ! $forceLocal) {
            return 'This command refuses the local environment unless you pass --force-local.';
        }
        if (in_array(DB::connection()->getDatabaseName(), ['catalyst', 'catalyst_demo'], true)) {
            return 'This command never runs against the databases named "catalyst" or "catalyst_demo".';
        }

        return null;
    }
}
