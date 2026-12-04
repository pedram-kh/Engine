<?php

declare(strict_types=1);

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencyCreatorRelation;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\CampaignAssignment;
use App\Modules\Identity\Models\User;
use App\Modules\Strategy\Handoff\CampaignWorkEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Pl61Current;
use Tests\Support\Pl62Fixtures as F;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * PL-6.2 walk fix F1: the creator's OWN calendar names the campaign and the brand on the entry a sent brief makes and carries the
 * assignment it opens; another agency still reads dates and kind only (the canary below carries the real names and plants them).
 */

function f1Window(): string
{
    return '?from='.CarbonImmutable::today()->toDateString().'&to='.CarbonImmutable::today()->addDays(60)->toDateString();
}

it('the creator reads ONE entry for the brief, with the campaign and the brand name and the assignment it opens', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();

    F::allFlags();
    $rows = Pl61Current::test()->actingAs($w['creator']->user)->getJson('/api/v1/creators/me/availability'.f1Window())->assertOk()->json('data');
    $work = array_values(array_filter($rows, static fn (array $r): bool => $r['attributes']['kind'] === 'campaign_work'));

    expect($work)->toHaveCount(1)
        ->and($work[0]['attributes']['campaign'])->toBe([
            'assignment_id' => $w['assignment']->ulid,
            'campaign_name' => $w['campaign']->name,
            'brand_name' => $w['brand']->name,
        ]);
});

it('another agency reads neither the campaign nor the brand nor the assignment (the canary, with the names planted in the data)', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $rival = Agency::factory()->createOne(['name' => 'Rival Studio']);
    $rivalAdmin = User::factory()->agencyAdmin($rival)->createOne();
    AgencyCreatorRelation::factory()->createOne(['agency_id' => $rival->id, 'creator_id' => $w['creator']->id]);

    F::allFlags();
    $json = Pl61Current::test()->actingAs($rivalAdmin)->getJson("/api/v1/agencies/{$rival->ulid}/creators/{$w['creator']->ulid}/availability".f1Window())->assertOk()->json('data');
    $text = json_encode($json);

    expect($json)->toHaveCount(1)
        ->and($json[0]['attributes'])->not->toHaveKey('campaign')
        ->and($text)->not->toContain($w['campaign']->name)->not->toContain($w['brand']->name)->not->toContain($w['assignment']->ulid);
});

/*
 * F2: the agency is told, as information, the dates a creator already works on ANOTHER campaign: in the preview (the dialog) and on the
 * card. Dates only, never a name; it never blocks.
 */
function f2OtherWork(array $w, string $from, string $to): void
{
    $other = Campaign::factory()->createOne(['agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id, 'name' => 'Secret Other Campaign']);
    $assignment = CampaignAssignment::factory()->createOne(['campaign_id' => $other->id, 'creator_id' => $w['creator']->id, 'agency_id' => $w['agency']->id, 'brand_id' => $w['brand']->id]);
    CampaignWorkEntry::place($w['creator']->id, $assignment->id, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
}

it('F2: the preview and the card carry the dates of the creator\'s work on another campaign, with no name, and sending is still allowed', function (): void {
    $w = F::ready();
    $from = CarbonImmutable::today()->addDays(3)->toDateString();
    $to = CarbonImmutable::today()->addDays(9)->toDateString();
    f2OtherWork($w, $from, $to);

    $preview = F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->assertOk()->json('data');
    expect($preview['other_work'])->toBe([['from' => $from, 'to' => $to]])
        ->and($preview['blocked'])->toBeNull()
        ->and($preview['warnings'])->toBe([])
        ->and(json_encode($preview))->not->toContain('Secret Other Campaign');

    $list = '/api/v1/agencies/'.$w['agency']->ulid.'/brands/'.$w['brand']->ulid.'/waves/'.$w['wave']->ulid.'/strategy/creators';
    $row = collect(F::as($w['admin'])->getJson($list)->assertOk()->json('data.markets'))->flatMap(fn ($m) => $m['slots'])->firstWhere('id', $w['slot']->ulid);
    expect($row['handoff']['other_work'])->toBe([['from' => $from, 'to' => $to]]);

    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
});

it('F2: this campaign\'s own entry is not "another campaign"', function (): void {
    $w = F::ready();
    F::as($w['admin'])->postJson(F::url($w, $w['slot']), [])->assertCreated();
    $preview = F::as($w['admin'])->getJson(F::url($w, $w['slot'], '/preview'))->assertOk()->json('data');
    expect($preview['other_work'])->toBe([]);
});
