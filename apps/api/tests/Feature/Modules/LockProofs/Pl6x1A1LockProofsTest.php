<?php

declare(strict_types=1);

use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresCommittedTestCase;
use Tests\Support\ByteFixtures;
use Tests\Support\LockProof as L;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\Pl63Video;

uses(PostgresCommittedTestCase::class)->group('pg');

/*
 * PL-6X.1 A1 — three proofs with TWO real PostgreSQL connections (skipped on SQLite). Each side is a real service call in its own process
 * (tests/Support/lockproof_child.php) sharing one file-backed store. A block holds a video row and a voice row (`lane`); both are taken
 * under the same lock order as before (brief, submission, rows by id, clips by id).
 *
 *   a1 RACE  replace the video while the voice uploads: both succeed, one open upload per lane, nothing lost
 *   a2 RACE  approve one file while the other is replaced: the replaced file is back to review, the approved one stays, the block is not approved
 *   a3 RACE  two uploads of the same kind to one block: one open upload, one voice row, a clean answer for the loser, never a 500
 */

/** @return array<string, mixed> */
function lpa1World(): array
{
    $w = F::sent();   // binds the fake store first; the file-backed store (shared with the child processes) replaces it

    return ['store' => F::fileStore()] + $w;
}

/** @return array<string, mixed> */
function lpa1Job(array $w, string $op, array $more = []): array
{
    return ['op' => $op, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'wave_id' => $w['wave']->id, 'user_id' => $w['user']->id, 'creator_id' => $w['creator']->id,
        'assignment' => $w['assignment']->ulid, 'store_dir' => $w['store']->root()] + $more;
}

function lpa1Row(string $block, string $lane): FootageSlot
{
    return FootageSlot::query()->withoutGlobalScopes()->where('ref', F::slotRow($block)->ref)->where('lane', $lane)->firstOrFail();
}

/** Starts a file of the given family in the main process and puts its bytes, WITHOUT finishing. @return string the clip ulid */
function lpa1Pending(array $w, string $block, string $bytes, string $name, string $mime): string
{
    $clip = (string) F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$block}/uploads"), ['size' => strlen($bytes), 'filename' => $name, 'mime' => $mime])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($clip)->object_key), 1, $bytes);

    return $clip;
}

it('a1 RACE: replacing the video while the voice uploads: both succeed, one open upload per lane, neither clip is lost', function (): void {
    $w = lpa1World();
    expect(L::database())->toEndWith('_test');
    $block = F::slots($w)[0]['id'];
    $old = F::upload($w, $block);
    $wav = ByteFixtures::all()['wav'];
    $mp4 = Pl63Video::bytes('mp4', 900);

    $out = L::race([
        lpa1Job($w, 'footage_start', ['footage_slot' => $block, 'input' => ['size' => strlen($mp4), 'mime' => 'video/mp4', 'filename' => 'new.mp4']]),
        lpa1Job($w, 'footage_start', ['footage_slot' => $block, 'input' => ['size' => strlen($wav), 'mime' => 'audio/wav', 'filename' => 'v.wav']]),
    ]);
    expect(array_column($out, 'result'))->toBe(['ok', 'ok']);
    $open = FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->get();
    expect($open)->toHaveCount(2)
        ->and($open->pluck('slot_id')->unique())->toHaveCount(2)
        ->and(FootageSlot::query()->withoutGlobalScopes()->whereIn('id', $open->pluck('slot_id'))->pluck('lane')->sort()->values()->all())->toBe(['video', 'voice'])
        ->and(F::clipRow($old['clip'])->status)->toBe('uploaded');

    // Finish both at once: both land, the old video is superseded, the voice is held next to the new video.
    $video = $out[0]['clip'];
    $voice = $out[1]['clip'];
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($video)->object_key), 1, $mp4);
    $w['store']->putPart((string) $w['store']->uploadIdFor(F::clipRow($voice)->object_key), 1, $wav);
    $done = L::race([lpa1Job($w, 'footage_complete', ['clip' => $video]), lpa1Job($w, 'footage_complete', ['clip' => $voice])]);
    expect(array_column($done, 'result'))->toBe(['ok', 'ok']);
    expect(FootageSlot::query()->withoutGlobalScopes()->where('ref', F::slotRow($block)->ref)->count())->toBe(2)
        ->and(F::clipRow($video)->id)->toBe(lpa1Row($block, 'video')->current_clip_id)
        ->and(F::clipRow($voice)->id)->toBe(lpa1Row($block, 'voice')->current_clip_id)->and(F::clipRow($old['clip'])->status)->toBe('superseded')
        ->and(FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->count())->toBe(0);
    foreach (FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->get() as $c) {
        expect($w['store']->hasObject($c->object_key))->toBeTrue();
    }
});

it('a2 RACE: approving one file while the other is replaced: the replaced file waits for review, the approved one stays, the block is not approved', function (): void {
    $w = lpa1World();
    $slots = F::slots($w);
    $block = $slots[0]['id'];
    F::upload($w, $block);
    // A voice file on the same block.
    $wavStart = lpa1Pending($w, $block, ByteFixtures::all()['wav'], 'v.wav', 'audio/wav');
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$wavStart}/complete"))->assertOk();
    F::upload($w, $slots[1]['id']);
    F::upload($w, $slots[2]['id']);
    F::as($w['user'])->postJson(F::creatorUrl($w, '/submit'), [])->assertOk();

    $files = F::reviewFiles($w);
    $byLane = static fn (string $lane): array => array_values(array_filter($files, static fn (array $f): bool => $f['block'] === $block && $f['lane'] === $lane))[0];
    F::as($w['admin'])->postJson(F::agencyUrl($w, "/clips/{$byLane('voice')['clip']['id']}/refilm"), ['note' => 'Once more.'])->assertOk();
    $replacement = lpa1Pending($w, $block, ByteFixtures::all()['mp3'], 'v.mp3', 'audio/mpeg');
    $video = $byLane('video')['clip']['id'];

    $out = L::race([
        lpa1Job($w, 'footage_complete', ['clip' => $replacement]),
        lpa1Job($w, 'footage_approve', ['slot' => $w['slot']->ulid, 'clip' => $video, 'user_id' => $w['admin']->id]),
    ]);

    expect(array_column($out, 'result'))->toBe(['ok', 'ok']);
    expect(lpa1Row($block, 'video')->state)->toBe('approved')->and(lpa1Row($block, 'voice')->state)->toBe('uploaded')
        ->and(F::clipRow($replacement)->id)->toBe(lpa1Row($block, 'voice')->current_clip_id)
        ->and(F::submission($w)->refresh()->state)->not->toBe('approved');
});

it('a3 RACE: two uploads of the same kind to one block: one open upload, one voice row, a clean answer for the other, never a 500', function (): void {
    $w = lpa1World();
    $block = F::slots($w)[0]['id'];
    $a = ByteFixtures::all()['wav'];
    $b = ByteFixtures::all()['mp3'];

    $out = L::race([
        lpa1Job($w, 'footage_start', ['footage_slot' => $block, 'input' => ['size' => strlen($a), 'mime' => 'audio/wav', 'filename' => 'a.wav']]),
        lpa1Job($w, 'footage_start', ['footage_slot' => $block, 'input' => ['size' => strlen($b), 'mime' => 'audio/mpeg', 'filename' => 'b.mp3']]),
    ]);
    foreach (array_column($out, 'result') as $r) {
        expect($r)->toBeIn(['ok', 'footage.upload_in_progress']);
    }
    $voiceRows = FootageSlot::query()->withoutGlobalScopes()->where('ref', F::slotRow($block)->ref)->where('lane', 'voice')->get();
    expect($voiceRows)->toHaveCount(1)
        ->and(FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->count())->toBe(1)
        ->and($w['store']->openUploads())->toBe(1, 'an upload was left open at the store with no row to own it');

    // The database itself refuses a second open upload on the row (this is what the service turns into a 409).
    $open = FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->firstOrFail();
    $copy = $open->replicate()->forceFill(['ulid' => (string) Str::ulid(), 'object_key' => $open->object_key.'-2']);
    expect(fn () => DB::transaction(static fn () => $copy->save()))->toThrow(UniqueConstraintViolationException::class);
    // And the video lane of the same block is a different row with its own, free, upload slot.
    $video = F::slotRow($block);
    expect($video->lane)->toBe('video')->and(FootageClip::query()->withoutGlobalScopes()->where('slot_id', $video->id)->whereIn('status', ['uploading', 'completing'])->count())->toBe(0);
});
