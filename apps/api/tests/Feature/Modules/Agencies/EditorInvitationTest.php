<?php

declare(strict_types=1);

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Enums\UserType;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-7.1 — inviting an editor (pl-7-plan.md §3, Q2): admins only; refused while `editing_enabled` is off; refused for an address that is
| already a creator or an accepted member of ANY agency, with one code and one sentence whatever the reason; accept enforces the same, and
| an editor's account cannot join a second agency. Admin, manager and staff invitations are unchanged.
*/

const PL71_STRONG = 'Very-Strong-Passw0rd!2026';

beforeEach(function (): void {
    Mail::fake();
    Pl62Fixtures::allFlags();
    Feature::activate(EditingEnabled::NAME);
});

/** @return TestResponse<Response> */
function pl71Invite(User $as, Agency $agency, string $email, string $role = 'agency_editor'): TestResponse
{
    return Pl61Current::test()->actingAs($as)->postJson("/api/v1/agencies/{$agency->ulid}/invitations", ['email' => $email, 'role' => $role]);
}

/** @return array{0: AgencyUserInvitation, 1: string} */
function pl71Invitation(Agency $agency, string $email, AgencyRole $role = AgencyRole::AgencyEditor): array
{
    $token = Str::random(64);
    $invitation = AgencyUserInvitation::factory()->create([
        'agency_id' => $agency->id, 'email' => $email, 'role' => $role, 'token_hash' => hash('sha256', $token),
        'expires_at' => now()->addDays(7), 'invited_by_user_id' => User::factory()->agencyAdmin($agency)->createOne()->id,
    ]);

    return [$invitation, $token];
}

function pl71InvitationCount(string $email): int
{
    return AgencyUserInvitation::query()->withoutGlobalScopes()->where('email', $email)->count();
}

it('lets an admin invite an editor while the flag is on (positive control)', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();

    pl71Invite($admin, $agency, 'new.editor@example.com')->assertCreated()->assertJsonPath('data.attributes.role', 'agency_editor');
    expect(pl71InvitationCount('new.editor@example.com'))->toBe(1);
});

it('refuses the editor role while editing_enabled is off, and writes nothing', function (): void {
    Feature::deactivate(EditingEnabled::NAME);
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();

    pl71Invite($admin, $agency, 'new.editor@example.com')->assertStatus(422)->assertJsonPath('errors.0.code', 'invitation.role_not_available');
    expect(pl71InvitationCount('new.editor@example.com'))->toBe(0);
});

it('refuses the editor role while a flag editing_enabled needs is off (handoff off)', function (): void {
    Feature::deactivate(HandoffEnabled::NAME);
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();

    pl71Invite($admin, $agency, 'new.editor@example.com')->assertStatus(422)->assertJsonPath('errors.0.code', 'invitation.role_not_available');
});

it('leaves the three existing roles invitable with the flag off (no change)', function (string $role): void {
    Feature::deactivate(EditingEnabled::NAME);
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();

    pl71Invite($admin, $agency, "x.{$role}@example.com", $role)->assertCreated();
})->with(['agency_admin', 'agency_manager', 'agency_staff']);

it('lets only an admin invite an editor: manager refused', function (): void {
    $agency = Agency::factory()->createOne();
    pl71Invite(User::factory()->agencyManager($agency)->createOne(), $agency, 'new.editor@example.com')->assertForbidden();
    expect(pl71InvitationCount('new.editor@example.com'))->toBe(0);
});

it('lets only an admin invite an editor: staff refused', function (): void {
    $agency = Agency::factory()->createOne();
    pl71Invite(User::factory()->agencyStaff($agency)->createOne(), $agency, 'new.editor@example.com')->assertForbidden();
    expect(pl71InvitationCount('new.editor@example.com'))->toBe(0);
});

it('lets only an admin invite an editor: an editor cannot reach the invitation route at all (the wall)', function (): void {
    $agency = Agency::factory()->createOne();
    pl71Invite(User::factory()->agencyEditor($agency)->createOne(), $agency, 'new.editor@example.com')->assertNotFound();
    expect(pl71InvitationCount('new.editor@example.com'))->toBe(0);
});

it('refuses an address that is already a creator, with the one sentence', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $creator = Creator::factory()->approved()->create();
    $email = $creator->user()->firstOrFail()->email;

    $r = pl71Invite($admin, $agency, $email)->assertStatus(422)->assertJsonPath('errors.0.code', 'invitation.editor_must_be_new');
    expect(pl71InvitationCount($email))->toBe(0);
    expect($r->json('errors.0.title'))->not->toContain('creator');
});

it('refuses an address that is a member of ANOTHER agency, and of THIS agency, with the same code and sentence as for a creator', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $other = User::factory()->agencyStaff(Agency::factory()->createOne())->createOne();
    $colleague = User::factory()->agencyStaff($agency)->createOne();
    $creatorEmail = Creator::factory()->approved()->create()->user()->firstOrFail()->email;

    $answers = [];
    foreach ([$other->email, $colleague->email, $creatorEmail] as $email) {
        $r = pl71Invite($admin, $agency, $email)->assertStatus(422);
        $answers[] = [$r->json('errors.0.code'), $r->json('errors.0.title'), $r->json('errors.0.detail'), $r->json('errors.0.source')];
        expect(pl71InvitationCount($email))->toBe(0);
    }
    expect($answers[0])->toBe($answers[2]);
    expect($answers[1])->toBe($answers[2]);
    expect($answers[0][0])->toBe('invitation.editor_must_be_new');
});

it('accepts an address with an account that is neither a creator nor a live member (a former member), as the rule says', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $former = User::factory()->agencyStaff(Agency::factory()->createOne())->createOne();
    AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $former->id)->firstOrFail()->delete();

    pl71Invite($admin, $agency, $former->email)->assertCreated();
});

it('ignores the case of the address when it checks', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $other = User::factory()->agencyStaff(Agency::factory()->createOne())->createOne(['email' => 'mixed.case@example.com']);

    pl71Invite($admin, $agency, 'Mixed.Case@Example.com')->assertStatus(422)->assertJsonPath('errors.0.code', 'invitation.editor_must_be_new');
});

it('does not apply the new-address rule to the three existing roles (a member of another agency can still be invited as staff)', function (): void {
    $agency = Agency::factory()->createOne();
    $admin = User::factory()->agencyAdmin($agency)->createOne();
    $other = User::factory()->agencyStaff(Agency::factory()->createOne())->createOne();

    pl71Invite($admin, $agency, $other->email, 'agency_staff')->assertCreated();
});

// --- accept ------------------------------------------------------------------------------------------------------------------------------

it('lets a new person create an account from an editor invitation (positive control): the membership is an editor\'s', function (): void {
    $agency = Agency::factory()->createOne();
    [, $token] = pl71Invitation($agency, 'fresh@example.com');

    $this->postJson("/api/v1/agencies/{$agency->ulid}/invitations/create-account", [
        'token' => $token, 'name' => 'Fresh', 'last_name' => 'Editor', 'password' => PL71_STRONG, 'password_confirmation' => PL71_STRONG,
    ])->assertOk()->assertJsonPath('data.attributes.user_type', UserType::AgencyUser->value);

    $user = User::query()->where('email', 'fresh@example.com')->firstOrFail();
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('role'))->toBe(AgencyRole::AgencyEditor);
});

it('refuses to create an account from an editor invitation while the flag is off, and makes no account', function (): void {
    Feature::deactivate(EditingEnabled::NAME);
    $agency = Agency::factory()->createOne();
    [, $token] = pl71Invitation($agency, 'fresh@example.com');

    $this->postJson("/api/v1/agencies/{$agency->ulid}/invitations/create-account", [
        'token' => $token, 'name' => 'Fresh', 'last_name' => 'Editor', 'password' => PL71_STRONG, 'password_confirmation' => PL71_STRONG,
    ])->assertStatus(422)->assertJsonPath('errors.0.code', 'invitation.role_not_available');
    expect(User::query()->where('email', 'fresh@example.com')->exists())->toBeFalse();
});

it('refuses an existing account accepting an editor invitation while the flag is off', function (): void {
    $agency = Agency::factory()->createOne();
    [, $token] = pl71Invitation($agency, 'plain@example.com');
    $user = User::factory()->createOne(['email' => 'plain@example.com', 'type' => UserType::AgencyUser]);
    Feature::deactivate(EditingEnabled::NAME);

    $this->actingAs($user)->postJson("/api/v1/agencies/{$agency->ulid}/invitations/accept", ['token' => $token])
        ->assertStatus(422)->assertJsonPath('errors.0.code', 'invitation.role_not_available');
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $user->id)->exists())->toBeFalse();
});

it('lets an existing account that is neither creator nor member accept an editor invitation (positive control)', function (): void {
    $agency = Agency::factory()->createOne();
    [, $token] = pl71Invitation($agency, 'plain@example.com');
    $user = User::factory()->createOne(['email' => 'plain@example.com', 'type' => UserType::AgencyUser]);

    $this->actingAs($user)->postJson("/api/v1/agencies/{$agency->ulid}/invitations/accept", ['token' => $token])->assertOk();
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $user->id)->value('role'))->toBe(AgencyRole::AgencyEditor);
});

it('refuses a creator accepting an editor invitation made before they became one', function (): void {
    $agency = Agency::factory()->createOne();
    $creatorUser = Creator::factory()->approved()->create()->user()->firstOrFail();
    [, $token] = pl71Invitation($agency, $creatorUser->email);

    $this->actingAs($creatorUser)->postJson("/api/v1/agencies/{$agency->ulid}/invitations/accept", ['token' => $token])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'invitation.editor_must_be_new');
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $creatorUser->id)->exists())->toBeFalse();
});

it('refuses a member of another agency accepting an editor invitation', function (): void {
    $agency = Agency::factory()->createOne();
    $member = User::factory()->agencyStaff(Agency::factory()->createOne())->createOne();
    [, $token] = pl71Invitation($agency, $member->email);

    $this->actingAs($member)->postJson("/api/v1/agencies/{$agency->ulid}/invitations/accept", ['token' => $token])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'invitation.editor_must_be_new');
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $member->id)->count())->toBe(1);
});

it('refuses an editor\'s account accepting ANY invitation of another agency (one agency per editor)', function (): void {
    $editor = User::factory()->agencyEditor(Agency::factory()->createOne())->createOne();
    $other = Agency::factory()->createOne();
    [, $token] = pl71Invitation($other, $editor->email, AgencyRole::AgencyStaff);

    $this->actingAs($editor)->postJson("/api/v1/agencies/{$other->ulid}/invitations/accept", ['token' => $token])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'invitation.editor_must_be_new');
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $editor->id)->count())->toBe(1);
});

it('still lets a staff member of one agency accept a staff invitation of another (no change for the existing roles)', function (): void {
    $member = User::factory()->agencyStaff(Agency::factory()->createOne())->createOne();
    $other = Agency::factory()->createOne();
    [, $token] = pl71Invitation($other, $member->email, AgencyRole::AgencyStaff);

    $this->actingAs($member)->postJson("/api/v1/agencies/{$other->ulid}/invitations/accept", ['token' => $token])->assertOk();
    expect(AgencyMembership::query()->withoutGlobalScopes()->where('user_id', $member->id)->count())->toBe(2);
});
