<?php

declare(strict_types=1);

use App\Modules\Ai\Enums\AiLimitScope;
use App\Modules\Ai\Enums\AiRunState;
use App\Modules\Ai\Models\AiLimit;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Provider\AiProviderFailure;
use App\Modules\Ai\Services\AiLedger;
use App\Modules\Ai\Services\AiMoney;
use App\Modules\Ai\Services\AiRuns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Support\ConceptFixtures;
use Tests\Support\Pl91Fixtures as AI;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-9.1, plan §4: the money. Every amount here is a millionth of a US dollar. The proof with two real connections is in
 * LockProofs/Pl91AiLockProofsTest.
 */

beforeEach(function (): void {
    Queue::fake();
    Sleep::fake();
});

/** @return array{platform: array{int, int}, agency: array{int, int}} reserved and spent */
function ledger(array $w): array
{
    $row = static fn (?int $agency): array => (static fn (?AiUsageMonth $m): array => $m === null ? [0, 0] : [$m->reserved_micros, $m->spent_micros])(
        AiUsageMonth::query()->where('month', AiLedger::month())->when($agency === null, fn ($q) => $q->whereNull('agency_id'), fn ($q) => $q->where('agency_id', $agency))->first(),
    );

    return ['platform' => $row(null), 'agency' => $row($w['agency']->id)];
}

/** What one attempt can cost at most: read from a run that was asked with plenty of room (twice that is set aside). */
function oneAttempt(array $w): int
{
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    $once = intdiv($run->set_aside_micros, 2);
    AiUsageMonth::query()->delete();
    $run->delete();

    return $once;
}

it('no run before all three limits are set: the refusal says "No spending limit is set yet.", leaves only its line, and nothing is sent', function (?int $platform, ?int $agency, ?int $run): void {
    $w = AI::world(limits: false);
    AI::limits($platform, $agency, $run);

    AI::call($w, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.no_limit_set')->assertJsonPath('errors.0.title', 'No spending limit is set yet.');

    $line = AiRun::query()->withoutGlobalScopes()->sole();
    expect($line->state->value)->toBe('refused')->and($line->failure_code)->toBe('no_limit')->and($line->set_aside_micros)->toBe(0)->and($line->cost_micros)->toBe(0);
    expect(ledger($w))->toBe(['platform' => [0, 0], 'agency' => [0, 0]])->and(AI::fake()->requests)->toBe([]);
    Queue::assertNothingPushed();
    AI::call($w, 'GET')->assertOk()->assertJsonPath('data.budget.limit_set', false);

    // Control: with the three set the same press starts a run.
    AI::limits();
    AI::call($w, 'POST', 'usps')->assertStatus(202)->assertJsonPath('data.started', true);
    AI::call($w, 'GET')->assertOk()->assertJsonPath('data.budget.limit_set', true);
})->with([
    'none' => [null, null, null],
    'the platform\'s is missing' => [null, AI::MUCH, AI::MUCH],
    'the agency\'s is missing' => [AI::MUCH, null, AI::MUCH],
    'the run\'s is missing' => [AI::MUCH, AI::MUCH, null],
]);

it('each limit refuses a run that could pass it by one millionth, and allows the run that just fits', function (string $which, string $code, string $logged): void {
    $w = AI::world();
    $once = oneAttempt($w);
    $limits = static fn (int $n): array => ['platform' => AI::MUCH, 'agency' => AI::MUCH, 'run' => AI::MUCH, $which => $n];

    AI::limits(...$limits($once - 1));
    AI::call($w, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', $code);
    expect(AiRun::query()->withoutGlobalScopes()->sole()->failure_code)->toBe($logged)->and(ledger($w))->toBe(['platform' => [0, 0], 'agency' => [0, 0]]);

    AI::limits(...$limits($once));
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    expect(ledger($w))->toBe(['platform' => [$once, 0], 'agency' => [$once, 0]]);
})->with([
    'platform per month' => ['platform', 'ai.budget_used', 'platform_month_used'],
    'agency per month' => ['agency', 'ai.budget_used', 'agency_month_used'],
    'per run' => ['run', 'ai.run_too_expensive', 'run_too_expensive'],
]);

it('a limit of zero is a limit: it stops every run', function (): void {
    $w = AI::world(limits: false);
    AI::limits(0, 0, AI::MUCH);
    AI::call($w, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.budget_used')->assertJsonPath('errors.0.title', 'This month\'s AI budget is used up. You can keep working by hand.');
    AI::call($w, 'GET')->assertJsonPath('data.budget.used_up', true);
});

it('what is set aside by a run that is going counts for the next one', function (): void {
    $w = AI::world();
    $once = oneAttempt($w);
    AI::limits(AI::MUCH, 3 * $once - 1, AI::MUCH);
    ConceptFixtures::usp($w);
    ConceptFixtures::persona($w);

    AI::call($w, 'POST', 'usps')->assertStatus(202);   // keeps back two attempts
    $aside = ledger($w)['agency'][0];
    AI::limits(AI::MUCH, $aside, AI::MUCH);
    AI::call($w, 'POST', 'matrix/'.$w['mk']['SK'])->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.budget_used');
    AI::limits();
    AI::call($w, 'POST', 'matrix/'.$w['mk']['SK'])->assertStatus(202);   // control: the other kind of run may go beside it
});

it('an agency\'s own amount takes the place of the default, higher or lower, for that agency only', function (): void {
    $w = AI::world(limits: false);
    AI::limits(AI::MUCH, 0, AI::MUCH);
    AI::call($w, 'POST', 'usps')->assertStatus(409);
    AiLimit::query()->create(['scope' => AiLimitScope::Agency, 'agency_id' => $w['agency']->id, 'amount_micros' => AI::MUCH]);
    AI::call($w, 'POST', 'usps')->assertStatus(202);

    $other = ['agency' => $w['otherAgency'], 'brand' => $w['otherBrand'], 'wave' => $w['otherWave'], 'staff' => $w['otherAdmin']];
    $w['otherBrand']->update(['description' => 'Another invented brand.']);
    AI::call($other, 'POST', 'usps')->assertStatus(409)->assertJsonPath('errors.0.code', 'ai.budget_used');
});

it('a run that gave drafts: its real cost takes the place of what was set aside, for the platform and the agency', function (): void {
    $w = AI::world();
    $run = AI::ask($w);
    expect($run->state->value)->toBe('done')->and($run->cost_micros)->toBeGreaterThan(0)->toBeLessThan($run->set_aside_micros)
        ->and($run->cost_micros)->toBe(AI::fake()->price()->cost($run->input_tokens, $run->output_tokens))
        ->and(ledger($w))->toBe(['platform' => [0, $run->cost_micros], 'agency' => [0, $run->cost_micros]]);
});

it('a run that failed counts against the platform only; when nobody knows what it cost, the highest possible amount counts', function (): void {
    $w = AI::world();
    $once = oneAttempt($w);
    AI::fake()->then(new AiProviderFailure(AiProviderFailure::TIMEOUT, true, true), new AiProviderFailure(AiProviderFailure::TIMEOUT, true, true));
    $run = AI::ask($w);
    expect($run->state->value)->toBe('failed')->and($run->failure_code)->toBe('provider_timeout')->and($run->attempts)->toBe(2)->and($run->cost_micros)->toBe(2 * $once)
        ->and(ledger($w))->toBe(['platform' => [0, 2 * $once], 'agency' => [0, 0]]);
});

it('a run that ended is not counted twice', function (): void {
    $w = AI::world();
    $run = AI::ask($w);
    $before = ledger($w);
    expect(app(AiRuns::class)->end($run->id, AiRunState::Failed, 'worker_stopped', null))->toBeFalse();
    expect(ledger($w))->toBe($before)->and($run->refresh()->state->value)->toBe('done');
    expect(AI::work($run)->cost_micros)->toBe($run->cost_micros)->and(ledger($w))->toBe($before);   // a second delivery of the job
});

it('months are counted in UTC, and a run that ends in the next month is counted in the month it was asked', function (): void {
    $this->travelTo(Carbon::parse('2027-01-01 00:30:00', 'Europe/Vienna'));   // still December in UTC
    $w = AI::world();
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    expect($run->usage_month)->toBe('2026-12');

    $this->travelTo(Carbon::parse('2027-01-01 00:10:00', 'UTC'));
    $done = AI::work($run);
    expect($done->state->value)->toBe('done')->and(AiUsageMonth::query()->pluck('month')->unique()->all())->toBe(['2026-12'])
        ->and(AiUsageMonth::query()->whereNull('agency_id')->sole()->spent_micros)->toBe($done->cost_micros);
    AI::call($w, 'GET', '', [], $w['admin'])->assertJsonPath('data.budget.used_cents', 0);   // a new month
});

it('from four fifths on the page is told "nearly used", for the agency\'s limit and for the platform\'s; staff see no amount', function (): void {
    $w = AI::world(limits: false);
    AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => $w['agency']->id, 'spent_micros' => 799_999]);
    AI::limits(AI::MUCH, 1_000_000, AI::MUCH);
    AI::call($w, 'GET')->assertJsonPath('data.budget.nearly_used', false);
    AiUsageMonth::query()->update(['spent_micros' => 800_000]);
    AI::call($w, 'GET')->assertJsonPath('data.budget.nearly_used', true)->assertJsonPath('data.budget.used_cents', null)->assertJsonPath('data.budget.limit_cents', null);
    AI::call($w, 'GET', '', [], $w['manager'])->assertJsonPath('data.budget.used_cents', 80)->assertJsonPath('data.budget.limit_cents', 100);

    AiUsageMonth::query()->update(['spent_micros' => 0]);
    AI::call($w, 'GET')->assertJsonPath('data.budget.nearly_used', false);
    AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => null, 'spent_micros' => AI::MUCH]);
    AI::call($w, 'GET')->assertJsonPath('data.budget.nearly_used', false)->assertJsonPath('data.budget.used_up', true);
});

it('money: cents become millionths exactly, and what is shown as used is never less than what was used', function (): void {
    expect(AiMoney::fromCents(1))->toBe(10_000)->and(AiMoney::toCents(0))->toBe(0)->and(AiMoney::toCents(1))->toBe(1)->and(AiMoney::toCents(10_000))->toBe(1)->and(AiMoney::toCents(10_001))->toBe(2);
});

it('one person asks at most twenty times an hour', function (): void {
    $w = AI::world(limits: false);
    for ($i = 0; $i < 20; $i++) {
        AI::call($w, 'POST', 'usps')->assertStatus(409);
    }
    AI::call($w, 'POST', 'usps')->assertStatus(429);
    AI::call($w, 'POST', 'usps', [], $w['manager'])->assertStatus(409);   // control: another person is not stopped
    AI::call($w, 'GET', 'usps')->assertOk();
});
