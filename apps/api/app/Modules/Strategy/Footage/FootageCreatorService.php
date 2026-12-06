<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageClip;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PL-6.3: the creator's side of the footage: read the slots, start (or resume) one clip's multipart upload, get links for parts, finish,
 * abort, and write "what I actually said". The bytes never pass through the API: the device PUTs parts straight to the object store.
 *
 * LOCKS (the plan's order: wave, slot, creator, user, assignment, brief, submission, footage slots by id, clips by id): every write here
 * takes the BRIEF row first and never a lock earlier than that (a creator route that moves no card never touches the wave). Signing a
 * part takes no lock at all. No lock is held across a call to the object store.
 *
 * The upload does NOT continue in the background (the app is suspended): what resumes is the next part, found by asking the store which
 * parts it holds, so a closed app, a lost connection or a second device all pick up from the last finished part.
 */
final class FootageCreatorService
{
    public function __construct(
        private readonly FootageStorage $storage,
        private readonly FootageCompleter $completer,
    ) {}

    /**
     * Everything the footage section of the brief page needs. The first read of a brief that has no footage rows yet makes them (the slots
     * are derived from the frozen script versions; a second read writes nothing).
     *
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function view(Creator $creator, string $assignmentUlid): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        if ($found->declined_at !== null) {
            throw new FootageRefused(FootageRefused::DECLINED, 'You declined this brief.', 409);
        }
        if (! FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $found->id)->exists()) {
            DB::transaction(static function () use ($found): void {
                FootageSubmissions::ensureLocked(FootageContext::lockedBrief($found));
            });
        }
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $found->id)->firstOrFail();

        return FootagePresenter::forCreator($found, $submission, $assignmentUlid);
    }

    /**
     * Start the upload of one clip, or take the open one back.
     *
     * @param  array{filename?: string|null, size: int, mime?: string|null, last_modified?: int|null}  $input
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function start(Creator $creator, User $actor, string $assignmentUlid, string $slotUlid, array $input, bool $retried = false): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $size = (int) $input['size'];
        $name = isset($input['filename']) ? Str::limit(trim((string) $input['filename']), FootageLimits::FILENAME_MAX, '') : null;
        $name = $name === '' ? null : $name;
        $modified = isset($input['last_modified']) ? (int) $input['last_modified'] : null;
        $mime = strtolower(trim((string) ($input['mime'] ?? '')));
        $family = self::assertDeclared($size, $mime, $name);

        $abort = null;
        $resume = null;

        try {
            /** @var FootageClip $clip */
            $clip = DB::transaction(function () use ($found, $slotUlid, $actor, $size, $name, $modified, $mime, $family, &$abort, &$resume): FootageClip {
                $brief = FootageContext::lockedBrief($found);
                // A2: the creator reads the brief first. One tap on "I have read it" opens every slot; a later "Send update" does not close them.
                if ($brief->acknowledged_at === null) {
                    throw new FootageRefused(FootageRefused::NOT_ACKNOWLEDGED, 'Read the brief and confirm it before you add clips.', 409);
                }
                $submission = FootageSubmissions::ensureLocked($brief);
                // PL-6X.1 A1: the id names the BLOCK (any of its rows); the declared family picks the file: a video row or a voice row.
                $any = FootageContext::slotIn($submission, $slotUlid, lock: true);
                // A voice file belongs to a hook or a line, never to a B-roll shot.
                if ($family === 'audio' && $any->kind === FootageSlot::BROLL) {
                    throw new FootageRefused(FootageRefused::TYPE_NOT_ALLOWED, 'A B-roll shot takes a video. Audio is for a hook or a line.', 422);
                }
                $slot = FootageSlots::rowFor($any, $family === 'audio' ? FootageSlot::VOICE : FootageSlot::VIDEO);
                FootageContext::assertMayTouch($submission, $slot);

                $open = FootageClip::query()->withoutGlobalScopes()->where('slot_id', $slot->id)->whereIn('status', FootageClip::OPEN)->lockForUpdate()->first();
                if ($open !== null) {
                    if ($open->status === FootageClip::COMPLETING) {
                        throw new FootageRefused(FootageRefused::UPLOAD_IN_PROGRESS, 'This video is being finished. Give it a moment.', 409);
                    }
                    $same = $open->original_filename === $name && $open->declared_bytes === $size && $open->file_last_modified === $modified && ! $open->expires_at->isPast() && $open->s3_upload_id !== null;
                    if ($same) {
                        $open->last_activity_at = Carbon::now();
                        $open->expires_at = Carbon::now()->addDays(FootageLimits::IDLE_DAYS);
                        $open->save();
                        $resume = $open;

                        return $open;
                    }
                    // A different file for the same slot: the older upload is abandoned (its object is cleaned after the commit).
                    $abort = $open->s3_upload_id === null ? null : ['key' => $open->object_key, 'upload_id' => $open->s3_upload_id];
                    $open->status = FootageClip::ABORTED;
                    $open->purge_after = Carbon::now();
                    $open->save();
                }

                $ulid = (string) Str::ulid();
                $clip = new FootageClip;
                $clip->forceFill([
                    'ulid' => $ulid, 'agency_id' => $brief->agency_id, 'slot_id' => $slot->id, 'status' => FootageClip::UPLOADING,
                    'object_key' => self::keyFor($brief, $ulid), 'part_size' => FootageLimits::PART_BYTES, 'declared_bytes' => $size,
                    'declared_mime' => $mime === '' ? null : Str::limit($mime, 40, ''), 'original_filename' => $name, 'file_last_modified' => $modified,
                    'uploaded_by_user_id' => $actor->id, 'started_at' => Carbon::now(), 'last_activity_at' => Carbon::now(),
                    'expires_at' => Carbon::now()->addDays(FootageLimits::IDLE_DAYS),
                ])->save();
                if ($submission->state === FootageSubmission::NOT_STARTED) {
                    $submission->state = FootageSubmission::IN_PROGRESS;
                    $submission->first_upload_at ??= Carbon::now();
                    $submission->save();
                }

                return $clip;
            });
        } catch (UniqueConstraintViolationException) {
            // The database's one-open-upload-per-slot rule caught two starts that got past the lock: never a 500.
            throw new FootageRefused(FootageRefused::UPLOAD_IN_PROGRESS, 'Another upload of this clip is already open.', 409);
        }

        if ($abort !== null) {
            $this->abortQuietly($abort['key'], $abort['upload_id']);
        }

        if ($resume !== null) {
            try {
                $parts = $this->storage->listParts($clip->object_key, (string) $clip->s3_upload_id);
            } catch (FootageStorageFailed) {
                throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.', 502);
            }
            if ($parts === null && ! $retried) {
                // The store lost the upload (it expired there): abandon the row and begin again with the same file.
                FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->update(['status' => FootageClip::ABORTED, 'purge_after' => Carbon::now()]);

                return $this->start($creator, $actor, $assignmentUlid, $slotUlid, $input, retried: true);
            }

            return FootagePresenter::upload($clip, array_keys($parts ?? []), resumed: true);
        }

        try {
            $uploadId = $this->storage->createMultipart($clip->object_key, self::contentType($mime, $name));
        } catch (FootageStorageFailed) {
            FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->update(['status' => FootageClip::ABORTED, 'purge_after' => Carbon::now()]);
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not be started right now. Try again in a moment.', 502);
        }
        FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->update(['s3_upload_id' => $uploadId]);

        return FootagePresenter::upload($clip->refresh(), [], resumed: false);
    }

    /**
     * Links for some parts of an open upload. Takes NO lock: one read, and a plain update of the activity time.
     *
     * @param  list<int>  $numbers
     * @return array{parts: list<array{number: int, url: string, bytes: int}>, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function signParts(Creator $creator, string $assignmentUlid, string $clipUlid, array $numbers): array
    {
        $clip = $this->ownClip($creator, $assignmentUlid, $clipUlid);
        if ($clip->status !== FootageClip::UPLOADING || $clip->s3_upload_id === null) {
            throw new FootageRefused(FootageRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
        }
        if ($clip->expires_at->isPast()) {
            throw new FootageRefused(FootageRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
        }
        $numbers = array_values(array_unique($numbers));
        $count = FootageLimits::partCount($clip->declared_bytes);
        if ($numbers === [] || count($numbers) > FootageLimits::SIGN_BATCH) {
            throw new FootageRefused(FootageRefused::INCOMPLETE, 'Ask for between 1 and '.FootageLimits::SIGN_BATCH.' parts at a time.', 422);
        }

        $out = [];
        try {
            foreach ($numbers as $n) {
                if ($n < 1 || $n > $count) {
                    throw new FootageRefused(FootageRefused::INCOMPLETE, 'There is no such part.', 422);
                }
                $bytes = FootageLimits::partLength($clip->declared_bytes, $n);
                $out[] = ['number' => $n, 'bytes' => $bytes, 'url' => $this->storage->presignPart($clip->object_key, $clip->s3_upload_id, $n, $bytes, FootageLimits::PART_URL_MINUTES)];
            }
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not continue right now. Try again in a moment.', 502);
        }
        FootageClip::query()->withoutGlobalScopes()->whereKey($clip->id)->where('status', FootageClip::UPLOADING)->update(['last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(FootageLimits::IDLE_DAYS)]);

        return ['parts' => $out, 'expires_in' => FootageLimits::PART_URL_MINUTES * 60];
    }

    /**
     * Where an upload stands (which parts the store holds): what a reopened app asks first. Reads only.
     *
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function resume(Creator $creator, string $assignmentUlid, string $clipUlid): array
    {
        $clip = $this->ownClip($creator, $assignmentUlid, $clipUlid);
        if ($clip->status === FootageClip::UPLOADED) {
            return FootagePresenter::upload($clip, [], resumed: false);
        }
        if ($clip->status !== FootageClip::UPLOADING || $clip->s3_upload_id === null) {
            return FootagePresenter::upload($clip, [], resumed: false);
        }
        try {
            $parts = $this->storage->listParts($clip->object_key, $clip->s3_upload_id);
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.', 502);
        }

        return FootagePresenter::upload($clip, array_keys($parts ?? []), resumed: true);
    }

    /**
     * Finish the upload. Safe to repeat: a clip that is already finished answers with itself; one being finished by another call answers
     * `completing`.
     *
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function complete(Creator $creator, User $actor, string $assignmentUlid, string $clipUlid): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $clip = $this->completer->begin($found, $clipUlid, takeOver: true);
        if ($clip === null) {
            $now = $this->ownClip($creator, $assignmentUlid, $clipUlid);

            return FootagePresenter::upload($now, [], resumed: false);
        }

        return FootagePresenter::upload($this->completer->finish($clip, $actor), [], resumed: false);
    }

    /** Abandon an open upload. The slot's earlier clip is untouched. @throws FootageRefused */
    public function abort(Creator $creator, string $assignmentUlid, string $clipUlid): void
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $target = null;
        DB::transaction(function () use ($found, $clipUlid, &$target): void {
            $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $probe = FootageContext::clipIn($submission, $clipUlid);
            FootageSlot::query()->withoutGlobalScopes()->whereKey($probe->slot_id)->lockForUpdate()->firstOrFail();
            $clip = FootageClip::query()->withoutGlobalScopes()->whereKey($probe->id)->lockForUpdate()->firstOrFail();
            if (! $clip->isOpen()) {
                throw new FootageRefused(FootageRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            $target = $clip->s3_upload_id === null ? null : ['key' => $clip->object_key, 'upload_id' => $clip->s3_upload_id];
            $clip->status = FootageClip::ABORTED;
            $clip->purge_after = Carbon::now();
            $clip->save();
        });
        if ($target !== null) {
            $this->abortQuietly($target['key'], $target['upload_id']);
        }
    }

    /**
     * "What I actually said" for a hook or a line. Plain text; null or empty clears it.
     *
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function say(Creator $creator, string $assignmentUlid, string $slotUlid, ?string $text): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $text = $text === null ? null : trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text));
        $text = $text === '' ? null : $text;
        if ($text !== null && mb_strlen($text) > FootageLimits::SAID_MAX) {
            throw new FootageRefused(FootageRefused::TEXT_TOO_LONG, 'That is too long.', 422);
        }

        return DB::transaction(function () use ($found, $slotUlid, $text): array {
            $brief = FootageContext::lockedBrief($found);
            $submission = FootageSubmissions::ensureLocked($brief);
            $slot = FootageContext::slotIn($submission, $slotUlid, lock: true);
            if ($slot->kind === FootageSlot::BROLL) {
                throw new FootageRefused(FootageRefused::SLOT_LOCKED, 'Only a hook or a line takes a note about what you said.', 409);
            }
            // The words belong to the block and live on its video row, whichever row the id names.
            $slot = $slot->lane === FootageSlot::VIDEO ? $slot : FootageSlots::rowFor($slot, FootageSlot::VIDEO);
            FootageContext::assertMayTouch($submission, $slot);
            $slot->said_text = $text;
            $slot->save();

            return ['slot' => $slot->ulid, 'said_text' => $slot->said_text];
        });
    }

    /** The own clip, found through HER brief and her submission; no storage call happens before it is found. @throws FootageRefused */
    private function ownClip(Creator $creator, string $assignmentUlid, string $clipUlid): FootageClip
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $found->id)->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);

        return FootageContext::clipIn($submission, $clipUlid);
    }

    /** @return 'video'|'audio' @throws FootageRefused */
    private static function assertDeclared(int $size, string $mime, ?string $name): string
    {
        if ($size < 1) {
            throw new FootageRefused(FootageRefused::EMPTY, 'That video is empty.', 422);
        }
        if ($size > FootageLimits::MAX_BYTES) {
            throw new FootageRefused(FootageRefused::TOO_LARGE, 'That video is over 2 GB.', 422);
        }
        if (FootageLimits::audioKind($mime, $name) !== null) {
            return 'audio';
        }
        $ext = $name === null ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $ok = in_array($mime, FootageLimits::DECLARED_MIME, true)
            || (in_array($mime, FootageLimits::BLANK_MIME, true) && in_array($ext, [FootageLimits::MP4, FootageLimits::MOV], true));
        if (! $ok) {
            throw new FootageRefused(FootageRefused::TYPE_NOT_ALLOWED, 'Only MP4 and MOV videos, or M4A, MP3 and WAV audio, are accepted.', 422);
        }

        return 'video';
    }

    private static function contentType(string $mime, ?string $name): string
    {
        $audio = FootageLimits::audioKind($mime, $name);
        if ($audio !== null) {
            return FootageLimits::mimeOf($audio);
        }
        if (in_array($mime, FootageLimits::DECLARED_MIME, true)) {
            return $mime;
        }

        return strtolower(pathinfo((string) $name, PATHINFO_EXTENSION)) === FootageLimits::MOV ? 'video/quicktime' : 'video/mp4';
    }

    /** `agencies/{agency}/brands/{brand}/waves/{wave}/footage/{brief}/{clip}`: ulids only, no extension, never under `creators/{ulid}/`. */
    private static function keyFor(HandoffBrief $brief, string $clipUlid): string
    {
        $wave = Wave::query()->withoutGlobalScopes()->find($brief->wave_id);
        $agency = DB::table('agencies')->where('id', $brief->agency_id)->value('ulid');
        $brand = $wave === null ? null : DB::table('brands')->where('id', $wave->brand_id)->value('ulid');
        if ($wave === null || $agency === null || $brand === null) {
            throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        }

        return sprintf('agencies/%s/brands/%s/waves/%s/footage/%s/%s', $agency, $brand, $wave->ulid, $brief->ulid, $clipUlid);
    }

    private function abortQuietly(string $key, string $uploadId): void
    {
        try {
            $this->storage->abort($key, $uploadId);
        } catch (FootageStorageFailed) {
            // The sweeper retries (the row is aborted with `purge_after`), and the bucket's own rule is the last net.
        }
    }
}
