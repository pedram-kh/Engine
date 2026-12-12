<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAdDecision;
use Illuminate\Support\Collection;

/**
 * PL-8 Part 2 (plan §3.5 step 6, §3.1 "the library has no table", RQ8): what the brand APPROVED, read from the submitted client decision
 * rows. A client decision belongs to an item by (its submission's batch, the ad, the version sent): "send again" makes a new item only for
 * a NEWER version, so within a batch those three name one item.
 *
 *  - an item is client-approved when its newest client decision is `approved`;
 *  - an ad is client-approved when its NEWEST sent item (the live item of a batch that is with the client) is client-approved;
 *  - the library holds, per ad of a brand, the newest client-approved item of a batch that is with the client (a withdrawn batch is
 *    gone for everyone, as on the client's wall);
 *  - a library entry is downloadable by a client person only if a batch in which that ad was client-approved has downloads on (RQ8).
 */
final class ClientAdApprovals
{
    /**
     * The newest client decision word per item.
     *
     * @param  iterable<ClientAdBatchItem>  $items
     * @return array<int, string> item id => `approved` | `changes_requested` (no entry: never decided by a Submit)
     */
    public static function decisions(iterable $items): array
    {
        $byKey = [];
        $adIds = [];
        foreach ($items as $i) {
            $byKey[$i->batch_id.':'.$i->ad_id.':'.$i->ad_version_id] = $i->id;
            $adIds[$i->ad_id] = true;
        }
        if ($byKey === []) {
            return [];
        }
        $rows = EditingAdDecision::query()->withoutGlobalScopes()
            ->join('client_ad_submissions', 'client_ad_submissions.id', '=', 'editing_ad_decisions.client_submission_id')
            ->where('editing_ad_decisions.decided_by_kind', EditingAdDecision::BY_CLIENT)
            ->whereIn('editing_ad_decisions.ad_id', array_keys($adIds))
            ->orderBy('editing_ad_decisions.id')
            ->get(['editing_ad_decisions.ad_id', 'editing_ad_decisions.ad_version_id', 'editing_ad_decisions.decision', 'client_ad_submissions.batch_id']);
        $out = [];
        foreach ($rows as $r) {
            $key = $r->getAttribute('batch_id').':'.$r->ad_id.':'.$r->ad_version_id;
            if (isset($byKey[$key])) {
                $out[$byKey[$key]] = $r->decision;   // ordered by id: the newest wins
            }
        }

        return $out;
    }

    /**
     * The ads among these that are client-approved (their live item in a batch that is with the client has an approved decision).
     *
     * @param  list<int>  $adIds
     * @return list<int>
     */
    public static function approvedAds(array $adIds): array
    {
        if ($adIds === []) {
            return [];
        }
        $live = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('client_ad_batch_items.ad_id', $adIds)->whereNull('client_ad_batch_items.superseded_at')
            ->join('client_ad_batches', 'client_ad_batches.id', '=', 'client_ad_batch_items.batch_id')->where('client_ad_batches.state', ClientAdBatch::SENT)
            ->get(['client_ad_batch_items.*']);
        $words = self::decisions($live);
        $out = [];
        foreach ($live as $i) {
            if (($words[$i->id] ?? null) === EditingAdDecision::APPROVED) {
                $out[] = $i->ad_id;
            }
        }
        sort($out);

        return array_values(array_unique($out));
    }

    /**
     * The library of a brand: per ad, the newest client-approved item of a batch that is with the client. Each entry carries whether a
     * client person may download it (RQ8: an approved item of that ad in a batch with downloads on).
     *
     * The order shown to people (wave, creator, hook) is {@see ClientAdLibrary}'s.
     *
     * @return Collection<int, array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}> keyed by ad id, newest first
     */
    public static function library(int $agencyId, int $brandId, ?int $waveId = null): Collection
    {
        $batches = ClientAdBatch::query()->withoutGlobalScopes()->where('agency_id', $agencyId)->where('brand_id', $brandId)->where('state', ClientAdBatch::SENT)
            ->when($waveId !== null, static fn ($q) => $q->where('wave_id', $waveId))->get()->keyBy('id');
        $items = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('batch_id', $batches->keys()->all())->orderBy('id')->get();
        $words = self::decisions($items);
        $approved = $items->filter(static fn (ClientAdBatchItem $i): bool => ($words[$i->id] ?? null) === EditingAdDecision::APPROVED);
        $switch = [];
        foreach ($approved as $i) {
            $switch[$i->ad_id] = ($switch[$i->ad_id] ?? false) || (bool) $batches->get($i->batch_id)?->downloads_enabled;
        }
        $out = [];
        foreach ($approved as $i) {   // ordered by id: the newest approved item of each ad wins
            $out[$i->ad_id] = ['item' => $i, 'batch' => $batches->get($i->batch_id), 'downloadable' => $switch[$i->ad_id]];
        }
        uasort($out, static fn (array $a, array $b): int => $b['item']->id <=> $a['item']->id);

        /** @var Collection<int, array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}> */
        return collect($out);
    }
}
