<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Editing\Services\BrandKit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl71Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.1 step B (e): the editing spec of a wave (admin and manager write it; the team and the editors of the wave's jobs read it), and
 * the brand kit: any type up to 500 MB through the resumable upload with its own finishing step (start, parts, complete; abort; remove),
 * download only. The kit is read by the team and by an editor who holds a job of that brand.
 */

function pl71SpecUrl(array $w): string
{
    return F::url($w, "/waves/{$w['wave']->ulid}/settings");
}

/** @return array<string, mixed> */
function pl71Spec(int $revision, array $over = []): array
{
    return $over + ['aspect_ratios' => ['9:16', '1:1'], 'min_seconds' => 15, 'max_seconds' => 30, 'subtitles' => 'Burned in', 'placement' => 'Lower third', 'end_card' => 'Logo, 2s', 'edits_due_days_before_go_live' => 7, 'revision' => $revision];
}

/** Start, put the bytes, complete. @return array{0: string, 1: Illuminate\Testing\TestResponse<Symfony\Component\HttpFoundation\Response>} */
function pl71Kit(array $w, string $bytes, string $name = 'CANARY_KIT_NAME.mp3', string $kind = 'music', ?int $declared = null): array
{
    $start = F::as($w['manager'])->postJson(F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads"), ['filename' => $name, 'size' => $declared ?? strlen($bytes), 'mime' => 'audio/mpeg', 'kind' => $kind])->assertCreated();
    $upload = (string) $start->json('data.upload');
    $key = BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $upload)->firstOrFail()->object_key;
    $w['store']->putPart((string) $w['store']->uploadIdFor($key), 1, $bytes);

    return [$upload, F::as($w['manager'])->postJson(F::url($w, "/kit/uploads/{$upload}/complete"))];
}

it('the spec: defaults first; a manager saves it with the revision; an old revision is stale; staff and editors cannot write', function (): void {
    $w = F::approved();
    F::as($w['staff'])->getJson(pl71SpecUrl($w))->assertOk()->assertJsonPath('data.aspect_ratios', ['9:16'])->assertJsonPath('data.edits_due_days_before_go_live', 10)->assertJsonPath('data.revision', 0);

    F::as($w['staff'])->putJson(pl71SpecUrl($w), pl71Spec(0))->assertNotFound();
    F::as($w['editor'])->putJson(pl71SpecUrl($w), pl71Spec(0))->assertNotFound();
    F::as($w['manager'])->putJson(pl71SpecUrl($w), pl71Spec(0))->assertOk()->assertJsonPath('data.aspect_ratios', ['9:16', '1:1'])->assertJsonPath('data.revision', 1);
    F::as($w['admin'])->putJson(pl71SpecUrl($w), pl71Spec(0))->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.stale');
    F::as($w['admin'])->putJson(pl71SpecUrl($w), pl71Spec(1, ['aspect_ratios' => ['3:2']]))->assertStatus(422);
    F::as($w['admin'])->putJson(pl71SpecUrl($w), pl71Spec(1, ['min_seconds' => 40]))->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.invalid');
    expect(F::meta(AuditLog::query()->where('action', 'editing.wave_settings_saved')->sole()))->toBe(['wave_id' => $w['wave']->id, 'revision' => 1]);

    // Changing the days does not move the due date of a job that exists (Q7).
    expect(F::fresh($w['job'])->due_on?->toDateString())->toBe($w['job']->due_on?->toDateString());
});

it('the spec is read by an editor who holds a job of the wave, not by one who holds none (404)', function (): void {
    $w = F::approved();
    F::as($w['editor'])->getJson(pl71SpecUrl($w))->assertNotFound();
    F::claim($w, $w['job'])->assertOk();
    F::as($w['editor'])->getJson(pl71SpecUrl($w))->assertOk();
    F::as($w['editor2'])->getJson(pl71SpecUrl($w))->assertNotFound();
});

it('the kit: a manager uploads a file (start, part, complete); it is listed; the audit row holds ids, kind and size, never the name', function (): void {
    $w = F::approved();
    [$upload, $done] = pl71Kit($w, str_repeat('m', 1000));
    $done->assertOk()->assertJsonPath('data.status', 'ready')->assertJsonPath('data.bytes', 1000)->assertJsonPath('data.kind', 'music');
    // Finishing again answers with the same file (safe to repeat).
    F::as($w['manager'])->postJson(F::url($w, "/kit/uploads/{$upload}/complete"))->assertOk()->assertJsonPath('data.id', $upload);

    expect(array_column(F::as($w['staff'])->getJson(F::url($w, "/brands/{$w['brand']->ulid}/kit"))->assertOk()->json('data'), 'id'))->toBe([$upload]);
    $audit = AuditLog::query()->where('action', 'editing.kit_file_added')->sole();
    expect(array_keys(F::meta($audit)))->toBe(['kit_file_id', 'brand_id', 'kit_kind', 'kit_bytes'])
        ->and(json_encode($audit->getAttributes()))->not->toContain('CANARY_KIT_NAME');
});

it('the kit refuses: over 500 MB, empty, an unknown kind, a size that does not match, and staff or editors starting one', function (): void {
    $w = F::approved();
    $url = F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads");
    $base = ['filename' => 'a.mp3', 'mime' => 'audio/mpeg', 'kind' => 'music'];
    F::as($w['manager'])->postJson($url, $base + ['size' => BrandKit::MAX_BYTES + 1])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.too_large');
    F::as($w['manager'])->postJson($url, $base + ['size' => BrandKit::MAX_BYTES])->assertCreated();   // the edge is allowed
    F::as($w['manager'])->postJson($url, $base + ['size' => 0])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.empty');
    F::as($w['manager'])->postJson($url, ['kind' => 'virus'] + $base + ['size' => 10])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.invalid');
    F::as($w['staff'])->postJson($url, $base + ['size' => 10])->assertNotFound();
    F::as($w['editor'])->postJson($url, $base + ['size' => 10])->assertNotFound();

    [$upload, $done] = pl71Kit($w, str_repeat('m', 900), declared: 1000);
    $done->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.parts_missing');
    expect(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $upload)->value('status'))->toBe('uploading');
});

it('the kit: an editor with a job of the brand lists and downloads; another editor cannot; remove takes the object and the row', function (): void {
    $w = F::approved();
    [$file] = pl71Kit($w, str_repeat('m', 1000), 'theme.mp3');
    $list = F::url($w, "/brands/{$w['brand']->ulid}/kit");
    $link = F::url($w, "/kit/{$file}/link");

    F::as($w['editor'])->getJson($list)->assertNotFound();
    F::as($w['editor'])->postJson($link)->assertNotFound();
    F::claim($w, $w['job'])->assertOk();
    F::as($w['editor'])->getJson($list)->assertOk()->assertJsonPath('data.0.id', $file);
    $url = (string) F::as($w['editor'])->postJson($link)->assertOk()->json('data.url');
    expect($url)->toContain(rawurlencode('attachment; filename="kit-music-'.strtolower($file).'.mp3"'))->toContain('expires=5');
    F::as($w['editor2'])->postJson($link)->assertNotFound();
    expect(AuditLog::query()->where('action', 'editing.kit_file_downloaded')->count())->toBe(1);

    $key = BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $file)->value('object_key');
    expect($w['store']->objects)->toHaveKey($key);
    F::as($w['editor'])->deleteJson(F::url($w, "/kit/{$file}"))->assertNotFound();
    F::as($w['manager'])->deleteJson(F::url($w, "/kit/{$file}"))->assertOk();
    expect($w['store']->objects)->not->toHaveKey($key)
        ->and(F::as($w['staff'])->getJson($list)->assertOk()->json('data'))->toBe([]);
    F::as($w['manager'])->postJson($link)->assertNotFound();
});

it('abort leaves nothing: the row is aborted and the store holds nothing of it; a second agency cannot touch the upload', function (): void {
    $w = F::approved();
    $start = F::as($w['manager'])->postJson(F::url($w, "/brands/{$w['brand']->ulid}/kit/uploads"), ['filename' => 'a.mp3', 'size' => 10, 'mime' => null, 'kind' => 'music'])->assertCreated();
    $upload = (string) $start->json('data.upload');
    $b = F::sent();
    F::as($b['admin'])->deleteJson(F::url($b, "/kit/uploads/{$upload}"))->assertNotFound();
    expect(BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $upload)->value('status'))->toBe('uploading');

    F::as($w['manager'])->deleteJson(F::url($w, "/kit/uploads/{$upload}"))->assertOk();
    $row = BrandEditingKitFile::query()->withoutGlobalScopes()->where('ulid', $upload)->firstOrFail();
    expect($row->status)->toBe('aborted')->and($w['store']->objects)->not->toHaveKey($row->object_key);
});
