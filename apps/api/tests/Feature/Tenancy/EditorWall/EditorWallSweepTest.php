<?php

declare(strict_types=1);

use App\Core\Tenancy\EditorRouteRefused;
use App\Core\Tenancy\EditorWall;
use App\Core\Tenancy\EnsureTenancyContext;
use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Models\AgencyFile;
use App\Modules\Boards\Models\Board;
use App\Modules\Boards\Models\BoardAutomation;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\TalentPools\Models\TalentPool;
use Illuminate\Contracts\Routing\UrlRoutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-7.1 — the editor wall, swept over EVERY agency route behind `tenancy.agency` (pl-7-plan.md §3), with REAL rows for every parameter
| the router binds before the wall runs (agency, brand, campaign, assignment, application, creator, board column, card, automation,
| agency file, talent pool), so a 404 from a binding can never pass for the wall's 404.
|
| No controller runs: the `tenancy` middleware (EnsureTenancyContext, the step right after the wall on every agency route, checked
| below) is replaced by a probe that throws. An editor must be stopped BY THE WALL (EditorRouteRefused); an admin of the same agency,
| same URL, must get PAST the wall (the probe): the positive control for every route. Run with `editing_enabled` on and off.
*/

final class Pl71PassedWall extends RuntimeException {}

/** @return array<string, mixed> parameter name => a real row of agency A (and `w`, the fixture world) */
function pl71World(): array
{
    $w = CreatorFixtures::world();
    Pl62Fixtures::allFlags();
    $creator = CreatorFixtures::invitee($w['campaign']);
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $w['campaign']->id)->where('creator_id', $creator->id)->firstOrFail();
    CreatorFixtures::applicant($w['campaign']);
    $application = CampaignApplication::query()->withoutGlobalScopes()->where('campaign_id', $w['campaign']->id)->firstOrFail();
    $board = Board::query()->withoutGlobalScopes()->where('campaign_id', $w['campaign']->id)->firstOrFail();
    $card = BoardCard::query()->withoutGlobalScopes()->where('board_id', $board->id)->firstOrFail();
    $column = BoardColumn::query()->withoutGlobalScopes()->whereKey($card->column_id)->firstOrFail();
    $automation = BoardAutomation::query()->withoutGlobalScopes()->where('board_id', $board->id)->first()
        ?? BoardAutomation::factory()->create(['board_id' => $board->id]);
    $file = AgencyFile::factory()->create(['agency_id' => $w['agency']->id]);
    $pool = TalentPool::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);

    return [
        'w' => $w,
        'agency' => $w['agency'], 'brand' => $w['brand'], 'campaign' => $w['campaign'], 'assignment' => $assignment,
        'application' => $application, 'creator' => $creator, 'column' => $column, 'card' => $card, 'automation' => $automation,
        'file' => $file, 'talentPool' => $pool,
    ];
}

/** Fills a route's URI: a real row's route key for a bound parameter, a well-formed id for the rest (the controller never runs). */
function pl71Url(RoutingRoute $route, array $rows): string
{
    $bound = [];
    foreach ($route->signatureParameters(['subClass' => UrlRoutable::class]) as $p) {
        $bound[] = $p->getName();
    }

    $wheres = $route->wheres;

    return '/'.preg_replace_callback('/\{(\w+)\??\}/', static function (array $m) use ($bound, $rows, $wheres): string {
        $name = $m[1];
        if (in_array($name, $bound, true) || $name === 'agency') {
            if (! isset($rows[$name])) {
                throw new RuntimeException("No fixture row for bound parameter {{$name}}");
            }

            return (string) $rows[$name]->getRouteKey();
        }

        $value = $name === 'number' ? '1' : '01JAAAAAAAAAAAAAAAAAAAAAAA';
        // A route constraint (`whereIn`): take its first allowed value, so the route still matches.
        if (isset($wheres[$name]) && preg_match('/^(?:'.$wheres[$name].')$/', $value) !== 1) {
            $value = explode('|', (string) $wheres[$name])[0];
        }

        return $value;
    }, $route->uri());
}

/** @return list<RoutingRoute> */
function pl71AgencyRoutes(): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (in_array('tenancy.agency', $route->gatherMiddleware(), true)) {
            $out[] = $route;
        }
    }

    return $out;
}

/** Calls one route; returns the class of what stopped it. */
function pl71Hit(User $user, RoutingRoute $route, string $url): string
{
    app(TenancyContext::class)->forget();
    $method = $route->methods()[0];
    try {
        Pl61Current::test()->actingAs($user)->json($method, $url);

        return 'no-exception';
    } catch (Throwable $e) {
        // Laravel's test handler re-throws every 404 as a new NotFoundHttpException carrying the original as "previous"
        // (once per layer of handler), so the wall's own exception is the innermost one.
        while ($e instanceof NotFoundHttpException && $e->getPrevious() !== null) {
            $e = $e->getPrevious();
        }

        return $e::class;
    }
}

dataset('pl71 flag', ['flag on' => [true], 'flag off' => [false]]);

it('every agency route has the tenancy step right after the wall (so the probe sees every route that passes it)', function (): void {
    $routes = pl71AgencyRoutes();
    expect(count($routes))->toBeGreaterThan(0);
    foreach ($routes as $route) {
        $mw = $route->gatherMiddleware();
        $wall = array_search('tenancy.agency', $mw, true);
        $next = array_search('tenancy', $mw, true);
        expect(is_int($wall) && is_int($next) && $next === $wall + 1)->toBeTrue($route->uri());
    }
});

it('refuses an editor AT THE WALL on every agency route not on the allow-list, lets them past it on every listed one, and lets an admin of the same agency past it everywhere (real ids)', function (bool $flagOn): void {
    $rows = pl71World();
    $w = $rows['w'];
    $editor = User::factory()->agencyEditor($w['agency'])->createOne();
    $flagOn ? Feature::activate(EditingEnabled::NAME) : Feature::deactivate(EditingEnabled::NAME);
    expect(EditingEnabled::active())->toBe($flagOn);

    $this->withoutExceptionHandling();
    $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
    app()->instance(EnsureTenancyContext::class, new class
    {
        public function handle(mixed $request, Closure $next): never
        {
            throw new Pl71PassedWall;
        }
    });

    $wrong = [];
    $count = 0;
    $allowed = 0;
    foreach (pl71AgencyRoutes() as $route) {
        $url = pl71Url($route, $rows);
        $count++;
        // PL-7.1 step B: a route NAMED on the allow-list lets the editor through the wall (the route then checks the role itself).
        $listed = in_array($route->getName(), EditorWall::allowedNames(), true);
        $allowed += $listed ? 1 : 0;
        $asEditor = pl71Hit($editor, $route, $url);
        $asAdmin = pl71Hit($w['admin'], $route, $url);
        if ($asEditor !== ($listed ? Pl71PassedWall::class : EditorRouteRefused::class) || $asAdmin !== Pl71PassedWall::class) {
            $wrong[] = implode('|', $route->methods()).' '.$route->uri()." editor={$asEditor} admin={$asAdmin}";
        }
    }

    fwrite(STDERR, "\n[pl71-sweep] flag ".($flagOn ? 'on' : 'off')." routes={$count} allowed={$allowed} wrong=".count($wrong)."\n");
    expect($wrong)->toBe([]);
    expect($count)->toBe(358);   // PL-7.3: 310 + the 11 review and round routes + the walk's reply route (C1); PL-8: + 5 client-batch routes (refused); PL-8 Part 2: + 8 (refused); R.6.9: + 2 previews (refused); PL-8X: + the wave progress read (refused); PL-9.1: + 9 AI draft routes (refused); PL-9.2: + 8 (refused); staging walk C3: + the AI month (refused), Part 4: + 2 releases of held jobs (refused)
    expect($allowed)->toBe(48);   // PL-7.3: 23 + 13 + 12, every one on EditorWall::ALLOWED
})->with('pl71 flag');
