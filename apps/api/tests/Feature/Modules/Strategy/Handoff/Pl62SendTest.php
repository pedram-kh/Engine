<?php

declare(strict_types=1);

use App\Modules\Boards\Models\BoardCard;
use App\Modules\Campaigns\Models\AssignmentCandidateMarker;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Enums\BlockType;
use App\Modules\Creators\Enums\Kind;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Handoff\Mail\HandoffBriefMail;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\HandoffBriefVersion;
use App\Modules\Strategy\Models\WaveScriptVersion;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatorFixtures;
use Tests\Support\Pl61Fixtures;
use Tests\Support\Pl62Fixtures as F;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 S3/S4: sending the brief. The happy path writes exactly: the brief and its first version, the confirmed marker, the calendar
 * entry (soft, campaign_work), the card in Filming; the creator is told once.
 */

it('sends the brief: brief + version, confirmed marker, a soft campaign_work entry, the card in Filming, the creator told', function (): void {
    Mail::fake();
    $w = F::ready();

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    $marker = AssignmentCandidateMarker::query()->where('assignment_id', $w['assignment']->id)->firstOrFail();
    $entry = CreatorAvailabilityBlock::query()->where('assignment_id', $w['assignment']->id)->firstOrFail();
    $card = BoardCard::query()->withoutGlobalScopes()->where('assignment_id', $w['assignment']->id)->with('column')->firstOrFail();

    expect($brief->current_version)->toBe(1)
        ->and(HandoffBriefVersion::query()->count())->toBe(1)
        ->and($marker->confirmed_at)->not->toBeNull()
        ->and($entry->kind)->toBe(Kind::CampaignWork)
        ->and($entry->block_type)->toBe(BlockType::Soft)
        ->and($entry->is_all_day)->toBeTrue()
        ->and($entry->ends_at->toDateString())->toBe($brief->upload_due_on->toDateString())
        ->and($card->column?->stage_key)->toBe('filming')
        ->and(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe(1);
});

it('a second send is refused plainly', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertStatus(409)->assertJsonPath('errors.0.code', 'handoff.already_sent');
});

it('Q8: Send, Send again, Send update and Change dates are admin and manager only; staff get 403 and nothing is written', function (): void {
    $w = F::ready();
    F::as($w['staff'])->postJson(F::url($w, $w['slot']), [])->assertForbidden();
    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0);
    F::as($w['manager'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    F::as($w['staff'])->postJson(F::url($w, $w['slot'], '/resend'))->assertForbidden();
    F::as($w['staff'])->postJson(F::url($w, $w['slot'], '/update'))->assertForbidden();
    F::as($w['staff'])->patchJson(F::url($w, $w['slot'], '/dates'), [])->assertForbidden();
    F::as($w['manager'])->postJson(F::url($w, $w['slot'], '/resend'))->assertOk();
});

it('is not ready until the creator is accepted, the client approved the creator and every script is approved: each reason is named', function (): void {
    $w = F::ready();
    // A second slot: an invited creator, nothing approved.
    $other = CreatorFixtures::invitee($w['campaign']);
    $slot = CreatorFixtures::slot($w, $other, 'SK');
    ScriptFixtures::script($slot);

    $r = F::as($w['admin'])->postJson(F::url($w, $slot), [])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.not_ready');
    expect($r->json('errors.0.meta.reasons'))->toContain('creator_not_accepted', 'client_has_not_approved_creator', 'scripts_not_approved')
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('Q10: a script missing a market language is still sent with the languages it has, and the preview says which are missing', function (): void {
    $w = F::ready(languages: ['sk']);

    $preview = F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->assertOk()->json('data');
    expect($preview['ready'])->toBeTrue()
        ->and($preview['scripts'][0]['languages_missing'])->toBe(['sk'])
        ->and($preview['scripts'][0]['has_text'])->toBeTrue();

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('Q10: a script with no text in any language is refused, and named by its number', function (): void {
    $w = F::ready();
    // The frozen version holds no text at all (the agency emptied it before the client approved).
    $version = WaveScriptVersion::query()->where('script_id', $w['script']->id)->firstOrFail();
    $content = $version->content;
    foreach ($content['hooks'] as $i => $hook) {
        $content['hooks'][$i]['texts'] = ['audio' => [], 'overlay' => []];
    }
    DB::table('wave_script_versions')->where('id', $version->id)->update(['content' => json_encode($content)]);

    $r = F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertStatus(422);
    expect($r->json('errors.0.code'))->toBe('handoff.script_has_no_text')
        ->and($r->json('errors.0.title'))->toContain('Script '.$w['script']->number)
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('Q6/Q5: dates default to the wave, the wave\'s own dates win, a typed date wins over both, and disorder or the past is refused', function (): void {
    $w = F::ready();
    $today = CarbonImmutable::today();

    $d = F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->json('data.dates');
    expect($d['film_due_on'])->toBe($today->addDays(40)->subDays(18)->toDateString())
        ->and($d['upload_due_on'])->toBe($today->addDays(40)->subDays(16)->toDateString());

    $base = '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/handoff';
    F::as($w['admin'])->patchJson($base, ['film_by_on' => $today->addDays(20)->toDateString(), 'upload_by_on' => $today->addDays(22)->toDateString(), 'creator_notes' => 'Bring good light.'])->assertOk();
    F::as($w['admin'])->patchJson($base, ['film_by_on' => $today->addDays(30)->toDateString()])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.dates_out_of_order');

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['film_due_on' => $today->subDay()->toDateString()])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.date_in_the_past');

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['upload_due_on' => $today->addDays(23)->toDateString()])->assertCreated();
    $brief = HandoffBrief::query()->withoutGlobalScopes()->firstOrFail();
    expect($brief->film_due_on->toDateString())->toBe($today->addDays(20)->toDateString())
        ->and($brief->upload_due_on->toDateString())->toBe($today->addDays(23)->toDateString())
        ->and(HandoffBriefVersion::query()->firstOrFail()->creator_notes)->toBe('Bring good light.');
});

it('Q9: "brief received" mails the creator by default (queued, kind received)', function (): void {
    Mail::fake();
    $w = F::ready();

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    Mail::assertQueued(HandoffBriefMail::class, fn (HandoffBriefMail $m): bool => $m->kind === HandoffBriefMail::RECEIVED);
    expect(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe(1);
});

it('Q9: with the e-mail preference off, "brief received" sends no mail and the in-app notice still comes', function (): void {
    Mail::fake();
    $w = F::ready();
    DB::table('user_notification_preferences')->insert([
        'user_id' => $w['creator']->user_id, 'type' => 'handoff.brief_sent', 'channel' => 'email', 'is_enabled' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    Mail::assertNothingQueued();
    expect(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe(1);
});

/*
 * Fix of 2026-12-17: an applicant accepted on a campaign for a wave (untold, PL-6.1) is sent the brief like any creator. The web card
 * hid the button; the server always allowed it. This pins the path the card now relies on: accepted through the accept route, ready,
 * sent, and the marker lifted by the send. Before the send the creator cannot open the brief; after it they can.
 */
it('an untold applicant is ready, is sent the brief, and the send is what tells them', function (): void {
    Mail::fake();
    $w = CreatorFixtures::world();
    F::allFlags();
    $w['campaign']->forceFill(['status' => 'active'])->save();
    $w['wave']->forceFill(['go_live_on' => now()->addDays(40)->toDateString()])->save();
    $a = Pl61Fixtures::applicant($w, 'Maria');
    F::as($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    $slot = CreatorFixtures::slot($w, $a['creator']);
    F::script($w, $slot, 'Hello there');
    F::approveCreator($w, $slot);

    $row = F::slotRow(F::as($w['admin'])->getJson(CreatorFixtures::url($w))->assertOk()->json('data.markets'), $slot->ulid);
    expect(data_get($row, 'not_told_yet'))->toBeTrue()
        ->and(data_get($row, 'handoff.ready'))->toBeTrue()
        ->and(data_get($row, 'handoff.state'))->toBe('not_sent')
        ->and(data_get($row, 'handoff.reasons'))->toBe([]);
    F::as($w['admin'])->getJson(F::url($w, $slot, '/preview'))->assertOk()->assertJsonPath('data.ready', true);

    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->where('creator_id', $a['creator']->id)->firstOrFail();
    $brief = "/api/v1/creators/me/assignments/{$assignment->ulid}/brief";
    // Before the send: the creator has nothing to open (the negative), and has been told nothing.
    F::as($a['user'])->getJson($brief)->assertNotFound();
    expect(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe(0);

    F::as($w['admin'])->postJson(F::url($w, $slot), [])->assertCreated();

    $marker = AssignmentCandidateMarker::query()->where('assignment_id', $assignment->id)->firstOrFail();
    expect($marker->revealed_at)->not->toBeNull()
        ->and($marker->reveal_reason)->toBe('brief_sent')
        ->and($marker->confirmed_at)->not->toBeNull()
        ->and(Notification::query()->where('type', 'handoff.brief_sent')->count())->toBe(1);
    // After the send: the brief opens (the positive control of the negative above).
    F::as($a['user'])->getJson($brief)->assertOk();
});
