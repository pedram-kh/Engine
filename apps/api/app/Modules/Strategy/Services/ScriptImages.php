<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Models\WaveScriptDecision;
use App\Modules\Strategy\Models\WaveScriptImage;
use App\Modules\Strategy\Models\WaveScriptVersionImage;
use App\Modules\Strategy\StrategyLimits;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The image rows and objects of a script, as the OTHER writers need them (PL-3.2b): the hook and line services (delete and
 * duplicate a block), {@see ScriptArchive} (permanent delete of a script) and {@see ScriptImageService}. Called ONLY from inside a
 * {@see ScriptGuard::transaction()} that already holds the script row lock, so it never opens a transaction of its own. The lock is
 * what makes "delete the objects, then the rows" safe: an upload reserves under the same script lock, so no image can appear
 * between the two steps.
 */
final class ScriptImages
{
    /**
     * Every image row (any status) of one block: a hook (`$hookId`) or a line (`$lineId`), in display order.
     *
     * @return Collection<int, WaveScriptImage>
     */
    public static function ofBlock(int $scriptId, ?int $hookId, ?int $lineId): Collection
    {
        return WaveScriptImage::query()->where('script_id', $scriptId)
            ->when($hookId !== null, static fn ($q) => $q->where('hook_id', $hookId))
            ->when($lineId !== null, static fn ($q) => $q->where('line_id', $lineId))
            ->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Ready rows (their real size) plus live reservations (their declared size): what counts against the limits. `$exceptId`
     * leaves one row out (the upload that is being verified counts itself separately).
     *
     * @return array{count: int, bytes: int}
     */
    public static function totals(int $scriptId, ?string $ownerColumn = null, ?int $ownerId = null, ?int $exceptId = null): array
    {
        $row = WaveScriptImage::query()
            ->where('script_id', $scriptId)
            ->when($ownerColumn !== null, static fn ($q) => $q->where((string) $ownerColumn, $ownerId))
            ->when($exceptId !== null, static fn ($q) => $q->where('id', '!=', $exceptId))
            ->where(static function ($q): void {
                $q->where('status', WaveScriptImage::READY)->orWhere(static function ($q2): void {
                    $q2->where('status', WaveScriptImage::PENDING)->where('expires_at', '>', now());
                });
            })
            ->selectRaw('count(*) as n, coalesce(sum(case when status = ? then size_bytes else declared_bytes end), 0) as b', [WaveScriptImage::READY])
            ->first();

        return ['count' => (int) ($row?->getAttribute('n') ?? 0), 'bytes' => (int) ($row?->getAttribute('b') ?? 0)];
    }

    /**
     * The shared-object rule (PL-3.3, ruling 6): a stored object is deleted ONLY when no live image row and no version image row
     * points at its key. Of the keys the given rows own, those still held by something else: a version row (the frozen copy of
     * a sent script shares the live image's objects), or a live row that is not one of the rows going away. Checked under the wave
     * lock the callers already hold.
     *
     * @param  Collection<int, WaveScriptImage>  $going
     * @param  list<string>  $keys
     * @return list<string>
     */
    public static function stillReferenced(Collection $going, array $keys, bool $versionsGoToo = false): array
    {
        if ($keys === []) {
            return [];
        }
        $held = [];
        if (! $versionsGoToo) {
            $held = WaveScriptVersionImage::query()->where(static function ($q) use ($keys): void {
                $q->whereIn('storage_key', $keys)->orWhereIn('thumb_key', $keys);
            })->get(['storage_key', 'thumb_key'])->flatMap(static fn ($r): array => [$r->storage_key, $r->thumb_key])->filter()->all();
        }
        $goingIds = $going->pluck('id')->all();
        $live = WaveScriptImage::query()->whereNotIn('id', $goingIds)->where(static function ($q) use ($keys): void {
            $q->whereIn('storage_key', $keys)->orWhereIn('thumb_key', $keys);
        })->get(['storage_key', 'thumb_key'])->flatMap(static fn ($r): array => [$r->storage_key, $r->thumb_key])->filter()->all();

        return array_values(array_unique(array_intersect($keys, [...$held, ...$live])));
    }

    /**
     * Delete the OBJECTS of these images first, except those a version (or another live row) still points at (see
     * {@see self::stillReferenced()}); only when every delete is confirmed (a missing object is a success) are the rows deleted.
     * A failure throws before any row is touched, so nothing in the database changes and the person retries.
     *
     * @param  Collection<int, WaveScriptImage>  $images
     */
    public static function purge(Collection $images): int
    {
        $keys = [];
        foreach ($images as $image) {
            array_push($keys, ...ScriptImageStorage::keysOf($image));
        }
        $keys = array_values(array_diff($keys, self::stillReferenced($images, $keys)));
        if (! ConceptImageStorage::deleteAll($keys)) {
            throw StrategyRuleViolation::scriptImageDeleteFailed();
        }
        foreach ($images as $image) {
            $image->delete();
        }

        return $images->count();
    }

    /** Delete every image of one block, objects first. Returns how many. */
    public static function purgeBlock(int $scriptId, ?int $hookId, ?int $lineId): int
    {
        return self::purge(self::ofBlock($scriptId, $hookId, $lineId));
    }

    /**
     * Delete every image of a script (permanent delete), objects first. The script goes for good, and its versions with it, so
     * the objects of the LIVE rows and of the VERSION rows are all released together (each key once); then the version image rows
     * and the live image rows. Returns how many live images. The decisions and the versions themselves are removed by
     * {@see self::purgeVersions()}, called by the deleter between the two.
     */
    public static function purgeScript(int $scriptId): int
    {
        $live = WaveScriptImage::query()->where('script_id', $scriptId)->orderBy('id')->get();
        $keys = [];
        foreach ($live as $image) {
            array_push($keys, ...ScriptImageStorage::keysOf($image));
        }
        foreach (WaveScriptVersionImage::query()->where('script_id', $scriptId)->get(['storage_key', 'thumb_key']) as $row) {
            array_push($keys, ...array_values(array_filter([$row->storage_key, $row->thumb_key])));
        }
        if (! ConceptImageStorage::deleteAll(array_values(array_unique($keys)))) {
            throw StrategyRuleViolation::scriptImageDeleteFailed();
        }
        WaveScriptVersionImage::query()->where('script_id', $scriptId)->delete();
        foreach ($live as $image) {
            $image->delete();
        }

        return $live->count();
    }

    /**
     * The decisions and the versions of a script that is being deleted for good (after {@see self::purgeScript()} took the
     * version images). Returns the counts for the audit row.
     *
     * @return array{versions: int, decisions: int}
     */
    public static function purgeVersions(int $scriptId): array
    {
        $decisions = WaveScriptDecision::query()->where('script_id', $scriptId)->delete();
        $versions = DB::table('wave_script_versions')->where('script_id', $scriptId)->delete();

        return ['versions' => (int) $versions, 'decisions' => (int) $decisions];
    }

    /**
     * Copy the READY images of one block to another block of the same script (a duplicate): a server-side copy to NEW keys, never
     * a shared object. The copies must fit the script's 300 MB total (checked first, nothing is copied otherwise). A failed copy
     * deletes the copies made so far and throws, so no copy is left half made.
     *
     * @return int how many images were copied
     */
    public static function copyBlock(WaveScript $script, ?int $fromHookId, ?int $fromLineId, ?int $toHookId, ?int $toLineId, ?int $actorId): int
    {
        $sources = self::ofBlock($script->id, $fromHookId, $fromLineId)->where('status', WaveScriptImage::READY)->values();
        if ($sources->isEmpty()) {
            return 0;
        }
        $live = self::totals($script->id);
        $asked = (int) $sources->sum('size_bytes');
        if ($live['bytes'] + $asked > StrategyLimits::SCRIPT_IMAGE_TOTAL_BYTES) {
            throw StrategyRuleViolation::scriptImageLimitBytes($live['bytes'], $asked);
        }

        $madeKeys = [];
        $madeRows = [];

        try {
            foreach ($sources as $source) {
                $ulid = (string) Str::ulid();
                $prefix = ScriptImageStorage::prefixOfKey($source->storage_key);
                $extension = strtolower(pathinfo($source->storage_key, PATHINFO_EXTENSION));
                $key = ScriptImageStorage::imageKey($prefix, $ulid, $extension);
                if (! ConceptImageStorage::copy($source->storage_key, $key)) {
                    throw StrategyRuleViolation::scriptImageCopyFailed();
                }
                $madeKeys[] = $key;

                $thumb = null;
                if ($source->thumb_key !== null) {
                    $thumbKey = ScriptImageStorage::thumbKey($prefix, $ulid);
                    if (! ConceptImageStorage::copy($source->thumb_key, $thumbKey)) {
                        throw StrategyRuleViolation::scriptImageCopyFailed();
                    }
                    $madeKeys[] = $thumbKey;
                    $thumb = $thumbKey;
                }

                $madeRows[] = WaveScriptImage::query()->create([
                    'ulid' => $ulid, 'agency_id' => $source->agency_id, 'wave_id' => $source->wave_id, 'script_id' => $source->script_id,
                    'hook_id' => $toHookId, 'line_id' => $toLineId, 'position' => $source->position,
                    'storage_key' => $key, 'thumb_key' => $thumb, 'original_filename' => $source->original_filename,
                    'mime_type' => $source->mime_type, 'declared_bytes' => $source->declared_bytes, 'size_bytes' => $source->size_bytes,
                    'status' => WaveScriptImage::READY, 'expires_at' => null, 'uploaded_by_user_id' => $actorId,
                ]);
            }
        } catch (\Throwable $e) {
            // The copies made so far go (objects first); their rows only when the database is still usable.
            ConceptImageStorage::deleteAll($madeKeys);
            if ($e instanceof StrategyRuleViolation) {
                foreach ($madeRows as $row) {
                    $row->delete();
                }
            }

            throw $e;
        }

        return count($madeRows);
    }
}
