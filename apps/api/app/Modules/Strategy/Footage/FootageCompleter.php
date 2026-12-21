<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Core\Storage\ByteSniffer;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.3: finishing an upload, in three steps so NO database lock is held across a call to the object store:
 *
 *   A  a short transaction (brief lock) moves the clip `uploading` to `completing`;
 *   B  outside any transaction: every part is there and the right size, the store assembles the object, the object's size is the
 *      declared size, and the BYTES are an MP4 or a MOV ({@see FootageSniffer});
 *   C  a short transaction (brief lock) makes the clip current, supersedes the old one, and audits. AFTER the commit the old
 *      object is deleted: a replaced clip's object goes only after the new one is whole.
 *
 * A crash anywhere leaves a `completing` row and an assembled object, which {@see self::finish()} (called by the creator's retry and by
 * the sweeper) picks up. Every step is safe to repeat.
 */
final class FootageCompleter
{
    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * Step A. Returns the clip to finish, or null when it is already finished or somebody else is finishing it (then: say "completing").
     *
     * @throws FootageRefused
     */
    public function begin(HandoffBrief $found, string $clipUlid, bool $takeOver): ?FootageClip
    {
        $gone = false;
        $refused = null;
        $started = DB::transaction(function () use ($found, $clipUlid, $takeOver, &$gone, &$refused): ?FootageClip {
            $brief = FootageContext::lockedBrief($found);
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $clip = FootageContext::clipIn($submission, $clipUlid);
            // Lock order: slot, then clip.
            $slot = FootageSlot::query()->withoutGlobalScopes()->whereKey($clip->slot_id)->lockForUpdate()->firstOrFail();
            $clip = FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->lockForUpdate()->firstOrFail();

            if ($clip->status === FootageClip::UPLOADED) {
                return null;
            }
            if ($clip->status === FootageClip::COMPLETING) {
                $stale = $clip->last_activity_at->lessThan(Carbon::now()->subSeconds(60));
                if (! $takeOver || ! $stale) {
                    return null;
                }
            } elseif ($clip->status !== FootageClip::UPLOADING) {
                throw new FootageRefused(FootageRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            if ($clip->expires_at->isPast()) {
                throw new FootageRefused(FootageRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            if ($slot->retired_at !== null) {
                $this->discard($clip);
                $gone = true;   // refused after the commit: throwing here would undo the discard

                return null;
            }
            try {
                FootageContext::assertMayTouch($submission, $slot);
            } catch (FootageRefused $e) {
                // The slot was locked (approved, or submitted) while this upload was being sent: close the upload so it does not sit open
                // for a week, and refuse after the commit (throwing here would roll the close back).
                $this->discard($clip);
                $refused = $e;

                return null;
            }

            $clip->status = FootageClip::COMPLETING;
            $clip->last_activity_at = Carbon::now();
            $clip->save();

            return $clip;
        });
        if ($refused instanceof FootageRefused) {
            // The open upload at the store is cleaned by the sweeper (the row is aborted with `purge_after`) or by purge() at once.
            $this->purge(FootageClip::query()->withoutGlobalScopes()->where('ulid', $clipUlid)->firstOrFail());
            throw $refused;
        }
        if ($gone) {
            throw new FootageRefused(FootageRefused::SLOT_GONE, 'This part of the brief was removed.', 409);
        }

        return $started;
    }

    /**
     * Steps B and C for a clip that is `completing`.
     *
     * @throws FootageRefused
     */
    public function finish(FootageClip $clip, ?User $actor): FootageClip
    {
        $verified = $this->verify($clip);

        return $this->commit($clip, $verified['bytes'], $verified['container'], $actor);
    }

    /** Deletes the object of a superseded or aborted clip; on a failure the row keeps `purge_after` for the sweeper. */
    public function purge(FootageClip $clip): bool
    {
        try {
            if ($clip->s3_upload_id !== null && $clip->status !== FootageClip::UPLOADED) {
                $this->storage->abort($clip->object_key, $clip->s3_upload_id);
            }
            $this->storage->delete($clip->object_key);
        } catch (FootageStorageFailed) {
            return false;
        }
        $clip->forceFill(['purge_after' => null, 'object_deleted_at' => Carbon::now(), 's3_upload_id' => null])->save();

        return true;
    }

    /**
     * Step B.
     *
     * @return array{bytes: int, container: string}
     *
     * @throws FootageRefused
     */
    private function verify(FootageClip $clip): array
    {
        $key = $clip->object_key;
        try {
            $parts = $clip->s3_upload_id === null ? null : $this->storage->listParts($key, $clip->s3_upload_id);
            if ($parts !== null) {
                $count = FootageLimits::partCount($clip->declared_bytes);
                $missing = [];
                $etags = [];
                for ($n = 1; $n <= $count; $n++) {
                    if (! isset($parts[$n]) || $parts[$n]['size'] !== FootageLimits::partLength($clip->declared_bytes, $n)) {
                        $missing[] = $n;
                    } else {
                        $etags[$n] = $parts[$n]['etag'];
                    }
                }
                if ($missing !== []) {
                    $this->reopen($clip);
                    throw new FootageRefused(FootageRefused::PARTS_MISSING, 'Some of the video has not arrived yet.', 409, ['missing' => array_slice($missing, 0, 200)]);
                }
                $this->storage->complete($key, (string) $clip->s3_upload_id, $etags);
            }

            // The upload may have been assembled by an earlier try that died: then the object is there and the upload is gone.
            $size = $this->storage->size($key);
            if ($size === null) {
                $this->fail($clip);
                throw new FootageRefused(FootageRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            if ($size !== $clip->declared_bytes) {
                $this->fail($clip);
                throw new FootageRefused(FootageRefused::SIZE_MISMATCH, 'The video that arrived is not the size that was announced.', 422);
            }
            $read = fn (int $start, int $length): string => $this->storage->readRange($key, $start, $length);
            $audio = FootageLimits::audioKind((string) $clip->declared_mime, $clip->original_filename);
            if ($audio !== null) {
                // PL-6X.1: a voice file. The bytes must be that audio kind, and the slot must be a hook or a line.
                $row = FootageSlot::query()->withoutGlobalScopes()->whereKey($clip->slot_id)->first(['kind', 'lane']);
                if ($row === null || $row->kind === FootageSlot::BROLL || $row->lane !== FootageSlot::VOICE || ! ByteSniffer::is($audio, $size, $read)) {
                    $this->fail($clip);
                    throw new FootageRefused(FootageRefused::NOT_A_VIDEO, "That file doesn't look like a normal M4A, MP3 or WAV audio file.", 422);
                }
                $container = $audio;
            } else {
                $container = FootageSniffer::container($size, $read);
            }
            if ($audio === null && $container !== null && FootageSlot::query()->withoutGlobalScopes()->whereKey($clip->slot_id)->value('lane') !== FootageSlot::VIDEO) {
                // Bytes decide: a video container on a voice row is never kept.
                $container = null;
            }
            if ($container === null) {
                $this->fail($clip);
                throw new FootageRefused(FootageRefused::NOT_A_VIDEO, "That file doesn't look like a normal MP4 or MOV video.", 422);
            }
        } catch (FootageStorageFailed) {
            // Left `completing`: the creator's retry (after a minute) or the sweeper finishes it. Nothing is lost.
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The video could not be finished right now. Try again in a minute.', 502);
        }

        return ['bytes' => $size, 'container' => $container];
    }

    /** Step C. */
    private function commit(FootageClip $clip, int $bytes, string $container, ?User $actor): FootageClip
    {
        $old = null;
        $refusal = null;
        DB::transaction(function () use ($clip, $bytes, $container, $actor, &$old, &$refusal): void {
            $slot = FootageSlot::query()->withoutGlobalScopes()->whereKey($clip->slot_id)->firstOrFail();
            $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey(
                FootageSubmission::query()->withoutGlobalScopes()->whereKey($slot->submission_id)->value('brief_id'),
            )->lockForUpdate()->firstOrFail();
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $slot = FootageSlot::query()->withoutGlobalScopes()->whereKey($slot->id)->lockForUpdate()->firstOrFail();
            $fresh = FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status === FootageClip::UPLOADED) {
                return;   // finished by the other process
            }
            if ($fresh->status !== FootageClip::COMPLETING) {
                throw new FootageRefused(FootageRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            if ($brief->declined_at !== null || $slot->retired_at !== null) {
                // The assembled object stays until the sweeper removes it: footage of a declined brief is kept only when it finished before.
                $fresh->status = FootageClip::ABORTED;
                $fresh->purge_after = Carbon::now();
                $fresh->save();
                // Refused AFTER the commit: throwing here would roll the abort back and leave the row `completing` for ever.
                $refusal = new FootageRefused($brief->declined_at !== null ? FootageRefused::DECLINED : FootageRefused::SLOT_GONE, 'This upload can no longer be used.', 409);

                return;
            }

            $submission->refresh();
            if (! FootageContext::mayTouch($submission, $slot)) {
                // The agency approved this slot while the new clip was being sent: an approved clip is never replaced by the creator.
                $fresh->status = FootageClip::ABORTED;
                $fresh->purge_after = Carbon::now();
                $fresh->save();
                $refusal = new FootageRefused(FootageRefused::SLOT_LOCKED, 'The agency approved the clip you were replacing. The new upload was not used.', 409);

                return;
            }

            $previous = $slot->current_clip_id;
            if ($previous !== null) {
                $old = FootageClip::query()->withoutGlobalScopes()->whereKey($previous)->lockForUpdate()->first();
                if ($old !== null && $slot->state === FootageSlot::REFILM_ASKED) {
                    // C9: the clip the agency asked to re-film stays beside the new one until the new one is approved.
                    FootageKeptClips::keep($slot, $old);
                    $old = null;
                } elseif ($old !== null) {
                    $old->status = FootageClip::SUPERSEDED;
                    $old->purge_after = Carbon::now();
                    $old->save();
                }
            }
            $fresh->status = FootageClip::UPLOADED;
            $fresh->actual_bytes = $bytes;
            $fresh->container = $container;
            $fresh->completed_at = Carbon::now();
            $fresh->s3_upload_id = null;
            $fresh->uploaded_by_user_id = $actor->id ?? $fresh->uploaded_by_user_id;
            $fresh->save();

            $slot->current_clip_id = $fresh->id;
            $slot->state = FootageSlot::UPLOADED;
            $slot->changed_since_upload = false;
            $slot->approved_by_user_id = null;
            $slot->approved_at = null;
            $slot->save();

            if ($submission->state === FootageSubmission::NOT_STARTED) {
                $submission->state = FootageSubmission::IN_PROGRESS;
            }
            $submission->first_upload_at ??= Carbon::now();
            $submission->save();

            Audit::log(
                action: AuditAction::HandoffFootageUploaded,
                actor: $actor,
                subject: $fresh,
                // Literal keys: ids, a byte count and the container word. Never the file name.
                metadata: ['footage_submission_id' => $submission->id, 'footage_slot_id' => $slot->id, 'footage_clip_id' => $fresh->id, 'previous_clip_id' => $previous, 'clip_bytes' => $bytes, 'clip_container' => $container],
                agencyId: $brief->agency_id,
            );
        });

        if ($refusal instanceof FootageRefused) {
            throw $refusal;
        }

        // After the commit: the replaced clip's object goes only now that the new one is whole (a kept one stays). A failure is retried by the sweeper.
        if ($old instanceof FootageClip) {
            $this->purge($old);
        }

        return $clip->refresh();
    }

    private function reopen(FootageClip $clip): void
    {
        FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->where('status', FootageClip::COMPLETING)->update(['status' => FootageClip::UPLOADING, 'last_activity_at' => Carbon::now()]);
    }

    /** The upload cannot become a clip: mark it aborted and let the sweeper remove whatever the store holds. */
    private function fail(FootageClip $clip): void
    {
        FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->update(['status' => FootageClip::ABORTED, 'purge_after' => Carbon::now()]);
        $clip->refresh();
        $this->purge($clip);
    }

    /** Aborts a clip row inside the caller's transaction (the object is cleaned after the commit by {@see self::purge()}). */
    private function discard(FootageClip $clip): void
    {
        $clip->status = FootageClip::ABORTED;
        $clip->purge_after = Carbon::now();
        $clip->save();
    }
}
