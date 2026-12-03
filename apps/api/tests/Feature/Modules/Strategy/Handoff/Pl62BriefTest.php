<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Boards\Models\BoardCard;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\BrandExclusivity;
use App\Modules\Creators\Features\CampaignBrandExclusivityEnabled;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Pennant\Feature;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 S5: what the creator reads, acknowledges and declines. She is served ONLY what was sent.
 */

function briefUrl(array $w, string $suffix = ''): string
{
    return "/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief".$suffix;
}

function sentWorld(): array
{
    Mail::fake();
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    return $w;
}

it('the creator reads the brief as sent: the frozen script, the dates, the notes; and marks it viewed', function (): void {
    $w = sentWorld();
    $user = $w['creator']->user;

    $data = F::as($user)->getJson(briefUrl($w))->assertOk()->json('data');

    expect($data['version'])->toBe(1)
        ->and($data['updated'])->toBeFalse()
        ->and($data['scripts'])->toHaveCount(1)
        ->and($data['scripts'][0]['hooks'][0]['texts']['audio']['en'])->toBe('Hello there')
        ->and($data['dates']['time_zone'])->toBe('UTC')
        ->and($data['acknowledged_at'])->toBeNull();

    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    expect($brief->viewed_at)->not->toBeNull()->and($brief->viewed_version)->toBe(1);
});

it('what she reads is the frozen version: a later edit and a later version are not served until sent', function (): void {
    $w = sentWorld();
    F::newApprovedVersion($w, $w['script'], 'NOT YET SENT');

    $json = json_encode(F::as($w['creator']->user)->getJson(briefUrl($w))->assertOk()->json());

    expect($json)->toContain('Hello there')->and($json)->not->toContain('NOT YET SENT');

    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/update'))->assertOk();
    $data = F::as($w['creator']->user)->getJson(briefUrl($w))->json('data');
    expect($data['version'])->toBe(2)->and($data['scripts'][0]['changed'])->toBeTrue()->and(json_encode($data))->toContain('NOT YET SENT');
});

it('an update is marked "updated" until she opens it; acknowledge is idempotent and one audit row', function (): void {
    $w = sentWorld();
    $user = $w['creator']->user;
    F::as($user)->getJson(briefUrl($w))->assertOk();
    F::newApprovedVersion($w, $w['script'], 'Second take');
    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/update'))->assertOk();

    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    expect($brief->viewed_version)->toBe(1);

    expect(F::as($user)->getJson(briefUrl($w))->json('data.updated'))->toBeTrue();
    expect(F::as($user)->getJson(briefUrl($w))->json('data.updated'))->toBeFalse();

    F::as($user)->postJson(briefUrl($w, '/acknowledge'))->assertOk();
    $at = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->acknowledged_at;
    F::as($user)->postJson(briefUrl($w, '/acknowledge'))->assertOk();

    expect($at)->not->toBeNull()
        ->and(HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->acknowledged_at?->toIso8601String())->toBe($at?->toIso8601String())
        ->and(AuditLog::query()->where('action', 'handoff.brief_acknowledged')->count())->toBe(1);
});

it('another creator, and the same creator on a brief nobody sent, find nothing (404)', function (): void {
    $w = sentWorld();
    $other = CreatorFixtures::invitee($w['campaign']);
    $otherAssignment = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $other->id)->firstOrFail();

    F::as(User::query()->findOrFail($other->user_id))->getJson(briefUrl($w))->assertNotFound();
    F::as(User::query()->findOrFail($other->user_id))->postJson(briefUrl($w, '/acknowledge'))->assertNotFound();
    F::as(User::query()->findOrFail($other->user_id))->postJson(briefUrl($w, '/decline'), ['reason' => 'No.'])->assertNotFound();
    F::as(User::query()->findOrFail($other->user_id))->getJson("/api/v1/creators/me/assignments/{$otherAssignment->ulid}/brief")->assertNotFound();
    expect(HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->acknowledged_at)->toBeNull();
});

it('decline (Q7): the assignment ends, the calendar entry is deleted, the hold is released, the card is Dropped, the agency is alerted; the reason stays out of every payload', function (): void {
    $w = sentWorld();
    $user = $w['creator']->user;
    expect(CreatorAvailabilityBlock::query()->where('assignment_id', $w['assignment']->id)->count())->toBe(1);

    F::as($user)->postJson(briefUrl($w, '/decline'), ['reason' => 'PRIVATE_DECLINE_CANARY'])->assertOk()->assertJsonPath('data.declined_at', fn ($v) => $v !== null);

    $assignment = F::assignment($w);
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $card = BoardCard::query()->withoutGlobalScopes()->where('assignment_id', $assignment->id)->with('column')->firstOrFail();

    expect($assignment->status)->toBe(AssignmentStatus::Cancelled)
        ->and($assignment->cancelled_reason)->toBe('declined_after_confirmed')
        ->and(CreatorAvailabilityBlock::query()->where('assignment_id', $assignment->id)->count())->toBe(0)
        ->and($card->column?->stage_key)->toBe('dropped')
        ->and($brief->decline_reason)->toBe('PRIVATE_DECLINE_CANARY')
        ->and(Notification::query()->where('type', 'handoff.agency_alert')->count())->toBe(1);

    // The reason is in the brief record and nowhere else.
    $everywhere = json_encode([
        DB::table('audit_logs')->get(), DB::table('notifications')->get(), DB::table('messages')->get(),
    ]);
    expect($everywhere)->not->toContain('PRIVATE_DECLINE_CANARY');

    // The slot is free for "Replace": the readiness says declined, and a second decline changes nothing.
    F::as($user)->postJson(briefUrl($w, '/decline'), ['reason' => 'Again.'])->assertOk();
    expect(AuditLog::query()->where('action', 'handoff.brief_declined')->count())->toBe(1);
    F::as($w['admin'])->postJson(F::url($w, $w['slot'], '/resend'))->assertStatus(409)->assertJsonPath('errors.0.code', 'handoff.declined');
});

it('decline releases the exclusivity hold the confirmed assignment held', function (): void {
    $w = sentWorld();
    Feature::activate(CampaignBrandExclusivityEnabled::NAME);
    $w['campaign']->forceFill(['exclusivity_ends_on' => null])->save();
    DB::table('campaign_exclusive_brands')->insert(['campaign_id' => $w['campaign']->id, 'brand_id' => Brand::factory()->forAgency($w['agency']->id)->createOne()->id]);
    $other = Brand::query()->where('agency_id', $w['agency']->id)->where('id', '<>', $w['brand']->id)->firstOrFail();
    $svc = app(BrandExclusivity::class);

    expect($svc->blockedBrandIdsFor($w['creator']))->toContain($other->id);

    F::as($w['creator']->user)->postJson(briefUrl($w, '/decline'), ['reason' => 'No longer free.'])->assertOk();

    expect($svc->blockedBrandIdsFor($w['creator']->refresh()))->not->toContain($other->id);
});

it('decline needs a reason (Q7): none, or only blanks, is refused and nothing changes', function (): void {
    $w = sentWorld();
    $user = $w['creator']->user;

    F::as($user)->postJson(briefUrl($w, '/decline'), [])->assertStatus(422);
    F::as($user)->postJson(briefUrl($w, '/decline'), ['reason' => '   '])->assertStatus(422);

    expect(HandoffBrief::query()->withoutGlobalScopes()->firstOrFail()->declined_at)->toBeNull()
        ->and(F::assignment($w)->status)->not->toBe(AssignmentStatus::Cancelled);
});
