<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiLimitChange;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\StrategyEnabled;
use App\Modules\Waves\Features\WavesEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Ruling Q2 of 2026-12-13: the AI limits are settings a platform admin changes with a reason, recorded like a feature flag. None stands in
 * the code, in the configuration or in a migration.
 */

const LIMITS_URL = '/api/v1/admin/ai-limits';

/** The one platform admin of a test. */
function limitsPlatform(): User
{
    return User::query()->where('type', UserType::PlatformAdmin->value)->first() ?? User::factory()->platformAdmin()->withTwoFactor()->createOne();
}

beforeEach(function (): void {
    foreach ([WavesEnabled::NAME, StrategyEnabled::NAME, AiEnabled::NAME] as $flag) {
        Feature::activate($flag);
    }
});

it('a fresh database holds no limit, and the page says so with empty values', function (): void {
    expect(AiLimit::query()->count())->toBe(0);
    $r = $this->actingAs(limitsPlatform(), 'web_admin')->getJson(LIMITS_URL)->assertOk();
    expect($r->json('data.limits'))->toBe(['platform_cents' => null, 'agency_default_cents' => null, 'run_cents' => null])
        ->and($r->json('data.used_cents'))->toBe(0)->and($r->json('data.agencies'))->toBe([])->and($r->json('data.changes'))->toBe([])
        ->and($r->json('data.provider.name'))->toBe('fake');
});

it('no spending limit and no suggested amount stands in the configuration or in the module\'s code', function (): void {
    expect(array_keys((array) config('integrations.ai')))->toBe(['driver', 'model', 'production_route_ruled', 'anthropic']);
    foreach (glob(app_path('Modules/Ai/Http/Controllers/*.php')) ?: [] as $file) {
        expect((string) file_get_contents($file))->not->toMatch('/suggest(ed)?_(cents|amount)/');
    }
    // Control: the response really carries no such key either.
    $body = (string) $this->actingAs(limitsPlatform(), 'web_admin')->getJson(LIMITS_URL)->getContent();
    expect($body)->toContain('platform_cents');
    AI::lacks($body, 'suggest');
});

it('sets each of the three platform-wide limits and an agency\'s own, with a reason, a history line and an audit row; changing one keeps the old amount', function (): void {
    $agency = Agency::factory()->createOne(['name' => 'Agency Example']);
    $set = fn (array $body) => $this->actingAs(limitsPlatform(), 'web_admin')->putJson(LIMITS_URL, $body + ['reason' => 'For the first walk.']);

    $set(['scope' => 'platform', 'amount_cents' => 12_345])->assertOk();
    $set(['scope' => 'agency_default', 'amount_cents' => 678])->assertOk();
    $set(['scope' => 'run', 'amount_cents' => 9])->assertOk();
    $set(['scope' => 'agency', 'agency' => $agency->ulid, 'amount_cents' => 0])->assertOk();
    $r = $set(['scope' => 'platform', 'amount_cents' => 20_000])->assertOk();

    expect($r->json('data.limits'))->toBe(['platform_cents' => 20_000, 'agency_default_cents' => 678, 'run_cents' => 9])
        ->and($r->json('data.agencies'))->toBe([['id' => $agency->ulid, 'name' => 'Agency Example', 'own_cents' => 0, 'used_cents' => 0]])
        ->and($r->json('data.changes.0.old_cents'))->toBe(12_345)->and($r->json('data.changes.0.new_cents'))->toBe(20_000)
        ->and($r->json('data.changes.0.reason'))->toBe('For the first walk.')->and($r->json('data.changes'))->toHaveCount(5);
    expect(AiLimit::query()->count())->toBe(4)->and(AiLimit::query()->where('scope', 'platform')->value('amount_micros'))->toBe(200_000_000);

    $audit = AuditLog::query()->where('action', 'ai_limit.set')->orderByDesc('id')->firstOrFail();
    expect($audit->reason)->toBe('For the first walk.')->and($audit->actor_id)->toBe(limitsPlatform()->id)
        ->and((array) $audit->metadata)->toEqual(['limit_scope' => 'platform', 'old_micros' => 123_450_000, 'new_micros' => 200_000_000]);
    expect(AuditLog::query()->where('action', 'ai_limit.set')->count())->toBe(5)
        ->and(AuditLog::query()->where('action', 'ai_limit.set')->where('agency_id', $agency->id)->count())->toBe(1);
});

it('takes an agency\'s own amount away again, with a reason; there is nothing to take away twice', function (): void {
    $agency = Agency::factory()->createOne();
    $this->actingAs(limitsPlatform(), 'web_admin')->putJson(LIMITS_URL, ['scope' => 'agency', 'agency' => $agency->ulid, 'amount_cents' => 500, 'reason' => 'A bigger client.'])->assertOk();
    $url = LIMITS_URL.'/agencies/'.$agency->ulid;

    $this->deleteJson($url, ['reason' => 'short'])->assertStatus(422);
    expect(AiLimit::query()->count())->toBe(1);
    $this->deleteJson($url, ['reason' => 'The contract ended.'])->assertOk()->assertJsonPath('data.agencies', []);
    expect(AiLimit::query()->count())->toBe(0)->and(AiLimitChange::query()->latest('id')->firstOrFail()->new_micros)->toBeNull()
        ->and(AuditLog::query()->where('action', 'ai_limit.removed')->sole()->reason)->toBe('The contract ended.');
    $this->deleteJson($url, ['reason' => 'The contract ended.'])->assertNotFound()->assertJsonPath('errors.0.code', 'ai.limit_not_set');
});

it('refuses a limit without a reason, with a wrong scope, below zero, as a text, or with an agency in the wrong place, and writes nothing', function (array $body): void {
    $agency = Agency::factory()->createOne();
    if (($body['agency'] ?? null) === 'real') {
        $body['agency'] = $agency->ulid;
    }
    $this->actingAs(limitsPlatform(), 'web_admin')->putJson(LIMITS_URL, $body)->assertStatus(422);
    expect(AiLimit::query()->count())->toBe(0)->and(AiLimitChange::query()->count())->toBe(0)->and(AuditLog::query()->where('action', 'like', 'ai_limit.%')->count())->toBe(0);
})->with([
    'no reason' => [['scope' => 'run', 'amount_cents' => 50]],
    'a reason of spaces' => [['scope' => 'run', 'amount_cents' => 50, 'reason' => '                    ']],
    'a reason too short' => [['scope' => 'run', 'amount_cents' => 50, 'reason' => 'because']],
    'unknown scope' => [['scope' => 'week', 'amount_cents' => 50, 'reason' => 'A reason long enough.']],
    'below zero' => [['scope' => 'run', 'amount_cents' => -1, 'reason' => 'A reason long enough.']],
    'a text' => [['scope' => 'run', 'amount_cents' => '50', 'reason' => 'A reason long enough.']],
    'a fraction' => [['scope' => 'run', 'amount_cents' => 0.5, 'reason' => 'A reason long enough.']],
    'a slip of the keyboard' => [['scope' => 'run', 'amount_cents' => 100_000_001, 'reason' => 'A reason long enough.']],
    'agency scope without an agency' => [['scope' => 'agency', 'amount_cents' => 50, 'reason' => 'A reason long enough.']],
    'an agency with another scope' => [['scope' => 'run', 'agency' => 'real', 'amount_cents' => 50, 'reason' => 'A reason long enough.']],
]);

it('only a platform admin reads or sets a limit', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->withTwoFactor()->createOne();   // with 2FA, so the refusal is this page's own
    $creator = User::factory()->creator()->withTwoFactor()->createOne();
    $body = ['scope' => 'run', 'amount_cents' => 50, 'reason' => 'A reason long enough.'];

    $this->getJson(LIMITS_URL)->assertUnauthorized();
    foreach ([$admin, $creator] as $user) {
        app('auth')->forgetGuards();
        expect($this->actingAs($user, 'web')->getJson(LIMITS_URL)->getStatusCode())->toBeIn([401, 403]);
        app('auth')->forgetGuards();
        $this->actingAs($user, 'web_admin')->getJson(LIMITS_URL)->assertForbidden();
        $this->putJson(LIMITS_URL, $body)->assertForbidden();
        $this->deleteJson(LIMITS_URL.'/agencies/'.$agency->ulid, ['reason' => 'A reason long enough.'])->assertForbidden();
    }
    expect(AiLimit::query()->count())->toBe(0);
    // Control.
    app('auth')->forgetGuards();
    $this->actingAs(limitsPlatform(), 'web_admin')->putJson(LIMITS_URL, $body)->assertOk();
    expect(AiLimit::query()->count())->toBe(1);
});
