<?php

declare(strict_types=1);

use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Models\FootageExtra;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-6X.1 Part 0.3 — the 30-extras-a-script cap under two simultaneous starts, with TWO real PostgreSQL connections (skipped on SQLite).
 *
 * WHY THE CAP HOLDS: `FootageExtras::start()` counts the live extras of the script INSIDE the transaction that takes the brief row
 * (`FootageContext::lockedBrief()`, `FOR UPDATE`) and inserts the new row before that transaction ends. Two starts for the same creator
 * and assignment therefore queue on that one row; the second counts after the first's insert is committed.
 *
 *   x1 RACE   29 live, two starts at the same moment: exactly one is accepted, the other gets `footage.extras_limit`; 30 live at the end
 *   x2 HOLD   while another transaction holds the brief row, a start waits for it, then goes through
 */

/** @return array<string, mixed> a sent, acknowledged brief with 29 live extras on its first script, and the file-backed store */
function lpxWorld(int $live = 29): array
{
    $w = F::sent();
    $w['store'] = F::fileStore();
    F::slots($w);
    $script = (string) F::as($w['user'])->getJson(F::creatorUrl($w))->assertOk()->json('data.extras.scripts.0.id');
    $scriptId = (int) DB::table('wave_scripts')->where('ulid', $script)->value('id');
    $submission = F::submission($w);
    for ($i = 0; $i < $live; $i++) {
        DB::table('footage_extras')->insert([
            'ulid' => (string) Str::ulid(), 'agency_id' => $submission->agency_id, 'submission_id' => $submission->id, 'script_id' => $scriptId, 'status' => 'ready', 'kind' => 'photo',
            'container' => 'jpg', 'object_key' => "lpx-{$i}", 'part_size' => 16777216, 'declared_bytes' => 1000, 'actual_bytes' => 1000, 'started_at' => now(), 'last_activity_at' => now(),
            'expires_at' => now()->addDays(7), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $w + ['script_ulid' => $script, 'script_id' => $scriptId];
}

/** @return array<string, mixed> */
function lpxJob(array $w, string $name): array
{
    return ['op' => 'extra_start', 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['user']->id, 'creator_id' => $w['creator']->id,
        'assignment' => $w['assignment']->ulid, 'script' => $w['script_ulid'], 'store_dir' => $w['store']->root(), 'input' => ['size' => 2000, 'filename' => $name, 'mime' => 'image/jpeg']];
}

function lpxLive(array $w): int
{
    return FootageExtra::query()->withoutGlobalScopes()->where('script_id', $w['script_id'])->whereIn('status', FootageExtra::LIVE)->whereNull('removed_at')->count();
}

it('x1 RACE: with 29 live extras, two starts at the same moment: exactly one is accepted, the other is refused, 30 are live', function (): void {
    $w = lpxWorld(FootageLimits::EXTRAS_PER_SCRIPT - 1);
    expect(L::database())->toEndWith('_test')->and(lpxLive($w))->toBe(29);

    $out = L::race([lpxJob($w, 'a.jpg'), lpxJob($w, 'b.jpg')]);

    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['footage.extras_limit', 'ok'], json_encode($out, JSON_THROW_ON_ERROR))->and(lpxLive($w))->toBe(FootageLimits::EXTRAS_PER_SCRIPT);
});

it('x2 HOLD: while another transaction holds the brief row, starting an extra waits for it, then goes through', function (): void {
    $w = lpxWorld(5);
    $run = L::holdAndRun(
        fn () => DB::select('select id from handoff_briefs where id = ? for update', [F::submission($w)->brief_id]),
        lpxJob($w, 'a.jpg'),
    );

    expect($run['waited'])->toBeTrue('the start did not wait for the brief row')->and($run['out']['result'] ?? null)->toBe('ok')->and(lpxLive($w))->toBe(6);
});
