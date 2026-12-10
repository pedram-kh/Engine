<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.3 (plan §1.5, §1.6): revision rounds, and THE one place a job's review state is worked out from its ads.
 *
 * A job past editing is in one of three states, read from its live (not retired) ads and its open round:
 *   - `changes_requested`: a round is OPEN (the editor is fixing). A round opens when a reviewer asks for changes on any ad
 *     ({@see EditingReview::changes()}), or when a script change gives the job an ad with no version (a new hook) while no round is open
 *     (reason `script_changed`: tech-debt 150). It closes only by the editor's resubmit.
 *   - `approved`: no round open and every live ad approved ("ready for the client"; PL-8 starts here).
 *   - `in_review`: everything else (at least one ad waits for a decision).
 * One round per job at a time (the job lock, and a partial unique index behind it). `editing_jobs.round` is the latest round's number.
 *
 * Every function here runs with the JOB row locked by the caller (lock order: wave, card, job, round, ad, version, comment).
 */
final class EditingRounds
{
    /** The job's open round, locked; null when none is open. */
    public static function lockOpen(EditingJob $lockedJob): ?EditingRound
    {
        return EditingRound::query()->withoutGlobalScopes()->where('job_id', $lockedJob->id)->where('state', EditingRound::OPEN)->lockForUpdate()->first();
    }

    /** The job's latest round (open or resubmitted), null before the first one. */
    public static function latest(EditingJob $job): ?EditingRound
    {
        return $job->round < 1 ? null : EditingRound::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('number', $job->round)->first();
    }

    /**
     * Opens the job's next round. The job goes `changes_requested` (saved by this call, with its revision grown). Audited with ids and
     * words only. PL-8 Part 2: a `client_feedback` round carries the brand's submission it answers (the CHECK pairs the two).
     */
    public static function open(EditingJob $lockedJob, string $reason, ?User $by, ?int $clientSubmissionId = null): EditingRound
    {
        self::assertLocked();
        $number = $lockedJob->round + 1;
        $round = EditingRound::query()->create([
            'agency_id' => $lockedJob->agency_id, 'job_id' => $lockedJob->id, 'number' => $number, 'state' => EditingRound::OPEN, 'reason' => $reason,
            'opened_by_kind' => EditingRound::BY_AGENCY, 'opened_by_user_id' => $by?->id, 'opened_at' => Carbon::now(),
            'client_submission_id' => $clientSubmissionId,
        ]);
        $lockedJob->round = $number;
        $lockedJob->state = EditingJob::CHANGES_REQUESTED;
        $lockedJob->revision++;
        $lockedJob->save();
        Audit::log(
            action: AuditAction::EditingRoundOpened,
            actor: $by,
            subject: $lockedJob,
            metadata: ['job_id' => $lockedJob->id, 'round_id' => $round->id, 'round' => $number, 'round_reason' => $reason],
            agencyId: $lockedJob->agency_id,
        );

        return $round;
    }

    /**
     * Work the job's state out again from its ads (a job past editing only; any other job is left alone). Opens a `script_changed` round
     * when an ad has no version and no round is open. When the job becomes `approved`, the editor and the agency's admins and managers get
     * the bell (after commit). Returns whether the job's state changed.
     */
    public static function settle(EditingJob $lockedJob, ?User $actor): bool
    {
        self::assertLocked();
        if (! in_array($lockedJob->state, EditingJobs::CUT_STATES, true)) {
            return false;
        }
        $before = $lockedJob->state;
        $states = EditingAd::query()->withoutGlobalScopes()->where('job_id', $lockedJob->id)->where('state', '!=', EditingAd::RETIRED)->pluck('state')->all();
        $open = EditingRound::query()->withoutGlobalScopes()->where('job_id', $lockedJob->id)->where('state', EditingRound::OPEN)->exists();
        if (! $open && in_array(EditingAd::EMPTY, $states, true)) {
            self::open($lockedJob, EditingRound::REASON_SCRIPT, $actor);

            return $before !== EditingJob::CHANGES_REQUESTED;
        }
        if (! $open && in_array(EditingAd::UPLOADED, $states, true)) {
            // With no round open nobody is fixing: an ad holding a version is waiting for the agency (a guard; the sync already says so).
            EditingAd::query()->withoutGlobalScopes()->where('job_id', $lockedJob->id)->where('state', EditingAd::UPLOADED)->update(['state' => EditingAd::IN_REVIEW]);
            $states = array_map(static fn (string $s): string => $s === EditingAd::UPLOADED ? EditingAd::IN_REVIEW : $s, $states);
        }
        $after = match (true) {
            $open => EditingJob::CHANGES_REQUESTED,
            $states !== [] && array_unique($states) === [EditingAd::APPROVED] => EditingJob::APPROVED,
            default => EditingJob::IN_REVIEW,
        };
        if ($after === $before) {
            return false;
        }
        $lockedJob->state = $after;
        $lockedJob->revision++;
        $lockedJob->save();
        if ($after === EditingJob::APPROVED) {
            Audit::log(
                action: AuditAction::EditingJobApproved,
                actor: $actor,
                subject: $lockedJob,
                metadata: ['job_id' => $lockedJob->id, 'wave_id' => $lockedJob->wave_id, 'round' => $lockedJob->round, 'ad_count' => count($states)],
                agencyId: $lockedJob->agency_id,
            );
            $id = $lockedJob->id;
            $by = $actor?->id;
            DB::afterCommit(static fn () => app(EditingNotifier::class)->jobApproved($id, $by));
        }

        return true;
    }

    private static function assertLocked(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Rounds change with the job locked.');
        }
    }
}
