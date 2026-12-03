<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Enums\AssignmentStatus;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Creators\Enums\BlockType;
use App\Modules\Creators\Enums\Kind;
use App\Modules\Creators\Features\CampaignBrandExclusivityEnabled;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Strategy\Models\HandoffBrief;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 Q3 and Q2 (the checks at send): brand exclusivity BLOCKS when the other brand's hold has no end or ends on or after the film-by
 * date, and only WARNS when it ends before; the creator's own hard blocked dates WARN. Neither is ever served with a name.
 */

/** A hold by another campaign that blocks THIS wave's brand, for the creator, ending on $ends (null: no end). */
function holdFor(array $w, ?string $ends): void
{
    Feature::activate(CampaignBrandExclusivityEnabled::NAME);
    $other = Brand::factory()->forAgency($w['agency']->id)->createOne();
    $campaign = Campaign::factory()->blocking([$w['brand']], $ends)->createOne(['agency_id' => $w['agency']->id, 'brand_id' => $other->id]);
    CampaignAssignment::factory()->createOne(['campaign_id' => $campaign->id, 'creator_id' => $w['creator']->id, 'status' => AssignmentStatus::Accepted]);
}

it('Q3: a hold with no end date BLOCKS the send; nothing is written', function (): void {
    $w = F::ready();
    holdFor($w, null);

    $r = F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['acknowledge_warnings' => true])->assertStatus(422);

    expect($r->json('errors.0.code'))->toBe('handoff.exclusive_elsewhere')
        // No name of the other brand or campaign leaves the API.
        ->and(json_encode($r->json()))->not->toContain('Bright')
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(CreatorAvailabilityBlock::query()->count())->toBe(0);
});

it('Q3: a hold that ends on or after the film-by date BLOCKS; one that ends before it WARNS and the send goes on after the confirmation', function (): void {
    $w = F::ready();
    $film = CarbonImmutable::today()->addDays(40)->subDays(18);

    holdFor($w, $film->toDateString());
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['acknowledge_warnings' => true])->assertStatus(422)->assertJsonPath('errors.0.code', 'handoff.exclusive_elsewhere');

    // Move the hold to end the day before the film-by date.
    DB::table('campaigns')->where('exclusivity_ends_on', $film->toDateString())->update(['exclusivity_ends_on' => $film->subDay()->toDateString()]);

    $preview = F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->json('data');
    expect($preview['blocked'])->toBeNull()->and(array_column($preview['warnings'], 'code'))->toBe(['exclusive_hold_ends_before_film']);

    $r = F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertStatus(409);
    expect($r->json('errors.0.code'))->toBe('handoff.warnings_unacknowledged')
        ->and(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(0);

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['acknowledge_warnings' => true])->assertCreated();
    expect(HandoffBrief::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('Q3: with the exclusivity flag off nothing is read and nothing blocks', function (): void {
    $w = F::ready();
    holdFor($w, null);
    Feature::deactivate(CampaignBrandExclusivityEnabled::NAME);

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
});

it('Q2: the creator\'s own hard blocked dates over the filming period WARN, with dates only, never her reason', function (): void {
    $w = F::ready();
    $film = CarbonImmutable::today()->addDays(40)->subDays(18);
    CreatorAvailabilityBlock::query()->create([
        'creator_id' => $w['creator']->id, 'starts_at' => $film->startOfDay(), 'ends_at' => $film->addDay()->endOfDay(), 'is_all_day' => true,
        'kind' => Kind::Vacation, 'block_type' => BlockType::Hard, 'reason' => 'PRIVATE_REASON_CANARY',
    ]);

    $r = F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertStatus(409);
    expect($r->json('errors.0.code'))->toBe('handoff.warnings_unacknowledged')
        ->and($r->json('errors.0.meta.warnings.0.code'))->toBe('blocked_dates')
        ->and(json_encode($r->json()))->not->toContain('PRIVATE_REASON_CANARY');

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), ['acknowledge_warnings' => true])->assertCreated();
});
