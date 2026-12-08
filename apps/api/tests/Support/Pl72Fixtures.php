<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageStorage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * PL-7.2: a PL-7.1 world whose job is CLAIMED by `editor`, and the steps of an ad upload as the editor's browser does them: start, the
 * part PUTs straight to the (fake) store, complete. Video bytes are {@see Pl63Video} (real MP4/MOV boxes); thumbnails are real JPEGs
 * made with GD (CI has it), or hand-made bytes for the refusals.
 */
final class Pl72Fixtures
{
    /** @return array<string, mixed> Pl71Fixtures::approved() with the job claimed by `editor` */
    public static function claimed(int $lines = 0, int $broll = 0): array
    {
        $w = Pl71Fixtures::approved($lines, $broll);
        Pl71Fixtures::claim($w, $w['job'])->assertOk();

        return $w;
    }

    public static function store(): FakeFootageStorage
    {
        $s = app(FootageStorage::class);
        if (! $s instanceof FakeFootageStorage) {
            throw new \RuntimeException('The PL-7.2 tests run on the in-memory store.');
        }

        return $s;
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function page(array $w, ?User $as = null, ?EditingJob $job = null): TestResponse
    {
        return Pl71Fixtures::as($as ?? $w['editor'])->getJson(Pl71Fixtures::jobUrl($w, $job ?? $w['job'], '/ads'));
    }

    /**
     * The ads of the job's upload page, in order (made on this first read).
     *
     * @param  array<string, mixed>  $w
     * @return list<array<string, mixed>>
     */
    public static function ads(array $w, ?User $as = null): array
    {
        return self::page($w, $as)->assertOk()->json('data.ads');
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    public static function start(array $w, string $ad, int $size, array $input = [], ?User $as = null): TestResponse
    {
        return Pl71Fixtures::as($as ?? $w['editor'])->postJson(Pl71Fixtures::url($w, "/ads/{$ad}/uploads"), $input + ['size' => $size, 'filename' => 'Creator Name ad A v1.mp4', 'mime' => 'video/mp4', 'last_modified' => 1_765_000_000_000]);
    }

    /** The browser's part PUTs: the bytes cut at the part size, straight to the store. */
    public static function putAll(string $uploadUlid, string $bytes): void
    {
        $v = self::version($uploadUlid);
        $store = self::store();
        foreach (str_split($bytes, max(1, $v->part_size)) as $i => $chunk) {
            $store->putPart((string) $v->s3_upload_id, $i + 1, $chunk);
        }
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $reported
     * @return TestResponse<Response>
     */
    public static function complete(array $w, string $uploadUlid, array $reported = [], ?User $as = null): TestResponse
    {
        return Pl71Fixtures::as($as ?? $w['editor'])->postJson(Pl71Fixtures::url($w, "/ad-uploads/{$uploadUlid}/complete"), $reported);
    }

    /**
     * A whole upload: start, every part, complete. Returns the complete response.
     *
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $reported
     * @return TestResponse<Response>
     */
    public static function upload(array $w, string $ad, string $kind = 'mp4', array $reported = [], ?User $as = null): TestResponse
    {
        $bytes = Pl63Video::bytes($kind === 'mov' ? 'mov' : 'mp4');
        $upload = (string) self::start($w, $ad, strlen($bytes), $kind === 'mov' ? ['mime' => 'video/quicktime', 'filename' => 'cut.mov'] : [], $as)->assertCreated()->json('data.upload');
        self::putAll($upload, $bytes);

        return self::complete($w, $upload, $reported, $as);
    }

    /**
     * Upload a first version of every ad of the job.
     *
     * @param  array<string, mixed>  $w
     */
    public static function uploadAll(array $w): void
    {
        foreach (self::ads($w) as $ad) {
            self::upload($w, (string) $ad['id'])->assertOk();
        }
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function submit(array $w, ?User $as = null): TestResponse
    {
        return Pl71Fixtures::as($as ?? $w['editor'])->postJson(Pl71Fixtures::jobUrl($w, $w['job'], '/submit'));
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function deliverables(array $w, User $as): TestResponse
    {
        return Pl71Fixtures::as($as)->getJson(Pl71Fixtures::url($w, "/waves/{$w['wave']->ulid}/deliverables"));
    }

    public static function version(string $ulid): EditingAdVersion
    {
        return EditingAdVersion::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
    }

    public static function ad(string $ulid): EditingAd
    {
        return EditingAd::query()->withoutGlobalScopes()->where('ulid', $ulid)->firstOrFail();
    }

    /** A real baseline JPEG of this size, made with GD. */
    public static function jpeg(int $width = 180, int $height = 320): string
    {
        $img = imagecreatetruecolor(max(1, $width), max(1, $height)) ?: throw new \RuntimeException('gd');
        imagefilledrectangle($img, 0, 0, $width - 1, $height - 1, (int) imagecolorallocate($img, 30, 120, 200));
        ob_start();
        imagejpeg($img, null, 70);

        return (string) ob_get_clean();
    }

    /**
     * Send a thumbnail for a version the way the browser does (start, one PUT, complete).
     *
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function thumbnail(array $w, string $versionUlid, string $bytes, ?User $as = null): TestResponse
    {
        Pl71Fixtures::as($as ?? $w['editor'])->postJson(Pl71Fixtures::url($w, "/versions/{$versionUlid}/thumbnail"), ['size' => strlen($bytes)])->assertCreated();
        $v = self::version($versionUlid);
        self::store()->putPart((string) $v->thumb_s3_upload_id, 1, $bytes);

        return Pl71Fixtures::as($as ?? $w['editor'])->postJson(Pl71Fixtures::url($w, "/versions/{$versionUlid}/thumbnail/complete"));
    }
}
