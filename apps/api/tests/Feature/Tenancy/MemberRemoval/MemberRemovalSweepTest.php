<?php

declare(strict_types=1);

use App\Core\Tenancy\EnsureTenancyContext;
use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Agencies\Models\AgencyFile;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Boards\Models\Board;
use App\Modules\Boards\Models\BoardAutomation;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Boards\Models\BoardColumn;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Enums\UserType;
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
| PL-7.1 Part R (ruling R-3): a member removed by a platform admin is refused on EVERY agency route of that agency from their next
| request. Swept over every route behind `tenancy.agency`, with real rows for every bound parameter (so a binding 404 can never pass for
| the membership refusal): a removed admin, manager, staff and editor must each be stopped by the membership check (a plain 404, the
| non-member answer); the agency's remaining, active admin must get past it on the same URL (the positive control for every route).
|
| No controller runs: `tenancy` (EnsureTenancyContext, the step right after `tenancy.agency` on every agency route) is replaced by a
| probe that throws. The removal itself goes through the real admin endpoint.
*/

final class PrPassedMembership extends RuntimeException {}

/** @return array<string, mixed> */
function prWorld(): array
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

function prUrl(RoutingRoute $route, array $rows): string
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
        if (isset($wheres[$name]) && preg_match('/^(?:'.$wheres[$name].')$/', $value) !== 1) {
            $value = explode('|', (string) $wheres[$name])[0];
        }

        return $value;
    }, $route->uri());
}

/** @return list<RoutingRoute> */
function prAgencyRoutes(): array
{
    return array_values(array_filter(
        Route::getRoutes()->getRoutes(),
        static fn (RoutingRoute $r): bool => in_array('tenancy.agency', $r->gatherMiddleware(), true),
    ));
}

/** Calls one route; returns the class of what stopped it (the innermost 404). */
function prHit(User $user, RoutingRoute $route, string $url): string
{
    app(TenancyContext::class)->forget();
    try {
        Pl61Current::test()->actingAs($user)->json($route->methods()[0], $url);

        return 'no-exception';
    } catch (Throwable $e) {
        while ($e instanceof NotFoundHttpException && $e->getPrevious() !== null) {
            $e = $e->getPrevious();
        }

        return $e::class;
    }
}

it('every route that needs an agency context reads the membership first (`tenancy` never without `tenancy.agency`)', function (): void {
    $without = [];
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $mw = $route->gatherMiddleware();
        if (in_array('tenancy', $mw, true) && ! in_array('tenancy.agency', $mw, true)) {
            $without[] = $route->uri();
        }
    }
    expect($without)->toBe([])->and(count(prAgencyRoutes()))->toBeGreaterThan(0);
});

it('a removed admin, manager, staff and editor are each refused on every agency route; the active admin passes everywhere (real ids)', function (): void {
    $rows = prWorld();
    $w = $rows['w'];
    Feature::activate(EditingEnabled::NAME);
    $removed = [
        'admin' => User::factory()->agencyAdmin($w['agency'])->createOne(),
        'manager' => User::factory()->agencyManager($w['agency'])->createOne(),
        'staff' => User::factory()->agencyStaff($w['agency'])->createOne(),
        'editor' => User::factory()->agencyEditor($w['agency'])->createOne(),
    ];
    $platform = User::factory()->createOne(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()]);
    foreach ($removed as $person) {
        Feature::activate(MemberRemovalEnabled::NAME);
        $this->actingAs($platform, 'web_admin')
            ->postJson("/api/v1/admin/agencies/{$w['agency']->ulid}/members/{$person->ulid}/remove", ['reason' => 'Left the agency this week.'])
            ->assertOk();
        app('auth')->shouldUse('web');
        expect(AgencyMembership::query()->where('agency_id', $w['agency']->id)->where('user_id', $person->id)->exists())->toBeFalse();
    }
    Pl62Fixtures::allFlags();
    Feature::activate(EditingEnabled::NAME);

    $this->withoutExceptionHandling();
    $this->withoutMiddleware([ThrottleRequests::class, ThrottleRequestsWithRedis::class]);
    app()->instance(EnsureTenancyContext::class, new class
    {
        public function handle(mixed $request, Closure $next): never
        {
            throw new PrPassedMembership;
        }
    });

    $wrong = [];
    $count = 0;
    foreach (prAgencyRoutes() as $route) {
        $url = prUrl($route, $rows);
        $count++;
        $control = prHit($w['admin'], $route, $url);
        if ($control !== PrPassedMembership::class) {
            $wrong[] = "{$route->uri()} active-admin={$control}";
        }
        foreach ($removed as $role => $person) {
            $got = prHit($person, $route, $url);
            if ($got !== NotFoundHttpException::class) {
                $wrong[] = "{$route->uri()} removed-{$role}={$got}";
            }
        }
    }

    fwrite(STDERR, "\n[pr-sweep] routes={$count} wrong=".count($wrong)."\n");
    expect($wrong)->toBe([])->and($count)->toBe(358);   // PL-7.3: 310 + the 11 review and round routes + the walk's reply route (C1); PL-8: + 5 client-batch routes; PL-8 Part 2: + 8; R.6.9: + 2 previews; PL-8X: + the wave progress read; PL-9.1: + 9 AI draft routes (refused); PL-9.2: + 8 (refused); staging walk C3: + the AI month (refused), Part 4: + 2 releases of held jobs (refused)
});
