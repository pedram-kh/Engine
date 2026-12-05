<?php

declare(strict_types=1);

use App\Modules\Notifications\Models\Notification;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\WaveScriptBroll;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveScriptLineText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\Pl63Video;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3: submit, review (approve, ask to re-film), resubmit, decline, and "Send update" with clips present (ruling Q2).
 */

function pl63Told(string $type): int
{
    return Notification::query()->where('type', $type)->count();
}

function kinds(array $w): array
{
    return array_count_values(array_column(F::slots($w), 'kind'));
}

it('submit: refused until every hook and line has a clip, naming the slots; B-roll missing needs one confirmation', function (): void {
    $w = F::sent(lines: 1, broll: 2);
    expect(kinds($w))->toBe(['hook' => 3, 'line' => 1, 'broll' => 2]);

    $r = F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertStatus(422);
    expect($r->json('errors.0.code'))->toBe('footage.incomplete')->and($r->json('errors.0.meta.slots'))->toHaveCount(4);

    foreach (F::slots($w) as $s) {
        if ($s['required']) {
            F::upload($w, $s['id']);
        }
    }
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.broll_warning_unacknowledged')->assertJsonPath('errors.0.meta.missing', 2);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertOk()->assertJsonPath('data.state', 'submitted');
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.already_submitted');
});

it('submit: refused while a video is still being sent; moves the card to Submitted; the agency is told once', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    F::upload($w, $slots[1]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slots[2]['id']}/uploads"), ['size' => 5000, 'mime' => 'video/mp4'])->assertCreated();
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.upload_in_progress');

    F::as($w['user'])->deleteJson(F::creatorUrl($w, '/uploads/'.FootageClip::query()->withoutGlobalScopes()->where('status', 'uploading')->value('ulid')))->assertNoContent();
    F::upload($w, $slots[2]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();

    $columnId = DB::table('board_cards')->where('assignment_id', $w['assignment']->id)->value('column_id');
    expect(DB::table('board_columns')->where('id', $columnId)->value('stage_key'))->toBe('submitted')
        ->and(pl63Told('handoff.agency_alert'))->toBe(1);
});

it('after submitting, the creator cannot change a clip that is not asked for again (slot locked), but can still say nothing new either', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $slot = F::slots($w)[0]['id'];
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot}/uploads"), ['size' => 5000, 'mime' => 'video/mp4'])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.slot_locked');
    F::as($w['user'])->putJson(F::creatorUrl($w, "/slots/{$slot}/said"), ['text' => 'late'])->assertStatus(409);
});

it('review: before she submits the agency sees a count and no clip; afterwards the clips and no file name', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id'], null, 'my-secret-holiday-name.mp4');
    $before = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk();
    expect($before->json('data.slots'))->toBe([])->and($before->json('data.progress.uploaded'))->toBe(1);

    F::fillAndSubmit($w);
    $after = F::as($w['admin'])->getJson(F::agencyUrl($w))->assertOk();
    expect($after->json('data.slots.0.clip.id'))->not->toBeNull()->and($after->getContent())->not->toContain('my-secret-holiday-name');
    $play = F::as($w['admin'])->postJson(F::agencyUrl($w, '/clips/'.$after->json('data.slots.0.clip.id').'/play'))->assertOk();
    expect($play->json('data.url'))->toContain(FakeFootageStorage::CANARY.'-GET');
});

it('review: approve all clips and the footage is approved, the creator is told once; the audit rows hold ids only', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    foreach (F::as($w['manager'])->getJson(F::agencyUrl($w))->json('data.slots') as $s) {
        F::as($w['manager'])->postJson(F::agencyUrl($w, "/clips/{$s['clip']['id']}/approve"))->assertOk();
    }
    expect(F::submission($w)->state)->toBe('approved')->and(pl63Told('handoff.footage_creator'))->toBe(1);

    foreach (['handoff.footage_uploaded', 'handoff.footage_submitted', 'handoff.footage_clip_approved', 'handoff.footage_approved'] as $action) {
        $rows = DB::table('audit_logs')->where('action', $action)->get();
        expect($rows)->not->toBeEmpty($action);
        foreach ($rows as $row) {
            $payload = (string) $row->metadata;
            expect($payload)->not->toContain('take1')->and($payload)->not->toContain('X-Amz')->and($payload)->not->toContain('.mp4');
        }
    }
});

it('review: ask to re-film needs a note; the creator is told ONCE even for several clips; she re-films only those; resubmit goes back to review', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $slots = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots');

    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[0]['clip']['id']}/refilm"), ['note' => ''])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.note_required');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[0]['clip']['id']}/refilm"), ['note' => str_repeat('n', 1001)])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.note_too_long');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[0]['clip']['id']}/refilm"), ['note' => 'Brighter please, we need more light.'])->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[1]['clip']['id']}/refilm"), ['note' => 'And hold the product up.'])->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$slots[2]['clip']['id']}/approve"))->assertOk();
    expect(pl63Told('handoff.footage_creator'))->toBe(1)->and(F::submission($w)->state)->toBe('refilm_asked');
    // The re-film note is for her; it is in no audit row and no notification text.
    expect(json_encode(DB::table('audit_logs')->where('action', 'handoff.footage_refilm_asked')->get()))->not->toContain('Brighter')
        ->and(json_encode(DB::table('notifications')->get()))->not->toContain('Brighter');

    $mine = F::slots($w);
    expect($mine[0]['state'])->toBe('refilm_asked')->and($mine[0]['refilm_note'])->toBe('Brighter please, we need more light.')->and($mine[2]['state'])->toBe('approved');
    // She cannot touch the approved one; she may replace the two asked for.
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$mine[2]['id']}/uploads"), ['size' => 5000, 'mime' => 'video/mp4'])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.slot_locked');
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.refilm_pending');
    F::upload($w, $mine[0]['id'], Pl63Video::bytes('mp4', 700));
    F::upload($w, $mine[1]['id'], Pl63Video::bytes('mov', 700));
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk()->assertJsonPath('data.state', 'submitted');
    expect(F::submission($w)->refilm_round)->toBe(1)->and(F::slots($w)[0]['refilm_note'])->toBeNull();

    $review = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data');
    expect($review['state'])->toBe('submitted');
});

it('review: a second decision on the same clip is refused plainly (already decided) and an old clip id after a replace is refused (clip changed)', function (): void {
    $w = F::sent();
    F::fillAndSubmit($w);
    $slots = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots');
    $clip = $slots[0]['clip']['id'];
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$clip}/approve"))->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$clip}/approve"))->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.already_decided');
    // The agency may change its mind about an approved clip and ask for a re-film; asking twice is refused.
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$clip}/refilm"), ['note' => 'Sorry, one more take.'])->assertOk();
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$clip}/refilm"), ['note' => 'again'])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.already_decided');
});

it('decline: refused once footage is submitted; before that an unfinished upload is aborted and finished clips are KEPT', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    $done = F::upload($w, $slots[0]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slots[1]['id']}/uploads"), ['size' => 5000, 'mime' => 'video/mp4'])->assertCreated();
    expect(count($w['store']->uploads))->toBe(1);

    F::as($w['user'])->postJson("/api/v1/creators/me/assignments/{$w['assignment']->ulid}/brief/decline", ['reason' => 'No time.'])->assertOk();
    expect($w['store']->uploads)->toBe([])->and(F::clipRow($done['clip'])->status)->toBe('uploaded')
        ->and($w['store']->objects)->toHaveKey(F::clipRow($done['clip'])->object_key)
        ->and(FootageClip::query()->withoutGlobalScopes()->where('status', 'uploading')->count())->toBe(0);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slots[2]['id']}/uploads"), ['size' => 5000, 'mime' => 'video/mp4'])->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.declined');
});

it('decline: refused plainly once the footage is submitted', function (): void {
    $v = F::sent();
    F::fillAndSubmit($v);
    F::as($v['user'])->postJson("/api/v1/creators/me/assignments/{$v['assignment']->ulid}/brief/decline", ['reason' => 'Changed my mind.'])
        ->assertStatus(409)->assertJsonPath('errors.0.code', 'brief.footage_submitted');
});

it('Q2: Send update with clips present: a NEW slot opens and needs a new submit; nothing is refused and no clip is deleted', function (): void {
    $w = F::sent(lines: 1, broll: 1);
    F::fillAndSubmit($w);
    $clipsBefore = FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->count();

    // A new line (with a shot) is added to the script and approved by the client: the brief has an update waiting.
    ScriptFixtures2::addLine($w, 2, 1);
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    $mine = F::slots($w);
    $fresh = array_values(array_filter($mine, static fn (array $s): bool => $s['state'] === 'empty' && $s['kind'] !== 'broll'));
    $brollEmpty = array_filter($mine, static fn (array $s): bool => $s['state'] === 'empty' && $s['kind'] === 'broll');
    expect($fresh)->toHaveCount(1)->and($brollEmpty)->toHaveCount(2)->and(F::submission($w)->state)->toBe('refilm_asked')
        ->and(FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->count())->toBe($clipsBefore);
    // Her submit now needs the new line, and only that.
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.incomplete');
    foreach ($fresh as $s) {
        if ($s['required']) {
            F::upload($w, $s['id']);
        }
    }
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), ['broll_acknowledged' => true])->assertOk();
    expect(F::submission($w)->state)->toBe('submitted');
});

it('Q2: a REMOVED slot is hidden and its clip kept; a CHANGED slot keeps its clip and an approved clip on it goes back to "to review"', function (): void {
    $w = F::sent(lines: 2, broll: 1);
    F::fillAndSubmit($w);
    foreach (F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots') as $s) {
        if ($s['required']) {
            F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$s['clip']['id']}/approve"))->assertOk();
        }
    }
    expect(F::submission($w)->state)->toBe('approved');
    $visibleBefore = count(F::slots($w));
    $clips = FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->count();

    // Line 2 goes away (and its shot); the hooks' words change.
    $line = WaveScriptLine::query()->where('script_id', $w['script']->id)->where('position', 2)->firstOrFail();
    WaveScriptBroll::query()->where('line_id', $line->id)->delete();
    WaveScriptLineText::query()->where('line_id', $line->id)->delete();
    $line->delete();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'A different hook text');
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    $mine = F::slots($w);
    expect(count($mine))->toBe($visibleBefore - 2)->and(FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->count())->toBe($clips);
    $hooks = array_values(array_filter($mine, static fn (array $s): bool => $s['kind'] === 'hook'));
    expect(array_unique(array_column($hooks, 'state')))->toBe(['uploaded'])->and(array_unique(array_column($hooks, 'changed')))->toBe([true]);
    expect(F::submission($w)->state)->toBe('submitted')
        ->and(FootageSlot::query()->withoutGlobalScopes()->whereNotNull('retired_at')->count())->toBeGreaterThanOrEqual(1);
    // The hidden slot's clip is still in the store.
    foreach (FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->get() as $c) {
        expect($w['store']->objects)->toHaveKey($c->object_key);
    }
});

it('Q2: a creator with nothing uploaded is not touched by an update (no footage rows are made by it)', function (): void {
    $w = F::sent(lines: 1, broll: 0);
    ScriptFixtures2::addLine($w, 2, 0);
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();
    expect(DB::table('footage_submissions')->count())->toBe(0);
    expect(kinds($w))->toBe(['hook' => 3, 'line' => 2]);
});

it('A2 (walk): "Send update" does not take the acknowledgement back; the creator is not asked again and her slots stay open', function (): void {
    $w = F::sent(lines: 1, broll: 1);
    $before = $w['brief']->refresh()->acknowledged_at;
    expect($before)->not->toBeNull();

    ScriptFixtures2::addLine($w, 2, 1);
    F::as($w['admin'])->postJson(Pl62Fixtures::url($w, $w['slot'], '/update'))->assertOk();

    expect($w['brief']->refresh()->acknowledged_at?->toIso8601String())->toBe($before->toIso8601String());
    $fresh = array_values(array_filter(F::slots($w), static fn (array $s): bool => $s['state'] === 'empty' && $s['kind'] !== 'broll'));
    F::upload($w, $fresh[0]['id']);
});

/** The one helper this file needs: add a line to the script and have the client approve it as a new version. */
final class ScriptFixtures2
{
    public static function addLine(array $w, int $position, int $broll): void
    {
        ScriptFixtures::line($w['script'], $position, "Line {$position}", $broll);
        Pl62Fixtures::newApprovedVersion($w, $w['script'], 'Hello there');
    }
}
