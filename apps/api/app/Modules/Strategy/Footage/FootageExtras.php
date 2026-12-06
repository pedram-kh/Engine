<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Core\Storage\ByteSniffer;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Creators\Models\Creator;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageExtra;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScript;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PL-6X.1 part B: "Extra files" of a script. A creator adds photos (JPG, PNG, HEIC), voice (M4A, MP3, WAV) and video (MP4, MOV) that help
 * the editor: up to 30 per script, each up to 2 GB, each with a note of up to 300 characters. Same storage seam, same parts and the same
 * rules about bytes as a footage clip, but NOT tied to a slot and NOT part of the submission's progress or "Submit".
 *
 *   - allowed after the footage is submitted, until editing starts on her card (the stages `in_edits` and later), then 409 `editing_started`;
 *   - the type is decided by the BYTES (declared type and extension only choose which check the bytes get);
 *   - LOCKS: the brief row, then the submission row; never a lock across a call to the object store; signing a part takes none;
 *   - audit rows carry ids, a kind word and a byte count: never a file name, a note or a link; a link is returned in a POST body only;
 *   - erasure keeps the object and scrubs `original_filename` and `note`.
 */
final class FootageExtras
{
    private const array EDITING_STAGES = ['in_edits', 'client_review', 'approved'];

    /** @var array<string, array{0: string, 1: string}> extension => [kind, container the bytes must give ('video' = mp4 or mov)] */
    private const array BY_EXTENSION = [
        'jpg' => ['photo', 'jpg'], 'jpeg' => ['photo', 'jpg'], 'png' => ['photo', 'png'], 'heic' => ['photo', 'heic'], 'heif' => ['photo', 'heic'],
        'm4a' => ['audio', 'm4a'], 'mp3' => ['audio', 'mp3'], 'wav' => ['audio', 'wav'],
        'mp4' => ['video', 'video'], 'mov' => ['video', 'video'],
    ];

    /** @var array<string, array{0: string, 1: string}> */
    private const array BY_MIME = [
        'image/jpeg' => ['photo', 'jpg'], 'image/png' => ['photo', 'png'], 'image/heic' => ['photo', 'heic'], 'image/heif' => ['photo', 'heic'],
        'audio/mp4' => ['audio', 'm4a'], 'audio/x-m4a' => ['audio', 'm4a'], 'audio/m4a' => ['audio', 'm4a'], 'audio/mpeg' => ['audio', 'mp3'], 'audio/mp3' => ['audio', 'mp3'],
        'audio/wav' => ['audio', 'wav'], 'audio/x-wav' => ['audio', 'wav'], 'audio/wave' => ['audio', 'wav'], 'audio/vnd.wave' => ['audio', 'wav'],
        'video/mp4' => ['video', 'video'], 'video/quicktime' => ['video', 'video'],
    ];

    public function __construct(private readonly FootageStorage $storage) {}

    /**
     * The extras of every script of the brief, for the creator's page and the agency review.
     *
     * @return array{limits: array<string, mixed>, scripts: list<array<string, mixed>>}
     */
    public static function present(FootageSubmission $submission, bool $forCreator, ?HandoffBrief $brief = null): array
    {
        $scriptIds = DB::table('footage_slots')->where('submission_id', $submission->id)->whereNull('retired_at')->distinct()->pluck('script_id')->all();
        $scripts = WaveScript::query()->withoutGlobalScopes()->whereIn('id', $scriptIds)->orderBy('number')->get(['id', 'ulid', 'number']);
        $rows = FootageExtra::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->whereNull('removed_at')->where('status', '!=', FootageExtra::ABORTED)->orderBy('id')->get()->groupBy('script_id');

        $out = [];
        foreach ($scripts as $s) {
            $out[] = [
                'script' => (int) $s->number, 'id' => $s->ulid,
                'extras' => ($rows->get($s->id) ?? collect())->map(static fn (FootageExtra $e): array => [
                    'id' => $e->ulid, 'status' => $e->status, 'kind' => $e->kind, 'container' => $e->container, 'bytes' => $e->actual_bytes ?? $e->declared_bytes,
                    'note' => $e->note, 'added_at' => $e->completed_at?->toIso8601String(),
                ] + ($forCreator ? ['name' => $e->original_filename] : []))->values()->all(),
            ];
        }

        // The creator's page asks one thing more: may she still add or change an extra? (the brief is read and editing has not started.)
        $open = $forCreator && $brief !== null ? ['open' => $brief->acknowledged_at !== null && ! self::editingStarted($brief)] : [];

        return $open + [
            'limits' => ['per_script' => FootageLimits::EXTRAS_PER_SCRIPT, 'max_bytes' => FootageLimits::MAX_BYTES, 'part_bytes' => FootageLimits::PART_BYTES, 'note_max' => FootageLimits::EXTRA_NOTE_MAX, 'types' => array_keys(self::BY_EXTENSION)],
            'scripts' => $out,
        ];
    }

    /**
     * @param  array{size: int, filename?: string|null, mime?: string|null, note?: string|null}  $in
     * @return array<string, mixed>
     *
     * @throws FootageRefused
     */
    public function start(Creator $creator, User $actor, string $assignmentUlid, string $scriptUlid, array $in): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $size = (int) $in['size'];
        $name = isset($in['filename']) ? Str::limit(trim((string) $in['filename']), FootageLimits::FILENAME_MAX, '') : null;
        $name = $name === '' ? null : $name;
        $mime = strtolower(trim((string) ($in['mime'] ?? '')));
        $note = self::cleanNote($in['note'] ?? null);
        [$kind] = self::declared($size, $mime, $name);

        $extra = DB::transaction(function () use ($found, $actor, $scriptUlid, $size, $name, $mime, $note, $kind): FootageExtra {
            $brief = FootageContext::lockedBrief($found);
            if ($brief->acknowledged_at === null) {
                throw new FootageRefused(FootageRefused::NOT_ACKNOWLEDGED, 'Read the brief and confirm it before you add files.', 409);
            }
            $submission = FootageSubmissions::ensureLocked($brief);
            $this->assertOpen($brief);
            $script = $this->scriptIn($submission, $scriptUlid);
            $live = FootageExtra::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->where('script_id', $script->id)->whereIn('status', FootageExtra::LIVE)->whereNull('removed_at')->count();
            if ($live >= FootageLimits::EXTRAS_PER_SCRIPT) {
                throw new FootageRefused(FootageRefused::EXTRAS_LIMIT, 'This script already has the most extra files it takes ('.FootageLimits::EXTRAS_PER_SCRIPT.').', 409);
            }
            $ulid = (string) Str::ulid();

            return FootageExtra::query()->withoutGlobalScopes()->create([
                'ulid' => $ulid, 'agency_id' => $brief->agency_id, 'submission_id' => $submission->id, 'script_id' => $script->id, 'status' => FootageExtra::UPLOADING,
                'kind' => $kind, 'declared_mime' => $mime === '' ? null : Str::limit($mime, 40, ''), 'original_filename' => $name, 'note' => $note,
                'object_key' => self::keyFor($brief, $ulid), 'part_size' => FootageLimits::PART_BYTES, 'declared_bytes' => $size,
                'uploaded_by_user_id' => $actor->id, 'started_at' => Carbon::now(), 'last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(FootageLimits::IDLE_DAYS),
            ]);
        });

        try {
            $uploadId = $this->storage->createMultipart($extra->object_key, self::contentType($mime, $name));
        } catch (FootageStorageFailed) {
            FootageExtra::query()->withoutGlobalScopes()->whereKey($extra->id)->update(['status' => FootageExtra::ABORTED]);
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not be started right now. Try again in a moment.', 502);
        }
        FootageExtra::query()->withoutGlobalScopes()->whereKey($extra->id)->update(['s3_upload_id' => $uploadId]);

        return self::upload($extra, []);
    }

    /**
     * @param  list<int>  $numbers
     * @return array{parts: list<array{number: int, url: string, bytes: int}>, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function signParts(Creator $creator, string $assignmentUlid, string $extraUlid, array $numbers): array
    {
        $extra = $this->own($creator, $assignmentUlid, $extraUlid);
        if ($extra->status !== FootageExtra::UPLOADING || $extra->s3_upload_id === null) {
            throw new FootageRefused(FootageRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
        }
        if ($extra->expires_at->isPast()) {
            throw new FootageRefused(FootageRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
        }
        $numbers = array_values(array_unique($numbers));
        $count = FootageLimits::partCount($extra->declared_bytes);
        if ($numbers === [] || count($numbers) > FootageLimits::SIGN_BATCH) {
            throw new FootageRefused(FootageRefused::INCOMPLETE, 'Ask for between 1 and '.FootageLimits::SIGN_BATCH.' parts at a time.', 422);
        }
        $out = [];
        try {
            foreach ($numbers as $n) {
                if ($n < 1 || $n > $count) {
                    throw new FootageRefused(FootageRefused::INCOMPLETE, 'There is no such part.', 422);
                }
                $bytes = FootageLimits::partLength($extra->declared_bytes, $n);
                $out[] = ['number' => $n, 'bytes' => $bytes, 'url' => $this->storage->presignPart($extra->object_key, $extra->s3_upload_id, $n, $bytes, FootageLimits::PART_URL_MINUTES)];
            }
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not continue right now. Try again in a moment.', 502);
        }
        FootageExtra::query()->withoutGlobalScopes()->whereKey($extra->id)->where('status', FootageExtra::UPLOADING)->update(['last_activity_at' => Carbon::now(), 'expires_at' => Carbon::now()->addDays(FootageLimits::IDLE_DAYS)]);

        return ['parts' => $out, 'expires_in' => FootageLimits::PART_URL_MINUTES * 60];
    }

    /** @return array<string, mixed> @throws FootageRefused */
    public function resume(Creator $creator, string $assignmentUlid, string $extraUlid): array
    {
        $extra = $this->own($creator, $assignmentUlid, $extraUlid);
        $parts = [];
        if ($extra->status === FootageExtra::UPLOADING && $extra->s3_upload_id !== null) {
            try {
                $parts = array_keys($this->storage->listParts($extra->object_key, $extra->s3_upload_id) ?? []);
            } catch (FootageStorageFailed) {
                throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The upload could not be checked right now. Try again in a moment.', 502);
            }
        }

        return self::upload($extra, $parts);
    }

    /** @return array<string, mixed> @throws FootageRefused */
    public function complete(Creator $creator, User $actor, string $assignmentUlid, string $extraUlid): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $own = $this->own($creator, $assignmentUlid, $extraUlid);
        if ($own->status === FootageExtra::READY) {
            return self::upload($own, []);
        }
        $claimed = DB::transaction(function () use ($found, $own): ?FootageExtra {
            $brief = FootageContext::lockedBrief($found);
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $row = FootageExtra::query()->withoutGlobalScopes()->whereKey($own->id)->where('submission_id', $submission->id)->lockForUpdate()->firstOrFail();
            if ($row->status === FootageExtra::READY) {
                return null;
            }
            if ($row->status === FootageExtra::COMPLETING && $row->last_activity_at->greaterThan(Carbon::now()->subSeconds(60))) {
                throw new FootageRefused(FootageRefused::UPLOAD_IN_PROGRESS, 'This file is being finished. Give it a moment.', 409);
            }
            if (! in_array($row->status, [FootageExtra::UPLOADING, FootageExtra::COMPLETING], true)) {
                throw new FootageRefused(FootageRefused::UPLOAD_NOT_OPEN, 'That upload is not open any more.', 409);
            }
            if ($row->expires_at->isPast()) {
                throw new FootageRefused(FootageRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            $row->forceFill(['status' => FootageExtra::COMPLETING, 'last_activity_at' => Carbon::now()])->save();

            return $row;
        });
        if ($claimed === null) {
            return self::upload(FootageExtra::query()->withoutGlobalScopes()->whereKey($own->id)->firstOrFail(), []);
        }

        return self::upload($this->finish($claimed, $actor, $found), []);
    }

    /** Remove one extra (an open upload is aborted). The object goes first; a store outage keeps the row and says so. @throws FootageRefused */
    public function remove(Creator $creator, User $actor, string $assignmentUlid, string $extraUlid): void
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        DB::transaction(function () use ($found, $actor, $extraUlid, $creator, $assignmentUlid): void {
            $brief = FootageContext::lockedBrief($found);
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $own = $this->own($creator, $assignmentUlid, $extraUlid);
            $row = FootageExtra::query()->withoutGlobalScopes()->whereKey($own->id)->where('submission_id', $submission->id)->lockForUpdate()->firstOrFail();
            if ($row->removed_at !== null || $row->status === FootageExtra::ABORTED) {
                throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            }
            $this->assertOpen($brief);
            try {
                if ($row->s3_upload_id !== null && $row->status !== FootageExtra::READY) {
                    $this->storage->abort($row->object_key, $row->s3_upload_id);
                }
                $this->storage->delete($row->object_key);
            } catch (FootageStorageFailed) {
                throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The file could not be removed right now. Try again in a moment.', 502);
            }
            $wasReady = $row->status === FootageExtra::READY;
            $row->forceFill(['status' => $wasReady ? FootageExtra::READY : FootageExtra::ABORTED, 'removed_at' => Carbon::now(), 'object_deleted_at' => Carbon::now(), 's3_upload_id' => null])->save();
            if ($wasReady) {
                Audit::log(
                    action: AuditAction::FootageExtraRemoved,
                    actor: $actor,
                    subject: $row,
                    metadata: ['footage_submission_id' => $submission->id, 'script_id' => $row->script_id, 'footage_extra_id' => $row->id, 'extra_kind' => $row->kind],
                    agencyId: $brief->agency_id,
                );
            }
        });
    }

    /** The note of an extra: plain text, 300 characters, empty clears it. @return array<string, mixed> @throws FootageRefused */
    public function setNote(Creator $creator, string $assignmentUlid, string $extraUlid, ?string $note): array
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $clean = self::cleanNote($note);

        return DB::transaction(function () use ($found, $creator, $assignmentUlid, $extraUlid, $clean): array {
            $brief = FootageContext::lockedBrief($found);
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $own = $this->own($creator, $assignmentUlid, $extraUlid);
            $row = FootageExtra::query()->withoutGlobalScopes()->whereKey($own->id)->where('submission_id', $submission->id)->lockForUpdate()->firstOrFail();
            if ($row->removed_at !== null || $row->status === FootageExtra::ABORTED) {
                throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            }
            $this->assertOpen($brief);
            $row->forceFill(['note' => $clean])->save();

            return ['extra' => $row->ulid, 'note' => $row->note];
        });
    }

    /**
     * The agency's short link to one ready extra: made only after the creator submitted, returned in a POST body, forced to download, never
     * stored, logged or put in an audit row. The name is made from numbers.
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function downloadForAgency(Wave $wave, User $actor, HandoffBrief $brief, string $extraUlid): array
    {
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        $row = FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extraUlid)->where('submission_id', $submission->id)->where('status', FootageExtra::READY)->whereNull('removed_at')->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        if (! $submission->isSubmitted()) {
            throw new FootageRefused(FootageRefused::NOT_SUBMITTED, 'The creator has not submitted the footage yet.', 409);
        }
        $number = (int) DB::table('wave_scripts')->where('id', $row->script_id)->value('number');
        $name = sprintf('footage-script%d-extra%d.%s', $number, $row->id, (string) $row->container);
        try {
            $url = $this->storage->presignGet($row->object_key, FootageLimits::DOWNLOAD_URL_MINUTES, 'attachment; filename="'.$name.'"', self::mimeOfContainer((string) $row->container));
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::LINK_FAILED, 'The link could not be made right now. Try again in a moment.', 502);
        }
        Audit::log(
            action: AuditAction::FootageExtraDownloaded,
            actor: $actor,
            subject: $row,
            metadata: ['footage_submission_id' => $submission->id, 'script_id' => $row->script_id, 'footage_extra_id' => $row->id, 'extra_kind' => $row->kind],
            agencyId: $brief->agency_id,
        );

        return ['url' => $url, 'expires_in' => FootageLimits::DOWNLOAD_URL_MINUTES * 60];
    }

    /**
     * PL-6X.1: a short link to SHOW one ready extra inside the review (an image, a sound, a video). Same rules as the download link except
     * it is inline, so the browser can show it: made only after the creator submitted, returned in a POST body, never stored or logged.
     * Not audited (viewing is not taking a copy, as with a clip's play link).
     *
     * @return array{url: string, expires_in: int}
     *
     * @throws FootageRefused
     */
    public function playForAgency(HandoffBrief $brief, string $extraUlid): array
    {
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        $row = FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extraUlid)->where('submission_id', $submission->id)->where('status', FootageExtra::READY)->whereNull('removed_at')->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        if (! $submission->isSubmitted()) {
            throw new FootageRefused(FootageRefused::NOT_SUBMITTED, 'The creator has not submitted the footage yet.', 409);
        }
        try {
            $url = $this->storage->presignGet($row->object_key, FootageLimits::PLAY_URL_MINUTES, null, self::mimeOfContainer((string) $row->container));
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::LINK_FAILED, 'The link could not be made right now. Try again in a moment.', 502);
        }

        return ['url' => $url, 'expires_in' => FootageLimits::PLAY_URL_MINUTES * 60];
    }

    // ---------------------------------------------------------------------------------------------------------------------------------------

    /** Steps B and C of an extra that is `completing`. */
    private function finish(FootageExtra $row, User $actor, HandoffBrief $found): FootageExtra
    {
        $key = $row->object_key;
        try {
            $parts = $row->s3_upload_id === null ? null : $this->storage->listParts($key, $row->s3_upload_id);
            if ($parts !== null) {
                $etags = [];
                for ($n = 1; $n <= FootageLimits::partCount($row->declared_bytes); $n++) {
                    if (! isset($parts[$n]) || $parts[$n]['size'] !== FootageLimits::partLength($row->declared_bytes, $n)) {
                        FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->update(['status' => FootageExtra::UPLOADING]);
                        throw new FootageRefused(FootageRefused::PARTS_MISSING, 'Some of the file has not arrived yet.', 409);
                    }
                    $etags[$n] = $parts[$n]['etag'];
                }
                $this->storage->complete($key, (string) $row->s3_upload_id, $etags);
            }
            $size = $this->storage->size($key);
            if ($size === null) {
                $this->close($row);
                throw new FootageRefused(FootageRefused::UPLOAD_EXPIRED, 'That upload expired. Start it again.', 410);
            }
            if ($size !== $row->declared_bytes || $size > FootageLimits::MAX_BYTES) {
                $this->close($row, purge: true);
                throw new FootageRefused(FootageRefused::SIZE_MISMATCH, 'The file that arrived is not the size that was announced.', 422);
            }
            $read = fn (int $start, int $length): string => $this->storage->readRange($key, $start, $length);
            [, $want] = self::declared($size, strtolower((string) $row->declared_mime), $row->original_filename);
            $container = $want === 'video' ? FootageSniffer::container($size, $read) : (ByteSniffer::is($want, $size, $read) ? $want : null);
            if ($container === null) {
                $this->close($row, purge: true);
                throw new FootageRefused(FootageRefused::TYPE_NOT_ALLOWED, "That file isn't the kind of file its name says.", 422);
            }
        } catch (FootageStorageFailed) {
            throw new FootageRefused(FootageRefused::STORAGE_UNAVAILABLE, 'The file could not be finished right now. Try again in a minute.', 502);
        }

        return DB::transaction(function () use ($row, $size, $container, $actor, $found): FootageExtra {
            $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $submission = FootageSubmissions::lockedFor($brief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
            $fresh = FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === FootageExtra::READY) {
                return $fresh;
            }
            $fresh->forceFill(['status' => FootageExtra::READY, 'container' => $container, 'actual_bytes' => $size, 'completed_at' => Carbon::now(), 'last_activity_at' => Carbon::now(), 's3_upload_id' => null])->save();
            Audit::log(
                action: AuditAction::FootageExtraAdded,
                actor: $actor,
                subject: $fresh,
                metadata: ['footage_submission_id' => $submission->id, 'script_id' => $fresh->script_id, 'footage_extra_id' => $fresh->id, 'extra_kind' => $fresh->kind, 'extra_bytes' => $size],
                agencyId: $brief->agency_id,
            );

            return $fresh;
        });
    }

    /** Close a failed upload; with `purge` the object goes too (best effort: the sweeper retries). */
    private function close(FootageExtra $row, bool $purge = false): void
    {
        FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->update(['status' => FootageExtra::ABORTED, 's3_upload_id' => null]);
        if ($purge) {
            try {
                $this->storage->delete($row->object_key);
                FootageExtra::query()->withoutGlobalScopes()->whereKey($row->id)->update(['object_deleted_at' => Carbon::now()]);
            } catch (FootageStorageFailed) {
                // the sweeper deletes it
            }
        }
    }

    private static function editingStarted(HandoffBrief $brief): bool
    {
        $wave = Wave::query()->withoutGlobalScopes()->find($brief->wave_id);
        $slot = WaveCreator::query()->withoutGlobalScopes()->whereKey($brief->wave_creator_id)->first();
        $stage = $wave === null || $slot === null ? null : WaveCreatorBoardRules::stageOf($wave, $slot);

        return in_array($stage, self::EDITING_STAGES, true);
    }

    /** @throws FootageRefused */
    private function assertOpen(HandoffBrief $brief): void
    {
        if (self::editingStarted($brief)) {
            throw new FootageRefused(FootageRefused::EDITING_STARTED, 'Editing has started on this footage. Extra files can no longer be added or changed.', 409);
        }
    }

    /** @throws FootageRefused */
    private function scriptIn(FootageSubmission $submission, string $scriptUlid): WaveScript
    {
        $script = WaveScript::query()->withoutGlobalScopes()->where('ulid', $scriptUlid)->first();
        $ok = $script !== null && DB::table('footage_slots')->where('submission_id', $submission->id)->where('script_id', $script->id)->whereNull('retired_at')->exists();

        return $ok ? $script : throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
    }

    /** The own extra, found through HER brief and her submission. @throws FootageRefused */
    private function own(Creator $creator, string $assignmentUlid, string $extraUlid): FootageExtra
    {
        $found = FootageContext::briefOf($creator, $assignmentUlid);
        $submission = FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $found->id)->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);

        return FootageExtra::query()->withoutGlobalScopes()->where('ulid', $extraUlid)->where('submission_id', $submission->id)->first()
            ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
    }

    /**
     * What a file DECLARES: [kind, container the bytes must give]. The bytes decide at the end.
     *
     * @return array{0: string, 1: string}
     *
     * @throws FootageRefused
     */
    private static function declared(int $size, string $mime, ?string $name): array
    {
        if ($size < 1) {
            throw new FootageRefused(FootageRefused::EMPTY, 'That file is empty.', 422);
        }
        if ($size > FootageLimits::MAX_BYTES) {
            throw new FootageRefused(FootageRefused::TOO_LARGE, 'That file is over 2 GB.', 422);
        }
        $ext = $name === null ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $hit = self::BY_MIME[$mime] ?? (in_array($mime, FootageLimits::BLANK_MIME, true) ? (self::BY_EXTENSION[$ext] ?? null) : null);
        if ($hit === null) {
            throw new FootageRefused(FootageRefused::TYPE_NOT_ALLOWED, 'That kind of file is not accepted. Use JPG, PNG, HEIC, M4A, MP3, WAV, MP4 or MOV.', 422);
        }

        return $hit;
    }

    private static function cleanNote(?string $note): ?string
    {
        $note = $note === null ? null : trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $note));
        if ($note === null || $note === '') {
            return null;
        }
        if (mb_strlen($note) > FootageLimits::EXTRA_NOTE_MAX) {
            throw new FootageRefused(FootageRefused::TEXT_TOO_LONG, 'That note is too long ('.FootageLimits::EXTRA_NOTE_MAX.' characters at most).', 422);
        }

        return $note;
    }

    private static function contentType(string $mime, ?string $name): string
    {
        if (isset(self::BY_MIME[$mime])) {
            return $mime;
        }
        $ext = $name === null ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'heic', 'heif' => 'image/heic', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav', 'mov' => 'video/quicktime', default => 'video/mp4',
        };
    }

    private static function mimeOfContainer(string $container): string
    {
        return match ($container) {
            'jpg' => 'image/jpeg', 'png' => 'image/png', 'heic' => 'image/heic', default => FootageLimits::mimeOf($container),
        };
    }

    /** `agencies/{agency}/brands/{brand}/waves/{wave}/footage/{brief}/extras/{extra}`: ulids only. */
    private static function keyFor(HandoffBrief $brief, string $ulid): string
    {
        $wave = Wave::query()->withoutGlobalScopes()->find($brief->wave_id);
        $agency = DB::table('agencies')->where('id', $brief->agency_id)->value('ulid');
        $brand = $wave === null ? null : DB::table('brands')->where('id', $wave->brand_id)->value('ulid');
        if ($wave === null || $agency === null || $brand === null) {
            throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        }

        return sprintf('agencies/%s/brands/%s/waves/%s/footage/%s/extras/%s', $agency, $brand, $wave->ulid, $brief->ulid, $ulid);
    }

    /** @param list<int> $uploaded @return array<string, mixed> */
    private static function upload(FootageExtra $e, array $uploaded): array
    {
        sort($uploaded);

        return [
            'extra' => $e->ulid, 'status' => $e->status, 'kind' => $e->kind, 'container' => $e->container, 'bytes' => $e->declared_bytes,
            'part_bytes' => $e->part_size, 'part_count' => FootageLimits::partCount($e->declared_bytes), 'uploaded_parts' => $uploaded,
            'note' => $e->note,
        ];
    }
}
