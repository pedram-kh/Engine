<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Enums\AgencyRole;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyMembership;
use App\Modules\Brands\Models\Brand;
use App\Modules\Editing\Mail\EditingChangesRequestedMail;
use App\Modules\Editing\Mail\EditingJobAssignedMail;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\NotificationType;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * PL-7.1 (plan §7): every message of video editing, in one place. The bell for everyone; MAIL only to the editor, and only for "job
 * assigned" (Q25) and, from PL-7.3, "changes requested" (there is no other mail call in this file, by rule). The agency side is bell only (PL-6X.2 ruling 8). Every data bag holds ulids only
 * (job, wave, brand): never a name, a note, a message, a file name or a link. Called after commit.
 */
final class EditingNotifier
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** A job was assigned (or reassigned) to an editor: bell and mail. */
    public function assigned(int $jobId, int $editorId, ?int $actorId): void
    {
        [$job, $editor] = [$this->job($jobId), $this->liveEditor($jobId, $editorId)];
        if ($job === null || $editor === null) {
            return;
        }
        if ($editor->email !== '' && $this->notifications->isEmailEnabled($editor, NotificationType::EditingJobAssigned)) {
            Mail::to($editor->email)->locale($editor->mailLocale())->queue(new EditingJobAssignedMail($editor->name, $job->ulid));
        }
        $this->bell($editor, NotificationType::EditingJobAssigned, $job, $actorId);
    }

    /** A job was taken off an editor (reassigned to another or put back in the pool by the agency). Bell only. */
    public function unassigned(int $jobId, int $previousEditorId, ?int $actorId): void
    {
        $job = $this->job($jobId);
        $editor = $this->liveEditor($jobId, $previousEditorId);
        if ($job !== null && $editor !== null) {
            $this->bell($editor, NotificationType::EditingJobUnassigned, $job, $actorId);
        }
    }

    /** An editor claimed a job from the pool: the agency's admins and managers. Bell only. */
    public function claimed(int $jobId, int $editorId): void
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return;
        }
        foreach ($this->managers($job->agency_id) as $user) {
            $this->bell($user, NotificationType::EditingJobClaimed, $job, $editorId);
        }
    }

    /** Jobs released to the pool of a wave (staging walk, part 4: no longer when they are made): every editor of the agency, at most one notice per wave per day. Bell only. */
    public function poolGrew(int $waveId): void
    {
        $wave = Wave::query()->withoutGlobalScopes()->whereKey($waveId)->first();
        if ($wave === null) {
            return;
        }
        // The bell names a job of the POOL: never a held one, which no editor may know of.
        $pool = EditingJob::query()->withoutGlobalScopes()->where('wave_id', $waveId);
        EditingJobs::wherePool($pool);
        $job = $pool->orderByDesc('id')->first();
        if ($job === null) {
            return;
        }
        $editorIds = AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('agency_id', $wave->agency_id)
            ->where('role', AgencyRole::AgencyEditor->value)->whereNotNull('accepted_at')->whereNull('deleted_at')->pluck('user_id')->all();
        foreach (User::query()->whereIn('id', $editorIds)->get() as $editor) {
            $already = Notification::query()->where('recipient_user_id', $editor->id)->where('type', NotificationType::EditingPoolGrew->value)
                ->where('created_at', '>=', Carbon::now()->startOfDay())->get()
                ->contains(static fn (Notification $n): bool => ($n->data['wave'] ?? null) === $wave->ulid);
            if (! $already) {
                $this->bell($editor, NotificationType::EditingPoolGrew, $job, null);
            }
        }
    }

    /**
     * A message in a job's thread. From the editor: the agency's admins and managers, and the person who assigned the job when that is a
     * staff member still in the agency. From the agency: the job's editor.
     */
    public function messagePosted(int $jobId, int $authorId, bool $byEditor): void
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return;
        }
        if (! $byEditor) {
            $editor = $job->editor_user_id === null ? null : $this->liveEditor($jobId, $job->editor_user_id);
            if ($editor !== null) {
                $this->bell($editor, NotificationType::EditingAnswerPosted, $job, $authorId);
            }

            return;
        }
        foreach ($this->agencySide($job) as $user) {
            if ($user->id !== $authorId) {
                $this->bell($user, NotificationType::EditingQuestionPosted, $job, $authorId);
            }
        }
    }

    /** PL-7.2: the editor sent the job's final ads for review: the same people as an editor's question. Bell only, no mail. */
    public function submitted(int $jobId, int $editorId): void
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return;
        }
        foreach ($this->agencySide($job) as $user) {
            if ($user->id !== $editorId) {
                $this->bell($user, NotificationType::EditingJobSubmitted, $job, $editorId);
            }
        }
    }

    /**
     * PL-7.3: a reviewer sent an ad back. The job's editor gets the bell every time, and the MAIL only when this opened the round (one mail
     * per round, not one per ad; it honours the editor's e-mail preference). Nobody else is told.
     */
    public function changesRequested(int $jobId, int $reviewerId, bool $openedRound): void
    {
        $job = $this->job($jobId);
        $editor = $job?->editor_user_id === null ? null : $this->liveEditor($jobId, (int) $job->editor_user_id);
        if ($job === null || $editor === null) {
            return;
        }
        if ($openedRound && $editor->email !== '' && $this->notifications->isEmailEnabled($editor, NotificationType::EditingAdChangesRequested)) {
            Mail::to($editor->email)->locale($editor->mailLocale())->queue(new EditingChangesRequestedMail($editor->name, $job->ulid));
        }
        $this->bell($editor, NotificationType::EditingAdChangesRequested, $job, $reviewerId);
    }

    /**
     * PL-8 Part 2 (plan §3.5 step 3, §9): the agency sent the brand's feedback on this job to its editor, which opened a `client_feedback`
     * round: the editor's existing bell, and the existing one "changes requested" mail of the round with one more fixed line ("includes
     * client feedback"). The mail is SENT now (this runs after commit), not queued, so the editor's address is not written to `jobs`.
     */
    public function clientFeedbackForwarded(int $jobId, int $actorId): void
    {
        $job = $this->job($jobId);
        $editor = $job?->editor_user_id === null ? null : $this->liveEditor($jobId, (int) $job->editor_user_id);
        if ($job === null || $editor === null) {
            return;
        }
        if ($editor->email !== '' && $this->notifications->isEmailEnabled($editor, NotificationType::EditingAdChangesRequested)) {
            Mail::to($editor->email)->locale($editor->mailLocale())->sendNow(new EditingChangesRequestedMail($editor->name, $job->ulid, true));
        }
        $this->bell($editor, NotificationType::EditingAdChangesRequested, $job, $actorId);
    }

    /** PL-7.3: the editor resubmitted the job: the same agency people as a submit. Bell only. */
    public function resubmitted(int $jobId, int $editorId): void
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return;
        }
        foreach ($this->agencySide($job) as $user) {
            if ($user->id !== $editorId) {
                $this->bell($user, NotificationType::EditingJobResubmitted, $job, $editorId);
            }
        }
    }

    /** PL-7.3: every ad of the job is approved: the job's editor, and the agency's admins and managers (not the one who approved). Bell only. */
    public function jobApproved(int $jobId, ?int $actorId): void
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return;
        }
        $editor = $job->editor_user_id === null ? null : $this->liveEditor($jobId, (int) $job->editor_user_id);
        if ($editor !== null) {
            $this->bell($editor, NotificationType::EditingJobApproved, $job, $actorId);
        }
        foreach ($this->managers($job->agency_id) as $user) {
            if ($user->id !== $actorId) {
                $this->bell($user, NotificationType::EditingJobApproved, $job, $actorId);
            }
        }
    }

    /**
     * PL-7.3 walk C1: a reply under a comment. The other side: from the job's editor, the agency people of a question (admins, managers,
     * the staff member who assigned the job) and the comment's author when that is a live reviewer of the agency; from a reviewer, the
     * job's editor. Bell only, no mail. BATCHED: a recipient who still has an UNREAD reply bell for this job gets no second one.
     *
     * `$about` (PL-8X ruling R.X.19): the reply stands under a CLIENT's comment. Its bell opens that comment, so it is batched by the
     * comment and not by the job: an unread bell about another comment would lead somewhere else. The agency's bell carries the batch, the
     * ad in it, the comment and the reply; the editor's only the comment (an editor is never told of a batch).
     *
     * @param  array{comment: string, reply: string, item_id: int}|null  $about
     */
    public function replyPosted(int $jobId, int $authorId, bool $byEditor, ?int $commentAuthorId, ?array $about = null): void
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return;
        }
        if (! $byEditor) {
            $editor = $job->editor_user_id === null ? null : $this->liveEditor($jobId, (int) $job->editor_user_id);
            if ($editor !== null && $editor->id !== $authorId) {
                $this->bellOnce($editor, $job, $authorId, $about === null ? [] : ['comment_ulid' => $about['comment']]);
            }

            return;
        }
        $place = [];
        if ($about !== null) {
            $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($about['item_id'])->first(['id', 'ulid', 'batch_id']);
            $batch = $item === null ? null : ClientAdBatch::query()->withoutGlobalScopes()->whereKey($item->batch_id)->value('ulid');
            $place = ['comment_ulid' => $about['comment'], 'reply_ulid' => $about['reply'], 'item_ulid' => $item?->ulid, 'batch' => $batch];
        }
        $recipients = $this->agencySide($job);
        if ($commentAuthorId !== null && ! $recipients->contains('id', $commentAuthorId)) {
            $team = AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('agency_id', $job->agency_id)->where('user_id', $commentAuthorId)
                ->whereIn('role', [AgencyRole::AgencyAdmin->value, AgencyRole::AgencyManager->value, AgencyRole::AgencyStaff->value])
                ->whereNotNull('accepted_at')->whereNull('deleted_at')->exists();
            $author = $team ? User::query()->find($commentAuthorId) : null;
            if ($author !== null) {
                $recipients->push($author);
            }
        }
        foreach ($recipients as $user) {
            if ($user->id !== $authorId) {
                $this->bellOnce($user, $job, $authorId, $place);
            }
        }
    }

    /** The script changed under a job that has an editor (Send update, plan §1.4). Bell only. */
    public function scriptChanged(int $jobId): void
    {
        $job = $this->job($jobId);
        $editor = $job?->editor_user_id === null ? null : $this->liveEditor($jobId, (int) $job->editor_user_id);
        if ($job !== null && $editor !== null) {
            $this->bell($editor, NotificationType::EditingScriptChanged, $job, null);
        }
    }

    /**
     * The reply bell, unless the recipient has an unread one for the same job and the same place: the job's ordinary replies are one
     * place, each client comment is its own (R.X.19).
     *
     * @param  array<string, string|null>  $place
     */
    private function bellOnce(User $recipient, EditingJob $job, int $actorId, array $place = []): void
    {
        $about = $place['comment_ulid'] ?? null;
        $unread = Notification::query()->where('recipient_user_id', $recipient->id)->where('type', NotificationType::EditingCommentReplied->value)
            ->whereNull('read_at')->where('subject_type', $job->getMorphClass())->where('subject_id', $job->id)->get()
            ->contains(static fn (Notification $n): bool => ($n->data['comment_ulid'] ?? null) === $about);
        if (! $unread) {
            $this->bell($recipient, NotificationType::EditingCommentReplied, $job, $actorId, $place);
        }
    }

    /**
     * The agency's admins and managers, and the person who assigned the job when that is a staff member still in the agency.
     *
     * @return Collection<int, User>
     */
    private function agencySide(EditingJob $job): Collection
    {
        $recipients = $this->managers($job->agency_id);
        if ($job->assigned_by_user_id !== null && ! $recipients->contains('id', $job->assigned_by_user_id)) {
            $staff = AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('agency_id', $job->agency_id)
                ->where('user_id', $job->assigned_by_user_id)->where('role', AgencyRole::AgencyStaff->value)->whereNotNull('accepted_at')->whereNull('deleted_at')->exists();
            $user = $staff ? User::query()->find($job->assigned_by_user_id) : null;
            if ($user !== null) {
                $recipients->push($user);
            }
        }

        return $recipients;
    }

    /** @param  array<string, string|null>  $place  more ids of the place the bell opens (R.X.19) */
    private function bell(User $recipient, NotificationType $type, EditingJob $job, ?int $actorId, array $place = []): void
    {
        $wave = Wave::query()->withoutGlobalScopes()->whereKey($job->wave_id)->first(['id', 'ulid', 'brand_id']);
        $brandUlid = $wave === null ? null : Brand::withTrashed()->withoutGlobalScopes()->whereKey($wave->brand_id)->value('ulid');
        $this->notifications->notify(
            recipient: $recipient,
            type: $type,
            subject: $job,
            actor: $actorId === null ? null : User::query()->find($actorId),
            // `job`, `wave`, `brand`: as written since PL-7.1. The `*_ulid` keys are the route keys of the contract (PL-7.3 walk C10):
            // the bell opens the job's review (agency) or the job's round or page (editor) from them.
            data: ['job' => $job->ulid, 'wave' => $wave?->ulid, 'brand' => $brandUlid, 'job_ulid' => $job->ulid, 'wave_ulid' => $wave?->ulid, 'brand_ulid' => $brandUlid] + $place,
        );
    }

    private function job(int $jobId): ?EditingJob
    {
        return EditingJob::query()->withoutGlobalScopes()->whereKey($jobId)->first();
    }

    /** The user, only while they are an accepted, live editor of the job's agency. */
    private function liveEditor(int $jobId, int $userId): ?User
    {
        $job = $this->job($jobId);
        if ($job === null) {
            return null;
        }
        $live = AgencyMembership::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('agency_id', $job->agency_id)->where('user_id', $userId)
            ->where('role', AgencyRole::AgencyEditor->value)->whereNotNull('accepted_at')->whereNull('deleted_at')->exists();

        return $live ? User::query()->find($userId) : null;
    }

    /** @return Collection<int, User> */
    private function managers(int $agencyId): Collection
    {
        $agency = Agency::query()->find($agencyId);

        return $agency === null ? collect() : $agency->notifiableMembers();
    }
}
