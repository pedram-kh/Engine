<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageLimits;
use App\Modules\Strategy\Footage\FootageSniffer;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PL-7.2 (plan §1.2, Q12): the upload of one ad version, with the EXISTING storage seam, limits, sniffer and browser uploader of footage
 * (MP4 or MOV, up to 2 GiB, 16 MiB parts straight to the store, resume from the parts the store holds) and ITS OWN finishing step, which
 * follows the footage completer line by line. The footage code is not changed (staging runs it).
 *
 * WHO: only the job's editor starts, sends, finishes or abandons an upload. An editor who uploaded and is no longer on the job (reassigned,
 * given back, removed) is told `editing.not_your_job`; anyone else (another editor, the team, another agency) gets the same 404.
 *
 * LOCKS (plan §4: wave, card, job, round, ad, version; no lock held across a call to the object store):
 *   start  the store makes the multipart upload FIRST, then job -> ad -> version under one short transaction (a refusal aborts it after);
 *   finish A  job -> ad -> version: the row goes `completing`;
 *          B  no lock: every part there and the right size, assembled, the object's size is the announced size, the BYTES are MP4 or MOV;
 *          C  job -> (the ads are synced) -> ad -> version: the version gets its NUMBER (so an aborted upload uses none), becomes the ad's
 *             current version, audited. C does not ask who is on the job now: a file whose finishing began is kept as a version of the
 *             job and attributed to its uploader (ruling "reassign while an upload completes", plan E3). C refuses only when the job was
 *             submitted in between (`editing.ad_locked`; submit itself refuses while an upload is open, so this is a guard).
 * Every step is safe to repeat; a crash leaves a `completing` row the sweeper finishes ({@see EditingAdSweeper}).
 */
final class EditingAdUploads
{
    /** An upload nobody touched for this long is abandoned (the footage rule). */
    public const int IDLE_DAYS = FootageLimits::IDLE_DAYS;

    /** A `completing` row older than this may be taken over by a retry. */
    public const int STUCK_SECONDS = 60;

    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * @return array{upload: string, part_bytes: int, part_count: int, max_bytes: int}
     *
     * @throws EditingRefused
     */
    public function start(Agency $agency, User $user, string $adUlid, int $bytes, ?string $filename, ?string $mime, ?int $lastModifiedMs): array
    {
        EditingAccess::assertEditor($user);
        $ad = EditingAd::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $adUlid)->first() ?? throw EditingRefused::notFound();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($ad->job_id)->firstOrFail();
        if ($job->editor_user_id !== $user->id) {
            throw EditingRefused::notFound();
        }
        if ($bytes < 1) {
            throw new EditingRefused(EditingRefused::EMPTY, 'That file is empty.', 422);
        }
        if ($bytes > FootageLimits::MAX_BYTES) {
            throw new EditingRefused(EditingRefused::TOO_LARGE, 'That file is over 2 GB.', 422);
        }
        $contentType = self::contentType($mime, $filename) ?? throw new EditingRefused(EditingRefused::NOT_A_VIDEO, 'Choose an MP4 or MOV video.', 422);

        $wave = Wave::query()->withoutGlobalScopes()->whereKey($job->wave_id)->firstOrFail(['id', 'ulid', 'brand_id']);
        $versionUlid = (string) Str::ulid();
        $key = strtolower(sprintf('agencies/%s/brands/%s/waves/%s/ads/%s/%s', $agency->ulid, (string) Brand::withTrashed()->withoutGlobalScopes()->whereKey($wave->brand_id)->value('ulid'), $wave->ulid, $job->ulid, $versionUlid));
        try {
            $uploadId = $this->storage->createMultipart($key, $contentType);
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The upload could not start right now. Try again in a moment.', 502);
        }

        $takenOver = null;
        try {
            $row = DB::transaction(function () use ($job, $ad, $user, $versionUlid, $key, $uploadId, $bytes, $filename, $mime, $lastModifiedMs, &$takenOver): EditingAdVersion {
                $lockedJob = $this->lockJob($job->id);
                if ($lockedJob->editor_user_id !== $user->id) {
                    throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
                }
                self::assertJobTakesUploads($lockedJob);
                EditingAds::sync($lockedJob);
                $lockedAd = EditingAd::query()->withoutGlobalScopes()->whereKey($ad->id)->lockForUpdate()->firstOrFail();
                self::assertAdTakesUploads($lockedAd);

                $open = EditingAdVersion::query()->withoutGlobalScopes()->where('ad_id', $lockedAd->id)->whereIn('status', EditingAdVersion::OPEN)->lockForUpdate()->first();
                if ($open !== null) {
                    if ($open->uploaded_by_user_id === $user->id || $open->status === EditingAdVersion::COMPLETING) {
                        throw new EditingRefused(EditingRefused::UPLOAD_IN_PROGRESS, 'An upload to this ad is already open. Resume it or cancel it first.', 409, $open->uploaded_by_user_id === $user->id ? ['upload' => $open->ulid] : []);
                    }
                    // Left by an editor who is no longer on the job: the new editor takes the ad over.
                    $open->forceFill(['status' => EditingAdVersion::ABORTED, 'purge_after' => Carbon::now()])->save();
                    $takenOver = $open->id;
                }

                $now = Carbon::now();
                try {
                    return DB::transaction(static fn (): EditingAdVersion => EditingAdVersion::query()->create([
                        'ulid' => $versionUlid, 'agency_id' => $lockedJob->agency_id, 'job_id' => $lockedJob->id, 'ad_id' => $lockedAd->id,
                        'status' => EditingAdVersion::UPLOADING, 'object_key' => $key, 's3_upload_id' => $uploadId, 'part_size' => FootageLimits::PART_BYTES,
                        'declared_bytes' => $bytes, 'declared_mime' => self::cleanMime($mime), 'original_filename' => $filename === null ? null : BrandKit::cleanName($filename),
                        'file_last_modified' => $lastModifiedMs === null || $lastModifiedMs <= 0 ? null : Carbon::createFromTimestampMs($lastModifiedMs),
                        'spec_hash' => $lockedAd->spec_hash, 'uploaded_by_user_id' => $user->id, 'started_at' => $now, 'last_activity_at' => $now, 'expires_at' => $now->copy()->addDays(self::IDLE_DAYS),
                    ]));
                } catch (UniqueConstraintViolationException) {
                    // the partial unique index (one open upload per ad) is the backstop of the lock above
                    throw new EditingRefused(EditingRefused::UPLOAD_IN_PROGRESS, 'An upload to this ad is already open. Resume it or cancel it first.', 409);
                }
            });
        } catch (EditingRefused $e) {
            $this->quietAbort($key, $uploadId);

            throw $e;
        }
        if ($takenOver !== null) {
            $this->purge(EditingAdVersion::query()->withoutGlobalScopes()->whereKey($takenOver)->firstOrFail());
        }

        return ['upload' => $row->ulid, 'part_bytes' => FootageLimits::PART_BYTES, 'part_count' => FootageLimits::partCount($bytes), 'max_bytes' => FootageLimits::MAX_BYTES];
    }

    /**
     * @param  list<int>  $numbers
     * @return array{parts: list<array{number: int, url: string, bytes: int}>, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function signParts(Agency $agency, User $user, string $uploadUlid, array $numbers): array
    {
        $v = $this->version($agency, $uploadUlid);
        $this->assertMine($user, $v);
        if ($v->status !== EditingAdVersion::UPLOADING || $v->s3_upload_id === null) {
            throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
        }
        if ($v->expires_at->isPast()) {
            throw new EditingRefused(EditingRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
        }
        $numbers = array_values(array_unique($numbers));
        $count = FootageLimits::partCount($v->declared_bytes);
        if ($numbers === [] || count($numbers) > FootageLimits::SIGN_BATCH) {
            throw new EditingRefused(EditingRefused::INVALID, 'Ask for between 1 and '.FootageLimits::SIGN_BATCH.' parts at a time.', 422);
        }
        $out = [];
        try {
            foreach ($numbers as $n) {
                if ($n < 1 || $n > $count) {
                    throw new EditingRefused(EditingRefused::INVALID, 'There is no such part.', 422);
                }
                $len = FootageLimits::partLength($v->declared_bytes, $n);
                $out[] = ['number' => $n, 'bytes' => $len, 'url' => $this->storage->presignPart($v->object_key, $v->s3_upload_id, $n, $len, FootageLimits::PART_URL_MINUTES)];
            }
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The upload could not continue right now. Try again in a moment.', 502);
        }
        EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->where('status', EditingAdVersion::UPLOADING)
            ->update(['last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(self::IDLE_DAYS)]);

        return ['parts' => $out, 'expires_in' => FootageLimits::PART_URL_MINUTES * 60];
    }

    /**
     * Resume after a dropped connection: which parts the store already holds.
     *
     * @return array{upload: string, ad: string, status: string, bytes: int, part_bytes: int, part_count: int, parts: list<int>}
     *
     * @throws EditingRefused
     */
    public function resume(Agency $agency, User $user, string $uploadUlid): array
    {
        $v = $this->version($agency, $uploadUlid);
        $this->assertMine($user, $v);
        $parts = [];
        if ($v->status === EditingAdVersion::UPLOADING && $v->s3_upload_id !== null) {
            try {
                $parts = array_keys($this->storage->listParts($v->object_key, $v->s3_upload_id) ?? []);
            } catch (FootageStorageFailed) {
                throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.', 502);
            }
        }

        return [
            'upload' => $v->ulid, 'ad' => (string) EditingAd::query()->withoutGlobalScopes()->whereKey($v->ad_id)->value('ulid'), 'status' => $v->status,
            'bytes' => $v->declared_bytes, 'part_bytes' => FootageLimits::PART_BYTES, 'part_count' => FootageLimits::partCount($v->declared_bytes),
            'parts' => array_values(array_map('intval', $parts)),
        ];
    }

    /**
     * Finish an upload (steps A, B, C). Safe to repeat: a finished version answers with itself.
     *
     * @param  array{width?: int|null, height?: int|null, duration_ms?: int|null}  $reported  what the editor's browser read: information only
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function complete(Agency $agency, User $user, string $uploadUlid, array $reported): array
    {
        $found = $this->version($agency, $uploadUlid);
        $started = $this->begin($found, $user, $reported);
        if ($started === null) {
            return $this->present(EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail());
        }

        return $this->present($this->finish($started, $user));
    }

    /**
     * Step A. Null when the version is already finished (or being finished by another call within the minute: refused).
     *
     * @param  array{width?: int|null, height?: int|null, duration_ms?: int|null}  $reported
     *
     * @throws EditingRefused
     */
    public function begin(EditingAdVersion $found, User $user, array $reported): ?EditingAdVersion
    {
        $refusal = null;
        $started = DB::transaction(function () use ($found, $user, $reported, &$refusal): ?EditingAdVersion {
            $job = $this->lockJob($found->job_id);
            if ($job->editor_user_id !== $user->id || ! EditingAccess::isEditor($user)) {
                throw $found->uploaded_by_user_id === $user->id && EditingAccess::isEditor($user)
                    ? new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409)
                    : EditingRefused::notFound();
            }
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($v->status === EditingAdVersion::UPLOADED) {
                return null;
            }
            if ($v->status === EditingAdVersion::COMPLETING) {
                if ($v->last_activity_at->greaterThan(Carbon::now()->subSeconds(self::STUCK_SECONDS))) {
                    throw new EditingRefused(EditingRefused::UPLOAD_COMPLETING, 'That upload is being finished.', 409);
                }
            } elseif ($v->status !== EditingAdVersion::UPLOADING) {
                throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            if ($v->expires_at->isPast()) {
                throw new EditingRefused(EditingRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            try {
                self::assertJobTakesUploads($job);
                self::assertAdTakesUploads($ad);
            } catch (EditingRefused $e) {
                // Closed after the commit (throwing here would roll the close back).
                $v->forceFill(['status' => EditingAdVersion::ABORTED, 'purge_after' => Carbon::now()])->save();
                $refusal = $e;

                return null;
            }
            $v->forceFill([
                'status' => EditingAdVersion::COMPLETING, 'last_activity_at' => Carbon::now(),
                'reported_width' => self::reportedInt($reported['width'] ?? null, 16384), 'reported_height' => self::reportedInt($reported['height'] ?? null, 16384),
                'reported_duration_ms' => self::reportedInt($reported['duration_ms'] ?? null, 86_400_000),
            ])->save();

            return $v;
        });
        if ($refusal instanceof EditingRefused) {
            $this->purge(EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail());

            throw $refusal;
        }

        return $started;
    }

    /**
     * Steps B and C for a version that is `completing` (called by complete() and by the sweeper, with no actor).
     *
     * @throws EditingRefused
     */
    public function finish(EditingAdVersion $v, ?User $actor): EditingAdVersion
    {
        $verified = $this->verify($v);

        return $this->commit($v, $verified['bytes'], $verified['container'], $actor);
    }

    /** Abandon an open upload: its uploader or the job's editor. Nothing of it is kept. @throws EditingRefused */
    public function abort(Agency $agency, User $user, string $uploadUlid): void
    {
        $found = $this->version($agency, $uploadUlid);
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->firstOrFail();
        if (! EditingAccess::isEditor($user) || ($job->editor_user_id !== $user->id && $found->uploaded_by_user_id !== $user->id)) {
            throw EditingRefused::notFound();
        }
        $closed = DB::transaction(function () use ($found): bool {
            $this->lockJob($found->job_id);
            EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if (! in_array($v->status, EditingAdVersion::OPEN, true)) {
                return false;
            }
            $v->forceFill(['status' => EditingAdVersion::ABORTED, 'purge_after' => Carbon::now()])->save();

            return true;
        });
        if ($closed) {
            $this->purge(EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail());
        }
    }

    /** Deletes what the store holds for a version that never became one (aborted). A failure leaves `purge_after` for the sweeper. */
    public function purge(EditingAdVersion $v): bool
    {
        if ($v->status === EditingAdVersion::UPLOADED) {
            return false;   // a version is never deleted
        }
        try {
            if ($v->s3_upload_id !== null) {
                $this->storage->abort($v->object_key, $v->s3_upload_id);
            }
            $this->storage->delete($v->object_key);
            if ($v->thumb_object_key !== null) {
                if ($v->thumb_s3_upload_id !== null) {
                    $this->storage->abort($v->thumb_object_key, $v->thumb_s3_upload_id);
                }
                $this->storage->delete($v->thumb_object_key);
            }
        } catch (FootageStorageFailed) {
            return false;
        }
        $v->forceFill(['purge_after' => null, 'object_deleted_at' => Carbon::now(), 's3_upload_id' => null, 'thumb_s3_upload_id' => null])->save();

        return true;
    }

    /**
     * The thumbnail: one part, straight to the store (the same seam). The editor's browser sends the JPEG it captured; nothing is made here.
     *
     * @return array{thumbnail: string, url: string, bytes: int, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function thumbnailStart(Agency $agency, User $user, string $versionUlid, int $bytes): array
    {
        $found = $this->version($agency, $versionUlid);
        $this->assertOnJob($user, $found);
        if ($bytes < 1 || $bytes > AdThumbnail::MAX_BYTES) {
            throw new EditingRefused(EditingRefused::THUMBNAIL_INVALID, 'The picture must be a JPEG of at most 256 KB.', 422);
        }
        if ($found->status === EditingAdVersion::ABORTED) {
            throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
        }
        if ($found->thumb_status === EditingAdVersion::THUMB_READY) {
            throw new EditingRefused(EditingRefused::THUMBNAIL_EXISTS, 'This version already has its picture.', 409);
        }
        $key = $found->object_key.'-thumb';
        try {
            $uploadId = $this->storage->createMultipart($key, AdThumbnail::MIME);
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The picture could not be sent right now.', 502);
        }
        $old = null;
        try {
            DB::transaction(function () use ($found, $key, $uploadId, $bytes, &$old): void {
                $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
                if ($v->status === EditingAdVersion::ABORTED) {
                    throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
                }
                if ($v->thumb_status === EditingAdVersion::THUMB_READY) {
                    throw new EditingRefused(EditingRefused::THUMBNAIL_EXISTS, 'This version already has its picture.', 409);
                }
                $old = $v->thumb_s3_upload_id;
                $v->forceFill(['thumb_status' => EditingAdVersion::THUMB_UPLOADING, 'thumb_object_key' => $key, 'thumb_s3_upload_id' => $uploadId, 'thumb_declared_bytes' => $bytes])->save();
            });
            $url = $this->storage->presignPart($key, $uploadId, 1, $bytes, FootageLimits::PART_URL_MINUTES);
        } catch (EditingRefused $e) {
            $this->quietAbort($key, $uploadId);

            throw $e;
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The picture could not be sent right now.', 502);
        }
        if ($old !== null && $old !== $uploadId) {
            $this->quietAbort($key, $old);
        }

        return ['thumbnail' => $found->ulid, 'url' => $url, 'bytes' => $bytes, 'expires_in' => FootageLimits::PART_URL_MINUTES * 60];
    }

    /**
     * Finish the thumbnail: the bytes must be a JPEG of the allowed size ({@see AdThumbnail::inspect()}); anything else is deleted.
     *
     * @return array{thumbnail: bool, width: int, height: int}
     *
     * @throws EditingRefused
     */
    public function thumbnailComplete(Agency $agency, User $user, string $versionUlid): array
    {
        $v = $this->version($agency, $versionUlid);
        $this->assertOnJob($user, $v);
        if ($v->thumb_status === EditingAdVersion::THUMB_READY) {
            return ['thumbnail' => true, 'width' => (int) $v->thumb_width, 'height' => (int) $v->thumb_height];
        }
        if ($v->thumb_status !== EditingAdVersion::THUMB_UPLOADING || $v->thumb_object_key === null || $v->thumb_s3_upload_id === null || $v->thumb_declared_bytes === null) {
            throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'No picture is being sent for this version.', 409);
        }
        $key = $v->thumb_object_key;
        $uploadId = $v->thumb_s3_upload_id;
        try {
            $parts = $this->storage->listParts($key, $uploadId);
            if ($parts === null || ! isset($parts[1]) || $parts[1]['size'] !== $v->thumb_declared_bytes || count($parts) !== 1) {
                throw new EditingRefused(EditingRefused::PARTS_MISSING, 'The picture has not arrived yet.', 409);
            }
            $this->storage->complete($key, $uploadId, [1 => $parts[1]['etag']]);
            $size = $this->storage->size($key);
            $dims = $size === null || $size !== $v->thumb_declared_bytes ? null : AdThumbnail::inspect($this->storage->readRange($key, 0, $size));
        } catch (FootageStorageFailed) {
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The picture could not be finished right now.', 502);
        }
        if ($dims === null) {
            try {
                $this->storage->delete($key);
            } catch (FootageStorageFailed) {
                // the row below forgets the key; the object holds no personal data and sits under the version's own prefix
            }
            EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->where('thumb_status', EditingAdVersion::THUMB_UPLOADING)
                ->update(['thumb_status' => null, 'thumb_object_key' => null, 'thumb_s3_upload_id' => null, 'thumb_declared_bytes' => null]);

            throw new EditingRefused(EditingRefused::THUMBNAIL_INVALID, 'The picture must be a JPEG between 16 and 640 pixels on each side, at most 256 KB.', 422);
        }
        DB::transaction(function () use ($v, $dims): void {
            $row = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->lockForUpdate()->firstOrFail();
            if ($row->thumb_status !== EditingAdVersion::THUMB_UPLOADING) {
                return;
            }
            $row->forceFill([
                'thumb_status' => EditingAdVersion::THUMB_READY, 'thumb_bytes' => $row->thumb_declared_bytes, 'thumb_width' => $dims['width'], 'thumb_height' => $dims['height'],
                'thumb_completed_at' => Carbon::now(), 'thumb_s3_upload_id' => null,
            ])->save();
        });

        return ['thumbnail' => true, 'width' => $dims['width'], 'height' => $dims['height']];
    }

    /** @return array<string, mixed> */
    public function present(EditingAdVersion $v): array
    {
        return [
            'id' => $v->ulid, 'ad' => (string) EditingAd::query()->withoutGlobalScopes()->whereKey($v->ad_id)->value('ulid'), 'status' => $v->status,
            'number' => $v->number, 'bytes' => $v->actual_bytes ?? $v->declared_bytes, 'container' => $v->container,
        ];
    }

    /** The type the multipart upload is made with (it is never trusted: the bytes decide). Null: not an MP4 or MOV by its type or name. */
    public static function contentType(?string $mime, ?string $filename): ?string
    {
        $mime = strtolower(trim((string) $mime));
        if (in_array($mime, FootageLimits::DECLARED_MIME, true)) {
            return $mime;
        }
        $ext = $filename === null ? '' : strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (in_array($mime, FootageLimits::BLANK_MIME, true) && in_array($ext, [FootageLimits::MP4, FootageLimits::MOV], true)) {
            return FootageLimits::mimeOf($ext);
        }

        return null;
    }

    /** @throws EditingRefused */
    public static function assertJobTakesUploads(EditingJob $job): void
    {
        if ($job->state === EditingJob::ON_HOLD || $job->script_removed_at !== null) {
            throw new EditingRefused(EditingRefused::ON_HOLD, 'This job is waiting for footage.', 409);
        }
        if (in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::APPROVED], true)) {
            throw new EditingRefused(EditingRefused::AD_LOCKED, 'This job is in review. You can upload again when the agency asks for changes.', 409);
        }
    }

    /** @throws EditingRefused */
    public static function assertAdTakesUploads(EditingAd $ad): void
    {
        if ($ad->state === EditingAd::RETIRED) {
            throw new EditingRefused(EditingRefused::AD_RETIRED, 'This hook is no longer in the script.', 409);
        }
        if (in_array($ad->state, [EditingAd::IN_REVIEW, EditingAd::APPROVED], true)) {
            throw new EditingRefused(EditingRefused::AD_LOCKED, 'This ad is in review. You can upload again when the agency asks for changes.', 409);
        }
    }

    /**
     * Step B.
     *
     * @return array{bytes: int, container: string}
     *
     * @throws EditingRefused
     */
    private function verify(EditingAdVersion $v): array
    {
        $key = $v->object_key;
        try {
            $parts = $v->s3_upload_id === null ? null : $this->storage->listParts($key, $v->s3_upload_id);
            if ($parts !== null) {
                $missing = [];
                $etags = [];
                for ($n = 1; $n <= FootageLimits::partCount($v->declared_bytes); $n++) {
                    if (! isset($parts[$n]) || $parts[$n]['size'] !== FootageLimits::partLength($v->declared_bytes, $n)) {
                        $missing[] = $n;
                    } else {
                        $etags[$n] = $parts[$n]['etag'];
                    }
                }
                if ($missing !== []) {
                    EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->where('status', EditingAdVersion::COMPLETING)
                        ->update(['status' => EditingAdVersion::UPLOADING, 'last_activity_at' => Carbon::now()]);
                    throw new EditingRefused(EditingRefused::PARTS_MISSING, 'Some of the video has not arrived yet.', 409, ['missing' => array_slice($missing, 0, 200)]);
                }
                $this->storage->complete($key, (string) $v->s3_upload_id, $etags);
            }
            // An earlier try may have assembled it and died: the object is there and the upload is gone.
            $size = $this->storage->size($key);
            if ($size === null) {
                $this->fail($v);
                throw new EditingRefused(EditingRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            if ($size !== $v->declared_bytes) {
                $this->fail($v);
                throw new EditingRefused(EditingRefused::SIZE_MISMATCH, 'The video that arrived is not the size that was announced.', 422);
            }
            $container = FootageSniffer::container($size, fn (int $start, int $length): string => $this->storage->readRange($key, $start, $length));
            if ($container === null) {
                $this->fail($v);
                throw new EditingRefused(EditingRefused::NOT_A_VIDEO, "That file doesn't look like a normal MP4 or MOV video.", 422);
            }
        } catch (FootageStorageFailed) {
            // Left `completing`: the editor's retry (after a minute) or the sweeper finishes it. Nothing is lost.
            throw new EditingRefused(EditingRefused::STORAGE_UNAVAILABLE, 'The video could not be finished right now. Try again in a minute.', 502);
        }

        return ['bytes' => $size, 'container' => $container];
    }

    /** Step C. */
    private function commit(EditingAdVersion $v, int $bytes, string $container, ?User $actor): EditingAdVersion
    {
        $refusal = null;
        DB::transaction(function () use ($v, $bytes, $container, $actor, &$refusal): void {
            $job = $this->lockJob($v->job_id);
            EditingAds::sync($job);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($v->ad_id)->lockForUpdate()->firstOrFail();
            $fresh = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === EditingAdVersion::UPLOADED) {
                return;   // finished by the other process
            }
            if ($fresh->status !== EditingAdVersion::COMPLETING) {
                throw new EditingRefused(EditingRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            if (in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::APPROVED], true) || in_array($ad->state, [EditingAd::IN_REVIEW, EditingAd::APPROVED], true)) {
                $fresh->forceFill(['status' => EditingAdVersion::ABORTED, 'purge_after' => Carbon::now()])->save();
                $refusal = new EditingRefused(EditingRefused::AD_LOCKED, 'This ad went to review while the file was being sent. The new file was not used.', 409);

                return;
            }
            $number = (int) EditingAdVersion::query()->withoutGlobalScopes()->where('ad_id', $ad->id)->max('number') + 1;
            $fresh->forceFill([
                'status' => EditingAdVersion::UPLOADED, 'number' => $number, 'actual_bytes' => $bytes, 'container' => $container,
                'completed_at' => Carbon::now(), 'last_activity_at' => Carbon::now(), 's3_upload_id' => null,
            ])->save();
            $ad->current_version_id = $fresh->id;
            if ($ad->state !== EditingAd::RETIRED) {
                $ad->state = EditingAd::UPLOADED;   // a retired ad keeps its file, hidden (plan §1.4: uploaded files are never lost)
            }
            // The hook changed while this file was being sent (a Send update between start and finish): the file was cut for the older
            // hook, so the ad says so, exactly as if the change had come after the upload (plan §1.4).
            $ad->changed_since_upload = $fresh->spec_hash !== null && $fresh->spec_hash !== $ad->spec_hash;
            $ad->save();

            Audit::log(
                action: AuditAction::EditingAdVersionUploaded,
                actor: $actor,
                subject: $fresh,
                // Literal keys: ids, the number, the size and the container word. Never the file name.
                metadata: ['job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => $fresh->id, 'version_number' => $number, 'version_bytes' => $bytes, 'version_container' => $container],
                agencyId: $job->agency_id,
            );
        });
        if ($refusal instanceof EditingRefused) {
            $this->purge(EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->firstOrFail());

            throw $refusal;
        }

        return EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->firstOrFail();
    }

    /** The upload cannot become a version: aborted, and whatever the store holds removed (or left to the sweeper). */
    private function fail(EditingAdVersion $v): void
    {
        EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->update(['status' => EditingAdVersion::ABORTED, 'purge_after' => Carbon::now()]);
        $this->purge(EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->firstOrFail());
    }

    private function quietAbort(string $key, string $uploadId): void
    {
        try {
            $this->storage->abort($key, $uploadId);
        } catch (FootageStorageFailed) {
            // an upload the store keeps is abandoned by the store's own lifecycle; it holds nothing but bytes
        }
    }

    /** The version's job's editor sends and finishes; its earlier editor is told the job is no longer theirs. @throws EditingRefused */
    private function assertMine(User $user, EditingAdVersion $v): void
    {
        $editorId = EditingJob::query()->withoutGlobalScopes()->whereKey($v->job_id)->value('editor_user_id');
        if (EditingAccess::isEditor($user) && $editorId === $user->id) {
            return;
        }
        if (EditingAccess::isEditor($user) && $v->uploaded_by_user_id === $user->id) {
            throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
        }

        throw EditingRefused::notFound();
    }

    /** @throws EditingRefused */
    private function assertOnJob(User $user, EditingAdVersion $v): void
    {
        $editorId = EditingJob::query()->withoutGlobalScopes()->whereKey($v->job_id)->value('editor_user_id');
        if (! EditingAccess::isEditor($user) || $editorId !== $user->id) {
            throw EditingRefused::notFound();
        }
    }

    /** @throws EditingRefused */
    private function version(Agency $agency, string $ulid): EditingAdVersion
    {
        return EditingAdVersion::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $ulid)->first() ?? throw EditingRefused::notFound();
    }

    private function lockJob(int $jobId): EditingJob
    {
        return EditingJob::query()->withoutGlobalScopes()->whereKey($jobId)->lockForUpdate()->firstOrFail();
    }

    private static function cleanMime(?string $mime): ?string
    {
        $mime = $mime === null ? '' : strtolower(trim($mime));

        return $mime === '' ? null : mb_substr($mime, 0, 120);
    }

    private static function reportedInt(mixed $value, int $max): ?int
    {
        return is_int($value) && $value >= 1 && $value <= $max ? $value : null;
    }
}
