<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Jobs;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Strategy\Models\WaveConceptImage;
use App\Modules\Strategy\Models\WaveCopy;
use App\Modules\Strategy\Models\WaveCopyImage;
use App\Modules\Strategy\Services\ConceptImageStorage;
use App\Modules\Waves\Models\Wave;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies the concept images of a wave that was started from an earlier one (PL-3.3, option A), AFTER the wave exists. Queue: the
 * DEFAULT queue (the `laravel-queue` worker, `--memory=768`); no scheduler entry. Chunks of 25 work rows; a chunk that leaves work
 * behind dispatches the next one. `tries` 3 with backoff.
 *
 * Per work row: the original and the thumbnail are copied server-side to the RESERVED target keys (idempotent: a retry after a crash
 * overwrites its own object), then ONE short transaction under the wave lock inserts the `ready` image row (guarded by its reserved
 * ulid) and marks the work row done. An image row therefore never exists `pending`. A source object that is gone fails that row with
 * `source_missing`; the others go on. The copy ends `done`, or `partial` when any row failed (Retry re-queues the failed rows).
 */
final class CopyWaveImages implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const int CHUNK = 25;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 300;

    public function __construct(public readonly int $copyId) {}

    public function handle(): void
    {
        $copy = WaveCopy::query()->withoutGlobalScope(BelongsToAgencyScope::class)->find($this->copyId);
        if ($copy === null) {
            return;
        }
        if ($copy->state === WaveCopy::QUEUED) {
            $copy->forceFill(['state' => WaveCopy::RUNNING, 'started_at' => $copy->started_at ?? now(), 'finished_at' => null])->save();
        }

        $items = WaveCopyImage::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('copy_id', $copy->id)->where('state', WaveCopyImage::TODO)->orderBy('id')->limit(self::CHUNK)->get();
        foreach ($items as $item) {
            $this->one($copy, $item);
        }

        $left = WaveCopyImage::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('copy_id', $copy->id)->where('state', WaveCopyImage::TODO)->exists();
        $this->refresh($copy, finished: ! $left);
        if ($left) {
            self::dispatch($copy->id);
        }
    }

    /** The whole job failed after its tries: the copy is partial, never stuck running. */
    public function failed(?Throwable $e): void
    {
        $copy = WaveCopy::query()->withoutGlobalScope(BelongsToAgencyScope::class)->find($this->copyId);
        if ($copy !== null) {
            WaveCopyImage::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('copy_id', $copy->id)->where('state', WaveCopyImage::TODO)
                ->update(['state' => WaveCopyImage::FAILED, 'error_code' => 'copy_failed']);
            $this->refresh($copy, finished: true);
        }
    }

    private function one(WaveCopy $copy, WaveCopyImage $item): void
    {
        $item->attempts++;
        $disk = ConceptImageStorage::disk();
        try {
            if (! $disk->exists($item->source_storage_key)) {
                $this->mark($item, WaveCopyImage::FAILED, 'source_missing');

                return;
            }
            if (! ConceptImageStorage::copy($item->source_storage_key, $item->target_storage_key)) {
                $this->mark($item, WaveCopyImage::FAILED, 'copy_failed');

                return;
            }
            // The thumbnail is copied, not regenerated; a missing one is not fatal (the image row then has none).
            $thumb = null;
            if ($item->source_thumb_key !== null && $item->target_thumb_key !== null && $disk->exists($item->source_thumb_key) && ConceptImageStorage::copy($item->source_thumb_key, $item->target_thumb_key)) {
                $thumb = $item->target_thumb_key;
            }

            DB::transaction(function () use ($item, $thumb): void {
                Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->whereKey($item->wave_id)->lockForUpdate()->first();
                $exists = WaveConceptImage::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('ulid', $item->target_ulid)->exists();
                if (! $exists) {
                    $row = new WaveConceptImage;
                    $row->forceFill([
                        'ulid' => $item->target_ulid, 'agency_id' => $item->agency_id, 'wave_id' => $item->wave_id, 'market_id' => $item->market_id,
                        'concept_id' => $item->concept_id, 'storage_key' => $item->target_storage_key, 'thumb_key' => $thumb,
                        'original_filename' => $item->original_filename, 'mime_type' => $item->mime_type, 'declared_bytes' => $item->size_bytes ?? 0,
                        'size_bytes' => $item->size_bytes, 'status' => WaveConceptImage::READY, 'expires_at' => null, 'position' => $item->position,
                        'uploaded_by_user_id' => null,
                    ])->save();
                }
                $this->mark($item, WaveCopyImage::DONE, null);
            });
        } catch (Throwable) {
            $this->mark($item, WaveCopyImage::FAILED, 'copy_failed');
        }
    }

    private function mark(WaveCopyImage $item, string $state, ?string $code): void
    {
        $item->forceFill(['state' => $state, 'error_code' => $code])->save();
    }

    /** The counters are re-counted from the work rows (never incremented), so a retry cannot drift them. */
    private function refresh(WaveCopy $copy, bool $finished): void
    {
        $rows = WaveCopyImage::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('copy_id', $copy->id)->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $failed = (int) ($rows[WaveCopyImage::FAILED] ?? 0);
        $copy->forceFill([
            'images_done' => (int) ($rows[WaveCopyImage::DONE] ?? 0),
            'images_failed' => $failed,
            'state' => $finished ? ($failed > 0 ? WaveCopy::PARTIAL : WaveCopy::DONE) : WaveCopy::RUNNING,
            'finished_at' => $finished ? now() : null,
        ])->save();
    }
}
