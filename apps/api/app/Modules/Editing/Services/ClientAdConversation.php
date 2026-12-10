<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PL-8 (plan §3.3, §4.2): the CLIENT conversation of one sent item, as a brand's person reads and writes it in the portal.
 *
 * Reads go through {@see EditingCommentScope::clientOf()} with the person as the viewer (their brand's live batches, client audience only).
 * A person writes a time-pinned comment (with an optional drawing) or a reply (one level, text only) on the item's SENT version; they
 * edit and delete their own comments only while they are DRAFTS (not yet submitted: `comment.submitted` otherwise). Writes are refused
 * once the batch's current sending was submitted (`comment.batch_submitted`) and on an item that was sent again (`item.superseded`).
 * Locks: the batch row FOR SHARE (Submit takes it FOR UPDATE, PL-8 Part 2), then the comment. Limits: text 1 to 2000, the time inside the
 * version, the PL-7 cap of 1000 rows per version and 500 a day per person; the route's `portal-comments` limit (30 a minute).
 *
 * Names: a client author by their name (NULL once deleted: "a former client contact"); an agency author as first name and agency name
 * ("Jess · Catalyst", PL-5.1 ruling 13). The editor never writes here and is never named. Audit rows: ids, lengths, counts and the
 * `audience` word, with the person as the actor; never the text or the drawing.
 */
final class ClientAdConversation
{
    public const int DAY_CAP = 500;

    /** @return array{comments: list<array<string, mixed>>} */
    public function list(ClientPerson $person, ClientAdBatch $batch, ClientAdBatchItem $item): array
    {
        $rows = EditingCommentScope::clientOf(Viewer::client($person), $item->id)->orderBy('at_ms')->orderBy('id')->get();

        return ['comments' => self::present($rows, $person, $batch, $item)];
    }

    /**
     * @return array<string, mixed> the comment, plus `created`
     *
     * @throws EditingRefused
     */
    public function post(ClientPerson $person, ClientAdBatchItem $found, int $atMs, string $body, mixed $drawing, string $requestId): array
    {
        $text = self::clean($body);
        $shapes = EditingDrawing::normalise($drawing);
        if ($atMs < 0) {
            throw new EditingRefused(EditingRefused::TIME_OUTSIDE, 'Pick a time inside the video.', 422, ['field' => 'at_ms']);
        }
        $viewer = Viewer::client($person);

        return DB::transaction(function () use ($person, $found, $atMs, $text, $shapes, $requestId, $viewer): array {
            [$batch, $item] = $this->open($person, $found);
            $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->firstOrFail();
            $same = EditingCommentScope::clientOf($viewer, $item->id)->where('ad_version_id', $v->id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_client_person_id !== $person->id || $same->parent_id !== null) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the comment again.', 422);
                }

                return self::one($same, $person, $batch, $item) + ['created' => false];
            }
            if (EditingCommentScope::requestTaken($v->id, $requestId)) {
                throw new EditingRefused(EditingRefused::INVALID, 'Send the comment again.', 422);
            }
            $limit = $v->reported_duration_ms === null ? EditingComments::MAX_AT_MS : $v->reported_duration_ms + EditingComments::END_SLACK_MS;
            if ($atMs > $limit) {
                throw new EditingRefused(EditingRefused::TIME_OUTSIDE, 'Pick a time inside the video.', 422, ['field' => 'at_ms', 'max_ms' => $limit]);
            }
            $this->assertRoom($person, $v->id);
            $c = EditingCommentScope::insert([
                'agency_id' => $item->agency_id, 'job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $v->id, 'round_id' => null,
                'author_kind' => EditingComment::BY_CLIENT, 'author_client_person_id' => $person->id, 'at_ms' => $atMs, 'body' => $text, 'drawing' => $shapes,
                'request_id' => $requestId, 'audience' => EditingComment::CLIENT, 'batch_item_id' => $item->id,
            ]);
            Audit::log(
                action: AuditAction::EditingCommentAdded,
                actor: $person,
                actorType: 'client_person',
                subject: $c,
                metadata: ['job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $v->id, 'comment_id' => $c->id, 'item_id' => $item->id, 'at_ms' => $atMs, 'body_length' => mb_strlen($text), 'shape_count' => EditingDrawing::shapeCount($shapes), 'audience' => EditingComment::CLIENT],
                agencyId: $item->agency_id,
            );

            return self::one($c, $person, $batch, $item) + ['created' => true];
        });
    }

    /**
     * A reply under a top-level comment of the client conversation (one level, text only).
     *
     * @return array<string, mixed> the reply, plus `created`
     *
     * @throws EditingRefused
     */
    public function reply(ClientPerson $person, string $commentUlid, string $body, string $requestId): array
    {
        $viewer = Viewer::client($person);
        $found = EditingCommentScope::visibleTo($viewer)->where('audience', EditingComment::CLIENT)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        if ($found->deleted_at !== null) {
            throw EditingRefused::notFound();
        }
        if ($found->parent_id !== null) {
            throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'Reply to the comment itself.', 422);
        }
        $text = self::clean($body);
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey((int) $found->batch_item_id)->firstOrFail();

        return DB::transaction(function () use ($person, $item, $found, $text, $requestId, $viewer): array {
            [$batch, $item] = $this->open($person, $item);
            $parent = EditingCommentScope::clientOf($viewer, $item->id)->whereKey($found->id)->lockForUpdate()->first() ?? throw EditingRefused::notFound();
            $same = EditingCommentScope::clientOf($viewer, $item->id)->where('ad_version_id', $parent->ad_version_id)->where('request_id', $requestId)->first();
            if ($same !== null) {
                if ($same->author_client_person_id !== $person->id || $same->parent_id !== $parent->id) {
                    throw new EditingRefused(EditingRefused::INVALID, 'Send the reply again.', 422);
                }

                return self::one($same, $person, $batch, $item) + ['created' => false];
            }
            if (EditingCommentScope::requestTaken($parent->ad_version_id, $requestId)) {
                throw new EditingRefused(EditingRefused::INVALID, 'Send the reply again.', 422);
            }
            if ($parent->deleted_at !== null) {
                throw EditingRefused::notFound();
            }
            $this->assertRoom($person, $parent->ad_version_id);
            $r = EditingCommentScope::insert([
                'agency_id' => $item->agency_id, 'job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $parent->ad_version_id, 'round_id' => null,
                'parent_id' => $parent->id, 'author_kind' => EditingComment::BY_CLIENT, 'author_client_person_id' => $person->id, 'at_ms' => $parent->at_ms,
                'body' => $text, 'drawing' => null, 'request_id' => $requestId, 'audience' => EditingComment::CLIENT, 'batch_item_id' => $item->id,
            ]);
            Audit::log(
                action: AuditAction::EditingCommentReplied,
                actor: $person,
                actorType: 'client_person',
                subject: $r,
                metadata: ['job_id' => $item->job_id, 'ad_id' => $item->ad_id, 'ad_version_id' => $parent->ad_version_id, 'comment_id' => $r->id, 'parent_comment_id' => $parent->id, 'item_id' => $item->id, 'body_length' => mb_strlen($text), 'audience' => EditingComment::CLIENT],
                agencyId: $item->agency_id,
            );

            return self::one($r, $person, $batch, $item) + ['created' => true];
        });
    }

    /**
     * The author changes the text (and a comment's drawing) of their own DRAFT.
     *
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    public function edit(ClientPerson $person, string $commentUlid, string $body, mixed $drawing): array
    {
        $text = self::clean($body);
        $shapes = EditingDrawing::normalise($drawing);

        return $this->own($person, $commentUlid, function (EditingComment $c, ClientAdBatch $batch, ClientAdBatchItem $item) use ($person, $text, $shapes): array {
            if ($c->parent_id !== null && $shapes !== null) {
                throw new EditingRefused(EditingRefused::REPLY_NOT_ALLOWED, 'A reply has no drawing.', 422);
            }
            $c->forceFill(['body' => $text, 'drawing' => $shapes, 'edited_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingCommentEdited, actor: $person, actorType: 'client_person', subject: $c, metadata: ['job_id' => $c->job_id, 'comment_id' => $c->id, 'body_length' => mb_strlen($text), 'shape_count' => EditingDrawing::shapeCount($shapes), 'audience' => EditingComment::CLIENT], agencyId: $c->agency_id);

            return self::one($c, $person, $batch, $item);
        });
    }

    /** The author removes their own DRAFT: the row stays in its place with no text and no drawing. @throws EditingRefused */
    public function delete(ClientPerson $person, string $commentUlid): void
    {
        $this->own($person, $commentUlid, function (EditingComment $c) use ($person): array {
            $c->forceFill(['body' => null, 'drawing' => null, 'deleted_at' => Carbon::now()])->save();
            Audit::log(action: AuditAction::EditingCommentRemoved, actor: $person, actorType: 'client_person', subject: $c, metadata: ['job_id' => $c->job_id, 'comment_id' => $c->id, 'audience' => EditingComment::CLIENT], agencyId: $c->agency_id);

            return [];
        });
    }

    /**
     * The client view of comments: top-level comments in time order, each with its replies.
     *
     * @param  Collection<int, EditingComment>  $rows
     * @return list<array<string, mixed>>
     */
    public static function present(Collection $rows, ClientPerson $person, ClientAdBatch $batch, ClientAdBatchItem $item): array
    {
        $names = self::names($rows, $batch);
        $open = ClientAdWall::inSending($batch, $item) && ! ClientAdWall::submitted($batch);
        $replies = $rows->filter(static fn (EditingComment $c): bool => $c->parent_id !== null)->sortBy('id')->groupBy('parent_id');
        $out = [];
        foreach ($rows->filter(static fn (EditingComment $c): bool => $c->parent_id === null) as $c) {
            $out[] = self::row($c, $person, $names, $open) + [
                'at_ms' => $c->at_ms,
                'drawing' => $c->drawing,
                'replies' => array_values(array_map(static fn (EditingComment $r): array => self::row($r, $person, $names, $open), ($replies->get($c->id) ?? collect())->all())),
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> one comment or reply for the person */
    private static function one(EditingComment $c, ClientPerson $person, ClientAdBatch $batch, ClientAdBatchItem $item): array
    {
        $open = ClientAdWall::inSending($batch, $item) && ! ClientAdWall::submitted($batch);
        $row = self::row($c, $person, self::names(collect([$c]), $batch), $open);

        return $c->parent_id === null ? $row + ['at_ms' => $c->at_ms, 'drawing' => $c->drawing, 'replies' => []] : $row;
    }

    /**
     * @param  array{client: array<int, string>, agency: array<int, string>, agency_name: string}  $names
     * @return array<string, mixed>
     */
    private static function row(EditingComment $c, ClientPerson $person, array $names, bool $open): array
    {
        $isClient = $c->author_kind === EditingComment::BY_CLIENT;
        $mine = $isClient && $c->author_client_person_id === $person->id && $c->deleted_at === null;
        $draft = $isClient && $c->client_submission_id === null;

        return [
            'id' => $c->ulid,
            'body' => $c->body,
            'removed' => $c->deleted_at !== null,
            'draft' => $draft,
            'author' => $isClient
                ? ['kind' => 'client', 'name' => $c->author_client_person_id === null ? null : ($names['client'][$c->author_client_person_id] ?? null)]
                : ['kind' => 'agency', 'name' => self::agencyLabel($c->author_user_id === null ? null : ($names['agency'][$c->author_user_id] ?? null), $names['agency_name'])],
            'mine' => $mine,
            'edited_at' => $c->edited_at?->toIso8601String(),
            'created_at' => $c->created_at->toIso8601String(),
            'can' => [
                'edit' => $mine && $draft && $open, 'delete' => $mine && $draft && $open,
                'reply' => $open && $c->parent_id === null && $c->deleted_at === null,
            ],
        ];
    }

    /** "Jess · Catalyst": the first name and the agency's name; the agency's name alone once the account is gone. */
    private static function agencyLabel(?string $userName, string $agencyName): string
    {
        $first = $userName === null ? '' : trim((string) strtok(trim($userName), ' '));

        return $first === '' ? $agencyName : $first.' · '.$agencyName;
    }

    /**
     * @param  Collection<int, EditingComment>  $rows
     * @return array{client: array<int, string>, agency: array<int, string>, agency_name: string}
     */
    private static function names(Collection $rows, ClientAdBatch $batch): array
    {
        /** @var array<int, string> $client */
        $client = ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('author_client_person_id')->filter()->unique()->all())->pluck('name', 'id')->all();
        /** @var array<int, string> $agency */
        $agency = User::query()->whereIn('id', $rows->where('author_kind', EditingComment::BY_AGENCY)->pluck('author_user_id')->filter()->unique()->all())->pluck('name', 'id')->all();

        return ['client' => $client, 'agency' => $agency, 'agency_name' => (string) Agency::query()->withoutGlobalScopes()->whereKey($batch->agency_id)->value('name')];
    }

    /**
     * Inside a transaction: the batch row FOR SHARE, the wall again (still sent, still the person's brand), the item still the live one,
     * and the current sending not submitted.
     *
     * @return array{0: ClientAdBatch, 1: ClientAdBatchItem}
     *
     * @throws EditingRefused
     */
    private function open(ClientPerson $person, ClientAdBatchItem $found): array
    {
        $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($found->batch_id)->sharedLock()->first();
        if ($batch === null || $batch->state !== ClientAdBatch::SENT || $batch->brand_id !== $person->brand_id || $batch->agency_id !== $person->agency_id) {
            throw EditingRefused::notFound();
        }
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($found->id)->firstOrFail();
        if ($item->superseded_at !== null) {
            throw new EditingRefused(EditingRefused::ITEM_SUPERSEDED, 'A newer version of this ad was sent. Comment on that one.', 409);
        }
        if (ClientAdWall::submitted($batch)) {
            throw new EditingRefused(EditingRefused::COMMENT_BATCH_SUBMITTED, 'Your feedback on this batch was sent. You can comment again when the agency sends the next version.', 409);
        }
        if (! ClientAdWall::inSending($batch, $item)) {
            // PL-8 Part 2: an unchanged ad carried over by "send again": its conversation was sent with the earlier decision.
            throw new EditingRefused(EditingRefused::ITEM_NOT_IN_SENDING, 'You already sent your feedback on this ad.', 409);
        }

        return [$batch, $item];
    }

    /**
     * The author's own live comment of the client conversation, while it is a draft, under the batch (FOR SHARE) and comment locks.
     *
     * @param  callable(EditingComment, ClientAdBatch, ClientAdBatchItem): array<string, mixed>  $act
     * @return array<string, mixed>
     *
     * @throws EditingRefused
     */
    private function own(ClientPerson $person, string $commentUlid, callable $act): array
    {
        $viewer = Viewer::client($person);
        $found = EditingCommentScope::visibleTo($viewer)->where('audience', EditingComment::CLIENT)->where('ulid', $commentUlid)->first() ?? throw EditingRefused::notFound();
        if ($found->author_kind !== EditingComment::BY_CLIENT || $found->author_client_person_id !== $person->id || $found->deleted_at !== null) {
            throw EditingRefused::notFound();
        }
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey((int) $found->batch_item_id)->firstOrFail();

        return DB::transaction(function () use ($person, $item, $found, $act, $viewer): array {
            $batch = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($item->batch_id)->sharedLock()->first();
            if ($batch === null || $batch->state !== ClientAdBatch::SENT || $batch->brand_id !== $person->brand_id) {
                throw EditingRefused::notFound();
            }
            $c = EditingCommentScope::clientOf($viewer, $item->id)->whereKey($found->id)->lockForUpdate()->first() ?? throw EditingRefused::notFound();
            if ($c->author_client_person_id !== $person->id || $c->deleted_at !== null) {
                throw EditingRefused::notFound();
            }
            if ($c->client_submission_id !== null) {
                throw new EditingRefused(EditingRefused::COMMENT_SUBMITTED, 'This comment was already sent to the agency.', 409);
            }

            return $act($c, $batch, ClientAdBatchItem::query()->withoutGlobalScopes()->whereKey($item->id)->firstOrFail());
        });
    }

    /** @throws EditingRefused */
    private function assertRoom(ClientPerson $person, int $versionId): void
    {
        if (EditingCommentScope::countOnVersion($versionId) >= EditingComments::MAX_PER_VERSION) {
            throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'This ad has as many comments as it can hold.', 422);
        }
        if (EditingCommentScope::countByClientPersonSince($person->id, Carbon::now()->subDay()) >= self::DAY_CAP) {
            throw new EditingRefused(EditingRefused::LIMIT_REACHED, 'You have written as many comments as you can today.', 429);
        }
    }

    /** @throws EditingRefused */
    private static function clean(string $body): string
    {
        $text = EditingAssignments::plain($body);
        if ($text === null || mb_strlen($text) > EditingComments::MAX_LENGTH) {
            throw new EditingRefused(EditingRefused::INVALID, 'A comment is 1 to 2000 characters.', 422, ['field' => 'body']);
        }

        return $text;
    }
}
