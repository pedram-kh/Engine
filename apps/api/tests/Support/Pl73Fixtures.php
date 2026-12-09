<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Pl71Fixtures as F;
use Tests\Support\Pl72Fixtures as A;

/**
 * PL-7.3: a PL-7.2 world whose job is IN REVIEW: claimed by `editor`, a first version (30 seconds reported) uploaded on every ad, and
 * submitted. `ads` and `versions` are the ulids in the ads' order. The calls of the review player and the revision page, as the
 * browser makes them.
 */
final class Pl73Fixtures
{
    public const int LENGTH_MS = 30_000;

    /** @return array<string, mixed> */
    public static function inReview(): array
    {
        $w = A::claimed();
        $ads = [];
        $versions = [];
        foreach (A::ads($w) as $ad) {
            $ads[] = (string) $ad['id'];
            $versions[] = (string) A::upload($w, (string) $ad['id'], 'mp4', ['reported_duration_ms' => self::LENGTH_MS])->assertOk()->json('data.id');
        }
        A::submit($w)->assertOk();

        return $w + ['ads' => $ads, 'versions' => $versions];
    }

    /**
     * @param  array<string, mixed>  $w
     * @param  array<string, mixed>  $extra
     * @return TestResponse<Response>
     */
    public static function comment(array $w, string $version, int $atMs = 1500, string $body = 'Cut this pause.', ?User $as = null, array $extra = []): TestResponse
    {
        return F::as($as ?? $w['manager'])->postJson(F::url($w, "/versions/{$version}/comments"), $extra + ['request_id' => (string) Str::ulid(), 'at_ms' => $atMs, 'body' => $body]);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function comments(array $w, string $version, ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->getJson(F::url($w, "/versions/{$version}/comments"));
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function approve(array $w, string $ad, string $version, ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->postJson(F::url($w, "/ads/{$ad}/approve"), ['version' => $version]);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function changes(array $w, string $ad, string $version, ?string $note = 'Tighter cut, please.', ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->postJson(F::url($w, "/ads/{$ad}/changes"), ['version' => $version, 'note' => $note]);
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function resubmit(array $w, ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['editor'])->postJson(F::jobUrl($w, $w['job'], '/resubmit'));
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function review(array $w, ?User $as = null, ?string $version = null): TestResponse
    {
        return F::as($as ?? $w['manager'])->getJson(F::jobUrl($w, $w['job'], '/review').($version === null ? '' : "?version={$version}"));
    }

    /**
     * @param  array<string, mixed>  $w
     * @return TestResponse<Response>
     */
    public static function revisions(array $w, ?User $as = null): TestResponse
    {
        return F::as($as ?? $w['editor'])->getJson(F::jobUrl($w, $w['job'], '/revisions'));
    }

    /**
     * A new version of an ad, uploaded by the editor (30 seconds). Returns its ulid.
     *
     * @param  array<string, mixed>  $w
     */
    public static function reupload(array $w, string $ad): string
    {
        return (string) A::upload($w, $ad, 'mp4', ['reported_duration_ms' => self::LENGTH_MS])->assertOk()->json('data.id');
    }

    /** @param  array<string, mixed>  $w */
    public static function job(array $w): EditingJob
    {
        return F::fresh($w['job']);
    }

    public static function ad(string $ulid): EditingAd
    {
        return A::ad($ulid);
    }

    /**
     * Approve every ad of the job not yet approved (their current versions).
     *
     * @param  array<string, mixed>  $w
     */
    public static function approveAll(array $w, ?User $as = null): void
    {
        foreach ($w['ads'] as $ad) {
            $current = EditingAd::query()->withoutGlobalScopes()->where('ulid', $ad)->firstOrFail();
            if ($current->state === EditingAd::APPROVED) {
                continue;
            }
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($current->current_version_id)->firstOrFail();
            self::approve($w, $ad, $v->ulid, $as)->assertOk();
        }
    }
}
