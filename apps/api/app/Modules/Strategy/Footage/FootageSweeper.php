<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Strategy\Models\FootageClip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.3: leaves nothing behind. Four jobs, each safe to repeat and safe on two servers (each row is claimed with a conditional update,
 * and no database lock is held across a call to the store):
 *
 *   1  an upload with no activity for seven days is aborted at the store and its row closed;
 *   2  an upload row that never got an id from the store (the process died between the row and the call) is closed after 30 minutes;
 *   3  a clip stuck in `completing` for 30 minutes is finished (or closed) by the same code as the creator's own "finish";
 *   4  the object of every `superseded` or `aborted` clip is deleted once its `purge_after` has come (a replaced clip's object goes only
 *      after the new one finished: the row is made `superseded` in that same transaction). A clip kept beside its re-film has no
 *      `purge_after` until it is let go ({@see FootageKeptClips}).
 *
 * Without the scheduler these pile up as invisible objects: see the merge checklist in docs/reviews/pl-6-3-review.md.
 */
final class FootageSweeper
{
    public function __construct(private readonly FootageCompleter $completer) {}

    /**
     * @return array{abandoned: int, never_started: int, finished: int, purged: int, purge_failed: int}
     */
    public function run(bool $dryRun = false, int $limit = 200): array
    {
        $out = ['abandoned' => 0, 'never_started' => 0, 'finished' => 0, 'purged' => 0, 'purge_failed' => 0];
        if (! $this->hasWork()) {
            return $out;
        }
        $now = Carbon::now();

        // 1 + 2: abandoned and never-started uploads.
        $idle = FootageClip::query()->withoutGlobalScopes()->where('status', FootageClip::UPLOADING)
            ->where(static fn ($q) => $q->where('expires_at', '<', $now)->orWhere(static fn ($q2) => $q2->whereNull('s3_upload_id')->where('started_at', '<', $now->copy()->subMinutes(FootageLimits::STUCK_MINUTES))))
            ->orderBy('id')->limit($limit)->get();
        foreach ($idle as $clip) {
            $never = $clip->s3_upload_id === null;
            $never ? $out['never_started']++ : $out['abandoned']++;
            if ($dryRun) {
                continue;
            }
            $closed = FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->where('status', FootageClip::UPLOADING)
                ->update(['status' => FootageClip::ABORTED, 'purge_after' => $now]);
            if ($closed === 1) {
                $this->completer->purge($clip->refresh());
            }
        }

        // 3: stuck in completing.
        $stuck = FootageClip::query()->withoutGlobalScopes()->where('status', FootageClip::COMPLETING)
            ->where('last_activity_at', '<', $now->copy()->subMinutes(FootageLimits::STUCK_MINUTES))->orderBy('id')->limit($limit)->get();
        foreach ($stuck as $clip) {
            if ($dryRun) {
                $out['finished']++;

                continue;
            }
            // Take the row over (the conditional update is the claim), then finish it with the same code the creator's retry uses.
            $claimed = FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->where('status', FootageClip::COMPLETING)
                ->where('last_activity_at', '<', $now->copy()->subMinutes(FootageLimits::STUCK_MINUTES))->update(['last_activity_at' => Carbon::now()]);
            if ($claimed !== 1) {
                continue;
            }
            try {
                $this->completer->finish($clip->refresh(), null);
                $out['finished']++;
            } catch (FootageRefused) {
                // closed by the refusal (not a video, wrong size, gone) or left for the next run (the store is down)
            }
        }

        // 4: delete the objects of replaced and aborted clips.
        $due = FootageClip::query()->withoutGlobalScopes()->whereIn('status', [FootageClip::SUPERSEDED, FootageClip::ABORTED])
            ->whereNotNull('purge_after')->where('purge_after', '<=', $now)->orderBy('id')->limit($limit)->get();
        foreach ($due as $clip) {
            if ($dryRun) {
                $out['purged']++;

                continue;
            }
            $this->completer->purge($clip) ? $out['purged']++ : $out['purge_failed']++;
        }

        return $out;
    }

    /** Rows that need cleaning even when the flag was switched off after they were made. */
    private function hasWork(): bool
    {
        return DB::table('footage_clips')->whereIn('status', ['uploading', 'completing'])->orWhereNotNull('purge_after')->exists();
    }
}
