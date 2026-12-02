<?php

declare(strict_types=1);

use App\Modules\Brands\Models\Brand;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Campaigns\Services\BrandExclusivity;
use App\Modules\Creators\Features\CampaignBrandExclusivityEnabled;
use App\Modules\Creators\Models\CreatorAvailabilityBlock;
use App\Modules\Strategy\Features\HandoffEnabled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Support\Pl61Fixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.1 S6 (ruling 6, R-E): a wave candidate holds no blocked dates and no brand exclusivity before "Confirmed" (PL-6.2),
 * whether they were invited and accepted or applied and were accepted. A normal campaign keeps today's rule exactly.
 */

function exclusivityWorld(bool $wave): array
{
    Pl61Fixtures::allFlags();
    Feature::activate(CampaignBrandExclusivityEnabled::NAME);
    $w = Pl61Fixtures::world($wave);
    $w['campaign']->forceFill(['starts_at' => now()->addDays(10), 'ends_at' => now()->addDays(20)])->save();
    $rival = Brand::factory()->forAgency($w['agency']->id)->createOne();
    DB::table('campaign_exclusive_brands')->insert(['campaign_id' => $w['campaign']->id, 'brand_id' => $rival->id, 'created_at' => now(), 'updated_at' => now()]);

    return $w + ['rival' => $rival];
}

function holds(array $w, $creator): array
{
    $blocks = CreatorAvailabilityBlock::query()->where('creator_id', $creator->id)->count();
    $blocked = in_array($w['rival']->id, app(BrandExclusivity::class)->blockedBrandIdsFor($creator), true);

    return [$blocks, $blocked];
}

it('wave: an invited creator who accepts is a candidate and holds no block and no exclusivity', function (): void {
    $w = exclusivityWorld(true);
    $a = Pl61Fixtures::applicant($w, 'Maria', apply: false);
    $this->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", ['creator_id' => $a['creator']->ulid, 'agreed_fee_minor_units' => 1, 'agreed_fee_currency' => 'EUR'])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();
    $this->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/accept")->assertOk();

    expect(holds($w, $a['creator']))->toBe([0, false]);
});

it('wave: an applicant the agency accepted holds no block and no exclusivity', function (): void {
    $w = exclusivityWorld(true);
    $a = Pl61Fixtures::applicant($w);
    $this->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();

    expect(holds($w, $a['creator']))->toBe([0, false]);
});

it('wave: once confirmed (PL-6.2 sets confirmed_at) the exclusivity applies', function (): void {
    $w = exclusivityWorld(true);
    $a = Pl61Fixtures::applicant($w);
    $this->actingAs($w['admin'])->postJson(Pl61Fixtures::acceptUrl($w, $a['application']), [])->assertCreated();
    DB::table('assignment_candidate_markers')->update(['confirmed_at' => now()]);

    expect(holds($w, $a['creator'])[1])->toBeTrue();
});

it('normal campaign (and wave campaign with the flag off): accept still blocks the calendar and holds the exclusivity', function (bool $wave): void {
    $w = exclusivityWorld($wave);
    if ($wave) {
        Feature::deactivate(HandoffEnabled::NAME);
    }
    $a = Pl61Fixtures::applicant($w, 'Maria', apply: false);
    $this->actingAs($w['admin'])->postJson("/api/v1/agencies/{$w['agency']->ulid}/campaigns/{$w['campaign']->ulid}/assignments", ['creator_id' => $a['creator']->ulid, 'agreed_fee_minor_units' => 1, 'agreed_fee_currency' => 'EUR'])->assertCreated();
    $assignment = CampaignAssignment::query()->withoutGlobalScopes()->firstOrFail();
    $this->actingAs($a['user'])->postJson("/api/v1/creators/me/assignments/{$assignment->ulid}/accept")->assertOk();

    expect(holds($w, $a['creator']))->toBe([1, true]);
    expect(DB::table('assignment_candidate_markers')->count())->toBe(0);
})->with(['wave campaign, flag off' => [true], 'normal campaign' => [false]]);
