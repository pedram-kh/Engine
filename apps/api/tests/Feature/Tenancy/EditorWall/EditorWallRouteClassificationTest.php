<?php

declare(strict_types=1);

use App\Core\Tenancy\EditorWall;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class);

/*
| PL-7.1 — the editor wall, machine count (pl-7-plan.md §3). EVERY registered route must have a line in route-classes.php, and its class
| must agree with the route's middleware. A new route without a line turns this file red; so does a line for a route that is gone, an
| agency route not behind `tenancy.agency` that is not one of the named exceptions, and an "allowed for editor" class that is not in
| EditorWall::ALLOWED (or the other way round).
*/

const PL71_CLASSES = ['public', 'personal', 'creator', 'admin_panel', 'client_portal', 'agency_editor_allowed', 'agency_editor_refused'];

/** The one agency route outside `tenancy.agency` that an editor must not reach (admin check inline, 403). */
const PL71_AGENCY_OUTSIDE_TENANCY = ['POST api/v1/agencies/{agency}/creators/invitations/bulk'];

/** @return array<string, string> */
function pl71Classes(): array
{
    /** @var array<string, string> $classes */
    $classes = require __DIR__.'/route-classes.php';

    return $classes;
}

/** @return array<string, RoutingRoute> "METHODS uri" => route */
function pl71Registered(): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $out[implode('|', $route->methods()).' '.$route->uri()] = $route;
    }

    return $out;
}

function pl71HasAuth(RoutingRoute $route): bool
{
    foreach ($route->gatherMiddleware() as $m) {
        if (is_string($m) && str_starts_with($m, 'auth')) {
            return true;
        }
    }

    return false;
}

it('classifies EVERY registered route, and every line names a registered route', function (): void {
    $classes = pl71Classes();
    $registered = pl71Registered();

    $missing = array_values(array_diff(array_keys($registered), array_keys($classes)));
    expect($missing)->toBe([]);

    // Lines for routes that are gone. Test-helper routes exist only where TEST_HELPERS_TOKEN is set (phpunit.xml sets it).
    $gone = array_values(array_diff(array_keys($classes), array_keys($registered)));
    expect($gone)->toBe([]);

    foreach ($classes as $key => $class) {
        expect(in_array($class, PL71_CLASSES, true))->toBeTrue("unknown class {$class} for {$key}");
    }

    // The real counts, printed for the review file.
    $counts = array_count_values($classes);
    ksort($counts);
    fwrite(STDERR, "\n[pl71-route-counts] total=".count($registered).' '.json_encode($counts)."\n");
});

it('agrees with each route\'s middleware: agency classes are exactly the tenancy.agency routes plus the named exceptions', function (): void {
    $classes = pl71Classes();
    foreach (pl71Registered() as $key => $route) {
        $class = $classes[$key] ?? 'unclassified';
        $tenancy = in_array('tenancy.agency', $route->gatherMiddleware(), true);
        $isAgencyClass = str_starts_with($class, 'agency_');

        if ($tenancy) {
            expect($isAgencyClass)->toBeTrue("{$key} passes tenancy.agency but is classed {$class}");
        } elseif ($isAgencyClass) {
            expect(in_array($key, PL71_AGENCY_OUTSIDE_TENANCY, true))->toBeTrue("{$key} is classed {$class} but does not pass tenancy.agency");
        }

        // "allowed" exactly when the route NAME is on the wall's list.
        $listed = in_array($route->getName(), EditorWall::allowedNames(), true);
        expect($class === 'agency_editor_allowed')->toBe($listed, "{$key}: class {$class}, on EditorWall::ALLOWED: ".($listed ? 'yes' : 'no'));

        $uri = $route->uri();
        match ($class) {
            'admin_panel' => expect(str_starts_with($uri, 'api/v1/admin/') || str_starts_with($uri, 'horizon'))->toBeTrue($key),
            'client_portal' => expect(str_starts_with($uri, 'api/v1/portal/'))->toBeTrue($key),
            'creator' => expect(str_starts_with($uri, 'api/v1/creators/me'))->toBeTrue($key),
            'personal' => expect(pl71HasAuth($route))->toBeTrue("{$key} is personal but has no auth middleware"),
            default => null,
        };
    }
});

it('has no route on the editor allow-list that is not an agency route (every listed name exists and passes tenancy.agency)', function (): void {
    $byName = [];
    foreach (pl71Registered() as $route) {
        if ($route->getName() !== null) {
            $byName[$route->getName()] = $route;
        }
    }
    expect(count(EditorWall::allowedNames()))->toBe(count(array_unique(EditorWall::allowedNames())));
    foreach (EditorWall::allowedNames() as $name) {
        expect(isset($byName[$name]))->toBeTrue("EditorWall::ALLOWED names {$name}, which is not a route");
        expect(in_array('tenancy.agency', $byName[$name]->gatherMiddleware(), true))->toBeTrue("{$name} is not an agency route");
    }
});
