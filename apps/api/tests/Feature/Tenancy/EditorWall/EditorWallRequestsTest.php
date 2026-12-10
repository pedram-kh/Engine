<?php

declare(strict_types=1);

use App\Core\Tenancy\CurrentAgencyRole;
use App\Core\Tenancy\EditorWall;
use App\Core\Tenancy\TenancyContext;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Agencies\Models\AgencyFile;
use App\Modules\Agencies\Models\AgencyUserInvitation;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Identity\Models\User;
use App\Modules\Messaging\Features\MessagesV2InboxEnabled;
use App\Modules\TalentPools\Models\TalentPool;
use App\Modules\TrackedJobs\Models\TrackedJob;
use App\Modules\Waves\Steps\WaveStepKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures;
use Tests\Support\TrackerFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
| PL-7.1 — the editor wall, by real requests (pl-7-plan.md §3), with the exception handler on and `app.debug` off (production rendering):
|  - one route of every agency module with real ids: an editor gets 404, byte-identical to a non-member's 404; staff gets 200;
|  - an editor of A reaches nothing of B (B's real ids), and B's admin reaches it (positive control);
|  - admin, manager and staff get byte-identical answers with `editing_enabled` on and off;
|  - with the flag off after an editor exists: the editor is still refused, and can still read and change their own account and sign out;
|  - the second layer: an agency route put on the allow-list by mistake still refuses an editor in its policy.
*/

/** @return array<string, mixed> */
function pl71Requests(): array
{
    $w = CreatorFixtures::world();
    Pl62Fixtures::allFlags();
    $creator = CreatorFixtures::invitee($w['campaign']);
    $pool = TalentPool::factory()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    $file = AgencyFile::factory()->create(['agency_id' => $w['agency']->id]);
    $a = "/api/v1/agencies/{$w['agency']->ulid}";

    // One GET per agency module, real ids of agency A. Key = module.
    $urls = [
        'Agencies' => "{$a}/members",
        'Boards' => "{$a}/campaigns/{$w['campaign']->ulid}/board",
        'Brands' => "{$a}/brands/{$w['brand']->ulid}",
        'Campaigns' => "{$a}/campaigns/{$w['campaign']->ulid}",
        'Messaging' => "{$a}/campaigns/{$w['campaign']->ulid}/message-threads",
        'Portal' => "{$a}/brands/{$w['brand']->ulid}/client-access",
        'Strategy' => "{$a}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}/strategy",
        'TalentPools' => "{$a}/talent-pools/{$pool->ulid}",
        'Waves' => "{$a}/brands/{$w['brand']->ulid}/waves/{$w['wave']->ulid}",
    ];

    return $w + ['urls' => $urls, 'creatorRow' => $creator, 'pool' => $pool, 'file' => $file,
        'editor' => User::factory()->agencyEditor($w['agency'])->createOne()];
}

/** @return TestResponse<Response> */
function pl71Get(User $u, string $url): TestResponse
{
    app(TenancyContext::class)->forget();

    return Pl61Current::test()->actingAs($u)->getJson($url);
}

/**
 * The 404 body without the per-response error id and request id (fresh ulids in every error envelope).
 *
 * @param  TestResponse<Response>  $r
 */
function pl71Body(TestResponse $r): string
{
    return (string) preg_replace('/"(id|request_id)":"[0-9A-Z]{26}"/', '"$1":"-"', (string) $r->getContent());
}

beforeEach(function (): void {
    config(['app.debug' => false]);
    Feature::activate(EditingEnabled::NAME);
});

it('refuses an editor on one route of EVERY agency module (real ids), answered as a non-member; staff gets 200', function (): void {
    $w = pl71Requests();
    expect(array_keys($w['urls']))->toBe(['Agencies', 'Boards', 'Brands', 'Campaigns', 'Messaging', 'Portal', 'Strategy', 'TalentPools', 'Waves']);

    foreach ($w['urls'] as $module => $url) {
        $asStaff = pl71Get($w['staff'], $url);
        expect($asStaff->status())->toBe(200, "{$module}: staff (positive control)");

        $asEditor = pl71Get($w['editor'], $url);
        expect($asEditor->status())->toBe(404, "{$module}: editor");

        $asStranger = pl71Get($w['otherAdmin'], $url);
        expect($asStranger->status())->toBe(404, "{$module}: non-member");
        expect(pl71Body($asEditor))->toBe(pl71Body($asStranger), "{$module}: the editor's 404 is the non-member's 404");
        expect((string) $asEditor->getContent())->not->toContain((string) $w['brand']->name);
    }
});

it('refuses an editor a WRITE too, and nothing is written (rename a brand)', function (): void {
    $w = pl71Requests();
    $url = "/api/v1/agencies/{$w['agency']->ulid}/brands/{$w['brand']->ulid}";
    $name = $w['brand']->name;

    $this->actingAs($w['editor'])->patchJson($url, ['name' => 'Editor rename'])->assertNotFound();
    expect($w['brand']->refresh()->name)->toBe($name);

    app(TenancyContext::class)->forget();
    $this->actingAs($w['admin'])->patchJson($url, ['name' => 'Admin rename'])->assertOk();
    expect($w['brand']->refresh()->name)->toBe('Admin rename');
});

it('lets an editor of agency A reach nothing of agency B with B\'s real ids; B\'s admin reaches each (positive control)', function (): void {
    $a = pl71Requests();
    $b = pl71Requests();
    $editorOfA = $a['editor'];

    foreach ($b['urls'] as $module => $url) {
        expect(pl71Get($b['admin'], $url)->status())->toBe(200, "{$module}: B's admin");
        expect(pl71Get($editorOfA, $url)->status())->toBe(404, "{$module}: A's editor on B");
    }
    // A's ids under B's agency url, and B's ids under A's: both 404 for A's editor.
    $mixed = "/api/v1/agencies/{$a['agency']->ulid}/brands/{$b['brand']->ulid}";
    expect(pl71Get($editorOfA, $mixed)->status())->toBe(404);
});

it('gives admin, manager and staff byte-identical answers with editing_enabled on and off', function (): void {
    $w = pl71Requests();
    foreach (['admin', 'manager', 'staff'] as $who) {
        foreach ($w['urls'] as $module => $url) {
            Feature::deactivate(EditingEnabled::NAME);
            $off = pl71Get($w[$who], $url);
            Feature::activate(EditingEnabled::NAME);
            $on = pl71Get($w[$who], $url);
            expect($on->status())->toBe($off->status(), "{$who} {$module}");
            // A signed link (the brand logo) is made per request: across a second boundary its expiry reads 3599 against 3600 and
            // its signature differs (CI run 48524484726). Only the VALUES of its time and signature parameters (X-Amz-Date,
            // X-Amz-Expires, X-Amz-Signature) are blanked; the host, the path, the object key and every other parameter are compared.
            $unsigned = static fn (string $body): string => (string) preg_replace('/(X-Amz-(?:Date|Expires|Signature)=)[^&"]*/', '$1-', $body);
            expect($unsigned((string) $on->getContent()))->toBe($unsigned((string) $off->getContent()), "{$who} {$module}");
        }
    }
});

it('keeps an editor refused after the flag is switched off, while they can still read and change their own account and sign out', function (): void {
    $w = pl71Requests();
    Feature::deactivate(EditingEnabled::NAME);

    foreach ($w['urls'] as $module => $url) {
        expect(pl71Get($w['editor'], $url)->status())->toBe(404, $module);
    }

    pl71Get($w['editor'], '/api/v1/me')->assertOk()->assertJsonPath('data.attributes.features.editing', false);
    $this->actingAs($w['editor'])->patchJson('/api/v1/me', ['preferred_language' => 'de'])->assertOk();
    expect($w['editor']->refresh()->preferred_language)->toBe('de');
    pl71Get($w['editor'], '/api/v1/me/notifications')->assertOk();
    pl71Get($w['editor'], '/api/v1/me/notification-preferences')->assertOk();
    $this->actingAs($w['editor'])->postJson('/api/v1/auth/logout')->assertSuccessful();
});

it('tells an editor, in their own session payload, their role and agency and the flag, and nothing of the agency\'s work', function (bool $flagOn): void {
    $w = pl71Requests();
    $flagOn ? Feature::activate(EditingEnabled::NAME) : Feature::deactivate(EditingEnabled::NAME);

    $me = pl71Get($w['editor'], '/api/v1/me')->assertOk();
    expect($me->json('data.attributes.user_type'))->toBe('agency_user');
    expect($me->json('data.attributes.features.editing'))->toBe($flagOn);
    expect($me->json('data.relationships.agency_memberships.data'))->toBe([
        ['agency_id' => $w['agency']->ulid, 'agency_name' => $w['agency']->name, 'role' => 'agency_editor'],
    ]);
    $body = (string) $me->getContent();
    foreach ([$w['brand']->name, $w['admin']->email, $w['staff']->email, $w['campaign']->ulid, $w['wave']->ulid] as $other) {
        expect($body)->not->toContain((string) $other);
    }
})->with(['flag on' => [true], 'flag off' => [false]]);

it('answers an editor on the creator routes as an account with no creator: 404 or empty, never data', function (): void {
    $w = pl71Requests();
    $r = pl71Get($w['editor'], '/api/v1/creators/me');
    expect($r->status())->toBeIn([403, 404]);
    foreach (['/api/v1/creators/me/assignments', '/api/v1/creators/me/jobs', '/api/v1/creators/me/relationship-threads'] as $url) {
        $r = pl71Get($w['editor'], $url);
        expect($r->status() === 200 ? $r->json('data') : [])->toBe([], $url.' '.$r->status());
    }
});

it('lets an editor read only the tracked jobs they started, never a colleague\'s', function (): void {
    $w = pl71Requests();
    $colleagues = TrackedJob::factory()->create(['agency_id' => $w['agency']->id, 'initiator_user_id' => $w['staff']->id]);
    $own = TrackedJob::factory()->create(['agency_id' => $w['agency']->id, 'initiator_user_id' => $w['editor']->id]);

    pl71Get($w['editor'], "/api/v1/jobs/{$colleagues->ulid}")->assertNotFound();
    pl71Get($w['editor'], "/api/v1/jobs/{$own->ulid}")->assertOk();
    pl71Get($w['manager'], "/api/v1/jobs/{$colleagues->ulid}")->assertOk(); // a colleague still can (no change)
});

it('refuses an editor the bulk creator invitation (an agency route outside tenancy.agency), and writes nothing', function (): void {
    $w = pl71Requests();
    $before = AgencyUserInvitation::query()->withoutGlobalScopes()->count();
    $r = $this->actingAs($w['editor'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/creators/invitations/bulk", []);
    expect($r->status())->toBeIn([403, 404]);
    expect(AgencyUserInvitation::query()->withoutGlobalScopes()->count())->toBe($before);
});

it('refuses an editor as the owner of agency work (a creator relationship); staff can be the owner', function (): void {
    $w = pl71Requests();
    AgencyCreatorRelation::factory()->create(['agency_id' => $w['agency']->id, 'creator_id' => $w['creatorRow']->id]);
    Feature::activate(MessagesV2InboxEnabled::NAME);
    $url = "/api/v1/agencies/{$w['agency']->ulid}/creators/{$w['creatorRow']->ulid}/owner";
    $this->actingAs($w['admin'])->patchJson($url, ['owner_user_id' => $w['editor']->ulid])->assertStatus(422)->assertJsonPath('errors.0.code', 'owner.not_a_member');
    app(TenancyContext::class)->forget();
    $this->actingAs($w['admin'])->patchJson($url, ['owner_user_id' => $w['staff']->ulid])->assertOk();
});

// --- the second layer ---------------------------------------------------------------------------------------------------------------------

it('the second layer: a route put on the allow-list by mistake still refuses an editor in its policy; staff passes', function (string $module, string $name): void {
    $w = pl71Requests();
    AgencyCreatorRelation::factory()->create(['agency_id' => $w['agency']->id, 'creator_id' => $w['creatorRow']->id]);
    app(EditorWall::class)->withExtra($name);
    $a = "/api/v1/agencies/{$w['agency']->ulid}";
    $url = match ($module) {
        'AgencyFiles' => "{$a}/files/{$w['file']->ulid}",
        'CreatorRelations' => "{$a}/creators",
        'CreatorDetail' => "{$a}/creators/{$w['creatorRow']->ulid}",
        default => $w['urls'][$module],
    };

    expect(pl71Get($w['staff'], $url)->status())->toBe(200);
    $asEditor = pl71Get($w['editor'], $url);
    expect($asEditor->status())->toBeIn([403, 404], "{$module} {$name}: editor got {$asEditor->status()}");
})->with([
    ['Brands', 'brands.show'],
    ['Campaigns', 'campaigns.show'],
    ['TalentPools', 'talent-pools.show'],
    ['Waves', 'waves.show'],
    ['Strategy', 'waves.strategy.show'],
    ['Portal', 'client-access.index'],
    ['AgencyFiles', 'agencies.files.show'],
    ['CreatorRelations', 'agencies.creators.index'],
    ['CreatorDetail', 'agencies.creators.show'],
]);

it('the allow-list lets a listed route through the wall (the mechanism\'s positive control): the members list becomes reachable', function (): void {
    $w = pl71Requests();
    expect(pl71Get($w['editor'], $w['urls']['Agencies'])->status())->toBe(404);
    app(EditorWall::class)->withExtra('agencies.members.index');
    // The members list has no policy (a controller with no gate): ONLY the wall keeps an editor from it.
    expect(pl71Get($w['editor'], $w['urls']['Agencies'])->status())->toBe(200);
});

it('CurrentAgencyRole: null for an editor (never a member to a policy), the role for the others; isEditor only for the editor', function (): void {
    $w = pl71Requests();
    app(TenancyContext::class)->setAgencyId($w['agency']->id);

    expect(CurrentAgencyRole::for($w['editor']))->toBeNull();
    expect(CurrentAgencyRole::isEditor($w['editor']))->toBeTrue();
    expect(CurrentAgencyRole::for($w['staff']))->toBe(AgencyRole::AgencyStaff);
    expect(CurrentAgencyRole::isEditor($w['staff']))->toBeFalse();
    expect(CurrentAgencyRole::for($w['admin']))->toBe(AgencyRole::AgencyAdmin);
    expect(CurrentAgencyRole::canManage($w['editor']))->toBeFalse();
    app(TenancyContext::class)->forget();
});

it('the second layer in CreatorPolicy: an editor\'s membership gives no access to the agency\'s creators; staff\'s does', function (): void {
    $w = pl71Requests();
    AgencyCreatorRelation::factory()->create(['agency_id' => $w['agency']->id, 'creator_id' => $w['creatorRow']->id]);

    expect(Gate::forUser($w['staff'])->allows('view', $w['creatorRow']))->toBeTrue();
    expect(Gate::forUser($w['editor'])->allows('view', $w['creatorRow']))->toBeFalse();
});

it('refuses an editor as the owner of a wave step; a staff member can be (positive control)', function (): void {
    $w = TrackerFixtures::world();
    $editor = User::factory()->agencyEditor($w['agency'])->createOne();
    $step = TrackerFixtures::step($w['wave'], WaveStepKey::STATICS_DESIGN_V1);
    $url = TrackerFixtures::url($w['agency'], $w['brand'], $w['wave'], 'steps/'.$step->ulid);

    TrackerFixtures::call($w['admin'], 'PATCH', $url, ['owner' => $editor->ulid])->assertStatus(422)->assertJsonPath('errors.0.code', 'step.owner_not_a_member');
    TrackerFixtures::call($w['admin'], 'PATCH', $url, ['owner' => $w['member']->ulid])->assertOk();
});
