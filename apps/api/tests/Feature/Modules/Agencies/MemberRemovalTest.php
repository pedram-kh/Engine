<?php

declare(strict_types=1);

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Features\MemberRemovalEnabled;
use App\Modules\Agencies\Mail\AccessEndedMail;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageSubmission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Current;
use Tests\Support\Pl63Fixtures;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-7.1 Part R — member removal (Pedram's rulings R-1 to R-7 and ruling 1, 2026-12-08), through the real admin endpoint:
|  - R-7 the flag (off → 404, nothing changes); R-1 platform admin only, reason required (10 to 2000 characters, plain text);
|  - R-2 the last admin can never be removed; R-3 soft delete, refused at once; R-4 work stays, an editor's unfinished jobs go back to the
|    pool, the account stays; R-5 one mail without the reason; R-6 one audit entry with the reason, ids and codes in the payload;
|  - ruling 1: a new invitation, accepted, re-activates the same row with the new role; nothing else brings access back;
|  - ruling 2: what the board card and re-film do when a job goes BACK to the pool (the code's behaviour, stated as it is).
| Every refusal has its positive control in the same test.
*/

const PR_REASON = 'The contract with this person ended.';

function prPlatformAdmin(): User
{
    return User::factory()->createOne(['type' => UserType::PlatformAdmin, 'two_factor_confirmed_at' => now()]);
}

/** @return TestResponse<JsonResponse> */
function prRemove(Agency $agency, User $member, ?User $as = null, mixed $reason = PR_REASON, bool $flag = true): TestResponse
{
    $flag ? Feature::activate(MemberRemovalEnabled::NAME) : Feature::deactivate(MemberRemovalEnabled::NAME);
    $body = $reason === null ? [] : ['reason' => $reason];

    $response = Pl61Current::test()->actingAs($as ?? prPlatformAdmin(), 'web_admin')
        ->postJson("/api/v1/admin/agencies/{$agency->ulid}/members/{$member->ulid}/remove", $body);
    // `actingAs(..., 'web_admin')` makes that guard the default; the agency calls that follow sign in on `web` again.
    app('auth')->shouldUse('web');

    return $response;
}

function prLive(Agency $agency, User $user): bool
{
    return AgencyMembership::query()->where('agency_id', $agency->id)->where('user_id', $user->id)->whereNull('deleted_at')->exists();
}

/** @return TestResponse<JsonResponse> an agency route behind `tenancy.agency` (the members list, open to every role) */
function prAgencyGet(Agency $agency, User $user): TestResponse
{
    return Pl61Current::test()->actingAs($user)->getJson("/api/v1/agencies/{$agency->ulid}/members");
}

/** @return array{0: AgencyUserInvitation, 1: string} a new invitation of `$email` (as the store endpoint would make it) */
function prInvitation(Agency $agency, string $email, AgencyRole $role, User $inviter): array
{
    $token = Str::random(64);
    $invitation = AgencyUserInvitation::factory()->create([
        'agency_id' => $agency->id, 'email' => $email, 'role' => $role, 'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7), 'invited_by_user_id' => $inviter->id,
    ]);

    return [$invitation, $token];
}

/** @return TestResponse<JsonResponse> */
function prAccept(Agency $agency, User $user, string $token): TestResponse
{
    return Pl61Current::test()->actingAs($user)->postJson("/api/v1/agencies/{$agency->ulid}/invitations/accept", ['token' => $token]);
}

function prCardStage(array $w): ?string
{
    return BoardCard::query()->withoutGlobalScopes()->with('column')
        ->where('assignment_id', $w['assignment']->id)->firstOrFail()->column?->stage_key;
}

// ── R-7 the flag ─────────────────────────────────────────────────────────

it('flag off: 404 before anything is read, the member stays; flag on: removed (control)', function (): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $staff = User::factory()->agencyStaff($agency)->createOne();

    prRemove($agency, $staff, flag: false)->assertNotFound();
    prRemove($agency, $staff, reason: null, flag: false)->assertNotFound(); // no reason: still 404, not 422
    expect(prLive($agency, $staff))->toBeTrue();

    prRemove($agency, $staff)->assertOk()->assertJsonPath('data.removed', true)->assertJsonPath('data.role', 'agency_staff');
    expect(prLive($agency, $staff))->toBeFalse();
});

it('the members index announces the action only while the flag is on', function (): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $admin = prPlatformAdmin();
    $read = fn () => Pl61Current::test()->actingAs($admin, 'web_admin')->getJson("/api/v1/admin/agencies/{$agency->ulid}/members")->assertOk()->json('meta');

    Feature::deactivate(MemberRemovalEnabled::NAME);
    expect($read())->not->toHaveKey('member_removal');
    Feature::activate(MemberRemovalEnabled::NAME);
    expect($read())->toHaveKey('member_removal', true);
});

// ── R-1 platform admin only, reason ──────────────────────────────────────

it('an agency admin cannot remove a colleague (403 from the policy: they pass the admin 2FA step); a platform admin can (control)', function (): void {
    $agency = Agency::factory()->createOne();
    // With 2FA confirmed, so the admin routes' 2FA step lets them through and the policy is what refuses.
    $agencyAdmin = User::factory()->agencyAdmin($agency)->createOne(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]);
    $staff = User::factory()->agencyStaff($agency)->createOne();

    prRemove($agency, $staff, as: $agencyAdmin)->assertForbidden();
    expect(prLive($agency, $staff))->toBeTrue();
    prRemove($agency, $staff)->assertOk();
    expect(prLive($agency, $staff))->toBeFalse();
});

it('the reason is required: none, 9 characters and 9 characters padded with spaces are refused; 10 characters pass (control)', function (): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $staff = User::factory()->agencyStaff($agency)->createOne();

    prRemove($agency, $staff, reason: null)->assertStatus(422);
    prRemove($agency, $staff, reason: '123456789')->assertStatus(422);
    prRemove($agency, $staff, reason: '   123456789   ')->assertStatus(422)->assertJsonPath('errors.0.code', 'validation.failed');
    prRemove($agency, $staff, reason: str_repeat('x', 2001))->assertStatus(422);
    expect(prLive($agency, $staff))->toBeTrue();
    prRemove($agency, $staff, reason: '1234567890')->assertOk();
    expect(prLive($agency, $staff))->toBeFalse();
});

it('a person who is not a live member of THIS agency is 404 (another agency\'s member; already removed)', function (): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $other = Agency::factory()->createOne();
    User::factory()->agencyAdmin($other)->createOne();
    $outsider = User::factory()->agencyStaff($other)->createOne();

    prRemove($agency, $outsider)->assertNotFound()->assertJsonPath('errors.0.code', 'member.not_found');
    expect(prLive($other, $outsider))->toBeTrue();

    $staff = User::factory()->agencyStaff($agency)->createOne();
    prRemove($agency, $staff)->assertOk();
    prRemove($agency, $staff)->assertNotFound();
});

// ── R-2 the last admin ───────────────────────────────────────────────────

it('the last admin can never be removed (409 member.last_admin); with a second admin, one can be (control); then the other cannot', function (): void {
    $agency = Agency::factory()->createOne();
    $only = User::factory()->agencyAdmin($agency)->createOne();

    prRemove($agency, $only)->assertStatus(409)->assertJsonPath('errors.0.code', 'member.last_admin');
    expect(prLive($agency, $only))->toBeTrue();

    $second = User::factory()->agencyAdmin($agency)->createOne();
    prRemove($agency, $only)->assertOk();
    expect(prLive($agency, $only))->toBeFalse();
    prRemove($agency, $second)->assertStatus(409)->assertJsonPath('errors.0.code', 'member.last_admin');
    expect(prLive($agency, $second))->toBeTrue();
});

it('a manager or staff does not count as an admin for the last-admin rule', function (): void {
    $agency = Agency::factory()->createOne();
    $only = User::factory()->agencyAdmin($agency)->createOne();
    User::factory()->agencyManager($agency)->createOne();
    User::factory()->agencyStaff($agency)->createOne();

    prRemove($agency, $only)->assertStatus(409);
});

// ── R-3 refused at once; R-4 the account and other agencies stay ─────────

it('refused on the agency from the next request; the account and their membership of another agency stay', function (): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $manager = User::factory()->agencyManager($agency)->createOne();
    $other = Agency::factory()->createOne();
    AgencyMembership::query()->create(['agency_id' => $other->id, 'user_id' => $manager->id, 'role' => AgencyRole::AgencyStaff, 'accepted_at' => now()]);

    prAgencyGet($agency, $manager)->assertOk();
    prRemove($agency, $manager)->assertOk();
    prAgencyGet($agency, $manager)->assertNotFound();
    prAgencyGet($other, $manager)->assertOk();
    expect(User::query()->whereKey($manager->id)->exists())->toBeTrue()
        ->and(AgencyMembership::query()->withTrashed()->where('agency_id', $agency->id)->where('user_id', $manager->id)->first()?->trashed())->toBeTrue();
});

// PL-7.1 walk fix A1 (b): what `/me` says about a person whose ONLY agency removed them. One state per role; before the removal the
// same `/me` names the agency and the role (the positive control), after it names neither, so the web app has nothing to draw a
// workspace from and shows the plain no-workspace page.
it('/me after the only membership is removed names no agency and no role (each role; control before)', function (string $role): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $member = match ($role) {
        'agency_admin' => User::factory()->agencyAdmin($agency)->createOne(),
        'agency_manager' => User::factory()->agencyManager($agency)->createOne(),
        'agency_staff' => User::factory()->agencyStaff($agency)->createOne(),
        default => User::factory()->agencyEditor($agency)->createOne(),
    };

    $before = Pl61Current::test()->actingAs($member)->getJson('/api/v1/me')->assertOk();
    $before->assertJsonPath('data.relationships.agency_memberships.data.0.agency_id', $agency->ulid);
    $before->assertJsonPath('data.relationships.agency_memberships.data.0.role', $role);

    prRemove($agency, $member)->assertOk();

    $after = Pl61Current::test()->actingAs($member)->getJson('/api/v1/me')->assertOk();
    $after->assertJsonPath('data.relationships.agency_memberships.data', []);
    $body = (string) $after->getContent();
    expect($body)->not->toContain($agency->ulid);
    expect($body)->not->toContain($agency->name);
    expect($body)->not->toContain($role);
})->with(['agency_admin', 'agency_manager', 'agency_staff', 'agency_editor']);

// ── R-5 the mail; R-6 the audit entry ────────────────────────────────────

it('one mail "Your access to <agency> has ended." in the member\'s language, never the reason', function (): void {
    Mail::fake();
    $agency = Agency::factory()->createOne(['name' => 'Northwind Studio']);
    User::factory()->agencyAdmin($agency)->createOne();
    $staff = User::factory()->agencyStaff($agency)->createOne(['preferred_language' => 'en']);

    prRemove($agency, $staff, reason: 'A very particular reason 42.')->assertOk();

    Mail::assertQueued(AccessEndedMail::class, 1);
    Mail::assertQueued(AccessEndedMail::class, function (AccessEndedMail $mail) use ($staff): bool {
        $html = $mail->render();
        expect($mail->hasTo($staff->email))->toBeTrue()
            ->and($mail->envelope()->subject)->toBe('Your access to Northwind Studio has ended.')
            ->and($html)->toContain('Your account has not been deleted.')
            ->and($html)->not->toContain('particular reason');

        return true;
    });
});

it('no mail when the removal is refused (control: the last admin)', function (): void {
    Mail::fake();
    $agency = Agency::factory()->createOne();
    $only = User::factory()->agencyAdmin($agency)->createOne();
    prRemove($agency, $only)->assertStatus(409);
    Mail::assertNothingQueued();
});

it('one audit entry: who removed whom, from which agency, the role, the reason in its own column; ids and codes in the payload', function (): void {
    $agency = Agency::factory()->createOne();
    User::factory()->agencyAdmin($agency)->createOne();
    $staff = User::factory()->agencyStaff($agency)->createOne();
    $platform = prPlatformAdmin();
    $membershipId = AgencyMembership::query()->where('agency_id', $agency->id)->where('user_id', $staff->id)->value('id');

    prRemove($agency, $staff, as: $platform)->assertOk();

    $rows = AuditLog::query()->where('action', 'agency.member_removed')->get();
    expect($rows)->toHaveCount(1);
    $row = $rows->firstOrFail();
    expect($row->actor_id)->toBe($platform->id)
        ->and($row->subject_id)->toBe($staff->id)
        ->and($row->reason)->toBe(PR_REASON)
        ->and($row->metadata)->toBe(['agency_id' => $agency->ulid, 'membership_id' => $membershipId, 'role' => 'agency_staff', 'jobs_returned' => 0])
        ->and(json_encode($row->toArray()))->not->toContain($staff->email);
});

// ── R-4 an editor's jobs go back to the pool ─────────────────────────────

it('an editor\'s claimed job goes back to the pool in the same step (one editing.job_unassigned entry, actor = the platform admin)', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    expect(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id);
    $platform = prPlatformAdmin();

    prRemove($w['agency'], $w['editor'], as: $platform)->assertOk();

    $job = F::fresh($w['job']);
    expect($job->editor_user_id)->toBeNull()
        ->and($job->state)->toBe(EditingJob::READY)
        ->and($job->assignment_source)->toBeNull()
        ->and(EditingJobs::inPool($job))->toBeTrue();
    $unassigned = AuditLog::query()->where('action', 'editing.job_unassigned')->get();
    $first = $unassigned->firstOrFail();
    expect($unassigned)->toHaveCount(1)
        ->and($first->actor_id)->toBe($platform->id)
        ->and(F::meta($first))->toMatchArray(['job_id' => $job->id, 'previous_editor_user_id' => $w['editor']->id]);
    expect(F::meta(AuditLog::query()->where('action', 'agency.member_removed')->firstOrFail())['jobs_returned'])->toBe(1);
    // The job is claimable again by another editor.
    F::claim($w, $job, $w['editor2'])->assertOk();
});

it('an approved job keeps its editor (finished work stays with their name); another editor\'s job is not touched', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'])->assertOk();
    EditingJob::query()->withoutGlobalScopes()->whereKey($w['job']->id)->update(['state' => EditingJob::APPROVED]);

    prRemove($w['agency'], $w['editor'])->assertOk();
    expect(F::fresh($w['job'])->editor_user_id)->toBe($w['editor']->id)
        ->and(AuditLog::query()->where('action', 'editing.job_unassigned')->count())->toBe(0);
});

it('removing an editor who holds no job writes no job entry and leaves another editor\'s job alone', function (): void {
    $w = F::approved();
    F::claim($w, $w['job'], $w['editor2'])->assertOk();

    prRemove($w['agency'], $w['editor'])->assertOk();
    expect(F::fresh($w['job'])->editor_user_id)->toBe($w['editor2']->id);
});

it('a removed editor can no longer claim (refused, the job stays in the pool); an active editor can (control)', function (): void {
    $w = F::approved();
    prRemove($w['agency'], $w['editor'])->assertOk();

    F::claim($w, $w['job'])->assertNotFound();
    expect(F::fresh($w['job'])->editor_user_id)->toBeNull();
    F::claim($w, $w['job'], $w['editor2'])->assertOk();
});

it('a removed editor cannot be assigned (NOT_AN_EDITOR); an active one can (control)', function (): void {
    $w = F::approved();
    prRemove($w['agency'], $w['editor'])->assertOk();
    $revision = F::fresh($w['job'])->revision;

    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor']->ulid, 'revision' => $revision])
        ->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.not_an_editor');
    F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/assign'), ['editor' => $w['editor2']->ulid, 'revision' => $revision])->assertOk();
});

// ── Ruling 2: the board card and re-film when a job goes BACK to the pool (built in walk fix A7; the full cases are in
//    tests/Feature/Modules/Editing/EditingBackToPoolTest.php) ──

it('ruling 2 (walk fix A7): after a give-back and after a removal the card returns from "In edits" to Submitted and a re-film works again', function (): void {
    foreach (['give back', 'removal'] as $how) {
        $w = F::approved();
        F::claim($w, $w['job'])->assertOk();
        expect(prCardStage($w))->toBe('in_edits');

        if ($how === 'give back') {
            F::as($w['admin'])->postJson(F::jobUrl($w, $w['job'], '/unassign'), ['revision' => F::fresh($w['job'])->revision])->assertOk();
        } else {
            prRemove($w['agency'], $w['editor'])->assertOk();
        }
        expect(F::fresh($w['job'])->editor_user_id)->toBeNull($how);

        // The card goes back to the column it came from (Submitted, where the footage was when the job was claimed).
        expect(prCardStage($w))->toBe('submitted', $how);
        // Re-film works again: no editor, no cut, and the card is out of In edits.
        $first = Pl63Fixtures::reviewFiles($w)[0];
        F::as($w['admin'])->postJson(Pl63Fixtures::agencyUrl($w, "/clips/{$first['clip']['id']}/refilm"), ['note' => 'Too dark.'])
            ->assertOk();
        expect(Pl63Fixtures::submission($w)->refresh()->state)->toBe(FootageSubmission::REFILM_ASKED, $how);
    }
});

// ── Ruling 1: coming back by a new invitation ────────────────────────────

it('ruling 1: a new invitation, accepted, re-activates the same row with the NEW role, inviter and times; one return entry', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $staff = User::factory()->agencyStaff($agency)->createOne();
    $row = AgencyMembership::query()->where('agency_id', $agency->id)->where('user_id', $staff->id)->firstOrFail();
    prRemove($agency, $staff)->assertOk();
    prAgencyGet($agency, $staff)->assertNotFound();

    // The agency's own invite form takes the removed person's address (a live member's would be refused by the accept step).
    Mail::fake();
    Pl61Current::test()->actingAs($admin)->postJson("/api/v1/agencies/{$agency->ulid}/invitations", ['email' => $staff->email, 'role' => 'agency_manager'])
        ->assertCreated();

    [$invitation, $token] = prInvitation($agency, $staff->email, AgencyRole::AgencyManager, $admin);
    prAccept($agency, $staff, $token)->assertOk();

    $back = AgencyMembership::query()->where('agency_id', $agency->id)->where('user_id', $staff->id)->firstOrFail();
    expect($back->id)->toBe($row->id)
        ->and($back->role)->toBe(AgencyRole::AgencyManager)
        ->and($back->invited_by_user_id)->toBe($admin->id)
        ->and($back->invited_at?->equalTo($invitation->created_at))->toBeTrue()
        ->and($row->accepted_at !== null && $back->accepted_at?->greaterThanOrEqualTo($row->accepted_at))->toBeTrue()
        ->and(AgencyMembership::query()->withTrashed()->where('agency_id', $agency->id)->where('user_id', $staff->id)->count())->toBe(1);
    prAgencyGet($agency, $staff)->assertOk();

    $returned = AuditLog::query()->where('action', 'agency.member_returned')->get();
    expect($returned)->toHaveCount(1)
        ->and($returned->firstOrFail()->metadata)->toBe(['agency_id' => $agency->id, 'membership_id' => $row->id, 'role' => 'agency_manager'])
        ->and(AuditLog::query()->where('action', 'agency.member_removed')->count())->toBe(1);
});

it('ruling 1: a removed editor comes back as an editor by a new editor invitation (no server error)', function (): void {
    $w = F::approved();
    prRemove($w['agency'], $w['editor'])->assertOk();
    [, $token] = prInvitation($w['agency'], $w['editor']->email, AgencyRole::AgencyEditor, $w['admin']);
    F::allFlags();
    prAccept($w['agency'], $w['editor'], $token)->assertOk();
    expect(prLive($w['agency'], $w['editor']))->toBeTrue();
    F::claim($w, $w['job'])->assertOk();
});

it('old access never comes back by itself: the old (accepted) invitation is refused, the member stays refused everywhere', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $user = User::factory()->createOne(['type' => UserType::AgencyUser]);
    [, $old] = prInvitation($agency, $user->email, AgencyRole::AgencyStaff, $admin);
    prAccept($agency, $user, $old)->assertOk();
    prAgencyGet($agency, $user)->assertOk();

    prRemove($agency, $user)->assertOk();
    prAccept($agency, $user, $old)->assertStatus(409)->assertJsonPath('errors.0.code', 'invitation.already_accepted');
    prAgencyGet($agency, $user)->assertNotFound();
    expect(prLive($agency, $user))->toBeFalse();
});

it('a second invitation accepted after the return answers 409 already_member, never a 500; still one row', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $staff = User::factory()->agencyStaff($agency)->createOne();
    prRemove($agency, $staff)->assertOk();
    [, $a] = prInvitation($agency, $staff->email, AgencyRole::AgencyStaff, $admin);
    [, $b] = prInvitation($agency, $staff->email, AgencyRole::AgencyManager, $admin);

    prAccept($agency, $staff, $a)->assertOk();
    prAccept($agency, $staff, $b)->assertStatus(409)->assertJsonPath('errors.0.code', 'invitation.already_member');
    expect(AgencyMembership::query()->withTrashed()->where('agency_id', $agency->id)->where('user_id', $staff->id)->count())->toBe(1)
        ->and(AgencyMembership::query()->where('agency_id', $agency->id)->where('user_id', $staff->id)->value('role'))->toBe(AgencyRole::AgencyStaff);
});
