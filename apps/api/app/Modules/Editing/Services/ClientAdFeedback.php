<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-8 Part 2 (plan §3.5 steps 2 to 4, §4.1): what the AGENCY does with the brand's feedback.
 *
 *  - Feedback read (admin, manager, staff): per submission, per item the client's decision, note, the person (NULL once deleted: "a
 *    former client contact") and the client conversation's size. Empty before a Submit. Read through {@see EditingCommentScope} with the
 *    agency viewer (client DRAFTS never).
 *  - The client conversation of one item, and the agency's REPLY in it (admin, manager, staff): under a submitted top-level comment of
 *    the brand only; a draft is invisible to the agency, so it is the same 404 as a missing comment. Locks: the batch FOR SHARE, then
 *    the comment.
 *  - "Send to editor" (admin, manager): per submission, every job with at least one ad the brand asked to change. Locks: the wave, the
 *    submission FOR UPDATE (`submission.forwarded` for the second manager), then the jobs by id (the PL-7 job lock), then the ads. For
 *    each such job: a `client_feedback` round (`job.round_open` if one is open; `batch.job_not_approved` if the job is no longer
 *    agency-approved), each changed ad back to `changes_requested` with ONE AGENCY decision on the version the client saw (plan §R.6
 *    choice 1; the agency's optional note for that ad), the brand's top-level comments on those ads get the round (the editor then
 *    reads them as "Client"); approved ads and unchanged jobs are not touched. The card goes back to In edits; after the commit the
 *    editor gets the existing bell and the one mail of the round, with the client line.
 * Audit rows: ids and counts only.
 */
final class ClientAdFeedback
{
    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function feedback(Agency $agency, User $user, string $batchUlid): array
    {
        EditingAccess::assertTeam($user);
        $batch = $this->batch($agency, $batchUlid);

        return ['batch' => ['id' => $batch->ulid, 'name' => $batch->name, 'state' => $batch->state, 'send_count' => $batch->send_count], 'submissions' => self::submissions($batch, true)];
    }

    /**
     * The submissions of a batch, newest first. `$items`: with the per-item decisions (the feedback view), or the summary only.
     *
     * @return list<array<string, mixed>>
     */
    public static function submissions(ClientAdBatch $batch, bool $items): array
    {
        $subs = ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->orderByDesc('send_number')->get();
        if ($subs->isEmpty()) {
            return [];
        }
        $people = ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $subs->pluck('client_person_id')->filter()->unique()->all())->pluck('name', 'id');
        $users = User::query()->whereIn('id', $subs->pluck('forwarded_by_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $decisions = EditingAdDecision::query()->withoutGlobalScopes()->whereIn('client_submission_id', $subs->pluck('id')->all())->orderBy('id')->get();
        $out = [];
        foreach ($subs as $s) {
            $mine = $decisions->where('client_submission_id', $s->id);
            $forwardedBy = $s->forwarded_by_user_id === null ? null : $users->get($s->forwarded_by_user_id);
            $row = [
                'id' => $s->ulid,
                'send_number' => $s->send_number,
                'submitted_at' => $s->submitted_at->toIso8601String(),
                'by' => ['name' => $s->client_person_id === null ? null : ($people[$s->client_person_id] ?? null)],
                'counts' => ['approved' => $s->approved_count, 'changes_requested' => $s->changes_count, 'comments' => $s->comment_count],
                'forwarded_at' => $s->forwarded_at?->toIso8601String(),
                'forwarded_by' => $forwardedBy === null ? null : ['id' => $forwardedBy->ulid, 'name' => $forwardedBy->name],
                'can_send_to_editor' => $s->forwarded_at === null && $s->send_number === $batch->send_count && $s->changes_count > 0,
            ];
            if ($items) {
                $row['items'] = self::decisionRows($batch, $s, $mine);
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * The client conversation of one item, plus the name of the person who reads what is written to the editor (R.X.19; NULL: the job has
     * no editor now).
     *
     * @return array{comments: list<array<string, mixed>>, editor: array{name: string}|null}
     *
     * @throws EditingRefused
     */
    public function clientComments(Agency $agency, User $user, string $batchUlid, string $itemUlid): array
    {
        EditingAccess::assertTeam($user);
        $batch = $this->batch($agency, $batchUlid);
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->where('ulid', $itemUlid)->first() ?? throw EditingRefused::notFound();
        $viewer = Viewer::agency($agency->id, $user->id);
        $rows = EditingCommentScope::clientOf($viewer, $item->id)->orderBy('at_ms')->orderBy('id')->get();
        // R.X.10, R.X.19: what the editor asked the agency under the client's comments, and the team's answers. Internal rows, shown beside
        // the client conversation and marked so; the client's own answers are made by {@see ClientAdConversation}, which never reads them.
        $internal = EditingCommentScope::internal($viewer)->whereIn('parent_id', $rows->pluck('id')->all())->orderBy('id')->get();
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($item->job_id)->firstOrFail();
        $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($item->ad_id)->firstOrFail();
        $open = EditingComments::repliesOpenFor($job, $ad);
        $users = User::query()->whereIn('id', $internal->pluck('author_user_id')->push($job->editor_user_id)->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $asides = $internal->groupBy('parent_id');
        $byUlid = $rows->keyBy('ulid');
        $comments = array_map(static function (array $c) use ($asides, $byUlid, $open, $ad, $users, $user, $job): array {
            $row = $byUlid->get($c['id']);
            if ($row === null || $row->parent_id !== null) {
                return $c;
            }
            /** @var Collection<int, EditingComment> $under */
            $under = $asides->get($row->id) ?? new Collection;
            $live = $open && $ad->current_version_id === $row->ad_version_id;

            return $c + [
                'internal_replies' => array_values(array_map(
                    static fn (EditingComment $r): array => EditingComments::presentReply($r, $user, $live, $users->get((int) $r->author_user_id), $job),
                    $under->all(),
                )),
                'can' => ['answer_editor' => $live && $row->round_id !== null && $row->deleted_at === null && EditingComments::asked($under)],
            ];
        }, self::presentForAgency($rows, $agency));
        $editor = $job->editor_user_id === null ? null : $users->get($job->editor_user_id);

        return ['comments' => $comments, 'editor' => $editor === null ? null : ['name' => $editor->name]];
    }

    /**
     * The agency's reply in the client conversation (shown to the brand as "Jess · Catalyst").
     *
     * @return array<string, mixed> the reply, plus `created`
     *
     * @throws EditingRefused
     */
    public function reply(Agency $agency, User $user, string $commentUlid, string $body, string $requestId): array
    {
        EditingAccess::assertTeam($user);
        $viewer = Viewer::agency($agency->id, $user->id);
        $found = EditingCommentScope::visibleTo($viewer)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        if ($found->audience !== EditingComment::CLIENT) {
            throw new EditingRefused(EditingRefused::COMMENT_NOT_CLIENT, 'Reply to this comment in the team conversation.', 422);
        }
        if ($found->parent_id !== null) {
            throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'Reply to the comment itself.', 422);
        }
        $text = EditingAssignments::plain($body);
        if ($text === null || mb_strlen($text) > EditingComments::MAX_LENGTH) {
            throw new EditingRefused(EditingRefused::INVALID, 'A reply is 1 to 2000 characters.', 422, ['field' => 'body']);
        }
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey((int) $found->batch_item_id)->firstOrFail();

        return DB::transaction(function () use ($agency, $user, $viewer, $found, $item, $text, $requestId): array {
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($item->batch_id)->sharedLock()->first();
            if ($batch === null || $batch->state !== ClientAdBatch::SENT || $batch->agency_id !== $agency->id) {
                throw EditingRefused::notFound();
            }
            $parent = EditingCommentScope::clientOf($viewer, $item->id)->whereKey($found->id)->lockForUpdate()->first() ?? throw EditingRefused::notFound();
            $same = EditingCommentScope::clientOf($viewer, $item->id)->where('ad_version_id', $parent->ad_version_id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_user_id !== $user->id || $same->parent_id !== $parent->id) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the reply again.', 422);
                }

                return self::presentForAgency(collect([$same]), $agency)[0] + ['created' => false];
            }
            if ($parent->deleted_at !== null) {
                throw EditingRefused::notFound();
            }
            if (EditingCommentScope::requestTaken($parent->ad_version_id, $requestId)) {
                throw new EditingRefused(EditingRefused::INVALID, 'Send the reply again.', 422);
            }
            if (EditingCommentScope::countOnVersion($parent->ad_version_id) >= EditingComments::MAX_PER_VERSION) {
                throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This ad has as many comments as it can hold.', 422);
            }
            $r = EditingCommentScope::insert([
                'agency_id' => $item->agency_id, 'job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $parent->ad_version_id, 'round_id' => null,
                'parent_id' => $parent->id, 'author_kind' => EditingComment::BY_AGENCY, 'author_user_id' => $user->id, 'at_ms' => $parent->at_ms,
                'body' => $text, 'drawing' => null, 'request_id' => $requestId, 'audience' => EditingComment::CLIENT, 'batch_item_id' => $item->id,
            ]);
            Audit::log(
                action: AuditAction::EditingCommentReplied,
                actor: $user,
                subject: $r,
                metadata: ['job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $parent->ad_version_id, 'comment_id' => $r->id, 'parent_comment_id' => $parent->id, 'item_id' => $item->id, 'body_length' => mb_strlen($text), 'audience' => EditingComment::CLIENT],
                agencyId: $item->agency_id,
            );

            return self::presentForAgency(collect([$r]), $agency)[0] + ['created' => true];
        });
    }

    /**
     * @param  array<string, string>  $notes  item ulid => the agency's note for the editor on that ad (optional)
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function sendToEditor(Agency $agency, User $user, string $submissionUlid, array $notes): array
    {
        EditingAccess::assertManager($user);
        $found = ClientAdSubmission::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $submissionUlid)->first() ?? throw EditingRefused::notFound();
        $batchFound = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->batch_id)->firstOrFail();
        $clean = [];
        foreach ($notes as $itemUlid => $note) {
            $text = trim($note) === '' ? null : EditingAssignments::plain($note);
            if ($text !== null && mb_strlen($text) > EditingComments::MAX_LENGTH) {
                throw new EditingRefused(EditingRefused::INVALID, 'A note is 1 to 2000 characters.', 422, ['field' => 'notes']);
            }
            if ($text !== null) {
                $clean[$itemUlid] = $text;
            }
        }

        return DB::transaction(function () use ($user, $found, $batchFound, $clean): array {
            $wave = Wave::query()->withoutGlobalScopes()->whereKey($batchFound->wave_id)->lockForUpdate()->firstOrFail();
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($batchFound->id)->lockForUpdate()->firstOrFail();
            $s = ClientAdSubmission::query()->withoutGlobalScopes()->whereKey($found->id)->lockForUpdate()->firstOrFail();
            if ($s->forwarded_at !== null) {
                throw new EditingRefused(EditingRefused::SUBMISSION_FORWARDED, 'This feedback was already sent to the editor.', 409);
            }
            if ($batch->state !== ClientAdBatch::SENT || $s->send_number !== $batch->send_count) {
                throw new EditingRefused(EditingRefused::SUBMISSION_STALE, 'The batch was sent again since this feedback.', 409);
            }
            $changed = EditingAdDecision::query()->withoutGlobalScopes()->where('client_submission_id', $s->id)
                ->where('decision', EditingAdDecision::CHANGES_REQUESTED)
                // R.5.14: a retired ad (its hook left the script) has nothing for the editor to make; it no longer counts.
                ->whereNotIn('ad_id', ClientAdWall::retiredAds())
                ->orderBy('id')->get();
            if ($changed->isEmpty()) {
                throw new EditingRefused(EditingRefused::SUBMISSION_NOTHING_TO_SEND, 'The client asked for no change.', 409);
            }
            $items = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereIn('ad_id', $changed->pluck('ad_id')->all())
                ->whereNull('superseded_at')->get()->keyBy('ad_id');
            $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $changed->pluck('job_id')->unique()->all())->orderBy('id')->lockForUpdate()->get();
            $rounds = [];
            foreach ($jobs as $job) {
                if (EditingRounds::lockOpen($job) !== null) {
                    throw new EditingRefused(EditingRefused::JOB_ROUND_OPEN, 'A creator\'s job already has an open revision round.', 409, ['job' => $job->ulid]);
                }
                if ($job->state !== EditingJob::APPROVED) {
                    throw new EditingRefused(EditingRefused::BATCH_JOB_NOT_APPROVED, 'A creator\'s job is no longer approved by the agency. Review it first.', 409, ['job' => $job->ulid]);
                }
                $round = EditingRounds::open($job, EditingRound::REASON_CLIENT, $user, $s->id);
                $rounds[$job->id] = $round->id;
                $adIds = [];
                foreach ($changed->where('job_id', $job->id) as $d) {
                    $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($d->ad_id)->lockForUpdate()->firstOrFail();
                    if ($ad->state !== EditingAd::APPROVED) {
                        throw new EditingRefused(EditingRefused::BATCH_JOB_NOT_APPROVED, 'A creator\'s job is no longer approved by the agency. Review it first.', 409, ['job' => $job->ulid]);
                    }
                    $item = $items->get($ad->id);
                    EditingAdDecision::query()->create([
                        'agency_id' => $job->agency_id, 'job_id' => $job->id, 'ad_id' => $ad->id, 'ad_version_id' => $d->ad_version_id, 'round_id' => $round->id,
                        'decision' => EditingAdDecision::CHANGES_REQUESTED, 'note' => $item === null ? null : ($clean[$item->ulid] ?? null),
                        'decided_by_kind' => EditingAdDecision::BY_AGENCY, 'decided_by_user_id' => $user->id,
                    ]);
                    $ad->state = EditingAd::CHANGES_REQUESTED;
                    $ad->save();
                    $adIds[] = $ad->id;
                }
                EditingCommentScope::forwardToRound($s->id, $adIds, $round->id);
            }
            $s->forceFill(['forwarded_at' => Carbon::now(), 'forwarded_by_user_id' => $user->id])->save();
            Audit::log(
                action: AuditAction::ClientAdSubmissionForwarded,
                actor: $user,
                subject: $batch,
                metadata: ['batch_id' => $batch->id, 'submission_id' => $s->id, 'job_ids' => array_keys($rounds), 'round_ids' => array_values($rounds)],
                agencyId: $batch->agency_id,
            );
            ClientAdBoard::forwarded($wave, $jobs, $user);
            $by = $user->id;
            foreach (array_keys($rounds) as $jobId) {
                DB::afterCommit(static fn () => app(EditingNotifier::class)->clientFeedbackForwarded($jobId, $by));
            }

            return ['submission' => self::submissions($batch, false)[0] ?? null, 'jobs' => array_values($jobs->map(static fn (EditingJob $j): array => ['id' => $j->ulid, 'state' => $j->state, 'round' => $j->round])->all())];
        });
    }

    /**
     * @param  Collection<int, EditingAdDecision>  $decisions
     * @return list<array<string, mixed>>
     */
    private static function decisionRows(ClientAdBatch $batch, ClientAdSubmission $s, Collection $decisions): array
    {
        $items = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereIn('ad_id', $decisions->pluck('ad_id')->all())->get();
        $byKey = $items->keyBy(static fn (ClientAdBatchItem $i): string => $i->ad_id.':'.$i->ad_version_id);
        $people = ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $decisions->pluck('decided_by_client_person_id')->filter()->unique()->all())->pluck('name', 'id');
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $decisions->pluck('job_id')->unique()->all())->get(['id', 'ulid', 'creator_id'])->keyBy('id');
        $creators = Creator::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('creator_id')->unique()->all())->pluck('display_name', 'id');
        $adRows = EditingAd::query()->withoutGlobalScopes()->whereIn('id', $decisions->pluck('ad_id')->all())->get(['id', 'ulid', 'position'])->keyBy('id');
        $ads = $adRows->map(static fn (EditingAd $a): string => $a->ulid);
        // R.6.7: creators in their order, each creator's ads Hook A, B, C.
        $decisions = $decisions->sortBy(static fn (EditingAdDecision $d): array => [$d->job_id, $adRows->get($d->ad_id)->position ?? 0, $d->id])->values();
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $decisions->pluck('ad_version_id')->all())
            ->get(['id', 'ulid', 'number', 'reported_duration_ms', 'reported_width', 'reported_height', 'container'])->keyBy('id');
        $agencyViewer = Viewer::agency($batch->agency_id, 0);
        $out = [];
        foreach ($decisions as $d) {
            $item = $byKey->get($d->ad_id.':'.$d->ad_version_id);
            $job = $jobs->get($d->job_id);
            $v = $versions->get($d->ad_version_id);
            $out[] = [
                'item' => $item?->ulid,
                'label' => $item?->client_label,
                'job' => $job?->ulid,
                'ad' => $ads[$d->ad_id] ?? null,
                'creator' => ['name' => $job === null ? null : ($creators[$job->creator_id] ?? null)],
                'version_number' => $v?->number,
                // R.6.2: the cut the brand judged, which the agency's review of this ad plays (an earlier sending's too).
                'sent_version' => $v === null ? null : [
                    'id' => $v->ulid, 'number' => $v->number, 'duration_ms' => $v->reported_duration_ms, 'width' => $v->reported_width,
                    'height' => $v->reported_height, 'container' => $v->container,
                ],
                'decision' => $d->decision,
                'note' => $d->note,
                'by' => ['name' => $d->decided_by_client_person_id === null ? null : ($people[$d->decided_by_client_person_id] ?? null)],
                'comment_count' => $item === null ? 0 : EditingCommentScope::clientOf($agencyViewer, $item->id)->where('client_submission_id', $s->id)
                    ->whereNull('parent_id')->whereNull('deleted_at')->count(),
            ];
        }

        return $out;
    }

    /**
     * The client conversation as the agency reads it: a client author by name (NULL once deleted), an agency author by name, never an id
     * of a client person. The editor's tick (`done`, R.X.9) is for the agency only, as are the internal replies that
     * {@see clientComments()} adds (R.X.10): the portal has its own presenter, {@see ClientAdConversation}.
     *
     * @param  Collection<int, EditingComment>  $rows
     * @return list<array<string, mixed>>
     */
    private static function presentForAgency(Collection $rows, Agency $agency): array
    {
        $clients = ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('author_client_person_id')->filter()->unique()->all())->pluck('name', 'id');
        $users = User::query()->whereIn('id', $rows->pluck('author_user_id')->filter()->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $one = static function (EditingComment $c) use ($clients, $users): array {
            $u = $c->author_user_id === null ? null : $users->get($c->author_user_id);

            return [
                'id' => $c->ulid,
                'body' => $c->body,
                'removed' => $c->deleted_at !== null,
                'author' => $c->author_kind === EditingComment::BY_CLIENT
                    ? ['kind' => 'client', 'name' => $c->author_client_person_id === null ? null : ($clients[$c->author_client_person_id] ?? null)]
                    : ['kind' => 'agency', 'id' => $u?->ulid, 'name' => $u?->name],
                'created_at' => $c->created_at->toIso8601String(),
            ];
        };
        $replies = $rows->filter(static fn (EditingComment $c): bool => $c->parent_id !== null)->sortBy('id')->groupBy('parent_id');
        $out = [];
        foreach ($rows as $c) {
            if ($c->parent_id !== null && $rows->contains('id', $c->parent_id)) {
                continue;
            }
            $out[] = $one($c) + ($c->parent_id === null ? [
                'at_ms' => $c->at_ms,
                'drawing' => $c->drawing,
                'forwarded' => $c->round_id !== null,
                'done' => $c->done_at !== null,
                'replies' => array_values(array_map($one, ($replies->get($c->id) ?? collect())->all())),
            ] : []);
        }

        return $out;
    }

    /** @throws EditingRefused */
    private function batch(Agency $agency, string $ulid): ClientAdBatch
    {
        return ClientAdBatch::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $ulid)->first() ?? throw EditingRefused::notFound();
    }
}
