<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Strategy\Models\FootageExtra;
use Illuminate\Support\Carbon;

/**
 * PL-6X.1: leaves nothing behind after creator extra files. Safe to repeat and safe on two servers (each row is claimed by a conditional
 * update; no database lock is held across a call to the store):
 *
 *   1  an upload with no activity for seven days, or that never got an id from the store (30 minutes), is aborted at the store and closed;
 *   2  a file stuck in `completing` for 30 minutes goes back to `uploading`, so the creator's own retry (or the idle rule above) ends it;
 *   3  the object of a closed (`aborted`) row, or of a removed row, that is still at the store is deleted again.
 */
final class FootageExtrasSweeper
{
    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * @return array{abandoned: int, never_started: int, reopened: int, purged: int, purge_failed: int}
     */
    public function run(bool $dryRun = false, int $limit = 200): array
    {
        $out = ['abandoned' => 0, 'never_started' => 0, 'reopened' => 0, 'purged' => 0, 'purge_failed' => 0];
        $now = Carbon::now();

        $idle = FootageExtra::query()->withoutGlobalScopes()->where('status', FootageExtra::UPLOADING)
            ->where(static fn ($q) => $q->where('expires_at', '<', $now)->orWhere(static fn ($q2) => $q2->whereNull('s3_upload_id')->where('started_at', '<', $now->copy()->subMinutes(FootageLimits::STUCK_MINUTES))))
            ->orderBy('id')->limit($limit)->get();
        foreach ($idle as $row) {
            $row->s3_upload_id === null ? $out['never_started']++ : $out['abandoned']++;
            if (! $dryRun) {
                FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->where('status', FootageExtra::UPLOADING)->update(['status' => FootageExtra::ABORTED]);
            }
        }

        $stuck = FootageExtra::query()->withoutGlobalScopes()->where('status', FootageExtra::COMPLETING)
            ->where('last_activity_at', '<', $now->copy()->subMinutes(FootageLimits::STUCK_MINUTES))->orderBy('id')->limit($limit)->get();
        foreach ($stuck as $row) {
            $out['reopened']++;
            if (! $dryRun) {
                FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->where('status', FootageExtra::COMPLETING)
                    ->where('last_activity_at', '<', $now->copy()->subMinutes(FootageLimits::STUCK_MINUTES))
                    ->update(['status' => FootageExtra::UPLOADING, 'last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(FootageLimits::IDLE_DAYS)]);
            }
        }

        $due = FootageExtra::query()->withoutGlobalScopes()->whereNull('object_deleted_at')
            ->where(static fn ($q) => $q->where('status', FootageExtra::ABORTED)->orWhereNotNull('removed_at'))->orderBy('id')->limit($limit)->get();
        foreach ($due as $row) {
            if ($dryRun) {
                $out['purged']++;

                continue;
            }
            try {
                if ($row->s3_upload_id !== null) {
                    $this->storage->abort($row->object_key, $row->s3_upload_id);
                }
                $this->storage->delete($row->object_key);
            } catch (FootageStorageFailed) {
                $out['purge_failed']++;

                continue;
            }
            FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->update(['object_deleted_at' => Carbon::now(), 's3_upload_id' => null]);
            $out['purged']++;
        }

        return $out;
    }
}
