<?php

declare(strict_types=1);

namespace App\Modules\Agencies\Services;

use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Mail\AccessEndedMail;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Services\EditingJobs;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Services\StrategyGuard;
use App\Modules\Waves\Models\Wave;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.1 Part R (Pedram's rulings R-1 to R-6 and ruling 1, 2026-12-08): a platform admin removes a member from an agency.
 *
 *  - R-3: the removal is the existing soft delete of the `agency_users` row. Every agency route reads the membership again on every
 *    request and refuses a deleted one (`tenancy.agency`), so the member is out from their next request; the account is not deleted.
 *  - R-2: the last live, accepted admin can never be removed ({@see MemberRemovalRefused::LAST_ADMIN}).
 *  - R-4: everything they did stays with their name; an editor's unfinished jobs (every job of theirs that is not approved) go back to
 *    the pool in the same transaction, exactly as "give back" does (one `editing.job_unassigned` entry per job, actor = the admin).
 *  - R-5: one mail, after the commit, without the reason. R-6: one audit entry `agency.member_removed` with the reason (ids and codes
 *    in the payload; the reason in the entry's own `reason` column only).
 *  - Ruling 1: a new invitation, once accepted, re-activates THIS row ({@see AgencyInvitationService::accept}); nothing here brings
 *    access back.
 *
 * LOCKS (no deadlock with editing): agency, then the membership, then each wave of the member's open jobs in id order, then those jobs.
 * Claim and assign take the editor's live membership FOR SHARE before the wave (`EditingAssignments`), so a claim or assign that waits
 * behind a removal reads the row again after it commits and is refused, and a removal that waits behind a claim sees the claimed job
 * and returns it. The agency row lock serialises two removals of one agency, so two admins cannot remove each other at once.
 */
final class MemberRemoval
{
    public function __construct(private readonly MailFactory $mail) {}

    /** @throws MemberRemovalRefused */
    public function remove(Agency $agency, User $admin, User $member, string $reason): AgencyMembership
    {
        /** @var array{0: AgencyMembership, 1: int} $done */
        $done = DB::transaction(function () use ($agency, $admin, $member, $reason): array {
            Agency::query()->whereKey($agency->id)->lockForUpdate()->firstOrFail();

            $membership = AgencyMembership::query()
                ->where('agency_id', $agency->id)
                ->where('user_id', $member->id)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first();
            if ($membership === null) {
                throw new MemberRemovalRefused(MemberRemovalRefused::NOT_A_MEMBER, 'This person is not a member of this agency.', 404);
            }

            if ($membership->role === AgencyRole::AgencyAdmin && $membership->accepted_at !== null && ! $this->hasAnotherAdmin($agency, $membership)) {
                throw new MemberRemovalRefused(MemberRemovalRefused::LAST_ADMIN, 'This is the agency\'s only admin. Make someone else an admin first.', 409);
            }

            $membership->delete();
            $returned = $this->returnJobs($agency, $admin, $member);

            Audit::log(
                action: AuditAction::AgencyMemberRemoved,
                actor: $admin,
                subject: $member,
                reason: $reason,
                metadata: [
                    'agency_id' => $agency->ulid,
                    'membership_id' => $membership->id,
                    'role' => $membership->role->value,
                    'jobs_returned' => $returned,
                ],
                agencyId: $agency->id,
            );

            $name = $member->name;
            $email = $member->email;
            $locale = $member->mailLocale();
            $agencyName = $agency->name;
            DB::afterCommit(function () use ($name, $email, $locale, $agencyName): void {
                if ($email === '') {
                    return;
                }
                $this->mail->mailer()->to($email)->locale($locale)->queue(new AccessEndedMail(recipientName: $name, agencyName: $agencyName));
            });

            return [$membership, $returned];
        });

        return $done[0];
    }

    private function hasAnotherAdmin(Agency $agency, AgencyMembership $leaving): bool
    {
        return AgencyMembership::query()
            ->where('agency_id', $agency->id)
            ->where('id', '!=', $leaving->id)
            ->where('role', AgencyRole::AgencyAdmin->value)
            ->whereNotNull('accepted_at')
            ->whereNull('deleted_at')
            ->exists();
    }

    /** R-4: every job of this person that is not approved goes back to the pool, under its wave's lock. Returns how many. */
    private function returnJobs(Agency $agency, User $admin, User $member): int
    {
        $waveIds = array_map(static fn (mixed $id): int => (int) $id, EditingJob::query()->withoutGlobalScopes()
            ->where('agency_id', $agency->id)
            ->where('editor_user_id', $member->id)
            ->where('state', '!=', EditingJob::APPROVED)
            ->orderBy('wave_id')
            ->distinct()
            ->pluck('wave_id')
            ->all());

        $count = 0;
        foreach ($waveIds as $waveId) {
            $wave = StrategyGuard::lockWave(Wave::query()->withoutGlobalScopes()->findOrFail($waveId));
            $jobs = EditingJob::query()->withoutGlobalScopes()
                ->where('wave_id', $waveId)
                ->where('editor_user_id', $member->id)
                ->where('state', '!=', EditingJob::APPROVED)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            foreach ($jobs as $job) {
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
                    action: AuditAction::EditingJobUnassigned,
                    actor: $admin,
                    subject: $job,
                    metadata: ['job_id' => $job->id, 'wave_id' => $job->wave_id, 'previous_editor_user_id' => $member->id],
                    agencyId: $job->agency_id,
                );
                $count++;
            }
            // Walk fix A7 (ruling 2): after every job of this wave is back, each creator with no job left in work gets the card back
            // from In edits (still under this wave's lock). Once per creator.
            foreach ($jobs->unique('creator_id') as $job) {
                EditingJobs::cardBackIfIdle($job, $wave, $admin);
            }
        }

        return $count;
    }
}
