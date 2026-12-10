<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdSubmission;
use App\Modules\Portal\Models\ClientPerson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * PL-8 (plan §5): THE CLIENT'S WALL for ads. A person reaches only (a) batches of their OWN brand and agency that are `sent` (a withdrawn
 * batch is gone at once), (b) items of those batches (live or an earlier sending of the same batch), (c) only through the item: the
 * version is the item's `ad_version_id`, never the ad's current version, and there is no parameter for a version or an object key.
 * Every portal ad route resolves its ids here; a miss (foreign, withdrawn, missing, malformed) is null, which the controller turns into
 * the portal's ONE fixed 404.
 */
final class ClientAdWall
{
    /** @return Collection<int, ClientAdBatch> the person's brand's batches that are with the client, newest first */
    public static function batches(ClientPerson $person): Collection
    {
        return self::query($person)->orderByDesc('sent_at')->orderByDesc('id')->get();
    }

    public static function batch(ClientPerson $person, string $ulid): ?ClientAdBatch
    {
        return self::query($person)->where('ulid', $ulid)->first();
    }

    /** @return array{batch: ClientAdBatch, item: ClientAdBatchItem}|null */
    public static function item(ClientPerson $person, string $ulid): ?array
    {
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->where('agency_id', $person->agency_id)->where('ulid', $ulid)->first();
        $batch = $item === null ? null : self::query($person)->whereKey($item->batch_id)->first();

        return $item === null || $batch === null ? null : ['batch' => $batch, 'item' => $item];
    }

    /** Was the batch's CURRENT sending submitted by the brand? */
    public static function submitted(ClientAdBatch $batch): bool
    {
        return ClientAdSubmission::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->where('send_number', $batch->send_count)->exists();
    }

    /**
     * PL-8 Part 2 (plan §R.6 choice 2): the items of the batch's CURRENT sending: live (not superseded) and sent with the batch's
     * `send_count`. An unchanged ad carried over by "send again" stays live with its earlier sending number and its earlier client
     * decision; it is not part of the current sending, and the brand neither decides nor comments on it again.
     *
     * @return Collection<int, ClientAdBatchItem>
     */
    public static function currentItems(ClientAdBatch $batch): Collection
    {
        return ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereNull('superseded_at')
            ->where('send_number', $batch->send_count)->orderBy('job_id')->orderBy('id')->get();
    }

    /** Is this (live) item part of the batch's current sending? */
    public static function inSending(ClientAdBatch $batch, ClientAdBatchItem $item): bool
    {
        return $item->superseded_at === null && $item->send_number === $batch->send_count;
    }

    /** @return Builder<ClientAdBatch> */
    private static function query(ClientPerson $person): Builder
    {
        return ClientAdBatch::query()->withoutGlobalScopes()
            ->where('agency_id', $person->agency_id)
            ->where('brand_id', $person->brand_id)
            ->where('state', ClientAdBatch::SENT);
    }
}
