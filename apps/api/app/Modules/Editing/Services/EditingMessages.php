<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingJobMessage;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.1 (plan §1.1, P10): the questions thread of a job. Flat, plain text (control characters out, 1 to 2000 characters), between the
 * job's editor and the team (admin, manager, staff). A post carries a `request_id`: a second post with the same one returns the first
 * (a double click makes one row). At most 500 messages per job, counted under the job's row lock, so the cap holds with any cache store.
 * The author may edit or remove their own message; a removed one keeps its row with no text. A deleted author shows as "a former team
 * member" (ruling R2). The text is never in an audit row, a bell, a mail or a log: the audit row holds ids and a length.
 */
final class EditingMessages
{
    public const int MAX_PER_JOB = 500;

    public const int MAX_LENGTH = 2000;

    /**
     * @return list<array<string, mixed>>
     *
     * @throws EditingRefused
     */
    public function list(Agency $agency, User $user, string $jobUlid): array
    {
        $job = $this->job($agency, $user, $jobUlid);
        $rows = EditingJobMessage::query()->withoutGlobalScopes()->where('job_id', $job->id)->orderBy('id')->get();
        $authors = User::query()->whereIn('id', $rows->pluck('author_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');

        $out = [];
        foreach ($rows as $m) {
            $out[] = self::present($m, $user, $job, $m->author_user_id === null ? null : $authors->get($m->author_user_id));
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function post(Agency $agency, User $user, string $jobUlid, string $body, string $requestId): array
    {
        $job = $this->job($agency, $user, $jobUlid);
        $text = $this->clean($body);
        $byEditor = $job->editor_user_id === $user->id && EditingAccess::isEditor($user);

        $out = DB::transaction(function () use ($job, $user, $text, $requestId, $byEditor): array {
            $locked = EditingJob::query()->withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $same = EditingJobMessage::query()->withoutGlobalScopes()->where('job_id', $locked->id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_user_id !== $user->id) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the message again.', 422);
                }

                return ['message' => $same, 'new' => false];
            }
            if (EditingJobMessage::query()->withoutGlobalScopes()->where('job_id', $locked->id)->count() >= self::MAX_PER_JOB) {
                throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This job has as many messages as it can hold.', 422);
            }
            $m = EditingJobMessage::query()->create(['agency_id' => $locked->agency_id, 'job_id' => $locked->id, 'author_user_id' => $user->id, 'body' => $text, 'request_id' => $requestId]);
            Audit::log(
                action: $byEditor ? AuditAction::EditingQuestionPosted : AuditAction::EditingAnswerPosted,
                actor: $user,
                subject: $m,
                metadata: ['job_id' => $locked->id, 'message_id' => $m->id, 'body_length' => mb_strlen($text)],
                agencyId: $locked->agency_id,
            );
            $jobId = $locked->id;
            $authorId = $user->id;
            DB::afterCommit(static fn () => app(EditingNotifier::class)->messagePosted($jobId, $authorId, $byEditor));

            return ['message' => $m, 'new' => true];
        });

        return self::present($out['message'], $user, $job, $user) + ['created' => $out['new']];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function edit(Agency $agency, User $user, string $jobUlid, string $messageUlid, string $body): array
    {
        $job = $this->job($agency, $user, $jobUlid);
        $text = $this->clean($body);

        return DB::transaction(function () use ($job, $user, $messageUlid, $text): array {
            $m = $this->own($job, $user, $messageUlid);
            $m->forceFill(['body' => $text, 'edited_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingMessageEdited, actor: $user, subject: $m, metadata: ['job_id' => $job->id, 'message_id' => $m->id, 'body_length' => mb_strlen($text)], agencyId: $job->agency_id);

            return self::present($m, $user, $job, $user);
        });
    }

    /** @throws EditingRefused */
    public function remove(Agency $agency, User $user, string $jobUlid, string $messageUlid): void
    {
        $job = $this->job($agency, $user, $jobUlid);
        DB::transaction(function () use ($job, $user, $messageUlid): void {
            $m = $this->own($job, $user, $messageUlid);
            $m->forceFill(['body' => null, 'deleted_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingMessageRemoved, actor: $user, subject: $m, metadata: ['job_id' => $job->id, 'message_id' => $m->id], agencyId: $job->agency_id);
        });
    }

    /** @return array<string, mixed> */
    private static function present(EditingJobMessage $m, User $viewer, EditingJob $job, ?User $author): array
    {
        return [
            'id' => $m->ulid,
            'body' => $m->body,
            'removed' => $m->deleted_at !== null,
            // NULL: the author's account was deleted; the screen says "a former team member" (ruling R2).
            'author' => $author === null ? null : ['id' => $author->ulid, 'name' => $author->name, 'is_editor' => $m->author_user_id === $job->editor_user_id],
            'mine' => $m->author_user_id === $viewer->id,
            'edited_at' => $m->edited_at?->toIso8601String(),
            'created_at' => $m->created_at->toIso8601String(),
        ];
    }

    /** @throws EditingRefused */
    private function job(Agency $agency, User $user, string $jobUlid): EditingJob
    {
        $job = (new EditingAssignments)->find($agency, $jobUlid);
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }

        return $job;
    }

    /** @throws EditingRefused */
    private function own(EditingJob $job, User $user, string $messageUlid): EditingJobMessage
    {
        $m = EditingJobMessage::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('ulid', $messageUlid)->lockForUpdate()->first();
        if ($m === null || $m->author_user_id !== $user->id || $m->deleted_at !== null) {
            throw EditingRefused::notFound();
        }

        return $m;
    }

    /** @throws EditingRefused */
    private function clean(string $body): string
    {
        $text = EditingAssignments::plain($body);
        if ($text === null || mb_strlen($text) > self::MAX_LENGTH) {
            throw new EditingRefused(EditingRefused::INVALID, 'A message is 1 to 2000 characters.', 422, ['field' => 'body']);
        }

        return $text;
    }
}
