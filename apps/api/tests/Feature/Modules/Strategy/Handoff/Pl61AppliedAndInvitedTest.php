<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Enums\CampaignApplicationStatus;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 close-out (R5) — the origin of a wave creator who applied AND was separately invited. Two orders are possible, and the
 * test pins what the creator reads and that every place reads the same state:
 *
 *   1. she applied (pending), then the agency invited her directly: the invite answers the application (D3b), she is Invited
 *      with an offer to answer, and her job page says her application was accepted;
 *   2. she applied, the agency accepted the application (a silent candidate), then invited her directly: the second act is
 *      the idempotent no-op, nothing new is made or sent, and she still reads "applied" (pending).
 */

/** @return TestResponse<JsonResponse> */
function ai61Invite(array $w, array $a): TestResponse
{
    return Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", [
        'creator_id' => $a['creator']->ulid,
        'agreed_fee_minor_units' => 500_000,
        'agreed_fee_currency' => 'EUR',
    ]);
}

/** What she reads, in every creator-facing place, in one array. */
function ai61Reads(array $w, array $a): array
{
    Pl61Fixtures::allFlags();
    $list = Pl61Current::test()->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->json('data');
    $job = Pl61Current::test()->actingAs($a['user'])->getJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}")->assertOk()->json('data.attributes');

    return [
        'rows' => count($list),
        'wave_status' => $list[0]['attributes']['wave_status'] ?? null,
        'status' => $list[0]['attributes']['status'] ?? null,
        'application_status' => $job['application_status'],
    ];
}

it('1: applied, then invited directly: Invited with an offer, the application settled as accepted, one assignment, one consistent state', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w);

    ai61Invite($w, $a)->assertCreated();

    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();
    expect(CampaignAssignment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($assignment->status)->toBe(AssignmentStatus::Invited)
        ->and($assignment->agreed_fee_minor_units)->toBe(500_000)
        // An invited creator's marker is never hidden (only an applicant's silent acceptance writes a hidden one).
        ->and(AssignmentCandidateMarker::query()->where('hidden', true)->count())->toBe(0)
        ->and($a['application']->refresh()->status)->toBe(CampaignApplicationStatus::Accepted);

    $reads = ai61Reads($w, $a);
    expect($reads)->toBe(['rows' => 1, 'wave_status' => 'invited', 'status' => 'invited', 'application_status' => 'accepted']);

    // She answers the invitation: the same row moves on to candidate, and her job page still agrees with it.
    Pl61Current::test()->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/accept")->assertOk();
    expect(ai61Reads($w, $a))->toBe(['rows' => 1, 'wave_status' => 'candidate', 'status' => 'accepted', 'application_status' => 'accepted']);

    // She was told once, as an invitation (the candidate wording), not twice as an invitation and as an accepted application.
    expect(Notification::query()->where('recipient_user_id', $a['user']->id)->where('type', 'assignment.invited')->count())->toBe(1);
});

it('2: applied and accepted silently, then invited directly: nothing new is made or sent, and she still reads applied', function (): void {
    Mail::fake();
    Pl61Fixtures::allFlags();
    $w = Pl61Fixtures::world();
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $before = ai61Reads($w, $a);
    $assignmentId = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail()->id;

    ai61Invite($w, $a)->assertOk();

    expect(CampaignAssignment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail()->id)->toBe($assignmentId)
        ->and(AssignmentCandidateMarker::query()->whereNull('revealed_at')->where('hidden', true)->count())->toBe(1)
        ->and(Notification::query()->where('recipient_user_id', $a['user']->id)->count())->toBe(0);
    Mail::assertNothingQueued();
    expect(ai61Reads($w, $a))->toBe($before)
        ->and($before)->toBe(['rows' => 0, 'wave_status' => null, 'status' => null, 'application_status' => 'pending']);
});
