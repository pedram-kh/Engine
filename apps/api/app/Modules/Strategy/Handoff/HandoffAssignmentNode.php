<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Handoff;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Strategy\Features\HandoffEnabled;
use App\Modules\Strategy\Models\WaveCreator;
use App\Modules\Strategy\Services\ClientAnswers;
use App\Modules\Strategy\Services\WaveCreatorStatus;
use App\Modules\Waves\Models\Wave;
use Illuminate\Support\Collection;

/**
 * PL-6.2 walk fix F3: the board card drawer's Detail tab on a wave campaign with the hand-off on. One node for one assignment: the wave
 * status of the creator (the word the Creators step shows) and the brief's own node (ready or why not, once sent where it stands, the
 * three dates; the decline reason only for an admin or manager). Null for a normal campaign, with the flag off, and for an assignment
 * that has no place in the wave: the drawer then keeps what it always showed.
 */
final class HandoffAssignmentNode
{
    /**
     * `review` names where the footage review lives (wave, brand and slot ids, PL-6.3 walk A6): the drawer opens the review from it.
     *
     * @return array{wave_status: string, handoff: array<string, mixed>, review: array{wave: string, brand: string, slot: string}}|null
     */
    public static function for(CampaignAssignment $assignment, bool $canManage): ?array
    {
        if (! HandoffEnabled::active()) {
            return null;
        }
        $wave = Wave::query()->withoutGlobalScope(BelongsToAgencyScope::class)->where('campaign_id', $assignment->campaign_id)->first();
        if ($wave === null) {
            return null;
        }
        $slot = WaveCreator::query()->withoutGlobalScope(BelongsToAgencyScope::class)->with('creator.user')
            ->where('wave_id', $wave->id)->where('creator_id', $assignment->creator_id)->first();
        if ($slot === null) {
            return null;
        }

        $assignments = new Collection([$assignment->creator_id => $assignment]);
        $node = HandoffPresenter::forWave(
            $wave,
            new Collection([$slot]),
            $assignments,
            ClientAnswers::creatorHistoryByWave($wave->id), // @phpstan-ignore argument.type (Eloquent collections inside a support collection)
            withReason: $canManage,
        )[$slot->id] ?? null;
        if ($node === null) {
            return null;
        }

        return [
            'wave_status' => WaveCreatorStatus::derive(null, $assignment)['status'],
            'handoff' => $node,
            'review' => [
                'wave' => (string) $wave->ulid,
                'brand' => (string) Brand::query()->withoutGlobalScopes()->whereKey($wave->brand_id)->value('ulid'),
                'slot' => (string) $slot->ulid,
            ],
        ];
    }
}
