<?php

declare(strict_types=1);

use App\Modules\Ai\Drafting\Asked;
use App\Modules\Ai\Drafting\Place;
use App\Modules\Ai\Enums\AiKind;
use App\Modules\Ai\Models\AiDraft;
use App\Modules\Ai\Models\AiRun;
use App\Modules\Ai\Models\AiUsageMonth;
use App\Modules\Ai\Services\AiLedger;
use App\Modules\Ai\Services\AiRuns;
use App\Modules\Strategy\Models\WaveMatrixCell;
use App\Modules\Strategy\Models\WaveUsp;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\ConceptFixtures as C;
use Tests\Support\LockProof as L;
use Tests\Support\Pl91Fixtures as AI;
use Tests\Support\StrategyFixtures as S;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-9.1 — the spending limit and the drafts, with TWO real PostgreSQL connections (skipped on SQLite). Each side is a real service call: the
 * test's own connection (HOLD) or a child process (tests/Support/lockproof_child.php).
 *
 * LOCK ORDER: the wave's row -> the run's row -> the platform's month -> the agency's month.
 *
 *   L1 HOLD a run of one wave holds the months: a run of ANOTHER wave of the agency waits, then is refused (the agency's limit has room for one)
 *           Twice: as the first run of a month and in a month whose rows are there
 *   L2 RACE two AGENCIES ask at the same moment and the PLATFORM's limit has room for one: one run, one refusal; nothing over the limit.
 *           The first run of the month, so both also try to make the platform's row. Three times, each in a new month.
 *   L3 RACE two people press the same button: one run, both are given it
 *   L4 RACE two workers take the same job: one writes, the cost is counted once
 *   L5 HOLD a person writes a cell: the accepting of its draft waits, then is refused; the person's text stays
 *   L7 HOLD another run has READ the month and not yet written to it: a run waits and then judges by what was written. This is the row lock
 *           itself; in L1 and L2 the making of the row ("insert or ignore") already waits for a run that has written
 *   L6 HOLD the client's approval is being recorded: a request for a draft waits, then is refused
 */

/** @return array<string, mixed> a child job */
function lpAi(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['staff']->id, 'kind' => 'usps'];
}

/** What one USP draft of this world can cost at most; leaves no run and no month behind. */
function lpAiOnce(array $w): int
{
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $once = intdiv(AiRun::query()->withoutGlobalScopes()->sole()->set_aside_micros, 2);
    DB::table('ai_runs')->delete();
    DB::table('ai_usage_months')->delete();

    return $once;
}

it('L1 HOLD: a run holds the months; a run of another wave waits for it, then is refused, and the limit holds', function (bool $monthIsThere): void {
    expect(L::database())->toEndWith('_test');
    $w = AI::world();
    $once = lpAiOnce($w);
    AI::limits(AI::MUCH, $once, AI::MUCH);
    $second = Wave::factory()->forBrand($w['agency']->id, $w['brand']->id)->create();
    if ($monthIsThere) {
        AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => null]);
        AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => $w['agency']->id]);
    }

    $run = L::holdAndRun(
        fn () => app(AiRuns::class)->ask(AiKind::Usps, $w['brand'], $w['wave'], new Place, new Asked, $w['staff']),
        lpAi($w, 'ai_ask', ['wave_id' => $second->id]),
    );
    expect($run['waited'])->toBeTrue('the second run did not wait')->and($run['out']['result'] ?? null)->toBe('ai.budget_used', (string) json_encode($run['out']))
        ->and(AiUsageMonth::query()->where('agency_id', $w['agency']->id)->sole()->reserved_micros)->toBe($once);

    AI::limits(AI::MUCH, 3 * $once, AI::MUCH);   // control: with room for it, the same call starts a run
    expect(L::race([lpAi($w, 'ai_ask', ['wave_id' => $second->id])])[0]['result'] ?? null)->toBe('ok');
})->with(['the first run of a month' => [false], 'a month whose rows are there' => [true]]);

it('L2 RACE: two agencies at the same moment, room for one on the platform: one run, one refusal, nothing over the limit (three times)', function (): void {
    $w = AI::world();
    $w['otherBrand']->update(['description' => 'An invented soap for sensitive hands.', 'name' => 'Example Soap', 'industry' => 'beauty']);
    $other = ['agency' => $w['otherAgency'], 'brand' => $w['otherBrand'], 'wave' => $w['otherWave'], 'staff' => $w['otherAdmin']];
    $once = lpAiOnce($w);
    AI::limits(2 * $once - 1, AI::MUCH, AI::MUCH);

    for ($i = 0; $i < 3; $i++) {
        DB::table('ai_runs')->delete();
        DB::table('ai_usage_months')->delete();
        $out = L::race([lpAi($w, 'ai_ask'), lpAi($other, 'ai_ask')]);
        $results = array_column($out, 'result');
        sort($results);
        expect($results)->toBe(['ai.budget_used', 'ok'], (string) json_encode($out))
            ->and(AiUsageMonth::query()->whereNull('agency_id')->sole()->used())->toBeLessThanOrEqual(2 * $once - 1)
            ->and(AiRun::query()->withoutGlobalScopes()->where('state', 'asked')->count())->toBe(1);
    }
    DB::table('ai_runs')->delete();
    DB::table('ai_usage_months')->delete();
    AI::limits();   // control: with room for both, both start
    expect(array_column(L::race([lpAi($w, 'ai_ask'), lpAi($other, 'ai_ask')]), 'result'))->toBe(['ok', 'ok']);
});

it('L3 RACE: two people press the same button: one run, and both are given it', function (): void {
    $w = AI::world();
    $out = L::race([lpAi($w, 'ai_ask'), lpAi($w, 'ai_ask', ['user_id' => $w['admin']->id])]);
    expect(array_column($out, 'result'))->toBe(['ok', 'ok'], (string) json_encode($out))->and($out[0]['run'])->toBe($out[1]['run'])
        ->and([$out[0]['started'], $out[1]['started']])->toContain(true)->toContain(false)
        ->and(AiRun::query()->withoutGlobalScopes()->count())->toBe(1)->and(DB::table('jobs')->where('queue', 'ai')->count())->toBe(1);
});

it('L4 RACE: two workers take the same job: one writes, the cost is counted once', function (): void {
    $w = AI::world();
    AI::call($w, 'POST', 'usps')->assertStatus(202);
    $run = AiRun::query()->withoutGlobalScopes()->sole();
    $out = L::race([lpAi($w, 'ai_write', ['run_id' => $run->id]), lpAi($w, 'ai_write', ['run_id' => $run->id])]);
    $run->refresh();
    $platform = AiUsageMonth::query()->whereNull('agency_id')->sole();
    expect(array_column($out, 'result'))->toBe(['ok', 'ok'], (string) json_encode($out))->and($run->state->value)->toBe('done')->and($run->attempts)->toBe(1)
        ->and([$platform->reserved_micros, $platform->spent_micros])->toBe([0, $run->cost_micros])
        ->and(AiDraft::query()->withoutGlobalScopes()->distinct()->count('position'))->toBe(AiDraft::query()->withoutGlobalScopes()->count());
});

it('L5 HOLD: a person writes a cell; accepting its draft waits, then is refused, and the person\'s text stays', function (): void {
    $w = AI::world();
    $persona = C::persona($w);
    $usp = C::usp($w);
    $run = AI::ask($w, 'matrix/'.$w['mk']['SK']);
    expect($run->state->value)->toBe('done');
    $drafts = AI::waiting();

    $held = L::holdAndRun(
        fn () => S::call($w['staff'], 'PUT', S::u($w, 'matrix/cells'), ['market' => $w['mk']['SK'], 'cells' => [['persona' => $persona->ulid, 'usp' => $usp->ulid, 'level' => 'support', 'message_line' => 'Mine']]])->assertOk(),
        lpAi($w, 'ai_accept', ['drafts' => $drafts]),
    );
    expect($held['waited'])->toBeTrue('the accepting did not wait')->and($held['out']['result'] ?? null)->toBe('ai.cell_written', (string) json_encode($held['out']))
        ->and(WaveMatrixCell::query()->withoutGlobalScopes()->sole()->message_line)->toBe('Mine')->and(AI::waiting())->toBe($drafts);
});

it('L6 HOLD: the client\'s approval is being recorded; a request for a draft waits, then is refused', function (): void {
    $w = AI::world();
    C::usp($w);
    AI::share($w, 'usps');
    $held = L::holdAndRun(fn () => AI::approve($w, 'usps'), lpAi($w, 'ai_ask'));
    expect($held['waited'])->toBeTrue('the request did not wait')->and($held['out']['result'] ?? null)->toBe('ai.section_approved', (string) json_encode($held['out']))
        ->and(AiRun::query()->withoutGlobalScopes()->count())->toBe(0)->and(WaveUsp::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('L7 HOLD: another run has read the month and not written to it yet; a run waits, and judges by what was written', function (string $which): void {
    $w = AI::world();
    $once = lpAiOnce($w);
    $month = static fn () => AiUsageMonth::query()->where('agency_id', $which === 'platform' ? null : $w['agency']->id);
    AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => null]);
    AiUsageMonth::query()->create(['month' => AiLedger::month(), 'agency_id' => $w['agency']->id]);
    $which === 'platform' ? AI::limits($once, AI::MUCH, AI::MUCH) : AI::limits(AI::MUCH, $once, AI::MUCH);

    $held = L::holdAndRun(
        fn () => $month()->lockForUpdate()->sole(),
        lpAi($w, 'ai_ask'),
        then: fn () => $month()->update(['reserved_micros' => $once]),
    );
    expect($held['waited'])->toBeTrue('the run did not wait')->and($held['out']['result'] ?? null)->toBe('ai.budget_used', (string) json_encode($held['out']))
        ->and($month()->sole()->reserved_micros)->toBe($once);

    $month()->update(['reserved_micros' => 0]);   // control: with nothing written, the same call starts a run
    expect(L::race([lpAi($w, 'ai_ask')])[0]['result'] ?? null)->toBe('ok');
})->with(['platform', 'agency']);
