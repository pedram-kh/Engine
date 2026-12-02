<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Exceptions\AssignmentTransitionException;
use App\Modules\Campaigns\Mail\InviteReceivedMail;
use App\Modules\Campaigns\Mail\NotSelectedMail;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\AssignmentNotSelectedNotice;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\CampaignAssignmentStateMachine;
use App\Modules\Creators\Features\MissingCreatorMailsEnabled;
use App\Modules\Creators\Models\Contract;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Portal\Models\WaveClientCreator;
use App\Modules\Strategy\Enums\CreatorDecisionStatus;
use App\Modules\Strategy\Models\WaveCreatorDecision;
use App\Modules\Strategy\Models\WaveScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S7: "not selected" on a wave. One world per test: a wave linked to a wave campaign, the five flags on.
 */

function ns61World(): array
{
    Mail::fake();
    $w = F::world();
    Pl61Fixtures::allFlags();

    return $w;
}

/** @return TestResponse<JsonResponse> */
function ns61Post(array $w, $user, $slot, array $body = [], bool $arm = true): TestResponse
{
    $arm && Pl61Fixtures::allFlags(); // the array Pennant store is flushed by every processed (sync) job; the database store is not

    return Pl61Current::test()->actingAs($user)->postJson(F::url($w, "{$slot->ulid}/not-selected"), $body);
}

function ns61Assignment(array $w, $creator): CampaignAssignment
{
    return CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $w['campaign']->id)->where('creator_id', $creator->id)->latest('id')->firstOrFail();
}

it('invited candidate: ends as not_selected under its own verb, slot stays, card to Dropped, tick gone, client answers kept, creator told once', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    F::card(ns61Assignment($w, $creator));
    WaveClientCreator::query()->create(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'market_id' => $slot->market_id, 'wave_id' => $w['wave']->id, 'wave_creator_id' => $slot->id, 'creator_id' => $creator->id, 'put_forward_by_user_id' => $w['admin']->id, 'put_forward_at' => now()]);
    WaveCreatorDecision::factory()->createOne(['wave_creator_id' => $slot->id, 'status' => CreatorDecisionStatus::SuggestAnother, 'comment' => 'swap']);

    ns61Post($w, $w['manager'], $slot)->assertOk()->assertJsonPath('meta.told', true);

    $a = ns61Assignment($w, $creator);
    expect($a->status)->toBe(AssignmentStatus::Cancelled)
        ->and($a->cancelled_reason)->toBe('not_selected')
        ->and($a->cancelled_by_user_id)->toBe($w['manager']->id)
        ->and(DB::table('wave_creators')->where('id', $slot->id)->exists())->toBeTrue()
        ->and(WaveClientCreator::query()->where('wave_creator_id', $slot->id)->count())->toBe(0)
        ->and(WaveCreatorDecision::query()->where('wave_creator_id', $slot->id)->count())->toBe(1)
        ->and(F::card($a)->column?->stage_key)->toBe('dropped')
        // Its own verb; erasure's and the Dropped automation's verb is NOT used, and the agency gets no erasure notice.
        ->and(AuditLog::query()->where('action', 'assignment.not_selected')->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'assignment.cancelled')->count())->toBe(0)
        ->and(Notification::query()->where('type', NotificationType::AssignmentCancelled->value)->count())->toBe(0);

    $meta = AuditLog::query()->where('action', 'assignment.not_selected')->firstOrFail()->metadata ?? [];
    expect(array_keys($meta))->toBe(['from', 'to', 'reason', 'wave', 'has_note']);

    Mail::assertQueued(NotSelectedMail::class, 1);
    $row = Notification::query()->where('type', NotificationType::AssignmentNotSelected->value)->firstOrFail();
    expect(array_keys($row->data ?? []))->toEqualCanonicalizing(['campaign_name', 'assignment_ulid']);
});

it('the note: stored, max 500, never in mail, push data, notification or audit', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    $secret = 'Your hair colour was not right for it';

    ns61Post($w, $w['admin'], $slot, ['note' => str_repeat('a', 501)])->assertUnprocessable();
    expect(ns61Assignment($w, $creator)->status)->toBe(AssignmentStatus::Invited);
    ns61Post($w, $w['admin'], $slot, ['note' => $secret])->assertOk();

    expect(AssignmentNotSelectedNotice::query()->count())->toBe(1)
        ->and(AssignmentNotSelectedNotice::query()->firstOrFail()->note)->toBe($secret);
    $blob = json_encode([AuditLog::query()->get()->map(fn ($a) => [$a->metadata, $a->before, $a->after])->all(), Notification::query()->get()->map->data->all()]);
    expect($blob)->not->toContain('hair colour');
    Mail::assertQueued(NotSelectedMail::class, function (NotSelectedMail $m): bool {
        return ! str_contains($m->render(), 'hair colour') && ! str_contains((string) $m->envelope()->subject, 'hair');
    });
    expect(AuditLog::query()->where('action', 'assignment.not_selected')->firstOrFail()->metadata['has_note'] ?? null)->toBeTrue();

    // 500 exactly is fine.
    $other = F::invitee($w['campaign']);
    ns61Post($w, $w['admin'], F::slot($w, $other), ['note' => str_repeat('é', 500)])->assertOk();
});

it('a silent applicant: the same message, the outcome only, and nothing about having been a candidate', function (): void {
    $w = ns61World();
    $w['campaign']->forceFill(['status' => 'active'])->save();
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $slot = F::slot($w, $a['creator']);

    // Before: the creator sees nothing (pending, no assignment).
    Pl61Current::test()->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->assertJsonCount(0, 'data');

    ns61Post($w, $w['admin'], $slot)->assertOk()->assertJsonPath('meta.told', true);

    $assignment = ns61Assignment($w, $a['creator']);
    $marker = AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->firstOrFail();
    expect($marker->revealed_at)->not->toBeNull()->and($marker->reveal_reason)->toBe('not_selected');

    Pl61Fixtures::allFlags();
    $rows = Pl61Current::test()->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->assertJsonCount(1, 'data')->json('data');
    $encoded = (string) json_encode($rows);
    expect($encoded)->toContain('not_selected');
    expect($encoded)->not->toContain('"accepted"');
    expect($encoded)->not->toContain('contracted');
    Mail::assertQueued(NotSelectedMail::class, 1);
});

it('refused: a pending application, a card in Filming, an already declined row, a contract attached; nothing changes', function (): void {
    $w = ns61World();

    $applicant = F::applicant($w['campaign']);
    ns61Post($w, $w['admin'], F::slot($w, $applicant))->assertUnprocessable()->assertJsonPath('errors.0.code', 'not_selected.pending_application');

    $working = F::invitee($w['campaign'], AssignmentStatus::Contracted);
    $workingSlot = F::slot($w, $working);
    $card = F::card(ns61Assignment($w, $working));
    $card->forceFill(['column_id' => DB::table('board_columns')->where('board_id', $card->board_id)->where('stage_key', 'filming')->value('id')])->save();
    ns61Post($w, $w['admin'], $workingSlot)->assertUnprocessable()->assertJsonPath('errors.0.code', 'not_selected.in_work');

    $declined = F::invitee($w['campaign'], AssignmentStatus::Declined);
    ns61Post($w, $w['admin'], F::slot($w, $declined))->assertUnprocessable()->assertJsonPath('errors.0.code', 'not_selected.wrong_state');

    $withContract = F::invitee($w['campaign'], AssignmentStatus::Accepted);
    ns61Assignment($w, $withContract)->forceFill(['contract_id' => Contract::factory()->create()->id])->save();
    ns61Post($w, $w['admin'], F::slot($w, $withContract))->assertUnprocessable()->assertJsonPath('errors.0.code', 'not_selected.contract_attached');

    expect(AuditLog::query()->where('action', 'assignment.not_selected')->count())->toBe(0)
        ->and(AssignmentNotSelectedNotice::query()->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('client approved: refused until the agency confirms the warning', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign'], AssignmentStatus::Accepted);
    $slot = F::slot($w, $creator);
    WaveCreatorDecision::factory()->createOne(['wave_creator_id' => $slot->id, 'status' => CreatorDecisionStatus::Approved]);

    ns61Post($w, $w['admin'], $slot)->assertUnprocessable()->assertJsonPath('errors.0.code', 'not_selected.needs_confirmation');
    expect(ns61Assignment($w, $creator)->status)->toBe(AssignmentStatus::Accepted);

    ns61Post($w, $w['admin'], $slot, ['confirm_client_approved' => true])->assertOk();
    expect(ns61Assignment($w, $creator)->status)->toBe(AssignmentStatus::Cancelled);
});

it('roles, tenancy and flags: staff 403, another agency 404, any of the five flags off 404, nothing written', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    $other = User::factory()->agencyAdmin($w['otherAgency'])->createOne();

    ns61Post($w, $w['staff'], $slot)->assertForbidden();
    ns61Post($w, $other, $slot)->assertNotFound();
    foreach (['waves_enabled', 'strategy_enabled', 'creators_scripts_enabled', 'portal_enabled', 'handoff_enabled'] as $flag) {
        Feature::deactivate($flag);
        expect(ns61Post($w, $w['admin'], $slot, [], false)->status())->toBe(404, $flag);
        Feature::activate($flag);
    }
    expect(ns61Assignment($w, $creator)->status)->toBe(AssignmentStatus::Invited)
        ->and(AuditLog::query()->where('action', 'assignment.not_selected')->count())->toBe(0);
    Mail::assertNothingQueued();
});

it('all remaining: the ticked invited and accepted candidates, never a pending application; each on its own; the result says who was told', function (): void {
    $w = ns61World();
    $invited = F::invitee($w['campaign']);
    $accepted = F::invitee($w['campaign'], AssignmentStatus::Accepted);
    $declined = F::invitee($w['campaign'], AssignmentStatus::Declined);
    $pending = F::applicant($w['campaign']);
    $slots = [F::slot($w, $invited), F::slot($w, $accepted), F::slot($w, $declined), F::slot($w, $pending)];

    Pl61Fixtures::allFlags();
    $remaining = Pl61Current::test()->actingAs($w['admin'])->getJson(F::url($w, 'not-selected/remaining'))->assertOk()->json('data');
    expect($remaining['slots'])->toEqualCanonicalizing([$slots[0]->ulid, $slots[1]->ulid])->and($remaining['pending_applications'])->toBe(1);

    Pl61Fixtures::allFlags();
    $res = Pl61Current::test()->actingAs($w['admin'])->postJson(F::url($w, 'not-selected'), ['slots' => array_map(fn ($s) => $s->ulid, $slots)])->assertOk()->json('meta');
    $outcomes = array_count_values(array_column($res['results'], 'outcome'));
    ksort($outcomes);
    $codes = array_values(array_filter(array_column($res['results'], 'code')));
    sort($codes);
    expect($outcomes)->toBe(['refused' => 2, 'told' => 2])
        ->and($res['told'])->toBe(2)
        ->and($codes)->toBe(['not_selected.pending_application', 'not_selected.wrong_state'])
        ->and($res['pending_applications'])->toBe(1);
    Mail::assertQueued(NotSelectedMail::class, 2);
    expect(ns61Assignment($w, $invited)->status)->toBe(AssignmentStatus::Cancelled)
        ->and(ns61Assignment($w, $accepted)->status)->toBe(AssignmentStatus::Cancelled)
        ->and(ns61Assignment($w, $declined)->status)->toBe(AssignmentStatus::Declined)
        ->and(CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $pending->id)->count())->toBe(0);
});

it('the creator sees the outcome and the note in the app: wave_status not_selected, the note only there; an applicant reads rejected, never accepted', function (): void {
    $w = ns61World();
    $listed = Campaign::factory()->listed()->make()->getAttributes();
    $w['campaign']->forceFill(array_diff_key($listed, array_flip(['ulid', 'agency_id', 'brand_id', 'name', 'campaign_type', 'slug', 'id'])))->save();
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    ns61Post($w, $w['admin'], F::slot($w, $a['creator']), ['note' => 'Thank you for applying, we went another way'])->assertOk();

    Pl61Fixtures::allFlags();
    $rows = Pl61Current::test()->actingAs($a['user'])->getJson('/api/v1/creators/me/assignments')->assertOk()->json('data');
    expect($rows[0]['attributes']['wave_status'])->toBe('not_selected')
        ->and($rows[0]['attributes']['not_selected_note'])->toBe('Thank you for applying, we went another way');

    Pl61Fixtures::allFlags();
    $detail = Pl61Current::test()->actingAs($a['user'])->getJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}")->assertOk();
    expect($detail->json('data.attributes.application_status'))->toBe('rejected')
        ->and(json_encode($detail->json()))->not->toContain('"accepted"');
});

it('the agency sees "Not selected": the slot detail, and the board card label (the column is Dropped); the step-5 status stays declined', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    ns61Post($w, $w['admin'], $slot)->assertOk();

    Pl61Fixtures::allFlags();
    $found = null;
    $walk = function (mixed $node) use (&$walk, &$found, $slot): void {
        if (is_array($node)) {
            if (($node['id'] ?? null) === $slot->ulid && isset($node['detail'])) {
                $found = $node;
            }
            array_map($walk, $node);
        }
    };
    $walk(Pl61Current::test()->actingAs($w['admin'])->getJson(F::url($w))->assertOk()->json());
    $row = is_array($found) ? $found : [];
    expect($row['status'] ?? null)->toBe('declined')->and($row['detail'] ?? null)->toBe('not_selected')->and($row['board']['stage'] ?? null)->toBe('dropped');
});

it('S8: invited again after "not selected" (same row, offer renewed, re-invite wording); erasure-cancelled rows stay closed; no self re-apply', function (): void {
    $w = ns61World();
    $listed = Campaign::factory()->listed()->make()->getAttributes();
    $w['campaign']->forceFill(array_diff_key($listed, array_flip(['ulid', 'agency_id', 'brand_id', 'name', 'campaign_type', 'slug', 'id'])))->save();
    $a = Pl61Fixtures::applicant($w);
    Pl61Current::test()->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    ns61Post($w, $w['admin'], F::slot($w, $a['creator']))->assertOk();
    $before = ns61Assignment($w, $a['creator']);

    // No self re-apply: the creator is not offered a second application to the same campaign.
    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($a['user'])->postJson("/api/v1/creators/me/jobs/{$w['campaign']->ulid}/apply", [])->assertStatus(409);
    expect(CampaignApplication::query()->withoutGlobalScopes()->where('creator_id', $a['creator']->id)->where('campaign_id', $w['campaign']->id)->count())->toBe(1);

    // The agency invites again.
    Pl61Fixtures::allFlags();
    Feature::activate(MissingCreatorMailsEnabled::NAME);
    Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", ['creator_id' => $a['creator']->ulid, 'agreed_fee_minor_units' => 400_00, 'agreed_fee_currency' => 'EUR'])->assertOk();

    $after = ns61Assignment($w, $a['creator']);
    expect($after->id)->toBe($before->id)
        ->and($after->status)->toBe(AssignmentStatus::Invited)
        ->and($after->cancelled_reason)->toBeNull()
        ->and($after->agreed_fee_minor_units)->toBe(400_00)
        ->and(AuditLog::query()->where('action', 'assignment.re_invited')->count())->toBe(1);
    Mail::assertQueued(InviteReceivedMail::class, fn ($m) => $m->outcome === 're_offer_candidate');

    // An erasure-cancelled row is not reopened by an invite.
    $erased = F::invitee($w['campaign'], AssignmentStatus::Cancelled);
    ns61Assignment($w, $erased)->forceFill(['cancelled_reason' => 'creator_account_erased'])->save();
    Pl61Fixtures::allFlags();
    Pl61Current::test()->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", ['creator_id' => $erased->ulid, 'agreed_fee_minor_units' => 400_00, 'agreed_fee_currency' => 'EUR'])->assertOk();
    expect(ns61Assignment($w, $erased)->status)->toBe(AssignmentStatus::Cancelled);
});

it('S8: the machine itself refuses to reopen anything cancelled for another reason', function (): void {
    $w = ns61World();
    $erased = F::invitee($w['campaign'], AssignmentStatus::Cancelled);
    $a = ns61Assignment($w, $erased);
    $a->forceFill(['cancelled_reason' => 'creator_account_erased'])->save();

    expect(fn () => app(CampaignAssignmentStateMachine::class)->reinviteAfterNotSelected($a, 100, 'EUR', null, null, null, $w['admin']))
        ->toThrow(AssignmentTransitionException::class);
});

it('S13: "not selected" frees the creator\'s dates, archives the scripts, and tells nobody but the creator', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    F::card(ns61Assignment($w, $creator));
    $assignment = ns61Assignment($w, $creator);
    CreatorAvailabilityBlock::factory()->createOne(['creator_id' => $creator->id, 'assignment_id' => $assignment->id]);
    $script = ScriptFixtures::script($slot);

    ns61Post($w, $w['admin'], $slot)->assertOk();

    expect(CreatorAvailabilityBlock::query()->where('assignment_id', $assignment->id)->count())->toBe(0)
        ->and(DB::table('wave_scripts')->where('id', $script->id)->value('archived_at'))->not->toBeNull()
        ->and(DB::table('wave_scripts')->where('id', $script->id)->value('wave_creator_id'))->toBeNull();
    // The only notification written is the creator's; no agency user, no client, no erasure notice.
    expect(Notification::query()->count())->toBe(1)
        ->and(Notification::query()->firstOrFail()->recipient_user_id)->toBe($creator->user_id);
    Mail::assertQueued(NotSelectedMail::class, 1);
    Mail::assertQueuedCount(1);
});

it('S13: the notice leaves only after the commit: a failure inside the transaction tells the creator nothing', function (): void {
    $w = ns61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    F::card(ns61Assignment($w, $creator));
    // A failure after the assignment ended, inside the same transaction.
    ScriptFixtures::script($slot);
    WaveScript::saving(function (): void {
        throw new RuntimeException('forced failure');
    });

    ns61Post($w, $w['admin'], $slot)->assertServerError();

    expect(ns61Assignment($w, $creator)->status)->not->toBe(AssignmentStatus::Cancelled)
        ->and(Notification::query()->count())->toBe(0);
    Mail::assertNothingQueued();
    WaveScript::flushEventListeners();
});
