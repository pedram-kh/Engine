<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Strategy\Services\WaveCreatorBoardRules;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.1 (plan §2, §4): who edits a job. Staging walk, part 4: a new job is held; {@see self::release()} (admin, manager) puts it in the pool. Claim from the pool (an editor), assign and reassign (admin, manager), give back (the agency, or
 * the editor before their first upload), the due date (admin, manager) and the strategist's notes (admin, manager, staff).
 *
 * LOCKS, in the plan's order: (claim and assign: the editor's live membership FOR SHARE, PL-7.1 Part R), wave, then job (the card moves under the wave lock; `moveByRule` asserts the transaction). The footage code
 * locks brief, submission, slots, then jobs and never the wave after a job, so the orders cannot cross. Every write that changes who
 * edits or what the job says carries the `revision` the person saw: an older one is `editing.stale` (E2: an assign that read the job
 * before a claim committed is refused; a claim needs none: the pool check under the lock decides).
 */
final class EditingAssignments
{
    /** @throws EditingRefused */
    public function claim(Agency $agency, User $editor, string $jobUlid): EditingJob
    {
        EditingAccess::assertEditor($editor);
        $found = $this->find($agency, $jobUlid);

        return $this->underWave($found, function (EditingJob $job, Wave $wave) use ($editor): EditingJob {
            if (EditingJobs::isHeld($job)) {
                throw EditingRefused::notFound();   // the same answer as a job that does not exist
            }
            if (! EditingJobs::inPool($job)) {
                throw $job->state === EditingJob::ON_HOLD || $job->script_removed_at !== null
                    ? new EditingRefused(EditingRefused::ON_HOLD, 'This job is waiting for footage.', 409)
                    : new EditingRefused(EditingRefused::ALREADY_TAKEN, 'Someone else took this job.', 409);
            }
            $this->putOn($job, $wave, $editor, EditingJob::SOURCE_CLAIMED, null);
            Audit::log(action: AuditAction::EditingJobClaimed, actor: $editor, subject: $job, metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'assignment_source' => EditingJob::SOURCE_CLAIMED], agencyId: $job->agency_id);
            $id = $job->id;
            $editorId = $editor->id;
            DB::afterCommit(static fn () => app(EditingNotifier::class)->claimed($id, $editorId));

            return $job;
        }, $editor->id);
    }

    /** @throws EditingRefused */
    public function assign(Agency $agency, User $actor, string $jobUlid, string $editorUlid, int $revision): EditingJob
    {
        EditingAccess::assertManager($actor);
        $found = $this->find($agency, $jobUlid);
        $target = User::query()->where('ulid', $editorUlid)->first();
        if ($target === null || ! EditingAccess::isEditorOf($target->id, $agency->id)) {
            throw new EditingRefused(EditingRefused::NOT_AN_EDITOR, 'Choose an editor of your agency.', 422);
        }

        return $this->underWave($found, function (EditingJob $job, Wave $wave) use ($actor, $target, $revision): EditingJob {
            $this->assertRevision($job, $revision);
            if ($job->state === EditingJob::ON_HOLD || $job->script_removed_at !== null) {
                throw new EditingRefused(EditingRefused::ON_HOLD, 'This job is waiting for footage.', 409);
            }
            if ($job->editor_user_id === $target->id) {
                return $job;
            }
            $previous = $job->editor_user_id;
            // Putting an editor on a held job gives it out: it is released with the same write (Q13).
            $held = EditingJobs::isHeld($job);
            if ($held) {
                $job->released_at = Carbon::now();
                $job->released_by_user_id = $actor->id;
            }
            $this->putOn($job, $wave, $target, EditingJob::SOURCE_ASSIGNED, $actor);
            Audit::log(action: AuditAction::EditingJobAssigned, actor: $actor, subject: $job, metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'assignment_source' => EditingJob::SOURCE_ASSIGNED, 'editor_user_id' => $target->id, 'previous_editor_user_id' => $previous, 'was_held' => $held], agencyId: $job->agency_id);
            $id = $job->id;
            $targetId = $target->id;
            $actorId = $actor->id;
            DB::afterCommit(static function () use ($id, $targetId, $previous, $actorId): void {
                app(EditingNotifier::class)->assigned($id, $targetId, $actorId);
                if ($previous !== null) {
                    app(EditingNotifier::class)->unassigned($id, $previous, $actorId);
                }
            });

            return $job;
        }, $target->id, new EditingRefused(EditingRefused::NOT_AN_EDITOR, 'Choose an editor of your agency.', 422));
    }

    /**
     * Staging walk, part 4: the agency (admin, manager) gives a held job out: it is in the pool, and the editors hear it.
     *
     * @throws EditingRefused
     */
    public function release(Agency $agency, User $actor, string $jobUlid, int $revision): EditingJob
    {
        EditingAccess::assertManager($actor);
        $found = $this->find($agency, $jobUlid);

        return $this->underWave($found, function (EditingJob $job, Wave $wave) use ($actor, $revision): EditingJob {
            $this->assertRevision($job, $revision);
            if (! EditingJobs::isHeld($job)) {
                throw new EditingRefused(EditingRefused::NOT_HELD, 'This job was released already.', 409);
            }
            if (! EditingJobs::canRelease($job)) {
                throw new EditingRefused(EditingRefused::ON_HOLD, 'This job is waiting for footage.', 409);
            }
            $this->letGo($job, $actor);
            $waveId = $wave->id;
            DB::afterCommit(static fn () => app(EditingNotifier::class)->poolGrew($waveId));

            return $job;
        });
    }

    /**
     * "Release all": the held jobs the person saw, named by id, so a job made meanwhile is not given out unseen. One that was released,
     * assigned or is waiting for footage by now is passed over, never refused. One audit row per job, one bell for them all.
     *
     * @param  list<string>  $jobUlids
     * @return array{released: int, passed_over: int}
     *
     * @throws EditingRefused
     */
    public function releaseMany(Agency $agency, User $actor, string $waveUlid, array $jobUlids): array
    {
        EditingAccess::assertManager($actor);
        $wave = Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $waveUlid)->whereNull('deleted_at')->first() ?? throw EditingRefused::notFound();
        $ulids = array_values(array_unique($jobUlids));

        return DB::transaction(function () use ($wave, $actor, $ulids): array {
            $locked = StrategyGuard::lockWave($wave);
            $jobs = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $locked->id)->whereIn('ulid', $ulids)->orderBy('id')->lockForUpdate()->get();
            if ($jobs->count() !== count($ulids)) {
                throw EditingRefused::notFound();
            }
            $go = $jobs->filter(EditingJobs::canRelease(...));
            foreach ($go as $job) {
                $this->letGo($job, $actor);
            }
            if ($go->isNotEmpty()) {
                $waveId = $locked->id;
                DB::afterCommit(static fn () => app(EditingNotifier::class)->poolGrew($waveId));
            }

            return ['released' => $go->count(), 'passed_over' => $jobs->count() - $go->count()];
        });
    }

    /**
     * Back to the pool: the agency (admin, manager) at any time; the job's own editor only before a final ad of the job is uploaded
     * (PL-7.2, `editing.release_after_upload`).
     *
     * @throws EditingRefused
     */
    public function unassign(Agency $agency, User $actor, string $jobUlid, int $revision): EditingJob
    {
        $found = $this->find($agency, $jobUlid);
        $byManager = EditingAccess::canManage($actor);
        if (! $byManager && ! (EditingAccess::isEditor($actor) && $found->editor_user_id === $actor->id)) {
            throw EditingRefused::notFound();
        }

        return $this->underWave($found, function (EditingJob $job, Wave $wave) use ($actor, $revision, $byManager): EditingJob {
            $this->assertRevision($job, $revision);
            if ($job->editor_user_id === null) {
                throw new EditingRefused(EditingRefused::NOT_ASSIGNED, 'Nobody is on this job.', 409);
            }
            if (! $byManager && $job->editor_user_id !== $actor->id) {
                throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
            }
            // PL-7.2: once a final ad is uploaded the editor cannot give the job back (read under the job lock, which the finishing step of
            // an upload also takes). The agency still can.
            if (! $byManager && EditingJobs::cutExists($job)) {
                throw new EditingRefused(EditingRefused::RELEASE_AFTER_UPLOAD, 'A final ad of this job is uploaded, so it cannot go back to the pool. Ask the agency.', 409);
            }
            $previous = (int) $job->editor_user_id;
            $job->editor_user_id = null;
            $job->assigned_by_user_id = null;
            $job->assignment_source = null;
            $job->assigned_at = null;
            if ($job->state === EditingJob::EDITING) {
                $job->state = EditingJob::READY;
            }
            $job->revision++;
            $job->save();
            Audit::log(
                action: $byManager ? AuditAction::EditingJobUnassigned : AuditAction::EditingJobReleased,
                actor: $actor,
                subject: $job,
                metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'previous_editor_user_id' => $previous],
                agencyId: $job->agency_id,
            );
            // Walk fix A7 (ruling 2): the last job in work of this creator went back: the card returns from In edits.
            EditingJobs::cardBackIfIdle($job, $wave, $actor);
            if ($byManager && $previous !== $actor->id) {
                $id = $job->id;
                $actorId = $actor->id;
                DB::afterCommit(static fn () => app(EditingNotifier::class)->unassigned($id, $previous, $actorId));
            }

            return $job;
        });
    }

    /** @throws EditingRefused */
    public function due(Agency $agency, User $actor, string $jobUlid, ?string $dueOn, int $revision): EditingJob
    {
        EditingAccess::assertManager($actor);
        $found = $this->find($agency, $jobUlid);

        return DB::transaction(function () use ($found, $actor, $dueOn, $revision): EditingJob {
            $job = $this->locked($found);
            $this->assertRevision($job, $revision);
            $job->due_on = $dueOn === null ? null : Carbon::parse($dueOn);
            $job->revision++;
            $job->save();
            Audit::log(action: AuditAction::EditingJobDueChanged, actor: $actor, subject: $job, metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'due_set' => $dueOn !== null], agencyId: $job->agency_id);

            return $job;
        });
    }

    /** @throws EditingRefused */
    public function notes(Agency $agency, User $actor, string $jobUlid, ?string $notes, int $revision): EditingJob
    {
        EditingAccess::assertTeam($actor);
        $clean = self::plain($notes);
        if ($clean !== null && mb_strlen($clean) > 4000) {
            throw new EditingRefused(EditingRefused::INVALID, 'The notes can be up to 4000 characters.', 422);
        }
        $found = $this->find($agency, $jobUlid);

        return DB::transaction(function () use ($found, $actor, $clean, $revision): EditingJob {
            $job = $this->locked($found);
            $this->assertRevision($job, $revision);
            $job->notes = $clean;
            $job->notes_updated_by_user_id = $actor->id;
            $job->notes_updated_at = Carbon::now();
            $job->revision++;
            $job->save();
            // Never the text: only that notes exist and how long they are.
            Audit::log(action: AuditAction::EditingJobNotesSaved, actor: $actor, subject: $job, metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'notes_length' => $clean === null ? 0 : mb_strlen($clean)], agencyId: $job->agency_id);

            return $job;
        });
    }

    /** Plain text as stored: control characters out (a line break stays), ends trimmed; empty is NULL. */
    public static function plain(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }
        $text = trim((string) preg_replace(['/\r\n?/', '/[^\P{C}\n]+/u'], ["\n", ' '], $text));

        return $text === '' ? null : $text;
    }

    /** A job of THIS agency; anything else is the same 404. */
    public function find(Agency $agency, string $jobUlid): EditingJob
    {
        return EditingJob::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $jobUlid)->first() ?? throw EditingRefused::notFound();
    }

    private function letGo(EditingJob $job, User $actor): void
    {
        $job->released_at = Carbon::now();
        $job->released_by_user_id = $actor->id;
        $job->revision++;
        $job->save();
        Audit::log(action: AuditAction::EditingJobReleasedToPool, actor: $actor, subject: $job, metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id], agencyId: $job->agency_id);
    }

    /**
     * @template T
     *
     * @param  callable(EditingJob, Wave): T  $change
     * @return T
     */
    private function underWave(EditingJob $found, callable $change, ?int $editorId = null, ?EditingRefused $gone = null): mixed
    {
        return DB::transaction(function () use ($found, $change, $editorId, $gone): mixed {
            // PL-7.1 Part R: the editor's live membership FOR SHARE first (before the wave), so a removal of that editor and this
            // write run one after the other: waiting behind a removal, the row is read again and is gone (refused); first, the
            // removal waits and then returns the job it finds.
            if ($editorId !== null && ! $this->lockLiveEditor($editorId, $found->agency_id)) {
                throw $gone ?? EditingRefused::notFound();
            }
            $wave = StrategyGuard::lockWave(Wave::query()->withoutGlobalScopes()->findOrFail($found->wave_id));

            return $change($this->locked($found), $wave);
        });
    }

    /** The editor's accepted, live membership of this agency, locked FOR SHARE; false when there is none (removed). */
    private function lockLiveEditor(int $userId, int $agencyId): bool
    {
        return AgencyMembership::query()
            ->where('agency_id', $agencyId)
            ->where('user_id', $userId)
            ->where('role', AgencyRole::AgencyEditor->value)
            ->whereNotNull('accepted_at')
            ->whereNull('deleted_at')
            ->sharedLock()
            ->first() !== null;
    }

    private function locked(EditingJob $found): EditingJob
    {
        return EditingJob::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
    }

    /** @throws EditingRefused */
    private function assertRevision(EditingJob $job, int $revision): void
    {
        if ($job->revision !== $revision) {
            throw new EditingRefused(EditingRefused::STALE, 'This job changed since you opened it. Reload and try again.', 409, ['revision' => $job->revision]);
        }
    }

    /** An editor is on the job now: the first time, the creator's card goes to In edits (under the wave lock this caller holds). */
    private function putOn(EditingJob $job, Wave $lockedWave, User $editor, string $source, ?User $by): void
    {
        $now = Carbon::now();
        $job->editor_user_id = $editor->id;
        $job->assignment_source = $source;
        $job->assigned_by_user_id = $by?->id;
        $job->assigned_at = $now;
        $job->started_at ??= $now;
        if ($job->state === EditingJob::READY) {
            $job->state = EditingJob::EDITING;
        }
        $job->revision++;
        $job->save();

        $brief = HandoffBrief::query()->withoutGlobalScopes()->whereKey($job->brief_id)->firstOrFail();
        $slot = WaveCreator::query()->withoutGlobalScopes()->whereKey($brief->wave_creator_id)->first();
        if ($slot !== null) {
            WaveCreatorBoardRules::toInEdits($lockedWave, $slot, $by ?? $editor);
        }
    }
}
