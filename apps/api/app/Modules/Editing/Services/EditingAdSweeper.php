<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\BrandEditingKitFile;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Strategy\Footage\FootageStorage;
use App\Modules\Strategy\Footage\FootageStorageFailed;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.2: what editing uploads leave behind (a NEW sweeper: the footage sweeper is footage code, frozen while staging runs it).
 *
 *   1  ad uploads nobody touched for seven days: aborted, and whatever the store holds removed;
 *   2  ad uploads stuck in "finishing" for 30 minutes (the process that finished them died): finished by the same code as the editor's
 *      retry, with no actor (a file whose finishing began is kept, plan E3);
 *   3  the objects of aborted ad uploads whose removal failed earlier (`purge_after` set);
 *   4  thumbnail uploads left unfinished for a day: aborted at the store, the columns cleared (the version stays);
 *   5  brand-kit uploads (PL-7.1) whose two days passed: aborted and removed (tech-debt row 137: PL-7.1 had no sweep for them).
 *
 * Every write is a conditional update (the claim), so two servers cannot both act on one row. `--dry-run` only counts. With no row in
 * either table it runs two `exists` queries and stops (also when `editing_enabled` was switched off after rows were made).
 */
final class EditingAdSweeper
{
    public const int STUCK_MINUTES = 30;

    public function __construct(private readonly EditingAdUploads $uploads, private readonly FootageStorage $storage, private readonly BrandKit $kit) {}

    /**
     * @return array{abandoned: int, finished: int, purged: int, purge_failed: int, thumbnails: int, kit_abandoned: int}
     */
    public function run(bool $dryRun = false, int $limit = 200): array
    {
        $out = ['abandoned' => 0, 'finished' => 0, 'purged' => 0, 'purge_failed' => 0, 'thumbnails' => 0, 'kit_abandoned' => 0];
        $now = Carbon::now();
        if ($this->adsHaveWork()) {
            $this->ads($out, $now, $dryRun, $limit);
        }
        if ($this->kitHasWork($now)) {
            $this->kitUploads($out, $now, $dryRun, $limit);
        }

        return $out;
    }

    /** @param  array{abandoned: int, finished: int, purged: int, purge_failed: int, thumbnails: int, kit_abandoned: int}  $out */
    private function ads(array &$out, Carbon $now, bool $dryRun, int $limit): void
    {
        // 1: abandoned.
        $idle = EditingAdVersion::query()->withoutGlobalScopes()->where('status', EditingAdVersion::UPLOADING)->where('expires_at', '<', $now)->orderBy('id')->limit($limit)->get();
        foreach ($idle as $v) {
            $out['abandoned']++;
            if ($dryRun) {
                continue;
            }
            $closed = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->where('status', EditingAdVersion::UPLOADING)
                ->update(['status' => EditingAdVersion::ABORTED, 'purge_after' => $now]);
            if ($closed === 1) {
                $this->uploads->purge($v->refresh()) ? $out['purged']++ : $out['purge_failed']++;
            }
        }

        // 2: stuck in completing.
        $cut = $now->copy()->subMinutes(self::STUCK_MINUTES);
        $stuck = EditingAdVersion::query()->withoutGlobalScopes()->where('status', EditingAdVersion::COMPLETING)->where('last_activity_at', '<', $cut)->orderBy('id')->limit($limit)->get();
        foreach ($stuck as $v) {
            if ($dryRun) {
                $out['finished']++;

                continue;
            }
            $claimed = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->where('status', EditingAdVersion::COMPLETING)
                ->where('last_activity_at', '<', $cut)->update(['last_activity_at' => Carbon::now()]);
            if ($claimed !== 1) {
                continue;
            }
            try {
                $this->uploads->finish($v->refresh(), null);
                $out['finished']++;
            } catch (EditingRefused) {
                // closed by the refusal (not a video, wrong size, gone, job in review) or left for the next run (the store is down)
            }
        }

        // 3: objects of aborted uploads still in the store.
        $due = EditingAdVersion::query()->withoutGlobalScopes()->where('status', EditingAdVersion::ABORTED)->whereNotNull('purge_after')
            ->where('purge_after', '<=', $now)->orderBy('id')->limit($limit)->get();
        foreach ($due as $v) {
            if ($dryRun) {
                $out['purged']++;

                continue;
            }
            $this->uploads->purge($v) ? $out['purged']++ : $out['purge_failed']++;
        }

        // 4: unfinished thumbnails.
        $thumbs = EditingAdVersion::query()->withoutGlobalScopes()->where('thumb_status', EditingAdVersion::THUMB_UPLOADING)
            ->where('updated_at', '<', $now->copy()->subHours(AdThumbnail::IDLE_HOURS))->orderBy('id')->limit($limit)->get();
        foreach ($thumbs as $v) {
            $out['thumbnails']++;
            if ($dryRun || $v->thumb_object_key === null) {
                continue;
            }
            try {
                if ($v->thumb_s3_upload_id !== null) {
                    $this->storage->abort($v->thumb_object_key, $v->thumb_s3_upload_id);
                }
                $this->storage->delete($v->thumb_object_key);
            } catch (FootageStorageFailed) {
                continue;   // the next run tries again
            }
            EditingAdVersion::query()->withoutGlobalScopes()->whereKey($v->id)->where('thumb_status', EditingAdVersion::THUMB_UPLOADING)
                ->update(['thumb_status' => null, 'thumb_object_key' => null, 'thumb_s3_upload_id' => null, 'thumb_declared_bytes' => null]);
        }
    }

    /** @param  array{abandoned: int, finished: int, purged: int, purge_failed: int, thumbnails: int, kit_abandoned: int}  $out */
    private function kitUploads(array &$out, Carbon $now, bool $dryRun, int $limit): void
    {
        $idle = BrandEditingKitFile::query()->withoutGlobalScopes()->whereIn('status', [BrandEditingKitFile::UPLOADING, BrandEditingKitFile::COMPLETING])
            ->where('expires_at', '<', $now)->orderBy('id')->limit($limit)->get();
        foreach ($idle as $f) {
            $out['kit_abandoned']++;
            if ($dryRun) {
                continue;
            }
            $claimed = DB::transaction(static function () use ($f, $now): ?BrandEditingKitFile {
                $row = BrandEditingKitFile::query()->withoutGlobalScopes()->whereKey($f->id)->lockForUpdate()->first();
                if ($row === null || ! in_array($row->status, [BrandEditingKitFile::UPLOADING, BrandEditingKitFile::COMPLETING], true) || ! $row->expires_at->lessThan($now)) {
                    return null;
                }
                $row->forceFill(['status' => BrandEditingKitFile::ABORTED])->save();

                return $row;
            });
            if ($claimed !== null) {
                $this->kit->discard($claimed);
            }
        }
    }

    private function adsHaveWork(): bool
    {
        return DB::table('editing_ad_versions')->where(static fn ($q) => $q->whereIn('status', EditingAdVersion::OPEN)->orWhereNotNull('purge_after')->orWhere('thumb_status', EditingAdVersion::THUMB_UPLOADING))->exists();
    }

    private function kitHasWork(Carbon $now): bool
    {
        return DB::table('brand_editing_kit_files')->whereIn('status', [BrandEditingKitFile::UPLOADING, BrandEditingKitFile::COMPLETING])->where('expires_at', '<', $now)->exists();
    }
}
