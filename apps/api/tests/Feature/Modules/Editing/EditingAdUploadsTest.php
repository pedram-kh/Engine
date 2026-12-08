<?php

declare(strict_types=1);

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Strategy\Footage\FootageLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeFootageStorage;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\Support\ScriptFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-7.2 step b and c: the ad slots (one per hook of the job's script version, made once on the first read) and the upload protocol of a
 * final ad (start, parts, resume, complete, abort) with the footage byte checks, one open upload per ad, the version NUMBER given at
 * complete (an aborted upload uses none), the numbers the browser reported stored as information, and nothing of a file name in audit.
 */

it('(b) the first read makes one ad per hook of the job script version, in order; a second read makes none', function (): void {
    $w = A::claimed();
    expect(EditingAd::query()->withoutGlobalScopes()->count())->toBe(0);
    $ads = A::ads($w);
    $hooks = ScriptFixtures::hooksOf($w['script']);
    expect($ads)->toHaveCount(count($hooks))->and(count($hooks))->toBeGreaterThan(1)
        ->and(array_column($ads, 'position'))->toBe(range(0, count($hooks) - 1))
        ->and(array_column($ads, 'code'))->toBe(array_slice(['A', 'B', 'C', 'D', 'E', 'F'], 0, count($hooks)))
        ->and(array_unique(array_column($ads, 'state')))->toBe(['empty'])
        ->and(EditingAd::query()->withoutGlobalScopes()->count())->toBe(count($hooks));
    $before = EditingAd::query()->withoutGlobalScopes()->orderBy('id')->get()->toJson();
    $writes = [];
    DB::listen(static function ($q) use (&$writes): void {
        if (preg_match('/^\s*(insert|update|delete)/i', $q->sql) === 1 && str_contains($q->sql, 'editing_ad')) {
            $writes[] = $q->sql;
        }
    });
    A::ads($w);
    expect(EditingAd::query()->withoutGlobalScopes()->orderBy('id')->get()->toJson())->toBe($before)->and($writes)->toBe([]);
});

it('(c) an upload becomes V1, a second V2; the old version is kept; the ad shows the newest', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    A::upload($w, $ad)->assertOk()->assertJsonPath('data.number', 1)->assertJsonPath('data.status', 'uploaded')->assertJsonPath('data.container', 'mp4');
    A::upload($w, $ad, 'mov')->assertOk()->assertJsonPath('data.number', 2)->assertJsonPath('data.container', 'mov');
    $page = A::page($w)->assertOk()->json('data.ads.0');
    expect(array_column($page['versions'], 'number'))->toBe([2, 1])
        ->and($page['current_version'])->toBe($page['versions'][0]['id'])
        ->and($page['state'])->toBe('uploaded')
        ->and(EditingAdVersion::query()->withoutGlobalScopes()->where('status', 'uploaded')->count())->toBe(2);
});

it('(c) an aborted upload uses no number: abort, then upload, is V1', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $up = (string) A::start($w, $ad, 5000)->assertCreated()->json('data.upload');
    F::as($w['editor'])->deleteJson(F::url($w, "/ad-uploads/{$up}"))->assertOk();
    expect(A::version($up)->status)->toBe('aborted')->and(A::version($up)->number)->toBeNull();
    A::upload($w, $ad)->assertOk()->assertJsonPath('data.number', 1);
});

it('(c) one open upload per ad: a second start by the same editor is refused with the open one named; another ad is free', function (): void {
    $w = A::claimed();
    [$one, $two] = array_column(A::ads($w), 'id');
    $up = (string) A::start($w, (string) $one, 5000)->assertCreated()->json('data.upload');
    A::start($w, (string) $one, 5000)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.upload_in_progress')->assertJsonPath('errors.0.meta.upload', $up);
    A::start($w, (string) $two, 5000)->assertCreated();
    expect(EditingAdVersion::query()->withoutGlobalScopes()->whereIn('status', EditingAdVersion::OPEN)->count())->toBe(2);
});

it('(c) start refuses an empty file, one over 2 GB, and a type that is not MP4 or MOV; each with a positive control', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    A::start($w, $ad, 0)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.empty');
    A::start($w, $ad, FootageLimits::MAX_BYTES + 1)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.too_large');
    A::start($w, $ad, 5000, ['mime' => 'image/png', 'filename' => 'a.png'])->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.not_a_video');
    expect(A::store()->openUploads())->toBe(0);
    $up = (string) A::start($w, $ad, FootageLimits::MAX_BYTES)->assertCreated()->assertJsonPath('data.part_count', (int) ceil(FootageLimits::MAX_BYTES / FootageLimits::PART_BYTES))->json('data.upload');
    F::as($w['editor'])->deleteJson(F::url($w, "/ad-uploads/{$up}"))->assertOk();
});

it('(c) the bytes decide: a file that is not a video is refused at complete, closed, and given no number', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $bytes = str_repeat('not a video ', 300);
    $up = (string) A::start($w, $ad, strlen($bytes))->assertCreated()->json('data.upload');
    A::putAll($up, $bytes);
    A::complete($w, $up)->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.not_a_video');
    expect(A::version($up)->status)->toBe('aborted')->and(A::version($up)->number)->toBeNull()
        ->and(A::store()->objects)->not->toHaveKey(A::version($up)->object_key)
        ->and(A::ad($ad)->current_version_id)->toBeNull();
});

it('(c) a file of another size than announced is refused at complete', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $bytes = Pl63Video::bytes();
    $up = (string) A::start($w, $ad, strlen($bytes) + 10)->assertCreated()->json('data.upload');
    A::putAll($up, $bytes);
    A::complete($w, $up)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.parts_missing');
    expect(A::version($up)->status)->toBe('uploading');
});

it('(c) resume lists the parts the store holds; complete before every part arrived names the missing ones and stays open', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $size = FootageLimits::PART_BYTES * 2 + 100;   // three parts; only the small last one is sent (a 32 MiB string is over the test memory)
    $up = (string) A::start($w, $ad, $size)->assertCreated()->assertJsonPath('data.part_count', 3)->json('data.upload');
    $v = A::version($up);
    A::store()->putPart((string) $v->s3_upload_id, 3, str_repeat('x', 100));
    F::as($w['editor'])->getJson(F::url($w, "/ad-uploads/{$up}"))->assertOk()->assertJsonPath('data.parts', [3])->assertJsonPath('data.status', 'uploading');
    A::complete($w, $up)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.parts_missing')->assertJsonPath('errors.0.meta.missing', [1, 2]);
    expect(A::version($up)->status)->toBe('uploading');
    $signed = F::as($w['editor'])->postJson(F::url($w, "/ad-uploads/{$up}/parts"), ['parts' => [1, 2]])->assertOk()->json('data.parts');
    expect(array_column($signed, 'number'))->toBe([1, 2])->and(array_column($signed, 'bytes'))->toBe([FootageLimits::PART_BYTES, FootageLimits::PART_BYTES]);
    F::as($w['editor'])->postJson(F::url($w, "/ad-uploads/{$up}/parts"), ['parts' => [4]])->assertStatus(422);
});

it('(c) the reported numbers are stored as information; nonsense is dropped, never refused', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $id = (string) A::upload($w, $ad, 'mp4', ['reported_width' => 1080, 'reported_height' => 1920, 'reported_duration_ms' => 21_500])->assertOk()->json('data.id');
    expect(A::version($id)->only(['reported_width', 'reported_height', 'reported_duration_ms']))->toBe(['reported_width' => 1080, 'reported_height' => 1920, 'reported_duration_ms' => 21_500]);
    $id2 = (string) A::upload($w, $ad, 'mp4', ['reported_width' => -5, 'reported_height' => 99_999, 'reported_duration_ms' => 0])->assertOk()->json('data.id');
    expect(A::version($id2)->only(['reported_width', 'reported_height', 'reported_duration_ms']))->toBe(['reported_width' => null, 'reported_height' => null, 'reported_duration_ms' => null]);
});

it('(c)(h) the upload is audited with ids, the number, the size and the container; never the file name', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    A::upload($w, $ad)->assertOk();
    $row = AuditLog::query()->where('action', 'editing.ad_version_uploaded')->sole();
    expect(array_keys(F::meta($row)))->toBe(['job_id', 'ad_id', 'ad_version_id', 'version_number', 'version_bytes', 'version_container'])
        ->and($row->actor_id)->toBe($w['editor']->id)
        ->and(json_encode($row->getAttributes()))->not->toContain('Creator Name')
        ->and(json_encode($row->getAttributes()))->not->toContain('.mp4')
        ->and(json_encode($row->getAttributes()))->not->toContain(FakeFootageStorage::CANARY);
    expect(A::version((string) A::page($w)->json('data.ads.0.current_version'))->original_filename)->toBe('Creator Name ad A v1.mp4');
});

it('(c) a finished upload answered twice is one version (complete is safe to repeat)', function (): void {
    $w = A::claimed();
    $ad = (string) A::ads($w)[0]['id'];
    $bytes = Pl63Video::bytes();
    $up = (string) A::start($w, $ad, strlen($bytes))->json('data.upload');
    A::putAll($up, $bytes);
    A::complete($w, $up)->assertOk()->assertJsonPath('data.number', 1);
    A::complete($w, $up)->assertOk()->assertJsonPath('data.number', 1);
    expect(AuditLog::query()->where('action', 'editing.ad_version_uploaded')->count())->toBe(1);
});
