<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

/*
 * Staging walk B5 (2026-12-21): the deploy check that the storage origin the API signs for is the one the live portal allows. The disk is the
 * real S3 driver with made-up keys: signing is done in memory, nothing is asked of a store.
 */

const B5_PORTAL = 'https://portal.example.test';
const B5_BUCKET_STYLE = 'https://walk-media.s3.eu-central-1.amazonaws.com';
const B5_PATH_STYLE = 'https://s3.eu-central-1.amazonaws.com';

function b5Disk(bool $pathStyle): void
{
    config([
        'portal.url' => B5_PORTAL,
        'filesystems.disks.media' => [
            'driver' => 's3', 'key' => 'AKIAMADEUPKEY', 'secret' => 'made-up-secret', 'region' => 'eu-central-1', 'bucket' => 'walk-media',
            'endpoint' => null, 'use_path_style_endpoint' => $pathStyle, 'visibility' => 'private', 'throw' => false,
            'ignore_configured_endpoint_urls' => true,   // this machine may point the SDK at a local store
        ],
    ]);
    Storage::forgetDisk('media');
}

/** @return array{0: int, 1: string} */
function b5Run(?string $connect, ?string $img = null, ?string $media = null): array
{
    $img ??= $connect;
    $media ??= $connect;
    $headers = $connect === null ? [] : ['Content-Security-Policy' => "default-src 'self'; script-src 'self'; img-src 'self' data: blob: {$img}; media-src 'self' blob: {$media}; connect-src 'self' https://api.example.test {$connect}; object-src 'none'"];
    Http::fake([B5_PORTAL.'*' => Http::response('<!doctype html>', 200, $headers)]);
    $code = Artisan::call('portal:check-storage-origin');

    return [$code, Artisan::output()];
}

afterEach(fn () => Storage::forgetDisk('media'));

it('is OK when the portal allows the origin the API signs for, in each address style', function (bool $pathStyle, string $origin): void {
    b5Disk($pathStyle);
    [$code, $out] = b5Run($origin);

    expect($code)->toBe(0)->and($out)->toContain($origin)->and($out)->toContain('OK: the portal allows')->and($out)->not->toContain('NOT OK');
})->with(['bucket in the host' => [false, B5_BUCKET_STYLE], 'bucket in the path' => [true, B5_PATH_STYLE]]);

it('is NOT OK when the portal was built for the other address style (the staging fault)', function (bool $pathStyle, string $signed, string $allowed): void {
    b5Disk($pathStyle);
    [$code, $out] = b5Run($allowed);

    expect($code)->toBe(1)->and(substr_count($out, 'NOT OK  '))->toBe(3)
        ->and($out)->toContain('CATALYST_PORTAL_STORAGE_ORIGIN='.$signed)->and($out)->toContain($allowed);
})->with([
    'signs with the bucket in the host' => [false, B5_BUCKET_STYLE, B5_PATH_STYLE],
    'signs with the bucket in the path' => [true, B5_PATH_STYLE, B5_BUCKET_STYLE],
]);

it('names the one rule that is wrong', function (string $rule): void {
    b5Disk(false);
    $value = static fn (string $r): string => $r === $rule ? B5_PATH_STYLE : B5_BUCKET_STYLE;
    [$code, $out] = b5Run($value('connect-src'), $value('img-src'), $value('media-src'));

    expect($code)->toBe(1)->and(substr_count($out, 'NOT OK  '))->toBe(1)->and($out)->toContain('NOT OK  '.$rule);
})->with(['connect-src', 'img-src', 'media-src']);

it('is NOT OK without the header, without a portal address, and when the portal does not answer', function (): void {
    b5Disk(false);
    [$code, $out] = b5Run(null);
    expect($code)->toBe(1)->and($out)->toContain('without a Content-Security-Policy header');

    config(['portal.url' => null]);
    expect(Artisan::call('portal:check-storage-origin'))->toBe(1)->and(Artisan::output())->toContain('no portal address');

    config(['portal.url' => 'https://down.example.test']);
    Http::fake(['https://down.example.test*' => static fn () => throw new ConnectionException('could not reach https://down.example.test/?X-Amz-Signature=abc')]);
    expect(Artisan::call('portal:check-storage-origin'))->toBe(1);
    $out = Artisan::output();
    expect($out)->toContain('did not answer');
    expect($out)->not->toContain('X-Amz');
});

it('never prints a signed address, a key or the object asked about', function (): void {
    b5Disk(false);
    foreach ([B5_BUCKET_STYLE, B5_PATH_STYLE, null] as $allowed) {
        [, $out] = b5Run($allowed);
        foreach (['X-Amz', 'Signature', 'AKIAMADEUPKEY', 'made-up-secret', 'origin-check', '?'] as $never) {
            expect(str_replace('Is this the portal, and were its headers deployed?', '', $out))->not->toContain($never);
        }
    }
    // Control: the address that is signed does hold those words.
    expect(Storage::disk('media')->temporaryUrl('portal/origin-check', now()->addMinute()))->toContain('X-Amz-Signature')->toContain('AKIAMADEUPKEY')->toContain('origin-check');
});
