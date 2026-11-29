<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Modules\Portal\Console\PruneSeenRecords;
use App\Modules\Portal\Enums\ShareSection;
use App\Modules\Portal\Models\ClientPerson;
use App\Modules\Portal\Models\ClientSectionView;
use App\Modules\Waves\Models\Wave;
use App\Modules\Waves\Models\WaveMarket;

/**
 * The seen record (PL-4.2 ruling 12): one row per client person and section of a wave and market, with the first and last time and a
 * count. Written ONLY by the portal data routes for a signed-in person, after the section answered with content: never by the preview
 * (it has no person), never by the header, never by an image. A person who reads again within {@see self::WINDOW_MINUTES} minutes
 * changes nothing (no write per click). Kept {@see self::KEEP_MONTHS} months ({@see PruneSeenRecords}),
 * and deleted with the person (foreign key, ON DELETE CASCADE).
 */
final class SeenRecorder
{
    public const int WINDOW_MINUTES = 5;

    public const int KEEP_MONTHS = 12;

    public function record(ClientPerson $person, Wave $wave, ShareSection $section, ?string $marketUlid): void
    {
        $marketId = null;
        if ($section->perMarket()) {
            $marketId = WaveMarket::query()->where('wave_id', $wave->id)->where('ulid', (string) $marketUlid)->value('id');
            if ($marketId === null) {
                return;
            }
        }

        $row = ClientSectionView::query()->where('client_person_id', $person->id)->where('wave_id', $wave->id)->where('section', $section->value)
            ->when($marketId === null, static fn ($q) => $q->whereNull('market_id'), static fn ($q) => $q->where('market_id', $marketId))->first();
        $now = now();

        if ($row === null) {
            ClientSectionView::query()->create([
                'agency_id' => $wave->agency_id, 'brand_id' => $wave->brand_id, 'wave_id' => $wave->id, 'market_id' => $marketId,
                'client_person_id' => $person->id, 'section' => $section->value, 'first_seen_at' => $now, 'last_seen_at' => $now, 'views' => 1,
            ]);

            return;
        }
        if ($row->last_seen_at->gt($now->copy()->subMinutes(self::WINDOW_MINUTES))) {
            return;
        }
        $row->forceFill(['last_seen_at' => $now, 'views' => $row->views + 1])->save();
    }
}
