<?php

declare(strict_types=1);

use App\Modules\Strategy\Footage\FootageSniffer;
use App\Modules\Strategy\Footage\S3FootageStorage;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Pl63Video;
use Tests\TestCase;

uses(TestCase::class)->group('minio');

/*
 * PL-6.3: the contract of the REAL store, against a throwaway MinIO. LOCAL ONLY: it is skipped unless PL63_MINIO_ENDPOINT, PL63_MINIO_KEY and
 * PL63_MINIO_SECRET are set (CI has no MinIO; the in-memory store runs the same contract there).
 */

beforeEach(function (): void {
    $endpoint = getenv('PL63_MINIO_ENDPOINT');
    if (! is_string($endpoint) || $endpoint === '' || ! getenv('PL63_MINIO_KEY') || ! getenv('PL63_MINIO_SECRET')) {
        $this->markTestSkipped('No throwaway MinIO (set PL63_MINIO_ENDPOINT, PL63_MINIO_KEY, PL63_MINIO_SECRET).');
    }
    config(['filesystems.disks.media' => [
        'driver' => 's3', 'key' => getenv('PL63_MINIO_KEY'), 'secret' => getenv('PL63_MINIO_SECRET'), 'region' => 'eu-central-1', 'bucket' => 'pl63-footage',
        'endpoint' => $endpoint, 'use_path_style_endpoint' => true, 'visibility' => 'private', 'throw' => true, 'report' => false,
    ]]);
    Storage::forgetDisk('media');
    $disk = Storage::disk('media');
    if (! $disk instanceof AwsS3V3Adapter) {
        throw new RuntimeException('The media disk is not an S3 disk.');
    }
    $client = $disk->getClient();
    if (! $client->doesBucketExist('pl63-footage')) {
        $client->createBucket(['Bucket' => 'pl63-footage']);
    }
});

it('runs a real two-part multipart upload end to end: part links, list, complete, size, ranged read, signed read, delete, idempotent abort', function (): void {
    $store = new S3FootageStorage;
    $key = 'contract/'.bin2hex(random_bytes(6));
    // 5 MiB is the store's own minimum for a part that is not the last.
    $video = Pl63Video::ofSize(5_242_880 + 4096);
    $part1 = substr($video, 0, 5_242_880);
    $part2 = substr($video, 5_242_880);

    $id = $store->createMultipart($key, 'video/mp4');
    expect($store->listParts($key, $id))->toBe([]);

    $etags = [];
    foreach ([1 => $part1, 2 => $part2] as $n => $bytes) {
        $url = $store->presignPart($key, $id, $n, strlen($bytes), 15);
        $r = Http::withBody($bytes, 'application/octet-stream')->put($url);
        expect($r->status())->toBe(200);
        $etags[$n] = trim((string) $r->header('ETag'), '"');
    }
    $listed = $store->listParts($key, $id) ?? [];
    expect($listed)->toHaveKeys([1, 2]);
    expect(array_keys($listed))->toBe([1, 2])->and($listed[1]['size'])->toBe(strlen($part1))->and($listed[2]['size'])->toBe(strlen($part2));

    $store->complete($key, $id, array_map(static fn (array $p): string => $p['etag'], $listed));
    expect($store->size($key))->toBe(strlen($video))->and($store->listParts($key, $id))->toBeNull()
        ->and($store->readRange($key, 4, 4))->toBe('ftyp')
        ->and(FootageSniffer::container(strlen($video), fn (int $s, int $l): string => $store->readRange($key, $s, $l)))->toBe('mp4');

    $get = $store->presignGet($key, 5, 'attachment; filename="footage-script1-hook-A.mp4"', 'video/mp4');
    $head = Http::withHeaders(['Range' => 'bytes=0-15'])->get($get);
    expect($head->status())->toBe(206)->and(substr($head->body(), 4, 4))->toBe('ftyp')->and($head->header('Content-Disposition'))->toContain('footage-script1-hook-A.mp4');

    $store->delete($key);
    expect($store->size($key))->toBeNull();
    $store->delete($key);                       // deleting what is gone is success
    $store->abort($key, 'no-such-upload-id');   // aborting what is gone is success
});

it('aborting an open upload removes it (listParts says it is gone) and a part sent after that is refused by the store', function (): void {
    $store = new S3FootageStorage;
    $key = 'contract/'.bin2hex(random_bytes(6));
    $id = $store->createMultipart($key, 'video/mp4');
    $url = $store->presignPart($key, $id, 1, 10, 15);
    $store->abort($key, $id);
    expect($store->listParts($key, $id))->toBeNull()->and(Http::withBody('0123456789', 'application/octet-stream')->put($url)->status())->toBeGreaterThanOrEqual(400);
});
