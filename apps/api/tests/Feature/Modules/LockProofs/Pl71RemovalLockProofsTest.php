<?php

declare(strict_types=1);

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Agencies\Services\AgencyInvitationService;
use App\Modules\Agencies\Services\MemberRemoval;
use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingAssignments;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-7.1 Part R — member removal and the return by invitation, with TWO real PostgreSQL connections (skipped on SQLite). Each side is
 * a real service call: the test's own connection (HOLD) or a child process (tests/Support/lockproof_child.php).
 *
 * LOCK ORDER: a removal takes agency -> membership -> each wave of the member's open jobs -> those jobs; a claim or an assignment takes
 * the editor's live membership FOR SHARE -> wave -> job. Both start at the membership, so they run one after the other and cannot cross.
 * An acceptance takes the invitation -> the (agency, person) membership row, deleted or not.
 *
 *   E9a HOLD a removal of the editor holds the membership: a claim by that editor waits, then is refused; the job stays in the pool
 *   E9b HOLD a claim holds the editor's membership: the removal waits, then returns the job it finds to the pool
 *   E9c HOLD a removal of the editor holds the membership: an assignment to that editor waits, then is refused (not an editor)
 *   E9d HOLD a removal of a manager holds the membership: that manager's kit upload, finishing at the same moment, is kept (no wait, no
 *            error: what they did stays, R-4); their next one is refused
 *   R1a RACE two invitations of a REMOVED member accepted at the same moment: one live row (the old one), one 409 already_member
 *   R1b RACE two invitations of a NEW person accepted at the same moment: one row, one 409 already_member (never a 500)
 *   R1c RACE one invitation accepted twice at the same moment: one acceptance, one 409 already_accepted
 */

/** @return array<string, mixed> */
function lpRmWorld(): array
{
    $w = F::sent();
    $store = Pl63Fixtures::fileStore();
    $w = ['store' => $store] + $w;
    F::submitAndApprove($w);

    return $w + ['job' => F::job($w), 'platform' => User::factory()->createOne(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()])];
}

/** @return array<string, mixed> */
function lpRmJob(array $w, string $op, array $more = []): array
{
    return $more + ['op' => $op, 'editing' => true, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id,
        'user_id' => $w['editor']->id, 'store_dir' => $w['store']->root()];
}

function lpRmLive(array $w, User $user): bool
{
    return AgencyMembership::query()->where('agency_id', $w['agency']->id)->where('user_id', $user->id)->whereNull('deleted_at')->exists();
}

/** @return list<int> */
function lpRmInvitations(array $w, string $email, int $count, AgencyRole $role = AgencyRole::AgencyStaff): array
{
    $ids = [];
    for ($i = 0; $i < $count; $i++) {
        $ids[] = AgencyUserInvitation::factory()->create([
            'agency_id' => $w['agency']->id, 'email' => $email, 'role' => $role, 'token_hash' => hash('sha256', Str::random(64)),
            'expires_at' => now()->addDays(7), 'invited_by_user_id' => $w['admin']->id,
        ])->id;
    }

    return $ids;
}

it('E9a HOLD: a removal of the editor holds the membership; their claim waits, then is refused; the job stays in the pool', function (): void {
    $w = lpRmWorld();
    expect(L::database())->toEndWith('_test');
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(MemberRemoval::class)->remove($w['agency'], $w['platform'], $w['editor'], 'Removed while claiming.'),
        lpRmJob($w, 'editing_claim', ['job' => $w['job']->ulid]),
    );
    $job = F::fresh($w['job']);
    expect($run['waited'])->toBeTrue('the claim did not wait for the removal')
        ->and($run['out']['result'] ?? null)->toBe('not_found', (string) json_encode($run['out']))
        ->and($job->editor_user_id)->toBeNull()
        ->and(EditingJobs::inPool($job))->toBeTrue()
        ->and(lpRmLive($w, $w['editor']))->toBeFalse();
});

it('E9b HOLD: a claim holds the editor\'s membership; the removal waits, then returns the claimed job to the pool', function (): void {
    $w = lpRmWorld();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(EditingAssignments::class)->claim($w['agency'], $w['editor'], $w['job']->ulid),
        lpRmJob($w, 'member_remove', ['user_id' => $w['platform']->id, 'member_id' => $w['editor']->id]),
    );
    $job = F::fresh($w['job']);
    expect($run['waited'])->toBeTrue('the removal did not wait for the claim')
        ->and($run['out']['result'] ?? null)->toBe('ok')
        ->and($job->editor_user_id)->toBeNull()
        ->and($job->state)->toBe(EditingJob::READY)
        ->and(lpRmLive($w, $w['editor']))->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'editing.job_unassigned')->count())->toBe(1);
});

it('E9c HOLD: a removal of the editor holds the membership; an assignment to them waits, then is refused; nobody is on the job', function (): void {
    $w = lpRmWorld();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(MemberRemoval::class)->remove($w['agency'], $w['platform'], $w['editor'], 'Removed while assigned.'),
        lpRmJob($w, 'editing_assign', ['job' => $w['job']->ulid, 'user_id' => $w['manager']->id, 'editor' => $w['editor']->ulid, 'revision' => 0]),
    );
    expect($run['waited'])->toBeTrue('the assignment did not wait for the removal')
        ->and($run['out']['result'] ?? null)->toBe('editing.not_an_editor')
        ->and(F::fresh($w['job'])->editor_user_id)->toBeNull();
});

it('E9d HOLD: a manager\'s kit upload finishing while their removal is uncommitted is kept (no error); their next one is refused', function (): void {
    $w = lpRmWorld();
    $start = function () use ($w): string {
        $up = (string) F::as($w['manager'])->postJson(F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads"), ['filename' => 'a.mp3', 'size' => 5, 'mime' => 'audio/mpeg', 'kind' => 'music'])
            ->assertCreated()->json('data.upload');
        $key = BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $up)->firstOrFail()->object_key;
        $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, 'audio');

        return $up;
    };
    $first = $start();
    $second = $start();
    F::allFlags();
    $run = L::holdAndRun(
        fn () => app(MemberRemoval::class)->remove($w['agency'], $w['platform'], $w['manager'], 'Removed while uploading.'),
        lpRmJob($w, 'kit_complete', ['user_id' => $w['manager']->id, 'upload' => $first]),
    );
    expect($run['out']['result'] ?? null)->toBe('ok')
        ->and(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $first)->value('status'))->toBe(BrandEditingKitFile::READY)
        ->and(lpRmLive($w, $w['manager']))->toBeFalse();

    // After the removal: the same person's next upload is refused (the access check reads the membership again).
    $out = L::race([lpRmJob($w, 'kit_complete', ['user_id' => $w['manager']->id, 'upload' => $second])]);
    expect($out[0]['result'] ?? null)->toBe('not_found', (string) json_encode($out[0]));
});

it('R1a RACE: two invitations of a REMOVED member accepted at the same moment: one live row (the old one), the other 409 already_member', function (): void {
    $w = lpRmWorld();
    $row = AgencyMembership::query()->where('agency_id', $w['agency']->id)->where('user_id', $w['staff']->id)->value('id');
    app(MemberRemoval::class)->remove($w['agency'], $w['platform'], $w['staff'], 'Removed before the return.');
    [$a, $b] = lpRmInvitations($w, $w['staff']->email, 2);

    $out = L::race([
        lpRmJob($w, 'invitation_accept', ['user_id' => $w['staff']->id, 'invitation_id' => $a]),
        lpRmJob($w, 'invitation_accept', ['user_id' => $w['staff']->id, 'invitation_id' => $b]),
    ]);
    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['invitation.already_member', 'ok'])
        ->and(AgencyMembership::query()->withTrashed()->where('agency_id', $w['agency']->id)->where('user_id', $w['staff']->id)->pluck('id')->all())->toBe([$row])
        ->and(lpRmLive($w, $w['staff']))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'agency.member_returned')->count())->toBe(1)
        ->and(AgencyUserInvitation::query()->withoutGlobalScopes()->whereIn('id', [$a, $b])->whereNotNull('accepted_at')->count())->toBe(1);
});

it('R1b RACE: two invitations of a NEW person accepted at the same moment: one row, the other 409 already_member (never a 500)', function (): void {
    $w = lpRmWorld();
    $person = User::factory()->createOne(['type' => UserType::AgencyUser]);
    [$a, $b] = lpRmInvitations($w, $person->email, 2);

    $out = L::race([
        lpRmJob($w, 'invitation_accept', ['user_id' => $person->id, 'invitation_id' => $a]),
        lpRmJob($w, 'invitation_accept', ['user_id' => $person->id, 'invitation_id' => $b]),
    ]);
    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['invitation.already_member', 'ok'])
        ->and(AgencyMembership::query()->withTrashed()->where('agency_id', $w['agency']->id)->where('user_id', $person->id)->count())->toBe(1);
});

it('R1c RACE: one invitation accepted twice at the same moment: one acceptance, the other 409 already_accepted', function (): void {
    $w = lpRmWorld();
    app(MemberRemoval::class)->remove($w['agency'], $w['platform'], $w['staff'], 'Removed before the return.');
    [$a] = lpRmInvitations($w, $w['staff']->email, 1);

    $out = L::race([
        lpRmJob($w, 'invitation_accept', ['user_id' => $w['staff']->id, 'invitation_id' => $a]),
        lpRmJob($w, 'invitation_accept', ['user_id' => $w['staff']->id, 'invitation_id' => $a]),
    ]);
    $results = array_column($out, 'result');
    sort($results);
    expect($results)->toBe(['invitation.already_accepted', 'ok'])
        ->and(lpRmLive($w, $w['staff']))->toBeTrue()
        ->and(DB::table('audit_logs')->where('action', 'agency.member_returned')->count())->toBe(1);
});

it('control: the service on its own (one connection) returns a removed member on their old row', function (): void {
    $w = lpRmWorld();
    app(MemberRemoval::class)->remove($w['agency'], $w['platform'], $w['staff'], 'Removed before the return.');
    [$a] = lpRmInvitations($w, $w['staff']->email, 1, AgencyRole::AgencyManager);
    $m = app(AgencyInvitationService::class)->accept(AgencyUserInvitation::query()->withoutGlobalScopes()->findOrFail($a), $w['staff']);
    expect($m->role)->toBe(AgencyRole::AgencyManager)->and(lpRmLive($w, $w['staff']))->toBeTrue();
});
