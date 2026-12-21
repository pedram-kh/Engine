<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\ClientAdDraft;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingComment;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Editing\Progress\WaveAdsApproved;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Models\WaveScriptVersion;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Collection;

/**
 * PL-8 (plan §4.2): what a brand's person READS of the ads sent to them. Every answer is built from items that passed {@see ClientAdWall}
 * (the caller resolved them) and from the item's SENT version only. An allow-list of fields: a label, the version NUMBER and its
 * reported facts, the creator's display name ("a former creator" as NULL once erased), the agency's name, the brand's drafts and
 * client-conversation counts. Never an ulid of a version, an ad, a job, an editor or a user; never an object key, a file name, an
 * internal comment, the job's notes or messages, or the editor's name.
 */
final class ClientAdPortalReader
{
    /** @return array{batches: list<array<string, mixed>>, approved_waves: list<array<string, mixed>>} */
    public function batches(ClientPerson $person): array
    {
        $batches = ClientAdWall::batches($person);
        $counts = ClientAdBatchItem::query()->withoutGlobalScopes()->whereIn('batch_id', $batches->pluck('id')->all())->whereNull('superseded_at')
            ->whereNotIn('ad_id', ClientAdWall::retiredAds())   // R.5.14: a retired ad's item does not count
            ->selectRaw('batch_id, count(*) as n, count(distinct job_id) as j')->groupBy('batch_id')->get()->keyBy('batch_id');
        $waves = Wave::query()->withoutGlobalScopes()->whereIn('id', $batches->pluck('wave_id')->unique()->all())->pluck('name', 'id');
        // R.6.10 (F10): a word per batch; the ones that wait for the brand come first, each group newest first as before.
        $status = ClientAdBatchProgress::forClient($batches);
        $waiting = static fn (ClientAdBatch $b): bool => in_array($status[$b->id], [ClientAdBatchProgress::TO_REVIEW, ClientAdBatchProgress::NEW_VERSION], true);
        $batches = $batches->filter($waiting)->concat($batches->reject($waiting))->values();

        return ['batches' => array_values($batches->map(static fn (ClientAdBatch $b): array => [
            'id' => $b->ulid,
            'name' => $b->name,
            'wave' => ['name' => $waves[$b->wave_id] ?? null],
            'status' => $status[$b->id],
            'sent_at' => $b->sent_at->toIso8601String(),
            'send_number' => $b->send_count,
            'item_count' => (int) ($counts->get($b->id)->n ?? 0),
            'creator_count' => (int) ($counts->get($b->id)->j ?? 0),
        ])->all()), 'approved_waves' => $this->approvedWaves($person, $batches)];
    }

    /** @return array<string, mixed> */
    public function overview(ClientPerson $person, ClientAdBatch $batch): array
    {
        $items = $this->liveItems($batch);
        $facts = $this->facts($person, $items);
        $submitted = ClientAdWall::submitted($batch);
        // The current sending (RQ7, Submit). The shown counts read the whole batch (R.5.21, below; replaces plan §R.6 choice 2 for them).
        $current = $items->filter(static fn (ClientAdBatchItem $i): bool => ClientAdWall::inSending($batch, $i));
        $creators = [];
        foreach ($items as $i) {
            $key = $facts['folder'][$i->id];
            $creators[$key] ??= ['id' => $key, 'name' => $facts['creator'][$i->id], 'market' => $facts['market'][$i->id], 'item_count' => 0, 'decided_count' => 0, 'unread_replies' => 0];
            $creators[$key]['item_count']++;
            $creators[$key]['unread_replies'] += ($facts['replies'][$i->id]['unread'] ?? false) ? 1 : 0;
            $creators[$key]['decided_count'] += isset($facts['drafts'][$i->id]) || isset($facts['decisions'][$i->id]) ? 1 : 0;
        }
        // RQ7: Submit needs a decision on every ad of the CURRENT sending only.
        $drafts = array_intersect_key($facts['drafts'], $current->keyBy('id')->all());
        $decidedNow = count($drafts);
        // R.5.21 (2026-12-10): every total shown to a person counts the WHOLE batch. An ad carried over by "send again" keeps the
        // decision the brand sent and counts as approved (or changes requested); an ad of the current sending counts by its draft.
        $all = ['approved' => 0, 'changes' => 0];
        foreach ($items as $i) {
            $d = isset($facts['drafts'][$i->id]) ? $facts['drafts'][$i->id]->decision : ($facts['decisions'][$i->id] ?? null);
            if ($d === ClientAdDraft::APPROVED) {
                $all['approved']++;
            } elseif ($d === ClientAdDraft::CHANGES_REQUESTED) {
                $all['changes']++;
            }
        }

        return [
            'batch' => $this->batchBlock($batch),
            'creators' => array_values($creators),
            'counts' => ['items' => $items->count(), 'approved' => $all['approved'], 'changes_requested' => $all['changes'], 'not_reviewed' => $items->count() - $all['approved'] - $all['changes'], 'earlier' => $items->count() - $current->count()],
            'submitted' => $submitted,
            // Staging walk C14: the ads where the agency replied and this person has not opened it, earlier sendings included, newest sending first.
            'unread_replies' => $this->unreadReplies($person, $batch),
            'can_submit' => ! $submitted && $current->isNotEmpty() && $decidedNow === $current->count(),
            // R.6.15 (F15): the approved ads this person may download now: only once the sending is submitted and while downloads are on.
            'downloads' => ! $submitted || ! $batch->downloads_enabled ? [] : array_values($items
                ->filter(static fn (ClientAdBatchItem $i): bool => ($facts['decisions'][$i->id] ?? null) === ClientAdDraft::APPROVED)
                ->map(static fn (ClientAdBatchItem $i): array => ['id' => $i->ulid, 'label' => $i->client_label])->all()),
        ];
    }

    /**
     * R.6.9 (F9), PREVIEW AS CLIENT: what the brand sees of a batch, for the agency, built by the SAME card, script and block builders as
     * the portal's answers (PL-4.2 ruling 14). No client person and no client session: the brand's unsent draft decisions and comments
     * are neither read nor shown (an agency user never sees a client draft), so a card has `draft` null and `comment_count` 0. The items
     * may be unsaved ones (a batch that is not sent yet).
     *
     * @param  Collection<int, ClientAdBatchItem>  $items
     * @return array<string, mixed>
     */
    public function preview(ClientAdBatch $batch, Collection $items): array
    {
        $facts = $this->facts(null, $items);
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('ad_version_id')->all())
            ->get(['id', 'number', 'reported_duration_ms', 'reported_width', 'reported_height', 'container'])->keyBy('id');
        $creators = [];
        foreach ($items as $i) {
            $key = $facts['folder'][$i->id];
            $v = $versions->get($i->ad_version_id);
            $creators[$key] ??= ['id' => $key, 'name' => $facts['creator'][$i->id], 'market' => $facts['market'][$i->id], 'items' => []];
            $creators[$key]['items'][] = $this->card($i, $facts, $batch) + [
                'details' => ['duration_ms' => $v?->reported_duration_ms, 'width' => $v?->reported_width, 'height' => $v?->reported_height, 'container' => $v?->container],
                'script' => $this->script($i),
            ];
        }

        return ['batch' => $this->batchBlock($batch), 'creators' => array_values($creators)];
    }

    /** @return array<string, mixed>|null null: no folder of that key in this batch (the fixed 404) */
    public function folder(ClientPerson $person, ClientAdBatch $batch, string $creatorKey): ?array
    {
        $items = $this->liveItems($batch);
        $facts = $this->facts($person, $items);
        $mine = $items->filter(static fn (ClientAdBatchItem $i): bool => $facts['folder'][$i->id] === $creatorKey)->values();
        $first = $mine->first();
        if ($first === null || $creatorKey === '') {
            return null;
        }

        return [
            'batch' => $this->batchBlock($batch),
            'creator' => ['id' => $creatorKey, 'name' => $facts['creator'][$first->id], 'market' => $facts['market'][$first->id]],
            'items' => array_values($mine->map(fn (ClientAdBatchItem $i): array => $this->card($i, $facts, $batch))->all()),
        ];
    }

    /** @return array<string, mixed> */
    public function item(ClientPerson $person, ClientAdBatch $batch, ClientAdBatchItem $item): array
    {
        $facts = $this->facts($person, collect([$item]));
        $history = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->where('ad_id', $item->ad_id)->orderBy('send_number')->get();
        $numbers = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $history->pluck('ad_version_id')->all())->pluck('number', 'id');
        $live = $history->first(static fn (ClientAdBatchItem $h): bool => $h->superseded_at === null);
        $v = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->first(['id', 'number', 'reported_duration_ms', 'reported_width', 'reported_height', 'container']);

        return $this->card($item, $facts, $batch) + [
            'batch' => $this->batchBlock($batch),
            'creator' => ['id' => $facts['folder'][$item->id], 'name' => $facts['creator'][$item->id], 'market' => $facts['market'][$item->id]],
            'details' => ['duration_ms' => $v?->reported_duration_ms, 'width' => $v?->reported_width, 'height' => $v?->reported_height, 'container' => $v?->container],
            'script' => $this->script($item),
            'history' => array_values($history->map(static fn (ClientAdBatchItem $h): array => [
                'id' => $h->ulid, 'send_number' => $h->send_number, 'version_number' => $numbers[$h->ad_version_id] ?? null, 'live' => $h->superseded_at === null,
            ])->all()),
            'live_item' => $item->superseded_at === null || $live === null ? null : $live->ulid,
        ];
    }

    /**
     * Staging walk C15: the waves where this brand approved EVERY ad ({@see WaveAdsApproved}), with the ads it may download now (approved
     * ones of a batch with downloads on, by the ids the batch's own download already takes). Newest wave first.
     *
     * @param  Collection<int, ClientAdBatch>  $batches
     * @return list<array<string, mixed>>
     */
    private function approvedWaves(ClientPerson $person, Collection $batches): array
    {
        $brand = Brand::query()->withoutGlobalScopes()->whereKey($person->brand_id)->first();
        $out = [];
        foreach (Wave::query()->withoutGlobalScopes()->whereIn('id', $batches->pluck('wave_id')->unique()->all())->orderByDesc('id')->get() as $wave) {
            $done = $brand === null ? null : WaveAdsApproved::of($wave, $brand);
            if ($done === null) {
                continue;
            }
            $free = ClientAdApprovals::library($person->agency_id, $person->brand_id, $wave->id)->filter(static fn (array $e): bool => $e['batch']->downloads_enabled);
            $out[] = [
                'wave' => ['id' => $wave->ulid, 'name' => $wave->name], 'count' => $done['count'], 'approved_at' => $done['approved_at'],
                'downloads' => array_values($free->map(static fn (array $e): array => ['id' => $e['item']->ulid, 'label' => $e['item']->client_label])->all()),
            ];
        }

        return $out;
    }

    /** @return list<array{item: string, label: string}> */
    private function unreadReplies(ClientPerson $person, ClientAdBatch $batch): array
    {
        $items = ClientAdBatchItem::query()->withoutGlobalScopes()->where('batch_id', $batch->id)->whereNotIn('ad_id', ClientAdWall::retiredAds())->orderByDesc('id')->get();
        $replies = ClientAdReplies::of($person, $items);

        return array_values($items->filter(static fn (ClientAdBatchItem $i): bool => $replies[$i->id]['unread'] ?? false)
            ->map(static fn (ClientAdBatchItem $i): array => ['item' => $i->ulid, 'label' => $i->client_label])->all());
    }

    /** @return Collection<int, ClientAdBatchItem> the items the client sees (R.5.14: never a retired ad's) */
    private function liveItems(ClientAdBatch $batch): Collection
    {
        return ClientAdWall::liveItems($batch);
    }

    /** @return array<string, mixed> */
    private function batchBlock(ClientAdBatch $batch): array
    {
        return [
            'id' => $batch->ulid, 'name' => $batch->name, 'note' => $batch->note, 'send_number' => $batch->send_count,
            'sent_at' => $batch->sent_at->toIso8601String(), 'downloads_enabled' => $batch->downloads_enabled,
            'wave' => ['name' => Wave::query()->withoutGlobalScopes()->whereKey($batch->wave_id)->value('name')],
            'from' => ['name' => Agency::query()->withoutGlobalScopes()->whereKey($batch->agency_id)->value('name')],
        ];
    }

    /**
     * Everything the cards need, read once for a set of items. `$person` null: the agency's preview, which reads no draft and no comment.
     *
     * @param  Collection<int, ClientAdBatchItem>  $items
     * @return array{folder: array<int, string>, creator: array<int, string|null>, market: array<int, array{code: string, name: string}|null>, drafts: array<int, ClientAdDraft>, people: array<int, string>, comments: array<int, int>, replies: array<int, array{count: int, unread: bool}>, versions: Collection<int, EditingAdVersion>, thumbs: array<int, string>, decisions: array<int, string>}
     */
    private function facts(?ClientPerson $person, Collection $items): array
    {
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('job_id')->unique()->all())->get(['id', 'brief_id', 'creator_id'])->keyBy('id');
        $briefs = HandoffBrief::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('brief_id')->unique()->all())->pluck('wave_creator_id', 'id');
        $slotRows = WaveCreator::query()->withoutGlobalScopes()->whereIn('id', $briefs->values()->unique()->all())->get(['id', 'ulid', 'market_id'])->keyBy('id');
        $slots = $slotRows->map(static fn (WaveCreator $w): string => $w->ulid);
        // PL-8 Session B (R.5.15 (2)): the folder's market for the Details tab and the folder badge (the wave's market, already shown to the brand).
        $markets = WaveMarket::query()->withoutGlobalScopes()->whereIn('id', $slotRows->pluck('market_id')->unique()->all())->get(['id', 'code', 'name'])->keyBy('id');
        $creators = Creator::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('creator_id')->unique()->all())->get()->keyBy('id');
        $drafts = ClientAdDraft::query()->withoutGlobalScopes()->whereIn('item_id', $person === null ? [] : $items->pluck('id')->all())->get()->keyBy('item_id');
        $people = ClientPerson::query()->withoutGlobalScopes()->whereIn('id', $drafts->pluck('client_person_id')->filter()->unique()->all())->pluck('name', 'id');
        $comments = $person === null ? collect() : EditingCommentScope::visibleTo(Viewer::client($person))->where('audience', EditingComment::CLIENT)
            ->whereIn('batch_item_id', $items->pluck('id')->all())->whereNull('parent_id')->whereNull('deleted_at')
            ->selectRaw('batch_item_id, count(*) as n')->groupBy('batch_item_id')->pluck('n', 'batch_item_id');
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('ad_version_id')->unique()->all())
            ->get(['id', 'number', 'reported_duration_ms'])->keyBy('id');

        $folder = [];
        $creator = [];
        $market = [];
        foreach ($items as $i) {
            $job = $jobs->get($i->job_id);
            $slotId = $job === null ? null : ($briefs[$job->brief_id] ?? null);
            $folder[$i->id] = (string) ($slotId === null ? '' : ($slots[$slotId] ?? ''));
            $slotRow = $slotId === null ? null : $slotRows->get($slotId);
            $m = $slotRow === null ? null : $markets->get($slotRow->market_id);
            $market[$i->id] = $m === null ? null : ['code' => $m->code, 'name' => $m->name];
            $c = $job === null ? null : $creators->get($job->creator_id);
            $creator[$i->id] = $c === null || $c->isErased() ? null : $c->display_name;
        }

        return [
            'folder' => $folder, 'creator' => $creator, 'market' => $market, 'drafts' => $drafts->all(), 'people' => $people->all(),
            'comments' => array_map('intval', $comments->all()), 'replies' => $person === null ? [] : ClientAdReplies::of($person, $items), 'versions' => $versions, 'thumbs' => ClientAdMedia::thumbnails($items),
            'decisions' => ClientAdApprovals::decisions($items),
        ];
    }

    /**
     * @param  array{folder: array<int, string>, creator: array<int, string|null>, market: array<int, array{code: string, name: string}|null>, drafts: array<int, ClientAdDraft>, people: array<int, string>, comments: array<int, int>, replies: array<int, array{count: int, unread: bool}>, versions: Collection<int, EditingAdVersion>, thumbs: array<int, string>, decisions: array<int, string>}  $facts
     * @return array<string, mixed>
     */
    private function card(ClientAdBatchItem $i, array $facts, ClientAdBatch $batch): array
    {
        $v = $facts['versions']->get($i->ad_version_id);
        $d = $facts['drafts'][$i->id] ?? null;

        return [
            'id' => $i->ulid,
            'label' => $i->client_label,
            'send_number' => $i->send_number,
            'live' => $i->superseded_at === null,
            'version' => ['number' => $v?->number, 'duration_ms' => $v?->reported_duration_ms],
            'thumbnail_url' => $facts['thumbs'][$i->id] ?? null,
            'sent_at' => $i->created_at->toIso8601String(),
            'comment_count' => $facts['comments'][$i->id] ?? 0,
            // Staging walk C14: how many replies the agency wrote on this ad, and whether this person has one they did not open yet.
            'replies' => $facts['replies'][$i->id] ?? ['count' => 0, 'unread' => false],
            'draft' => $d === null ? null : [
                'decision' => $d->decision, 'note' => $d->note, 'revision' => $d->revision, 'decided_at' => $d->decided_at->toIso8601String(),
                // NULL: the person was deleted ("a former client contact").
                'by' => ['name' => $d->client_person_id === null ? null : ($facts['people'][$d->client_person_id] ?? null)],
            ],
            'downloads_enabled' => $batch->downloads_enabled,
            // PL-8 Part 2: whether this item is part of the current sending, the decision the brand SENT on it (null before a Submit),
            // and whether it can be downloaded (sent as approved, and the batch's switch on).
            'in_sending' => ClientAdWall::inSending($batch, $i),
            'decision' => $facts['decisions'][$i->id] ?? null,
            'downloadable' => ($facts['decisions'][$i->id] ?? null) === 'approved' && $batch->downloads_enabled,
        ];
    }

    /**
     * The hook of this ad and the lines of the script version the SENT video was made from (texts only; nothing internal).
     *
     * Ruling R.5.13 (2026-12-10, tech-debt 177): not the job's current script version. A sent version keeps the hash of its hook as it
     * was when its upload started (`editing_ad_versions.spec_hash`, PL-7.2). The script shown is the newest version of the job's script,
     * no newer than the job's own, whose hook for this ad has that hash; with no hash or no match, the job's version (as before).
     *
     * @return array<string, mixed>|null
     */
    private function script(ClientAdBatchItem $item): ?array
    {
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($item->job_id)->first(['id', 'script_version_id']);
        $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($item->ad_id)->first(['id', 'hook_key', 'code']);
        $sentHash = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->value('spec_hash');
        $content = $job === null || $ad === null ? [] : self::sentScript((int) $job->script_version_id, (string) $ad->hook_key, is_string($sentHash) ? $sentHash : null);
        if ($content === [] || $ad === null) {
            return null;
        }
        $hook = null;
        foreach ((array) ($content['hooks'] ?? []) as $h) {
            if (is_array($h) && (string) ($h['ref'] ?? '') === $ad->hook_key) {
                $hook = ['letter' => $h['letter'] ?? $ad->code, 'texts' => is_array($h['texts'] ?? null) ? $h['texts'] : []];
            }
        }
        $lines = [];
        foreach ((array) ($content['lines'] ?? []) as $l) {
            if (is_array($l)) {
                $lines[] = ['texts' => is_array($l['texts'] ?? null) ? $l['texts'] : []];
            }
        }

        return ['languages' => array_values((array) ($content['languages'] ?? [])), 'hook' => $hook, 'lines' => $lines];
    }

    /**
     * R.5.13: the content of the script version the sent video was made from (see {@see script()}).
     *
     * @return array<mixed>
     */
    private static function sentScript(int $jobVersionId, string $hookKey, ?string $sentHash): array
    {
        $jobVersion = WaveScriptVersion::query()->withoutGlobalScopes()->whereKey($jobVersionId)->first(['id', 'script_id', 'number', 'content']);
        if ($jobVersion === null) {
            return [];
        }
        $candidates = $sentHash === null ? collect([$jobVersion]) : WaveScriptVersion::query()->withoutGlobalScopes()
            ->where('script_id', $jobVersion->script_id)->where('number', '<=', $jobVersion->number)->orderByDesc('number')->get(['id', 'number', 'content']);
        foreach ($candidates as $v) {
            $content = self::content($v->content);
            if ($sentHash === null || self::hookHash($content, $hookKey) === $sentHash) {
                return $content;
            }
        }

        return self::content($jobVersion->content);   // no version matches the sent hash: the job's version, as before R.5.13
    }

    /** @return array<mixed> */
    private static function content(mixed $raw): array
    {
        $content = (array) ($raw ?? []);
        if (is_string($content[0] ?? null)) {
            $content = (array) json_decode((string) $content[0], true);
        }

        return $content;
    }

    /**
     * The hash PL-7.2 keeps for the hook `$hookKey` in this content ({@see EditingAds::hookHash()}), or null when it is not there.
     *
     * @param  array<mixed>  $content
     */
    private static function hookHash(array $content, string $hookKey): ?string
    {
        foreach ((array) ($content['hooks'] ?? []) as $h) {
            if (is_array($h) && mb_substr((string) ($h['ref'] ?? ''), 0, 40) === $hookKey) {
                return EditingAds::hookHash($h);
            }
        }

        return null;
    }
}
