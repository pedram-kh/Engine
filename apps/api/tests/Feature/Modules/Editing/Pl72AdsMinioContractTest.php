<?php

declare(strict_types=1);

use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\S3FootageStorage;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Pl63Video;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->group('minio');

/*
 * PL-7.2 Stage 2 Part 0: the final-ad upload, its thumbnail and its links against a REAL S3 store (a throwaway MinIO), through the API
 * routes the editor's browser calls. LOCAL ONLY, like Pl63MinioContractTest: skipped unless PL63_MINIO_ENDPOINT, PL63_MINIO_KEY and
 * PL63_MINIO_SECRET are set. The other ad tests run the same protocol on the in-memory store.
 */

beforeEach(function (): void {
    $endpoint = getenv('PL63_MINIO_ENDPOINT');
    if (! is_string($endpoint) || $endpoint === '' || ! getenv('PL63_MINIO_KEY') || ! getenv('PL63_MINIO_SECRET')) {
        $this->markTestSkipped('No throwaway MinIO (set PL63_MINIO_ENDPOINT, PL63_MINIO_KEY, PL63_MINIO_SECRET).');
    }
    config(['filesystems.disks.media' => [
        'driver' => 's3', 'key' => getenv('PL63_MINIO_KEY'), 'secret' => getenv('PL63_MINIO_SECRET'), 'region' => 'eu-central-1', 'bucket' => 'pl72-ads',
        'endpoint' => $endpoint, 'use_path_style_endpoint' => true, 'visibility' => 'private', 'throw' => true, 'report' => false,
    ]]);
    Storage::forgetDisk('media');
    $disk = Storage::disk('media');
    if (! $disk instanceof AwsS3V3Adapter) {
        throw new RuntimeException('The media disk is not an S3 disk.');
    }
    $client = $disk->getClient();
    if (! $client->doesBucketExist('pl72-ads')) {
        $client->createBucket(['Bucket' => 'pl72-ads']);
    }
});

/** @return array<string, mixed> a claimed PL-7.2 world, with the real S3 store bound */
function pl72MinioWorld(): array
{
    $w = A::claimed();
    app()->instance(FootageStorage::class, new S3FootageStorage);

    return $w;
}

/**
 * @param  array<string, mixed>  $w
 * @param  list<int>  $numbers
 * @return array<int, string> part number => signed PUT url
 */
function pl72SignParts(array $w, string $upload, array $numbers): array
{
    $parts = F::as($w['editor'])->postJson(F::url($w, "/ad-uploads/{$upload}/parts"), ['parts' => $numbers])->assertOk()->json('data.parts');
    $out = [];
    foreach ($parts as $p) {
        $out[(int) $p['number']] = (string) $p['url'];
    }

    return $out;
}

it('an ad upload in two parts is interrupted after the first, resumed from what the store holds, finished as V1, and its links work', function (): void {
    $w = pl72MinioWorld();
    $ad = (string) A::ads($w)[0]['id'];
    $video = Pl63Video::ofSize(FootageLimits::PART_BYTES + 4096);
    $part1 = substr($video, 0, FootageLimits::PART_BYTES);
    $part2 = substr($video, FootageLimits::PART_BYTES);

    $upload = (string) A::start($w, $ad, strlen($video))->assertCreated()->assertJsonPath('data.part_count', 2)->json('data.upload');
    $urls = pl72SignParts($w, $upload, [1]);
    expect(Http::withBody($part1, 'application/octet-stream')->put($urls[1])->status())->toBe(200);

    // The connection drops here. The browser asks what the store holds and sends only the rest.
    F::as($w['editor'])->getJson(F::url($w, "/ad-uploads/{$upload}"))->assertOk()->assertJsonPath('data.parts', [1])->assertJsonPath('data.status', 'uploading');
    A::complete($w, $upload)->assertStatus(409)->assertJsonPath('errors.0.code', 'editing.parts_missing')->assertJsonPath('errors.0.meta.missing', [2]);
    $urls = pl72SignParts($w, $upload, [2]);
    expect(Http::withBody($part2, 'application/octet-stream')->put($urls[2])->status())->toBe(200);

    A::complete($w, $upload, ['reported_width' => 1080, 'reported_height' => 1920, 'reported_duration_ms' => 19_000])
        ->assertOk()->assertJsonPath('data.number', 1)->assertJsonPath('data.status', 'uploaded')->assertJsonPath('data.container', 'mp4');
    $v = A::version($upload);
    $store = new S3FootageStorage;
    expect($store->size((string) $v->object_key))->toBe(strlen($video))->and($store->readRange((string) $v->object_key, 4, 4))->toBe('ftyp');

    $play = (string) F::as($w['editor'])->postJson(F::url($w, "/versions/{$upload}/play"))->assertOk()->json('data.url');
    $head = Http::withHeaders(['Range' => 'bytes=0-15'])->get($play);
    expect($head->status())->toBe(206)->and(substr($head->body(), 4, 4))->toBe('ftyp')->and((string) $head->header('Content-Type'))->toBe('video/mp4');

    $download = (string) F::as($w['manager'])->postJson(F::url($w, "/versions/{$upload}/download"))->assertOk()->json('data.url');
    $got = Http::withHeaders(['Range' => 'bytes=0-15'])->get($download);
    expect($got->status())->toBe(206)->and((string) $got->header('Content-Disposition'))->toStartWith('attachment; filename="S')
        ->and((string) $got->header('Content-Disposition'))->toContain('-ad-a-v1-');
});

it('a thumbnail is sent in one part to the real store, checked by its bytes, and served inline as a JPEG; a non-JPEG is deleted and refused', function (): void {
    $w = pl72MinioWorld();
    [$one, $two] = array_column(A::ads($w), 'id');
    $bytes = Pl63Video::bytes();
    $versions = [];
    foreach ([(string) $one, (string) $two] as $ad) {
        $upload = (string) A::start($w, $ad, strlen($bytes))->assertCreated()->json('data.upload');
        $urls = pl72SignParts($w, $upload, [1]);
        expect(Http::withBody($bytes, 'application/octet-stream')->put($urls[1])->status())->toBe(200);
        A::complete($w, $upload)->assertOk();
        $versions[] = $upload;
    }

    // Positive: a real JPEG of 180 by 320.
    $jpeg = A::jpeg(180, 320);
    $start = F::as($w['editor'])->postJson(F::url($w, "/versions/{$versions[0]}/thumbnail"), ['size' => strlen($jpeg)])->assertCreated()->json('data');
    expect(Http::withBody($jpeg, 'image/jpeg')->put((string) $start['url'])->status())->toBe(200);
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$versions[0]}/thumbnail/complete"))->assertOk()
        ->assertJsonPath('data.width', 180)->assertJsonPath('data.height', 320);
    $link = (string) F::as($w['staff'])->postJson(F::url($w, "/versions/{$versions[0]}/thumbnail/link"))->assertOk()->json('data.url');
    $img = Http::get($link);
    expect($img->status())->toBe(200)->and((string) $img->header('Content-Type'))->toBe('image/jpeg')
        ->and(substr($img->body(), 0, 2))->toBe("\xFF\xD8")->and(strlen($img->body()))->toBe(strlen($jpeg));

    // Negative: PNG-like bytes of a declared size; the store holds them until the check, then they are removed.
    $fake = "\x89PNG\r\n\x1a\n".str_repeat('x', 200);
    $start2 = F::as($w['editor'])->postJson(F::url($w, "/versions/{$versions[1]}/thumbnail"), ['size' => strlen($fake)])->assertCreated()->json('data');
    expect(Http::withBody($fake, 'image/jpeg')->put((string) $start2['url'])->status())->toBe(200);
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$versions[1]}/thumbnail/complete"))->assertStatus(422)->assertJsonPath('errors.0.code', 'editing.thumbnail_invalid');
    $v2 = A::version($versions[1]);
    expect((new S3FootageStorage)->size((string) $v2->object_key.'-thumb'))->toBeNull();
    F::as($w['editor'])->postJson(F::url($w, "/versions/{$versions[1]}/thumbnail/link"))->assertNotFound();
});
