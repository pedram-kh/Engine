<?php

/*
 * PL-4.1 Part 0.1: one simultaneous wrong guess at a sign-in code (PostgreSQL only). Boots the app in its own process, waits on the
 * advisory lock the parent holds, then makes ONE wrong guess through the real PortalCodes::verify and prints the outcome. Only the
 * guess-race test spawns it.
 */

declare(strict_types=1);

use App\Modules\Portal\Features\PortalEnabled;
use App\Modules\Portal\Services\PortalCodes;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

$base = dirname(__DIR__, 2);
require $base.'/vendor/autoload.php';
$app = require $base.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$args = json_decode((string) base64_decode((string) ($argv[1] ?? ''), true), true, 512, JSON_THROW_ON_ERROR);

$database = (string) DB::connection()->getDatabaseName();
if (! str_ends_with($database, '_test')) {
    fwrite(STDOUT, (string) json_encode(['error' => 'refusing a database that is not a throwaway _test database']));
    exit(2);
}

foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, CreatorsScriptsEnabled::NAME, PortalEnabled::NAME] as $flag) {
    Feature::activate($flag);
}
config(['portal.code.min_response_ms' => 0]);

DB::select('select pg_advisory_lock(?)', [(int) $args['barrier']]);
DB::select('select pg_advisory_unlock(?)', [(int) $args['barrier']]);

$person = app(PortalCodes::class)->verify(Request::create('/api/v1/portal/code/verify', 'POST', [], [], [], ['REMOTE_ADDR' => '203.0.113.'.(int) $args['n']]), (string) $args['key'], (string) $args['email'], (string) $args['guess']);
fwrite(STDOUT, (string) json_encode(['signed_in' => $person !== null]));
