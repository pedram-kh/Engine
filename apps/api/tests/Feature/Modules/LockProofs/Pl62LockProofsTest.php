<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Creators\Models\Creator;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Models\HandoffBrief;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl62Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-6.2 H9 and H7 — lock proofs with TWO real PostgreSQL connections (skipped on SQLite).
 *
 * LOCK ORDER of the hand-off, one direction only (a lock is only ever taken while holding the ones to its left):
 *     users row (account deletion only, taken first there)  ·  wave  →  slot  →  creator row  →  creator's user row  →  assignment  →  brief
 * Send takes all of them; decline takes wave → slot → assignment → brief (no creator row); acknowledge and the sweeper's claim take
 * the brief row only (the sweeper claims by a unique row, no lock). Erasure locks the `users` row first and then reaches the creator
 * through it, so a send (creator → user) and an erasure (user → creator) would take those two in opposite order if the send locked
 * the user row BEFORE the creator row: the send locks the creator row first, as erasure's reach does.
 *
 *   h9a PROBE   a send holds the wave row and the creator row against a second connection
 *   h9b HOLD    while the creator row is held, a send of ANOTHER brand waits (and then goes through)
 *   h9c RACE    two sends of the same slot: one brief; two brands sending to the same creator: two briefs, no deadlock
 *   h7  RACE    two sweepers at once: every reminder once
 *   h7b RACE    two declines at once: one ending, one audit row
 */

function lp62Send(array $w): array
{
    return ['op' => 'handoff_send', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['admin']->id, 'slot' => $w['slot']->ulid];
}

it('h9a PROBE: a send holds the wave row against a second connection', function (): void {
    $w = F::ready();
    expect(L::database())->toEndWith('_test');

    $waves = L::probeWhile('waves', $w['wave']->id, fn () => F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated());
    expect($waves)->not->toBeEmpty('the send took no wave lock')->and(in_array(false, $waves, true))->toBeFalse();

});

it('h9a PROBE: a send holds the creator row against a second connection', function (): void {
    $w2 = F::ready();
    $creator = L::probeWhile('creators', $w2['creator']->id, fn () => F::as($w2['admin'])->postJson(F::url($w2, $w2['slot']), [])->assertCreated());
    expect($creator)->not->toBeEmpty('the send took no creator-row lock')->and(in_array(false, $creator, true))->toBeFalse('a second connection was not refused while the send held the creator row');
});

it('h9a PROBE: a send holds the creator\'s user row too (the order deletion and erasure take: user first)', function (): void {
    $w3 = F::ready();
    $user = L::probeWhile('users', $w3['creator']->user_id, fn () => F::as($w3['admin'])->postJson(F::url($w3, $w3['slot']), [])->assertCreated());
    expect($user)->not->toBeEmpty('the send took no lock on the creator\'s user row')->and(in_array(false, $user, true))->toBeFalse('a second connection was not refused while the send held the user row');
});

it('h9b HOLD: while another transaction holds the creator row, a send waits for it, then goes through', function (): void {
    $w = F::ready();

    $run = L::holdAndRun(
        fn () => DB::select('select id from creators where id = ? for update', [$w['creator']->id]),
        lp62Send($w),
    );

    expect($run['waited'])->toBeTrue('the send did not wait for the creator row')
        ->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('h9c RACE: two sends of one slot at the same moment make one brief (the other is refused plainly)', function (): void {
    $w = F::ready();

    $out = L::race([lp62Send($w), lp62Send($w)]);

    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['handoff.already_sent', 'ok'])
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe(1);
});

it('h9c RACE: two BRANDS sending to the same creator at the same moment both go through, with no deadlock', function (): void {
    $a = F::ready();
    $b = F::ready([], [], $a['creator']);

    $out = L::race([lp62Send($a), lp62Send($b)]);

    expect(array_column($out, 'result'))->toBe(['ok', 'ok'])
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('h7 RACE: two sweepers at the same moment send every reminder once', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $now = CarbonImmutable::parse($brief->ack_due_on->toDateString().' 09:00:00', 'UTC')->subDay()->toIso8601String();
    $job = ['op' => 'handoff_sweep', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'user_id' => $w['admin']->id, 'now' => $now];

    $out = L::race([$job, $job]);

    expect(array_column($out, 'result'))->toBe(['ok', 'ok'])
        ->and(array_sum(array_column($out, 'sent')))->toBe(1, 'the reminder went out more than once')
        ->and(Notification::query()->where('type', 'handoff.reminder_sent')->count())->toBe(1)
        ->and(DB::table('handoff_brief_reminders')->count())->toBe(1);
});

it('h7b RACE: two declines at the same moment end the assignment once', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $job = ['op' => 'handoff_decline', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['creator']->user_id, 'creator_id' => $w['creator']->id, 'assignment' => $w['assignment']->ulid, 'reason' => 'Not available after all.'];

    $out = L::race([$job, $job]);

    expect(array_column($out, 'result'))->toBe(['ok', 'ok'])
        ->and(AuditLog::query()->where('action', 'handoff.brief_declined')->count())->toBe(1)
        ->and(DB::table('creator_availability_blocks')->where('assignment_id', $w['assignment']->id)->count())->toBe(0);
});
