<?php

declare(strict_types=1);

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\CreatorsScriptsEnabled;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\Pl92Fixtures as X;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1 and 9.2: with `ai_enabled` (or one of the two flags it needs) off, no AI route answers, no job sends anything, nothing is written.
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
            ['{agency}', '{brand}', '{wave}', '{market}', '{run}', '{draft}', '{creator}', '{script}', '{language}'],
            [$w['agency']->ulid, $w['brand']->ulid, $w['wave']->ulid, $w['mk']['SK'], '01HZZZZZZZZZZZZZZZZZZZZZZZ', '01HZZZZZZZZZZZZZZZZZZZZZZZ', $w['slot']->ulid ?? '01HZZZZZZZZZZZZZZZZZZZZZZZ', $w['script']->ulid ?? '01HZZZZZZZZZZZZZZZZZZZZZZZ', 'sk'],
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
    expect(array_column($routes, 0))->toHaveCount(21);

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

it('PL-9.2, one test per route: with a flag it needs off the route answers 404 and nothing is written; with the flags on it answers (control)', function (string $route, int $answers): void {
    Queue::fake();
    $w = X::world();
    $w['script'] = X::written($w);
    [$name, $method, $url] = array_values(array_filter(aiRoutes($w), static fn (array $r): bool => $r[0] === $route))[0];
    $body = ['concept' => $w['concept'], 'speaker' => 'not_said'];
    $flags = [AiEnabled::NAME, StrategyEnabled::NAME, WavesEnabled::NAME, ...(str_contains($name, 'script') || str_contains($name, 'translation') ? [CreatorsScriptsEnabled::NAME] : [])];
    foreach ($flags as $flag) {
        Feature::deactivate($flag);
        $r = S::call($w['admin'], $method, $url, $body);
        expect([$r->getStatusCode(), $r->json('errors.0.code')])->toBe([404, 'not_found'], $flag);
        Feature::activate($flag);
    }
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe(0);
    Queue::assertNothingPushed();

    S::call($w['admin'], $method, $url, $body)->assertStatus($answers);
    expect(AiRun::query()->withoutGlobalScopes()->count())->toBe($method === 'POST' ? 1 : 0);
})->with([
    ['ai.concepts.show', 200], ['ai.concepts.ask', 202], ['ai.new-script.show', 200], ['ai.new-script.ask', 202],
    ['ai.scripts.show', 200], ['ai.scripts.ask', 202], ['ai.translation.show', 200], ['ai.translation.ask', 202],
]);

it('with the scripts switched off a script draft that waits is as if it were not there, and its run ends without sending', function (): void {
    Queue::fake();
    $w = X::world();
    $run = AI::ask($w, $w['new'], X::from($w));
    [$draft] = AI::waiting();
    AI::call($w, 'POST', $w['new'], X::from($w))->assertStatus(202);
    Feature::deactivate(CreatorsScriptsEnabled::NAME);
    AI::call($w, 'GET', 'runs/'.$run->ulid)->assertNotFound();
    AI::call($w, 'PATCH', "drafts/{$draft}", ['hook_1_audio' => 'x'])->assertNotFound();
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$draft]])->assertNotFound();
    AI::call($w, 'POST', 'drafts/throw-away', ['drafts' => [$draft]])->assertNotFound();
    expect(AI::work(X::run())->failure_code)->toBe('switched_off')->and(AI::fake()->requests)->toHaveCount(1);
    Feature::activate(CreatorsScriptsEnabled::NAME);
    AI::call($w, 'GET', 'runs/'.$run->ulid)->assertOk();   // control
    AI::call($w, 'POST', 'drafts/accept', ['drafts' => [$draft]])->assertOk();
});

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
