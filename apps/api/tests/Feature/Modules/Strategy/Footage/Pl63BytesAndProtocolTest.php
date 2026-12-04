<?php

declare(strict_types=1);

use App\Modules\Strategy\Footage\FootageSweeper;
use App\Modules\Strategy\Models\FootageClip;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\Support\Pl63Fixtures as F;
use Tests\Support\Pl63Video;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.3 gate G2 (content judged by bytes, size limits), the resume protocol (Q1: no background upload; the app resumes from the last
 * finished part), "replace" and the sweeper (G4: nothing is left behind).
 */

/** @return TestResponse<JsonResponse> */
function startClip(array $w, string $slot, array $body): TestResponse
{
    return F::as($w['user'])->postJson(F::creatorUrl($w, "/slots/{$slot}/uploads"), $body);
}

it('G2: 2 GB exactly is accepted at the start, 2 GB + 1 byte is refused before anything is created, 0 bytes is refused', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];

    startClip($w, $slot, ['size' => 2_147_483_649, 'mime' => 'video/mp4', 'filename' => 'big.mp4'])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.too_large');
    startClip($w, $slot, ['size' => 0, 'mime' => 'video/mp4'])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.empty');
    expect(FootageClip::query()->withoutGlobalScopes()->count())->toBe(0)->and($w['store']->uploads)->toBe([]);

    $ok = startClip($w, $slot, ['size' => 2_147_483_648, 'mime' => 'video/mp4', 'filename' => 'max.mp4'])->assertCreated();
    expect($ok->json('data.part_count'))->toBe(128)->and($ok->json('data.part_bytes'))->toBe(16_777_216);
});

it('G2: the declared type is a first filter only: a picture type or a text name is refused at the start, an unnamed octet-stream video name is allowed', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];

    startClip($w, $slot, ['size' => 100, 'mime' => 'image/png', 'filename' => 'a.png'])->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.type_not_allowed');
    startClip($w, $slot, ['size' => 100, 'mime' => 'application/octet-stream', 'filename' => 'notes.txt'])->assertStatus(422);
    startClip($w, $slot, ['size' => 100, 'mime' => '', 'filename' => 'clip.MOV'])->assertCreated();
});

it('G2: a MOV and an MP4 (moov first or last) are accepted by their bytes, whatever the name', function (): void {
    $w = F::sent();
    $slots = F::slots($w);
    foreach ([Pl63Video::bytes('mp4'), Pl63Video::bytes('mov'), Pl63Video::bytes('mp4', 64, true)] as $i => $bytes) {
        F::upload($w, $slots[$i]['id'], $bytes, "name-{$i}.txt");
    }
    expect(FootageClip::query()->withoutGlobalScopes()->where('status', 'uploaded')->pluck('container')->sort()->values()->all())->toBe(['mov', 'mp4', 'mp4']);
});

it('G2: bytes that are not a video are refused whatever the file is called or declared as, and nothing is kept', function (string $label, string $bytes): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $clip = startClip($w, $slot, ['size' => strlen($bytes), 'mime' => 'video/mp4', 'filename' => 'video.mp4'])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) array_key_last($w['store']->uploads), 1, $bytes);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.not_a_video');
    expect(F::clipRow($clip)->status)->toBe('aborted', $label)->and($w['store']->objects)->toBe([], $label)->and(F::slotRow($slot)->state)->toBe('empty');
})->with([
    'text' => ['text', str_repeat('just words ', 50)],
    'png' => ['png', "\x89PNG\r\n\x1a\n".str_repeat("\0", 100)],
    'zip' => ['zip', "PK\x03\x04".str_repeat("\0", 100)],
    'ftyp only' => ['ftyp only', Pl63Video::box('ftyp', 'isom'.pack('N', 0).'isom').str_repeat("\0", 40)],
    'cut short' => ['cut short', substr(Pl63Video::bytes('mp4', 4096), 0, 2000)],
    'unknown brand' => ['unknown brand', Pl63Video::box('ftyp', 'abcd'.pack('N', 0).'abcd').Pl63Video::box('mdat', str_repeat('x', 64)).Pl63Video::box('moov', str_repeat("\0", 20))],
]);

it('G2: bytes that arrive in another size than was announced are refused (the store is not asked to keep them)', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $bytes = Pl63Video::bytes();
    $clip = startClip($w, $slot, ['size' => strlen($bytes) + 10, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) array_key_last($w['store']->uploads), 1, $bytes);

    // The one part is the wrong length for the announced size: it counts as missing, the upload stays open to be fixed.
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertStatus(409)->assertJsonPath('errors.0.code', 'footage.parts_missing');
    expect(F::clipRow($clip)->status)->toBe('uploading');
});

it('Q1: a multi-part upload is resumed from the last finished part when the app is opened again; the finished parts are not sent twice', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $bytes = Pl63Video::ofSize(16_777_216 * 2 + 1000);
    $body = ['size' => strlen($bytes), 'mime' => 'video/mp4', 'filename' => 'long.mp4', 'last_modified' => 1700000000123];

    $first = startClip($w, $slot, $body)->assertCreated();
    expect($first->json('data.part_count'))->toBe(3)->and($first->json('data.resumed'))->toBeFalse();
    $clip = $first->json('data.clip');
    $uploadId = (string) array_key_last($w['store']->uploads);
    $w['store']->putPart($uploadId, 1, substr($bytes, 0, 16_777_216));
    // The app is closed here. Opened again: the same file is picked, the same upload comes back with what the store holds.
    $again = startClip($w, $slot, $body)->assertCreated();
    expect($again->json('data.clip'))->toBe($clip)->and($again->json('data.resumed'))->toBeTrue()->and($again->json('data.uploaded_parts'))->toBe([1])
        ->and(count($w['store']->uploads))->toBe(1);
    $read = F::as($w['user'])->getJson(F::creatorUrl($w, "/uploads/{$clip}"))->assertOk();
    expect($read->json('data.uploaded_parts'))->toBe([1]);

    $w['store']->putPart($uploadId, 2, substr($bytes, 16_777_216, 16_777_216));
    // Too early: part 3 has not arrived.
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertStatus(409)->assertJsonPath('errors.0.meta.missing', [3]);
    $w['store']->putPart($uploadId, 3, substr($bytes, 16_777_216 * 2));
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertOk();
    expect(F::clipRow($clip)->status)->toBe('uploaded')->and(strlen($w['store']->objects[F::clipRow($clip)->object_key]))->toBe(strlen($bytes));
});

it('Q1: a DIFFERENT file picked for the slot abandons the older upload (its object is aborted) and starts a new one', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $a = startClip($w, $slot, ['size' => 5000, 'mime' => 'video/mp4', 'filename' => 'a.mp4'])->assertCreated()->json('data.clip');
    $b = startClip($w, $slot, ['size' => 6000, 'mime' => 'video/mp4', 'filename' => 'b.mp4'])->assertCreated()->json('data.clip');
    expect($b)->not->toBe($a)->and(F::clipRow($a)->status)->toBe('aborted')->and(F::clipRow($b)->status)->toBe('uploading')->and(count($w['store']->uploads))->toBe(1);
});

it('G4: replacing a clip deletes the old object only AFTER the new one is whole; a new upload that fails leaves the old clip and its object untouched', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $old = F::upload($w, $slot, Pl63Video::bytes('mp4', 100), 'one.mp4');
    $oldKey = F::clipRow($old['clip'])->object_key;
    expect($w['store']->objects)->toHaveKey($oldKey);

    // A replacement that is not a video: refused; the old clip and its object stay exactly as they were.
    $bad = startClip($w, $slot, ['size' => 40, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) array_key_last($w['store']->uploads), 1, str_repeat('x', 40));
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$bad}/complete"))->assertStatus(422);
    expect($w['store']->objects)->toHaveKey($oldKey)->and(F::clipRow($old['clip'])->status)->toBe('uploaded')->and(F::slotRow($slot)->current_clip_id)->toBe(F::clipRow($old['clip'])->id);

    // A good one: the slot now points at the new clip, the old row is superseded and its object is gone.
    $new = F::upload($w, $slot, Pl63Video::bytes('mp4', 200), 'two.mp4');
    expect($w['store']->objects)->not->toHaveKey($oldKey)->and($w['store']->objects)->toHaveKey(F::clipRow($new['clip'])->object_key)
        ->and(F::clipRow($old['clip'])->status)->toBe('superseded')->and(F::clipRow($old['clip'])->object_deleted_at)->not->toBeNull()
        ->and(count($w['store']->objects))->toBe(1);
});

it('G4: if the store is down when the old object is to go, the row waits and the sweeper deletes it later (once)', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $old = F::upload($w, $slot, Pl63Video::bytes('mp4', 100));
    $oldKey = F::clipRow($old['clip'])->object_key;

    $start = startClip($w, $slot, ['size' => strlen(Pl63Video::bytes('mp4', 300)), 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) array_key_last($w['store']->uploads), 1, Pl63Video::bytes('mp4', 300));
    // The new clip finishes, then the delete of the old object fails (down only for deletes).
    $store = $w['store'];
    $finish = F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$start}/complete"));
    $finish->assertOk();
    // (the fake deletes at once; simulate the failed delete by putting the object back and the row back to "waiting")
    $store->putObject($oldKey, 'leftover');
    FootageClip::query()->withoutGlobalScopes()->whereKey(F::clipRow($old['clip'])->id)->update(['object_deleted_at' => null, 'purge_after' => now()->subMinute()]);

    $r = app(FootageSweeper::class)->run();
    expect($r['purged'])->toBe(1)->and($store->objects)->not->toHaveKey($oldKey);
    expect(app(FootageSweeper::class)->run()['purged'])->toBe(0);
});

it('G4: an abandoned upload (seven days without a part) is aborted by the sweeper and leaves no open upload and no object', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $clip = startClip($w, $slot, ['size' => 5000, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) array_key_last($w['store']->uploads), 1, str_repeat('p', 5000));

    expect(app(FootageSweeper::class)->run()['abandoned'])->toBe(0)->and(count($w['store']->uploads))->toBe(1);

    Carbon::setTestNow(CarbonImmutable::now()->addDays(8));
    $r = app(FootageSweeper::class)->run();
    Carbon::setTestNow();

    expect($r['abandoned'])->toBe(1)->and($w['store']->uploads)->toBe([])->and($w['store']->objects)->toBe([])
        ->and(F::clipRow($clip)->status)->toBe('aborted')->and(F::clipRow($clip)->object_deleted_at)->not->toBeNull();
});

it('G4: a row that never got an upload id (the process died after the row) is closed after thirty minutes; --dry-run changes nothing', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $clip = startClip($w, $slot, ['size' => 5000, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    FootageClip::query()->withoutGlobalScopes()->whereKey(F::clipRow($clip)->id)->update(['s3_upload_id' => null, 'started_at' => now()->subHour()]);

    $dry = app(FootageSweeper::class)->run(true);
    expect($dry['never_started'])->toBe(1)->and(F::clipRow($clip)->status)->toBe('uploading');
    expect(app(FootageSweeper::class)->run()['never_started'])->toBe(1)->and(F::clipRow($clip)->status)->toBe('aborted');
});

it('G4: a clip stuck in "finishing" is finished by the sweeper from what the store holds', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $bytes = Pl63Video::bytes();
    $clip = startClip($w, $slot, ['size' => strlen($bytes), 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $w['store']->putPart((string) array_key_last($w['store']->uploads), 1, $bytes);
    FootageClip::query()->withoutGlobalScopes()->whereKey(F::clipRow($clip)->id)->update(['status' => 'completing', 'last_activity_at' => now()->subHour()]);

    expect(app(FootageSweeper::class)->run()['finished'])->toBe(1)
        ->and(F::clipRow($clip)->status)->toBe('uploaded')->and(F::slotRow($slot)->state)->toBe('uploaded');
});

it('a second upload to a slot that already has one open is refused or resumed, never two at once (one open upload per slot)', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    startClip($w, $slot, ['size' => 5000, 'mime' => 'video/mp4', 'filename' => 'a.mp4'])->assertCreated();
    startClip($w, $slot, ['size' => 5000, 'mime' => 'video/mp4', 'filename' => 'a.mp4'])->assertCreated();
    expect(FootageClip::query()->withoutGlobalScopes()->whereIn('status', ['uploading', 'completing'])->count())->toBe(1);
});

it('part links: only for the open upload, at most ten at a time, and only the parts that exist', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $clip = startClip($w, $slot, ['size' => 5000, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/parts"), ['numbers' => range(1, 11)])->assertStatus(422);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/parts"), ['numbers' => [2]])->assertStatus(422);
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/parts"), ['numbers' => [1]])->assertOk()->assertJsonPath('data.expires_in', 900);
    F::as($w['user'])->deleteJson(F::creatorUrl($w, "/uploads/{$clip}"))->assertNoContent();
    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/parts"), ['numbers' => [1]])->assertStatus(409);
    expect($w['store']->uploads)->toBe([]);
});

it('G2: an object that was assembled by an earlier try and has another size than was announced is refused, whatever its bytes are', function (): void {
    $w = F::sent();
    $slot = F::slots($w)[0]['id'];
    $bytes = Pl63Video::bytes();
    $clip = startClip($w, $slot, ['size' => strlen($bytes) + 10, 'mime' => 'video/mp4'])->assertCreated()->json('data.clip');
    $row = F::clipRow($clip);
    // The upload is gone at the store and the object is there (an earlier finish died after assembling): it is judged by its size first.
    $w['store']->putObject($row->object_key, $bytes);
    FootageClip::query()->withoutGlobalScopes()->whereKey($row->id)->update(['s3_upload_id' => null]);

    F::as($w['user'])->postJson(F::creatorUrl($w, "/uploads/{$clip}/complete"))->assertStatus(422)->assertJsonPath('errors.0.code', 'footage.size_mismatch');
    expect(F::clipRow($clip)->status)->not->toBe('uploaded');
});
