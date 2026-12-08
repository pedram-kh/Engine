<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageSubmission;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-7.1 walk fix A7 (ruling 2, tech-debt 140) — a job back in the pool, with TWO real PostgreSQL connections (skipped on SQLite).
 * Each side is a real service call: the test's own connection (HOLD) or a child process (tests/Support/lockproof_child.php).
 *
 * LOCK ORDER: a give-back takes wave -> job and moves the card back under the wave lock; a removal takes agency -> membership -> wave ->
 * jobs, the same; a claim takes the claimer's membership FOR SHARE -> wave -> job; a re-film takes brief -> submission -> slots, reads the
 * card, then locks the jobs. The wave lock orders every change of "who edits" and every card move; the job lock orders the re-film
 * against them. Whatever the order, the card is In edits exactly when an editor is on the job, and a re-film never stands beside an
 * editor.
 *
 *   B1 RACE a give-back and a re-film at the same moment
 *   B2 RACE a removal of the editor and a re-film at the same moment
 *   B3 RACE a give-back and a new claim of the same job by another editor
 *   B4 RACE a removal of the editor and a new claim of the same job by another editor
 *   B5 HOLD a give-back holds the wave and the job: a new claim waits, then takes the job; the card is In edits again
 *   B6 HOLD a give-back holds the wave and the job: a re-film reads the card as it was (In edits) and is refused at once; after the
 *           give-back commits, a re-film goes through
 */

/** @return array<string, mixed> a claimed job (the editor on it, the card In edits), real files, and a platform admin */
function bpLpWorld(): array
{
    $w = F::sent();
    $w = ['store' => Pl63Fixtures::fileStore()] + $w;
    F::submitAndApprove($w);
    $w += ['job' => F::job($w), 'platform' => User::factory()->createOne(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()])];
    F::allFlags();
    app(EditingAssignments::class)->claim($w['agency'], $w['editor'], $w['job']->ulid);
    expect(bpLpStage($w))->toBe('in_edits')->and(L::database())->toEndWith('_test');

    return $w;
}

/** @return array<string, mixed> */
function bpLpJob(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id,
        'user_id' => $w['admin']->id, 'creator_id' => $w['creator']->id, 'assignment' => $w['assignment']->ulid, 'store_dir' => $w['store']->root()];
}

function bpLpStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

/** @return array<string, mixed> */
function bpLpGiveBack(array $w): array
{
    return bpLpJob($w, 'editing_unassign', ['job' => $w['job']->ulid, 'revision' => F::fresh($w['job'])->revision]);
}

/** @return array<string, mixed> */
function bpLpRemove(array $w): array
{
    return bpLpJob($w, 'member_remove', ['user_id' => $w['platform']->id, 'member_id' => $w['editor']->id]);
}

/** @return array<string, mixed> */
function bpLpRefilm(array $w): array
{
    return bpLpJob($w, 'footage_refilm', ['slot' => $w['slot']->ulid, 'clip' => Pl63Fixtures::reviewFiles($w)[0]['clip']['id']]);
}

/** @return array<string, mixed> */
function bpLpClaim(array $w): array
{
    return bpLpJob($w, 'editing_claim', ['job' => $w['job']->ulid, 'user_id' => $w['editor2']->id]);
}

/** The job went back and a re-film raced it: either outcome, never a re-film beside an editor; the card is out of In edits. */
function bpLpAfterRefilmRace(array $w, ?string $refilm): void
{
    $job = F::fresh($w['job']);
    $footage = Pl63Fixtures::submission($w)->refresh()->state;
    expect($job->editor_user_id)->toBeNull()->and(bpLpStage($w))->toBe('submitted');
    if ($refilm === 'ok') {
        expect($footage)->toBe(FootageSubmission::REFILM_ASKED)->and($job->state)->toBe(EditingJob::ON_HOLD);
    } else {
        expect($refilm)->toBe('footage.editing_started')->and($footage)->toBe(FootageSubmission::APPROVED)->and($job->state)->toBe(EditingJob::READY);
    }
}

/** The job went back and a new claim raced it: the card is In edits exactly when the new editor holds the job. */
function bpLpAfterClaimRace(array $w, ?string $claim): void
{
    $job = F::fresh($w['job']);
    if ($claim === 'ok') {
        expect($job->editor_user_id)->toBe($w['editor2']->id)->and(bpLpStage($w))->toBe('in_edits');
    } else {
        expect($claim)->toBe('editing.already_taken')->and($job->editor_user_id)->toBeNull()->and(bpLpStage($w))->toBe('submitted');
    }
}

it('B1 RACE: a give-back and a re-film at the same moment: the give-back stands; the re-film either goes through or is refused, never beside an editor', function (): void {
    $w = bpLpWorld();
    $out = L::race([bpLpGiveBack($w), bpLpRefilm($w)]);
    expect($out[0]['result'] ?? null)->toBe('ok');
    bpLpAfterRefilmRace($w, $out[1]['result'] ?? null);
});

it('B2 RACE: a removal of the editor and a re-film at the same moment: the removal stands; the re-film either goes through or is refused', function (): void {
    $w = bpLpWorld();
    $out = L::race([bpLpRemove($w), bpLpRefilm($w)]);
    expect($out[0]['result'] ?? null)->toBe('ok');
    bpLpAfterRefilmRace($w, $out[1]['result'] ?? null);
});

it('B3 RACE: a give-back and a new claim of the same job: the card is In edits exactly when the new editor holds the job', function (): void {
    $w = bpLpWorld();
    $out = L::race([bpLpGiveBack($w), bpLpClaim($w)]);
    expect($out[0]['result'] ?? null)->toBe('ok');
    bpLpAfterClaimRace($w, $out[1]['result'] ?? null);
});

it('B4 RACE: a removal of the editor and a new claim of the same job: the card is In edits exactly when the new editor holds the job', function (): void {
    $w = bpLpWorld();
    $out = L::race([bpLpRemove($w), bpLpClaim($w)]);
    expect($out[0]['result'] ?? null)->toBe('ok');
    bpLpAfterClaimRace($w, $out[1]['result'] ?? null);
});

it('B5 HOLD: a give-back holds the wave and the job; a new claim waits, then takes the job, and the card is In edits again', function (): void {
    $w = bpLpWorld();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->unassign($w['agency'], $w['admin'], $w['job']->ulid, F::fresh($w['job'])->revision),
        bpLpClaim($w),
    );
    expect($run['waited'])->toBeTrue('the claim did not wait for the give-back')->and($run['out']['result'] ?? null)->toBe('ok')
        ->and(F::fresh($w['job'])->editor_user_id)->toBe($w['editor2']->id)->and(bpLpStage($w))->toBe('in_edits');
});

it('B6 HOLD: a give-back holds the wave and the job; a re-film reads the card as committed (In edits) and is refused at once; after the commit a re-film goes through', function (): void {
    $w = bpLpWorld();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->unassign($w['agency'], $w['admin'], $w['job']->ulid, F::fresh($w['job'])->revision),
        bpLpRefilm($w),
    );
    expect($run['waited'])->toBeFalse('the re-film waited')->and($run['out']['result'] ?? null)->toBe('footage.editing_started')
        ->and(bpLpStage($w))->toBe('submitted')->and(F::fresh($w['job'])->editor_user_id)->toBeNull();
    // Control: the same re-film, after the give-back committed, goes through.
    $again = L::race([bpLpRefilm($w)]);
    expect($again[0]['result'] ?? null)->toBe('ok')->and(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::REFILM_ASKED);
});
