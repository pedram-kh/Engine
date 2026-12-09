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
 *  - editor: the internal conversation, and client-audience comments that were FORWARDED to them: submitted, written by the client, top
 *    level, and given a round by the agency's "Send to editor" (PL-8 Part 2). Never a reply of the client conversation, never a draft;
 *  - client person: client-audience comments only, and only on items of their OWN brand's batches that are `sent` (not withdrawn):
 *    submitted ones, every colleague's drafts (RQ3) and the agency's replies. Never an internal comment.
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
                $w->where('audience', EditingComment::INTERNAL)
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

    /** @param  array<string, mixed>  $attributes */
    public static function insert(array $attributes): EditingComment
    {
        return EditingComment::query()->create($attributes);
    }
}
