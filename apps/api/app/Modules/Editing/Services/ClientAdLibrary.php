<?php

declare(strict_types=1);

namespace App\Modules\Editing\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Facades\Audit;
use App\Modules\Brands\Models\Brand;
use App\Modules\Creators\Models\Creator;
use App\Modules\Editing\Models\ClientAdBatch;
use App\Modules\Editing\Models\ClientAdBatchItem;
use App\Modules\Editing\Models\EditingAd;
use App\Modules\Editing\Models\EditingAdDecision;
use App\Modules\Editing\Models\EditingAdVersion;
use App\Modules\Editing\Models\EditingJob;
use App\Modules\Identity\Models\User;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Strategy\Models\HandoffBrief;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * PL-8 Part 2 (plan §4.1, §4.2, §8, RQ8, RQ12, RQ13): the AD LIBRARY of a brand (what the brand approved, {@see ClientAdApprovals}),
 * and every client download.
 *
 *  - Portal (a person of the brand): the library, play, download. Download only if a batch in which that ad was client-approved has
 *    downloads on (`download.off`). A batch item's download: the item's own submitted decision must be `approved`
 *    (`download.not_approved`) and the batch's switch on (`download.off`).
 *  - Agency: the library of a brand (admin, manager, staff; filter by wave), play (all three), download (admin and manager ALWAYS, the
 *    switch is the client's; staff get the 404, as on the batch).
 * Every link is the item's SENT version (RQ12): 15 minutes to play, 5 minutes to download, never logged or stored. File names are built
 * on the server from allow-listed fields: `<creator display name>_<market code>_<hook letter>_V<n>.<ext>` (RQ13), never a stored file
 * name; an erased creator is "former-creator". Audit row of a download: ids only, the person or user as actor.
 */
final class ClientAdLibrary
{
    /** @return array{items: list<array<string, mixed>>} */
    public function forPerson(ClientPerson $person): array
    {
        return ['items' => self::present(ClientAdApprovals::library((int) $person->agency_id, (int) $person->brand_id))];
    }

    /**
     * @return array{url: string, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function playForPerson(ClientPerson $person, string $itemUlid): array
    {
        return ClientAdMedia::play($this->personEntry($person, $itemUlid)['item']);
    }

    /**
     * @return array{url: string, expires_in: int, file_name: string}
     *
     * @throws EditingRefused
     */
    public function downloadForPerson(ClientPerson $person, string $itemUlid): array
    {
        $entry = $this->personEntry($person, $itemUlid);
        if (! $entry['downloadable']) {
            throw new EditingRefused(EditingRefused::DOWNLOAD_OFF, 'Your agency has not allowed downloads of this ad.', 409);
        }

        return $this->download($entry['item'], $person, null);
    }

    /**
     * A batch item's download in the portal (the caller passed the client wall).
     *
     * @return array{url: string, expires_in: int, file_name: string}
     *
     * @throws EditingRefused
     */
    public function downloadItem(ClientPerson $person, ClientAdBatch $batch, ClientAdBatchItem $item): array
    {
        if ((ClientAdApprovals::decisions([$item])[$item->id] ?? null) !== EditingAdDecision::APPROVED) {
            throw new EditingRefused(EditingRefused::DOWNLOAD_NOT_APPROVED, 'You can download an ad once you have approved it and sent your feedback.', 409);
        }
        if (! $batch->downloads_enabled) {
            throw new EditingRefused(EditingRefused::DOWNLOAD_OFF, 'Your agency has not allowed downloads of this batch.', 409);
        }

        return $this->download($item, $person, null);
    }

    /**
     * @return array{brand: array<string, mixed>, items: list<array<string, mixed>>}
     *
     * @throws EditingRefused
     */
    public function forAgency(Agency $agency, User $user, string $brandUlid, ?string $waveUlid): array
    {
        EditingAccess::assertTeam($user);
        $brand = Brand::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $brandUlid)->first() ?? throw EditingRefused::notFound();
        $waveId = null;
        if ($waveUlid !== null) {
            $waveId = Wave::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('brand_id', $brand->id)->where('ulid', $waveUlid)->value('id')
                ?? throw EditingRefused::notFound();
        }

        return [
            'brand' => ['id' => $brand->ulid, 'name' => $brand->name],
            'items' => self::present(ClientAdApprovals::library($agency->id, $brand->id, $waveId === null ? null : (int) $waveId)),
        ];
    }

    /**
     * @return array{url: string, expires_in: int}
     *
     * @throws EditingRefused
     */
    public function playForAgency(Agency $agency, User $user, string $itemUlid): array
    {
        EditingAccess::assertTeam($user);

        return ClientAdMedia::play($this->agencyEntry($agency, $itemUlid)['item']);
    }

    /**
     * @return array{url: string, expires_in: int, file_name: string}
     *
     * @throws EditingRefused
     */
    public function downloadForAgency(Agency $agency, User $user, string $itemUlid): array
    {
        EditingAccess::assertManager($user);

        return $this->download($this->agencyEntry($agency, $itemUlid)['item'], null, $user);
    }

    /** The neutral download name, without the extension (RQ13). */
    public static function fileName(ClientAdBatchItem $item): string
    {
        $job = EditingJob::query()->withoutGlobalScopes()->whereKey($item->job_id)->first(['id', 'brief_id', 'creator_id']);
        $creator = $job === null ? null : Creator::query()->withoutGlobalScopes()->whereKey($job->creator_id)->first();
        $slotId = $job === null ? null : HandoffBrief::query()->withoutGlobalScopes()->whereKey($job->brief_id)->value('wave_creator_id');
        $marketId = $slotId === null ? null : WaveCreator::query()->withoutGlobalScopes()->whereKey($slotId)->value('market_id');
        $market = $marketId === null ? null : WaveMarket::query()->withoutGlobalScopes()->whereKey($marketId)->value('code');
        $ad = EditingAd::query()->withoutGlobalScopes()->whereKey($item->ad_id)->first(['id', 'code', 'position']);
        $number = EditingAdVersion::query()->withoutGlobalScopes()->whereKey($item->ad_version_id)->value('number');
        $name = $creator === null || $creator->isErased() ? 'former-creator' : (string) $creator->display_name;

        return implode('_', [
            self::part($name, 'creator'),
            self::part((string) $market, 'market'),
            self::part($ad === null ? '' : (string) ($ad->code ?? $ad->position), 'ad'),
            'V'.(int) $number,
        ]);
    }

    /** One part of a file name: ASCII letters, digits and dashes only, at most 40 characters. */
    private static function part(string $value, string $fallback): string
    {
        $clean = trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', Str::ascii($value)), '-');

        return mb_substr($clean === '' ? $fallback : $clean, 0, 40);
    }

    /**
     * @return array{url: string, expires_in: int, file_name: string}
     *
     * @throws EditingRefused
     */
    private function download(ClientAdBatchItem $item, ?ClientPerson $person, ?User $user): array
    {
        $out = ClientAdMedia::download($item, self::fileName($item));
        Audit::log(
            action: AuditAction::ClientAdDownloaded,
            actor: $person ?? $user,
            actorType: $person !== null ? 'client_person' : null,
            subject: $item,
            metadata: ['batch_id' => $item->batch_id, 'item_id' => $item->id],
            agencyId: $item->agency_id,
        );

        return $out;
    }

    /**
     * @return array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}
     *
     * @throws EditingRefused
     */
    private function personEntry(ClientPerson $person, string $itemUlid): array
    {
        return self::entry(ClientAdApprovals::library((int) $person->agency_id, (int) $person->brand_id), $itemUlid);
    }

    /**
     * @return array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}
     *
     * @throws EditingRefused
     */
    private function agencyEntry(Agency $agency, string $itemUlid): array
    {
        $item = ClientAdBatchItem::query()->withoutGlobalScopes()->where('agency_id', $agency->id)->where('ulid', $itemUlid)->first() ?? throw EditingRefused::notFound();
        $brandId = ClientAdBatch::query()->withoutGlobalScopes()->whereKey($item->batch_id)->value('brand_id') ?? throw EditingRefused::notFound();

        return self::entry(ClientAdApprovals::library($agency->id, (int) $brandId), $itemUlid);
    }

    /**
     * @param  Collection<int, array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}>  $library
     * @return array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}
     *
     * @throws EditingRefused
     */
    private static function entry(Collection $library, string $itemUlid): array
    {
        return $library->first(static fn (array $e): bool => $e['item']->ulid === $itemUlid) ?? throw EditingRefused::notFound();
    }

    /**
     * R.6.7 and R.6.16 (F7, F16): the rows come grouped: the wave with the newest approval first, then the creators by name, then each
     * creator's ads Hook A, B, C. `creator.id` is the creator's folder in the wave (the id the brand's batch pages already use), so two
     * creators of one name stay two groups.
     *
     * @param  Collection<int, array{item: ClientAdBatchItem, batch: ClientAdBatch, downloadable: bool}>  $library
     * @return list<array<string, mixed>>
     */
    private static function present(Collection $library): array
    {
        $items = $library->pluck('item');
        $jobs = EditingJob::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('job_id')->unique()->all())->get(['id', 'brief_id', 'creator_id'])->keyBy('id');
        $creators = Creator::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('creator_id')->unique()->all())->get()->keyBy('id');
        $briefs = HandoffBrief::query()->withoutGlobalScopes()->whereIn('id', $jobs->pluck('brief_id')->unique()->all())->pluck('wave_creator_id', 'id');
        $slots = WaveCreator::query()->withoutGlobalScopes()->whereIn('id', $briefs->values()->unique()->all())->pluck('ulid', 'id');
        $places = EditingAd::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('ad_id')->all())->pluck('position', 'id');
        $newest = [];
        foreach ($library as $e) {
            $newest[$e['batch']->wave_id] = max($newest[$e['batch']->wave_id] ?? 0, $e['item']->id);
        }
        $library = $library->sortBy(static function (array $e) use ($newest, $jobs, $creators, $places): array {
            $c = $creators->get((int) $jobs->get($e['item']->job_id)?->creator_id);
            $name = $c === null || $c->isErased() ? null : mb_strtolower((string) $c->display_name);

            return [-$newest[$e['batch']->wave_id], $name === null ? 1 : 0, (string) $name, $e['item']->job_id, (int) ($places[$e['item']->ad_id] ?? 0), $e['item']->id];
        });
        $waves = Wave::query()->withoutGlobalScopes()->whereIn('id', $library->pluck('batch.wave_id')->unique()->all())->get(['id', 'ulid', 'name'])->keyBy('id');
        $versions = EditingAdVersion::query()->withoutGlobalScopes()->whereIn('id', $items->pluck('ad_version_id')->all())->get(['id', 'number', 'reported_duration_ms'])->keyBy('id');
        $thumbs = ClientAdMedia::thumbnails($items);
        $out = [];
        foreach ($library as $e) {
            $i = $e['item'];
            $job = $jobs->get($i->job_id);
            $c = $job === null ? null : $creators->get($job->creator_id);
            $w = $waves->get($e['batch']->wave_id);
            $v = $versions->get($i->ad_version_id);
            $row = [
                'id' => $i->ulid,
                'label' => $i->client_label,
                'wave' => ['id' => $w?->ulid, 'name' => $w?->name],
                'creator' => ['id' => $slots[(int) ($briefs[(int) $job?->brief_id] ?? 0)] ?? null, 'name' => $c === null || $c->isErased() ? null : $c->display_name],
                'version' => ['number' => $v?->number, 'duration_ms' => $v?->reported_duration_ms],
                'thumbnail_url' => $thumbs[$i->id] ?? null,
                'approved_in' => ['batch' => ['id' => $e['batch']->ulid, 'name' => $e['batch']->name]],
                'downloadable' => $e['downloadable'],
            ];
            $out[] = $row;
        }

        return $out;
    }
}
