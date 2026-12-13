<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\EditingComment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * PL-8 (plan §3.3): THE ONE PLACE that reads `editing_comments`. Every read of a comment, a reply, a count or a row to lock goes through
 * here with a {@see Viewer}; `EditingCommentScopeArchitectureTest` fails if any other code under `app/` names the table or queries the
 * model. Writes insert through {@see insert()}.
 *
 * Who reads what (the audience is held in `editing_comments.audience`):
 *  - agency team: the internal conversation, and client-audience comments that are SUBMITTED or written by the agency (a reply in the
 *    client conversation); a client DRAFT never;
 *  - editor: the internal conversation except comments HELD for a client submission that is not yet sent to them (R.6.2), and client-audience comments that were FORWARDED to them: submitted, written by the client, top
 *    level, and given a round by the agency's "Send to editor" (PL-8 Part 2). Never a reply of the client conversation, never a draft;
 *  - client person: client-audience comments only, and only on items of their OWN brand's batches that are `sent` (not withdrawn):
 *    submitted ones, every colleague's drafts (RQ3) and the agency's replies. Never an internal comment.
 * A reply has its OWN audience, which is what these rules read, never its parent's. It is the parent's, with one exception (walk ruling
 * R.X.10 of 2026-12-13): the editor's reply under a client's comment is `internal`, and so is the team's answer to it (R.X.19). So the
 * agency and the editor read them, and the client's rule, which asks for the client audience, does not.
 * Every rule also pins the viewer's agency. Which JOB an agency user or an editor may open stays with the PL-7 services (`worksOn`).
 */
final class EditingCommentScope
{
    /**
     * Every comment the viewer may read.
     *
     * @return Builder<EditingComment>
     */
    public static function visibleTo(Viewer $viewer): Builder
    {
        $q = EditingComment::query()->withoutGlobalScopes()->where('editing_comments.agency_id', $viewer->agencyId);

        return match ($viewer->kind) {
            Viewer::AGENCY => $q->where(static function (Builder $w): void {
                $w->where('audience', EditingComment::INTERNAL)
                    ->orWhere(static function (Builder $c): void {
                        $c->where('audience', EditingComment::CLIENT)
                            ->where(static fn (Builder $s) => $s->whereNotNull('client_submission_id')->orWhere('author_kind', EditingComment::BY_AGENCY));
                    });
            }),
            Viewer::EDITOR => $q->where(static function (Builder $w): void {
                $w->where(static fn (Builder $i) => $i->where('audience', EditingComment::INTERNAL)->whereNull('held_submission_id'))
                    ->orWhere(static function (Builder $c): void {
                        $c->where('audience', EditingComment::CLIENT)->whereNotNull('client_submission_id')->whereNotNull('round_id')
                            ->where('author_kind', EditingComment::BY_CLIENT)->whereNull('parent_id');
                    });
            }),
            Viewer::CLIENT => $q->where('audience', EditingComment::CLIENT)
                ->whereIn('batch_item_id', static function (QueryBuilder $items) use ($viewer): void {
                    $items->select('client_ad_batch_items.id')->from('client_ad_batch_items')
                        ->join('client_ad_batches', 'client_ad_batches.id', '=', 'client_ad_batch_items.batch_id')
                        ->where('client_ad_batches.agency_id', $viewer->agencyId)
                        ->where('client_ad_batches.brand_id', (int) $viewer->brandId)
                        ->where('client_ad_batches.state', ClientAdBatch::SENT);
                }),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /**
     * The internal conversation (agency and editor) as the viewer may read it: what every PL-7 page shows. A client viewer reads nothing.
     *
     * @return Builder<EditingComment>
     */
    public static function internal(Viewer $viewer): Builder
    {
        return self::visibleTo($viewer)->where('audience', EditingComment::INTERNAL);
    }

    /**
     * The client conversation of one sent item, as the viewer may read it.
     *
     * @return Builder<EditingComment>
     */
    public static function clientOf(Viewer $viewer, int $itemId): Builder
    {
        return self::visibleTo($viewer)->where('audience', EditingComment::CLIENT)->where('batch_item_id', $itemId);
    }

    /**
     * Is this request id already used on this version, in ANY conversation? An answer of yes or no only (the unique index spans every
     * audience, so a write must not collide with a row its author cannot see); never a row.
     */
    public static function requestTaken(int $versionId, string $requestId): bool
    {
        return EditingComment::query()->withoutGlobalScopes()->where('ad_version_id', $versionId)->where('request_id', $requestId)->exists();
    }

    /**
     * How many rows hang on this version, in every conversation: the PL-7 cap of 1000 is a cap on rows. A number only; never a row.
     */
    public static function countOnVersion(int $versionId): int
    {
        return EditingComment::query()->withoutGlobalScopes()->where('ad_version_id', $versionId)->count();
    }

    /** How many comments and replies this client person wrote since then, in every conversation (the day cap). A number only. */
    public static function countByClientPersonSince(int $personId, \DateTimeInterface $since): int
    {
        return EditingComment::query()->withoutGlobalScopes()->where('author_client_person_id', $personId)->where('created_at', '>=', $since)->count();
    }

    /**
     * PL-8, RQ14: when a client person is DELETED, their unsubmitted draft comments go. A draft with replies under it (a colleague's) is
     * emptied in place instead (no text, no drawing, removed), so the replies keep their place; the person column of what stays becomes
     * NULL with the person row (`nullOnDelete`). Submitted comments are not touched (they follow the PL-7 erasure rule). Returns the
     * number of rows deleted and emptied.
     */
    public static function forgetClientDrafts(int $personId): int
    {
        $drafts = EditingComment::query()->withoutGlobalScopes()->where('author_kind', EditingComment::BY_CLIENT)
            ->where('author_client_person_id', $personId)->whereNull('client_submission_id');
        $parents = EditingComment::query()->withoutGlobalScopes()->whereNotNull('parent_id')->whereIn('parent_id', (clone $drafts)->select('id'))->pluck('parent_id')->unique()->all();
        $emptied = $parents === [] ? 0 : EditingComment::query()->withoutGlobalScopes()->whereIn('id', $parents)
            ->update(['body' => null, 'drawing' => null, 'deleted_at' => now()]);
        $deleted = (clone $drafts)->whereNotIn('id', $parents)->delete();

        return $emptied + (int) $deleted;
    }

    /**
     * PL-8 Part 2, Submit (plan §3.5 step 1): every client DRAFT of these items (the brand's comments and replies, removed ones too, so
     * a thread keeps its shape) becomes part of the submission. Called under the batch lock. Returns the number of LIVE comments and
     * replies submitted (the submission's `comment_count`).
     *
     * @param  list<int>  $itemIds
     */
    public static function submitDrafts(int $submissionId, array $itemIds): int
    {
        if ($itemIds === []) {
            return 0;
        }
        $drafts = EditingComment::query()->withoutGlobalScopes()->where('audience', EditingComment::CLIENT)->where('author_kind', EditingComment::BY_CLIENT)
            ->whereIn('batch_item_id', $itemIds)->whereNull('client_submission_id');
        $live = (clone $drafts)->whereNull('deleted_at')->count();
        $drafts->update(['client_submission_id' => $submissionId]);

        return $live;
    }

    /**
     * PL-8 Part 2, "Send to editor" (plan §3.5 step 3): the brand's submitted TOP-LEVEL comments on these ads in this submission get the
     * round, which is what lets the editor read them (labelled "Client"). Replies of the client conversation stay with the agency.
     * R.6.2: the agency's internal comments held for this submission are released into the same round. Returns the brand's comments sent.
     *
     * @param  list<int>  $adIds
     */
    public static function forwardToRound(int $submissionId, array $adIds, int $roundId): int
    {
        EditingComment::query()->withoutGlobalScopes()->where('audience', EditingComment::INTERNAL)->where('held_submission_id', $submissionId)->whereIn('ad_id', $adIds)
            ->update(['round_id' => $roundId, 'held_submission_id' => null]);

        return EditingComment::query()->withoutGlobalScopes()->where('audience', EditingComment::CLIENT)->where('author_kind', EditingComment::BY_CLIENT)
            ->where('client_submission_id', $submissionId)->whereIn('ad_id', $adIds)->whereNull('parent_id')->whereNull('round_id')->whereNull('deleted_at')
            ->update(['round_id' => $roundId]);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function insert(array $attributes): EditingComment
    {
        return EditingComment::query()->create($attributes);
    }
}
