<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\WaveScriptLine;
use App\Modules\Strategy\Models\WaveScriptLineText;
use Illuminate\Support\Facades\DB;
use Tests\PostgresCommittedTestCase;
use Tests\Support\LockProof as L;
use Tests\Support\Pl62Fixtures;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\Pl63Video;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-6.3 — lock proofs with TWO real PostgreSQL connections (skipped on SQLite). Each side is a real service call in its own process
 * (tests/Support/lockproof_child.php) sharing one file-backed store.
 *
 * LOCK ORDER of the footage, one direction only: wave -> slot -> creator -> user -> assignment -> brief -> submission -> slots (by id)
 * -> clips (by id). Every footage writer takes the brief and then the rows to its right; the update (reconcile) takes the same.
 *
 *   f1 RACE  two uploads started to ONE slot: one open upload at the end, the older one aborted
 *   f2 RACE  submit while the last clip is being finished: never submitted with an open clip or a missing slot
 *   f3 RACE  approve while the creator replaces the clip: the approved clip is the clip that is current, always
 *   f4 RACE  Send update while a clip is being finished: no open clip on a retired slot, nothing deleted
 */

/** @return array<string, mixed> */
function lp63World(int $lines = 0, int $broll = 0): array
{
    $w = F::sent(lines: $lines, broll: $broll);
    $store = F::fileStore();

    return ['store' => $store] + $w;
}

/** @return array<string, mixed> */
function lp63Job(array $w, string $op, array $more = []): array
{
    return ['op' => $op, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['user']->id, 'creator_id' => $w['creator']->id,
        'assignment' => $w['assignment']->ulid, 'store_dir' => $w['store']->root()] + $more;
}

/** Starts an upload of `$bytes` to the slot and puts the parts in the store, WITHOUT finishing. @return string the clip ulid */
function lp63Pending(array $w, string $slot, string $bytes, string $name = 'x.mp4'): string
{
    $clip = (string) F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot}/uploads"), ['size' => strlen($bytes), 'filename' => $name, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $id = $w['store']->uploadIdFor(F::clipRow($clip)->object_key);
    $w['store']->putPart((string) $id, 1, $bytes);

    return $clip;
}

it('f1 RACE: two uploads started to one slot at the same moment leave ONE open upload; the other is aborted or refused', function (): void {
    $w = lp63World();
    expect(L::database())->toEndWith('_test');
    $slot = F::slots($w)[0]['id'];

    $out = L::race([
        lp63Job($w, 'footage_start', ['footage_slot' => $slot, 'input' => ['size' => 5000, 'mime' => 'video/mp4', 'filename' => 'a.mp4']]),
        lp63Job($w, 'footage_start', ['footage_slot' => $slot, 'input' => ['size' => 6000, 'mime' => 'video/mp4', 'filename' => 'b.mp4']]),
    ]);

    foreach (array_column($out, 'result') as $r) {
        expect($r)->toBeIn(['ok', 'footage.upload_in_progress']);
    }
    expect(FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->count())->toBe(1)
        ->and($w['store']->openUploads())->toBe(1, 'an upload was left open at the store with no row to own it');
});

it('f2 RACE: submit while the last clip is being finished: it is never submitted with an open clip or a missing slot', function (): void {
    $w = lp63World();
    $slots = F::slots($w);
    F::upload($w, $slots[0]['id']);
    F::upload($w, $slots[1]['id']);
    $clip = lp63Pending($w, $slots[2]['id'], Pl63Video::bytes());

    $out = L::race([lp63Job($w, 'footage_complete', ['clip' => $clip]), lp63Job($w, 'footage_submit')]);

    expect($out[0]['result'])->toBe('ok')->and($out[1]['result'])->toBeIn(['ok', 'footage.incomplete', 'footage.upload_in_progress']);
    $submitted = F::submission($w)->refresh()->state === 'submitted';
    if ($submitted) {
        expect(FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->count())->toBe(0)
            ->and(FootageSlot::query()->withoutGlobalScopes()->where('state', 'empty')->count())->toBe(0);
    }
    expect(F::clipRow($clip)->status)->toBe('uploaded');
});

it('f3 RACE: approve while the creator replaces the clip: the approved clip is always the current one, and an approved slot is never replaced', function (): void {
    $w = lp63World();
    F::fillAndSubmit($w);
    $slots = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots');
    $target = $slots[0];
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$target['clip']['id']}/refilm"), ['note' => 'Again please.'])->assertOk();
    F::upload($w, $target['id'], Pl63Video::bytes('mp4', 300));   // her re-film: the slot is "uploaded" again with refilm_at set
    $current = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots.0.clip.id');
    $replacement = lp63Pending($w, $target['id'], Pl63Video::bytes('mp4', 400));

    $approve = lp63Job($w, 'footage_approve', ['slot' => $w['slot']->ulid, 'clip' => $current, 'user_id' => $w['admin']->id]);
    $out = L::race([lp63Job($w, 'footage_complete', ['clip' => $replacement]), $approve]);

    $slot = FootageSlot::query()->withoutGlobalScopes()->where('ulid', $target['id'])->firstOrFail();
    expect($out[0]['result'])->toBeIn(['ok', 'footage.slot_locked'])->and($out[1]['result'])->toBeIn(['ok', 'footage.clip_changed']);
    if ($slot->state === 'approved') {
        // Whatever was approved is what is current, and the loser did not replace it.
        expect($out[1]['result'])->toBe('ok')->and($out[0]['result'])->toBe('footage.slot_locked')->and(F::clipRow($current)->id)->toBe($slot->current_clip_id);
    } else {
        expect($out[0]['result'])->toBe('ok')->and($out[1]['result'])->toBe('footage.clip_changed')->and(F::clipRow($replacement)->id)->toBe($slot->current_clip_id);
    }
    // Nothing is left open and no object of a finished clip is missing.
    expect(FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->count())->toBe(0);
    foreach (FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->get() as $c) {
        expect($w['store']->hasObject($c->object_key))->toBeTrue();
    }
});

it('f4 RACE: Send update while a clip is being finished on a slot the update removes: no open clip on a retired slot, no clip deleted', function (): void {
    $w = lp63World(lines: 2, broll: 0);
    $slots = F::slots($w);
    $line2 = array_values(array_filter($slots, static fn (array $s): bool => $s['kind'] === 'line'))[1];
    foreach ($slots as $s) {
        if ($s['id'] !== $line2['id'] && $s['required']) {
            F::upload($w, $s['id']);
        }
    }
    $clip = lp63Pending($w, $line2['id'], Pl63Video::bytes());

    // Line 2 is removed from the script and the client approves the new version.
    $line = WaveScriptLine::query()->where('script_id', $w['script']->id)->where('position', 2)->firstOrFail();
    WaveScriptLineText::query()->where('line_id', $line->id)->delete();
    $line->delete();
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'Hello again');

    $update = lp63Job($w, 'handoff_update', ['slot' => $w['slot']->ulid, 'user_id' => $w['admin']->id]);
    $out = L::race([lp63Job($w, 'footage_complete', ['clip' => $clip]), $update]);

    expect($out[1]['result'])->toBe('ok')->and($out[0]['result'])->toBeIn(['ok', 'footage.slot_gone']);
    $slot = FootageSlot::query()->withoutGlobalScopes()->where('ulid', $line2['id'])->firstOrFail();
    expect($slot->retired_at)->not->toBeNull()
        ->and(FootageClip::query()->withoutGlobalScopes()->where('slot_id', $slot->id)->whereIn('status', ['uploading', 'completing'])->count())->toBe(0)
        ->and(F::clipRow($clip)->status)->toBeIn(['uploaded', 'aborted']);
    foreach (FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->get() as $c) {
        expect($w['store']->hasObject($c->object_key))->toBeTrue('a finished clip lost its object');
    }
});

/*
 * HOLD proofs: the same operations, made deterministic. Another transaction holds ONE row; the operation must wait for it and then go
 * through. A RACE can pass by luck when the lock is missing; a HOLD cannot.
 */

it('h1 HOLD: while another transaction holds the brief row, starting an upload waits for it, then goes through', function (): void {
    $w = lp63World();
    $slot = F::slots($w)[0]['id'];
    $run = L::holdAndRun(
        fn () => DB::select('select id from handoff_briefs where id = ? for update', [F::submission($w)->brief_id]),
        lp63Job($w, 'footage_start', ['footage_slot' => $slot, 'input' => ['size' => 5000, 'mime' => 'video/mp4', 'filename' => 'a.mp4']]),
    );
    expect($run['waited'])->toBeTrue('the start did not wait for the brief row')->and($run['out']['result'] ?? null)->toBe('ok');
});

it('h2 HOLD: while another transaction holds the brief row, finishing an upload waits for it, then goes through', function (): void {
    $w = lp63World();
    $clip = lp63Pending($w, F::slots($w)[0]['id'], Pl63Video::bytes());
    $run = L::holdAndRun(
        fn () => DB::select('select id from handoff_briefs where id = ? for update', [F::submission($w)->brief_id]),
        lp63Job($w, 'footage_complete', ['clip' => $clip]),
    );
    expect($run['waited'])->toBeTrue('the finish did not wait for the brief row')->and($run['out']['result'] ?? null)->toBe('ok');
});

it('h2b HOLD: another transaction approves the slot and has not committed yet: the finish waits, then SEES the approval and refuses (it never replaces an approved clip)', function (): void {
    $w = lp63World();
    F::fillAndSubmit($w);
    $target = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots.0');
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$target['clip']['id']}/refilm"), ['note' => 'Again please.'])->assertOk();
    $replacement = lp63Pending($w, $target['id'], Pl63Video::bytes('mp4', 400));
    $slotId = FootageSlot::query()->withoutGlobalScopes()->where('ulid', $target['id'])->firstOrFail()->id;
    $before = FootageSlot::query()->withoutGlobalScopes()->whereKey($slotId)->firstOrFail()->current_clip_id;

    $run = L::holdAndRun(
        fn () => DB::update("update footage_slots set state = 'approved' where id = ?", [$slotId]),
        lp63Job($w, 'footage_complete', ['clip' => $replacement]),
    );

    expect($run['waited'])->toBeTrue('the finish did not wait for the slot')
        ->and($run['out']['result'] ?? null)->toBe('footage.slot_locked')
        ->and(FootageSlot::query()->withoutGlobalScopes()->whereKey($slotId)->firstOrFail()->current_clip_id)->toBe($before);
});

it('h3 HOLD: while another transaction holds the slot of the creator, submitting waits for it, then goes through', function (): void {
    $w = lp63World();
    F::fillAndSubmit($w);   // submitted once; the second submit is the idempotent path: it must still take the locks
    $run = L::holdAndRun(
        fn () => DB::select('select id from wave_creators where id = ? for update', [$w['slot']->id]),
        lp63Job($w, 'footage_submit'),
    );
    expect($run['waited'])->toBeTrue('the submit did not wait for the wave creator row')->and($run['out']['result'] ?? null)->toBeIn(['ok', 'footage.already_submitted']);
});

it('h4 HOLD: while another transaction holds the brief row, approving a clip waits for it, then goes through', function (): void {
    $w = lp63World();
    F::fillAndSubmit($w);
    $first = F::as($w['admin'])->getJson(F::agencyUrl($w))->json('data.slots.0.clip.id');
    $run = L::holdAndRun(
        fn () => DB::select('select id from handoff_briefs where id = ? for update', [F::submission($w)->brief_id]),
        lp63Job($w, 'footage_approve', ['slot' => $w['slot']->ulid, 'clip' => $first, 'user_id' => $w['admin']->id]),
    );
    expect($run['waited'])->toBeTrue('the approve did not wait for the brief row')->and($run['out']['result'] ?? null)->toBe('ok');
});

it('h5 HOLD: while another transaction holds the footage of the creator, Send update waits for it, then goes through', function (): void {
    $w = lp63World();
    F::upload($w, F::slots($w)[0]['id']);
    Pl62Fixtures::newApprovedVersion($w, $w['script'], 'Hello again');
    $run = L::holdAndRun(
        fn () => DB::select('select id from footage_submissions where id = ? for update', [F::submission($w)->id]),
        lp63Job($w, 'handoff_update', ['slot' => $w['slot']->ulid, 'user_id' => $w['admin']->id]),
    );
    expect($run['waited'])->toBeTrue('the update did not wait for the footage submission row')->and($run['out']['result'] ?? null)->toBe('ok');
});
