<?php

declare(strict_types=1);

use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Strategy\Handoff\HandoffSendService;
use App\Modules\Strategy\Models\FootageSubmission;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-7.1 — lock proofs with TWO real PostgreSQL connections (skipped on SQLite). Each side is a real service call: the test's own
 * connection (HOLD) or a child process (tests/Support/lockproof_child.php, `editing: true`).
 *
 * LOCK ORDER: a claim or an assignment takes wave -> job (never a brief); the footage code takes brief -> submission -> slots -> jobs and
 * never a wave after a job. The two orders cannot cross.
 *
 *   E1 RACE  two editors claim one job at the same moment: one wins, the other is told it is taken
 *   E1 HOLD  a claim holds the job: a second claim waits, then is told it is taken
 *   E2 HOLD  an assignment read the job before a claim committed: it waits, then is refused as stale (never overwrites the claim)
 *   E7 HOLD  Send update holds the brief's jobs: a claim waits, then sees what the update left
 *   E8 RACE  the last two clips approved at the same moment: exactly one job
 *   E10 RACE a re-film and a claim at the same moment: never both (either the claim wins and the re-film is refused, or the reverse)
 */

/** @return array<string, mixed> */
function lp71World(): array
{
    $w = F::sent();
    $store = Pl63Fixtures::fileStore();

    return ['store' => $store] + $w;
}

/** @return array<string, mixed> */
function lp71Job(array $w, string $op, array $more = []): array
{
    // `$more` FIRST: its keys (a different `user_id`) win over the defaults.
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['editor']->id,
        'creator_id' => $w['creator']->id, 'assignment' => $w['assignment']->ulid, 'store_dir' => $w['store']->root()];
}

function lp71Approved(): array
{
    $w = lp71World();
    F::submitAndApprove($w);

    return $w + ['job' => F::job($w)];
}

it('E1 RACE: two editors claim one job at the same moment: exactly one wins, the other is told it is taken', function (): void {
    $w = lp71Approved();
    expect(L::database())->toEndWith('_test');
    $out = L::race([
        lp71Job($w, 'editing_claim', ['job' => $w['job']->ulid]),
        lp71Job($w, 'editing_claim', ['job' => $w['job']->ulid, 'user_id' => $w['editor2']->id]),
    ]);
    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['editing.already_taken', 'ok']);
    $winner = $out[0]['result'] === 'ok' ? $w['editor'] : $w['editor2'];
    expect(F::fresh($w['job'])->editor_user_id)->toBe($winner->id)->and(F::fresh($w['job'])->revision)->toBe(1);
});

it('E1 HOLD: a claim holds the job (uncommitted); a second claim waits for it, then is told it is taken', function (): void {
    $w = lp71Approved();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->claim($w['agency'], $w['editor'], $w['job']->ulid),
        lp71Job($w, 'editing_claim', ['job' => $w['job']->ulid, 'user_id' => $w['editor2']->id]),
    );
    expect($run['waited'])->toBeTrue('the second claim did not wait')->and($run['out']['result'] ?? null)->toBe('editing.already_taken')
        ->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);
});

it('E2 HOLD: an assignment that read revision 0 waits behind a claim, then is refused as stale; the claim stands', function (): void {
    $w = lp71Approved();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->claim($w['agency'], $w['editor'], $w['job']->ulid),
        lp71Job($w, 'editing_assign', ['job' => $w['job']->ulid, 'user_id' => $w['manager']->id, 'editor' => $w['editor2']->ulid, 'revision' => 0]),
    );
    expect($run['waited'])->toBeTrue('the assignment did not wait')->and($run['out']['result'] ?? null)->toBe('editing.stale')
        ->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);
});

it('E7 HOLD: Send update holds the brief\'s jobs; a claim waits, then gets exactly what the update left (ready: ok; on hold: refused)', function (): void {
    $w = lp71Approved();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A better line');
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(HandoffSendService::class)->update($w['brand'], $w['wave'], $w['agency'], $w['admin'], $w['slot']->ulid),
        lp71Job($w, 'editing_claim', ['job' => $w['job']->ulid]),
    );
    $job = F::fresh($w['job']);
    expect($run['waited'])->toBeTrue('the claim did not wait for Send update');
    if (FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $w['brief']->id)->value('state') === FootageSubmission::APPROVED) {
        expect($run['out']['result'] ?? null)->toBe('ok')->and($job->editor_user_id)->toBe($w['editor']->id);
    } else {
        expect($run['out']['result'] ?? null)->toBe('editing.on_hold')->and($job->editor_user_id)->toBeNull()->and($job->state)->toBe(EditingJob::ON_HOLD);
    }
    expect($job->script_version_id)->not->toBe($w['job']->script_version_id);
});

it('E8 RACE: the last two clips approved at the same moment make exactly one job', function (): void {
    $w = lp71World();
    Pl63Fixtures::fillAndSubmit($w);
    $files = array_values(array_filter(Pl63Fixtures::reviewFiles($w), static fn (array $f): bool => $f['clip'] !== null && $f['state'] === 'uploaded'));
    expect(count($files))->toBeGreaterThanOrEqual(2);
    foreach (array_slice($files, 2) as $f) {
        F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$f['clip']['id']}/approve"))->assertOk();
    }
    $out = L::race([
        lp71Job($w, 'footage_approve', ['slot' => $w['slot']->ulid, 'clip' => $files[0]['clip']['id'], 'user_id' => $w['admin']->id]),
        lp71Job($w, 'footage_approve', ['slot' => $w['slot']->ulid, 'clip' => $files[1]['clip']['id'], 'user_id' => $w['admin']->id]),
    ]);
    expect(array_column($out, 'result'))->toBe(['ok', 'ok'])
        ->and(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::APPROVED)
        ->and(F::jobs($w))->toBe(1)
        ->and(DB::table('audit_logs')->where('action', 'editing.job_created')->count())->toBe(1);
});

it('E10 RACE: a re-film and a claim at the same moment never both succeed', function (): void {
    $w = lp71Approved();
    $clip = Pl63Fixtures::reviewFiles($w)[0]['clip']['id'];
    $out = L::race([
        lp71Job($w, 'footage_refilm', ['slot' => $w['slot']->ulid, 'clip' => $clip, 'user_id' => $w['admin']->id]),
        lp71Job($w, 'editing_claim', ['job' => $w['job']->ulid]),
    ]);
    [$refilm, $claim] = [$out[0]['result'] ?? null, $out[1]['result'] ?? null];
    $job = F::fresh($w['job']);
    if ($claim === 'ok') {
        expect($refilm)->toBe('footage.editing_started')->and($job->editor_user_id)->toBe($w['editor']->id)
            ->and(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::APPROVED);
    } else {
        expect($refilm)->toBe('ok')->and($claim)->toBe('editing.on_hold')->and($job->editor_user_id)->toBeNull()->and($job->state)->toBe(EditingJob::ON_HOLD);
    }
});
