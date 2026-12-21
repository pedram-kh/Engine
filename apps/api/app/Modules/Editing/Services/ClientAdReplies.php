<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientReplyRead;
use App\Modules\Portal\Services\ReplyReads;
use Illuminate\Database\Eloquent\Builder;

/**
 * Staging walk, part 3 (C14): the agency's replies in the client conversation of a sent ad, and whether this person has read them. Reads
 * through {@see EditingCommentScope} with the person as the viewer, so an internal comment or another brand's ad can never count. Numbers
 * only: never the text, never who at the agency wrote it.
 */
final class ClientAdReplies
{
    /**
     * @param  iterable<ClientAdBatchItem>  $items
     * @return array<int, array{count: int, unread: bool}> item id => its replies; an item without one has no entry
     */
    public static function of(ClientPerson $person, iterable $items): array
    {
        $ulids = [];
        foreach ($items as $i) {
            $ulids[$i->id] = $i->ulid;
        }
        if ($ulids === []) {
            return [];
        }
        $rows = self::replies($person)->whereIn('batch_item_id', array_keys($ulids))
            ->selectRaw('batch_item_id, count(*) as n, max(id) as newest')->groupBy('batch_item_id')->toBase()->get();
        $seen = ReplyReads::upTo($person, ClientReplyRead::AD_ITEM, array_values($ulids));
        $out = [];
        foreach ($rows as $r) {
            $id = (int) $r->batch_item_id;
            $out[$id] = ['count' => (int) $r->n, 'unread' => (int) $r->newest > ($seen[$ulids[$id]] ?? 0)];
        }

        return $out;
    }

    /**
     * The person has the ad's conversation open and this reply (the newest one on their screen) was in it.
     *
     * @return array{read: bool}
     *
     * @throws EditingRefused
     */
    public static function read(ClientPerson $person, ClientAdBatchItem $item, string $replyUlid): array
    {
        $id = self::replies($person)->where('batch_item_id', $item->id)->where('ulid', $replyUlid)->value('id') ?? throw EditingRefused::notFound();
        ReplyReads::mark($person, ClientReplyRead::AD_ITEM, $item->ulid, (int) $id);

        return ['read' => true];
    }

    /** @return Builder<EditingComment> */
    private static function replies(ClientPerson $person): Builder
    {
        return EditingCommentScope::visibleTo(Viewer::client($person))->where('audience', EditingComment::CLIENT)
            ->where('author_kind', EditingComment::BY_AGENCY)->whereNotNull('parent_id')->whereNull('deleted_at');
    }
}
