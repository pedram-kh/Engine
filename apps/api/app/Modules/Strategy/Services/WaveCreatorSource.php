<?php

declare(strict_types=1);

namespace App\Modules\Strategy\Services;

use App\Core\Tenancy\BelongsToAgencyScope;
use App\Modules\Agencies\Enums\BlacklistType;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignApplication;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\BrandExclusivity;
use App\Modules\Creators\Enums\ApplicationStatus;
use App\Modules\Creators\Models\Creator;
use App\Modules\Strategy\Support\WaveWording;
use App\Modules\Waves\Models\Wave;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may be put in a wave (PL-3.1 plan 1.5, P2, Q4, G2): the creators who applied to the wave's linked campaign or have a live
 * assignment on it, built on the SERVER and re-checked inside the wave lock by every writer, never trusted from the client.
 *
 * Excluded: a creator who is not approved, who is erased or scheduled for deletion (`visibleToAgencies`), or who is
 * hard-blacklisted by EITHER predicate of `AssignmentInviteGate::isHardBlacklisted` (agency-wide hard, or brand-scoped hard
 * for the campaign's brand), written here as set predicates, and a creator BLOCKED from the campaign's brand by another
 * brand's exclusivity (the same predicate that refuses an apply, `BrandExclusivity::isBlocked`, and drops the creator from the
 * job fan-out, `excludeBlockedCreators`; a no-op while `campaign_brand_exclusivity` is off). The invitation gate itself does NOT
 * check exclusivity (G2), so this leg is the exclusivity rule's own, not the gate's. NOT excluded: a creator who is not
 * discoverable (Q4: they applied; this picker invites nobody).
 *
 * Tenancy: the creators table is global, so tenant safety comes from the campaign; every campaign-side lookup names the agency
 * explicitly and drops the global scope, so the same code runs in a creator's request (the accept listener) with no agency
 * context.
 */
final class WaveCreatorSource
{
    public static function campaign(Wave $wave): ?Campaign
    {
        if ($wave->campaign_id === null) {
            return null;
        }

        return Campaign::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $wave->agency_id)->whereKey($wave->campaign_id)->first();
    }

    /**
     * @return Builder<Creator>
     */
    public static function eligible(Wave $wave, Campaign $campaign): Builder
    {
        $query = self::base($wave, $campaign);
        app(BrandExclusivity::class)->excludeBlockedCreators($query, $campaign);

        return $query;
    }

    /**
     * The creators of these ulids, all of which must be eligible. ONE refusal for "unknown", "not eligible" and "erased".
     *
     * @param  list<string>  $ulids
     * @return Collection<string, Creator> keyed by ulid
     */
    public static function require(Wave $wave, Campaign $campaign, array $ulids): Collection
    {
        $found = self::eligible($wave, $campaign)->whereIn('creators.ulid', $ulids)->get()->keyBy('ulid');
        foreach ($ulids as $ulid) {
            if (! $found->has($ulid)) {
                throw StrategyRuleViolation::creatorNotEligible();
            }
        }

        return $found;
    }

    /**
     * PL-6.1 (walk ruling): with the hand-off on, an assignment that ended as declined or as "not selected" means the creator must be
     * invited again from the campaign before a slot is made for them. A normal campaign and a wave with the flag off are untouched.
     */
    public static function needsReinvite(?CampaignAssignment $assignment): bool
    {
        if ($assignment === null) {
            return false;
        }

        return $assignment->status === AssignmentStatus::Declined
            || ($assignment->status === AssignmentStatus::Cancelled && $assignment->cancelled_reason === CampaignAssignment::CANCELLED_REASON_NOT_SELECTED);
    }

    /**
     * @param  iterable<Creator>  $creators
     *
     * @throws StrategyRuleViolation
     */
    public static function assertNoReinviteNeeded(Wave $wave, Campaign $campaign, iterable $creators): void
    {
        if (! WaveWording::applies($campaign)) {
            return;
        }
        $ids = [];
        foreach ($creators as $creator) {
            $ids[] = $creator->id;
        }
        if ($ids === []) {
            return;
        }
        $latest = CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
            ->where('agency_id', $wave->agency_id)->where('campaign_id', $campaign->id)->whereIn('creator_id', $ids)
            ->orderBy('id')->get()->keyBy('creator_id');
        foreach ($latest as $assignment) {
            if (self::needsReinvite($assignment)) {
                throw StrategyRuleViolation::creatorInviteAgainFirst();
            }
        }
    }

    /**
     * The wave's applications and live assignments by creator: TWO queries however many slots there are.
     *
     * @return array{applications: Collection<int, CampaignApplication>, assignments: Collection<int, CampaignAssignment>}
     */
    public static function maps(Wave $wave, ?Campaign $campaign): array
    {
        if ($campaign === null) {
            return ['applications' => new Collection, 'assignments' => new Collection];
        }

        return [
            'applications' => CampaignApplication::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                ->where('agency_id', $wave->agency_id)->where('campaign_id', $campaign->id)
                ->orderBy('id')->get()->keyBy('creator_id'),
            'assignments' => CampaignAssignment::query()->withoutGlobalScope(BelongsToAgencyScope::class)
                ->where('agency_id', $wave->agency_id)->where('campaign_id', $campaign->id)
                ->orderBy('id')->get()->keyBy('creator_id'),
        ];
    }

    /**
     * @return Builder<Creator>
     */
    private static function base(Wave $wave, Campaign $campaign): Builder
    {
        $applied = DB::table('campaign_applications')->select('creator_id')
            ->where('agency_id', $wave->agency_id)->where('campaign_id', $campaign->id);
        $assigned = DB::table('campaign_assignments')->select('creator_id')
            ->where('agency_id', $wave->agency_id)->where('campaign_id', $campaign->id)->whereNull('deleted_at');

        return Creator::query()
            ->where('creators.application_status', ApplicationStatus::Approved->value)
            ->visibleToAgencies()
            ->where(function (Builder $q) use ($applied, $assigned): void {
                $q->whereIn('creators.id', $applied)->orWhereIn('creators.id', $assigned);
            })
            // Agency-wide hard blacklist.
            ->whereNotExists(function ($sub) use ($wave): void {
                $sub->from('agency_creator_relations')->selectRaw('1')
                    ->whereColumn('agency_creator_relations.creator_id', 'creators.id')
                    ->where('agency_creator_relations.agency_id', $wave->agency_id)
                    ->where('agency_creator_relations.is_blacklisted', true)
                    ->where('agency_creator_relations.blacklist_type', BlacklistType::Hard->value);
            })
            // Brand-scoped hard blacklist, for THIS campaign's brand only.
            ->whereNotExists(function ($sub) use ($campaign): void {
                $sub->from('brand_creator_blacklists')->selectRaw('1')
                    ->whereColumn('brand_creator_blacklists.creator_id', 'creators.id')
                    ->where('brand_creator_blacklists.brand_id', $campaign->brand_id)
                    ->where('brand_creator_blacklists.blacklist_type', BlacklistType::Hard->value)
                    ->whereNull('brand_creator_blacklists.deleted_at');
            });
    }
}
