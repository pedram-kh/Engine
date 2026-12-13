<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Features\ClientAdReviewEnabled;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Models\EditingRound;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Models\WaveScript;
use Illuminate\Support\Collection;

/**
 * PL-7.3: what the review player and the editor's revision page read. READ ONLY except the first read of a job's ads (made lazily, as on
 * the upload page, {@see EditingAds::ensure()}).
 *
 *  - The REVIEW payload (`GET jobs/{job}/review`, the job's editor and the agency's admin, manager and staff): each live ad with its
 *    versions (newest first; each with its own comment count), its decisions (newest first, with the version each named and the note), and
 *    the comments of the CHOSEN version (the current one, or `?version=` for one ad). Links to play and download are NOT in the payload:
 *    the player fetches them at that moment from the PL-7.2 routes (`versions/{v}/play`, `versions/{v}/download`), so nothing signed is
 *    stored or kept in a page. Thumbnails are embedded as in PL-7.2 (15-minute links).
 *  - Switching versions reads `GET versions/{v}/comments` ({@see EditingComments::list()}): each version keeps its own comments.
 *  - The REVISION payload (`GET jobs/{job}/revisions`, the same people): the latest round, every ad sent back in it (or added by the script)
 *    with the reviewer's note, the comments of the version that was sent back (with the editor's ticks), and whether a newer version is
 *    there ("fixed"); "n of m fixed" counts ads with a new version, never ticks (ruling).
 * A decider or an author whose account is gone is NULL: the screens say "a former team member" (ruling R2).
 */
final class EditingReviewReader
{
    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function review(Agency $agency, User $user, string $jobUlid, ?string $chosenVersion = null): array
    {
        $job = $this->job($agency, $user, $jobUlid);
        $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', '!=', EditingAd::RETIRED)->orderBy('position')->orderBy('id')->get();
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('ad_id', $ads->pluck('id')->all())->where('status', EditingAdVersion::UPLOADED)
            ->orderByDesc('number')->get()->groupBy('ad_id');
        $chosen = $chosenVersion === null ? null : $versions->flatten()->first(static fn (EditingAdVersion $v): bool => $v->ulid === $chosenVersion);
        if ($chosenVersion !== null && $chosen === null) {
            throw EditingRefused::notFound();
        }
        $viewer = Viewer::forUser($user, $agency->id);
        // PL-8 (plan §3.4): the brand's decisions are not on this page (the agency reads them in the feedback view; the editor never).
        $decisions = EditingAdDecision::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('decided_by_kind', EditingAdDecision::BY_AGENCY)
            ->orderByDesc('id')->get()->groupBy('ad_id');
        // Counts are of time-pinned comments: replies are not counted (PL-7.3 walk C1); the internal conversation only (PL-8).
        $counts = EditingCommentScope::internal($viewer)->where('job_id', $job->id)->whereNull('parent_id')->whereNull('deleted_at')
            ->selectRaw('ad_version_id, count(*) as n')->groupBy('ad_version_id')->pluck('n', 'ad_version_id');
        $people = $this->people($versions->flatten()->pluck('uploaded_by_user_id')->merge($decisions->flatten()->pluck('decided_by_user_id')));
        $rounds = EditingRound::query()->withoutGlobalScopes()->where('job_id', $job->id)->get(['id', 'number', 'reason'])->keyBy('id');
        $thumbs = AdThumbnailLinks::forVersions(array_values(array_map('intval', $versions->flatten()->pluck('id')->all())));
        $isTeam = EditingAccess::isTeam($user);
        $reviewing = in_array($job->state, [EditingJob::IN_REVIEW, EditingJob::CHANGES_REQUESTED], true);

        $out = [];
        foreach ($ads as $ad) {
            /** @var Collection<int, EditingAdVersion> $mine */
            $mine = $versions->get($ad->id) ?? collect();
            $show = $chosen !== null && $chosen->ad_id === $ad->id ? $chosen : $mine->firstWhere('id', $ad->current_version_id);
            $comments = $show === null ? [] : EditingComments::present(
                EditingCommentScope::internal($viewer)->where('ad_version_id', $show->id)->orderBy('at_ms')->orderBy('id')->get(), $user, $job, $ad,
            );
            $out[] = [
                'id' => $ad->ulid,
                'position' => $ad->position,
                'code' => $ad->code,
                'state' => $ad->state,
                'changed_since_upload' => $ad->changed_since_upload,
                'current_version' => $mine->firstWhere('id', $ad->current_version_id)?->ulid,
                'versions' => array_values($mine->map(static fn (EditingAdVersion $v): array => [
                    'id' => $v->ulid, 'number' => $v->number, 'current' => $v->id === $ad->current_version_id, 'uploaded_at' => $v->completed_at?->toIso8601String(),
                    'uploaded_by' => self::person($people, $v->uploaded_by_user_id), 'duration_ms' => $v->reported_duration_ms, 'width' => $v->reported_width,
                    'height' => $v->reported_height, 'container' => $v->container, 'comment_count' => (int) ($counts[$v->id] ?? 0), 'thumbnail_url' => $thumbs[$v->id] ?? null,
                ])->all()),
                'decisions' => self::decisions($decisions->get($ad->id) ?? collect(), $mine, $people, $rounds),
                'shown_version' => $show?->ulid,
                'comments' => $comments,
                'can' => [
                    'decide' => $isTeam && $reviewing && $ad->state === EditingAd::IN_REVIEW && $ad->current_version_id !== null,
                    'comment' => $reviewing && ! in_array($ad->state, [EditingAd::APPROVED, EditingAd::EMPTY], true) && $show !== null && $show->id === $ad->current_version_id,
                ],
            ];
        }
        $states = $ads->pluck('state')->all();

        return [
            'job' => $this->jobBlock($job),
            'round' => $this->roundBlock($job),
            'ads' => $out,
            'counts' => EditingAds::counts(array_values(array_map(static fn (string $s): array => ['state' => $s], $states))),
            'ready_for_client' => $job->state === EditingJob::APPROVED,
            'can' => ['decide' => $isTeam && $reviewing],
        ] + ($isTeam && ClientAdReviewEnabled::active() ? ['client_batch' => self::clientBatch($job)] : []);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function revisions(Agency $agency, User $user, string $jobUlid): array
    {
        $job = $this->job($agency, $user, $jobUlid);
        $round = EditingRounds::latest($job);
        $ads = EditingAd::query()->withoutGlobalScopes()->where('job_id', $job->id)->where('state', '!=', EditingAd::RETIRED)->orderBy('position')->orderBy('id')->get();
        $viewer = Viewer::forUser($user, $agency->id);
        $sentBack = $round === null ? collect() : EditingAdDecision::query()->withoutGlobalScopes()->where('round_id', $round->id)
            ->where('decided_by_kind', EditingAdDecision::BY_AGENCY)->where('decision', EditingAdDecision::CHANGES_REQUESTED)->orderByDesc('id')->get()->groupBy('ad_id');
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('ad_id', $ads->pluck('id')->all())->where('status', EditingAdVersion::UPLOADED)->get()->keyBy('id');
        $people = $this->people($sentBack->flatten()->pluck('decided_by_user_id'));
        $open = $round !== null && $round->state === EditingRound::OPEN;
        $mayEdit = EditingAccess::isEditor($user) && $job->editor_user_id === $user->id;
        $clientReview = ClientAdReviewEnabled::active();

        $rows = [];
        $toFix = 0;
        $fixed = 0;
        foreach ($ads as $ad) {
            /** @var EditingAdDecision|null $decision */
            $decision = ($sentBack->get($ad->id) ?? collect())->first();
            // An ad of this round: sent back by a reviewer in it, or, while it is open, an ad the editor makes or has made in it (a new
            // hook's ad, tech-debt 150: `empty`, then `uploaded`). Once resubmitted, only the sent-back ads are named.
            $inRound = $decision !== null || ($open && in_array($ad->state, [EditingAd::EMPTY, EditingAd::UPLOADED], true));
            $decided = $decision === null ? null : $versions->get($decision->ad_version_id);
            $current = $ad->current_version_id === null ? null : $versions->get($ad->current_version_id);
            $isFixed = $inRound && $current !== null && ($decided === null || (int) $current->number > (int) $decided->number);
            if ($inRound) {
                $toFix++;
                $fixed += $isFixed ? 1 : 0;
            }
            $rows[] = [
                'id' => $ad->ulid,
                'position' => $ad->position,
                'code' => $ad->code,
                'state' => $ad->state,
                'in_round' => $inRound,
                'fixed' => $isFixed,
                'current_version' => $current === null ? null : ['id' => $current->ulid, 'number' => $current->number],
                'sent_back_version' => $decided === null ? null : ['id' => $decided->ulid, 'number' => $decided->number],
                'note' => $decision?->note,
                'decided_by' => $decision === null ? null : self::person($people, $decision->decided_by_user_id),
                'decided_at' => $decision?->created_at->toIso8601String(),
                'comments' => $decided === null ? [] : EditingComments::present(
                    EditingCommentScope::internal($viewer)->where('ad_version_id', $decided->id)->orderBy('at_ms')->orderBy('id')->get(), $user, $job, $ad,
                ),
            ];
            if ($clientReview) {
                // PL-8 Part 2 (plan §3.5 step 4): the brand's comments the agency sent with this round: "Client", no name, no id of a
                // person or a submission, no replies of the client conversation. Only with client ad review on (else the shape is PL-7's).
                // R.X.9, R.X.10: each with the editor's tick and the editor's own replies to the agency (internal rows under it).
                $asked = $round === null ? collect() : EditingCommentScope::visibleTo($viewer)
                    ->where('audience', EditingComment::CLIENT)->where('author_kind', EditingComment::BY_CLIENT)->where('round_id', $round->id)
                    ->where('ad_id', $ad->id)->whereNull('parent_id')->whereNull('deleted_at')->orderBy('at_ms')->orderBy('id')->get();
                $rows[array_key_last($rows)]['client_comments'] = self::clientComments($asked, $viewer, $user, $job, $ad, $versions);
            }
        }
        $openUpload = EditingAdVersion::query()->withoutGlobalScopes()->where('job_id', $job->id)->whereIn('status', EditingAdVersion::OPEN)->exists();

        return [
            'job' => $this->jobBlock($job),
            'round' => $this->roundBlock($job),
            'ads' => $rows,
            'fixed' => ['fixed' => $fixed, 'of' => $toFix],
            'can' => [
                'upload' => $mayEdit && $job->state === EditingJob::CHANGES_REQUESTED && $job->script_removed_at === null,
                'resubmit' => $mayEdit && $open && $job->state === EditingJob::CHANGES_REQUESTED && $toFix > 0 && $fixed === $toFix && ! $openUpload,
            ],
        ];
    }

    /**
     * The client's comments of one ad in a round: the fields of {@see EditingComments::present()} this page needs, and "Client" as the
     * author for every reader. Only the job's editor ticks and replies here; the team answers in the client conversation.
     *
     * @param  Collection<int, EditingComment>  $asked
     * @param  Collection<int, EditingAdVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private static function clientComments(Collection $asked, Viewer $viewer, User $user, EditingJob $job, EditingAd $ad, Collection $versions): array
    {
        if ($asked->isEmpty()) {
            return [];
        }
        $replies = EditingCommentScope::internal($viewer)->whereIn('parent_id', $asked->pluck('id')->all())->orderBy('id')->get();
        /** @var array<string, int> $versionOf */
        $versionOf = $asked->pluck('ad_version_id', 'ulid')->all();
        $editor = EditingAccess::isEditor($user);

        return array_map(static function (array $c) use ($versions, $versionOf, $editor): array {
            $v = $versions->get($versionOf[$c['id']] ?? 0);

            return [
                'id' => $c['id'], 'at_ms' => $c['at_ms'], 'body' => $c['body'], 'drawing' => $c['drawing'], 'author' => ['label' => 'Client'],
                'version' => ['id' => $v?->ulid, 'number' => $v?->number],
                'done' => $c['done'],
                'can' => ['tick' => $c['can']['tick'], 'reply' => $editor && $c['can']['reply']],
                'replies' => $c['replies'],
            ];
        }, EditingComments::present($asked->concat($replies), $user, $job, $ad));
    }

    /**
     * R.6.4 (F4): the batch that is with the client and holds this job's ads, for the agency team (an editor is never told of a batch).
     *
     * @return array{id: string, name: string}|null
     */
    private static function clientBatch(EditingJob $job): ?array
    {
        $b = ClientAdBatch::query()->withoutGlobalScopes()->where('state', ClientAdBatch::SENT)
            ->whereIn('id', ClientAdBatchItem::query()->withoutGlobalScopes()->select('batch_id')->where('job_id', $job->id)->whereNull('superseded_at'))
            ->orderByDesc('id')->first(['id', 'ulid', 'name']);

        return $b === null ? null : ['id' => $b->ulid, 'name' => $b->name];
    }

    /** @throws EditingRefused */
    private function job(Agency $agency, User $user, string $jobUlid): EditingJob
    {
        $job = (new EditingAssignments)->find($agency, $jobUlid);
        if (! EditingAccess::worksOn($user, $job)) {
            throw EditingRefused::notFound();
        }

        return EditingAds::ensure($job);
    }

    /** @return array<string, mixed> */
    private function jobBlock(EditingJob $job): array
    {
        $editor = $job->editor_user_id === null ? null : User::query()->find($job->editor_user_id, ['id', 'ulid', 'name']);

        return [
            'id' => $job->ulid,
            'state' => $job->state,
            'round' => $job->round,
            'revision' => $job->revision,
            'script_number' => (int) WaveScript::query()->withoutGlobalScopes()->whereKey($job->script_id)->value('number'),
            'creator' => ['name' => Creator::query()->withoutGlobalScopes()->whereKey($job->creator_id)->value('display_name')],
            'editor' => $editor === null ? null : ['id' => $editor->ulid, 'name' => $editor->name],
            'script_changed_at' => $job->script_changed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    private function roundBlock(EditingJob $job): ?array
    {
        $round = EditingRounds::latest($job);
        if ($round === null) {
            return null;
        }
        $by = $round->opened_by_user_id === null ? null : User::query()->find($round->opened_by_user_id, ['id', 'ulid', 'name']);

        return [
            'number' => $round->number, 'state' => $round->state, 'reason' => $round->reason, 'opened_at' => $round->opened_at->toIso8601String(),
            'opened_by' => $by === null ? null : ['id' => $by->ulid, 'name' => $by->name], 'resubmitted_at' => $round->resubmitted_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<int, User>
     */
    private function people(Collection $ids): Collection
    {
        return User::query()->whereIn('id', $ids->filter()->unique()->values()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
    }

    /**
     * @param  Collection<int, User>  $people
     * @return array{id: string, name: string}|null
     */
    private static function person(Collection $people, ?int $id): ?array
    {
        $u = $id === null ? null : $people->get($id);

        return $u === null ? null : ['id' => $u->ulid, 'name' => $u->name];
    }

    /**
     * @param  Collection<int, EditingAdDecision>  $rows
     * @param  Collection<int, EditingAdVersion>  $versions
     * @param  Collection<int, User>  $people
     * @param  Collection<int, EditingRound>  $rounds
     * @return list<array<string, mixed>>
     */
    private static function decisions(Collection $rows, Collection $versions, Collection $people, Collection $rounds): array
    {
        $clientReview = ClientAdReviewEnabled::active();

        return array_values($rows->map(static function (EditingAdDecision $d) use ($versions, $people, $rounds, $clientReview): array {
            $v = $versions->firstWhere('id', $d->ad_version_id);
            $round = $d->round_id === null ? null : $rounds->get($d->round_id);
            // R.6.17 (F17): the changes the client asked, which this person sent to the editor (the round they opened says so).
            $fromClient = $clientReview && $d->decision === EditingAdDecision::CHANGES_REQUESTED && $round?->reason === EditingRound::REASON_CLIENT;

            return [
                'id' => $d->ulid, 'decision' => $d->decision, 'version' => $v?->ulid, 'version_number' => $v?->number, 'note' => $d->note,
                'decided_by_kind' => $d->decided_by_kind, 'decided_by' => self::person($people, $d->decided_by_user_id),
                'round' => $round === null ? 0 : $round->number, 'created_at' => $d->created_at->toIso8601String(),
            ] + ($fromClient ? ['from_client' => true] : []);
        })->all());
    }
}
