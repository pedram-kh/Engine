<?php

declare(strict_types=1);

use App\Modules\Ai\Features\AiEnabled;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Services\AiLedger;
use App\Modules\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\StrategyFixtures as S;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Staging walk C3: the ask box holds no amount for anybody; the month's amount is a line in Settings, for the agency's admin.
 */

/**
 * @param  array<string, mixed>  $w
 * @return TestResponse<Response>
 */
function aiUsage(array $w, User $who): TestResponse
{
    return S::call($who, 'GET', "/api/v1/agencies/{$w['agency']->ulid}/ai/usage");
}

it('the ask box says only whether the month is nearly used or used up: exact fields, for the admin too', function (): void {
    $w = AI::world(limits: false);
    AI::limits(AI::MUCH, 1_000_000, AI::MUCH);
    AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => $w['agency']->id, 'spent_micros' => 800_000]);
    foreach (['admin', 'manager', 'staff'] as $role) {
        expect(AI::call($w, 'GET', '', [], $w[$role])->assertOk()->json('data.budget'))->toBe(['limit_set' => true, 'nearly_used' => true, 'used_up' => false], $role);
    }
});

it('the admin reads the month\'s amount and the limit; a manager and staff are refused, another agency\'s admin finds nothing', function (): void {
    $w = AI::world(limits: false);
    AI::limits(AI::MUCH, 1_000_000, AI::MUCH);
    AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => $w['agency']->id, 'spent_micros' => 800_000]);

    expect(aiUsage($w, $w['admin'])->assertOk()->json('data'))->toBe(['limit_set' => true, 'nearly_used' => true, 'used_up' => false, 'used_cents' => 80, 'limit_cents' => 100]);
    aiUsage($w, $w['manager'])->assertForbidden();
    aiUsage($w, $w['staff'])->assertForbidden();
    expect(aiUsage($w, $w['otherAdmin'])->getStatusCode())->toBeIn([403, 404]);
    aiUsage($w, User::factory()->agencyEditor($w['agency'])->createOne())->assertNotFound();

    Feature::deactivate(AiEnabled::NAME);
    aiUsage($w, $w['admin'])->assertNotFound();
});

it('before a limit is set the admin reads what was used and no limit', function (): void {
    $w = AI::world(limits: false);
    expect(aiUsage($w, $w['admin'])->assertOk()->json('data'))->toBe(['limit_set' => false, 'nearly_used' => false, 'used_up' => false, 'used_cents' => 0, 'limit_cents' => null]);
});
