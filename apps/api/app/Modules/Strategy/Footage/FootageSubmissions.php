<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Footage;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\FootageSlot;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-6.3: the footage submission of a brief and what can be said about it from its slots. Pure reads of the slots plus the one place a
 * submission is created. Locks: the CALLER holds the brief row; this takes the submission row, then the slots by id (the lock order
 * of the plan: ... brief, submission, slots, clips).
 */
final class FootageSubmissions
{
    /**
     * The submission of a brief (locked), made with its slots when it does not exist yet. The brief row must be locked by the caller,
     * which is what makes the creation single-handed.
     */
    public static function ensureLocked(HandoffBrief $lockedBrief): FootageSubmission
    {
        $found = self::lockedFor($lockedBrief);
        if ($found !== null) {
            return $found;
        }

        try {
            $submission = DB::transaction(static fn (): FootageSubmission => FootageSubmission::query()->withoutGlobalScopes()->create([
                'agency_id' => $lockedBrief->agency_id, 'wave_id' => $lockedBrief->wave_id, 'brief_id' => $lockedBrief->id,
                'assignment_id' => $lockedBrief->assignment_id, 'creator_id' => $lockedBrief->creator_id, 'state' => FootageSubmission::NOT_STARTED,
            ]));
        } catch (UniqueConstraintViolationException) {
            return self::lockedFor($lockedBrief) ?? throw new FootageRefused(FootageRefused::NOT_FOUND, 'No footage found.', 404);
        }
        FootageSlots::reconcile($lockedBrief, $submission);

        return $submission;
    }

    public static function lockedFor(HandoffBrief $brief): ?FootageSubmission
    {
        return FootageSubmission::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->lockForUpdate()->first();
    }

    /** @return Collection<int, FootageSlot> the visible (not retired) slots, in the order of the brief */
    public static function visibleSlots(FootageSubmission $submission, bool $lock = false): Collection
    {
        $q = FootageSlot::query()->withoutGlobalScopes()->where('submission_id', $submission->id)->whereNull('retired_at')->orderBy('script_id')->orderBy('id');
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->get();
    }

    /**
     * THE one place that counts. A hook, a line or a B-roll shot is one BLOCK of up to two files (a video and a voice file; B-roll only a
     * video), and every "n of m" in the product counts blocks: `total` blocks, `uploaded` blocks with at least one file, `approved` blocks
     * whose every file is approved, `refilm_asked` blocks with a file the agency asked to re-film, `to_review` the rest of those with a file.
     * `required_missing` is a hook or line with no file at all. `files` and `files_approved` count the files themselves.
     *
     * @param  Collection<int, FootageSlot>  $slots  the visible rows (one per file)
     * @return array{total: int, uploaded: int, approved: int, refilm_asked: int, required_missing: int, broll_missing: int, to_review: int, files: int, files_approved: int}
     */
    public static function progress(Collection $slots): array
    {
        $blocks = FootageSlots::blocks($slots);
        $c = ['required_missing' => 0, 'broll_missing' => 0, 'refilm_asked' => 0, 'approved' => 0, 'to_review' => 0];
        $uploaded = 0;
        $files = 0;
        $filesApproved = 0;
        foreach ($blocks as $b) {
            $states = self::fileStates($b['rows']);
            $files += count($states);
            $filesApproved += count(array_filter($states, static fn (string $st): bool => $st === FootageSlot::APPROVED));
            $c[self::blockCounter($b['video']->isRequired(), $states)]++;
            if ($states !== []) {
                $uploaded++;
            }
        }

        return [
            'total' => count($blocks), 'uploaded' => $uploaded, 'approved' => $c['approved'], 'refilm_asked' => $c['refilm_asked'], 'required_missing' => $c['required_missing'],
            'broll_missing' => $c['broll_missing'], 'to_review' => $c['to_review'], 'files' => $files, 'files_approved' => $filesApproved,
        ];
    }

    /**
     * The state of one block, derived from its files: `empty`, `uploaded` (to review), `approved` (every file approved) or `refilm_asked`.
     *
     * @param  array<int, FootageSlot>  $rows
     */
    public static function blockState(array $rows): string
    {
        $states = self::fileStates($rows);
        if ($states === []) {
            return FootageSlot::EMPTY;
        }
        if (in_array(FootageSlot::REFILM_ASKED, $states, true)) {
            return FootageSlot::REFILM_ASKED;
        }
        if (count(array_filter($states, static fn (string $st): bool => $st !== FootageSlot::APPROVED)) === 0) {
            return FootageSlot::APPROVED;
        }

        return FootageSlot::UPLOADED;
    }

    /**
     * "When every clip is approved": every visible slot with a clip is approved, and no hook or line is missing its clip.
     *
     * @param  Collection<int, FootageSlot>  $slots
     */
    public static function allApproved(Collection $slots): bool
    {
        $p = self::progress($slots);

        return $p['uploaded'] > 0 && $p['approved'] === $p['uploaded'] && $p['required_missing'] === 0;
    }

    /** Is a clip being sent for any visible slot right now? (a `uploading` or `completing` clip) */
    public static function hasOpenUpload(FootageSubmission $submission): bool
    {
        return DB::table('footage_clips')->join('footage_slots', 'footage_slots.id', '=', 'footage_clips.slot_id')
            ->where('footage_slots.submission_id', $submission->id)->whereNull('footage_slots.retired_at')
            ->whereIn('footage_clips.status', ['uploading', 'completing'])->exists();
    }

    /**
     * "When every clip is approved the creator's footage is approved": moves a `submitted` submission to `approved` when every clip is.
     * The caller holds the locks and passes the visible slots as they are now. Returns whether the state changed (the creator is then told).
     *
     * @param  Collection<int, FootageSlot>  $slots
     */
    public static function settle(FootageSubmission $submission, Collection $slots, HandoffBrief $brief, ?User $actor): bool
    {
        if ($submission->state !== FootageSubmission::SUBMITTED || ! self::allApproved($slots)) {
            return false;
        }
        $submission->state = FootageSubmission::APPROVED;
        $submission->approved_at = Carbon::now();
        $submission->save();

        Audit::log(
            action: AuditAction::HandoffFootageApproved,
            actor: $actor,
            subject: $submission,
            metadata: ['wave_id' => $brief->wave_id, 'assignment_id' => $brief->assignment_id, 'footage_submission_id' => $submission->id, 'clip_count' => $slots->whereNotNull('current_clip_id')->count(), 'refilm_round' => $submission->refilm_round],
            agencyId: $brief->agency_id,
        );
        // PL-7.1: the jobs of this brief are made (or woken) here, in the same transaction and locks. No query with `editing_enabled` off.
        EditingJobs::follow($brief, $submission, EditingJobs::CAUSE_APPROVED, $actor);

        return true;
    }

    /**
     * @param  array<int, FootageSlot>  $rows
     * @return list<string> the state of every row that holds a file
     */
    private static function fileStates(array $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            if ($r->state !== FootageSlot::EMPTY) {
                $out[] = $r->state;
            }
        }

        return $out;
    }

    /** @param  list<string>  $states */
    private static function blockCounter(bool $required, array $states): string
    {
        if ($states === []) {
            return $required ? 'required_missing' : 'broll_missing';
        }
        if (in_array(FootageSlot::REFILM_ASKED, $states, true)) {
            return 'refilm_asked';
        }
        if (count(array_filter($states, static fn (string $st): bool => $st !== FootageSlot::APPROVED)) === 0) {
            return 'approved';
        }

        return 'to_review';
    }
}
