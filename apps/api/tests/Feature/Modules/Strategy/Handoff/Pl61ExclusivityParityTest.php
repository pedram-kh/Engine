<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Enums\CampaignStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\BrandExclusivity;
use App\Modules\Creators\Database\Factories\CreatorFactory;
use App\Modules\Creators\Features\CampaignBrandExclusivityEnabled;
use App\Modules\Creators\Models\Creator;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 P1: the exclusivity decision of a normal campaign, and of a wave campaign with the hand-off flag off, is the decision of the
 * pushed tip. A generated world covers: no assignments, many assignments, overlapping and past periods, every assignment status, a
 * cancelled and a completed campaign, and the same creator on several brands.
 */

/** @return array{creators: array<int, Creator>, brands: array<int, Brand>, campaigns: array<int, Campaign>} */
function exclParityWorld(bool $wave, int $seed): array
{
    mt_srand($seed);
    Carbon::setTestNow(Carbon::parse('2026-11-11 12:00:00', 'UTC'));
    Feature::activate(CampaignBrandExclusivityEnabled::NAME);
    $agency = Agency::factory()->createOne();
    $brands = Brand::factory()->count(4)->forAgency($agency->id)->create()->all();
    $creators = [];
    for ($i = 0; $i < 6; $i++) {
        $creators[] = CreatorFactory::new()->createOne();
    }
    $statuses = AssignmentStatus::cases();
    $campaigns = [];
    for ($c = 0; $c < 10; $c++) {
        $owner = $brands[$c % 4];
        $blocks = [$brands[($c + 1) % 4], $brands[($c + 2) % 4]];
        $ends = [null, '2026-10-01', '2026-12-31', '2027-03-01'][mt_rand(0, 3)];
        $factory = $wave ? Campaign::factory()->forWave() : Campaign::factory();
        $campaign = $factory->blocking($blocks, $ends)->createOne([
            'agency_id' => $agency->id, 'brand_id' => $owner->id,
            'status' => [CampaignStatus::Active, CampaignStatus::Cancelled, CampaignStatus::Completed][mt_rand(0, 2)],
        ]);
        $campaigns[] = $campaign;
        foreach ($creators as $creator) {
            if (mt_rand(0, 2) === 0) {
                continue; // some creators have no assignment on this campaign
            }
            CampaignAssignment::factory()->createOne(['campaign_id' => $campaign->id, 'creator_id' => $creator->id, 'status' => $statuses[mt_rand(0, count($statuses) - 1)]]);
        }
    }

    return ['creators' => $creators, 'brands' => $brands, 'campaigns' => $campaigns];
}

/** @return array<string, mixed> */
function exclParityDecisions(array $w): array
{
    $svc = app(BrandExclusivity::class);
    $out = [];
    foreach ($w['creators'] as $creator) {
        $ids = $svc->blockedBrandIdsFor($creator);
        sort($ids);
        $out['blocked:'.$creator->id] = $ids;
    }
    foreach ($w['campaigns'] as $campaign) {
        $out['conflicts:'.$campaign->id] = $svc->conflictsFor($campaign, array_values(array_map(static fn (Creator $c): int => $c->id, $w['creators'])));
        $q = Creator::query()->whereIn('id', array_map(static fn (Creator $c): int => $c->id, $w['creators']));
        $svc->excludeBlockedCreators($q, $campaign);
        $out['mirror:'.$campaign->id] = $q->orderBy('id')->pluck('id')->all();
    }

    return $out;
}

dataset('worlds', [
    'normal campaigns' => [false],
    'wave campaigns, flag off' => [true],
]);

it('flag off: the same answers as flag on with no candidate markers, over a generated world', function (bool $wave): void {
    foreach ([11, 22, 33] as $seed) {
        $w = exclParityWorld($wave, $seed);
        Feature::deactivate(HandoffEnabled::NAME);
        $off = exclParityDecisions($w);
        Pl61Fixtures::allFlags();
        $on = exclParityDecisions($w);
        Feature::deactivate(HandoffEnabled::NAME);

        expect($on)->toBe($off, "seed $seed")
            ->and(array_filter($off, static fn (mixed $v): bool => $v !== []))->not->toBeEmpty('the world blocks somebody');
        DB::table('campaign_assignments')->delete();
        DB::table('campaign_exclusive_brands')->delete();
        DB::table('campaigns')->delete();
    }
})->with('worlds');

it('flag off: the SQL of the rule has no candidate-marker leg; flag on it has', function (): void {
    $creator = CreatorFactory::new()->createOne();
    Feature::activate(CampaignBrandExclusivityEnabled::NAME);

    $sql = static function () use ($creator): string {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(BrandExclusivity::class)->blockedBrandIdsFor($creator);
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return implode(' | ', array_filter($queries, static fn (string $q): bool => str_contains($q, 'campaign_exclusive_brands')));
    };

    Feature::deactivate(HandoffEnabled::NAME);
    $off = $sql();
    Pl61Fixtures::allFlags();
    $on = $sql();

    expect($off)->not->toBe('');
    expect($off)->not->toContain('assignment_candidate_markers');
    expect($on)->toContain('assignment_candidate_markers');
});
