<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.3 (plan §1.5, §2): time-coded comments on one VERSION of an ad, with an optional drawing.
 *
 * WHO: the reviewers (agency admin, manager, staff) and the job's editor write (Q20); anyone else gets the same 404 as a version that does
 * not exist (another job's editor, another agency, a creator, a client person, a removed member). Only the job's editor ticks a comment as
 * done; the ticks are their own checklist and are not needed to resubmit.
 *
 * WHEN: while the round allows it: the job is `in_review` or `changes_requested` (`editing.round_closed` otherwise), the version is the
 * ad's CURRENT one (`editing.version_not_current`; an older version is read only), and the ad is neither approved (`editing.ad_locked`) nor
 * retired. The same holds for editing and removing (by the author only).
 *
 * LIMITS: text 1 to 2000 characters (control characters out); time from 0 to the version's reported length + 1 second, or 24 hours when
 * the browser reported no length (`editing.time_outside`); the drawing as {@see EditingDrawing}; at most 1000 comments per version,
 * counted under the version's row lock (`editing.limit_reached`), so the cap holds with any cache store; the rate limit `editing-comments`
 * (30 a minute and 500 a day per person, shared with the questions thread). A post carries a `request_id`: the same one again on the same
 * version returns the first comment (a double click makes one row).
 *
 * Locks: job, then the open round, then the ad, then the version, then the comment. Text and drawing never reach an audit row, a bell, a
 * mail or a log: the audit row holds ids, the time, a length and a shape count.
 */
final class EditingComments
{
    public const int MAX_PER_VERSION = 1000;

    public const int MAX_LENGTH = 2000;

    /** A comment may sit up to one second past the version's reported end (the browser's length is rounded). */
    public const int END_SLACK_MS = 1000;

    /** With no reported length, the time is still bounded (the reported length's own cap, 24 hours). */
    public const int MAX_AT_MS = 86_400_000;

    /**
     * The comments of one version, in time order (removed ones keep their place, with no text).
     *
     * @return array{version: array<string, mixed>, comments: list<array<string, mixed>>}
     *
     * @throws EditingRefused
     */
    public function list(Agency $agency, User $user, string $versionUlid): array
    {
        [$v, $job] = $this->version($agency, $user, $versionUlid);
        $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($v->ad_id)->firstOrFail();

        return [
            'version' => ['id' => $v->ulid, 'number' => $v->number, 'current' => $ad->current_version_id === $v->id, 'duration_ms' => $v->reported_duration_ms],
            'comments' => self::present(EditingComment::query()->withoutGlobalScopes()->where('ad_version_id', $v->id)->orderBy('at_ms')->orderBy('id')->get(), $user, $job, $ad),
        ];
    }

    /**
     * @param  mixed  $drawing  the decoded JSON as sent (validated by {@see EditingDrawing})
     * @return array<string, mixed> the comment, plus `created` (false when the request id was seen before)
     *
     * @throws EditingRefused
     */
    public function create(Agency $agency, User $user, string $versionUlid, int $atMs, string $body, mixed $drawing, string $requestId): array
    {
        [$found, $job] = $this->version($agency, $user, $versionUlid);
        $text = self::clean($body);
        $shapes = EditingDrawing::normalise($drawing);
        if ($atMs < 0) {
            throw new EditingRefused(EditingRefused::TIME_OUTSIDE, 'Pick a time inside the video.', 422, ['field' => 'at_ms']);
        }

        $out = DB::transaction(function () use ($found, $job, $user, $atMs, $text, $shapes, $requestId): array {
            $locked = EditingJob::query()->withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            EditingRounds::lockOpen($locked);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $same = EditingComment::query()->withoutGlobalScopes()->where('ad_version_id', $v->id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_user_id !== $user->id) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the comment again.', 422);
                }

                return ['comment' => $same, 'ad' => $ad, 'job' => $locked, 'new' => false];
            }
            if (! EditingAccess::worksOn($user, $locked)) {
                throw EditingRefused::notFound();   // the job changed hands since the first read
            }
            self::assertOpenFor($locked, $ad, $v);
            $limit = $v->reported_duration_ms === null ? self::MAX_AT_MS : $v->reported_duration_ms + self::END_SLACK_MS;
            if ($atMs > $limit) {
                throw new EditingRefused(EditingRefused::TIME_OUTSIDE, 'Pick a time inside the video.', 422, ['field' => 'at_ms', 'max_ms' => $limit]);
            }
            if (EditingComment::query()->withoutGlobalScopes()->where('ad_version_id', $v->id)->count() >= self::MAX_PER_VERSION) {
                throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This version has as many comments as it can hold.', 422);
            }
            $c = EditingComment::query()->create([
                'agency_id' => $locked->agency_id, 'job_id' => $locked->id, 'ad_id' => $ad->id, 'ad_version_id' => $v->id,
                'round_id' => EditingRounds::latest($locked)?->id, 'author_kind' => EditingComment::BY_AGENCY, 'author_user_id' => $user->id,
                'at_ms' => $atMs, 'body' => $text, 'drawing' => $shapes, 'request_id' => $requestId,
            ]);
            Audit::log(
                action: AuditAction::EditingCommentAdded,
                actor: $user,
                subject: $c,
                metadata: ['job_id' => $locked->id, 'ad_id' => $ad->id, 'ad_version_id' => $v->id, 'comment_id' => $c->id, 'round' => $locked->round, 'at_ms' => $atMs, 'body_length' => mb_strlen($text), 'shape_count' => EditingDrawing::shapeCount($shapes)],
                agencyId: $locked->agency_id,
            );

            return ['comment' => $c, 'ad' => $ad, 'job' => $locked, 'new' => true];
        });

        return self::present(collect([$out['comment']]), $user, $out['job'], $out['ad'])[0] + ['created' => $out['new']];
    }

    /**
     * The author changes the text and the drawing (the time stays).
     *
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function edit(Agency $agency, User $user, string $commentUlid, string $body, mixed $drawing): array
    {
        $text = self::clean($body);
        $shapes = EditingDrawing::normalise($drawing);

        return $this->own($agency, $user, $commentUlid, function (EditingComment $c, EditingJob $job, EditingAd $ad) use ($user, $text, $shapes): array {
            $c->forceFill(['body' => $text, 'drawing' => $shapes, 'edited_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingCommentEdited, actor: $user, subject: $c, metadata: ['job_id' => $job->id, 'comment_id' => $c->id, 'body_length' => mb_strlen($text), 'shape_count' => EditingDrawing::shapeCount($shapes)], agencyId: $job->agency_id);

            return self::present(collect([$c]), $user, $job, $ad)[0];
        });
    }

    /** The author removes a comment: the row stays in its place with no text and no drawing. @throws EditingRefused */
    public function remove(Agency $agency, User $user, string $commentUlid): void
    {
        $this->own($agency, $user, $commentUlid, function (EditingComment $c, EditingJob $job) use ($user): array {
            $c->forceFill(['body' => null, 'drawing' => null, 'deleted_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingCommentRemoved, actor: $user, subject: $c, metadata: ['job_id' => $job->id, 'comment_id' => $c->id], agencyId: $job->agency_id);

            return [];
        });
    }

    /**
     * The job's editor ticks a comment as done, or takes the tick back. Any comment of the job's ads, on any version, while the job is in
     * review or has its round open. Idempotent; not audited (plan §2).
     *
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function tick(Agency $agency, User $user, string $commentUlid, bool $done): array
    {
        $found = EditingComment::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->firstOrFail();
        if (! EditingAccess::isEditor($user) || $job->editor_user_id !== $user->id) {
            throw EditingRefused::notFound();
        }

        return DB::transaction(function () use ($found, $user, $done): array {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->lockForUpdate()->firstOrFail();
            if ($job->editor_user_id !== $user->id) {
                throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
            }
            if (! in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true)) {
                throw new EditingRefused(EditingRefused::ROUND_CLOSED, 'This job is not in review.', 409);
            }
            $c = EditingComment::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($c->deleted_at !== null) {
                throw EditingRefused::notFound();
            }
            if ($done !== ($c->done_at !== null)) {
                $c->forceFill($done ? ['done_at' => Carbon::now(), 'done_by_user_id' => $user->id] : ['done_at' => null, 'done_by_user_id' => null])->save();
            }
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($c->ad_id)->firstOrFail();

            return self::present(collect([$c]), $user, $job, $ad)[0];
        });
    }

    /**
     * The view of comments for one reader.
     *
     * @param  Collection<int, EditingComment>  $rows
     * @return list<array<string, mixed>>
     */
    public static function present(Collection $rows, User $viewer, EditingJob $job, EditingAd $ad): array
    {
        $authors = User::query()->whereIn('id', $rows->pluck('author_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $rounds = DB::table('editing_rounds')->whereIn('id', $rows->pluck('round_id')->filter()->unique()->all())->pluck('number', 'id');
        $open = in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true);
        $writable = $open && ! in_array($ad->state, [EditingAd::APPROVED, EditingAd::RETIRED], true);
        $isJobEditor = EditingAccess::isEditor($viewer) && $job->editor_user_id === $viewer->id;
        $out = [];
        foreach ($rows as $c) {
            $author = $c->author_user_id === null ? null : $authors->get($c->author_user_id);
            $mine = $c->author_user_id !== null && $c->author_user_id === $viewer->id && $c->deleted_at === null;
            $live = $c->ad_version_id === $ad->current_version_id;
            $out[] = [
                'id' => $c->ulid,
                'at_ms' => $c->at_ms,
                'body' => $c->body,
                'drawing' => $c->drawing,
                'removed' => $c->deleted_at !== null,
                'author_kind' => $c->author_kind,
                // NULL: the author's account is gone; the screen says "a former team member" (ruling R2).
                'author' => $author === null ? null : ['id' => $author->ulid, 'name' => $author->name, 'is_editor' => $c->author_user_id === $job->editor_user_id],
                'mine' => $mine,
                'done' => $c->done_at !== null,
                'round' => $c->round_id === null ? 0 : (int) ($rounds[$c->round_id] ?? 0),
                'edited_at' => $c->edited_at?->toIso8601String(),
                'created_at' => $c->created_at->toIso8601String(),
                'can' => ['edit' => $mine && $writable && $live, 'remove' => $mine && $writable && $live, 'tick' => $isJobEditor && $open && $c->deleted_at === null],
            ];
        }

        return $out;
    }

    /**
     * The author's own live comment, under the job, round, ad and comment locks, while the round allows a change.
     *
     * @param  callable(EditingComment, EditingJob, EditingAd): array<string, mixed>  $act
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    private function own(Agency $agency, User $user, string $commentUlid, callable $act): array
    {
        $found = EditingComment::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        if ($found->author_user_id !== $user->id || $found->deleted_at !== null) {
            throw EditingRefused::notFound();
        }
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->firstOrFail();
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }

        return DB::transaction(function () use ($found, $user, $act): array {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->lockForUpdate()->firstOrFail();
            EditingRounds::lockOpen($job);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->ad_version_id)->firstOrFail();
            $c = EditingComment::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($c->author_user_id !== $user->id || $c->deleted_at !== null || ! EditingAccess::worksOn($user, $job)) {
                throw EditingRefused::notFound();
            }
            self::assertOpenFor($job, $ad, $v);

            return $act($c, $job, $ad);
        });
    }

    /** @throws EditingRefused */
    private static function assertOpenFor(EditingJob $job, EditingAd $ad, EditingAdVersion $v): void
    {
        if (! in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true)) {
            throw new EditingRefused(EditingRefused::ROUND_CLOSED, $job->state === EditingJob::APPROVED ? 'Every ad of this job is approved.' : 'This job is not in review.', 409);
        }
        if ($ad->state === EditingAd::RETIRED) {
            throw new EditingRefused(EditingRefused::AD_RETIRED, 'This hook is no longer in the script.', 409);
        }
        if ($ad->state === EditingAd::APPROVED) {
            throw new EditingRefused(EditingRefused::AD_LOCKED, 'This ad is approved.', 409);
        }
        if ($ad->current_version_id !== $v->id) {
            throw new EditingRefused(EditingRefused::VERSION_NOT_CURRENT, 'This is an older version of the ad. Comment on the newest one.', 409);
        }
    }

    /**
     * The version (uploaded, of this agency) and its job, for someone who works on the job.
     *
     * @return array{0: EditingAdVersion, 1: EditingJob}
     *
     * @throws EditingRefused
     */
    private function version(Agency $agency, User $user, string $versionUlid): array
    {
        $v = EditingAdVersion::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $versionUlid)->where('status', EditingAdVersion::UPLOADED)->first()
            ?? throw EditingRefused::notFound();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($v->job_id)->firstOrFail();
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }

        return [$v, $job];
    }

    /** @throws EditingRefused */
    private static function clean(string $body): string
    {
        $text = EditingAssignments::plain($body);
        if ($text === null || mb_strlen($text) > self::MAX_LENGTH) {
            throw new EditingRefused(EditingRefused::INVALID, 'A comment is 1 to 2000 characters.', 422, ['field' => 'body']);
        }

        return $text;
    }
}
