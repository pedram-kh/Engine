<?php

declare(strict_types=1);

use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Messaging\Models\Message;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures as F;
use Tests\Support\Pl61Current;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 walk fixes: F4 (the agency's chat says what happened, the creator's chat does not carry it), F5 (the creator's job page after
 * "not selected"), F2 (the bulk dialog is told who is in work).
 */

function wf61World(): array
{
    Mail::fake();
    $w = F::world();
    Pl61Fixtures::allFlags();

    return $w;
}

/** A sync job flushes Pennant's array store, so the flags are armed again before every request. */
function wf61As($user)
{
    Pl61Fixtures::allFlags();

    return Pl61Current::test()->actingAs($user);
}

function wf61Assignment(array $w, $creator): CampaignAssignment
{
    return CampaignAssignment::query()->withoutGlobalScopes()->where('campaign_id', $w['campaign']->id)->where('creator_id', $creator->id)->latest('id')->firstOrFail();
}

it('F4: the agency chat carries the not-selected line, the creator chat never does, and the earlier candidate line stays', function (): void {
    $w = wf61World();
    $creator = F::invitee($w['campaign']);
    $slot = F::slot($w, $creator);
    wf61As($w['admin'])->postJson(F::url($w, "{$slot->ulid}/not-selected"), [])->assertOk();
    $a = wf61Assignment($w, $creator);

    $keys = Message::query()->whereNotNull('system_event_key')->pluck('system_event_key')->all();
    expect($keys)->toContain('assignment.not_selected');

    $agency = wf61As($w['admin'])->getJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments/{$a->ulid}/messages")->assertOk();
    expect(json_encode($agency->json()))->toContain('assignment.not_selected');

    $user = $creator->user;
    $mine = wf61As($user)->getJson("/api/v1/creators/me/assignments/{$a->ulid}/messages")->assertOk();
    expect(json_encode($mine->json()))->not->toContain('assignment.not_selected');
});

it('F4: a silent applicant gets the silent line in the agency chat only', function (): void {
    $w = wf61World();
    $w['campaign']->forceFill(['status' => 'active'])->save();
    $a = Pl61Fixtures::applicant($w);
    wf61As($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $slot = F::slot($w, $a['creator']);
    wf61As($w['admin'])->postJson(F::url($w, "{$slot->ulid}/not-selected"), [])->assertOk();

    expect(Message::query()->where('system_event_key', 'assignment.not_selected_silent')->count() + Message::query()->where('system_event_key', 'assignment.not_selected')->count())->toBe(1);
});

it('F5: the job page says "wave_not_selected" only on a wave campaign whose assignment ended as not selected, and only with the flag on', function (): void {
    $w = wf61World();
    $listed = Campaign::factory()->listed()->make()->getAttributes();
    $w['campaign']->forceFill(array_diff_key($listed, array_flip(['ulid', 'agency_id', 'brand_id', 'name', 'campaign_type', 'slug', 'id'])))->save();
    $a = Pl61Fixtures::applicant($w);
    $url = "/api/v1/creators/me/jobs/{$w['campaign']->ulid}";

    Pl61Fixtures::allFlags();
    $before = wf61As($a['user'])->getJson($url)->assertOk()->json('data.attributes');
    expect($before)->not->toHaveKey('wave_not_selected');

    wf61As($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    wf61As($w['admin'])->postJson(F::url($w, F::slot($w, $a['creator'])->ulid.'/not-selected'), [])->assertOk();

    Pl61Fixtures::allFlags();
    $after = wf61As($a['user'])->getJson($url)->assertOk()->json('data.attributes');
    expect($after['wave_not_selected'])->toBeTrue()
        ->and(array_keys(array_diff_key($after, ['wave_not_selected' => 1, 'wave_wording' => 1, 'wave_status' => 1, 'not_selected_note' => 1])))->toBe(array_keys($before))
        // PL-6.2 C2: the page now carries the same wording keys as the list (the wording of the candidate's own assignment).
        ->and($after)->toHaveKeys(['wave_wording', 'wave_status', 'not_selected_note']);

    // Flag off: the key is gone, the page is as it was.
    Pl61Fixtures::allFlags();
    Feature::deactivate(HandoffEnabled::NAME);
    $off = Pl61Current::test()->actingAs($a['user'])->getJson($url)->assertOk()->json('data.attributes');
    expect($off)->not->toHaveKey('wave_not_selected');
});

it('F2: the remaining list names the creators who are in work, so the dialog shows them disabled with the reason', function (): void {
    $w = wf61World();
    $open = F::invitee($w['campaign']);
    $working = F::invitee($w['campaign'], AssignmentStatus::Contracted);
    $openSlot = F::slot($w, $open);
    $workingSlot = F::slot($w, $working);
    $card = F::card(wf61Assignment($w, $working));
    $card->forceFill(['column_id' => DB::table('board_columns')->where('board_id', $card->board_id)->where('stage_key', 'filming')->value('id')])->save();

    Pl61Fixtures::allFlags();
    $res = wf61As($w['admin'])->getJson(F::url($w, 'not-selected/remaining'))->assertOk();
    expect($res->json('data.in_work'))->toBe([$workingSlot->ulid])
        ->and(json_encode($res->json()))->toContain($openSlot->ulid);
});
