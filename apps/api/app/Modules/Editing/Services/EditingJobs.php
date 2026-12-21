<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Features\EditingEnabled;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\WaveEditingSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Footage\FootageRefused;
use App\Modules\Strategy\Handoff\ApprovedScriptSet;
use App\Modules\Strategy\Models\FootageSubmission;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.1 (plan §1.3, §1.4): the jobs of a brief follow its footage and its scripts. Called by the footage code INSIDE its transaction,
 * with the brief and the submission rows locked by the caller (the footage lock order: brief, submission, slots); this then locks the
 * brief's jobs (the job comes after them; a claim locks wave, then job, and never a brief, so the two orders cannot cross).
 *
 *  - Footage approved: a job for every script of the brief's current version that has none (`ready`, in the pool, due from the wave's
 *    spec); a job waiting (`on_hold`) wakes to `ready`. The unique key `(brief, script)` is the backstop of a double settle (E8).
 *  - Footage re-opened (re-film asked, or Send update put it back to review): a job with no editor goes `on_hold`. A re-film is REFUSED
 *    when an editor is on any job of the brief (`footage.editing_started`): read under the job locks, so a claim that committed first
 *    wins and the re-film is refused, never both.
 *  - Send update: the job follows the brief's version (`script_version_id`); a job with an editor keeps it and is marked
 *    `script_changed_at`; a script that left the brief puts its job `on_hold` for good (`script_removed_at`).
 *
 * With `editing_enabled` off nothing here runs a query (the first line), so the footage code behaves exactly as before.
 */
final class EditingJobs
{
    public const string CAUSE_APPROVED = 'approved';

    public const string CAUSE_UPDATE = 'update';

    public const string CAUSE_REFILM = 'refilm';

    /**
     * The states a job reaches once a cut of it is uploaded (PL-7.2's ad versions). None is reached in PL-7.1; the rules below already
     * read them, so PL-7.2 keeps "unless a final ad has been uploaded" without a change here.
     *
     * @var list<string>
     */
    public const array CUT_STATES = [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED, EditingJob::APPROVED];

    /**
     * @param  self::CAUSE_*  $cause
     *
     * @throws FootageRefused on a re-film once an editor is on a job of the brief
     */
    public static function follow(HandoffBrief $brief, FootageSubmission $submission, string $cause, ?User $actor): void
    {
        if (! EditingEnabled::active()) {
            return;
        }
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Editing jobs follow the footage inside the footage transaction.');
        }

        $jobs = EditingJob::query()->withoutGlobalScopes()->where('brief_id', $brief->id)->orderBy('id')->lockForUpdate()->get()->keyBy('script_id');
        if ($cause === self::CAUSE_REFILM) {
            foreach ($jobs as $job) {
                // Walk fix A7: an editor on the job, or a cut already uploaded (a job past editing, PL-7.2), refuses the re-film.
                if (self::inWork($job) && $job->script_removed_at === null) {
                    throw new FootageRefused(FootageRefused::EDITING_STARTED, 'Editing has started on this footage. A re-film can no longer be asked here.', 409);
                }
            }
        }
        $approved = $submission->state === FootageSubmission::APPROVED;
        if ($jobs->isEmpty() && ! $approved) {
            return;
        }

        $current = ApprovedScriptSet::sentIds($brief);
        $now = Carbon::now();
        $changedUnderEditor = [];
        foreach ($jobs as $scriptId => $job) {
            $before = [$job->state, $job->script_version_id, $job->script_removed_at?->toIso8601String(), $job->script_changed_at?->toIso8601String()];
            if (! isset($current[(int) $scriptId])) {
                if ($job->script_removed_at === null) {
                    $job->state = EditingJob::ON_HOLD;
                    $job->script_removed_at = $now;
                }
            } elseif ($job->script_removed_at === null) {
                $version = $current[(int) $scriptId];
                if ($job->editor_user_id !== null) {
                    if ($job->script_version_id !== $version) {
                        $job->script_version_id = $version;
                        $job->script_changed_at = $now;
                        $changedUnderEditor[] = $job->id;
                    }
                } elseif (in_array($job->state, [EditingJob::READY, EditingJob::ON_HOLD], true)) {
                    $job->script_version_id = $version;
                    $job->state = $approved ? EditingJob::READY : EditingJob::ON_HOLD;
                }
            }
            $after = [$job->state, $job->script_version_id, $job->script_removed_at?->toIso8601String(), $job->script_changed_at?->toIso8601String()];
            if ($after !== $before) {
                $job->revision++;
                $job->save();
                Audit::log(
                    action: AuditAction::EditingJobChanged,
                    actor: $actor,
                    subject: $job,
                    metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'state' => $job->state, 'cause' => $cause, 'script_changed' => $job->script_changed_at !== null, 'script_removed' => $job->script_removed_at !== null],
                    agencyId: $job->agency_id,
                );
                // PL-7.3 (tech-debt 150): a job past editing follows its new version AT ONCE, under this lock, and its review state is
                // worked out again: a new hook's empty ad opens a round for the editor; a changed approved ad waits for the agency again.
                if ($before[1] !== $job->script_version_id && in_array($job->state, self::CUT_STATES, true)) {
                    EditingAds::sync($job, $actor);
                }
            }
        }

        if ($changedUnderEditor !== []) {
            DB::afterCommit(static function () use ($changedUnderEditor): void {
                foreach ($changedUnderEditor as $id) {
                    app(EditingNotifier::class)->scriptChanged($id);
                }
            });
        }
        if (! $approved) {
            return;
        }
        foreach ($current as $scriptId => $versionId) {
            if ($jobs->has($scriptId)) {
                continue;
            }
            try {
                $job = DB::transaction(static fn (): EditingJob => EditingJob::query()->create([
                    'agency_id' => $brief->agency_id, 'wave_id' => $brief->wave_id, 'brief_id' => $brief->id, 'script_id' => $scriptId,
                    'script_version_id' => $versionId, 'creator_id' => $brief->creator_id, 'state' => EditingJob::READY,
                    // Staging walk, part 4: held. No bell and no place in the pool before the agency releases it.
                    'held_at' => $now, 'due_on' => self::dueOn($brief->wave_id), 'revision' => 0,
                ]));
            } catch (UniqueConstraintViolationException) {
                continue;   // E8: already made (the unique key); never a 500
            }
            Audit::log(
                action: AuditAction::EditingJobCreated,
                actor: $actor,
                subject: $job,
                metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'brief_id' => $brief->id, 'script_id' => $scriptId, 'script_version_id' => $versionId],
                agencyId: $brief->agency_id,
            );
        }
    }

    /** A job someone works on: an editor is on it, or a cut of it is uploaded (whoever, if anyone, is on it now). */
    public static function inWork(EditingJob $job): bool
    {
        return $job->editor_user_id !== null || self::cutExists($job);
    }

    /**
     * PL-7.2: a final ad of this job is uploaded (a version of any of its ads, by anyone), or the job is past editing. From then on its
     * editor cannot give it back to the pool and its creator cannot be asked to re-film (the rule PL-7.1 left open in walk fix A7). Read
     * under the job lock by the callers that decide on it; the finishing step of an upload takes the same lock.
     */
    public static function cutExists(EditingJob $job): bool
    {
        return in_array($job->state, self::CUT_STATES, true) || EditingAds::hasCut($job->id);
    }

    /**
     * PL-7.1 walk fix A7 (Pedram's ruling 2, tech-debt 140): a job just went back to the pool (given back, or its editor removed). When
     * none of the creator's jobs in this wave is in work any more ({@see inWork()}: no editor, no cut uploaded), the creator's board card
     * goes back from In edits to the column it came from, and with it "Ask to re-film" is possible again (the footage check reads the
     * card's stage; the re-film check above reads the jobs). One job still in work keeps the card where it is.
     *
     * Called with the WAVE LOCK held, after the job was saved. Every write that puts an editor on a job (claim, assign) takes the same
     * wave lock first, so what is read here cannot change before the commit. Returns whether the card moved.
     */
    public static function cardBackIfIdle(EditingJob $job, Wave $lockedWave, ?User $actor): bool
    {
        $siblings = EditingJob::query()->withoutGlobalScopes()
            ->where('wave_id', $job->wave_id)->where('creator_id', $job->creator_id)
            ->get(['id', 'editor_user_id', 'state']);
        foreach ($siblings as $sibling) {
            if (self::inWork($sibling)) {
                return false;
            }
        }
        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($job->brief_id)->first();
        $slot = $brief === null ? null : WaveCreator::query()->withoutGlobalScopes()->whereKey($brief->wave_creator_id)->first();

        return $slot !== null && WaveCreatorBoardRules::backFromEdits($lockedWave, $slot, $actor);
    }

    /**
     * Staging walk, part 4 (Pedram's ruling 2026-12-21): made, and not yet given out by the agency. No editor sees it, on any route. A
     * re-film while it is held leaves it held; once released or assigned it is never held again, whatever happens to it later (Q13).
     */
    public static function isHeld(EditingJob $job): bool
    {
        return $job->held_at !== null && $job->released_at === null;
    }

    /** @param  Builder<EditingJob>  $q */
    public static function whereNotHeld(Builder $q): void
    {
        $q->where(static function (Builder $w): void {
            $w->whereNull('held_at')->orWhereNotNull('released_at');
        });
    }

    /** Held, with its footage and its script there: what "Release to the pool" takes. */
    public static function canRelease(EditingJob $job): bool
    {
        return self::isHeld($job) && $job->state !== EditingJob::ON_HOLD && $job->script_removed_at === null;
    }

    /**
     * In the pool: released, no editor, not waiting for footage, script still in the brief. `editing` with no editor is a job whose editor's account
     * was deleted (the foreign key sets NULL): it goes back to the pool too.
     */
    public static function inPool(EditingJob $job): bool
    {
        return $job->editor_user_id === null && in_array($job->state, [EditingJob::READY, EditingJob::EDITING], true) && $job->script_removed_at === null && ! self::isHeld($job);
    }

    /** @param  Builder<EditingJob>  $q */
    public static function wherePool(Builder $q): void
    {
        $q->whereNull('editor_user_id')->whereIn('state', [EditingJob::READY, EditingJob::EDITING])->whereNull('script_removed_at');
        self::whereNotHeld($q);
    }

    /** "Edits due": the wave's go-live date less the spec's days (10 when the wave has no spec). NULL when the wave has no go-live date. */
    public static function dueOn(int $waveId): ?string
    {
        $wave = Wave::query()->withoutGlobalScopes()->whereKey($waveId)->first(['id', 'go_live_on']);
        if ($wave === null || $wave->go_live_on === null) {
            return null;
        }
        $days = WaveEditingSettings::query()->withoutGlobalScopes()->where('wave_id', $waveId)->value('edits_due_days_before_go_live');

        return Carbon::parse($wave->go_live_on)->subDays((int) ($days ?? WaveEditingSettings::DEFAULT_DUE_DAYS))->toDateString();
    }
}
