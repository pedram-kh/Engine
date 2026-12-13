<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-7.3 (plan §1.5, §2): time-coded comments on one VERSION of an ad, with an optional drawing.
 *
 * WHO: the reviewers (agency admin, manager, staff) and the job's editor write (Q20); anyone else gets the same 404 as a version that does
 * not exist (another job's editor, another agency, a creator, a client person, a removed member). Only the job's editor ticks a comment as
 * done; the ticks are their own checklist and are not needed to resubmit. The client's comments that were sent to the editor are ticked the
 * same way, and the editor may reply under one to the AGENCY (walk rulings R.X.9, R.X.10 of 2026-12-13; {@see answerable()}); the agency
 * team answers the editor there (R.X.19). All of it stays on the internal side, and the client receives none of it.
 *
 * WHEN: while the round allows it: the job is `in_review` or `changes_requested` (`editing.round_closed` otherwise), the version is the
 * ad's CURRENT one (`editing.version_not_current`; an older version is read only), and the ad is neither approved (`editing.ad_locked`) nor
 * retired. The same holds for editing and removing (by the author only). ONE EXCEPTION (PL-8 walk ruling R.6.2): while client feedback on
 * the ad waits for "Send to editor" ({@see ClientFeedbackWaiting}), the agency TEAM (never the editor) writes on the approved, sent
 * version. Such a comment or reply is HELD: the editor neither reads it nor hears of it until the round opens. Its author may change
 * and remove it while it is held; older comments stay locked.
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
            'comments' => self::present(EditingCommentScope::internal(Viewer::forUser($user, $agency->id))->where('ad_version_id', $v->id)->orderBy('at_ms')->orderBy('id')->get(), $user, $job, $ad),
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

        $viewer = Viewer::forUser($user, $agency->id);
        $out = DB::transaction(function () use ($found, $job, $user, $atMs, $text, $shapes, $requestId, $viewer): array {
            $locked = EditingJob::query()->withoutGlobalScopes()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            EditingRounds::lockOpen($locked);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $same = EditingCommentScope::internal($viewer)->where('ad_version_id', $v->id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_user_id !== $user->id) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the comment again.', 422);
                }

                return ['comment' => $same, 'ad' => $ad, 'job' => $locked, 'new' => false];
            }
            if (EditingCommentScope::requestTaken($v->id, $requestId)) {
                throw new EditingRefused(EditingRefused::INVALID, 'Send the comment again.', 422);   // used in the other conversation
            }
            if (! EditingAccess::worksOn($user, $locked)) {
                throw EditingRefused::notFound();   // the job changed hands since the first read
            }
            $held = self::waiting($user, $locked, $ad, $v->id);
            if ($held === null) {
                self::assertOpenFor($locked, $ad, $v);
            }
            $limit = $v->reported_duration_ms === null ? self::MAX_AT_MS : $v->reported_duration_ms + self::END_SLACK_MS;
            if ($atMs > $limit) {
                throw new EditingRefused(EditingRefused::TIME_OUTSIDE, 'Pick a time inside the video.', 422, ['field' => 'at_ms', 'max_ms' => $limit]);
            }
            if (EditingCommentScope::countOnVersion($v->id) >= self::MAX_PER_VERSION) {
                throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This version has as many comments as it can hold.', 422);
            }
            $c = EditingCommentScope::insert([
                'agency_id' => $locked->agency_id, 'job_id' => $locked->id, 'ad_id' => $ad->id, 'ad_version_id' => $v->id,
                'round_id' => EditingRounds::latest($locked)?->id, 'author_kind' => EditingComment::BY_AGENCY, 'author_user_id' => $user->id,
                'at_ms' => $atMs, 'body' => $text, 'drawing' => $shapes, 'request_id' => $requestId, 'audience' => EditingComment::INTERNAL,
                'held_submission_id' => $held,
            ]);
            Audit::log(
                action: AuditAction::EditingCommentAdded,
                actor: $user,
                subject: $c,
                metadata: ['job_id' => $locked->id, 'ad_id' => $ad->id, 'ad_version_id' => $v->id, 'comment_id' => $c->id, 'round' => $locked->round, 'at_ms' => $atMs, 'body_length' => mb_strlen($text), 'shape_count' => EditingDrawing::shapeCount($shapes), 'audience' => EditingComment::INTERNAL],
                agencyId: $locked->agency_id,
            );

            return ['comment' => $c, 'ad' => $ad, 'job' => $locked, 'new' => true];
        });

        return self::present(collect([$out['comment']]), $user, $out['job'], $out['ad'])[0] + ['created' => $out['new']];
    }

    /**
     * PL-7.3 walk C1: a reply under a time-pinned comment. One level only (`editing.reply_not_allowed` under a reply). Text only, with the
     * comment's limits and rate limit; it takes the parent's version, round and time. The job's editor and the reviewers reply (anyone
     * else: the same 404 as a comment that does not exist, as is a removed comment). Replies close for a version once a newer version
     * of the ad is uploaded (`editing.replies_closed`); the round and the ad's lock apply as to a comment. The same `request_id` again
     * returns the first reply. Locks as {@see create()}: job, open round, ad, version, then the comment.
     *
     * @return array<string, mixed> the reply, plus `created`
     *
     * @throws EditingRefused
     */
    public function reply(Agency $agency, User $user, string $commentUlid, string $body, string $requestId): array
    {
        $viewer = Viewer::forUser($user, $agency->id);
        $found = self::answerable($viewer)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->firstOrFail();
        if (! EditingAccess::worksOn($user, $job) || $found->deleted_at !== null) {
            throw EditingRefused::notFound();
        }
        if ($found->parent_id !== null) {
            throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'Reply to the comment itself.', 422);
        }
        $text = self::clean($body);

        $out = DB::transaction(function () use ($found, $user, $text, $requestId, $viewer): array {
            $locked = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->lockForUpdate()->firstOrFail();
            EditingRounds::lockOpen($locked);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->ad_version_id)->lockForUpdate()->firstOrFail();
            $parent = self::answerable($viewer)->whereKey($found->id)->lockForUpdate()->firstOrFail();
            $same = EditingCommentScope::internal($viewer)->where('ad_version_id', $v->id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_user_id !== $user->id || $same->parent_id !== $parent->id) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the reply again.', 422);
                }

                return ['reply' => $same, 'ad' => $ad, 'job' => $locked, 'new' => false];
            }
            if (EditingCommentScope::requestTaken($v->id, $requestId)) {
                throw new EditingRefused(EditingRefused::INVALID, 'Send the reply again.', 422);   // used in the other conversation
            }
            if (! EditingAccess::worksOn($user, $locked) || $parent->deleted_at !== null) {
                throw EditingRefused::notFound();
            }
            $underClient = $parent->author_kind === EditingComment::BY_CLIENT;
            if ($underClient && ! EditingAccess::isEditor($user)
                && ! self::asked(EditingCommentScope::internal($viewer)->where('parent_id', $parent->id)->get())) {
                throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'The editor asked nothing under this comment.', 422);   // R.X.19
            }
            $held = self::waiting($user, $locked, $ad, $v->id);
            if ($held === null) {
                self::assertRepliesOpen($locked, $ad, $v);
            }
            if (EditingCommentScope::countOnVersion($v->id) >= self::MAX_PER_VERSION) {
                throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This version has as many comments as it can hold.', 422);
            }
            $r = EditingCommentScope::insert([
                'agency_id' => $locked->agency_id, 'job_id' => $locked->id, 'ad_id' => $ad->id, 'ad_version_id' => $v->id,
                'round_id' => $parent->round_id, 'parent_id' => $parent->id, 'author_kind' => EditingComment::BY_AGENCY, 'author_user_id' => $user->id,
                'at_ms' => $parent->at_ms, 'body' => $text, 'drawing' => null, 'request_id' => $requestId, 'audience' => EditingComment::INTERNAL,
                'held_submission_id' => $held,
            ]);
            Audit::log(
                action: AuditAction::EditingCommentReplied,
                actor: $user,
                subject: $r,
                metadata: ['job_id' => $locked->id, 'ad_id' => $ad->id, 'ad_version_id' => $v->id, 'comment_id' => $r->id, 'parent_comment_id' => $parent->id, 'round' => $locked->round, 'body_length' => mb_strlen($text), 'audience' => EditingComment::INTERNAL],
                agencyId: $locked->agency_id,
            );
            $jobId = $locked->id;
            $authorId = $user->id;
            $byEditor = $locked->editor_user_id === $user->id && EditingAccess::isEditor($user);
            $parentAuthorId = $parent->author_user_id;
            // R.X.19: under a client's comment the bell opens that comment, so it carries its ids (ids only, never a word or a name).
            $about = $underClient ? ['comment' => $parent->ulid, 'reply' => $r->ulid, 'item_id' => (int) $parent->batch_item_id] : null;
            if ($held === null) {   // a held reply rings nobody: the editor hears of it with the round
                DB::afterCommit(static fn () => app(EditingNotifier::class)->replyPosted($jobId, $authorId, $byEditor, $parentAuthorId, $about));
            }

            return ['reply' => $r, 'ad' => $ad, 'job' => $locked, 'new' => true];
        });

        $live = $out['ad']->current_version_id === $out['reply']->ad_version_id;
        $mayChange = ($live && self::repliesOpenFor($out['job'], $out['ad'])) || self::heldNow($out['reply'], self::waiting($user, $out['job'], $out['ad'], $out['reply']->ad_version_id));

        return self::presentReply($out['reply'], $user, $mayChange) + ['created' => $out['new']];
    }

    /**
     * The author changes the text and the drawing (the time stays). A reply's text only: a drawing on a reply is refused.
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
            if ($c->parent_id !== null && $shapes !== null) {
                throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'A reply has no drawing.', 422);
            }
            $c->forceFill(['body' => $text, 'drawing' => $shapes, 'edited_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingCommentEdited, actor: $user, subject: $c, metadata: ['job_id' => $job->id, 'comment_id' => $c->id, 'body_length' => mb_strlen($text), 'shape_count' => EditingDrawing::shapeCount($shapes)], agencyId: $job->agency_id);

            return $c->parent_id !== null
                ? self::presentReply($c, $user, true)   // it was just changed, so it may be changed again
                : self::present(collect([$c]), $user, $job, $ad)[0];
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
        $viewer = Viewer::forUser($user, $agency->id);
        $found = self::answerable($viewer)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->firstOrFail();
        if (! EditingAccess::isEditor($user) || $job->editor_user_id !== $user->id) {
            throw EditingRefused::notFound();
        }

        return DB::transaction(function () use ($found, $user, $done, $viewer): array {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->lockForUpdate()->firstOrFail();
            if ($job->editor_user_id !== $user->id) {
                throw new EditingRefused(EditingRefused::NOT_YOUR_JOB, 'This job is no longer yours.', 409);
            }
            if (! in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true)) {
                throw new EditingRefused(EditingRefused::ROUND_CLOSED, 'This job is not in review.', 409);
            }
            $c = self::answerable($viewer)->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($c->deleted_at !== null) {
                throw EditingRefused::notFound();
            }
            if ($c->parent_id !== null) {
                throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'Tick the comment, not a reply.', 422);
            }
            if ($done !== ($c->done_at !== null)) {
                $c->forceFill($done ? ['done_at' => Carbon::now(), 'done_by_user_id' => $user->id] : ['done_at' => null, 'done_by_user_id' => null])->save();
            }
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($c->ad_id)->firstOrFail();

            return self::present(collect([$c]), $user, $job, $ad)[0];
        });
    }

    /**
     * The view of comments for one reader: the time-pinned comments, each with its `replies` (oldest first). Rows that are replies are
     * nested under their comment, never listed on their own; a reply whose comment is not among the rows is left out.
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
        $replyOpen = self::repliesOpenFor($job, $ad);
        $waiting = $ad->current_version_id === null ? null : self::waiting($viewer, $job, $ad, $ad->current_version_id);   // R.6.2
        /** @var Collection<int, Collection<int, EditingComment>> $replies */
        $replies = $rows->filter(static fn (EditingComment $c): bool => $c->parent_id !== null)->sortBy('id')->groupBy('parent_id');
        $out = [];
        $clients = self::clientNames($rows, $viewer);
        foreach ($rows->filter(static fn (EditingComment $c): bool => $c->parent_id === null) as $c) {
            $author = $c->author_user_id === null ? null : $authors->get($c->author_user_id);
            $mine = $c->author_user_id !== null && $c->author_user_id === $viewer->id && $c->deleted_at === null;
            $live = $c->ad_version_id === $ad->current_version_id;
            $mayChange = $mine && (($writable && $live) || self::heldNow($c, $waiting));
            $out[] = [
                'id' => $c->ulid,
                'at_ms' => $c->at_ms,
                'body' => $c->body,
                'drawing' => $c->drawing,
                'removed' => $c->deleted_at !== null,
                'author_kind' => $c->author_kind,
                // NULL: the author's account is gone; the screen says "a former team member" (ruling R2). A client author: see clientAuthor().
                'author' => $c->author_kind === EditingComment::BY_CLIENT
                    ? self::clientAuthor($c, $viewer, $clients)
                    : ($author === null ? null : ['id' => $author->ulid, 'name' => $author->name, 'is_editor' => $c->author_user_id === $job->editor_user_id]),
                'mine' => $mine,
                'done' => $c->done_at !== null,
                'round' => $c->round_id === null ? 0 : (int) ($rounds[$c->round_id] ?? 0),
                'edited_at' => $c->edited_at?->toIso8601String(),
                'created_at' => $c->created_at->toIso8601String(),
                'can' => [
                    'edit' => $mayChange, 'remove' => $mayChange, 'tick' => $isJobEditor && $open && $c->deleted_at === null,
                    'reply' => ($replyOpen || $waiting !== null) && $live && $c->deleted_at === null,
                ],
                'replies' => array_values(array_map(
                    static fn (EditingComment $r): array => self::presentReply($r, $viewer, ($replyOpen && $live) || self::heldNow($r, $waiting), $authors->get((int) $r->author_user_id), $job),
                    ($replies->get($c->id) ?? collect())->all(),
                )),
            ];
        }

        return $out;
    }

    /**
     * One reply for one reader. `$open`: replies are open on the reply's version (the caller knows; see {@see repliesOpenFor()}).
     *
     * @return array<string, mixed>
     */
    public static function presentReply(EditingComment $r, User $viewer, bool $open, ?User $author = null, ?EditingJob $job = null): array
    {
        $job ??= EditingJob::query()->withoutGlobalScopes()->whereKey($r->job_id)->firstOrFail();
        if ($author === null && $r->author_user_id !== null) {
            $author = User::query()->find($r->author_user_id, ['id', 'ulid', 'name']);
        }
        $mine = $r->author_user_id !== null && $r->author_user_id === $viewer->id && $r->deleted_at === null;

        return [
            'id' => $r->ulid,
            'body' => $r->body,
            'removed' => $r->deleted_at !== null,
            'author_kind' => $r->author_kind,
            'author' => $r->author_kind === EditingComment::BY_CLIENT
                ? self::clientAuthor($r, $viewer, self::clientNames(collect([$r]), $viewer))
                : ($author === null ? null : ['id' => $author->ulid, 'name' => $author->name, 'is_editor' => $r->author_user_id === $job->editor_user_id]),
            'mine' => $mine,
            'edited_at' => $r->edited_at?->toIso8601String(),
            'created_at' => $r->created_at->toIso8601String(),
            'can' => ['edit' => $mine && $open, 'remove' => $mine && $open],
        ];
    }

    /**
     * PL-8 (plan §3.4): a CLIENT author as an agency user or an editor sees them. An editor sees `{label: 'Client'}` only: no name, no
     * id. The agency team sees the person's name (NULL once the person is deleted: "a former client contact", RQ14), never an id.
     *
     * @param  array<int, string>  $names  client person id => name (empty for an editor: their names are never read)
     * @return array{label: string, name?: string|null}
     */
    public static function clientAuthor(EditingComment $c, User $viewer, array $names): array
    {
        if (EditingAccess::isEditor($viewer)) {
            return ['label' => 'Client'];
        }

        return ['label' => 'Client', 'name' => $c->author_client_person_id === null ? null : ($names[$c->author_client_person_id] ?? null)];
    }

    /** Replies may be written on the ad's current version while the round is open and the ad is neither approved nor retired. */
    public static function repliesOpenFor(EditingJob $job, EditingAd $ad): bool
    {
        return in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true)
            && ! in_array($ad->state, [EditingAd::APPROVED, EditingAd::RETIRED], true);
    }

    /**
     * R.X.19: did the editor ask something under this client's comment? The team cannot write there first, so any live internal reply
     * means that a question was asked, and that a question or an answer still stands there.
     *
     * @param  Collection<int, EditingComment>  $internalReplies  the internal replies under ONE comment
     */
    public static function asked(Collection $internalReplies): bool
    {
        return $internalReplies->contains(static fn (EditingComment $r): bool => $r->deleted_at === null);
    }

    /**
     * The comments this person may tick or reply under from the internal side: the internal conversation and, with client ad review on,
     * the client's top-level comments that were sent to the editor (R.X.9, R.X.10; R.X.19 for the agency team, which answers the editor
     * there). It only NARROWS what the ONE scope lets this viewer read ({@see EditingCommentScope::visibleTo()}); nothing is added to it.
     * The agency's answer to the CLIENT is written elsewhere ({@see ClientAdFeedback::reply()}), never here.
     *
     * A reply written here under a client's comment, the editor's or the team's, is an ordinary INTERNAL row whose parent is that comment.
     * It carries no batch item, and a client person reads only rows of the client audience, so no portal answer can hold it.
     *
     * @return Builder<EditingComment>
     */
    private static function answerable(Viewer $viewer): Builder
    {
        if (! ClientAdReviewEnabled::active()) {
            return EditingCommentScope::internal($viewer);
        }

        return EditingCommentScope::visibleTo($viewer)->where(static fn (Builder $q) => $q->where('audience', EditingComment::INTERNAL)
            ->orWhere(static fn (Builder $c) => $c->where('author_kind', EditingComment::BY_CLIENT)->whereNull('parent_id')->whereNotNull('round_id')));
    }

    /**
     * The names of the client authors among the rows, for an agency team viewer only (an editor's answer never reads them).
     *
     * @param  Collection<int, EditingComment>  $rows
     * @return array<int, string>
     */
    private static function clientNames(Collection $rows, User $viewer): array
    {
        $ids = $rows->where('author_kind', EditingComment::BY_CLIENT)->pluck('author_client_person_id')->filter()->unique()->values()->all();
        if ($ids === [] || EditingAccess::isEditor($viewer)) {
            return [];
        }

        /** @var array<int, string> */
        return ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('name', 'id')->all();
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
        $viewer = Viewer::forUser($user, $agency->id);
        $found = EditingCommentScope::internal($viewer)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        if ($found->author_user_id !== $user->id || $found->deleted_at !== null) {
            throw EditingRefused::notFound();
        }
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->firstOrFail();
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }

        return DB::transaction(function () use ($found, $user, $act, $viewer): array {
            $job = EditingJob::query()->withoutGlobalScopes()->whereKey($found->job_id)->lockForUpdate()->firstOrFail();
            EditingRounds::lockOpen($job);
            $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($found->ad_id)->lockForUpdate()->firstOrFail();
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($found->ad_version_id)->firstOrFail();
            $c = EditingCommentScope::internal($viewer)->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($c->author_user_id !== $user->id || $c->deleted_at !== null || ! EditingAccess::worksOn($user, $job)) {
                throw EditingRefused::notFound();
            }
            if (self::heldNow($c, self::waiting($user, $job, $ad, $v->id))) {
                // R.6.2: held for the waiting submission; the editor has not read it, so its author may still change it.
            } elseif ($c->parent_id !== null) {
                self::assertRepliesOpen($job, $ad, $v);
            } else {
                self::assertOpenFor($job, $ad, $v);
            }

            return $act($c, $job, $ad);
        });
    }

    /**
     * R.6.2: the client submission that waits for "Send to editor" on this version of the ad, for the agency team only; else null.
     */
    private static function waiting(User $user, EditingJob $job, EditingAd $ad, int $versionId): ?int
    {
        return EditingAccess::isTeam($user) ? ClientFeedbackWaiting::submissionId($job, $ad, $versionId) : null;
    }

    /** Is this row held for the submission that waits now? */
    private static function heldNow(EditingComment $c, ?int $waiting): bool
    {
        return $waiting !== null && $c->held_submission_id === $waiting;
    }

    /**
     * Replies (and a reply's edit and removal): closed first by a newer version of the ad, then as a comment (round, retired, approved).
     *
     * @throws EditingRefused
     */
    private static function assertRepliesOpen(EditingJob $job, EditingAd $ad, EditingAdVersion $v): void
    {
        if ($ad->current_version_id !== $v->id) {
            throw new EditingRefused(EditingRefused::REPLIES_CLOSED, 'A newer version of this ad was uploaded, so replies here are closed.', 409);
        }
        self::assertOpenFor($job, $ad, $v);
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
