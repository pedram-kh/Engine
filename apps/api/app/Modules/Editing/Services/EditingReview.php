<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.3 (plan §2, 7.3 rows): the agency's decisions on ads, and the editor's resubmit.
 *
 *  - Decisions are per AD, by a reviewer (agency admin, manager or staff; never the editor, who gets the same 404 as anyone outside):
 *    approve, or ask for changes with an optional note. A decision NAMES the version the reviewer saw; a newer version arrived meanwhile is
 *    refused (`editing.version_changed`) before anything else. An ad already decided on that version is refused (`editing.already_decided`):
 *    the ad lock makes two reviewers one after the other (E5).
 *  - Asking for changes needs a comment on that version or a note (`editing.changes_need_comment`, 422). It OPENS the job's round when
 *    none is open (the job goes `changes_requested`, the editor gets the bell and the one mail); otherwise it joins the open round (bell only).
 *  - Approving the last ad waiting makes the job `approved` ({@see EditingRounds::settle()}); an approved ad is locked: no upload, no
 *    comment, no other decision, and it stays approved through later rounds.
 *  - Resubmit (the job's editor): every live ad that was sent back (or that the script added) holds a new version, and no upload is open.
 *    The fixed ads go `in_review`, the round is `resubmitted`, the job is back `in_review`; the agency's bell rings. The "done" ticks are
 *    not needed (ruling: the editor's own checklist).
 *
 * Locks (plan §4): job, then the open round, then the ad (then its versions). The note is never in an audit row, a bell, a mail or a log.
 */
final class EditingReview
{
    public const int NOTE_MAX = 2000;

    /** @throws EditingRefused */
    public function approve(Agency $agency, User $user, string $adUlid, string $versionUlid): EditingJob
    {
        return $this->decide($agency, $user, $adUlid, $versionUlid, EditingAdDecision::APPROVED, null);
    }

    /** @throws EditingRefused */
    public function changes(Agency $agency, User $user, string $adUlid, string $versionUlid, ?string $note): EditingJob
    {
        $text = $note === null ? null : EditingAssignments::plain($note);
        if ($text !== null && mb_strlen($text) > self::NOTE_MAX) {
            throw new EditingRefused(EditingRefused::INVALID, 'A note is at most 2000 characters.', 422, ['field' => 'note']);
        }

        return $this->decide($agency, $user, $adUlid, $versionUlid, EditingAdDecision::CHANGES_REQUESTED, $text);
    }

    /**
     * Resubmit the job (its editor).
     *
     * @throws EditingRefused
     */
    public function resubmit(Agency $agency, User $user, string $jobUlid): EditingJob
    {
        EditingAccess::assertEditor($user);
        $found = (new EditingAssignments)->find($agency, $jobUlid);
        if ($found->editor_user_id !== $user->id) {
            throw EditingRefused::notFound();
        }

        return DB::transaction(function () use ($found, $user): EditingJob {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($job->editor_user_id !== $user->id) {
                throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
            }
            if ($job->state === EditingJob::ON_HOLD || $job->script_removed_at !== null) {
                throw new EditingRefused(EditingRefused::ON_HOLD, 'This job is waiting for footage.', 409);
            }
            if (in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::APPROVED], true)) {
                throw new EditingRefused(EditingRefused::ALREADY_SUBMITTED, 'This job was already sent for review.', 409);
            }
            $round = EditingRounds::lockOpen($job);
            if ($job->state !== EditingJob::CHANGES_REQUESTED || $round === null) {
                throw new EditingRefused(EditingRefused::NO_OPEN_ROUND, 'Nothing was sent back on this job. Send it for review instead.', 409);
            }
            EditingAds::sync($job, $user);
            $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', '!=', EditingAd::RETIRED)->orderBy('position')->orderBy('id')->lockForUpdate()->get();
            $notFixed = $ads->filter(static fn (EditingAd $a): bool => in_array($a->state, [EditingAd::EMPTY, EditingAd::CHANGES_REQUESTED], true) || $a->current_version_id === null)
                ->pluck('position')->values()->all();
            if ($notFixed !== []) {
                throw new EditingRefused(EditingRefused::ADS_NOT_FIXED, 'Upload a new version of every ad that was sent back before you resubmit.', 409, ['not_fixed' => $notFixed]);
            }
            if (EditingAdVersion::query()->withoutGlobalScopes()->where('job_id', $job->id)->whereIn('ad_id', $ads->pluck('id')->all())->whereIn('status', EditingAdVersion::OPEN)->exists()) {
                throw new EditingRefused(EditingRefused::UPLOAD_IN_PROGRESS, 'An upload of this job is still open. Finish it or cancel it first.', 409);
            }
            $sent = 0;
            foreach ($ads as $ad) {
                if ($ad->state === EditingAd::UPLOADED) {
                    $ad->state = EditingAd::IN_REVIEW;
                    $ad->save();
                    $sent++;
                }
            }
            $round->forceFill(['state' => EditingRound::RESUBMITTED, 'resubmitted_by_user_id' => $user->id, 'resubmitted_at' => Carbon::now()])->save();
            $job->state = EditingJob::IN_REVIEW;
            $job->revision++;
            $job->save();
            Audit::log(
                action: AuditAction::EditingJobResubmitted,
                actor: $user,
                subject: $job,
                metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'round_id' => $round->id, 'round' => $round->number, 'ad_count' => $sent],
                agencyId: $job->agency_id,
            );
            EditingRounds::settle($job, $user);
            $id = $job->id;
            $by = $user->id;
            DB::afterCommit(static fn () => app(EditingNotifier::class)->resubmitted($id, $by));

            return $job;
        });
    }

    /** @throws EditingRefused */
    private function decide(Agency $agency, User $user, string $adUlid, string $versionUlid, string $decision, ?string $note): EditingJob
    {
        EditingAccess::assertTeam($user);
        $found = EditingAd::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $adUlid)->first() ?? throw EditingRefused::notFound();

        return DB::transaction(function () use ($found, $user, $versionUlid, $decision, $note): EditingJob {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->lockForUpdate()->firstOrFail();
            if (! in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true)) {
                throw new EditingRefused(EditingRefused::ROUND_CLOSED, $job->state === EditingJob::APPROVED ? 'Every ad of this job is approved.' : 'This job is not in review.', 409);
            }
            $round = EditingRounds::lockOpen($job);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($ad->state === EditingAd::RETIRED) {
                throw new EditingRefused(EditingRefused::AD_RETIRED, 'This hook is no longer in the script.', 409);
            }
            $current = $ad->current_version_id === null ? null : EditingAdVersion::query()->withoutGlobalScopes()->whereKey($ad->current_version_id)->first(['id', 'ulid', 'number']);
            if ($current === null || $current->ulid !== $versionUlid) {
                throw new EditingRefused(EditingRefused::VERSION_CHANGED, 'A newer version of this ad arrived while you were watching. Watch it before you decide.', 409, ['current_version' => $current?->ulid]);
            }
            if (in_array($ad->state, [EditingAd::APPROVED, EditingAd::CHANGES_REQUESTED], true)) {
                throw new EditingRefused(EditingRefused::ALREADY_DECIDED, 'This ad was already decided on this version.', 409, ['state' => $ad->state]);
            }
            if ($ad->state !== EditingAd::IN_REVIEW) {
                throw new EditingRefused(EditingRefused::NOT_IN_REVIEW, 'This ad is waiting for the editor to resubmit it.', 409);
            }
            if ($decision === EditingAdDecision::CHANGES_REQUESTED && $note === null
                && ! EditingCommentScope::internal(Viewer::forUser($user, $found->agency_id))->where('ad_version_id', $current->id)->whereNull('parent_id')->whereNull('deleted_at')->exists()) {   // a reply is not a comment here (C1); a client comment is not either (PL-8)
                throw new EditingRefused(EditingRefused::CHANGES_NEED_COMMENT, 'Add a comment on this version or a note to say what to change.', 422);
            }

            $opened = false;
            if ($decision === EditingAdDecision::CHANGES_REQUESTED && $round === null) {
                $round = EditingRounds::open($job, EditingRound::REASON_CHANGES, $user);
                $opened = true;
            }
            $roundId = ($round ?? EditingRounds::latest($job))?->id;
            $row = EditingAdDecision::query()->create([
                'agency_id' => $job->agency_id, 'job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => $current->id, 'round_id' => $roundId,
                'decision' => $decision, 'note' => $note, 'decided_by_kind' => EditingAdDecision::BY_AGENCY, 'decided_by_user_id' => $user->id,
            ]);
            $ad->state = $decision === EditingAdDecision::APPROVED ? EditingAd::APPROVED : EditingAd::CHANGES_REQUESTED;
            $ad->save();
            if (! $opened) {
                EditingRounds::settle($job, $user);
            }
            if ($decision === EditingAdDecision::APPROVED) {
                Audit::log(
                    action: AuditAction::EditingAdApproved,
                    actor: $user,
                    subject: $ad,
                    metadata: ['job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => $current->id, 'version_number' => $current->number, 'decision_id' => $row->id, 'round' => $job->round, 'job_state' => $job->state],
                    agencyId: $job->agency_id,
                );
            } else {
                Audit::log(
                    action: AuditAction::EditingAdChangesRequested,
                    actor: $user,
                    subject: $ad,
                    metadata: ['job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => $current->id, 'version_number' => $current->number, 'decision_id' => $row->id, 'round' => $job->round, 'job_state' => $job->state, 'has_note' => $note !== null, 'note_length' => $note === null ? 0 : mb_strlen($note)],
                    agencyId: $job->agency_id,
                );
                $id = $job->id;
                $by = $user->id;
                DB::afterCommit(static fn () => app(EditingNotifier::class)->changesRequested($id, $by, $opened));
            }

            return $job;
        });
    }
}
