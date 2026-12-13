<?php

declare(strict_types=1);

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1: with `ai_enabled` (or one of the two flags it needs) off, no AI route answers, no job sends anything, nothing is written.
 */

/** @return list<array{string, string, string}> name, method, url for this world; read from the route table, so a new route is in it at once */
function aiRoutes(array $w): array
{
    $out = [];
    foreach (Route::getRoutes()->getRoutes() as $r) {
        $name = (string) $r->getName();
        if (! str_starts_with($name, 'ai.') && ! str_starts_with($name, 'admin.ai-limits.')) {
            continue;
        }
        $url = '/'.str_replace(
            ['{agency}', '{brand}', '{wave}', '{market}', '{run}', '{draft}'],
            [$w['agency']->ulid, $w['brand']->ulid, $w['wave']->ulid, $w['mk']['SK'], '01HZZZZZZZZZZZZZZZZZZZZZZZ', '01HZZZZZZZZZZZZZZZZZZZZZZZ'],
            $r->uri(),
        );
        $out[] = [$name, $r->methods()[0], $url];
    }

    return $out;
}

function aiStatus(array $w, User $platform, string $name, string $method, string $url): array
{
    $r = str_starts_with($name, 'admin.')
        ? Pl61Current::test()->actingAs($platform, 'web_admin')->json($method, $url, ['scope' => 'run', 'amount_cents' => 1, 'reason' => 'A reason long enough.'])
        : S::call($w['admin'], $method, $url, ['drafts' => ['01HZZZZZZZZZZZZZZZZZZZZZZZ']]);

    return [$r->getStatusCode(), $r->json('errors.0.code')];
}

it('flag off: every AI route answers 404 not_found and writes nothing; flag on: the same calls are answered (positive control)', function (string $flag): void {
    Queue::fake();
    $w = AI::world(limits: false);
    $platform = User::factory()->platformAdmin()->withTwoFactor()->createOne();
    $routes = aiRoutes($w);
    expect(array_column($routes, 0))->toHaveCount(12);

    Feature::deactivate($flag);
    foreach ($routes as [$name, $method, $url]) {
        expect(aiStatus($w, $platform, $name, $method, $url))->toBe([404, 'not_found'], $name);
    }
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(0)->and(AiLimit::query()->count())->toBe(0)->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
    Queue::assertNothingPushed();

    // Control: with the flag on the reading routes and the limit answer, so the 404s above came from the flag.
    Feature::activate($flag);
    $on = [];
    foreach ($routes as [$name, $method, $url]) {
        $on[$name] = aiStatus($w, $platform, $name, $method, $url)[0];
    }
    expect($on['ai.status'])->toBe(200)->and($on['ai.usps.show'])->toBe(200)->and($on['ai.matrix.show'])->toBe(200)
        ->and($on['admin.ai-limits.index'])->toBe(200)->and($on['admin.ai-limits.set'])->toBe(200)->and($on['ai.usps.ask'])->toBe(409);
})->with([AiEnabled::NAME, StrategyEnabled::NAME, WavesEnabled::NAME]);

it('the flag is off until somebody turns it on', function (): void {
    expect(Feature::active(AiEnabled::NAME))->toBeFalse()->and(AiEnabled::active())->toBeFalse();
});

it('a job that was waiting when the flag was turned off sends nothing, costs nothing and ends', function (): void {
    Queue::fake();
    $w = AI::world();
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    expect($run->set_aside_micros)->toBeGreaterThan(0);

    Feature::deactivate(AiEnabled::NAME);
    $ended = AI::work($run);

    expect($ended->state->value)->toBe('failed')->and($ended->failure_code)->toBe('switched_off')->and($ended->cost_micros)->toBe(0)
        ->and(AI::fake()->requests)->toBe([])->and(AiDraft::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('/me says `ai` to agency people and, on the admin side, to a platform admin; never to a creator, and only with the flag on', function (): void {
    $w = AI::world();
    $creator = User::factory()->creator()->createOne();
    $platform = User::factory()->platformAdmin()->withTwoFactor()->createOne();
    $ai = static fn (User $u): mixed => S::call($u, 'GET', '/api/v1/me')->assertOk()->json('data.attributes.features.ai');
    $admin = static fn (): mixed => Pl61Current::test()->actingAs($platform, 'web_admin')->getJson('/api/v1/admin/me')->assertOk()->json('data.attributes.features.ai');
    expect($ai($w['staff']))->toBeTrue()->and($admin())->toBeTrue()->and($ai($creator))->toBeFalse();
    Feature::deactivate(AiEnabled::NAME);
    expect($ai($w['staff']))->toBeFalse()->and($admin())->toBeFalse();
});
