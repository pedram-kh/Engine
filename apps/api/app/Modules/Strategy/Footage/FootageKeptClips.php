<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Staging walk, part 3 (C9, ruling Q12): the EARLIER clip of a file the agency asked to re-film.
 *
 * It is kept when the new clip arrives, with the agency's note and when it was asked, so the reviewer can compare. One per file: the
 * newest one asked for; an older one goes. It is deleted when the new clip is approved, when its block leaves the brief, and
 * when the creator's account is erased. (A creator cannot decline once footage was submitted, so a decline never meets one.) Deleting is a `purge_after` on the row: {@see FootageSweeper} removes the
 * object on its next run (every 15 minutes) and tries again on a failure. A clip the creator replaced on their own is never kept.
 *
 * What stays after that is the row with its note (`refilm_asked_at` set): the review still says "Re-filmed" and why.
 */
final class FootageKeptClips
{
    /** Inside the caller's transaction, with the slot and the clip locked: this clip was asked to be re-filmed and a new one just arrived. */
    public static function keep(FootageSlot $slot, FootageClip $old): void
    {
        self::release([$slot->id]);
        $old->status = FootageClip::SUPERSEDED;
        $old->purge_after = null;
        $old->refilm_note = $slot->refilm_note;
        $old->refilm_asked_at = $slot->refilm_at ?? Carbon::now();
        $old->save();
    }

    /** The kept clips of these files are not needed any more. @param list<int> $slotIds */
    public static function release(array $slotIds): void
    {
        if ($slotIds !== []) {
            self::live()->whereIn('slot_id', $slotIds)->update(['purge_after' => Carbon::now()]);
        }
    }

    /**
     * The newest re-filmed clip of each file, kept or already gone, keyed by the file's row id.
     *
     * @param  list<int>  $slotIds
     * @return array<int, FootageClip>
     */
    public static function of(array $slotIds): array
    {
        $out = [];
        if ($slotIds !== []) {
            foreach (FootageClip::query()->withoutGlobalScopes()->whereIn('slot_id', $slotIds)->whereNotNull('refilm_asked_at')->orderBy('id')->get() as $clip) {
                $out[$clip->slot_id] = $clip;
            }
        }

        return $out;
    }

    public static function isLive(FootageClip $clip): bool
    {
        return $clip->status === FootageClip::SUPERSEDED && $clip->refilm_asked_at !== null && $clip->purge_after === null && $clip->object_deleted_at === null;
    }

    /** @return Builder<FootageClip> */
    private static function live(): Builder
    {
        return FootageClip::query()->withoutGlobalScopes()->where('status', FootageClip::SUPERSEDED)->whereNotNull('refilm_asked_at')->whereNull('purge_after')->whereNull('object_deleted_at');
    }
}
