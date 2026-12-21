<?php

declare(strict_types=1);

use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * Staging walk, part 4: a held job given out by two people at once, with TWO real PostgreSQL connections (skipped on SQLite). Release,
 * Release all and assign take wave -> job, like every editing write, so one waits for the other.
 */

/** @return array<string, mixed> a world with a HELD job and a store both sides read */
function holdWorld(): array
{
    $w = F::sent();
    $w = ['store' => Pl63Fixtures::fileStore()] + $w;
    F::submitAndApprove($w, held: true);

    return $w + ['job' => F::job($w)];
}

/** @return array<string, mixed> */
function holdSide(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['manager']->id,
        'job' => $w['job']->ulid, 'revision' => 0, 'store_dir' => $w['store']->root()];
}

function holdRows(string $action): int
{
    return DB::table('audit_logs')->where('action', $action)->count();
}

it('RACE: one releases and one assigns at the same moment: exactly one of them wins, the other is told to reload', function (): void {
    $w = holdWorld();
    expect(L::database())->toEndWith('_test');
    $results = array_column(L::race([
        holdSide($w, 'editing_release', ['user_id' => $w['admin']->id]),
        holdSide($w, 'editing_assign', ['editor' => $w['editor']->ulid]),
    ]), 'result');
    $job = F::fresh($w['job']);
    expect($results)->toBeIn([['ok', 'editing.stale'], ['editing.stale', 'ok']])->and(EditingJobs::isHeld($job))->toBeFalse()->and($job->revision)->toBe(1)
        ->and($job->editor_user_id)->toBe($results[1] === 'ok' ? $w['editor']->id : null)
        ->and(holdRows('editing.job_released_to_pool') + holdRows('editing.job_assigned'))->toBe(1);
});

it('RACE: two people release the same job at the same moment: once', function (): void {
    $w = holdWorld();
    $results = array_column(L::race([holdSide($w, 'editing_release'), holdSide($w, 'editing_release', ['user_id' => $w['admin']->id])]), 'result');
    sort($results);
    expect($results)->toBe(['editing.stale', 'ok'])->and(holdRows('editing.job_released_to_pool'))->toBe(1)->and(F::fresh($w['job'])->revision)->toBe(1);
});

it('HOLD: an assignment is not yet committed when Release all starts: it waits, passes the job over, and the editors hear nothing', function (): void {
    $w = holdWorld();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->assign($w['agency'], $w['manager'], $w['job']->ulid, $w['editor']->ulid, 0),
        holdSide($w, 'editing_release_many', ['user_id' => $w['admin']->id]),
    );
    expect($run['waited'])->toBeTrue('Release all did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and($run['out']['out'] ?? null)->toBe(['released' => 0, 'passed_over' => 1])
        ->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id)->and(holdRows('editing.job_released_to_pool'))->toBe(0)
        ->and(Notification::query()->where('type', NotificationType::EditingPoolGrew->value)->count())->toBe(0);
});

it('HOLD: a release is not yet committed when an editor claims: the claim waits, then has the job', function (): void {
    $w = holdWorld();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->release($w['agency'], $w['manager'], $w['job']->ulid, 0),
        holdSide($w, 'editing_claim', ['user_id' => $w['editor']->id]),
    );
    expect($run['waited'])->toBeTrue('the claim did not wait')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);
});
